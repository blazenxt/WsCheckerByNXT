// ============================================================
//   WS CHECKER v6 | web_server.js
//   Express REST API — Dashboard Engine & Webhooks
// ============================================================

"use strict";

const express = require("express"); 
const cors    = require("cors"); 
const fs      = require("fs"); 
const path    = require("path");
const crypto  = require("crypto");

const config = require("./config");
const { OWNER_ID, PORT, WEB_SECRET } = config;
const { 
    getDB, saveDB, isAdmin, isVIP, isSub, isBanned, isOwner, setWebhook, setUserLang, 
    addSubscriber, removeSubscriber, addVIP, removeVIP, 
    banUser, unbanUser, addAdmin, removeAdmin, addOwner, removeOwner,
    getStats, makeApiKey, generateApiKey, getUidByApiKey, 
    setMaintenance, createVoucher, redeemVoucher, storageInfo, restoreDatabase,
    findUserByLogin, parseUid, resolveEffectiveUid, resolveUser, generateWebPass, verifyUserPassword, registerWebUser, changeUserPassword
} = require("./database");

const { warmupNodes, deleteSession, startSession, requestPairingCode, listUserSessions, listAllSessions } = require("./whatsapp");
const { runHumanChecker } = require("./checker");
const { checkTelegramTarget, batchCheckTelegram } = require("./tg_checker");
const state = require("./state");
const proxyManager = require("./proxy_manager");

