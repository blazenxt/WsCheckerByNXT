// ============================================================
//   WS CHECKER v6 | database.js
//   Advanced Database: VIP Tiers, Webhooks, Rotating Backups
// ============================================================

"use strict";

const fs   = require("fs");
const path = require("path");
const crypto = require("crypto");
const config = require("./config");
const pgStore = require("./pg_store");

const PG_ENABLED = pgStore.enabled;
const DB_PATH = config.dataPath(config.DB_FILE);

// ── Default Schema ──────────────────────────────────────────
function defaultDB() {
    return {
        admins: [config.OWNER_ID],
        subscribers: [], // Normal PRO users
        vips: [],        // NEW: VIP / Reseller users
        users: {},
        sessionMeta: {},
        systemWaMeta: {},
        history: {},
        banned: [],
        dailyStats: {},
        vouchers: {},
        meta: { 
            version: 4, 
            maintenance: false, 
            createdAt: new Date().toISOString(),
            updatedAt: new Date().toISOString()
        },
    };
}

// ── Schema repair / migrations (shared by file + PG paths) ──
// Returns { db, changed } — changed=true when a repair modified the document.
function repairDB(db) {
    let changed = false;
    const now = Date.now();
    if (!db.admins) { db.admins = [config.OWNER_ID]; changed = true; }
    if (!db.subscribers) { db.subscribers = []; changed = true; }
    if (!db.vips) { db.vips = []; changed = true; }
    if (!db.users) { db.users = {}; changed = true; }
    if (!db.sessionMeta) { db.sessionMeta = {}; changed = true; }
    if (!db.systemWaMeta) { db.systemWaMeta = {}; changed = true; }
    if (!db.history) { db.history = {}; changed = true; }
    if (!db.banned) { db.banned = []; changed = true; }
    if (!db.vouchers) { db.vouchers = {}; changed = true; }
    if (!db.dailyStats) { db.dailyStats = {}; changed = true; }
    if (!db.meta) { db.meta = {}; changed = true; }
    if (db.meta.maintenance === undefined) { db.meta.maintenance = false; changed = true; }
    if (!db.meta.version) { db.meta.version = 5; changed = true; }

    // Auto-Expire PRO Users
    const subsBefore = db.subscribers.length;
    db.subscribers = db.subscribers.filter(uid => {
        const u = db.users[uid];
        return !(u && u.proExpiry && u.proExpiry < now);
    });
    if (db.subscribers.length !== subsBefore) changed = true;

    // Auto-Expire VIP Users
    const vipsBefore = db.vips.length;
    db.vips = db.vips.filter(uid => {
        const u = db.users[uid];
        return !(u && u.vipExpiry && u.vipExpiry < now);
    });
    if (db.vips.length !== vipsBefore) changed = true;

    return { db, changed };
}

// ── Rotating Auto-Backup System (file backend only) ─────────
// Creates a backup every 6 hours. The 3 most recent backups are kept.
// With Postgres the DB itself is the durable store, so file rotation is skipped.
if (!PG_ENABLED) {
    setInterval(() => {
        try {
            if (!fs.existsSync(DB_PATH)) return;
            if (fs.existsSync(DB_PATH + '.bak2')) fs.copyFileSync(DB_PATH + '.bak2', DB_PATH + '.bak3');
            if (fs.existsSync(DB_PATH + '.bak1')) fs.copyFileSync(DB_PATH + '.bak1', DB_PATH + '.bak2');
            fs.copyFileSync(DB_PATH, DB_PATH + '.bak1');
            console.log("💾 [DB] Rotating Auto-Backup Completed.");
        } catch(e) { console.error("❌ [DB] Backup Failed:", e.message); }
    }, 6 * 60 * 60 * 1000);
}

// ── Core Read/Write ─────────────────────────────────────────
let _saveTimer = null, _pendingDB = null;

function getDB() {
    // PostgreSQL backend (active when DATABASE_URL is set AND connected)
    if (PG_ENABLED && pgStore.ready) {
        const live = pgStore.getMemory();
        if (live && typeof live === "object") {
            const { changed } = repairDB(live);
            if (changed) pgStore.saveToPG(live); // persist expiry cleanup once
            return live;
        }
    }
    // File fallback: no DATABASE_URL, PG still connecting, or PG init failed.
    try {
        if (!fs.existsSync(DB_PATH)) {
            fs.writeFileSync(DB_PATH, JSON.stringify(defaultDB(), null, 2), "utf-8");
        }
        const raw = fs.readFileSync(DB_PATH, "utf-8");
        const db = JSON.parse(raw);
        repairDB(db);
        return db;
    } catch (err) {
        console.error("⚠️ Database read error, loading default.", err.message);
        return defaultDB();
    }
}

