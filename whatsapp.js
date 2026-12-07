// ============================================================
//   WS CHECKER v6 | whatsapp.js
//   WhatsApp Session Manager: Auto-Responder & Warmup Engine
// ============================================================

"use strict";

const pino   = require("pino");
const fs     = require("fs");
const path   = require("path");

const { saveSessionMeta, deleteSessionMeta, saveSystemWaMeta, deleteSystemWaMeta, getDB, saveDB } = require("./database");
const config = require("./config");
const state  = require("./state");
const proxyManager = require("./proxy_manager");
const pgState = require("./pg_state");

let _baileysMod = null;
let DisconnectReason = { forbidden: 403, loggedOut: 401, unavailableService: 503, connectionReplaced: 440 };
async function loadBaileys() {
    if (_baileysMod) return _baileysMod;
    try {
        _baileysMod = require("@whiskeysockets/baileys");
    } catch (err) {
        if (err && err.code === "ERR_REQUIRE_ASYNC_MODULE") _baileysMod = await import("@whiskeysockets/baileys");
        else throw err;
    }
    if (_baileysMod?.DisconnectReason) DisconnectReason = _baileysMod.DisconnectReason;
    try {
        const pkgVer = require("@whiskeysockets/baileys/package.json").version;
        console.log(`📦 [WA] Baileys engine v${pkgVer} loaded`);
    } catch (_) {}
    return _baileysMod;
}

// ── Warn/error logger (surfaces Baileys errors & acks without debug spam) ──
const silentLogger = pino({ level: "warn" });

// ── Reconnect & Shutdown State ────────────────────────────────
let _shuttingDown = false;
const _reconnectState = {}; // sid -> { tries, timer }
const _ackWaiters = new Map(); // msgId -> { resolve, reject, timer, senderJid, targetJid }
const _ack463Cooldown = new Map(); // `${senderPhone}:${targetJid}` -> untilMs
function _clearReconnect(sid) {
    const st = _reconnectState[sid];
    if (st) { clearTimeout(st.timer); delete _reconnectState[sid]; }
}
function _settleAck(msgId, errCode = null) {
    const w = _ackWaiters.get(msgId);
    if (!w) return;
    _ackWaiters.delete(msgId);
    clearTimeout(w.timer);
    if (errCode) {
        if (String(errCode) === "463" && w.targetJid) {
            _ack463Cooldown.set(`${w.senderPhone || ""}:${w.targetJid}`, Date.now() + 10 * 60 * 1000);
        }
        const msg = String(errCode) === "463"
            ? "WhatsApp blocked outgoing message (Error 463: sender account reachout timelock / cold-contact block)."
            : `WhatsApp rejected outgoing message (Error ${errCode}).`;
        const e = new Error(msg);
        e.code = `WA_ACK_${errCode}`;
        e.ackError = String(errCode);
        w.reject(e);
    } else {
        w.resolve({ ok: true, id: msgId });
    }
}
function closeAllSockets() {
    _shuttingDown = true;
    for (const sid of Object.keys(_reconnectState)) _clearReconnect(sid);
    for (const [id, w] of _ackWaiters.entries()) {
        clearTimeout(w.timer);
        w.resolve({ ok: false, aborted: true });
        _ackWaiters.delete(id);
    }
    for (const [sid, sess] of Object.entries(state.sessions || {})) {
        try {
            if (sess?.sock?.end) sess.sock.end(new Error("Server shutting down"));
            else if (sess?.sock?.ws?.close) sess.sock.ws.close();
        } catch (_) {}
        state.removeSession(sid);
    }
    console.log("🔌 [WA] Closed all WhatsApp sockets cleanly (credentials preserved).");
}

// ── Per-node Anti-Ban Safety Gate ─────────────────────────────
// Every request a connected node sends is shaped so the number does not
// look like a bot to WhatsApp: parallel lookups per node are capped, a
// small randomized gap is kept between them, and after a burst of failures
// (429 / timeout / forbidden) the node pauses briefly. Settings are read
// from the live dynamic config (admin-tweakable, no restart).
function safetyGate() {
    const dyn = config.dynamic;
    const cfg = {
        enabled: dyn.WA_SAFETY_MODE !== false,
        maxConc: Math.max(1, Number(dyn.WA_MAX_CONCURRENT_PER_NODE) || 10),
        minGap: Math.max(0, Number(dyn.WA_MIN_GAP_MS) || 120),
        maxFails: Math.max(1, Number(dyn.WA_MAX_FAILS_BEFORE_PAUSE) || 6),
        pauseMs: Math.max(1000, Number(dyn.WA_PAUSE_MS) || 45000),
    };
    let inflight = 0, lastRun = 0, failStreak = 0, pausedUntil = 0;
    const wait = (ms) => new Promise(r => setTimeout(r, ms));
    return {
        async run(sessionId, fn) {
            if (!cfg.enabled) return fn();
            while (pausedUntil > Date.now()) {
                await wait(Math.min(pausedUntil - Date.now(), 2000));
            }
            while (inflight >= cfg.maxConc) await wait(40 + Math.floor(Math.random() * 60));
            const now = Date.now();
            const gap = cfg.minGap + Math.floor(Math.random() * 90);
            if (lastRun && now - lastRun < gap) await wait(gap - (now - lastRun));
            lastRun = Date.now();
            inflight++;
            try {
                const out = await fn();
                failStreak = 0;
                return out;
            } catch (e) {
                failStreak++;
                const code = (e && e.output && e.output.statusCode) || (e && (e.status || e.statusCode));
                if (code === 429 || code === 401 || code === 403 || failStreak >= cfg.maxFails) {
                    pausedUntil = Date.now() + cfg.pauseMs;
                    failStreak = 0;
                    console.warn(`🛡️ [WA] Safety pause ${Math.round(cfg.pauseMs / 1000)}s on node ${sessionId} (${String(e.message || e).slice(0, 90)})`);
                }
                throw e;
            } finally { inflight--; }
        },
    };
}

