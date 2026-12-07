// ============================================================
//   WS CHECKER v6 | mailer.js (WebOnly)
//   HTTPS Email Dispatcher (Resend, Brevo, SendGrid, Mailgun, Webhook)
//   Uses HTTPS port 443 (works on Render Free where SMTP ports are blocked)
// ============================================================

"use strict";

const config = require("./config");
const { getDB } = require("./database");

const EMAIL_RE = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

function getProviderConfig() {
    if (config.RESEND_API_KEY) {
        return {
            name: "resend",
            from: config.EMAIL_FROM || "onboarding@resend.dev",
            fromName: config.EMAIL_FROM_NAME || config.BRAND_NAME,
            apiKey: config.RESEND_API_KEY,
        };
    }
    if (config.BREVO_API_KEY) {
        return {
            name: "brevo",
            from: config.EMAIL_FROM || "",
            fromName: config.EMAIL_FROM_NAME || config.BRAND_NAME,
            apiKey: config.BREVO_API_KEY,
        };
    }
    if (config.SENDGRID_API_KEY) {
        return {
            name: "sendgrid",
            from: config.EMAIL_FROM || "",
            fromName: config.EMAIL_FROM_NAME || config.BRAND_NAME,
            apiKey: config.SENDGRID_API_KEY,
        };
    }
    if (config.MAILGUN_API_KEY && config.MAILGUN_DOMAIN) {
        return {
            name: "mailgun",
            from: config.EMAIL_FROM || `no-reply@${config.MAILGUN_DOMAIN}`,
            fromName: config.EMAIL_FROM_NAME || config.BRAND_NAME,
            apiKey: config.MAILGUN_API_KEY,
            domain: config.MAILGUN_DOMAIN,
        };
    }
    if (config.EMAIL_WEBHOOK_URL) {
        return {
            name: "webhook",
            from: config.EMAIL_FROM || "",
            fromName: config.EMAIL_FROM_NAME || config.BRAND_NAME,
            webhookUrl: config.EMAIL_WEBHOOK_URL,
            secret: config.EMAIL_WEBHOOK_SECRET || "",
        };
    }
    return null;
}

const isEmailConfigured = () => Boolean(getProviderConfig());
const getEmailProviderName = () => getProviderConfig()?.name || null;

async function postJson(url, headers, body, timeoutMs = 12000) {
    const controller = new AbortController();
    const timer = setTimeout(() => controller.abort(), timeoutMs);
    try {
        const res = await fetch(url, {
            method: "POST",
            headers: { "Content-Type": "application/json", ...headers },
            body: JSON.stringify(body),
            signal: controller.signal,
        });
        const text = await res.text().catch(() => "");
        let parsed = null;
        try { parsed = JSON.parse(text); } catch (_) {}
        if (!res.ok || (parsed && parsed.ok === false)) {
            const msg = parsed?.error || parsed?.message || text.slice(0, 180) || res.statusText;
            const e = new Error(parsed?.error ? msg : `Email API ${res.status}: ${msg}`);
            if (parsed?.code) e.code = parsed.code;
            throw e;
        }
        return text;
    } finally {
        clearTimeout(timer);
    }
}