function saveDB(db) {
    try {
        // A synchronous save carries the freshest state. Any older snapshot
        // still waiting in the debounce queue must be dropped — otherwise it
        // would fire ~50ms later and overwrite this newer write (this used to
        // silently revert plan grants: registerUser() queued a debounced save
        // with proExpiry:null, then extendPlanStack() wrote the new expiry,
        // and the stale snapshot clobbered it).
        _cancelPendingSave();
        if (!db.meta) db.meta = {};
        db.meta.updatedAt = new Date().toISOString();
        if (PG_ENABLED && pgStore.ready) {
            pgStore.saveToPG(db);
            return;
        }
        fs.writeFileSync(DB_PATH, JSON.stringify(db, null, 2), "utf-8");
    } catch (e) { console.error("❌ Save error:", e.message); }
}

function saveDBDebounced(db) {
    _pendingDB = db;
    if (_saveTimer) clearTimeout(_saveTimer);
    _saveTimer = setTimeout(() => {
        if (_pendingDB) saveDB(_pendingDB);
        _pendingDB = null; _saveTimer = null;
    }, 50);
}

// ── Boot hook: connect Postgres (if configured) before the app starts ──
async function initDB() {
    if (!PG_ENABLED) return "file";
    const ok = await pgStore.initPGStore({ migrateJsonPath: fs.existsSync(DB_PATH) ? DB_PATH : null });
    if (ok) {
        let live = pgStore.getMemory();
        if (!live) { live = defaultDB(); pgStore.saveToPG(live); }
        else {
            const { changed } = repairDB(live);
            if (changed) pgStore.saveToPG(live);
        }
        warnStorageIfEphemeral();
        return "postgres";
    }
    warnStorageIfEphemeral();
    return "file";
}

// Block until every queued DB write reached Postgres (graceful shutdown)
async function syncDB() {
    if (!PG_ENABLED) return true;
    return pgStore.syncPG();
}

// Which backend is effectively serving reads/writes right now?
function dbBackend() {
    return (PG_ENABLED && pgStore.ready) ? "postgres" : "file";
}

// One-stop storage-health summary (used by boot guard + /api endpoints).
// Railway's filesystem is ephemeral: data only survives redeploys when at
// least ONE durable layer is configured:
//   * Railway Volume (RAILWAY_VOLUME_MOUNT_PATH) — covers the file backend
//     AND the session folders; or
//   * PostgreSQL (DATABASE_URL) — the whole app state lives in Postgres:
//     DB document (users/tiers/vouchers/history/sessionMeta…), WhatsApp
//     node auth (wa:<id> rows), force-join channels + limits (dynamic),
//     job state, proxies.txt mirror — no files needed at all.
function storageInfo() {
    const volumeMounted = !!String(process.env.RAILWAY_VOLUME_MOUNT_PATH || "").trim();
    const pgConnected = pgStore.enabled && pgStore.ready;
    const dataRoot = config.DATA_ROOT;
    return {
        backend: dbBackend(),          // "postgres" | "file"
        dataRoot,
        volumeMounted,                 // Railway volume env detected
        pgConnected,                   // Postgres connected at boot
        dataRootDurable: volumeMounted || !config.isRailway,
        durable: volumeMounted || pgConnected || !config.isRailway,
    };
}

// ── Durability guard (run after every PG init attempt) ─────────
// Shout clearly (logs + public status API) when a Railway deploy has no
// persistent layer configured, so an operator notices BEFORE the next
// redeploy silently wipes users/sessions/force-join/vouchers again.
function warnStorageIfEphemeral() {
    if (!config.isRailway) return;
    const sInfo = storageInfo();
    if (sInfo.durable) {
        console.log(`💾 [DB] Persistent storage OK — Postgres${sInfo.volumeMounted ? " + Volume" : ""}.`);
        return;
    }
    const bar = "=".repeat(70);
    console.warn(`\n${bar}`);
    console.warn("[STORAGE] DATA IS NOT PERSISTENT — EVERY REDEPLOY WIPES ALL DATA");
    console.warn(bar);
    console.warn(`Backend: ${sInfo.backend} | Data root: ${sInfo.dataRoot} | Volume: not detected | Postgres: not connected`);
    console.warn("");
    console.warn("Railway's filesystem is ephemeral. Restarts/redeploys currently destroy:");
    console.warn("users + PRO/VIP tiers, vouchers, history, WhatsApp node sessions,");
    console.warn("proxies, job state, proxy file and backups.");
    console.warn("");
    console.warn("FIX — do one of these:");
    console.warn("  A) Attach Railway PostgreSQL to this project (recommended): Railway");
    console.warn("     auto-injects DATABASE_URL. The app then stores EVERYTHING in");
    console.warn("     Postgres — users, sessions, force-join, jobs — no volume needed.");
    console.warn("  B) Attach a Volume to this service and mount it at: " + sInfo.dataRoot);
    console.warn("     Railway → your service → Volumes → New Volume → Mount path = " + sInfo.dataRoot);
    console.warn("");
    console.warn("Verify after deploying: GET /api/public-status → \"storage\" shows");
    console.warn('"durable": true.');
    console.warn(bar + "\n");
}