function applySafetyGate(sock, sessionId) {
    const gate = safetyGate();
    const wrap = (name) => {
        const orig = sock[name];
        if (typeof orig !== "function") return;
        sock[name] = (...args) => gate.run(sessionId, () => orig.apply(sock, args));
    };
    // Every operation the checker engine can fire through a node.
    ["onWhatsApp", "getBusinessProfile", "fetchStatus", "profilePictureUrl", "presenceSubscribe"].forEach(wrap);
}

// ── Session directory generator ───────────────────────────────
const isSystemSessionType = (t) => String(t || "").toLowerCase() === "otp" || String(t || "").toLowerCase() === "system";
const SESSION_DIR = (id, isSystem = false) => path.join(config.DATA_ROOT, `${isSystem ? "system_wa_" : "session_"}${id}`);

// ── Notify Admins (Web Bell + Console + WhatsApp) ─────────────
function notifyAdmins(text, type = "info", sendWa = true) {
    console.log(`🔔 [WA Alert] ${text}`);
    if (state.pushNotification) state.pushNotification(text, type);
    if (sendWa) notifyAdminsWA(text).catch(() => {});
}

// ── Start / Restore a WhatsApp session ────────────────────────
async function startSession(sessionId, displayName, requesterInfo, sessionType = "public", silent = false) {
    if (_shuttingDown) return;
    if (state.sessions[sessionId]?.status === "Connecting" ||
        state.sessions[sessionId]?.status === "Connected") {
        return;
    }

    const isSystem = isSystemSessionType(sessionType);
    const sessDir = SESSION_DIR(sessionId, isSystem);

    try {
        const baileys = await loadBaileys();
        const makeWASocket = baileys.default || baileys.makeWASocket;
        const { useMultiFileAuthState, fetchLatestBaileysVersion, makeCacheableSignalKeyStore, Browsers } = baileys;
        const usePG = pgState.active();
        let authState, saveCreds;
        if (usePG) {
            const pgAuth = await pgState.makeWAAuth(sessionId, isSystem);
            authState = pgAuth.state;
            saveCreds = pgAuth.saveCreds;
        } else {
            const mf = await useMultiFileAuthState(sessDir);
            authState = mf.state;
            saveCreds = mf.saveCreds;
        }
        const { version } = await fetchLatestBaileysVersion();
        
        // Proxy Pool Logic: one sticky residential proxy per WA node/session.
        const dynConfig = config.dynamic;
        let agent = undefined;
        let proxyInfo = null;
        if (dynConfig.ENABLE_PROXY) {
            proxyInfo = proxyManager.getProxyForSession(sessionId);
            if (proxyInfo?.url) {
                agent = proxyManager.createAgent(proxyInfo.url);
                console.log(`🛡️ [WA] Proxy assigned for ${sessionId}: ${proxyInfo.masked}`);
            } else {
                console.warn(`⚠️ [WA] Proxy enabled but no valid proxy found for ${sessionId}`);
            }
        }

        const sock = makeWASocket({
            version,
            logger: silentLogger,
            auth: {
                creds: authState.creds,
                keys: makeCacheableSignalKeyStore(authState.keys, silentLogger),
            },
            browser: Browsers?.macOS ? Browsers.macOS("Chrome") : config.WA_BROWSER,
            printQRInTerminal: false,
            syncFullHistory: false,
            markOnlineOnConnect: false,
            enableAutoSessionRecreation: true,
            connectTimeoutMs: 60_000,
            defaultQueryTimeoutMs: 60_000,
            keepAliveIntervalMs: 20_000,
            retryRequestDelayMs: 2000,
            agent: agent,
        });

        // Anti-ban request shaping for every WA call this node makes.
        applySafetyGate(sock, sessionId);

        // Register in state
        state.setSession(sessionId, {
            sock,
            name: displayName,
            status: "Connecting",
            owner: requesterInfo.id,
            type: sessionType,
            isSystem,
            startedAt: Date.now(),
            proxyId: proxyInfo?.id || null,
            proxy: proxyInfo?.masked || null,
        });

        sock.ev.on("creds.update", saveCreds);

        // Log WhatsApp server ACKs (errors / delivery) & message status transitions
        if (sock.ws && typeof sock.ws.on === "function") {
            sock.ws.on("CB:ack,class:message", (node) => {
                const msgId = node?.attrs?.id;
                const err = node?.attrs?.error;
                if (msgId) _settleAck(msgId, err || null);
                if (err) {
                    console.error(`⚠️ [WA ACK ERROR] [${sessionId}] id=${msgId} to=${node.attrs.from || "?"} error=${err} attrs=${JSON.stringify(node.attrs)}`);
                } else if (isSystem) {
                    console.log(`📨 [WA ACK] [${sessionId}] id=${msgId} to=${node?.attrs?.from || "?"} type=${node?.attrs?.type || "ok"}`);
                }
            });
        }
        sock.ev.on("messages.update", (updates) => {
            if (!isSystem) return;
            for (const u of updates || []) {
                if (u?.key?.fromMe && u?.update?.status != null) {
                    console.log(`📬 [WA MSG STATUS] [${sessionId}] id=${u.key.id} to=${u.key.remoteJid} status=${u.update.status}`);
                }
            }
        });

        // ── Connection Update ─────────────────────────────────
        sock.ev.on("connection.update", async (update) => {
            const { connection, lastDisconnect, reachoutTimeLock } = update;

            if (reachoutTimeLock?.isActive) {
                const ends = reachoutTimeLock.timeEnforcementEnds ? new Date(reachoutTimeLock.timeEnforcementEnds).toISOString() : "unknown";
                const msg = `Reachout timelock active (${reachoutTimeLock.enforcementType || "restricted"}) until ${ends}`;
                console.warn(`⏳ [WA] [${sessionId}] ${msg}`);
                if (isSystem) saveSystemWaMeta(sessionId, requesterInfo.id, sessionType, { lastError: msg });
                else saveSessionMeta(sessionId, requesterInfo.id, sessionType, { lastError: msg });
                notifyAdmins(`⏳ ${sessionId}: ${msg}`, "error", false);
            }

            if (connection === "open") {
                _clearReconnect(sessionId);
                sock._openedAt = Date.now();
                state.setSession(sessionId, { status: "Connected", isSystem, connectedAt: Date.now(), proxyId: proxyInfo?.id || null, proxy: proxyInfo?.masked || null });
                if (proxyInfo?.url) proxyManager.markProxyResult(proxyInfo.url, true, Date.now() - (state.sessions[sessionId]?.startedAt || Date.now()));
                const metaExtra = { proxyId: proxyInfo?.id || null, proxy: proxyInfo?.masked || null, banFlag: false, bannedAt: null, lastError: null };
                if (isSystem) saveSystemWaMeta(sessionId, requesterInfo.id, sessionType, metaExtra);
                else saveSessionMeta(sessionId, requesterInfo.id, sessionType, metaExtra);
                if (usePG) pgState.flushSession(sessionId).catch(() => {});
                console.log(`✅ [WA] ${isSystem ? "System/OTP" : "Node"} Active [${sessionId}] (${sock.user?.id || "unknown"}${sock.user?.lid ? " / lid=" + sock.user.lid : ""})`);

                // Never blast an immediate cold WhatsApp DM when linking/opening; push to web bell only.
                if (!silent) {
                    notifyAdmins(`🟢 ${isSystem ? "System OTP Sender" : "Node"} Online: ${sessionType.toUpperCase()} (${sessionId}) by ${requesterInfo.name}`, "success", false);
                }

                // Read-only reachout timelock check on system/OTP senders after initial sync settles.
                if (isSystem && typeof sock.fetchAccountReachoutTimelock === "function") {
                    setTimeout(async () => {
                        try {
                            if (_shuttingDown || state.sessions[sessionId]?.sock !== sock) return;
                            const tl = await sock.fetchAccountReachoutTimelock();
                            if (tl?.isActive) {
                                const ends = tl.timeEnforcementEnds ? new Date(tl.timeEnforcementEnds).toISOString() : "unknown";
                                const msg = `WhatsApp reachout timelock active (${tl.enforcementType || "restricted"}) until ${ends}`;
                                console.warn(`⏳ [WA] System/OTP [${sessionId}] ${msg}`);
                                saveSystemWaMeta(sessionId, requesterInfo.id, sessionType, { lastError: msg });
                                notifyAdmins(`⏳ System OTP Sender ${sessionId}: ${msg}`, "error", false);
                            } else {
                                console.log(`🔓 [WA] System/OTP [${sessionId}] reachout timelock clear (${tl?.enforcementType || "DEFAULT"}).`);
                            }
                        } catch (_) {}
                    }, 4000).unref();
                }
            }

            if (connection === "close") {
                const rawErr = lastDisconnect?.error;
                const errMsg = String((rawErr && (rawErr.message || rawErr.data)) || "").toLowerCase();
                const errCode = rawErr?.output?.statusCode;
                if (_shuttingDown) {
                    _clearReconnect(sessionId);
                    state.removeSession(sessionId);
                    return;
                }
                const banned = errCode === DisconnectReason.forbidden
                    || (errCode === DisconnectReason.loggedOut && /ban|restrict|blocked/i.test(errMsg))
                    || (errCode === DisconnectReason.unavailableService && /ban|restrict|blocked/i.test(errMsg));
                // Only 401 loggedOut (device actually unlinked) permanently wipes creds.
                // 500 badSession / 440 connectionReplaced retry with backoff instead of deleting creds.
                const deadCreds = !banned && (errCode === DisconnectReason.loggedOut);

                if (proxyInfo?.url) proxyManager.markProxyResult(proxyInfo.url, false, 0, rawErr?.message || "connection closed");
                state.removeSession(sessionId);

                const dbSnap = getDB();
                const ownerId = (isSystem
                    ? dbSnap.systemWaMeta?.[sessionId]?.owner
                    : dbSnap.sessionMeta?.[sessionId]?.owner) || requesterInfo.id;

                if (banned) {
                    _clearReconnect(sessionId);
                    try {
                        const banExtra = { banFlag: true, bannedAt: new Date().toISOString(), lastError: String(rawErr?.message || "banned by WhatsApp").slice(0, 200) };
                        if (isSystem) saveSystemWaMeta(sessionId, ownerId, sessionType, banExtra);
                        else saveSessionMeta(sessionId, ownerId, sessionType, banExtra);
                    } catch (_) {}
                    console.error(`🚫 [WA] ${isSystem ? "System/OTP" : "Node"} ${sessionId} BLOCKED by WhatsApp (${errCode}): ${errMsg.slice(0, 150)}`);
                    if (state.pushUserNotification) {
                        state.pushUserNotification(ownerId, `🚫 Node ${sessionId} was blocked by WhatsApp (${errCode}). Remove it from Sessions and re-add once unblocked.`, "error");
                    }
                    notifyUserWA(ownerId, `🚫 *Node Blocked by WhatsApp*\n\nSession: \`${sessionId}\`\nCode: ${errCode}\nRemove it from Sessions before re-adding.`).catch(() => {});
                    notifyAdmins(`🚫 Node blocked by WhatsApp: ${sessionId} (${errCode})`, "error", !isSystem);
                } else if (deadCreds) {
                    _clearReconnect(sessionId);
                    _cleanupSession(sessionId);
                    if (isSystem) deleteSystemWaMeta(sessionId);
                    else deleteSessionMeta(sessionId);
                    if (usePG) pgState.dropWA(sessionId).catch(() => {});

                    console.error(`🔴 [WA] ${isSystem ? "System/OTP" : "Node"} ${sessionId} logged out (${errCode}: ${errMsg.slice(0, 150)}) — cleaned up.`);
                    notifyAdmins(`🔴 ${isSystem ? "System OTP Sender" : "Node"} Logged Out (${errCode}): ${sessionId} was unlinked by WhatsApp/phone.`, "error", !isSystem);
                } else {
                    const prev = _reconnectState[sessionId]?.tries || 0;
                    const tries = prev + 1;
                    const isReplaced = errCode === DisconnectReason.connectionReplaced;
                    const maxTries = isReplaced ? 4 : (Number(dynConfig.WA_MAX_RECONNECT_TRIES) || 9);
                    if (tries > maxTries) {
                        _clearReconnect(sessionId);
                        console.error(`❌ [WA] Node ${sessionId} gave up after ${maxTries} reconnect tries (${errCode}: ${errMsg.slice(0, 120)}).`);
                        notifyAdmins(`❌ Node offline: ${sessionId} gave up after ${maxTries} reconnect tries (${errCode}).`, "error", !isSystem);
                    } else {
                        const base = isReplaced ? 12000 : Math.max(Number(dynConfig.RECONNECT_DELAY) || 5000, 4000);
                        const delayMs = Math.min(base * Math.pow(1.8, tries - 1) + Math.floor(Math.random() * 3000), 120000);
                        _clearReconnect(sessionId);
                        _reconnectState[sessionId] = {
                            tries,
                            timer: setTimeout(async () => {
                                delete _reconnectState[sessionId];
                                if (!_shuttingDown) await startSession(sessionId, displayName, requesterInfo, sessionType, true);
                            }, delayMs),
                        };
                        console.log(`♻️ [WA] Node ${sessionId} dropped (${errCode}${errMsg ? ": " + errMsg.slice(0, 60) : ""}) — reconnect attempt ${tries}/${maxTries} in ${Math.round(delayMs / 1000)}s`);
                    }
                }
            }
        });

        // 🔥 NEW: AUTO-RESPONDER (ANTI-BAN MECHANISM) 🔥
        sock.ev.on("messages.upsert", async ({ messages, type }) => {
            if (type !== "notify") return;
            const msg = messages[0];
            
            // Ignore status broadcasts or messages from self
            if (!msg.message || msg.key.fromMe || msg.key.remoteJid === "status@broadcast") return;

            const liveConfig = config.dynamic;
            if (!isSystem && liveConfig.AUTO_RESPONDER) {
                try {
                    // Simulating human interaction: Mark as read
                    await sock.readMessages([msg.key]); 
                    
                    // Add a human-like delay before replying
                    setTimeout(async () => {
                        await sock.sendMessage(msg.key.remoteJid, { 
                            text: liveConfig.AUTO_RESPONDER_MSG 
                        }, { quoted: msg });
                        console.log(`🤖 [WA] Auto-Responder sent reply to ${msg.key.remoteJid}`);
                    }, 2500);
                } catch(e) {
                    // Ignore errors if message fails to send
                }
            }
        });

    } catch (err) {
        console.error(`❌ [WA] Failed to start node [${sessionId}]:`, err.message);
        state.removeSession(sessionId);
    }
}

