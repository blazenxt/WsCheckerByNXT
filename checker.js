// ============================================================
//   WS CHECKER v6 | checker.js (WebOnly)
//   Anti-Ban WhatsApp Scraper & Load-Balanced Engine
// ============================================================

"use strict";

const fs = require("fs");
const path = require("path");
const { appendHistory, getDB } = require("./database");
const { chunkArray, buildResultText, buildResultCSV, fmtDuration } = require("./utils");
const { notifyUserWA, sendWhatsAppDocument } = require("./whatsapp");
const config = require("./config");
const state = require("./state");

// ── Webhook Trigger Helper ────────────────────────────────────
async function triggerWebhook(url, payload) {
    const controller = new AbortController();
    const timer = setTimeout(() => controller.abort(), 10000);
    try {
        const res = await fetch(url, {
            method: "POST",
            headers: { "Content-Type": "application/json" },
            body: JSON.stringify(payload),
            signal: controller.signal,
        });
        if (!res.ok) throw new Error(`HTTP ${res.status}`);
        console.log(`📡 [Webhook] Delivered payload to ${url}`);
    } catch (e) {
        console.log(`⚠️ [Webhook] Failed to send payload to ${url}: ${e.message}`);
    } finally {
        clearTimeout(timer);
    }
}

// ── Micro-Jitter Helper (Anti-Ban) ────────────────────────────
const delay = (ms) => new Promise(resolve => setTimeout(resolve, ms));

function saveJobState(uid, data) {
    try {
        const dir = path.join(config.DATA_ROOT, "job_state");
        fs.mkdirSync(dir, { recursive: true });
        fs.writeFileSync(
            path.join(dir, `${uid}.json`),
            JSON.stringify({ ...data, updatedAt: new Date().toISOString() }, null, 2)
        );
        try { require("./pg_state").saveJob(uid, { ...data, updatedAt: new Date().toISOString() }); } catch (_) {}
    } catch (_) {}
}