// Restore a full DB document (admin backup-restore). Works on both backends.
function restoreDatabase(obj) {
    const db = (obj && typeof obj === "object") ? obj : defaultDB();
    if (PG_ENABLED && pgStore.ready) { pgStore.saveToPG(db); return "postgres"; }
    fs.writeFileSync(DB_PATH, JSON.stringify(db, null, 2), "utf-8");
    return "file";
}

// ── User Management ─────────────────────────────────────────
function registerUser(from) {
    const db = getDB(); const uid = Number(from.id);
    if (!db.users[uid]) {
        db.users[uid] = { 
            id: uid, 
            username: from.username || "NoUser", 
            name: from.first_name || "Unknown", 
            count: 0, 
            banned: false, 
            web_pass: "", 
            apiKey: null, 
            webhookUrl: null, // NEW: Webhook logic
            lang: "en",
            proExpiry: null, 
            vipExpiry: null,
            joinedAt: new Date().toISOString(),
            lastSeen: new Date().toISOString()
        };
        saveDB(db);
    } else {
        db.users[uid].lastSeen = new Date().toISOString();
        if (from.first_name) db.users[uid].name = from.first_name;
        if (from.username) db.users[uid].username = from.username;
        saveDBDebounced(db);
    }
    return db;
}

// ── Support Desk Session (opt-in, persisted per user) ───────
// Records whether the user has an *open* support chat so that a
// redeploy/restart between tapping 💬 Support and typing a message
// never drops the user back to the generic handler.
function openSupport(uid) {
    const db = getDB(); uid = Number(uid);
    if (!db.users[uid]) db.users[uid] = { id: uid, username: "User", name: "User", count: 0, banned: false, lang: "en", joinedAt: new Date().toISOString() };
    db.users[uid].supportOpen = true;
    _cancelPendingSave(); // drop any older snapshot that could overwrite this
    saveDB(db); // sync — getDB() re-reads the store, so flush immediately
    return true;
}
function _cancelPendingSave() {
    if (_saveTimer) { clearTimeout(_saveTimer); _saveTimer = null; }
    _pendingDB = null;
}
function isSupportOpen(uid) {
    const u = getDB().users[Number(uid)];
    return !!(u && u.supportOpen);
}
function closeSupport(uid) {
    const db = getDB(); uid = Number(uid);
    if (db.users[uid] && db.users[uid].supportOpen) {
        delete db.users[uid].supportOpen;
        _cancelPendingSave(); // drop any older snapshot that could overwrite this
        saveDB(db); // sync flush
    }
    return true;
}

// ── Webhook Management ──────────────────────────────────────
function setWebhook(uid, url) {
    const db = getDB(); uid = Number(uid);
    if (db.users[uid]) { db.users[uid].webhookUrl = url; saveDB(db); return true; }
    return false;
}

// ── Voucher System (Promo Codes) ────────────────────────────
// Type: 'PRO' or 'VIP'
function createVoucher(type, days, count = 1, opts = {}) {
    const db = getDB(); 
    const code = opts.code || ("BLAZE" + type + "-" + crypto.randomBytes(4).toString("hex").toUpperCase());
    db.vouchers[code] = { type, days, uses: count, usedBy: [], disabled: false, createdAt: new Date().toISOString(), expiresAt: opts.expiresAt || null }; 
    saveDB(db); 
    return code;
}

function redeemVoucher(uid, code) {
    const db = getDB(); uid = Number(uid);
    if (!db.vouchers[code] || db.vouchers[code].uses <= 0 || db.vouchers[code].usedBy.includes(uid)) return null;
    const v = db.vouchers[code];
    if (v.disabled || (v.expiresAt && Date.now() > Number(v.expiresAt))) return null;
    
    v.uses--; 
    v.usedBy.push(uid); 
    saveDB(db);
    
    if (v.type === 'VIP') addVIP(uid, v.days);
    else addSubscriber(uid, v.days);
    
    return { type: v.type, days: v.days };
}