const PROVIDERS = {
    async resend(cfg, msg) {
        const sender = cfg.fromName ? `${cfg.fromName} <${cfg.from}>` : cfg.from;
        await postJson("https://api.resend.com/emails", { Authorization: `Bearer ${cfg.apiKey}` }, {
            from: sender,
            to: [msg.to],
            subject: msg.subject,
            text: msg.text,
            html: msg.html,
        });
    },
    async brevo(cfg, msg) {
        if (!cfg.from) throw new Error("EMAIL_FROM is required for Brevo.");
        await postJson("https://api.brevo.com/v3/smtp/email", { "api-key": cfg.apiKey }, {
            sender: { name: cfg.fromName, email: cfg.from },
            to: [{ email: msg.to }],
            subject: msg.subject,
            textContent: msg.text,
            htmlContent: msg.html,
        });
    },
    async sendgrid(cfg, msg) {
        if (!cfg.from) throw new Error("EMAIL_FROM is required for SendGrid.");
        await postJson("https://api.sendgrid.com/v3/mail/send", { Authorization: `Bearer ${cfg.apiKey}` }, {
            personalizations: [{ to: [{ email: msg.to }] }],
            from: { email: cfg.from, name: cfg.fromName },
            subject: msg.subject,
            content: [
                { type: "text/plain", value: msg.text },
                { type: "text/html", value: msg.html },
            ],
        });
    },
    async mailgun(cfg, msg) {
        const form = new URLSearchParams();
        form.set("from", cfg.fromName ? `${cfg.fromName} <${cfg.from}>` : cfg.from);
        form.set("to", msg.to);
        form.set("subject", msg.subject);
        form.set("text", msg.text);
        form.set("html", msg.html);
        const controller = new AbortController();
        const timer = setTimeout(() => controller.abort(), 12000);
        try {
            const auth = Buffer.from(`api:${cfg.apiKey}`).toString("base64");
            const res = await fetch(`https://api.mailgun.net/v3/${cfg.domain}/messages`, {
                method: "POST",
                headers: { Authorization: `Basic ${auth}`, "Content-Type": "application/x-www-form-urlencoded" },
                body: form.toString(),
                signal: controller.signal,
            });
            const txt = await res.text().catch(() => "");
            if (!res.ok) throw new Error(`Mailgun ${res.status}: ${txt.slice(0, 180)}`);
        } finally {
            clearTimeout(timer);
        }
    },
    async webhook(cfg, msg) {
        await postJson(cfg.webhookUrl, {}, {
            to: msg.to,
            from: cfg.from,
            fromName: cfg.fromName,
            subject: msg.subject,
            text: msg.text,
            html: msg.html,
            secret: cfg.secret || undefined,
        });
    },
};

/** Send an email through the configured HTTPS provider. */
async function sendEmail({ to, subject, text, html }) {
    const cleanTo = String(to || "").trim().toLowerCase();
    if (!EMAIL_RE.test(cleanTo)) throw new Error("Enter a valid email address.");

    const cfg = getProviderConfig();
    if (!cfg || !PROVIDERS[cfg.name]) {
        const err = new Error("Email delivery is not configured yet. Set RESEND_API_KEY, BREVO_API_KEY, SENDGRID_API_KEY, or EMAIL_WEBHOOK_URL in Render Environment.");
        err.code = "NO_EMAIL_PROVIDER";
        throw err;
    }

    try {
        await PROVIDERS[cfg.name](cfg, {
            to: cleanTo,
            subject: String(subject || config.BRAND_NAME),
            text: String(text || ""),
            html: String(html || ""),
        });
        console.log(`📧 [Mail:${cfg.name}] Sent email to ${cleanTo}`);
        return { ok: true, provider: cfg.name };
    } catch (err) {
        console.error(`⚠️ [Mail:${cfg.name}] Failed to ${cleanTo}: ${err.message}`);
        if (!err.code) err.code = "EMAIL_SEND_FAILED";
        throw err;
    }
}

/** Send a 6-digit login OTP email. */
async function sendEmailOTP(email, otp) {
    const brand = config.BRAND_NAME || "WS CHECKER";
    const subject = `${brand} Login OTP: ${otp}`;
    const text =
        `${brand} Login Code\n\n` +
        `Your OTP is: ${otp}\n\n` +
        `Expires in 5 minutes.\n` +
        `Do not share this code with anyone.`;
    const html = `
        <div style="font-family:Arial,sans-serif;max-width:460px;margin:0 auto;padding:24px;background:#0f1419;color:#e6edf3;border-radius:12px;border:1px solid #26303d;">
            <h2 style="margin:0 0 12px;color:#00e5a3;font-size:18px;">${brand} Verification Code</h2>
            <p style="margin:0 0 16px;color:#9fb0c0;font-size:14px;">Use this 6-digit OTP to sign in to your account:</p>
            <div style="font-size:28px;font-weight:700;letter-spacing:6px;text-align:center;padding:14px;background:#161e27;border-radius:8px;color:#ffffff;border:1px solid #2c3847;">${otp}</div>
            <p style="margin:16px 0 0;color:#8b9bb0;font-size:12px;">Expires in 5 minutes. If you did not request this code, ignore this email.</p>
        </div>`;
    return sendEmail({ to: email, subject, text, html });
}

async function notifyUserEmail(uid, subject, text) {
    const db = getDB();
    const email = db.users?.[Number(uid)]?.email;
    if (!email) return { ok: false, reason: "no_email" };
    try {
        return await sendEmail({ to: email, subject, text });
    } catch (err) {
        return { ok: false, reason: err.message };
    }
}

module.exports = {
    isEmailConfigured,
    getEmailProviderName,
    sendEmail,
    sendEmailOTP,
    notifyUserEmail,
};
