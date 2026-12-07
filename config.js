// ============================================================
//   WS CHECKER v6 | config.js (WebOnly)
//   Advanced Dynamic Config Manager (Auto-Reloading)
// ============================================================

"use strict";

const fs = require("fs");
const path = require("path");
const crypto = require("crypto");

const ENV_PATH = path.join(__dirname, ".env");

// ── Cloud Platform Detection (Render / Railway) ──────────────
const RAILWAY_VARS = [
    "RAILWAY_PUBLIC_DOMAIN", "RAILWAY_PRIVATE_DOMAIN", "RAILWAY_SERVICE_NAME",
    "RAILWAY_SERVICE_ID", "RAILWAY_PROJECT_NAME", "RAILWAY_DEPLOYMENT_ID",
    "RAILWAY_ENVIRONMENT", "RAILWAY_ENVIRONMENT_NAME", "RAILWAY_VOLUME_MOUNT_PATH",
];
const isRailway = RAILWAY_VARS.some(k => process.env[k]);
const isRender = Boolean(process.env.RENDER || process.env.RENDER_SERVICE_ID || process.env.RENDER_EXTERNAL_URL);

// ── Persistent Data Root ─────────────────────────────────────
function resolveDataRoot() {
    const explicit = String(process.env.DATA_DIR || "").trim();
    if (explicit) return path.resolve(explicit);
    if (process.env.RAILWAY_VOLUME_MOUNT_PATH) return process.env.RAILWAY_VOLUME_MOUNT_PATH;
    if (isRailway) return "/data";
    return __dirname;
}

let DATA_ROOT = resolveDataRoot();
try {
    fs.mkdirSync(DATA_ROOT, { recursive: true });
} catch (err) {
    DATA_ROOT = __dirname;
    console.warn(`⚠️ [Config] Could not use data dir "${resolveDataRoot()}", falling back to project folder. (${err.message})`);
}

const dataPath = (rel) => path.isAbsolute(rel) ? rel : path.join(DATA_ROOT, rel);

const DYN_CONFIG_PATH = dataPath("dynamic_config.json");

