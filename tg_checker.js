// ============================================================
//   RICHXGUYY CHECKERS HUB | tg_checker.js
//   Live Telegram Username, Channel, Bot & Invite Verifier
// ============================================================

"use strict";

const axios = require("axios");

const TG_HEADERS = {
    "User-Agent": "Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36",
    "Accept": "text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8",
    "Accept-Language": "en-US,en;q=0.9",
};

function decodeHtmlEntities(str) {
    if (!str) return "";
    return String(str)
        .replace(/&amp;/g, "&")
        .replace(/&lt;/g, "<")
        .replace(/&gt;/g, ">")
        .replace(/&quot;/g, '"')
        .replace(/&#39;|&#x27;/gi, "'")
        .replace(/&#(\d+);/g, (_, dec) => {
            const n = Number(dec);
            return Number.isFinite(n) && n > 0 && n <= 0x10FFFF ? String.fromCodePoint(n) : "";
        })
        .replace(/&#x([0-9a-f]+);/gi, (_, hex) => {
            const n = parseInt(hex, 16);
            return Number.isFinite(n) && n > 0 && n <= 0x10FFFF ? String.fromCodePoint(n) : "";
        });
}

function stripHtml(html) {
    return decodeHtmlEntities(String(html || "").replace(/<[^>]+>/g, " ").replace(/\s+/g, " ").trim());
}

function normalizeTgTarget(rawInput) {
    const raw = String(rawInput || "").trim();
    if (!raw) return { ok: false, kind: "invalid", raw, error: "Empty target" };

    // Phone numbers cannot be reliably checked over public t.me HTTP without MTProto contacts.importContacts
    if (/^\+?\d{7,15}$/.test(raw.replace(/[\s()-]/g, ""))) {
        return {
            ok: false,
            kind: "phone",
            raw,
            target: raw,
            error: "Phone numbers require an authenticated MTProto user session; enter @username or t.me/+invite.",
        };
    }

    let cleaned = raw
        .replace(/^(?:https?:\/\/)?(?:www\.)?(?:t\.me|telegram\.me|telegram\.dog)\//i, "")
        .replace(/^@+/, "")
        .split("?")[0]
        .split("#")[0]
        .trim();

    // Invite links: +Code or joinchat/Code
    const invMatch = cleaned.match(/^(?:\+|joinchat\/)([a-zA-Z0-9_-]{8,40})\/?$/);
    if (invMatch) {
        const code = invMatch[1];
        return {
            ok: true,
            kind: "invite",
            raw,
            inviteCode: code,
            target: `+${code}`,
            url: `https://t.me/+${code}`,
        };
    }

    // Handle paths like t.me/s/durov or t.me/durov/123
    if (cleaned.startsWith("s/")) cleaned = cleaned.slice(2);
    const handle = cleaned.split("/")[0].replace(/^@+/, "").trim();

    // Official Telegram username specification: 5-32 chars, starts with letter, ends alphanumeric, no consecutive underscores
    if (!/^[a-zA-Z][a-zA-Z0-9_]{3,30}[a-zA-Z0-9]$/.test(handle) || handle.includes("__")) {
        return {
            ok: false,
            kind: "invalid",
            raw,
            target: raw,
            error: "Invalid Telegram username (5-32 chars, letter start, no __ or trailing _).",
        };
    }

    return {
        ok: true,
        kind: "handle",
        raw,
        handle,
        target: `@${handle}`,
        url: `https://t.me/${handle}`,
    };
}

function parseTmeHtml(norm, html) {
    const body = String(html || "");
    const titleMatch = body.match(/<div class="tgme_page_title"[^>]*>([\s\S]*?)<\/div>/);
    const extraMatch = body.match(/<div class="tgme_page_extra"[^>]*>([\s\S]*?)<\/div>/);
    const descMatch = body.match(/<div class="tgme_page_description[^"]*"[^>]*>([\s\S]*?)<\/div>/);
    const actionMatch = body.match(/class="tgme_action_button_new[^"]*"[^>]*>([\s\S]*?)<\/a>/);
    const imgMatch =
        body.match(/class="tgme_page_photo_image"[^>]*src="([^"]+)"/) ||
        body.match(/src="([^"]+)"[^>]*class="tgme_page_photo_image"/);

    const hasTitle = !!titleMatch;
    const title = titleMatch ? stripHtml(titleMatch[1]).replace(/\s*[✔✓]\s*$/, "").trim() : "";
    const extra = extraMatch ? stripHtml(extraMatch[1]) : "";
    const description = descMatch ? stripHtml(descMatch[1]) : "";
    const actionTxt = actionMatch ? stripHtml(actionMatch[1]) : "";
    const photo = imgMatch ? decodeHtmlEntities(imgMatch[1]) : null;
    const verified = /verified-icon/.test(body);

    if (norm.kind === "invite") {
        if (hasTitle && title) {
            const entityType = /subscriber/i.test(extra) ? "Channel Invite" : "Group Invite";
            return {
                ok: true,
                input: norm.raw,
                target: norm.target,
                kind: "invite",
                status: "valid_invite",
                available: false,
                entityType,
                title,
                extra,
                description,
                photo,
                verified,
                url: norm.url,
            };
        }
        return {
            ok: true,
            input: norm.raw,
            target: norm.target,
            kind: "invite",
            status: "invalid_invite",
            available: false,
            entityType: "Expired / Invalid Invite",
            title: "",
            extra: "",
            description: "Invite link is expired, revoked, or invalid.",
            photo: null,
            verified: false,
            url: norm.url,
        };
    }

    if (hasTitle && title) {
        let entityType = "User";
        if (/start bot/i.test(actionTxt) || /bot$/i.test(norm.handle)) {
            entityType = "Bot";
        } else if (/subscriber/i.test(extra)) {
            entityType = "Channel";
        } else if (/member|online/i.test(extra)) {
            entityType = "Group";
        }

        return {
            ok: true,
            input: norm.raw,
            target: norm.target,
            handle: norm.handle,
            kind: "handle",
            status: "registered",
            available: false,
            entityType,
            title,
            extra,
            description,
            photo,
            verified,
            url: norm.url,
        };
    }

    return {
        ok: true,
        input: norm.raw,
        target: norm.target,
        handle: norm.handle,
        kind: "handle",
        status: "available",
        available: true,
        entityType: "Unclaimed / No Public Profile",
        title: "",
        extra: "",
        description: "No public t.me profile found (rare Fragment/reserved handles may still apply).",
        photo: null,
        verified: false,
        url: norm.url,
    };
}