// ── Request pairing code ──────────────────────────────────────
// WhatsApp lets the PAIRING DEVICE choose the code: Baileys generates it
// locally (never from WhatsApp's server) and the user types it into
// WhatsApp → Linked Devices → Pair. So instead of a random code we send the
// fixed branded code from config (CUSTOM_PAIRING_CODE, default "BLAZENXT" —
// must be exactly 8 chars, A-Z/0-9, or the library throws). The phone
// accepts exactly this value; config.PAIRING_BRAND ("BlazeNXT") is the
// label used in the messages that show the code.
async function requestPairingCode(sessionId, phoneNumber) {
    const sess = state.sessions[sessionId];
    if (!sess?.sock) throw new Error("Session socket not ready");
    const custom = config.CUSTOM_PAIRING_CODE;
    if (!custom || custom.length !== 8) {
        throw new Error(`CUSTOM_PAIRING_CODE must be exactly 8 characters (A-Z/0-9) — got "${custom || "(empty)"}". Check the env var or config.js.`);
    }
    return await sess.sock.requestPairingCode(phoneNumber.replace(/[^0-9]/g, ""), custom);
}

// ── Delete a session ──────────────────────────────────────────
async function deleteSession(sessionId) {
    const sess = state.sessions[sessionId];
    if (sess?.sock) {
        try { await sess.sock.logout(); } catch (_) {}
    }
    state.removeSession(sessionId);
    _cleanupSession(sessionId);
    if (pgState.active()) await pgState.dropWA(sessionId).catch(() => {});
    proxyManager.releaseProxy(sessionId);
    deleteSessionMeta(sessionId);
    deleteSystemWaMeta(sessionId);
}