// ── Analytics ───────────────────────────────────────────────
function updateDailyStats(t, r, u) {
    const db = getDB(); const d = new Date().toISOString().split("T")[0];
    if (!db.dailyStats[d]) db.dailyStats[d] = { total: 0, reg: 0, unreg: 0 };
    db.dailyStats[d].total += t; db.dailyStats[d].reg += r; db.dailyStats[d].unreg += u;
    saveDB(db);
}

function appendHistory(uid, res) {
    const db = getDB();
    if (!db.history[uid]) db.history[uid] = [];
    db.history[uid].unshift({ 
        date: new Date().toLocaleString("en-IN", { timeZone: "Asia/Kolkata" }), 
        total: res.total, reg: res.reg, unreg: res.unreg, failed: res.failed || 0, isBiz: res.bizCount || 0 
    });
    if (db.history[uid].length > config.MAX_HISTORY) db.history[uid] = db.history[uid].slice(0, config.MAX_HISTORY);

    // Update daily stats on the same DB object to avoid overwriting by stale saves.
    const d = new Date().toISOString().split("T")[0];
    if (!db.dailyStats[d]) db.dailyStats[d] = { total: 0, reg: 0, unreg: 0 };
    db.dailyStats[d].total += res.total;
    db.dailyStats[d].reg += res.reg;
    db.dailyStats[d].unreg += res.unreg;
    saveDB(db);
}

// ── Permissions & Roles ─────────────────────────────────────
const isAdmin = (uid) => getDB().admins.includes(Number(uid));
const isFreeMode = () => String(config.dynamic.SYSTEM_MODE || "subscription").toLowerCase() === "free";
// Admin/Owner keep full access rights. Free Mode makes every user eligible.
const isVIP = (uid) => { const db = getDB(); return db.vips.includes(Number(uid)) || db.admins.includes(Number(uid)); };
const isSub = (uid) => {
    if (isFreeMode()) return true;
    const db = getDB();
    return db.subscribers.includes(Number(uid)) || isVIP(uid);
};
const isBanned = (uid) => getDB().users[Number(uid)]?.banned === true;
const isOwner = (uid) => Number(uid) === config.OWNER_ID;

// ── Role Management ─────────────────────────────────────────
function addAdmin(uid) { const db = getDB(); uid = Number(uid); if (!db.admins.includes(uid)) { db.admins.push(uid); saveDB(db); } }
function removeAdmin(uid) { const db = getDB(); uid = Number(uid); if (uid !== config.OWNER_ID) { db.admins = db.admins.filter(i => i !== uid); saveDB(db); } }

// NOTE: grants STACK on any remaining time (matching extendPlanStack and the
// shop's "renewals stack" promise). These used to do an absolute
// `Date.now() + days`, so redeeming a voucher or running /addpro on a user who
// still had time left could silently SHORTEN their paid plan.
function addSubscriber(uid, days = 30) {
    const db = getDB(); uid = Number(uid); if (!db.users[uid]) return false;
    const now = Date.now();
    const cur = Number(db.users[uid].proExpiry) || 0;
    const base = cur > now ? cur : now;
    db.users[uid].proExpiry = base + Number(days) * 86400000;
    if (!db.subscribers.includes(uid)) db.subscribers.push(uid);
    saveDB(db); return true;
}

// Subtract time from a plan (used by refunds). Only drops the tier once the
// remaining time actually runs out — refunding ONE of several stacked
// purchases must not erase the rest of the user's paid access.
function revokePlanDays(uid, tier, days) {
    const db = getDB(); uid = Number(uid);
    if (!db.users[uid]) return null;
    const now = Date.now();
    const isVip = String(tier).toUpperCase() === "VIP";
    const field = isVip ? "vipExpiry" : "proExpiry";
    const cur = Number(db.users[uid][field]) || 0;
    const next = cur - Number(days) * 86400000;
    if (next > now) {
        db.users[uid][field] = next;
    } else {
        db.users[uid][field] = null;
        if (isVip) db.vips = db.vips.filter(i => i !== uid);
        else db.subscribers = db.subscribers.filter(i => i !== uid);
    }
    saveDB(db);
    return db.users[uid][field];
}
function removeSubscriber(uid) {
    const db = getDB(); uid = Number(uid);
    db.subscribers = db.subscribers.filter(i => i !== uid);
    if(db.users[uid]) db.users[uid].proExpiry = null; saveDB(db);
}

// NEW: VIP Management  (stacks on remaining time — see addSubscriber note)
function addVIP(uid, days = 30) {
    const db = getDB(); uid = Number(uid); if (!db.users[uid]) return false;
    const now = Date.now();
    const cur = Number(db.users[uid].vipExpiry) || 0;
    const base = cur > now ? cur : now;
    db.users[uid].vipExpiry = base + Number(days) * 86400000;
    if (!db.vips.includes(uid)) db.vips.push(uid);
    saveDB(db); return true;
}
function removeVIP(uid) {
    const db = getDB(); uid = Number(uid);
    db.vips = db.vips.filter(i => i !== uid);
    if(db.users[uid]) db.users[uid].vipExpiry = null; saveDB(db);
}

