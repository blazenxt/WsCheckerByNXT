export default {
  async fetch(request, env) {
    if (request.method === "GET") {
      return Response.json({ ok: true, service: "wschecker-mailer", domain: "richxguyy.com" });
    }
    if (request.method !== "POST") {
      return Response.json({ ok: false, error: "Method not allowed" }, { status: 405 });
    }
    let body;
    try {
      body = await request.json();
    } catch {
      return Response.json({ ok: false, error: "Invalid JSON" }, { status: 400 });
    }
    if (!env.MAIL_SECRET || body.secret !== env.MAIL_SECRET) {
      return Response.json({ ok: false, error: "Unauthorized" }, { status: 401 });
    }
    const to = String(body.to || "").trim();
    const from = String(body.from || "noreply@richxguyy.com").trim();
    const subject = String(body.subject || "WS CHECKER Verification Code");
    const text = String(body.text || "");
    const html = String(body.html || "");
    if (!to) {
      return Response.json({ ok: false, error: "Missing recipient email" }, { status: 400 });
    }
    try {
      const result = await env.EMAIL.send({
        from: body.fromName ? { email: from, name: String(body.fromName) } : from,
        to,
        subject,
        text: text || undefined,
        html: html || undefined,
      });
      return Response.json({ ok: true, result: result || null });
    } catch (err) {
      const msg = err && err.message ? err.message : String(err);
      const isPlanLimit = /verified address/i.test(msg);
      return Response.json(
        {
          ok: false,
          code: isPlanLimit ? "CF_WORKERS_FREE_LIMIT" : "CF_EMAIL_ERROR",
          error: isPlanLimit
            ? "Cloudflare Workers Free plan only allows sending to verified Email Routing destination addresses. Upgrade Cloudflare Workers to Paid ($5/mo) to send OTPs to any user email."
            : msg,
        },
        { status: isPlanLimit ? 403 : 500 }
      );
    }
  },
};
