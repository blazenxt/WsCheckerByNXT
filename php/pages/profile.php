<?php
declare(strict_types=1);

$ctx = require_login();
$auth = $ctx['auth'];
$user = $ctx['user'];
$uid = (string)$user['id'];
$secondaryKeyGenerated = '';

if (is_post()) {
    if (!verify_post_csrf()) {
        set_flash('Security token mismatch.', 'error');
        redirect('/profile');
    }
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'request_upgrade') {
        $r = api_request('POST', '/api/premium-request', [], false, 6);
        set_flash($r['ok'] ? 'Upgrade request sent to administrators.' : (string)($r['error'] ?: 'Request failed.'), $r['ok'] ? 'success' : 'error');
        redirect('/profile');
    }

    if ($action === 'redeem_voucher') {
        $code = trim((string)($_POST['code'] ?? ''));
        $r = api_request('POST', '/api/user/redeem-voucher', ['code' => $code], false, 6);
        if ($r['ok']) {
            set_flash('Voucher activated: ' . ($r['data']['type'] ?? 'PRO') . ' (' . ($r['data']['days'] ?? 30) . ' days)!', 'success');
        } else {
            set_flash((string)($r['error'] ?: 'Invalid or expired voucher code.'), 'error');
        }
        redirect('/profile');
    }

    if ($action === 'reset_engine') {
        $r = api_request('POST', '/api/reset', ['uid' => (int)$uid], false, 6);
        set_flash($r['ok'] ? 'User checker engine state reset cleanly.' : 'Reset failed.', $r['ok'] ? 'success' : 'error');
        redirect('/profile');
    }

    if ($action === 'generate_api') {
        $r = api_request('POST', '/api/user/generate-api', ['uid' => (int)$uid], false, 6);
        set_flash($r['ok'] ? 'New primary API key generated.' : (string)($r['error'] ?: 'PRO/VIP tier required.'), $r['ok'] ? 'success' : 'error');
        redirect('/profile');
    }

    if ($action === 'revoke_api') {
        $r = api_request('POST', '/api/api-key/revoke', [], false, 6);
        set_flash($r['ok'] ? 'Primary API key revoked.' : 'Could not revoke API key.', $r['ok'] ? 'success' : 'error');
        redirect('/profile');
    }

    if ($action === 'secondary_api') {
        $exp = (string)($_POST['expiry'] ?? 'never');
        $r = api_request('POST', '/api/api-key/secondary', ['expiry' => $exp], false, 6);
        if ($r['ok'] && !empty($r['data']['key'])) {
            $secondaryKeyGenerated = (string)$r['data']['key'];
            set_flash('Secondary API key generated. Copy it below now.', 'success');
        } else {
            set_flash((string)($r['error'] ?: 'Could not create secondary key.'), 'error');
            redirect('/profile');
        }
    }

    if ($action === 'save_webhook') {
        $webhook = trim((string)($_POST['webhook'] ?? ''));
        $r = api_request('POST', '/api/user/set-webhook', ['webhook' => $webhook], false, 6);
        set_flash($r['ok'] ? 'Webhook URL saved.' : (string)($r['error'] ?: 'Invalid webhook URL.'), $r['ok'] ? 'success' : 'error');
        redirect('/profile');
    }

    if ($action === 'test_webhook') {
        $r = api_request('POST', '/api/webhook/test', [], false, 10);
        set_flash($r['ok'] ? 'Webhook test succeeded!' : (string)($r['error'] ?: 'Webhook test failed (check logs).'), $r['ok'] ? 'success' : 'error');
        redirect('/webhooks');
    }
}

$usageRes = api_request('GET', '/api/user/api-usage', null, false, 4);
$usage = $usageRes['data']['usage'] ?? [];
$apiKey = (string)($user['apiKey'] ?? '');
$webhookUrl = (string)($user['webhookUrl'] ?? '');

