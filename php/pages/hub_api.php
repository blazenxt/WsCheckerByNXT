<?php
declare(strict_types=1);

$ctx = app_context();
$wsUrl = ws_checker_origin();

render_hub_start('Developer API Hub', $ctx, '/api-hub');
?>
<div class="card" style="margin-bottom: 20px;">
  <div class="card-header">
    <div>
      <h1 class="card-title" style="font-size: 20px;">RichxGuyy Checkers Hub — REST API Reference</h1>
      <p class="card-subtitle">Authenticated single and batch verification endpoints powered by <span class="mono">BLAZE-</span> API keys</p>
    </div>
    <a href="<?= e($wsUrl . '/docs') ?>" class="btn btn-primary btn-sm">Open Interactive Explorer</a>
  </div>

  <div class="crm-kv-list">
    <div class="crm-kv-row">
      <span class="crm-kv-key">Production API Origin</span>
      <span class="crm-kv-val mono"><?= e($wsUrl) ?></span>
    </div>
    <div class="crm-kv-row">
      <span class="crm-kv-key">Key Format</span>
      <span class="crm-kv-val mono">BLAZE-&lt;32 uppercase hex characters&gt;</span>
    </div>
    <div class="crm-kv-row">
      <span class="crm-kv-key">Required Plan Tier</span>
      <span class="crm-kv-val">PRO or VIP subscription active on key owner UID</span>
    </div>
    <div class="crm-kv-row">
      <span class="crm-kv-key">Public Status Feed</span>
      <span class="crm-kv-val mono">GET <?= e(hub_origin()) ?>/api/public-status</span>
    </div>
  </div>
</div>

<div class="grid-2" style="margin-bottom: 20px;">
  <div class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title">1. Single Number Verification</h2>
        <p class="card-subtitle"><span class="mono">GET /api/v1/check</span></p>
      </div>
      <span class="badge badge-success">GET</span>
    </div>
    <pre class="code-block">GET <?= e($wsUrl) ?>/api/v1/check?key=BLAZE-YOUR_KEY&amp;number=919876543210

# Response 200 OK
{
  "ok": true,
  "number": "919876543210",
  "exists": true,
  "isBusiness": true,
  "category": "Shopping &amp; Retail",
  "about": "Hey there! I am using WhatsApp.",
  "dp": "https://..."
}</pre>
  </div>

  <div class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title">2. Batch Number Verification</h2>
        <p class="card-subtitle"><span class="mono">POST /api/v1/batch-check</span> (up to 100 unique numbers)</p>
      </div>
      <span class="badge badge-info">POST JSON</span>
    </div>
    <pre class="code-block">POST <?= e($wsUrl) ?>/api/v1/batch-check
Content-Type: application/json

{
  "key": "BLAZE-YOUR_KEY",
  "numbers": ["919876543210", "14155550199"]
}

# Response 200 OK
{
  "ok": true,
  "count": 2,
  "results": [
    { "number": "919876543210", "exists": true },
    { "number": "14155550199", "exists": false }
  ]
}</pre>
  </div>
</div>

<div class="grid-2" id="tg" style="margin-bottom: 20px;">
  <div class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title">3. Single Telegram Target Verification</h2>
        <p class="card-subtitle"><span class="mono">GET /api/v1/tg/check</span></p>
      </div>
      <span class="badge badge-success">GET</span>
    </div>
    <pre class="code-block">GET <?= e($wsUrl) ?>/api/v1/tg/check?key=BLAZE-YOUR_KEY&amp;target=@telegram

# Response 200 OK
{
  "ok": true,
  "target": "@telegram",
  "handle": "telegram",
  "kind": "handle",
  "status": "registered",
  "exists": true,
  "entityType": "Channel",
  "title": "Telegram News",
  "verified": true,
  "latencyMs": 148
}</pre>
  </div>

  <div class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title">4. Batch Telegram Verification</h2>
        <p class="card-subtitle"><span class="mono">POST /api/v1/tg/batch-check</span> (up to 100 unique targets)</p>
      </div>
      <span class="badge badge-info">POST JSON</span>
    </div>
    <pre class="code-block">POST <?= e($wsUrl) ?>/api/v1/tg/batch-check
Content-Type: application/json

{
  "key": "BLAZE-YOUR_KEY",
  "targets": ["@telegram", "@BotFather", "t.me/+inviteCode"]
}

# Response 200 OK
{
  "ok": true,
  "count": 3,
  "summary": { "registered": 2, "available": 0, "invalid": 1 },
  "results": [ ... ]
}</pre>
  </div>
</div>

<div class="card">
  <div class="card-header">
    <div>
      <h2 class="card-title" style="font-size: 20px;">Status &amp; Error Codes</h2>
      <p class="card-subtitle">Consistent JSON errors returned across <span class="mono">/api/v1/*</span> endpoints</p>
    </div>
  </div>
  <div class="table-wrap">
    <table class="data-table">
      <thead><tr><th>HTTP Code</th><th>Meaning</th><th>Typical Cause</th></tr></thead>
      <tbody>
        <tr><td class="mono"><strong>200</strong></td><td>Success</td><td class="small muted">Check completed; payload contains verification fields.</td></tr>
        <tr><td class="mono"><strong>400</strong></td><td>Bad Request</td><td class="small muted">Missing key, malformed phone/TG target, or empty array input.</td></tr>
        <tr><td class="mono"><strong>401</strong></td><td>Unauthorized</td><td class="small muted">Invalid, revoked, or expired <span class="mono">BLAZE-</span> API key.</td></tr>
        <tr><td class="mono"><strong>403</strong></td><td>Forbidden</td><td class="small muted">PRO/VIP plan required or subscription expired.</td></tr>
        <tr><td class="mono"><strong>429</strong></td><td>Rate Limited</td><td class="small muted">API rate limiter threshold exceeded (600 req/min per IP + route).</td></tr>
        <tr><td class="mono"><strong>500</strong></td><td>No Nodes / Timeout</td><td class="small muted">No active WhatsApp nodes available on owner/shared pool or upstream 10s timeout.</td></tr>
      </tbody>
    </table>
  </div>
</div>
<?php
render_hub_end($ctx);