// Ensure a numeric uid exists in db.users (minimal record). Returns the user
// row AND persists, so it is safe to use standalone (single getDB under the hood).
// For multi-field mutations prefer extendPlanStack (self-contained on one db).
function ensureUserRow(uid) {
    const db = getDB(); uid = Number(uid);
    if (!db.users[uid]) {
        db.users[uid] = {
            id: uid, username: "NoUser", name: "User", count: 0, banned: false,
            web_pass: "", apiKey: null, webhookUrl: null, lang: "en",
            proExpiry: null, vipExpiry: null,
            joinedAt: new Date().toISOString(), lastSeen: new Date().toISOString()
        };
        saveDB(db);
    }
    return db.users[uid];
}

function extendPlanStack(uid, tier, days) {
    const db = getDB(); uid = Number(uid);
    if (!db.users[uid]) {
        db.users[uid] = {
            id: uid, username: "NoUser", name: "User", count: 0, banned: false,
            web_pass: "", apiKey: null, webhookUrl: null, lang: "en",
            proExpiry: null, vipExpiry: null,
            joinedAt: new Date().toISOString(), lastSeen: new Date().toISOString()
        };
    }
    const u = db.users[uid];
    const ms = Number(days) * 86400000;
    const now = Date.now();
    let expiry;
    if (String(tier).toUpperCase() === "VIP") {
        const base = (u.vipExpiry && Number(u.vipExpiry) > now) ? Number(u.vipExpiry) : now;
        expiry = base + ms;
        u.vipExpiry = expiry;
        if (!db.vips.includes(uid)) db.vips.push(uid);
    } else {
        const base = (u.proExpiry && Number(u.proExpiry) > now) ? Number(u.proExpiry) : now;
        expiry = base + ms;
        u.proExpiry = expiry;
        if (!db.subscribers.includes(uid)) db.subscribers.push(uid);
    }
    saveDB(db);
    return expiry;
}

function banUser(uid) { const db = getDB(); uid = Number(uid); if (db.users[uid]) db.users[uid].banned = true; if (!db.banned.includes(uid)) db.banned.push(uid); saveDB(db); }
function unbanUser(uid) { const db = getDB(); uid = Number(uid); if (db.users[uid]) db.users[uid].banned = false; db.banned = db.banned.filter(i => i !== uid); saveDB(db); }

function saveSessionMeta(sid, o, t, extra = {}) {
    const db = getDB();
    const previous = db.sessionMeta[sid] || {};
    db.sessionMeta[sid] = { ...previous, owner: o, type: t, connectedAt: new Date().toISOString(), ...extra };
    saveDB(db);
}
function deleteSessionMeta(sid) { const db = getDB(); delete db.sessionMeta[sid]; saveDB(db); }

function saveSystemWaMeta(sid, o, t = "otp", extra = {}) {
    const db = getDB();
    if (!db.systemWaMeta) db.systemWaMeta = {};
    const previous = db.systemWaMeta[sid] || {};
    db.systemWaMeta[sid] = { ...previous, owner: o, type: t, isSystem: true, connectedAt: previous.connectedAt || new Date().toISOString(), ...extra };
    saveDB(db);
}
function deleteSystemWaMeta(sid) {
    const db = getDB();
    if (db.systemWaMeta && db.systemWaMeta[sid]) {
        delete db.systemWaMeta[sid];
        saveDB(db);
    }
}
function setUserPhone(uid, phone) {
    const db = getDB(); uid = Number(uid);
    const cleanPhone = String(phone || "").replace(/[^0-9]/g, "");
    if (!db.users[uid]) return false;
    db.users[uid].phone = cleanPhone || null;
    saveDB(db);
    return true;
}

function setUserEmail(uid, email) {
    const db = getDB(); uid = Number(uid);
    const cleanEmail = String(email || "").trim().toLowerCase();
    if (!db.users[uid]) return false;
    if (cleanEmail) {
        for (const u of Object.values(db.users || {})) {
            if (u && Number(u.id) !== uid && u.email && String(u.email).toLowerCase() === cleanEmail) {
                return false;
            }
        }
    }
    db.users[uid].email = cleanEmail || null;
    saveDB(db);
    return true;
}