render_app_start('API & Webhooks', $activeRoute ?? '/profile', $ctx);
?>
<div class="grid-2" style="align-items: start;">
  <!-- Account & Plan -->
  <div class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title">Account Summary</h2>
        <p class="card-subtitle"><?= e($user['name'] ?: $user['username']) ?> &middot; @<?= e($user['username']) ?></p>
      </div>
      <span class="badge <?= (!empty($auth['isVIP']) || !empty($auth['isOwner'])) ? 'badge-warning' : 'badge-success' ?>">
        <?= e(user_tier_label($auth)) ?>
      </span>
    </div>

    <div class="stats-grid" style="grid-template-columns: repeat(2, minmax(0, 1fr));">
      <div class="stat-card">
        <div class="stat-label">User ID</div>
        <div class="stat-value mono" style="font-size: 18px;">#<?= e($uid) ?></div>
      </div>
      <div class="stat-card">
        <div class="stat-label">Membership</div>
        <div class="stat-value" style="font-size: 16px;"><?= e(fmt_expiry($user)) ?></div>
      </div>
    </div>

    <div class="inline-form" style="margin-bottom: 18px;">
      <form method="POST" action="/profile" style="margin: 0;">
        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="request_upgrade">
        <button type="submit" class="btn btn-amber btn-sm">Request Upgrade</button>
      </form>
      <form method="POST" action="/profile" style="margin: 0;">
        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="reset_engine">
        <button type="submit" class="btn btn-ghost btn-sm">Reset Engine Lock</button>
      </form>
      <a href="/plans" class="btn btn-ghost btn-sm">Compare Plans</a>
    </div>

    <div style="border-top: 1px solid var(--border); padding-top: 16px;">
      <h3 class="card-title" style="font-size: 14px; margin-bottom: 8px;">Redeem Promo Voucher</h3>
      <form method="POST" action="/profile" class="inline-form">
        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="redeem_voucher">
        <input class="input mono" name="code" type="text" placeholder="Enter voucher code (e.g. PRO-XXXX)" style="flex: 1;" required>
        <button type="submit" class="btn btn-primary btn-sm">Redeem</button>
      </form>
    </div>
  </div>

  <!-- REST API Key & Usage -->
  <div class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title">REST API Keys</h2>
        <p class="card-subtitle">Authenticate external integrations via `/api/v1/check` &amp; batch endpoints</p>
      </div>
      <a href="/docs" class="btn btn-ghost btn-sm">API Docs</a>
    </div>

    <div class="form-group">
      <label class="form-label">Primary API Key</label>
      <div class="inline-form">
        <input type="text" class="input mono" readonly value="<?= e($apiKey !== '' ? $apiKey : 'No API key generated yet') ?>" style="flex: 1;">
        <?php if ($apiKey !== ''): ?>
          <button type="button" class="btn btn-secondary btn-sm" onclick="copyText(<?= e(json_encode($apiKey)) ?>, 'API Key copied')">Copy</button>
        <?php endif; ?>
      </div>
    </div>

    <div class="inline-form" style="margin-bottom: 16px;">
      <form method="POST" action="/profile" style="margin: 0;">
        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="generate_api">
        <button type="submit" class="btn btn-primary btn-sm"><?= $apiKey !== '' ? 'Regenerate Primary Key' : 'Generate API Key' ?></button>
      </form>
      <?php if ($apiKey !== ''): ?>
        <form method="POST" action="/profile" style="margin: 0;" onsubmit="return confirm('Revoke your primary API key immediately?');">
          <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
          <input type="hidden" name="action" value="revoke_api">
          <button type="submit" class="btn btn-danger btn-sm">Revoke Key</button>
        </form>
      <?php endif; ?>
    </div>

    <div style="padding: 12px; border-radius: var(--radius-md); background: var(--surface-2); border: 1px solid var(--border); margin-bottom: 16px;">
      <div class="small muted" style="margin-bottom: 6px;">Create Secondary Key (Optional Expiry)</div>
      <form method="POST" action="/profile" class="inline-form">
        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="secondary_api">
        <select name="expiry" class="select" style="width: auto; min-width: 140px;">
          <option value="never">No Expiry</option>
          <option value="7">7 Days</option>
          <option value="30">30 Days</option>
        </select>
        <button type="submit" class="btn btn-secondary btn-sm">Generate Secondary</button>
      </form>
      <?php if ($secondaryKeyGenerated !== ''): ?>
        <div class="alert alert-success" style="margin-top: 10px; margin-bottom: 0;">
          <span class="mono small"><?= e($secondaryKeyGenerated) ?></span>
          <button type="button" class="btn btn-ghost btn-sm" onclick="copyText(<?= e(json_encode($secondaryKeyGenerated)) ?>, 'Secondary key copied')">Copy</button>
        </div>
      <?php endif; ?>
    </div>

    <div class="stats-grid" style="margin-bottom: 0; grid-template-columns: repeat(3, minmax(0, 1fr));">
      <div class="stat-card" style="padding: 10px 12px;">
        <div class="stat-label">Requests</div>
        <div class="stat-value mono" style="font-size: 18px;"><?= (int)($usage['requests'] ?? 0) ?></div>
      </div>
      <div class="stat-card" style="padding: 10px 12px;">
        <div class="stat-label">Success</div>
        <div class="stat-value mono" style="font-size: 18px; color: var(--accent-fg);"><?= (int)($usage['success'] ?? 0) ?></div>
      </div>
      <div class="stat-card" style="padding: 10px 12px;">
        <div class="stat-label">Failed</div>
        <div class="stat-value mono" style="font-size: 18px; color: var(--danger);"><?= (int)($usage['fail'] ?? 0) ?></div>
      </div>
    </div>
    <div class="small muted" style="margin-top: 8px;">Last API request: <?= e((string)($usage['lastRequest'] ?? 'Never')) ?></div>
  </div>
</div>

<!-- Webhook Configuration -->
<div class="card">
  <div class="card-header">
    <div>
      <h2 class="card-title">Webhook Delivery</h2>
      <p class="card-subtitle">Receive JSON results on your server automatically when a scan finishes.</p>
    </div>
    <a href="/webhooks" class="btn btn-ghost btn-sm">View Delivery Logs</a>
  </div>

  <form method="POST" action="/profile" class="inline-form" style="margin-bottom: 10px;">
    <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
    <input type="hidden" name="action" value="save_webhook">
    <input type="url" name="webhook" class="input mono" value="<?= e($webhookUrl) ?>" placeholder="https://your-server.com/webhooks/wschecker" style="flex: 1; min-width: 240px;" required>
    <button type="submit" class="btn btn-primary btn-sm">Save Webhook URL</button>
  </form>

  <?php if ($webhookUrl !== ''): ?>
    <form method="POST" action="/profile" style="margin: 0;">
      <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action" value="test_webhook">
      <button type="submit" class="btn btn-secondary btn-sm">Send Test Event</button>
    </form>
  <?php endif; ?>
</div>
<?php
render_app_end($ctx);