function _cleanupSession(sessionId) {
    for (const dir of [SESSION_DIR(sessionId, false), SESSION_DIR(sessionId, true)]) {
        if (fs.existsSync(dir)) fs.rmSync(dir, { recursive: true, force: true });
    }
}

// ── Restore sessions (System/OTP WhatsApp + Checking Nodes) ───
async function loadSavedSessions() {
    const db = getDB();
    let migratedMeta = false;
    if (!db.systemWaMeta) { db.systemWaMeta = {}; migratedMeta = true; }

    // One-time migration: move any existing otp/system nodes out of sessionMeta/wa:
    // into separate systemWaMeta/syswa: storage without losing credentials.
    for (const sid of Object.keys(db.sessionMeta || {})) {
        const meta = db.sessionMeta[sid];
        if (meta && isSystemSessionType(meta.type)) {
            db.systemWaMeta[sid] = { ...meta, isSystem: true };
            delete db.sessionMeta[sid];
            migratedMeta = true;
            if (pgState.active()) await pgState.migrateToSystemWA(sid).catch(() => {});
        }
    }
    if (migratedMeta) saveDB(db);

    const restored = new Set();
    const stagger = async (sid, meta) => {
        if (restored.has(sid)) return;
        if (meta && meta.banFlag) {
            restored.add(sid);
            console.warn(`🚫 [WA] Skipping blocked node ${sid} (banned by WhatsApp).`);
            return;
        }
        restored.add(sid);
        await startSession(sid, "Saved", { id: meta.owner, name: "System" }, meta.type || "public", true);
        await new Promise(r => setTimeout(r, 1500));
    };

    if (pgState.active()) {
        // 1. Restore dedicated System/OTP WhatsApp sessions first (syswa:*)
        const sysIds = new Set(Object.keys(db.systemWaMeta || {}));
        const sysCredIds = new Set();
        try { for (const sid of await pgState.listSystemWASessions()) { sysIds.add(sid); sysCredIds.add(sid); } } catch (_) {}
        try {
            const entries = fs.readdirSync(config.DATA_ROOT);
            for (const entry of entries) {
                if (!entry.startsWith("system_wa_") || sysCredIds.has(entry.slice(10))) continue;
                const p = path.join(config.DATA_ROOT, entry);
                if (fs.lstatSync(p).isDirectory() && await pgState.importSessionDir(entry.slice(10), p, true)) {
                    sysIds.add(entry.slice(10)); sysCredIds.add(entry.slice(10));
                }
            }
        } catch (_) {}
        let sysCount = 0;
        for (const sid of sysIds) {
            if (!sysCredIds.has(sid)) continue;
            const meta = db.systemWaMeta[sid] || { owner: config.OWNER_ID, type: "otp", isSystem: true };
            await stagger(sid, meta);
            sysCount++;
        }

        // 2. Restore checking nodes (wa:*)
        const ids = new Set(Object.keys(db.sessionMeta || {}));
        const credIds = new Set();
        try { for (const sid of await pgState.listWASessions()) { ids.add(sid); credIds.add(sid); } } catch (_) {}
        try {
            const rows = new Set(await pgState.listWASessions());
            const entries = fs.readdirSync(config.DATA_ROOT);
            for (const entry of entries) {
                if (!entry.startsWith("session_") || rows.has(entry.slice(8))) continue;
                const p = path.join(config.DATA_ROOT, entry);
                if (!fs.lstatSync(p).isDirectory()) continue;
                if (await pgState.importSessionDir(entry.slice(8), p, false)) { ids.add(entry.slice(8)); credIds.add(entry.slice(8)); }
            }
        } catch (_) {}
        let n = 0, skipped = 0;
        for (const sid of ids) {
            if (!credIds.has(sid)) { skipped++; continue; }
            const meta = db.sessionMeta[sid] || { owner: config.OWNER_ID, type: "public" };
            await stagger(sid, meta);
            n++;
        }
        if (skipped > 0) {
            console.warn(`⚠️ [WA] ${skipped} saved node(s) have no stored credentials. Re-add them once via Sessions.`);
        }
        console.log(`✅ [WA] Restored ${sysCount} system/OTP node(s) and ${n} checking node(s) (Postgres).`);
        return;
    }

    // File mode
    let entries = [];
    try { entries = fs.readdirSync(config.DATA_ROOT); } catch (e) { console.error(`⚠️ [WA] Cannot read data dir: ${e.message}`); }
    for (const entry of entries) {
        const full = path.join(config.DATA_ROOT, entry);
        if (!fs.lstatSync(full).isDirectory()) continue;
        if (entry.startsWith("system_wa_")) {
            const sid = entry.replace("system_wa_", "");
            const meta = db.systemWaMeta?.[sid] || { owner: config.OWNER_ID, type: "otp", isSystem: true };
            await stagger(sid, meta);
        } else if (entry.startsWith("session_")) {
            const sid = entry.replace("session_", "");
            const meta = db.sessionMeta?.[sid] || { owner: config.OWNER_ID, type: "public" };
            await stagger(sid, meta);
        }
    }
    console.log(`✅ [WA] Restored auto-saved nodes.`);
}