function generateApiKey(uid, expiresInDays = null) {
    const db = getDB(); uid = Number(uid); if (!db.users[uid]) return null;
    const key = "B3AST-" + crypto.randomBytes(24).toString("base64url").toUpperCase();
    db.users[uid].apiKey = key;
    db.users[uid].apiKeyCreatedAt = new Date().toISOString();
    db.users[uid].apiKeyExpiry = expiresInDays ? Date.now() + Number(expiresInDays) * 86400000 : null;
    saveDB(db); return key;
}
function getUidByApiKey(k) {
    const db = getDB();
    for (let id of Object.keys(db.users)) {
        const u = db.users[id];
        if (u.apiKey === k) {
            if (u.apiKeyExpiry && Date.now() > Number(u.apiKeyExpiry)) return null;
            return Number(id);
        }
        if (Array.isArray(u.apiKeys)) {
            const extra = u.apiKeys.find(x => x.key === k && x.active !== false && (!x.expiresAt || Date.now() <= Number(x.expiresAt)));
            if (extra) return Number(id);
        }
    }
    return null;
}
function hashWebPass(pass) {
    const salt = crypto.randomBytes(16).toString("hex");
    const hash = crypto.createHash("sha256").update(`${salt}:${pass}`).digest("hex");
    return `sha256$${salt}$${hash}`;
}

function verifyWebPass(stored, input) {
    if (!stored || !input) return false;
    const pass = String(input).trim().toUpperCase();
    // Backward compatibility for legacy plaintext web_pass values.
    if (!String(stored).startsWith("sha256$")) return stored === pass;
    const [, salt, hash] = String(stored).split("$");
    if (!salt || !hash) return false;
    const candidate = crypto.createHash("sha256").update(`${salt}:${pass}`).digest("hex");
    try { return crypto.timingSafeEqual(Buffer.from(hash, "hex"), Buffer.from(candidate, "hex")); }
    catch (_) { return false; }
}

function generateWebPass(uid) {
    const db = getDB(); uid = Number(uid);
    const pass = crypto.randomBytes(4).toString("hex").toUpperCase();
    if (db.users[uid]) {
        db.users[uid].web_pass = hashWebPass(pass);
        db.users[uid].passwordHash = "";
        saveDB(db);
    }
    return pass;
}

// ── Web-Only Password & Account Auth ────────────────────────
function hashUserPassword(password) {
    const salt = crypto.randomBytes(16).toString("hex");
    const derived = crypto.scryptSync(String(password), salt, 32).toString("hex");
    return `scrypt$${salt}$${derived}`;
}

function verifyUserPassword(user, inputPassword) {
    if (!user || !inputPassword) return false;
    const raw = String(inputPassword);
    if (user.passwordHash && String(user.passwordHash).startsWith("scrypt$")) {
        const [, salt, hash] = String(user.passwordHash).split("$");
        if (!salt || !hash) return false;
        try {
            const candidate = crypto.scryptSync(raw, salt, 32);
            return crypto.timingSafeEqual(Buffer.from(hash, "hex"), candidate);
        } catch (_) {
            return false;
        }
    }
    if (user.web_pass) return verifyWebPass(user.web_pass, raw);
    return false;
}

function findUserByLogin(identifier) {
    const db = getDB();
    const raw = String(identifier || "").trim();
    if (!raw) return null;
    if (/^\d+$/.test(raw) && db.users[Number(raw)]) {
        return db.users[Number(raw)];
    }
    const cleanPhone = raw.replace(/[^0-9]/g, "");
    const lower = raw.toLowerCase();
    for (const u of Object.values(db.users || {})) {
        if (!u) continue;
        if (u.username && String(u.username).toLowerCase() === lower) return u;
        if (u.email && String(u.email).toLowerCase() === lower) return u;
        if (cleanPhone.length >= 7 && u.phone && String(u.phone) === cleanPhone) return u;
    }
    return null;
}

function findUserByPhone(phone) {
    const cleanPhone = String(phone || "").replace(/[^0-9]/g, "");
    if (!cleanPhone || cleanPhone.length < 7) return null;
    const db = getDB();
    for (const u of Object.values(db.users || {})) {
        if (!u) continue;
        if (u.phone && String(u.phone) === cleanPhone) return u;
        if (u.username && String(u.username) === cleanPhone) return u;
    }
    return null;
}