// ── Main Checker Engine ───────────────────────────────────────
async function runHumanChecker(uid, numbers, activeSocks) {
    const reg = [];
    const unreg = [];
    const failed = [];
    let bizCount = 0;

    const total = numbers.length;
    const nodeCount = activeSocks.length;
    const startedAt = Date.now();
    let checked = 0;
    saveJobState(uid, { status: "Running", total, remaining: numbers, reg: [], unreg: [], failed: [] });

    // 500 numbers per node anti-ban rule
    const MAX_PER_NODE = 500;
    const requiredNodes = Math.ceil(total / MAX_PER_NODE);

    if (nodeCount < requiredNodes) {
        const errTxt = `Anti-Ban Shield: Connect at least ${requiredNodes} active WhatsApp node(s) for ${total} numbers (1 node = ${MAX_PER_NODE} max, active: ${nodeCount}).`;
        if (state.pushUserNotification) state.pushUserNotification(uid, errTxt, "error");
        if (state.pushNotification) state.pushNotification(errTxt, "error");
        notifyUserWA(uid, `🛑 *Anti-Ban Shield*\n\n${errTxt}`).catch(() => {});
        state.updateWebState(uid, { status: "Cancelled", error: errTxt });
        state.removeProcessing(uid);
        return;
    }

    const dynConfig = config.dynamic;
    const concurrentLimit = nodeCount * 15;
    const batches = chunkArray(numbers, concurrentLimit);

    try {
        for (const batch of batches) {
            if (state.getWebState(uid)?.status === "Cancelled") break;

            const batchPromises = batch.map(async (numStr, idx) => {
                const sock = activeSocks[idx % nodeCount];
                const num = numStr.replace(/[^0-9]/g, "");

                if (!num) { failed.push(String(numStr)); return; }

                try {
                    await delay((idx % nodeCount) * 15 + Math.floor(Math.random() * 50));
                    const startCall = Date.now();

                    const [result] = await Promise.race([
                        sock.onWhatsApp(num),
                        new Promise((_, rej) => setTimeout(() => rej(new Error("timeout")), 15000)),
                    ]);

                    const latency = Date.now() - startCall;
                    if (state.updateNodeHealth) state.updateNodeHealth(sock.user?.id || "node", latency);
                    if (state.recordNodeResult) state.recordNodeResult(sock, true, latency);

                    if (result?.exists) {
                        let isBiz = false, about = "N/A", dp = "No DP";
                        let bizCategory = "N/A", bizEmail = "N/A", bizWebsite = "N/A";
                        const jid = result.jid;

                        try {
                            const biz = await sock.getBusinessProfile(jid);
                            if (biz) {
                                isBiz = true;
                                bizCount++;
                                if (biz.category) bizCategory = biz.category;
                                if (biz.email) bizEmail = biz.email;
                                if (biz.website && biz.website.length) bizWebsite = biz.website[0];
                            }
                        } catch (_) {}

                        try { about = (await sock.fetchStatus(jid))?.status || about; } catch (_) {}
                        try { dp = await sock.profilePictureUrl(jid, "image"); } catch (_) {}

                        reg.push({
                            num: "+" + num,
                            isBiz,
                            about,
                            dp,
                            bizCategory,
                            bizEmail,
                            bizWebsite,
                        });
                    } else {
                        unreg.push("+" + num);
                    }
                } catch (_) {
                    if (state.recordNodeResult) state.recordNodeResult(sock, false, 0);
                    failed.push("+" + num);
                }
            });

            await Promise.allSettled(batchPromises);
            checked = reg.length + unreg.length + failed.length;

            saveJobState(uid, { status: "Running", total, checked, remaining: numbers.slice(checked), reg, unreg, failed, bizCount });
            state.updateWebState(uid, {
                current: checked,
                reg: reg.length,
                unreg: unreg.length,
                failed: failed.length,
                bizCount,
                nodes: nodeCount,
                status: "Checking",
            });
        }

        if (state.getWebState(uid)?.status !== "Cancelled") {
            const finalDuration = Date.now() - startedAt;

            state.updateWebState(uid, {
                current: total,
                reg: reg.length,
                unreg: unreg.length,
                failed: failed.length,
                bizCount,
                nodes: nodeCount,
                status: "Completed",
            });
            appendHistory(uid, { total, reg: reg.length, unreg: unreg.length, failed: failed.length, bizCount, duration: finalDuration });
            saveJobState(uid, { status: "Completed", total, checked: total, remaining: [], reg, unreg, failed, bizCount, duration: finalDuration });

            state.lastResults[uid] = { reg, unreg, failed };
            if (state.pushUserNotification) {
                state.pushUserNotification(uid, `✅ Job completed: ${reg.length} found, ${unreg.length} unregistered, ${failed.length} failed`, "success");
            }

            // Send scan summary + result files to user's WhatsApp (if linked)
            (async () => {
                try {
                    const summary =
                        `✅ *Scan Complete!*\n\n` +
                        `📊 *Total:* ${total}\n` +
                        `✅ *Registered:* ${reg.length}\n` +
                        `❌ *Unregistered:* ${unreg.length}\n` +
                        `⚠️ *Failed:* ${failed.length}\n` +
                        `💼 *Business:* ${bizCount}\n` +
                        `⏱️ *Duration:* ${fmtDuration(finalDuration)}\n` +
                        `🌐 ${config.DASHBOARD_URL}/checker`;
                    const r = await notifyUserWA(uid, summary);
                    if (r && r.ok) {
                        const stamp = Date.now();
                        const txtBuf = Buffer.from(buildResultText(reg, unreg, { total, duration: finalDuration, failed }), "utf-8");
                        const csvBuf = Buffer.from("\ufeff" + buildResultCSV(reg, unreg, failed), "utf-8");
                        await sendWhatsAppDocument(uid, txtBuf, `WSCheck_${uid}_${stamp}.txt`, "text/plain", `📄 TXT Result | ✅ ${reg.length} | ❌ ${unreg.length}`);
                        await sendWhatsAppDocument(uid, csvBuf, `WSCheck_${uid}_${stamp}.csv`, "text/csv", `📊 CSV Result | Duration: ${fmtDuration(finalDuration)}`);
                    }
                } catch (_) {}
            })();

            if (dynConfig.ENABLE_WEBHOOKS) {
                const db = getDB();
                const u = db.users[Number(uid)];
                if (u && u.webhookUrl) {
                    await triggerWebhook(u.webhookUrl, {
                        event: "scan_completed",
                        userId: uid,
                        totalScanned: total,
                        registered: reg,
                        unregistered: unreg,
                        failed,
                        durationMs: finalDuration,
                        timestamp: new Date().toISOString(),
                    });
                }
            }
        }
    } catch (err) {
        console.error("❌ [Checker Error]:", err);
        state.updateWebState(uid, { status: "Error", error: err.message });
    } finally {
        if (state.getWebState(uid)?.status === "Cancelled") {
            saveJobState(uid, { status: "Cancelled", total, checked, remaining: numbers.slice(checked), reg, unreg, failed, bizCount });
        }
        state.removeProcessing(uid);
    }
}

module.exports = { runHumanChecker };