// 🔥 ANTI-BAN WARMUP (Excludes System/OTP sender nodes) 🔥
async function warmupNodes() {
    const socks = Object.values(state.sessions)
        .filter(s => s.status === "Connected" && !isSystemSessionType(s.type))
        .map(s => s.sock);
    if (socks.length < 2) return { ok: false, msg: "Need at least 2 connected checking nodes to run warmup." };
    
    let sent = 0;
    for(let i = 0; i < socks.length; i++) {
        const sender = socks[i];
        const receiver = socks[(i + 1) % socks.length]; // Each node pings the next one
        
        if(sender.user && receiver.user) {
            // Get proper JID (WhatsApp ID)
            const jid = receiver.user.id.split(':')[0] + "@s.whatsapp.net";
            try {
                // Send a randomized warm-up ping
                const pingText = `Hello! Automated Warmup Ping. TS: ${Date.now()}`;
                await sender.sendMessage(jid, { text: pingText });
                sent++;
            } catch(e) {}
        }
    }
    return { ok: true, sent };
}

// ── Session listing for user self-management (bot + web) ──────
// Combines persisted metadata (db.sessionMeta — survives restarts) with the
// live in-memory status. Admins can pass any uid; users only ever see (and
// the callers only ever delete) their own nodes.
function listUserSessions(uid) {
    uid = Number(uid);
    const db = getDB();
    const combined = { ...(db.sessionMeta || {}), ...(db.systemWaMeta || {}) };
    const rows = [];
    for (const sid of Object.keys(combined)) {
        if (Number(combined[sid].owner) !== uid) continue;
        const meta = combined[sid];
        const live = state.sessions[sid];
        rows.push({
            sid,
            type: meta.type || live?.type || "private",
            isSystem: !!(meta.isSystem || isSystemSessionType(meta.type)),
            status: live?.status || (meta.banFlag ? "Blocked" : "Offline"),
            banFlag: !!meta.banFlag,
            connectedAt: meta.connectedAt || null,
            lastError: meta.lastError || null,
        });
    }
    for (const sid of Object.keys(state.sessions)) {
        const s = state.sessions[sid];
        if (Number(s.owner) !== uid || rows.some(r => r.sid === sid)) continue;
        rows.push({ sid, type: s.type || "private", isSystem: !!s.isSystem, status: s.status, banFlag: false, connectedAt: null, lastError: null });
    }
    return rows.sort((a, b) => String(b.connectedAt || "").localeCompare(String(a.connectedAt || "")));
}