function registerOrLoginPhoneUser({ phone, name = "" }) {
    const cleanPhone = String(phone || "").replace(/[^0-9]/g, "");
    if (cleanPhone.length < 7 || cleanPhone.length > 15) {
        return { ok: false, error: "Invalid phone number. Include country code (7-15 digits)." };
    }
    const db = getDB();
    for (const u of Object.values(db.users || {})) {
        if (!u) continue;
        if ((u.phone && String(u.phone) === cleanPhone) || (u.username && String(u.username) === cleanPhone)) {
            u.phone = cleanPhone;
            u.lastSeen = new Date().toISOString();
            if (name && (!u.name || u.name === "+" + cleanPhone || u.name === "User")) {
                u.name = String(name).trim();
            }
            saveDB(db);
            return { ok: true, user: u, isNew: false };
        }
    }

    const uid = nextUserId(db);
    const cleanName = String(name || "").trim() || ("+" + cleanPhone);
    db.users[uid] = {
        id: uid,
        username: cleanPhone,
        phone: cleanPhone,
        email: null,
        name: cleanName,
        count: 0,
        banned: false,
        web_pass: "",
        passwordHash: "",
        apiKey: null,
        webhookUrl: null,
        lang: "en",
        proExpiry: null,
        vipExpiry: null,
        joinedAt: new Date().toISOString(),
        lastSeen: new Date().toISOString(),
    };
    saveDB(db);
    return { ok: true, user: db.users[uid], isNew: true };
}

function findUserByEmail(email) {
    const cleanEmail = String(email || "").trim().toLowerCase();
    if (!cleanEmail || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(cleanEmail)) return null;
    const db = getDB();
    for (const u of Object.values(db.users || {})) {
        if (!u) continue;
        if (u.email && String(u.email).toLowerCase() === cleanEmail) return u;
        if (u.username && String(u.username).toLowerCase() === cleanEmail) return u;
    }
    return null;
}

function registerOrLoginEmailUser({ email, name = "" }) {
    const cleanEmail = String(email || "").trim().toLowerCase();
    if (!cleanEmail || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(cleanEmail)) {
        return { ok: false, error: "Invalid email address." };
    }
    const db = getDB();
    for (const u of Object.values(db.users || {})) {
        if (!u) continue;
        if ((u.email && String(u.email).toLowerCase() === cleanEmail) || (u.username && String(u.username).toLowerCase() === cleanEmail)) {
            u.email = cleanEmail;
            u.lastSeen = new Date().toISOString();
            if (name && (!u.name || u.name === cleanEmail || u.name === "User")) {
                u.name = String(name).trim();
            }
            saveDB(db);
            return { ok: true, user: u, isNew: false };
        }
    }

    const uid = nextUserId(db);
    const localPart = cleanEmail.split("@")[0];
    const cleanName = String(name || "").trim() || localPart;
    db.users[uid] = {
        id: uid,
        username: cleanEmail,
        phone: null,
        email: cleanEmail,
        name: cleanName,
        count: 0,
        banned: false,
        web_pass: "",
        passwordHash: "",
        apiKey: null,
        webhookUrl: null,
        lang: "en",
        proExpiry: null,
        vipExpiry: null,
        joinedAt: new Date().toISOString(),
        lastSeen: new Date().toISOString(),
    };
    saveDB(db);
    return { ok: true, user: db.users[uid], isNew: true };
}

function nextUserId(db) {
    let maxId = 100000;
    for (const k of Object.keys(db.users || {})) {
        const n = Number(k);
        if (Number.isFinite(n) && n > maxId) maxId = n;
    }
    return maxId + 1;
}

function registerWebUser({ username, password, name = "", email = "" }) {
    const db = getDB();
    const cleanUser = String(username || "").trim().replace(/^@/, "");
    const cleanEmail = String(email || "").trim().toLowerCase();
    const cleanName = String(name || cleanUser).trim();

    if (!/^[a-zA-Z0-9_.-]{3,32}$/.test(cleanUser)) {
        return { ok: false, error: "Username must be 3-32 characters (letters, numbers, _, ., -)." };
    }
    if (!password || String(password).length < 6) {
        return { ok: false, error: "Password must be at least 6 characters." };
    }
    if (cleanEmail && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(cleanEmail)) {
        return { ok: false, error: "Invalid email address." };
    }

    for (const u of Object.values(db.users || {})) {
        if (!u) continue;
        if (u.username && u.username.toLowerCase() === cleanUser.toLowerCase()) {
            return { ok: false, error: "Username is already taken." };
        }
        if (cleanEmail && u.email && u.email.toLowerCase() === cleanEmail) {
            return { ok: false, error: "Email is already registered." };
        }
    }

    const uid = nextUserId(db);
    db.users[uid] = {
        id: uid,
        username: cleanUser,
        email: cleanEmail || null,
        name: cleanName || cleanUser,
        count: 0,
        banned: false,
        web_pass: "",
        passwordHash: hashUserPassword(password),
        apiKey: null,
        webhookUrl: null,
        lang: "en",
        proExpiry: null,
        vipExpiry: null,
        joinedAt: new Date().toISOString(),
        lastSeen: new Date().toISOString(),
    };
    saveDB(db);
    return { ok: true, user: db.users[uid] };
}