// ── Read Static .env Fallbacks ──────────────────────────────
function readEnvFile() {
    if (!fs.existsSync(ENV_PATH)) return {};
    return fs.readFileSync(ENV_PATH, "utf-8").split("\n").reduce((acc, line) => {
        const t = line.trim();
        if (t && !t.startsWith("#") && t.includes("=")) {
            const [k, ...v] = t.split("=");
            acc[k.trim()] = v.join("=").trim().replace(/^["']|["']$/g, "");
        }
        return acc;
    }, {});
}

const ENV = readEnvFile();
const env = (key, fallback) => process.env[key] || ENV[key] || fallback;

// ── Persistent Web Secret ────────────────────────────────────
function resolveWebSecret() {
    const explicit = env("WEB_SECRET", "");
    if (explicit && explicit.length >= 16) return explicit;
    const secretFile = dataPath(".web_secret");
    try {
        if (fs.existsSync(secretFile)) {
            const saved = fs.readFileSync(secretFile, "utf-8").trim();
            if (saved.length >= 32) return saved;
        }
        const generated = crypto.randomBytes(32).toString("hex");
        fs.writeFileSync(secretFile, generated, { mode: 0o600 });
        return generated;
    } catch (_) {
        return explicit || crypto.randomBytes(32).toString("hex");
    }
}

// ── Default Dynamic Settings ────────────────────────────────
const defaultDynamicConfig = {
    MAX_PARALLEL: 5,             // Max simultaneous jobs across server
    FREE_LIMIT: 20,              // Limit for free users
    PRO_LIMIT: 5000,             // Limit for PRO users
    VIP_LIMIT: 10000,            // Limit for VIP users
    SYSTEM_MODE: "subscription", // "free" = everyone can use full system, "subscription" = enforce tiers
    RECONNECT_DELAY: 5000,       // Delay before reconnecting dead node
    ENABLE_PROXY: false,         // Route WA traffic via proxies
    PROXY_MODE: "pool",          // "pool" = use proxies.txt, "single" = use PROXY_URL
    PROXY_FILE: "proxies.txt",   // one proxy per line
    PROXY_STICKY: true,          // keep same proxy assigned to session
    AUTO_RESPONDER: true,        // Replies if someone messages the node
    AUTO_RESPONDER_MSG: "Automated Node: I cannot read your messages.",
    // ── WhatsApp Anti-Ban Safety Engine ──────────────────────
    WA_SAFETY_MODE: true,
    WA_MAX_CONCURRENT_PER_NODE: 10,
    WA_MIN_GAP_MS: 120,
    WA_MAX_FAILS_BEFORE_PAUSE: 6,
    WA_PAUSE_MS: 45000,
    WA_MAX_RECONNECT_TRIES: 9,
    ENABLE_WEBHOOKS: true,       // Allow POSTing results to external servers
};

if (!fs.existsSync(DYN_CONFIG_PATH)) {
    fs.writeFileSync(DYN_CONFIG_PATH, JSON.stringify(defaultDynamicConfig, null, 2), "utf-8");
}

const PORT = (() => {
    const p = Number(env("PORT", "9812"));
    return Number.isFinite(p) && p > 0 ? p : 9812;
})();

const defaultDashboardUrl =
    process.env.RENDER_EXTERNAL_URL ||
    (process.env.RAILWAY_PUBLIC_DOMAIN ? `https://${process.env.RAILWAY_PUBLIC_DOMAIN}` : `http://localhost:${PORT}`);

// ── Core Config Object ──────────────────────────────────────
const config = {
    WEB_SECRET: resolveWebSecret(),
    DASHBOARD_URL: env("DASHBOARD_URL", defaultDashboardUrl),
    OWNER_ID: Number(env("OWNER_ID", "1")),
    OWNER_PHONE: String(env("OWNER_PHONE", "")).replace(/[^0-9]/g, ""),
    OWNER_EMAIL: String(env("OWNER_EMAIL", "")).trim().toLowerCase(),
    ADMIN_USERNAME: String(env("ADMIN_USERNAME", "admin")).trim(),
    ADMIN_PASSWORD: String(env("ADMIN_PASSWORD", "")),

    // ── Email OTP Providers (HTTPS API for Render Free) ───────
    EMAIL_FROM: String(env("EMAIL_FROM", "")).trim(),
    EMAIL_FROM_NAME: String(env("EMAIL_FROM_NAME", "WS CHECKER")).trim(),
    RESEND_API_KEY: String(env("RESEND_API_KEY", "")).trim(),
    BREVO_API_KEY: String(env("BREVO_API_KEY", "")).trim(),
    SENDGRID_API_KEY: String(env("SENDGRID_API_KEY", "")).trim(),
    MAILGUN_API_KEY: String(env("MAILGUN_API_KEY", "")).trim(),
    MAILGUN_DOMAIN: String(env("MAILGUN_DOMAIN", "")).trim(),
    EMAIL_WEBHOOK_URL: String(env("EMAIL_WEBHOOK_URL", "")).trim(),
    EMAIL_WEBHOOK_SECRET: String(env("EMAIL_WEBHOOK_SECRET", "")).trim(),
    PORT,
    MAX_HISTORY: 50,
    DB_FILE: env("DB_FILE", "users.json"),
    BRAND_NAME: "WS CHECKER",
    BRAND_VER: "v2.0.0",
    WA_BROWSER: ["Mac OS", "Chrome", "14.4.1"],

    // ── WhatsApp Session Pairing (branded code) ────────────────
    CUSTOM_PAIRING_CODE: env("CUSTOM_PAIRING_CODE", "BLAZENXT").toUpperCase().replace(/[^A-Z0-9]/g, ""),
    PAIRING_BRAND: env("PAIRING_BRAND", "BlazeNXT"),

    // ── Platform / Storage Helpers ────────────────────────────
    DATA_ROOT,
    dataPath,
    isRailway,
    isRender,

    // Dynamic Getters (Fetches live from JSON without restart)
    get dynamic() {
        try {
            const data = fs.readFileSync(DYN_CONFIG_PATH, "utf-8");
            return { ...defaultDynamicConfig, ...JSON.parse(data) };
        } catch (e) {
            return defaultDynamicConfig;
        }
    },

    // Dynamic Setters (For Web Admin Panel to save live settings)
    setDynamicConfig(newSettings) {
        try {
            const current = this.dynamic;
            const updated = { ...current, ...newSettings };
            fs.writeFileSync(DYN_CONFIG_PATH, JSON.stringify(updated, null, 2), "utf-8");
            try {
                require("./pg_state").saveDynamic(updated);
            } catch (e) { /* pg_state unavailable — file copy already written */ }
            return true;
        } catch (e) {
            return false;
        }
    }
};

console.log(`✅ [Config] Loaded — ${config.BRAND_NAME} ${config.BRAND_VER} (WebOnly)`);
console.log(`💾 [Config] Data directory: ${DATA_ROOT}`);
if (isRender) console.log(`☁️  [Config] Render detected — URL: ${config.DASHBOARD_URL}`);
if (isRailway) console.log(`🚂 [Config] Railway detected — persistent storage: ${DATA_ROOT}`);

module.exports = config;