function listAllSessions() {
    const db = getDB();
    const combined = { ...(db.sessionMeta || {}), ...(db.systemWaMeta || {}) };
    const rows = [];
    for (const sid of Object.keys(combined)) {
        const meta = combined[sid];
        const live = state.sessions[sid];
        rows.push({
            sid,
            owner: Number(meta.owner),
            type: meta.type || live?.type || "private",
            isSystem: !!(meta.isSystem || isSystemSessionType(meta.type)),
            status: live?.status || (meta.banFlag ? "Blocked" : "Offline"),
            banFlag: !!meta.banFlag,
            connectedAt: meta.connectedAt || null,
            lastError: meta.lastError || null,
        });
    }
    for (const sid of Object.keys(state.sessions)) {
        const s = state.sessions[sid];
        if (rows.some(r => r.sid === sid)) continue;
        rows.push({ sid, owner: Number(s.owner), type: s.type || "private", isSystem: !!s.isSystem, status: s.status, banFlag: false, connectedAt: null, lastError: null });
    }
    return rows.sort((a, b) => String(b.connectedAt || "").localeCompare(String(a.connectedAt || "")));
}

// ── System WhatsApp Messaging & Notifications (Telegram replacement) ──
function getSystemSock() {
    const db = getDB();
    const otpSocks = state.sortSocksByHealth(state.getOtpSocks ? state.getOtpSocks() : []);
    const admSocks = state.sortSocksByHealth(state.getAdminSocks ? state.getAdminSocks(db.admins || []) : []);
    const pubSocks = state.sortSocksByHealth(state.getPublicSocks());
    return otpSocks[0] || admSocks[0] || pubSocks[0] || null;
}