function changeUserPassword(uid, newPassword) {
    const db = getDB();
    uid = Number(uid);
    if (!db.users[uid]) return false;
    db.users[uid].passwordHash = hashUserPassword(newPassword);
    db.users[uid].web_pass = "";
    saveDB(db);
    return true;
}

function ensureOwnerAccount({ ownerId, username = "admin", password = "", name = "Owner", phone = "", email = "" }) {
    const db = getDB();
    const oid = Number(ownerId) || 1;
    const cleanPhone = String(phone || "").replace(/[^0-9]/g, "");
    const cleanEmail = String(email || "").trim().toLowerCase();
    if (!Array.isArray(db.admins)) db.admins = [];
    if (!db.admins.includes(oid)) db.admins.unshift(oid);

    let generatedPassword = null;
    if (!db.users[oid]) {
        const initialPass = password && String(password).length >= 4
            ? String(password)
            : (generatedPassword = crypto.randomBytes(6).toString("base64url"));
        db.users[oid] = {
            id: oid,
            username: username || "admin",
            phone: cleanPhone || null,
            email: cleanEmail || null,
            name: name || "Owner",
            count: 0,
            banned: false,
            web_pass: "",
            passwordHash: hashUserPassword(initialPass),
            apiKey: null,
            webhookUrl: null,
            lang: "en",
            proExpiry: null,
            vipExpiry: null,
            joinedAt: new Date().toISOString(),
            lastSeen: new Date().toISOString(),
        };
        saveDB(db);
    } else if (password && String(password).length >= 4) {
        db.users[oid].username = username || db.users[oid].username || "admin";
        if (cleanPhone) db.users[oid].phone = cleanPhone;
        if (cleanEmail) db.users[oid].email = cleanEmail;
        db.users[oid].passwordHash = hashUserPassword(String(password));
        saveDB(db);
    } else if (!db.users[oid].passwordHash && !db.users[oid].web_pass) {
        generatedPassword = crypto.randomBytes(6).toString("base64url");
        db.users[oid].passwordHash = hashUserPassword(generatedPassword);
        if (!db.users[oid].username || db.users[oid].username === "NoUser") {
            db.users[oid].username = username || "admin";
        }
        if (cleanPhone) db.users[oid].phone = cleanPhone;
        if (cleanEmail) db.users[oid].email = cleanEmail;
        saveDB(db);
    } else {
        if (cleanPhone) db.users[oid].phone = cleanPhone;
        if (cleanEmail) db.users[oid].email = cleanEmail;
        saveDB(db);
    }

    return {
        ownerId: oid,
        username: db.users[oid].username,
        generatedPassword,
    };
}

function setUserLang(uid, lang = "en") {
    const db = getDB(); uid = Number(uid);
    if (!db.users[uid]) return false;
    db.users[uid].lang = lang;
    saveDB(db);
    return true;
}
function getUserLang(uid) {
    const db = getDB();
    return db.users[Number(uid)]?.lang || "en";
}

function setMaintenance(s) { const db = getDB(); db.meta.maintenance = s; saveDB(db); }


function getStats() {
    const db = getDB();
    return {
        totalUsers: Object.keys(db.users).length,
        totalAdmins: db.admins.length,
        totalPro: db.subscribers.length,
        totalVIP: db.vips.length, // Added VIP stat
        totalBanned: Object.values(db.users).filter(u => u.banned).length,
        sessions: Object.keys(db.sessionMeta).length,
        graph: db.dailyStats
    };
}

module.exports = {
    getDB, saveDB, saveDBDebounced, registerUser, appendHistory, 
    isAdmin, isSub, isVIP, isFreeMode, isBanned, isOwner, 
    addAdmin, removeAdmin, addSubscriber, removeSubscriber, addVIP, removeVIP, 
    banUser, unbanUser, createVoucher, redeemVoucher, 
    generateApiKey, getUidByApiKey, setWebhook, setUserLang, getUserLang,
    setMaintenance, saveSessionMeta, deleteSessionMeta, saveSystemWaMeta, deleteSystemWaMeta, setUserPhone, setUserEmail, generateWebPass, verifyWebPass, getStats,
    ensureUserRow, extendPlanStack, revokePlanDays, openSupport, isSupportOpen, closeSupport,
    hashUserPassword, verifyUserPassword, findUserByLogin, findUserByPhone, findUserByEmail, registerOrLoginPhoneUser, registerOrLoginEmailUser, registerWebUser, changeUserPassword, ensureOwnerAccount,
    initDB, syncDB, dbBackend, storageInfo, warnStorageIfEphemeral, restoreDatabase
};