function startServer() {
    const app = express(); 
    // Behind a reverse proxy (Render, Railway, nginx, Cloudflare) trust the first hop so
    // req.ip / rate-limits / login-lockouts see real client IPs, not the proxy's.
    if (process.env.TRUST_PROXY === "true" || config.isRailway || config.isRender) app.set("trust proxy", 1);
    app.use(cors()); 
    app.use(express.json({ limit: "15mb" })); // Increased limit for massive DB exports
    app.get('/manifest.json', (req,res)=>res.sendFile(path.join(__dirname,'manifest.json')));
    // Static app assets (logo, PWA icons, favicon) — whitelisted filenames only.
    app.get('/assets/:file', (req, res) => {
        const f = String(req.params.file||'');
        if (!/^[a-z0-9._-]+\.(png|svg|ico|jpg|jpeg|webp)$/i.test(f)) return res.status(400).end();
        res.type(path.extname(f).slice(1)).sendFile(path.join(__dirname, 'assets', f), (err) => {
            if (err && !res.headersSent) res.status(404).end();
        });
    });
    app.get('/sw.js', (req,res)=>res.type('application/javascript').sendFile(path.join(__dirname,'sw.js')));
    // Do NOT serve the project root. It may contain users.json, sessions, source files, etc.
    // ── 🧩 Multi-Page Web: one HTML page per route, assembled from index.html ──
    const mpa = require("./web_mpa");
    app.get("/app.js", (req, res) => { res.type("application/javascript"); res.send(mpa.js); });
    app.get("/app.css", (req, res) => { res.type("text/css"); res.send(mpa.css); });
    for (const r of mpa.routeList()) app.get(r.path, (req, res) => res.send(mpa.page(r.tab, r.path)));
    app.get("/share/:id", (req, res) => res.send(mpa.page(null, "/share")));

    // ── 🛡️ Lightweight API Rate Limiter ─────────────────────────────
    const rateBuckets = new Map();
    const apiUsage = new Map();
    function createRateLimiter(max = 600, windowMs = 60_000) {
        return (req, res, next) => {
            const key = `${req.ip || req.socket.remoteAddress}:${req.path}`;
            const now = Date.now();
            const bucket = rateBuckets.get(key) || { count: 0, reset: now + windowMs };
            if (bucket.reset < now) { bucket.count = 0; bucket.reset = now + windowMs; }
            bucket.count++;
            rateBuckets.set(key, bucket);
            if (bucket.count > max) return res.status(429).json({ ok: false, error: "Too many requests. Please slow down." });
            next();
        };
    }
    app.use('/api', createRateLimiter(600, 60_000));


    // ── 🔐 WEB AUTH HELPERS ─────────────────────────────────────────
    const TOKEN_TTL_MS = 7 * 24 * 60 * 60 * 1000;
    const HUMAN_TTL_MS = 2 * 60 * 1000;
    const humanChallenges = new Map();
    const loginFailures = new Map();

    function cleanupHumanChallenges() {
        const now = Date.now();
        for (const [id, ch] of humanChallenges.entries()) if (ch.exp < now) humanChallenges.delete(id);
    }
    function createHumanChallenge(req) {
        cleanupHumanChallenges();
        const a = crypto.randomInt(10, 49);
        const b = crypto.randomInt(10, 49);
        const op = crypto.randomInt(0, 2) === 0 ? "+" : "-";
        const answer = op === "+" ? a + b : a - b;
        const id = crypto.randomBytes(16).toString("base64url");
        const exp = Date.now() + HUMAN_TTL_MS;
        humanChallenges.set(id, { answer: String(answer), exp, ip: req.ip || req.socket.remoteAddress });
        const body = b64url({ id, exp });
        return { question: `${a} ${op} ${b} = ?`, token: `${body}.${sign(body)}`, expiresIn: HUMAN_TTL_MS / 1000 };
    }
    function verifyHumanChallenge(token, answer, req) {
        if (!token || answer === undefined || !String(token).includes(".")) return false;
        const [body, sig] = String(token).split(".");
        if (!body || !sig || sign(body) !== sig) return false;
        let payload;
        try { payload = JSON.parse(Buffer.from(body, "base64url").toString("utf8")); } catch (_) { return false; }
        if (!payload.id || payload.exp < Date.now()) return false;
        const ch = humanChallenges.get(payload.id);
        humanChallenges.delete(payload.id); // one-time use
        if (!ch || ch.exp < Date.now()) return false;
        const ip = req.ip || req.socket.remoteAddress;
        if (ch.ip && ip && ch.ip !== ip) return false;
        return String(answer).trim() === ch.answer;
    }
    function loginKey(req, uid) { return `${req.ip || req.socket.remoteAddress}:${uid || "unknown"}`; }
    function isLoginLocked(req, uid) {
        const rec = loginFailures.get(loginKey(req, uid));
        if (!rec) return false;
        if (rec.lockUntil && rec.lockUntil > Date.now()) return Math.ceil((rec.lockUntil - Date.now()) / 1000);
        if (rec.lockUntil) loginFailures.delete(loginKey(req, uid));
        return false;
    }
    function recordLoginFailure(req, uid) {
        const key = loginKey(req, uid);
        const rec = loginFailures.get(key) || { count: 0, lockUntil: 0 };
        rec.count++;
        if (rec.count >= 5) { rec.lockUntil = Date.now() + 10 * 60 * 1000; rec.count = 0; }
        loginFailures.set(key, rec);
    }
    function clearLoginFailures(req, uid) { loginFailures.delete(loginKey(req, uid)); }

    function b64url(obj) { return Buffer.from(JSON.stringify(obj)).toString("base64url"); }
    function sign(data) { return crypto.createHmac("sha256", WEB_SECRET).update(data).digest("base64url"); }
    const revokedSids = new Set();
    const deviceSessions = new Map();
    // Hydrate web login sessions from the DB document so that logged-in
    // devices (and their "log out all devices" state) survive redeploys.
    try {
        const _db = getDB();
        if (_db.meta && typeof _db.meta.webSessions === "object") {
            for (const uid of Object.keys(_db.meta.webSessions)) {
                const arr = _db.meta.webSessions[uid];
                const effUid = resolveEffectiveUid(_db, uid) || Number(uid);
                if (Array.isArray(arr) && effUid) deviceSessions.set(effUid, arr);
            }
        }
        for (const sid of Object.keys(state.sessions || {})) {
            const effOwner = resolveEffectiveUid(_db, state.sessions[sid]?.owner);
            if (effOwner) state.sessions[sid].owner = effOwner;
        }
    } catch (_) {}
    function persistDeviceSessions(uid) {
        try {
            const db = getDB();
            if (!db.meta) db.meta = {};
            db.meta.webSessions = db.meta.webSessions || {};
            db.meta.webSessions[String(uid)] = deviceSessions.get(uid) || [];
            saveDB(db);
        } catch (_) {}
    }
    function createToken(uid, sid = crypto.randomBytes(12).toString("base64url")) {
        const payload = { uid: Number(uid), sid, exp: Date.now() + TOKEN_TTL_MS, iat: Date.now() };
        const body = b64url(payload);
        return `${body}.${sign(body)}`;
    }
    function verifyToken(token) {
        if (!token || typeof token !== "string" || !token.includes(".")) return null;
        const [body, sig] = token.split(".");
        if (!body || !sig || sign(body) !== sig) return null;
        try {
            const payload = JSON.parse(Buffer.from(body, "base64url").toString("utf8"));
            if (!payload.uid || payload.exp < Date.now() || (payload.sid && revokedSids.has(payload.sid))) return null;
            const db = getDB();
            const uid = resolveEffectiveUid(db, payload.uid);
            if (!uid || !db.users[uid] || db.users[uid]?.banned) return null;
            return { uid, sid: payload.sid };
        } catch (_) { return null; }
    }
    function parseCookies(req) {
        return String(req.headers.cookie || "").split(';').reduce((acc, part) => {
            const i = part.indexOf('='); if (i > -1) acc[decodeURIComponent(part.slice(0,i).trim())] = decodeURIComponent(part.slice(i+1).trim());
            return acc;
        }, {});
    }
    function readToken(req) {
        const h = req.headers.authorization || "";
        if (h.startsWith("Bearer ")) return h.slice(7);
        const cookies = parseCookies(req);
        return req.headers["x-auth-token"] || req.body?.token || req.query?.token || cookies.auth_token;
    }
    function setAuthCookies(res, token, csrf) {
        const secure = process.env.NODE_ENV === 'production' ? '; Secure' : '';
        res.setHeader('Set-Cookie', [
            `auth_token=${encodeURIComponent(token)}; HttpOnly; SameSite=Strict; Path=/; Max-Age=${TOKEN_TTL_MS/1000}${secure}`,
            `csrf_token=${encodeURIComponent(csrf)}; SameSite=Strict; Path=/; Max-Age=${TOKEN_TTL_MS/1000}${secure}`
        ]);
    }
    function clearAuthCookies(res) {
        res.setHeader('Set-Cookie', ['auth_token=; HttpOnly; SameSite=Strict; Path=/; Max-Age=0', 'csrf_token=; SameSite=Strict; Path=/; Max-Age=0']);
    }
    function requireCsrf(req, res, next) {
        const original = req.originalUrl || req.url || "";
        // Login-like endpoints must work before a CSRF cookie exists.
        if (original.startsWith("/api/login") || original.startsWith("/api/register") || original.startsWith("/api/signup") || original.startsWith("/api/v1") || original.startsWith("/api/human-challenge")) return next();
        if (["GET", "HEAD", "OPTIONS"].includes(req.method)) return next();
        const cookies = parseCookies(req);
        const sent = req.headers['x-csrf-token'] || req.body?.csrfToken;
        if (!cookies.csrf_token || !sent || cookies.csrf_token !== sent) return res.status(403).json({ ok:false, error:"CSRF verification failed." });
        next();
    }
    function requireAuth(req, res, next) {
        const user = verifyToken(readToken(req));
        const uid = parseUid(user?.uid);
        if (!user || !uid || !getDB().users[uid]) return res.status(401).json({ ok: false, error: "Authentication required." });
        user.uid = uid;
        req.user = user;
        next();
    }
    function optionalAuth(req, _res, next) {
        req.user = verifyToken(readToken(req));
        next();
    }

    function isUnsafeWebhookHost(hostname) {
        const h = String(hostname || "").toLowerCase();
        if (["localhost", "127.0.0.1", "0.0.0.0", "::1"].includes(h)) return true;
        if (/^(10\.|192\.168\.|169\.254\.)/.test(h)) return true;
        if (/^172\.(1[6-9]|2\d|3[0-1])\./.test(h)) return true;
        if (/^fc|^fd/.test(h)) return true; // basic IPv6 ULA guard
        return false;
    }

    function assertSelfOrAdmin(req, res, uid) {
        const nUid = parseUid(uid);
        if (!nUid) {
            res.status(400).json({ ok: false, error: "Invalid UID." });
            return false;
        }
        if (!req.user || (Number(req.user.uid) !== nUid && !isAdmin(req.user.uid))) {
            res.status(403).json({ ok: false, error: "Forbidden." });
            return false;
        }
        return nUid;
    }

    function resolveAdminTarget(res, identifier) {
        const user = resolveUser(identifier);
        const uid = user ? parseUid(user.id) : null;
        if (!user || !uid) {
            res.status(404).json({ ok: false, error: "User not found." });
            return null;
        }
        return { user, uid };
    }

    // ── 👑 ADMIN AUTH GUARD ─────────────────────────────────────────
    function requireAdmin(req, res, next) {
        const user = verifyToken(readToken(req));
        const uid = parseUid(user?.uid);
        if (!user || !uid || !getDB().users[uid] || !isAdmin(uid)) return res.status(403).json({ ok: false, error: "Admin access required." });
        user.uid = uid;
        req.user = user;
        req.adminUid = uid;
        next();
    }
    function requireOwner(req, res, next) {
        const user = verifyToken(readToken(req));
        const uid = parseUid(user?.uid);
        if (!user || !uid || !getDB().users[uid] || !isOwner(uid)) return res.status(403).json({ ok: false, error: "Owner access required." });
        user.uid = uid;
        req.user = user;
        next();
    }

    function ensureFeatureDB(db) {
        if (!db.meta) db.meta = {};
        if (!db.meta.auditLogs) db.meta.auditLogs = [];
        if (!db.meta.plans) db.meta.plans = { Free:{limit:config.dynamic.FREE_LIMIT}, PRO:{limit:config.dynamic.PRO_LIMIT}, VIP:{limit:config.dynamic.VIP_LIMIT} };
        if (!db.meta.webhookLogs) db.meta.webhookLogs = {};
        if (!db.meta.whiteLabel) db.meta.whiteLabel = { appName:"WS CHECKER", poweredBy:"Powered by WS CHECKER", support:"@FORURSUPPORT" };
        if (!db.meta.security) db.meta.security = { sessionTtlDays: 7 };
        if (!db.meta.shares) db.meta.shares = {};
        if (!Array.isArray(db.meta.tickets)) db.meta.tickets = [];
        if (!Array.isArray(db.meta.incidents)) db.meta.incidents = [];
        if (!db.meta.uptimeDays || typeof db.meta.uptimeDays !== "object") db.meta.uptimeDays = {};
        if (!db.meta.statusTrackingSince) db.meta.statusTrackingSince = new Date().toISOString().slice(0, 10);
        return db;
    }

    const STATUS_RANK = { operational: 0, maintenance: 1, degraded_performance: 2, partial_outage: 3, full_outage: 4 };
    function worseStatus(a, b) {
        return (STATUS_RANK[a] ?? 0) >= (STATUS_RANK[b] ?? 0) ? (a || "operational") : (b || "operational");
    }

    function computePlatformHealth(db) {
        const d = ensureFeatureDB(db);
        const sInfo = storageInfo();
        const maint = !!d.meta?.maintenance;
        const isWarmingUp = process.uptime() < 45;
        const allKeys = Object.keys(state.sessions || {});
        const anyConnected = allKeys.some(k => state.sessions[k]?.status === "Connected");
        const publicKeys = allKeys.filter(k => String((d.sessionMeta?.[k] || {}).type || state.sessions[k]?.type || "private").toLowerCase() === "public");
        const publicOnline = publicKeys.filter(k => state.sessions[k]?.status === "Connected").length;
        const activeIncidents = d.meta.incidents.filter(i => i && i.status !== "resolved");

        let nodesStatus = "operational";
        let nodesDesc = "Linked verification nodes operational";
        if (maint) {
            nodesStatus = "maintenance";
            nodesDesc = "Paused during scheduled maintenance";
        } else if (publicOnline > 0) {
            nodesStatus = "operational";
            nodesDesc = "Shared pool & linked nodes ready";
        } else if (publicKeys.length > 0 && !isWarmingUp) {
            nodesStatus = "partial_outage";
            nodesDesc = "Shared pool reconnecting; private nodes operational";
        } else if (anyConnected || isWarmingUp) {
            nodesStatus = "operational";
            nodesDesc = anyConnected ? "Linked verification nodes operational" : "Verification nodes initializing";
        } else {
            nodesStatus = "degraded_performance";
            nodesDesc = "Waiting for active verification node connection";
        }

        const compMap = {
            web: {
                id: "web",
                name: "Web Application & UI",
                description: "NGINX + PHP 8.2 dashboard and routing layer",
                status: maint ? "maintenance" : "operational",
            },
            api: {
                id: "api",
                name: "Verification API & Engine",
                description: "Express REST gateway and /api/v1 worker pipeline",
                status: maint ? "maintenance" : "operational",
            },
            tg: {
                id: "tg",
                name: "Telegram Checker Engine",
                description: maint ? "Paused during scheduled maintenance" : "Live username, channel, bot & invite verification",
                status: maint ? "maintenance" : "operational",
            },
            db: {
                id: "db",
                name: "Database & Persistence",
                description: sInfo.pgConnected ? "PostgreSQL synchronized primary store" : "Local file storage engine",
                status: (sInfo.pgConnected || sInfo.durable) ? "operational" : "degraded_performance",
            },
            nodes: {
                id: "nodes",
                name: "WhatsApp Execution Nodes",
                description: nodesDesc,
                status: nodesStatus,
            },
        };

        for (const inc of activeIncidents) {
            const impact = STATUS_RANK[inc.impact] !== undefined ? inc.impact : "degraded_performance";
            const targets = Array.isArray(inc.components) && inc.components.length ? inc.components : Object.keys(compMap);
            for (const cid of targets) {
                if (compMap[cid]) compMap[cid].status = worseStatus(compMap[cid].status, impact);
            }
        }

        let overall = maint ? "maintenance" : "operational";
        for (const c of Object.values(compMap)) {
            overall = worseStatus(overall, c.status);
        }
        for (const inc of activeIncidents) {
            overall = worseStatus(overall, inc.impact || "degraded_performance");
        }

        return { d, overall, maint, compMap, activeIncidents };
    }

    function recordHealthSnapshot() {
        const db0 = ensureFeatureDB(getDB());
        const today = new Date().toISOString().slice(0, 10);
        let migrated = false;
        if (!db0.meta.uptimeGraceCleanedV1) {
            db0.meta.uptimeGraceCleanedV1 = true;
            if ((db0.meta.incidents || []).length === 0 && db0.meta.uptimeDays?.[today]?.overall === "degraded_performance") {
                delete db0.meta.uptimeDays[today];
            }
            migrated = true;
        }
        const { d, overall, compMap } = computePlatformHealth(db0);
        const prev = d.meta.uptimeDays[today];
        const nextComp = {};
        for (const [k, v] of Object.entries(compMap)) {
            nextComp[k] = prev?.components?.[k] ? worseStatus(prev.components[k], v.status) : v.status;
        }
        const nextOverall = prev?.overall ? worseStatus(prev.overall, overall) : overall;
        const unchanged = !migrated && prev && prev.overall === nextOverall && JSON.stringify(prev.components) === JSON.stringify(nextComp);
        if (!unchanged) {
            d.meta.uptimeDays[today] = { overall: nextOverall, components: nextComp, updatedAt: new Date().toISOString() };
            const cutoff = new Date(Date.now() - 120 * 86400000).toISOString().slice(0, 10);
            for (const dayKey of Object.keys(d.meta.uptimeDays)) {
                if (dayKey < cutoff) delete d.meta.uptimeDays[dayKey];
            }
            saveDB(d);
        }
        return d;
    }

    function scoreForStatus(s) {
        if (s === "operational" || s === "maintenance") return 100;
        if (s === "degraded_performance") return 99.0;
        if (s === "partial_outage") return 95.0;
        if (s === "full_outage") return 0;
        return null;
    }

    function buildPublicStatusPayload() {
        const db = recordHealthSnapshot();
        const { overall, maint, compMap, activeIncidents } = computePlatformHealth(db);
        const todayStr = new Date().toISOString().slice(0, 10);
        const sinceStr = String(db.meta.statusTrackingSince || todayStr).slice(0, 10);
        const sinceMs = Date.parse(`${sinceStr}T00:00:00Z`);
        const todayMs = Date.parse(`${todayStr}T00:00:00Z`);
        const activeSpan = (Number.isFinite(sinceMs) && Number.isFinite(todayMs) && todayMs >= sinceMs)
            ? Math.min(90, Math.floor((todayMs - sinceMs) / 86400000) + 1)
            : 1;
        const days90 = [];
        for (let i = activeSpan - 1; i >= 0; i--) {
            const dt = new Date(todayMs - i * 86400000).toISOString().slice(0, 10);
            const rec = db.meta.uptimeDays[dt] || null;
            days90.push({
                date: dt,
                status: rec ? rec.overall : "no_data",
                components: rec?.components || null,
            });
        }

        const components = Object.values(compMap).map(c => {
            const series = days90.map(day => ({
                date: day.date,
                status: day.components?.[c.id] || (day.status === "no_data" ? "no_data" : day.status),
            }));
            const tracked = series.filter(x => x.status !== "no_data");
            const avg = tracked.length
                ? tracked.reduce((sum, x) => sum + (scoreForStatus(x.status) ?? 100), 0) / tracked.length
                : 100;
            return {
                id: c.id,
                name: c.name,
                description: c.description,
                status: c.status,
                uptimePct: avg.toFixed(2),
                trackedDays: tracked.length,
                days: series,
            };
        });

        const publicIncidents = (db.meta.incidents || [])
            .filter(i => i && i.id)
            .sort((a, b) => String(b.createdAt || "").localeCompare(String(a.createdAt || "")))
            .slice(0, 50)
            .map(i => ({
                id: i.id,
                title: i.title,
                impact: i.impact || "degraded_performance",
                status: i.status || "investigating",
                components: Array.isArray(i.components) ? i.components : [],
                createdAt: i.createdAt,
                updatedAt: i.updatedAt,
                resolvedAt: i.resolvedAt || null,
                updates: Array.isArray(i.updates) ? i.updates : [],
            }));

        return {
            ok: true,
            status: overall,
            maintenance: maint,
            trackingSince: db.meta.statusTrackingSince,
            checkedAt: new Date().toISOString(),
            components,
            days: days90,
            activeIncidents: activeIncidents.map(i => ({
                id: i.id,
                title: i.title,
                impact: i.impact,
                status: i.status,
                components: i.components || [],
                createdAt: i.createdAt,
                updatedAt: i.updatedAt,
                updates: i.updates || [],
            })),
            incidents: publicIncidents,
        };
    }

    setTimeout(() => { try { recordHealthSnapshot(); } catch (_) {} }, 46000);
    setInterval(() => { try { recordHealthSnapshot(); } catch (_) {} }, 5 * 60 * 1000).unref();
    function audit(actor, action, target = "", details = {}) {
        const db = ensureFeatureDB(getDB());
        db.meta.auditLogs.unshift({ id:Date.now(), ts:new Date().toISOString(), actor:Number(actor)||0, action, target:String(target||""), details });
        db.meta.auditLogs = db.meta.auditLogs.slice(0, 500);
        saveDB(db);
    }
    function userFeature(identifier) {
        const db = ensureFeatureDB(getDB());
        const resolved = resolveUser(identifier);
        const nUid = resolved ? parseUid(resolved.id) : parseUid(identifier);
        if (!nUid || !db.users[nUid]) return null;
        const id = String(nUid);
        const u = db.users[id];
        if (!u.savedLists) u.savedLists = [];
        if (!u.scanTemplates) u.scanTemplates = [];
        if (!u.files) u.files = [];
        if (!u.notes) u.notes = [];
        if (!u.apiKeys) u.apiKeys = [];
        return { db, u, id, uid: nUid };
    }
    if (!state.jobQueue) state.jobQueue = [];
    function startWebCheckJob(uid, numbers) {
        const nUid = Number(uid);
        const db = getDB();
        const dynConfig = config.dynamic;
        if (isBanned(nUid) && !isOwner(nUid)) {
            return { ok: false, status: 403, error: "Access denied. Your account is banned." };
        }
        if (db.meta?.maintenance && !isAdmin(nUid)) {
            return { ok: false, status: 503, error: "System is under maintenance. Try again later." };
        }
        if (state.isProcessing(nUid)) {
            return { ok: false, status: 409, error: "A check job is already running for your account." };
        }
        if (state.processingUsers.size >= (dynConfig.MAX_PARALLEL || 5)) {
            const job = enqueueCheckJob(nUid, numbers, "web");
            return { ok: true, queued: true, position: state.jobQueue.length, jobId: job.id };
        }

        let userLimit = dynConfig.FREE_LIMIT;
        if (isOwner(nUid) || isAdmin(nUid)) userLimit = 9999999;
        else if (String(dynConfig.SYSTEM_MODE || "subscription").toLowerCase() === "free") userLimit = dynConfig.VIP_LIMIT;
        else if (isVIP(nUid)) userLimit = dynConfig.VIP_LIMIT;
        else if (isSub(nUid)) userLimit = dynConfig.PRO_LIMIT;

        if (numbers.length > userLimit) {
            return { ok: false, status: 403, error: `Limit exceeded! Your tier allows up to ${userLimit} numbers per batch (sent ${numbers.length}).` };
        }

        const activeSocks = state.getActiveSocksForUser(nUid);
        if (activeSocks.length === 0) {
            return { ok: false, status: 400, error: "No active WhatsApp nodes available. Connect a node in Sessions first." };
        }

        state.addProcessing(nUid);
        state.initWebState(nUid, numbers.length);
        runHumanChecker(nUid, numbers, activeSocks).catch((err) => {
            console.error("❌ Checker crash:", err);
            state.removeProcessing(nUid);
        });
        return { ok: true, queued: false };
    }
    function enqueueCheckJob(uid, numbers, source = 'web') {
        const job = { id: crypto.randomBytes(8).toString('hex'), uid, numbers, source, status:'Queued', queuedAt:new Date().toISOString() };
        state.jobQueue.push(job);
        if (state.pushUserNotification) state.pushUserNotification(uid, `Job queued: ${numbers.length} numbers`, 'info');
        return job;
    }
    function processJobQueue() {
        try {
            const dyn = config.dynamic;
            while (state.jobQueue.length && state.processingUsers.size < (dyn.MAX_PARALLEL || 5)) {
                const job = state.jobQueue.shift();
                if (!job) break;
                if (state.isProcessing(job.uid)) { state.jobQueue.push(job); break; }
                const res = startWebCheckJob(job.uid, job.numbers);
                if (res.ok && !res.queued && state.pushUserNotification) {
                    state.pushUserNotification(job.uid, `Queued job started: ${job.numbers.length} numbers`, 'info');
                }
            }
        } catch(e) { console.error('Queue processor error:', e.message); }
    }
    setInterval(processJobQueue, 3000);


    // Maintenance Middleware
    app.use((req, res, next) => {
        const db = getDB();
        const publicDuringMaintenance = req.path === "/" || req.path === "/login" || req.path === "/signup" || req.path.includes('/api/login') || req.path.includes('/api/register') || req.path.includes('/api/signup') || req.path.includes('/api/status') || req.path.includes('/api/public-status') || req.path.includes('/api/sysinfo') || req.path.includes('/api/whitelabel');
        if (db.meta?.maintenance && !publicDuringMaintenance && !req.path.includes('/api/admin')) {
            const user = verifyToken(readToken(req));
            if (!user || !db.admins.includes(Number(user.uid))) {
                return res.status(503).json({ ok: false, error: "System is under maintenance. Please try again later." });
            }
        }
        next();
    });

    app.use('/api', requireCsrf);

    // ============================================================
    // 🔌 EXTERNAL B3AST API (FOR RESELLERS / OTHER SOFTWARES)
    // ============================================================
    app.get("/api/v1/check", async (req, res) => {
        const { key, number } = req.query;
        if (!key || !number) return res.status(400).json({ ok: false, error: "API Key and number required." });
        
        const uid = getUidByApiKey(key);
        if (!uid) return res.status(401).json({ ok: false, error: "Invalid API Key." });
        if (!isSub(uid)) return res.status(403).json({ ok: false, error: "PRO/VIP subscription required." });
        const safeNumber = String(number).replace(/[^0-9]/g, "");
        if (safeNumber.length < 7 || safeNumber.length > 15) return res.status(400).json({ ok: false, error: "Invalid number." });
        
        const socks = state.getActiveSocksForUser(uid);
        if(socks.length === 0) return res.status(500).json({ ok: false, error: "No active WhatsApp nodes available." });
        
        try {
            const sock = socks[Math.floor(Math.random() * socks.length)];
            const startCall = Date.now();
            
            const [waRes] = await Promise.race([
                sock.onWhatsApp(safeNumber),
                new Promise((_, rej) => setTimeout(() => rej(new Error("timeout")), 10000))
            ]);
            
            const latency = Date.now() - startCall;
            if (state.updateNodeHealth) state.updateNodeHealth(sock.user?.id || "node", latency);
            if (state.recordNodeResult) state.recordNodeResult(sock, true, latency);
            const usage = apiUsage.get(uid) || { today: new Date().toISOString().slice(0,10), requests:0, success:0, fail:0, lastRequest:null };
            const today = new Date().toISOString().slice(0,10); if (usage.today !== today) { usage.today=today; usage.requests=0; usage.success=0; usage.fail=0; }
            usage.requests++; usage.success++; usage.lastRequest = new Date().toISOString(); apiUsage.set(uid, usage);

            let isBiz = false, bizCategory = "N/A", dp = "No DP", about = "N/A";
            
            if (waRes?.exists) {
                // Deep Scraping for API
                try { 
                    const biz = await sock.getBusinessProfile(waRes.jid); 
                    if(biz) { isBiz = true; bizCategory = biz.category || "N/A"; } 
                } catch(e){}
                try { about = (await sock.fetchStatus(waRes.jid))?.status || "N/A"; } catch(e){}
                try { dp = await sock.profilePictureUrl(waRes.jid, 'image'); } catch(e){}
            }

            res.json({ 
                ok: true, 
                number: safeNumber, 
                exists: !!waRes?.exists, 
                isBusiness: isBiz,
                category: bizCategory,
                about: about,
                dp: dp
            });
        } catch(e) {
            const usage = apiUsage.get(uid) || { today: new Date().toISOString().slice(0,10), requests:0, success:0, fail:0, lastRequest:null };
            usage.requests++; usage.fail++; usage.lastRequest = new Date().toISOString(); apiUsage.set(uid, usage);
            res.status(500).json({ ok: false, error: "Node processing error or timeout." }); 
        }
    });


    app.post("/api/v1/batch-check", async (req, res) => {
        const { key, numbers } = req.body || {};
        if (!key || !Array.isArray(numbers)) return res.status(400).json({ ok:false, error:"API key and numbers[] required" });
        const uid = getUidByApiKey(key); if (!uid) return res.status(401).json({ ok:false, error:"Invalid API Key" });
        if (!isSub(uid)) return res.status(403).json({ ok:false, error:"PRO/VIP subscription required" });
        const safe = [...new Set(numbers.map(n=>String(n).replace(/[^0-9]/g,'')).filter(n=>n.length>=7&&n.length<=15))].slice(0, 100);
        const socks = state.getActiveSocksForUser(uid); if(!socks.length) return res.status(500).json({ ok:false, error:"No active nodes" });
        const results=[]; let i=0;
        async function worker(){ while(i<safe.length){ const n=safe[i++]; const sock=socks[i%socks.length]; try{ const [r]=await Promise.race([sock.onWhatsApp(n), new Promise((_,rej)=>setTimeout(()=>rej(new Error('timeout')),10000))]); results.push({number:n,exists:!!r?.exists}); if(state.recordNodeResult) state.recordNodeResult(sock,true,0); }catch(e){ results.push({number:n,error:'timeout/failed'}); if(state.recordNodeResult) state.recordNodeResult(sock,false,0); } } }
        await Promise.all(Array.from({length:Math.min(5,safe.length)}, worker));
        res.json({ ok:true, count:results.length, results });
    });

    // ── Live Telegram Checker API v1 (BLAZE- API Key Auth) ──
    app.get("/api/v1/tg/check", async (req, res) => {
        const key = String(req.query.key || req.headers["x-api-key"] || "").trim();
        const target = String(req.query.username || req.query.target || req.query.q || "").trim();
        if (!key || !target) return res.status(400).json({ ok: false, error: "API key and username/target are required." });
        const uid = getUidByApiKey(key);
        if (!uid) return res.status(401).json({ ok: false, error: "Invalid API Key." });
        if (!isSub(uid)) return res.status(403).json({ ok: false, error: "PRO/VIP subscription required." });
        const result = await checkTelegramTarget(target);
        res.json({ ok: true, ...result });
    });

    app.post("/api/v1/tg/batch-check", async (req, res) => {
        const { key, usernames, targets } = req.body || {};
        const list = Array.isArray(usernames) ? usernames : (Array.isArray(targets) ? targets : null);
        if (!key || !list) return res.status(400).json({ ok: false, error: "API key and usernames[] are required." });
        const uid = getUidByApiKey(key);
        if (!uid) return res.status(401).json({ ok: false, error: "Invalid API Key." });
        if (!isSub(uid)) return res.status(403).json({ ok: false, error: "PRO/VIP subscription required." });
        const capped = list.slice(0, 100);
        const results = await batchCheckTelegram(capped, { concurrency: 4 });
        res.json({ ok: true, count: results.length, results });
    });

    // ── Telegram Checker UI Endpoints (Public Single Preview + Auth Batch) ──
    const tgPreviewLimiter = createRateLimiter(30, 60_000);
    app.get("/api/tg/preview", tgPreviewLimiter, async (req, res) => {
        const target = String(req.query.target || req.query.username || "").trim();
        if (!target) return res.status(400).json({ ok: false, error: "Enter a @username or t.me/ link." });
        const result = await checkTelegramTarget(target);
        res.json({ ok: true, result });
    });

    app.post("/api/tg/batch", requireAuth, async (req, res) => {
        const uid = req.user.uid;
        const rawList = Array.isArray(req.body?.targets) ? req.body.targets : [];
        if (!rawList.length) return res.status(400).json({ ok: false, error: "Targets array is required." });
        const maxBatch = isAdmin(uid) || isVIP(uid) ? 250 : (isSub(uid) ? 100 : 25);
        const trimmed = rawList.map(x => String(x || "").trim()).filter(Boolean).slice(0, maxBatch);
        if (!trimmed.length) return res.status(400).json({ ok: false, error: "No valid targets provided." });

        const results = await batchCheckTelegram(trimmed, { concurrency: 4 });
        const db = ensureFeatureDB(getDB());
        if (!db.meta.tgHistory || typeof db.meta.tgHistory !== "object") db.meta.tgHistory = {};
        if (!Array.isArray(db.meta.tgHistory[String(uid)])) db.meta.tgHistory[String(uid)] = [];
        const registeredCount = results.filter(r => r.status === "registered" || r.status === "valid_invite").length;
        const availableCount = results.filter(r => r.status === "available").length;
        db.meta.tgHistory[String(uid)].unshift({
            id: `TG-${Date.now().toString(36).toUpperCase()}`,
            ts: new Date().toISOString(),
            total: results.length,
            registered: registeredCount,
            available: availableCount,
        });
        db.meta.tgHistory[String(uid)] = db.meta.tgHistory[String(uid)].slice(0, 30);
        if (db.users[uid]) db.users[uid].tgCount = (Number(db.users[uid].tgCount) || 0) + results.length;
        saveDB(db);
        res.json({ ok: true, limit: maxBatch, count: results.length, registered: registeredCount, available: availableCount, results });
    });

    app.get("/api/tg/history", requireAuth, (req, res) => {
        const db = ensureFeatureDB(getDB());
        const list = db.meta?.tgHistory?.[String(req.user.uid)] || [];
        res.json({ ok: true, history: list });
    });

    // ============================================================
    // 👤 PUBLIC / USER APIS (Web Dashboard UI)
    // ============================================================
    
    app.get("/api/human-challenge", (req, res) => {
        res.json({ ok: true, challenge: createHumanChallenge(req) });
    });

    app.get("/api/status", requireAuth, (req, res) => {
        const db = getDB();
        const uid = Number(req.user.uid);
        const isAdm = db.admins.includes(uid);
        const allSess = Object.keys(state.sessions).map(k => ({
            id: k,
            status: state.sessions[k].status,
            type: String((db.sessionMeta[k] || {}).type || state.sessions[k].type || "private").toLowerCase(),
            owner: Number((db.sessionMeta[k] || {}).owner || state.sessions[k].owner || 0),
            proxy: state.sessions[k].proxy || (db.sessionMeta[k] || {}).proxy || null,
            proxyId: state.sessions[k].proxyId || (db.sessionMeta[k] || {}).proxyId || null
        }));

        if (isAdm) {
            const sInfo = storageInfo();
            return res.json({
                ok: true,
                isAdmin: true,
                appInfo: state.APP_INFO,
                sessions: allSess,
                activeTasks: state.processingUsers.size,
                queue: (state.jobQueue || []).length,
                uptime: process.uptime(),
                systemMode: String(config.dynamic.SYSTEM_MODE || "subscription").toLowerCase(),
                maintenance: !!db.meta?.maintenance,
                storage: {
                    backend: sInfo.backend,
                    volumeMounted: sInfo.volumeMounted,
                    pgConnected: sInfo.pgConnected,
                    dataRootDurable: sInfo.dataRootDurable,
                    durable: sInfo.durable,
                    dataRoot: sInfo.dataRoot
                }
            });
        }

        const mySess = listUserSessions(uid);
        const myConnected = mySess.filter(s => s.status === "Connected").length;
        const publicPoolNodes = allSess.filter(s => s.status === "Connected" && s.type === "public").length;
        const myQueueCount = (state.jobQueue || []).filter(j => Number(j.uid) === uid).length;
        res.json({
            ok: true,
            isAdmin: false,
            myNodes: myConnected,
            myTotalNodes: mySess.length,
            publicPoolNodes,
            myQueueCount,
            myRunning: state.isProcessing(uid) ? 1 : 0,
            systemMode: String(config.dynamic.SYSTEM_MODE || "subscription").toLowerCase(),
            maintenance: !!db.meta?.maintenance
        });
    });

    // Shared "session issued" handler for every successful login path.
    // Sets the auth+CSRF cookies, records the device session and returns the
    // full user payload the web UI expects.
    function finalizeAuth(req, res, db, nUid, user) {
        const sid = crypto.randomBytes(12).toString("base64url");
        const token = createToken(nUid, sid);
        const csrfToken = crypto.randomBytes(16).toString("base64url");
        setAuthCookies(res, token, csrfToken);
        const sessions = deviceSessions.get(nUid) || [];
        sessions.unshift({ sid, ip: req.ip || req.socket.remoteAddress, ua: req.headers['user-agent'] || 'Unknown', lastLogin: new Date().toISOString() });
        deviceSessions.set(nUid, sessions.slice(0, 10));
        persistDeviceSessions(nUid);

        res.json({ 
            ok: true, 
            authMode: req.authMode || "password",
            csrfToken,
            user: { 
                id: nUid, 
                name: user.name, 
                username: user.username, 
                apiKey: user.apiKey, 
                webhookUrl: user.webhookUrl || null,
                lang: user.lang || "en",
                proExpiry: user.proExpiry,
                vipExpiry: user.vipExpiry
            }, 
            systemMode: String(config.dynamic.SYSTEM_MODE || "subscription").toLowerCase(),
            isFreeMode: String(config.dynamic.SYSTEM_MODE || "subscription").toLowerCase() === "free",
            isPro: isSub(nUid),
            isVIP: isVIP(nUid),
            isAdmin: isAdmin(nUid),
            isOwner: isOwner(nUid)
        });
    }

    app.post("/api/login", (req, res) => {
        const identifier = String(req.body?.identifier || req.body?.username || req.body?.uid || "").trim();
        const password = req.body?.password;
        const lockSubject = identifier.toLowerCase() || "unknown";
        const locked = isLoginLocked(req, lockSubject);
        if (locked) return res.status(429).json({ ok: false, message: `Too many login attempts. Try after ${locked}s.` });

        const db = getDB();
        const user = findUserByLogin(identifier);
        if (!user || !password || !verifyUserPassword(user, password) || user.banned) {
            recordLoginFailure(req, lockSubject);
            return res.status(401).json({ ok: false, message: "Invalid credentials or account is banned." });
        }
        clearLoginFailures(req, lockSubject);
        user.lastSeen = new Date().toISOString();
        saveDB(db);
        req.authMode = "password";
        finalizeAuth(req, res, db, Number(user.id), user);
    });

    function handleRegister(req, res) {
        const db = getDB();
        if (db.meta?.maintenance) {
            return res.status(503).json({ ok: false, message: "Registration is disabled during maintenance." });
        }
        const { username, password, name, email } = req.body || {};
        const created = registerWebUser({ username, password, name, email });
        if (!created.ok) return res.status(400).json({ ok: false, message: created.error });
        const user = created.user;
        audit(user.id, "user_register", user.username, { email: user.email || null });
        if (state.pushNotification) state.pushNotification(`New user registered: @${user.username}`, "info");
        req.authMode = "register";
        finalizeAuth(req, res, getDB(), Number(user.id), user);
    }
    app.post("/api/register", handleRegister);
    app.post("/api/signup", handleRegister);



    app.get("/api/me", requireAuth, (req, res) => {
        const db = getDB();
        const nUid = req.user.uid;
        const user = db.users[nUid];
        if (!user) return res.status(404).json({ ok: false, error: "User not found" });
        res.json({
            ok: true,
            user: {
                id: nUid,
                name: user.name,
                username: user.username,
                apiKey: user.apiKey,
                webhookUrl: user.webhookUrl || null,
                lang: user.lang || "en",
                proExpiry: user.proExpiry,
                vipExpiry: user.vipExpiry
            },
            systemMode: String(config.dynamic.SYSTEM_MODE || "subscription").toLowerCase(),
            isFreeMode: String(config.dynamic.SYSTEM_MODE || "subscription").toLowerCase() === "free",
            isPro: isSub(nUid),
            isVIP: isVIP(nUid),
            isAdmin: isAdmin(nUid),
            isOwner: isOwner(nUid)
        });
    });

    app.get("/api/security/sessions", requireAuth, (req, res) => {
        const sessions = (deviceSessions.get(req.user.uid) || []).map(s => ({ ...s, current: s.sid === req.user.sid }));
        res.json({ ok:true, sessions });
    });
    app.post("/api/security/logout-all", requireAuth, (req, res) => {
        const sessions = deviceSessions.get(req.user.uid) || [];
        sessions.forEach(s => revokedSids.add(s.sid));
        deviceSessions.set(req.user.uid, []);
        persistDeviceSessions(req.user.uid);
        clearAuthCookies(res);
        res.json({ ok:true });
    });

    app.post("/api/logout", requireAuth, (req, res) => { 
        if (req.user.sid) revokedSids.add(req.user.sid);
        const arr = (deviceSessions.get(req.user.uid) || []).filter(s => s.sid !== req.user.sid);
        deviceSessions.set(req.user.uid, arr);
        persistDeviceSessions(req.user.uid);
        clearAuthCookies(res); res.json({ ok:true });
    });

    app.get("/api/user/api-usage", requireAuth, (req, res) => {
        const db = getDB(); const u = db.users[req.user.uid] || {};
        res.json({ ok:true, apiKey:u.apiKey || null, usage: apiUsage.get(req.user.uid) || { today:new Date().toISOString().slice(0,10), requests:0, success:0, fail:0, lastRequest:null } });
    });

    app.post("/api/user/language", requireAuth, (req, res) => {
        const lang = String(req.body.lang || "en").slice(0, 8);
        setUserLang(req.user.uid, lang);
        audit(req.user.uid, 'language_update', req.user.uid, { lang });
        res.json({ ok: true, lang });
    });

    app.post("/api/user/change-password", requireAuth, (req, res) => {
        const { currentPassword, newPassword } = req.body || {};
        if (!newPassword || String(newPassword).length < 6) {
            return res.status(400).json({ ok: false, error: "New password must be at least 6 characters." });
        }
        const db = getDB();
        const u = db.users[req.user.uid];
        if (!u) return res.status(404).json({ ok: false, error: "User not found." });
        if ((u.passwordHash || u.web_pass) && !verifyUserPassword(u, currentPassword)) {
            return res.status(401).json({ ok: false, error: "Current password is incorrect." });
        }
        changeUserPassword(req.user.uid, newPassword);
        audit(req.user.uid, "password_change", req.user.uid);
        res.json({ ok: true });
    });

    app.post("/api/user/redeem-voucher", requireAuth, (req, res) => {
        const code = String(req.body?.code || "").trim().toUpperCase();
        if (!code) return res.status(400).json({ ok: false, error: "Voucher code is required." });
        const result = redeemVoucher(req.user.uid, code);
        if (!result) return res.status(400).json({ ok: false, error: "Invalid, expired, or already used voucher code." });
        audit(req.user.uid, "voucher_redeem", code, result);
        if (state.pushUserNotification) state.pushUserNotification(req.user.uid, `Activated ${result.type} for ${result.days} day(s)!`, "success");
        res.json({ ok: true, ...result });
    });

    app.get("/api/support/messages", requireAuth, (req, res) => {
        res.json({ ok: true, history: state.chats[String(req.user.uid)] || [] });
    });

    app.post("/api/support/send", requireAuth, (req, res) => {
        const text = String(req.body?.text || "").trim();
        if (!text) return res.status(400).json({ ok: false, error: "Message cannot be empty." });
        const uid = String(req.user.uid);
        const db = getDB();
        const u = db.users[req.user.uid] || {};
        if (!state.chats[uid]) state.chats[uid] = [];
        state.chats[uid].push({
            sender: "user",
            text,
            ts: new Date().toLocaleTimeString("en-IN", { timeZone: "Asia/Kolkata" }),
        });
        state.pushNotification(`Support message from ${u.name || u.username || uid}`, "info");
        res.json({ ok: true, history: state.chats[uid] });
    });

    app.post("/api/user/generate-api", requireAuth, (req, res) => {
        const uid = req.user.uid;
        if (!isSub(uid)) return res.status(403).json({ ok: false, error: "PRO/VIP required." });
        const expiry = req.body.expiry === "7" ? 7 : (req.body.expiry === "30" ? 30 : null);
        const key = generateApiKey(uid, expiry);
        if(key) res.json({ ok: true, apiKey: key, expiresInDays: expiry }); 
        else res.status(400).json({ok: false, error: "Failed to generate key."});
    });

    // ── Session Pairing via Web ──
    // type = "private" (runs only this user's checks — default) or "public"
    // (shared pool that other users without their own node can also use).
    app.post("/api/add-session", requireAuth, async (req, res) => {
        try {
            const { uid, phone, type } = req.body;
            if (!uid || !phone) return res.status(400).json({ ok: false, error: "Missing parameters." });
            const nUid = assertSelfOrAdmin(req, res, uid);
            if (!nUid) return;

            const num = String(phone).replace(/[^0-9]/g, "");
            const db = getDB();
            if (!db.users[nUid]) return res.status(404).json({ ok: false, error: "User not found." });
            const u = db.users[nUid].name || String(nUid);
            const sessionType = String(type || "").toLowerCase() === "public" ? "public" : "private";
            
            // Notify Admin Bell
            state.pushNotification(`Session Pairing Requested by ${u} (${sessionType})`, 'info');
            
            const slot = `s_${nUid}_${Date.now()}`;
            
            // Start Socket Process
            await startSession(slot, u, { id: nUid, name: u, username: db.users[nUid].username || "N/A" }, sessionType);
            
            // Wait for Baileys to Boot
            await new Promise(r => setTimeout(r, 6000));
            if (!state.sessions[slot]?.sock) return res.status(500).json({ ok: false, error: "Socket initialization failed." });
            
            // Request Pair Code
            const code = await requestPairingCode(slot, num);
            
            res.json({ ok: true, code, type: sessionType, brand: config.PAIRING_BRAND });
        } catch (e) { 
            res.status(500).json({ ok: false, error: e.message || "Failed to generate code." }); 
        }
    });

    // ── My Sessions — user self-service (list / delete / reconnect) ──
    app.get("/api/my-sessions", requireAuth, (req, res) => {
        const rawTarget = req.query.uid !== undefined && String(req.query.uid).trim() !== "" ? req.query.uid : req.user.uid;
        const target = assertSelfOrAdmin(req, res, rawTarget);
        if (!target) return;
        res.json({ ok: true, sessions: listUserSessions(target) });
    });

    app.delete("/api/session/:sid", requireAuth, async (req, res) => {
        const sid = String(req.params.sid || "");
        const row = listAllSessions().find(r => r.sid === sid);
        if (!row) return res.status(404).json({ ok: false, error: "Session not found." });
        if (row.owner !== req.user.uid && !isAdmin(req.user.uid)) return res.status(403).json({ ok: false, error: "You can only remove your own sessions." });
        try {
            await deleteSession(sid);
            res.json({ ok: true, sid });
        } catch (e) {
            res.status(500).json({ ok: false, error: e.message || "Failed to remove session." });
        }
    });

    app.post("/api/session/:sid/reconnect", requireAuth, async (req, res) => {
        const sid = String(req.params.sid || "");
        const row = listAllSessions().find(r => r.sid === sid);
        if (!row) return res.status(404).json({ ok: false, error: "Session not found." });
        if (row.owner !== req.user.uid && !isAdmin(req.user.uid)) return res.status(403).json({ ok: false, error: "You can only reconnect your own sessions." });
        if (row.status === "Blocked") return res.status(400).json({ ok: false, error: "This node is blocked by WhatsApp — remove it and re-add after the block lifts." });
        try {
            await startSession(sid, "User", { id: row.owner, name: "User" }, row.type, false);
            res.json({ ok: true, sid });
        } catch (e) {
            res.status(500).json({ ok: false, error: e.message || "Failed to reconnect." });
        }
    });

    app.get("/api/sysinfo", requireAuth, (req, res) => {
        const cpFile = path.join(__dirname, "COPYRIGHT.txt");
        const text = fs.existsSync(cpFile) ? fs.readFileSync(cpFile, "utf-8") : "© 2026 WS CHECKER v2";
        res.json({ ok: true, text });
    });

    // ── Webhook Save (User) ──
    app.post("/api/user/set-webhook", requireAuth, (req, res) => {
        const { webhook } = req.body;
        const nUid = req.user.uid;
        if (!webhook) return res.status(400).json({ ok: false, message: "Missing webhook URL" });
        let parsed;
        try { parsed = new URL(String(webhook)); } catch (_) { return res.status(400).json({ ok: false, message: "Invalid URL" }); }
        if (!["http:", "https:"].includes(parsed.protocol)) return res.status(400).json({ ok: false, message: "Only http/https URLs are allowed" });
        if (isUnsafeWebhookHost(parsed.hostname)) return res.status(400).json({ ok: false, message: "Unsafe webhook host" });
        if (!isSub(nUid)) return res.status(403).json({ ok: false, message: "PRO/VIP required" });
        setWebhook(nUid, parsed.toString());
        res.json({ ok: true, webhookUrl: parsed.toString() });
    });

    // ── Checker Controls ──
    app.get("/api/progress/:uid", requireAuth, (req, res) => {
        const nUid = assertSelfOrAdmin(req, res, req.params.uid);
        if (!nUid) return;
        res.json({ ok: true, progress: state.getWebState(nUid) || null, results: state.lastResults[nUid] || { reg: [], unreg: [], failed: [] } });
    });

    app.post("/api/start-check", requireAuth, (req, res) => {
        const rawUid = req.body.uid !== undefined && req.body.uid !== "" ? req.body.uid : req.user.uid;
        const uid = assertSelfOrAdmin(req, res, rawUid);
        if (!uid) return;
        if (!Array.isArray(req.body.numbers)) return res.status(400).json({ ok: false, error: "numbers must be an array" });
        const numbers = req.body.numbers.map(n => String(n).replace(/[^0-9]/g, "")).filter(n => n.length >= 7 && n.length <= 15);
        if (!numbers.length) return res.status(400).json({ ok: false, error: "No valid numbers" });
        const r = startWebCheckJob(uid, numbers);
        if (!r.ok) return res.status(r.status || 400).json({ ok: false, error: r.error });
        res.json(r);
    });

    app.post("/api/cancel/:uid", requireAuth, (req, res) => {
        const nUid = assertSelfOrAdmin(req, res, req.params.uid);
        if (!nUid) return;
        state.cancelUser(nUid);
        res.json({ ok: true });
    });

    app.post("/api/reset", requireAuth, (req, res) => {
        const rawUid = req.body.uid !== undefined && req.body.uid !== "" ? req.body.uid : req.user.uid;
        const uid = assertSelfOrAdmin(req, res, rawUid);
        if (!uid) return;
        if (isAdmin(req.user.uid) && req.body.global === true) {
            state.processingUsers.clear();
            Object.keys(global.webState || {}).forEach(k => { if (global.webState[k]) global.webState[k].status = "Cancelled"; });
        } else {
            state.cancelUser(uid);
            state.clearUserStep(uid);
        }
        res.json({ ok: true });
    });
    
    app.get("/api/history/:uid", requireAuth, (req, res) => {
        const nUid = assertSelfOrAdmin(req, res, req.params.uid);
        if (!nUid) return;
        res.json({ ok: true, history: getDB().history[nUid] || [] });
    });

    app.get("/api/resume-info/:uid", requireAuth, (req, res) => {
        const nUid = assertSelfOrAdmin(req, res, req.params.uid);
        if (!nUid) return;
        const file = path.join(config.DATA_ROOT, "job_state", `${nUid}.json`);
        if (!fs.existsSync(file)) return res.json({ ok:true, job:null });
        try { res.json({ ok:true, job: JSON.parse(fs.readFileSync(file, "utf8")) }); }
        catch (_) { res.json({ ok:true, job:null }); }
    });

    app.post("/api/resume-job", requireAuth, (req, res) => {
        const rawUid = req.body.uid !== undefined && req.body.uid !== "" ? req.body.uid : req.user.uid;
        const uid = assertSelfOrAdmin(req, res, rawUid);
        if (!uid) return;
        const file = path.join(config.DATA_ROOT, "job_state", `${uid}.json`);
        if (!fs.existsSync(file)) return res.status(404).json({ ok:false, error:"No resumable job" });
        let job; try { job = JSON.parse(fs.readFileSync(file, "utf8")); } catch (_) {}
        const numbers = (job?.remaining || []).map(n => String(n).replace(/[^0-9]/g, "")).filter(n => n.length >= 7 && n.length <= 15);
        if (!numbers.length) return res.status(400).json({ ok:false, error:"No remaining numbers" });
        const r = startWebCheckJob(uid, numbers);
        if (!r.ok) return res.status(r.status || 400).json({ ok: false, error: r.error });
        res.json({ ok:true, remaining:numbers.length, queued: !!r.queued });
    });
    

    // ── Feature Pack: Jobs, Lists, Templates, Audit, Plans, Webhooks, Shares ──
    app.get("/api/jobs", requireAuth, (req, res) => {
        const includeAll = req.query.scope === "all" && isAdmin(req.user.uid);
        const dir = path.join(config.DATA_ROOT, "job_state");
        const jobs = [];
        try { if (fs.existsSync(dir)) for (const f of fs.readdirSync(dir)) {
            if (!f.endsWith('.json')) continue; const uid = Number(f.replace('.json',''));
            if (uid !== req.user.uid && !includeAll) continue;
            try { jobs.push({ uid, ...JSON.parse(fs.readFileSync(path.join(dir,f),'utf8')) }); } catch(_){ }
        }} catch(_){ }
        const queued = (state.jobQueue || []).filter(j => Number(j.uid) === req.user.uid || includeAll);
        res.json({ ok:true, jobs, queued });
    });

    app.get("/api/lists", requireAuth, (req, res) => { const feat=userFeature(req.user.uid); if (!feat) return res.status(404).json({ok:false,error:"User not found."}); res.json({ok:true, lists:feat.u.savedLists}); });
    app.post("/api/lists", requireAuth, (req, res) => { const feat=userFeature(req.user.uid); if (!feat) return res.status(404).json({ok:false,error:"User not found."}); const {db,u}=feat; const nums=(req.body.numbers||[]).map(n=>String(n).replace(/[^0-9]/g,'')).filter(n=>n.length>=7&&n.length<=15); const list={id:crypto.randomBytes(8).toString('hex'), name:String(req.body.name||`List ${Date.now()}`), numbers:[...new Set(nums)], createdAt:new Date().toISOString()}; u.savedLists.unshift(list); saveDB(db); audit(req.user.uid,'list_create',list.id,{count:list.numbers.length}); res.json({ok:true,list}); });
    app.delete("/api/lists/:id", requireAuth, (req, res) => { const feat=userFeature(req.user.uid); if (!feat) return res.status(404).json({ok:false,error:"User not found."}); const {db,u}=feat; u.savedLists=u.savedLists.filter(x=>x.id!==req.params.id); saveDB(db); audit(req.user.uid,'list_delete',req.params.id); res.json({ok:true}); });

    app.get("/api/templates", requireAuth, (req, res) => { const feat=userFeature(req.user.uid); if (!feat) return res.status(404).json({ok:false,error:"User not found."}); res.json({ok:true, templates:feat.u.scanTemplates}); });
    app.post("/api/templates", requireAuth, (req, res) => { const feat=userFeature(req.user.uid); if (!feat) return res.status(404).json({ok:false,error:"User not found."}); const {db,u}=feat; const tpl={id:crypto.randomBytes(8).toString('hex'), name:String(req.body.name||'Template'), deepScan:req.body.deepScan!==false, speed:String(req.body.speed||'balanced'), createdAt:new Date().toISOString()}; u.scanTemplates.unshift(tpl); saveDB(db); audit(req.user.uid,'template_create',tpl.id,tpl); res.json({ok:true,template:tpl}); });

    app.get("/api/admin/audit", requireAdmin, (req, res) => { const db=ensureFeatureDB(getDB()); res.json({ok:true, logs:db.meta.auditLogs||[]}); });
    app.get("/api/admin/user/:uid", requireAdmin, (req, res) => {
        const resolved = resolveAdminTarget(res, req.params.uid);
        if (!resolved) return;
        const id = resolved.uid;
        const db = ensureFeatureDB(getDB());
        const u = resolved.user;
        const roles = {
            isOwner: isOwner(id),
            isAdmin: isAdmin(id),
            isVIP: isVIP(id),
            isPro: isSub(id),
            isBanned: isBanned(id),
        };
        const waSessions = listUserSessions(id);
        const tickets = (db.meta.tickets || [])
            .filter(t => Number(t.uid) === id)
            .sort((a, b) => String(b.updatedAt || b.createdAt).localeCompare(String(a.updatedAt || a.createdAt)))
            .slice(0, 15)
            .map(t => ({ id: t.id, subject: t.subject, category: t.category, status: t.status, createdAt: t.createdAt, updatedAt: t.updatedAt }));
        const devices = deviceSessions.get(id) || db.meta?.webSessions?.[String(id)] || [];
        const recentAudit = (db.meta.auditLogs || [])
            .filter(a => Number(a.actor) === id || String(a.target) === String(id))
            .slice(0, 15);
        const recentHistory = (db.history[id] || []).slice(0, 20);
        const safeUser = {
            ...u,
            hasPassword: !!(u.passwordHash || u.web_pass),
            passwordHash: undefined,
            web_pass: undefined,
        };
        res.json({
            ok: true,
            uid: id,
            user: safeUser,
            roles,
            history: recentHistory,
            waSessions,
            tickets,
            devices,
            recentAudit,
        });
    });
    app.post("/api/admin/user/:uid/notes", requireAdmin, (req, res) => {
        const resolved = resolveAdminTarget(res, req.params.uid);
        if (!resolved) return;
        const feat = userFeature(resolved.uid);
        if (!feat) return res.status(404).json({ ok: false, error: "User not found." });
        const { db, u } = feat;
        const text = String(req.body.text || "").trim();
        if (!text) return res.status(400).json({ ok: false, error: "Note text is required." });
        u.notes.unshift({ id: Date.now(), admin: req.user.uid, text, ts: new Date().toISOString() });
        saveDB(db);
        audit(req.user.uid, "admin_note", resolved.uid, { text });
        res.json({ ok: true, uid: resolved.uid, notes: u.notes });
    });
    app.delete("/api/admin/user/:uid/notes/:noteId", requireAdmin, (req, res) => {
        const resolved = resolveAdminTarget(res, req.params.uid);
        if (!resolved) return;
        const feat = userFeature(resolved.uid);
        if (!feat) return res.status(404).json({ ok: false, error: "User not found." });
        const { db, u } = feat;
        const before = u.notes.length;
        u.notes = u.notes.filter(n => String(n.id) !== String(req.params.noteId));
        if (u.notes.length === before) return res.status(404).json({ ok: false, error: "Note not found." });
        saveDB(db);
        audit(req.user.uid, "admin_note_delete", resolved.uid, { noteId: req.params.noteId });
        res.json({ ok: true, uid: resolved.uid, notes: u.notes });
    });
    app.post("/api/admin/user/:uid/reset-pass", requireAdmin, (req, res) => {
        const resolved = resolveAdminTarget(res, req.params.uid);
        if (!resolved) return;
        const pass = generateWebPass(resolved.uid);
        if (!pass) return res.status(404).json({ ok: false, error: "User not found." });
        audit(req.user.uid, "reset_web_pass", resolved.uid);
        res.json({ ok: true, uid: resolved.uid, password: pass });
    });
    app.post("/api/admin/user/:uid/payment", requireAdmin, (req, res) => {
        const resolved = resolveAdminTarget(res, req.params.uid);
        if (!resolved) return;
        const feat = userFeature(resolved.uid);
        if (!feat) return res.status(404).json({ ok: false, error: "User not found." });
        const { db, u } = feat;
        const amt = Number(req.body.amount);
        if (!Number.isFinite(amt) || amt < 0) return res.status(400).json({ ok: false, error: "Valid payment amount is required." });
        const currency = String(req.body.currency || "USD").trim().slice(0, 8).toUpperCase() || "USD";
        const method = String(req.body.method || "manual").trim().slice(0, 32) || "manual";
        const note = String(req.body.note || "").trim().slice(0, 200);
        if (!u.payments) u.payments = [];
        u.payments.unshift({ id: Date.now(), amount: amt, currency, method, note, ts: new Date().toISOString(), admin: req.user.uid });
        saveDB(db);
        audit(req.user.uid, "payment_record", resolved.uid, { amount: amt, currency, method });
        res.json({ ok: true, uid: resolved.uid, payments: u.payments });
    });
    app.post("/api/admin/user/:uid/revoke-keys", requireAdmin, (req, res) => {
        const resolved = resolveAdminTarget(res, req.params.uid);
        if (!resolved) return;
        const feat = userFeature(resolved.uid);
        if (!feat) return res.status(404).json({ ok: false, error: "User not found." });
        const { db, u } = feat;
        u.apiKey = null;
        u.apiKeys = (u.apiKeys || []).map(k => ({ ...k, active: false }));
        saveDB(db);
        audit(req.user.uid, "admin_revoke_keys", resolved.uid);
        res.json({ ok: true, uid: resolved.uid });
    });
    app.post("/api/admin/user/:uid/logout-devices", requireAdmin, (req, res) => {
        const resolved = resolveAdminTarget(res, req.params.uid);
        if (!resolved) return;
        const id = resolved.uid;
        const list = deviceSessions.get(id) || [];
        for (const d of list) {
            if (d?.sid) revokedSids.add(d.sid);
        }
        deviceSessions.set(id, []);
        persistDeviceSessions(id);
        audit(req.user.uid, "admin_force_logout", id, { revoked: list.length });
        res.json({ ok: true, uid: id, revoked: list.length });
    });
    app.post("/api/admin/user/:uid/ban-toggle", requireAdmin, (req, res) => {
        const resolved = resolveAdminTarget(res, req.params.uid);
        if (!resolved) return;
        if (isOwner(resolved.uid)) return res.status(403).json({ ok: false, error: "Cannot ban an Owner." });
        const db = getDB();
        const id = resolved.uid;
        db.users[id].banned = !db.users[id].banned;
        if (db.users[id].banned && !db.banned.includes(id)) db.banned.push(id);
        if (!db.users[id].banned) db.banned = db.banned.filter(x => Number(x) !== id);
        saveDB(db);
        audit(req.user.uid, "ban_toggle", id, { banned: db.users[id].banned });
        res.json({ ok: true, uid: id, banned: db.users[id].banned });
    });

    app.get("/api/admin/plans", requireAdmin, (req,res)=>{ const db=ensureFeatureDB(getDB()); res.json({ok:true,plans:db.meta.plans}); });
    app.post("/api/admin/plans", requireOwner, (req,res)=>{ const db=ensureFeatureDB(getDB()); db.meta.plans=req.body.plans||db.meta.plans; saveDB(db); audit(req.user.uid,'plans_update','plans',db.meta.plans); res.json({ok:true,plans:db.meta.plans}); });

    app.get("/api/admin/vouchers", requireAdmin, (req,res)=>{ const db=getDB(); res.json({ok:true,vouchers:db.vouchers||{}}); });
    app.post("/api/admin/vouchers/bulk", requireAdmin, (req,res)=>{ const type=String(req.body.type||"PRO").toUpperCase(); const days=Number(req.body.days||30); const count=Math.min(500, Math.max(1, Number(req.body.count||100))); const uses=Number(req.body.uses||1); const expiresAt=req.body.expiresAt?Number(req.body.expiresAt):null; const codes=[]; for(let i=0;i<count;i++) codes.push(createVoucher(type, days, uses, {expiresAt})); audit(req.user.uid,'voucher_bulk','vouchers',{type,days,count,uses,expiresAt}); res.json({ok:true,codes}); });
    app.post("/api/admin/vouchers/:code/disable", requireAdmin, (req,res)=>{ const db=getDB(); if(!db.vouchers[req.params.code]) return res.status(404).json({ok:false,error:'Not found'}); db.vouchers[req.params.code].disabled=true; saveDB(db); audit(req.user.uid,'voucher_disable',req.params.code); res.json({ok:true}); });
    app.get("/api/admin/vouchers-export", requireAdmin, (req,res)=>{ const db=getDB(); let csv='Code,Type,Days,Uses,Disabled,ExpiresAt,UsedBy\n'; Object.entries(db.vouchers||{}).forEach(([c,v])=>{csv += `${c},${v.type},${v.days},${v.uses},${!!v.disabled},${v.expiresAt||''},"${(v.usedBy||[]).join('|')}"\n`;}); res.type('text/csv').send(csv); });

    app.get("/api/webhook/logs", requireAuth, (req,res)=>{ const db=ensureFeatureDB(getDB()); res.json({ok:true,logs:db.meta.webhookLogs[String(req.user.uid)]||[]}); });
    app.post("/api/webhook/test", requireAuth, async (req,res)=>{ const db=ensureFeatureDB(getDB()); const u=db.users[req.user.uid]; if(!u?.webhookUrl) return res.status(400).json({ok:false,error:'Webhook URL not set'}); let ok=false, status=0, error=''; try{ const r=await fetch(u.webhookUrl,{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({event:'test',userId:req.user.uid,ts:new Date().toISOString()})}); ok=r.ok; status=r.status; }catch(e){ error=e.message; } const log={id:Date.now(),ts:new Date().toISOString(),ok,status,error,type:'test'}; if(!db.meta.webhookLogs[String(req.user.uid)]) db.meta.webhookLogs[String(req.user.uid)]=[]; db.meta.webhookLogs[String(req.user.uid)].unshift(log); saveDB(db); res.json({ok,log}); });

    app.post("/api/api-key/revoke", requireAuth, (req,res)=>{ const db=getDB(); if(db.users[req.user.uid]) db.users[req.user.uid].apiKey=null; saveDB(db); audit(req.user.uid,'api_key_revoke',req.user.uid); res.json({ok:true}); });
    app.post("/api/api-key/secondary", requireAuth, (req,res)=>{ if (!isSub(req.user.uid)) return res.status(403).json({ ok: false, error: "PRO/VIP required." }); const feat=userFeature(req.user.uid); if(!feat) return res.status(404).json({ok:false,error:"User not found."}); const {db,u}=feat; const days=req.body.expiry==="7"?7:(req.body.expiry==="30"?30:null); const key=makeApiKey(); u.apiKeys.unshift({key,createdAt:new Date().toISOString(),expiresAt:days?Date.now()+days*86400000:null,active:true}); saveDB(db); audit(req.user.uid,'api_key_secondary',req.user.uid,{days}); res.json({ok:true,key,expiresInDays:days}); });

    app.get("/api/files", requireAuth, (req,res)=>{ const feat=userFeature(req.user.uid); if(!feat) return res.status(404).json({ok:false,error:"User not found."}); res.json({ok:true,files:feat.u.files||[]}); });
    app.post("/api/share-result", requireAuth, (req,res)=>{ const db=ensureFeatureDB(getDB()); const id=crypto.randomBytes(8).toString('hex'); const payload={id,uid:req.user.uid,createdAt:new Date().toISOString(),expiresAt:Date.now()+86400000,results:state.lastResults[req.user.uid]||{reg:[],unreg:[],failed:[]}}; db.meta.shares[id]=payload; saveDB(db); audit(req.user.uid,'share_create',id); res.json({ok:true,id,url:`/share/${id}`}); });
    app.get("/api/share/:id", (req,res)=>{ const db=ensureFeatureDB(getDB()); if(db.meta?.featureFlags?.publicShare===false) return res.status(403).json({ok:false,error:'Public share disabled'}); const sh=db.meta.shares[req.params.id]; if(!sh||sh.expiresAt<Date.now()) return res.status(404).json({ok:false,error:'Share expired/not found'}); const {uid:_u,...safe}=sh; res.json({ok:true,share:safe}); });

    app.get("/api/whitelabel", (req,res)=>{ const db=ensureFeatureDB(getDB()); res.json({ok:true,whiteLabel:db.meta.whiteLabel}); });
    app.post("/api/admin/whitelabel", requireOwner, (req,res)=>{ const db=ensureFeatureDB(getDB()); db.meta.whiteLabel={...db.meta.whiteLabel,...req.body}; saveDB(db); audit(req.user.uid,'whitelabel_update','branding',db.meta.whiteLabel); res.json({ok:true,whiteLabel:db.meta.whiteLabel}); });


    app.post("/api/premium-request", requireAuth, (req, res) => { 
        const uid = req.user.uid;
        const db = getDB();
        const u = db.users[uid]?.name || db.users[uid]?.username || uid;
        state.pushNotification(`PRO Upgrade Requested by ${u} (ID: ${uid})`, 'gold');
        if (state.pushUserNotification) state.pushUserNotification(uid, "Upgrade request sent to admins.", "info");
        res.json({ ok: true }); 
    });

    // ============================================================
    // 👑 ADMIN APIS (V4.0 Advanced Features)
    // ============================================================
    
    // ── Owner System Mode ──
    app.post("/api/admin/system-mode", requireOwner, (req, res) => {
        const mode = String(req.body.mode || "").toLowerCase();
        if (!["free", "subscription"].includes(mode)) return res.status(400).json({ ok: false, error: "Mode must be free or subscription." });
        const ok = config.setDynamicConfig({ SYSTEM_MODE: mode });
        state.pushNotification(`System Mode changed to ${mode.toUpperCase()}`, 'gold');
        res.json({ ok, systemMode: mode });
    });

    // ── User Notification Center ──
    app.get("/api/notifications", requireAuth, (req, res) => res.json({ ok:true, notifs: state.userNotifications[String(req.user.uid)] || [] }));
    app.post("/api/notifications/clear", requireAuth, (req, res) => { state.userNotifications[String(req.user.uid)] = []; res.json({ ok:true }); });

    app.post("/api/admin/security", requireOwner, (req,res)=>{ const db=ensureFeatureDB(getDB()); const days=Math.max(1,Math.min(90,Number(req.body.sessionTtlDays||7))); db.meta.security.sessionTtlDays=days; saveDB(db); audit(req.user.uid,'security_update','sessionTtl',{days}); res.json({ok:true,security:db.meta.security}); });
    app.get("/api/admin/security-center", requireAdmin, (req,res)=>{ const db=ensureFeatureDB(getDB()); const suspects=Object.values(db.users||{}).filter(u=>u.banned||u.count>100000).map(u=>({id:u.id,name:u.name,banned:u.banned,count:u.count||0})); res.json({ok:true,suspects,audit:(db.meta.auditLogs||[]).slice(0,20),sessions:Object.fromEntries(deviceSessions),features:db.meta.featureFlags||{},security:db.meta.security}); });
    app.get("/api/admin/abuse", requireAdmin, (req,res)=>{ const db=getDB(); const suspects=Object.values(db.users||{}).filter(u=>u.banned||u.count>100000).map(u=>({id:u.id,name:u.name,banned:u.banned,count:u.count||0})); res.json({ok:true,suspects}); });
    app.get("/api/admin/feature-flags", requireAdmin, (req,res)=>{ const db=ensureFeatureDB(getDB()); if(!db.meta.featureFlags) db.meta.featureFlags={api:true,batchApi:true,webhooks:true,publicShare:true,proxyPool:true,pwa:true}; res.json({ok:true,features:db.meta.featureFlags}); });
    app.post("/api/admin/feature-flags", requireOwner, (req,res)=>{ const db=ensureFeatureDB(getDB()); db.meta.featureFlags={...(db.meta.featureFlags||{}),...(req.body.features||{})}; saveDB(db); audit(req.user.uid,'feature_flags','system',db.meta.featureFlags); res.json({ok:true,features:db.meta.featureFlags}); });
    app.post("/api/admin/backup-encrypted", requireOwner, (req,res)=>{ try{ const raw=Buffer.from(JSON.stringify(getDB())); const iv=crypto.randomBytes(12); const key=crypto.createHash('sha256').update(WEB_SECRET).digest(); const cipher=crypto.createCipheriv('aes-256-gcm',key,iv); const enc=Buffer.concat([cipher.update(raw),cipher.final()]); const tag=cipher.getAuthTag(); const out=Buffer.concat([iv,tag,enc]); const file=path.join(config.DATA_ROOT,`backup_${Date.now()}.enc`); fs.writeFileSync(file,out); audit(req.user.uid,'encrypted_backup','db',{file:path.basename(file)}); res.json({ok:true,file:path.basename(file)}); }catch(e){res.status(500).json({ok:false,error:e.message});} });
    app.post("/api/admin/backup-schedule", requireOwner, (req,res)=>{ const db=ensureFeatureDB(getDB()); db.meta.backupSchedule={enabled:!!req.body.enabled, intervalHours:Number(req.body.intervalHours||6), keep:Number(req.body.keep||10)}; saveDB(db); audit(req.user.uid,'backup_schedule','db',db.meta.backupSchedule); res.json({ok:true,schedule:db.meta.backupSchedule}); });
    app.post("/api/admin/backup-restore", requireOwner, (req,res)=>{ try{ const buf=Buffer.from(String(req.body.data||''),'base64'); const iv=buf.subarray(0,12), tag=buf.subarray(12,28), enc=buf.subarray(28); const key=crypto.createHash('sha256').update(WEB_SECRET).digest(); const dec=crypto.createDecipheriv('aes-256-gcm',key,iv); dec.setAuthTag(tag); const raw=Buffer.concat([dec.update(enc),dec.final()]); const parsed=JSON.parse(raw.toString('utf8')); restoreDatabase(parsed); audit(req.user.uid,'backup_restore','db'); res.json({ok:true}); }catch(e){res.status(400).json({ok:false,error:e.message});} });

    // ── Proxy Pool Management ──
    app.get("/api/admin/proxies", requireAdmin, (req, res) => {
        res.json({ ok: true, ...proxyManager.getProxyStatus() });
    });
    app.post("/api/admin/proxies/reload", requireAdmin, (req, res) => {
        audit(req.user.uid, 'proxy_reload', 'proxies');
        res.json({ ok: true, ...proxyManager.getProxyStatus() });
    });
    app.post("/api/admin/proxies/toggle", requireOwner, (req, res) => {
        const enabled = !!req.body.enabled;
        const ok = config.setDynamicConfig({ ENABLE_PROXY: enabled });
        audit(req.user.uid, 'proxy_toggle', 'proxies', { enabled });
        res.json({ ok, enabled, ...proxyManager.getProxyStatus() });
    });

    // ── Notifications System ──
    app.get("/api/admin/notifs/:adminUid", requireAdmin, (req, res) => res.json({ ok: true, notifs: state.notifications }));
    app.post("/api/admin/notifs/clear", requireAdmin, (req, res) => { state.notifications = []; res.json({ ok: true }); });

    // ── Web ↔ Telegram Support Chat System ──
    app.get("/api/admin/chats/:adminUid", requireAdmin, (req, res) => {
        const db = getDB();
        const chatList = Object.keys(state.chats).map(uid => ({
            uid, 
            name: db.users[uid]?.name || "Unknown User", 
            last: state.chats[uid][state.chats[uid].length - 1]
        })).sort((a,b) => new Date("1970/01/01 " + b.last.ts) - new Date("1970/01/01 " + a.last.ts)); // Sort by newest
        res.json({ ok: true, chats: chatList });
    });
    
    app.get("/api/admin/chat/:adminUid/:uid", requireAdmin, (req, res) => {
        res.json({ ok: true, history: state.chats[req.params.uid] || [] });
    });
    
    app.post("/api/admin/chat/send", requireAdmin, async (req, res) => {
        const { targetUid, text } = req.body;
        if (!state.chats[targetUid]) state.chats[targetUid] = [];
        state.chats[targetUid].push({ sender: 'admin', text, ts: new Date().toLocaleTimeString('en-IN', { timeZone: 'Asia/Kolkata' }) });
        if (state.pushUserNotification) state.pushUserNotification(targetUid, `Support Reply: ${String(text).slice(0, 80)}`, "info");
        res.json({ ok: true });
    });

    // ── Vouchers & Maintenance ──
    app.post("/api/admin/voucher", requireAdmin, (req, res) => {
        const { type, days, count } = req.body;
        const code = createVoucher(type || "PRO", days || 30, count || 1);
        res.json({ ok: true, code });
    });

    app.post("/api/admin/maintenance", requireAdmin, (req, res) => {
        const maintOn = !!req.body.state;
        setMaintenance(maintOn);
        const db = ensureFeatureDB(getDB());
        const now = new Date().toISOString();
        if (maintOn) {
            const existing = db.meta.incidents.find(i => i.autoMaintenance && i.status !== "resolved");
            if (!existing) {
                db.meta.incidents.unshift({
                    id: `INC-${Date.now().toString(36).toUpperCase()}`,
                    title: "Scheduled System Maintenance",
                    impact: "maintenance",
                    status: "in_progress",
                    components: ["web", "api", "nodes"],
                    autoMaintenance: true,
                    createdAt: now,
                    updatedAt: now,
                    resolvedAt: null,
                    updates: [{ ts: now, status: "in_progress", message: "Maintenance mode enabled by an administrator." }],
                });
            }
        } else {
            for (const inc of db.meta.incidents) {
                if (inc.autoMaintenance && inc.status !== "resolved") {
                    inc.status = "resolved";
                    inc.resolvedAt = now;
                    inc.updatedAt = now;
                    inc.updates = inc.updates || [];
                    inc.updates.unshift({ ts: now, status: "resolved", message: "Maintenance window completed. Systems returned to normal operation." });
                }
            }
        }
        saveDB(db);
        recordHealthSnapshot();
        state.pushNotification(`Maintenance Mode: ${maintOn ? 'ON' : 'OFF'}`, 'gold');
        res.json({ ok: true, maintenance: maintOn });
    });

    app.post("/api/admin/incidents", requireAdmin, (req, res) => {
        const db = ensureFeatureDB(getDB());
        const title = String(req.body?.title || "").trim().slice(0, 140);
        const message = String(req.body?.message || "").trim().slice(0, 1200);
        const impactRaw = String(req.body?.impact || "degraded_performance").trim();
        const statusRaw = String(req.body?.status || "investigating").trim();
        const allowedImpacts = ["degraded_performance", "partial_outage", "full_outage", "maintenance"];
        const allowedStatuses = ["investigating", "identified", "monitoring", "in_progress", "resolved"];
        if (!title || !message) return res.status(400).json({ ok: false, error: "Title and message are required." });
        const impact = allowedImpacts.includes(impactRaw) ? impactRaw : "degraded_performance";
        const status = allowedStatuses.includes(statusRaw) ? statusRaw : "investigating";
        const comps = Array.isArray(req.body?.components)
            ? req.body.components.map(String).filter(c => ["web", "api", "db", "nodes"].includes(c))
            : ["web", "api", "db", "nodes"];
        const now = new Date().toISOString();
        const inc = {
            id: `INC-${Date.now().toString(36).toUpperCase()}`,
            title,
            impact,
            status,
            components: comps.length ? comps : ["web", "api", "db", "nodes"],
            createdAt: now,
            updatedAt: now,
            resolvedAt: status === "resolved" ? now : null,
            updates: [{ ts: now, status, message }],
        };
        db.meta.incidents.unshift(inc);
        db.meta.incidents = db.meta.incidents.slice(0, 200);
        saveDB(db);
        recordHealthSnapshot();
        audit(req.user.uid, "incident_create", inc.id, { title, impact, status });
        res.json({ ok: true, incident: inc });
    });

    app.post("/api/admin/incidents/:id/update", requireAdmin, (req, res) => {
        const db = ensureFeatureDB(getDB());
        const inc = db.meta.incidents.find(i => i.id === req.params.id);
        if (!inc) return res.status(404).json({ ok: false, error: "Incident not found." });
        const message = String(req.body?.message || "").trim().slice(0, 1200);
        const statusRaw = String(req.body?.status || inc.status || "monitoring").trim();
        const allowedStatuses = ["investigating", "identified", "monitoring", "in_progress", "resolved"];
        const status = allowedStatuses.includes(statusRaw) ? statusRaw : inc.status;
        if (!message) return res.status(400).json({ ok: false, error: "Update message is required." });
        const now = new Date().toISOString();
        inc.status = status;
        inc.updatedAt = now;
        if (status === "resolved" && !inc.resolvedAt) inc.resolvedAt = now;
        if (status !== "resolved") inc.resolvedAt = null;
        inc.updates = Array.isArray(inc.updates) ? inc.updates : [];
        inc.updates.unshift({ ts: now, status, message });
        saveDB(db);
        recordHealthSnapshot();
        audit(req.user.uid, "incident_update", inc.id, { status });
        res.json({ ok: true, incident: inc });
    });

    app.delete("/api/admin/incidents/:id", requireAdmin, (req, res) => {
        const db = ensureFeatureDB(getDB());
        const before = db.meta.incidents.length;
        db.meta.incidents = db.meta.incidents.filter(i => i.id !== req.params.id);
        if (db.meta.incidents.length === before) return res.status(404).json({ ok: false, error: "Incident not found." });
        saveDB(db);
        recordHealthSnapshot();
        audit(req.user.uid, "incident_delete", req.params.id);
        res.json({ ok: true });
    });

    // ── Warmup & Sessions ──
    app.post("/api/admin/warmup", requireAdmin, async (req, res) => {
        const result = await warmupNodes();
        res.json(result);
    });

    app.post("/api/admin/del_session", requireAdmin, async (req, res) => {
        await deleteSession(req.body.sessionId).catch(()=>{}); 
        res.json({ ok: true });
    });

    // ── Admin Actions & Stats ──
    app.get("/api/admin/stats/:adminUid", requireAdmin, (req, res) => {
        res.json({ 
            ok: true, 
            ...getStats(),
            systemMode: String(config.dynamic.SYSTEM_MODE || "subscription").toLowerCase(), 
            nodeHealth: state.nodeHealth || {}, nodeMetrics: state.nodeMetrics || {}, proxyStatus: proxyManager.getProxyStatus(), 
            connectedSessions: Object.values(state.sessions).filter(s=>s.status==="Connected").length, 
            activeJobs: state.processingUsers.size, 
            uptime: process.uptime(), 
            memUsageMB: (process.memoryUsage().heapUsed/1024/1024).toFixed(1) 
        });
    });

    app.post("/api/admin/action", requireAdmin, (req, res) => {
        const { action, targetUid, days } = req.body || {};
        const resolved = resolveAdminTarget(res, targetUid);
        if (!resolved) return;
        const tUid = resolved.uid;
        if (["add_own", "rem_own"].includes(action) && !isOwner(req.user.uid)) {
            return res.status(403).json({ ok: false, error: "Only an Owner can modify Owner roles." });
        }
        if (action === "rem_own" && tUid === (parseUid(OWNER_ID) || 1)) {
            return res.status(403).json({ ok: false, error: "Cannot revoke primary Owner." });
        }
        if (action === "rem_own" && tUid === Number(req.user.uid)) {
            return res.status(403).json({ ok: false, error: "Cannot revoke your own Owner role." });
        }
        if (isOwner(tUid) && ["ban", "rem_adm"].includes(action)) {
            return res.status(403).json({ ok: false, error: "Cannot ban or revoke admin rights from an Owner." });
        }

        const nDays = Math.max(1, Number(days) || 30);
        const actions = {
            add_sub: () => addSubscriber(tUid, nDays),
            add_vip: () => addVIP(tUid, nDays),
            rem_sub: () => removeSubscriber(tUid),
            rem_vip: () => removeVIP(tUid),
            ban:     () => banUser(tUid),
            unban:   () => unbanUser(tUid),
            add_adm: () => addAdmin(tUid),
            rem_adm: () => removeAdmin(tUid),
            add_own: () => addOwner(tUid),
            rem_own: () => removeOwner(tUid),
        };
        const fn = actions[action];
        if (!fn) return res.status(400).json({ ok: false, error: "Unknown action." });
        fn();
        audit(req.user.uid, `admin_${action}`, tUid, { days: nDays });
        res.json({ ok: true, uid: tUid, username: resolved.user.username || null });
    });

    app.post("/api/admin/broadcast", requireAdmin, async (req, res) => {
        const db = getDB();
        const text = String(req.body?.text || "").trim();
        if (!text) return res.status(400).json({ ok: false, error: "Broadcast text required." });
        const uids = Object.keys(db.users);
        let sent = 0;
        for (const id of uids) { 
            if (state.pushUserNotification) {
                state.pushUserNotification(id, `Announcement: ${text}`, "gold");
                sent++;
            }
        }
        audit(req.user.uid, "broadcast", "all", { sent });
        res.json({ ok: true, sent });
    });

    app.get("/api/admin/users/:adminUid", requireAdmin, (req, res) => { 
        const db = getDB(); 
        res.json({ ok: true, users: db.users, owners: db.owners || [OWNER_ID], admins: db.admins, subs: db.subscribers, vips: db.vips, banned: db.banned || [] }); 
    });

    // ============================================================
    // 🎫 SUPPORT TICKET SYSTEM (User Isolated + Admin Desk)
    // ============================================================
    function findTicket(db, id) {
        const needle = String(id || "").trim().toUpperCase();
        return (db.meta?.tickets || []).find(t => String(t.id || "").toUpperCase() === needle) || null;
    }

    app.get("/api/tickets", requireAuth, (req, res) => {
        const db = ensureFeatureDB(getDB());
        const uid = Number(req.user.uid);
        const tickets = db.meta.tickets
            .filter(t => Number(t.uid) === uid)
            .sort((a, b) => String(b.updatedAt || b.createdAt).localeCompare(String(a.updatedAt || a.createdAt)));
        res.json({ ok: true, tickets });
    });

    app.get("/api/tickets/:id", requireAuth, (req, res) => {
        const db = ensureFeatureDB(getDB());
        const t = findTicket(db, req.params.id);
        if (!t) return res.status(404).json({ ok: false, error: "Ticket not found." });
        if (Number(t.uid) !== Number(req.user.uid) && !isAdmin(req.user.uid)) {
            return res.status(403).json({ ok: false, error: "Forbidden." });
        }
        res.json({ ok: true, ticket: t });
    });

    app.post("/api/tickets", requireAuth, (req, res) => {
        const db = ensureFeatureDB(getDB());
        const uid = Number(req.user.uid);
        const u = db.users[uid] || {};
        const subject = String(req.body?.subject || "").trim().slice(0, 140);
        const message = String(req.body?.message || "").trim().slice(0, 2000);
        const allowedCats = ["General", "Checking Nodes", "API & Webhooks", "Billing & Upgrades", "Bug Report"];
        const category = allowedCats.includes(String(req.body?.category || "")) ? String(req.body.category) : "General";
        const allowedPrio = ["low", "normal", "high"];
        const priority = allowedPrio.includes(String(req.body?.priority || "").toLowerCase()) ? String(req.body.priority).toLowerCase() : "normal";

        if (subject.length < 3 || message.length < 2) {
            return res.status(400).json({ ok: false, error: "Subject (min 3 chars) and message are required." });
        }

        const now = new Date().toISOString();
        const ticket = {
            id: "TKT-" + crypto.randomBytes(3).toString("hex").toUpperCase(),
            uid,
            username: u.username || String(uid),
            userName: u.name || u.username || "User",
            userEmail: u.email || null,
            subject,
            category,
            priority,
            status: "open",
            createdAt: now,
            updatedAt: now,
            messages: [{
                id: crypto.randomBytes(6).toString("hex"),
                sender: "user",
                authorId: uid,
                authorName: u.name || u.username || "User",
                text: message,
                ts: now,
            }],
        };

        db.meta.tickets.unshift(ticket);
        if (db.meta.tickets.length > 500) db.meta.tickets = db.meta.tickets.slice(0, 500);
        saveDB(db);
        audit(uid, "ticket_create", ticket.id, { subject, category, priority });
        if (state.pushNotification) {
            state.pushNotification(`New ${priority.toUpperCase()} ticket ${ticket.id} from @${ticket.username}: ${subject}`, "info");
        }
        res.json({ ok: true, ticket });
    });

    app.post("/api/tickets/:id/reply", requireAuth, (req, res) => {
        const db = ensureFeatureDB(getDB());
        const t = findTicket(db, req.params.id);
        if (!t) return res.status(404).json({ ok: false, error: "Ticket not found." });
        const uid = Number(req.user.uid);
        const userIsAdmin = isAdmin(uid);
        if (Number(t.uid) !== uid && !userIsAdmin) {
            return res.status(403).json({ ok: false, error: "Forbidden." });
        }

        const text = String(req.body?.message || req.body?.text || "").trim().slice(0, 2000);
        if (text.length < 1) return res.status(400).json({ ok: false, error: "Reply message cannot be empty." });

        const u = db.users[uid] || {};
        const asStaff = userIsAdmin && (Number(t.uid) !== uid || req.body?.asStaff === true);
        const now = new Date().toISOString();

        if (!Array.isArray(t.messages)) t.messages = [];
        t.messages.push({
            id: crypto.randomBytes(6).toString("hex"),
            sender: asStaff ? "staff" : "user",
            authorId: uid,
            authorName: asStaff ? ((u.name || u.username || "Staff") + " (Support)") : (u.name || u.username || "User"),
            text,
            ts: now,
        });
        t.status = asStaff ? "answered" : "open";
        t.updatedAt = now;
        saveDB(db);

        audit(uid, "ticket_reply", t.id, { asStaff });
        if (asStaff && state.pushUserNotification) {
            state.pushUserNotification(t.uid, `Reply received on ticket ${t.id}: ${t.subject}`, "info");
        } else if (!asStaff && state.pushNotification) {
            state.pushNotification(`Reply on ${t.id} from @${u.username || uid}`, "info");
        }
        res.json({ ok: true, ticket: t });
    });

    app.post("/api/tickets/:id/status", requireAuth, (req, res) => {
        const db = ensureFeatureDB(getDB());
        const t = findTicket(db, req.params.id);
        if (!t) return res.status(404).json({ ok: false, error: "Ticket not found." });
        const uid = Number(req.user.uid);
        const userIsAdmin = isAdmin(uid);
        if (Number(t.uid) !== uid && !userIsAdmin) {
            return res.status(403).json({ ok: false, error: "Forbidden." });
        }

        const nextStatus = String(req.body?.status || "").toLowerCase();
        const allowed = userIsAdmin ? ["open", "answered", "closed"] : ["open", "closed"];
        if (!allowed.includes(nextStatus)) {
            return res.status(400).json({ ok: false, error: "Invalid status." });
        }

        t.status = nextStatus;
        t.updatedAt = new Date().toISOString();
        saveDB(db);
        audit(uid, "ticket_status", t.id, { status: nextStatus });
        if (userIsAdmin && Number(t.uid) !== uid && state.pushUserNotification) {
            state.pushUserNotification(t.uid, `Ticket ${t.id} marked ${nextStatus.toUpperCase()}`, "info");
        }
        res.json({ ok: true, ticket: t });
    });

    app.get("/api/admin/tickets", requireAdmin, (req, res) => {
        const db = ensureFeatureDB(getDB());
        const tickets = [...db.meta.tickets].sort((a, b) =>
            String(b.updatedAt || b.createdAt).localeCompare(String(a.updatedAt || a.createdAt))
        );
        const counts = {
            total: tickets.length,
            open: tickets.filter(t => t.status === "open").length,
            answered: tickets.filter(t => t.status === "answered").length,
            closed: tickets.filter(t => t.status === "closed").length,
        };
        res.json({ ok: true, tickets, counts });
    });
    
    app.get("/api/public-status", (req, res) => {
        res.json(buildPublicStatusPayload());
    });

    // ── Safety Fallbacks ──
    app.use((req, res) => res.status(404).json({ ok: false, error: "Route not found." }));
    app.use((err, req, res, next) => {
        console.error("API Error:", err);
        res.status(500).json({ ok: false, error: "Internal Server Error" });
    });

    app.listen(PORT, "0.0.0.0", () => console.log(`\nWS CHECKER v2 API live on port ${PORT}!`));
}

module.exports = { startServer };