function resolveTargetPhone(phoneOrUid) {
    const raw = String(phoneOrUid || "").trim();
    if (!raw) return null;
    const db = getDB();
    // Numeric uid match in db.users
    if (/^\d+$/.test(raw) && db.users && db.users[Number(raw)]) {
        const p = db.users[Number(raw)].phone;
        return p ? String(p).replace(/[^0-9]/g, "") : null;
    }
    const clean = raw.replace(/[^0-9]/g, "");
    return clean.length >= 7 && clean.length <= 15 ? clean : null;
}

async function resolveWhatsAppJid(sock, cleanPhone) {
    const resList = await Promise.race([
        sock.onWhatsApp(cleanPhone),
        new Promise((_, rej) => setTimeout(() => rej(new Error("WhatsApp lookup timed out.")), 12000)),
    ]);
    const waRes = Array.isArray(resList) ? resList[0] : null;
    console.log(`🔎 [WA onWhatsApp] query=${cleanPhone} result=${JSON.stringify(waRes || null)}`);
    if (!waRes?.exists || !waRes?.jid) {
        throw new Error("This number is not registered on WhatsApp.");
    }
    return waRes.jid;
}

// Serialize outbound system WhatsApp sends with natural typing presence & spacing
let _sysSendQueue = Promise.resolve();
function enqueueSystemSend(task) {
    const run = _sysSendQueue.then(task, task);
    _sysSendQueue = run.catch(() => {});
    return run;
}

function waitForMessageAck(msgId, meta = {}, waitMs = 3500) {
    if (!msgId) return Promise.resolve({ ok: true });
    return new Promise((resolve, reject) => {
        const timer = setTimeout(() => {
            _ackWaiters.delete(msgId);
            resolve({ ok: true, timedOut: true });
        }, waitMs);
        _ackWaiters.set(msgId, { resolve, reject, timer, ...meta });
    });
}

function isCooling463(sock, jid) {
    const senderPhone = String(sock?.user?.id || "").split(":")[0].replace(/[^0-9]/g, "");
    const until = _ack463Cooldown.get(`${senderPhone}:${jid}`) || 0;
    return until > Date.now();
}