async function checkTelegramTarget(rawInput) {
    const norm = normalizeTgTarget(rawInput);
    if (!norm.ok) {
        return {
            ok: false,
            input: norm.raw,
            target: norm.target || norm.raw,
            kind: norm.kind,
            status: norm.kind === "phone" ? "phone_unsupported" : "invalid",
            available: false,
            entityType: norm.kind === "phone" ? "Phone Requires MTProto" : "Invalid Syntax",
            title: "",
            extra: "",
            description: norm.error,
            photo: null,
            verified: false,
            url: null,
            latencyMs: 0,
        };
    }

    const start = Date.now();
    try {
        const res = await axios.get(norm.url, {
            headers: TG_HEADERS,
            timeout: 9000,
            maxRedirects: 3,
            validateStatus: s => s >= 200 && s < 500,
        });
        const parsed = parseTmeHtml(norm, res.data);
        parsed.latencyMs = Date.now() - start;
        return parsed;
    } catch (err) {
        return {
            ok: false,
            input: norm.raw,
            target: norm.target,
            kind: norm.kind,
            status: "error",
            available: false,
            entityType: "Request Failed",
            title: "",
            extra: "",
            description: err?.message || "Upstream lookup timeout",
            photo: null,
            verified: false,
            url: norm.url,
            latencyMs: Date.now() - start,
        };
    }
}

async function batchCheckTelegram(inputs, { concurrency = 4 } = {}) {
    const seen = new Set();
    const unique = [];
    for (const raw of inputs || []) {
        const trimmed = String(raw || "").trim();
        if (!trimmed) continue;
        const norm = normalizeTgTarget(trimmed);
        const dedupeKey = (norm.target || trimmed).toLowerCase();
        if (seen.has(dedupeKey)) continue;
        seen.add(dedupeKey);
        unique.push(trimmed);
    }

    const results = new Array(unique.length);
    let cursor = 0;

    async function worker() {
        while (cursor < unique.length) {
            const idx = cursor++;
            results[idx] = await checkTelegramTarget(unique[idx]);
            if (cursor < unique.length) {
                await new Promise(r => setTimeout(r, 90));
            }
        }
    }

    const workerCount = Math.min(Math.max(1, Number(concurrency) || 4), Math.max(1, unique.length));
    await Promise.all(Array.from({ length: workerCount }, worker));
    return results;
}

module.exports = {
    normalizeTgTarget,
    checkTelegramTarget,
    batchCheckTelegram,
};