async function sendHumanLike(sock, jid, payload, timeoutMs = 15000) {
    return enqueueSystemSend(async () => {
        const openedAt = sock?._openedAt || 0;
        const settleLeft = 10000 - (Date.now() - openedAt);
        if (openedAt && settleLeft > 0 && settleLeft <= 10000) {
            await new Promise(r => setTimeout(r, settleLeft));
        }
        const cleanPayload = (payload && typeof payload.text === "string" && payload.linkPreview === undefined)
            ? { ...payload, linkPreview: null }
            : payload;
        const sent = await Promise.race([
            sock.sendMessage(jid, cleanPayload),
            new Promise((_, rej) => setTimeout(() => rej(new Error("WhatsApp send timed out. Try again.")), timeoutMs)),
        ]);
        const msgId = sent?.key?.id;
        const senderPhone = String(sock?.user?.id || "").split(":")[0].replace(/[^0-9]/g, "");
        console.log(`📤 [WA Send] from=${sock.user?.id || "?"} to=${jid} msgId=${msgId || "?"} status=${sent?.status ?? "?"}`);
        await waitForMessageAck(msgId, { senderPhone, targetJid: jid }, 3500);
        await new Promise(r => setTimeout(r, 350 + Math.floor(Math.random() * 400)));
        return sent;
    });
}

async function sendWhatsAppMessage(phoneOrUid, text) {
    const cleanPhone = resolveTargetPhone(phoneOrUid);
    if (!cleanPhone) return { ok: false, reason: "no_phone" };
    const sock = getSystemSock();
    if (!sock) return { ok: false, reason: "no_system_node" };
    try {
        const jid = await resolveWhatsAppJid(sock, cleanPhone);
        if (isCooling463(sock, jid)) return { ok: false, reason: "cooldown_463" };
        await sendHumanLike(sock, jid, { text: String(text) }, 15000);
        return { ok: true, jid };
    } catch (err) {
        console.warn(`⚠️ [System WA] Message to +${cleanPhone} failed: ${err.message}`);
        return { ok: false, reason: err.message };
    }
}

async function sendWhatsAppDocument(phoneOrUid, buffer, fileName, mimetype = "text/plain", caption = "") {
    const cleanPhone = resolveTargetPhone(phoneOrUid);
    if (!cleanPhone) return { ok: false, reason: "no_phone" };
    const sock = getSystemSock();
    if (!sock) return { ok: false, reason: "no_system_node" };
    try {
        const jid = await resolveWhatsAppJid(sock, cleanPhone);
        await sendHumanLike(sock, jid, { document: buffer, fileName, mimetype, caption }, 20000);
        return { ok: true, jid };
    } catch (err) {
        console.warn(`⚠️ [System WA] Document to +${cleanPhone} failed: ${err.message}`);
        return { ok: false, reason: err.message };
    }
}

async function notifyUserWA(uid, text) {
    return sendWhatsAppMessage(Number(uid), text);
}

async function notifyAdminsWA(text) {
    const db = getDB();
    const phones = new Set();
    if (config.OWNER_PHONE) phones.add(String(config.OWNER_PHONE).replace(/[^0-9]/g, ""));
    for (const aid of (db.admins || [])) {
        const p = db.users?.[aid]?.phone;
        if (p) phones.add(String(p).replace(/[^0-9]/g, ""));
    }
    const results = [];
    for (const p of phones) {
        if (!p || p.length < 7) continue;
        results.push(await sendWhatsAppMessage(p, text));
    }
    return results;
}

async function notifyAllUsersWA(text) {
    const db = getDB();
    const phones = new Set();
    for (const u of Object.values(db.users || {})) {
        if (u && !u.banned && u.phone) {
            const p = String(u.phone).replace(/[^0-9]/g, "");
            if (p.length >= 7) phones.add(p);
        }
    }
    let sent = 0;
    for (const p of phones) {
        const r = await sendWhatsAppMessage(p, text);
        if (r.ok) sent++;
        await new Promise(r => setTimeout(r, 900));
    }
    return sent;
}

// ── Send WhatsApp Login OTP ──────────────────────────────────
async function sendWhatsAppOTP(phone, otp) {
    const cleanPhone = String(phone || "").replace(/[^0-9]/g, "");
    if (cleanPhone.length < 7 || cleanPhone.length > 15) {
        throw new Error("Invalid phone number. Include country code (7-15 digits).");
    }
    const sock = getSystemSock();
    if (!sock) {
        const err = new Error("No active WhatsApp sender node is connected right now. Connect a node in Sessions (via Admin Login) first.");
        err.code = "NO_NODE";
        throw err;
    }

    const jid = await resolveWhatsAppJid(sock, cleanPhone);

    const msg =
        `🔐 *${config.BRAND_NAME} Login Code*\n\n` +
        `Your OTP is: *${otp}*\n\n` +
        `⏳ Expires in 5 minutes.\n` +
        `Do not share this code with anyone.`;

    await sendHumanLike(sock, jid, { text: msg }, 15000);
    console.log(`📲 [WA OTP] Sent login code to +${cleanPhone}`);
    return { ok: true, jid };
}

module.exports = {
    startSession,
    requestPairingCode,
    deleteSession,
    loadSavedSessions,
    listUserSessions,
    listAllSessions,
    warmupNodes,
    closeAllSockets,
    sendWhatsAppOTP,
    sendWhatsAppMessage,
    sendWhatsAppDocument,
    notifyUserWA,
    notifyAdminsWA,
    notifyAllUsersWA,
};
