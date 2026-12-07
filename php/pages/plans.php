<?php
declare(strict_types=1);

$ctx = require_login();
$auth = $ctx['auth'];
$isOwner = !empty($auth['isOwner']);
$isAdmin = !empty($auth['isAdmin']);

if (is_post()) {
    if (!verify_post_csrf()) {
        set_flash('Security token mismatch.', 'error');
        redirect('/plans');
    }
    $action = (string)($_POST['action'] ?? '');
    if ($action === 'request_upgrade') {
        $r = api_request('POST', '/api/premium-request', [], false, 6);
        set_flash($r['ok'] ? 'Upgrade request submitted.' : 'Failed to request upgrade.', $r['ok'] ? 'success' : 'error');
        redirect('/plans');
    }
    if ($action === 'save_plans' && $isOwner) {
        $rawJson = trim((string)($_POST['plansJson'] ?? ''));
        $decoded = json_decode($rawJson, true);
        if (!is_array($decoded)) {
            set_flash('Invalid JSON structure for plans.', 'error');
            redirect('/plans');
        }
        $r = api_request('POST', '/api/admin/plans', ['plans' => $decoded], false, 6);
        set_flash($r['ok'] ? 'System plans configuration saved.' : 'Failed to update plans.', $r['ok'] ? 'success' : 'error');
        redirect('/plans');
    }
}

$plansData = null;
if ($isAdmin) {
    $pr = api_request('GET', '/api/admin/plans', null, false, 4);
    if ($pr['ok']) {
        $plansData = $pr['data']['plans'] ?? null;
    }
}

render_app_start('Plans & Tiers', '/plans', $ctx);
?>
<div class="alert alert-info">
  <div>
    Current System Mode: <strong><?= strtoupper(e((string)($auth['systemMode'] ?? 'subscription'))) ?></strong>
    &middot; Your Tier: <strong><?= e(user_tier_label($auth)) ?></strong>
  </div>
  <form method="POST" action="/plans" style="margin: 0;">
    <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
    <input type="hidden" name="action" value="request_upgrade">
    <button type="submit" class="btn btn-amber btn-sm">Request Tier Upgrade</button>
  </form>
</div>

<div class="grid-3">
  <div class="card">
    <div class="card-header">
      <h2 class="card-title">Free Tier</h2>
      <span class="badge">Starter</span>
    </div>
    <ul style="margin: 0; padding-left: 18px; color: var(--text-muted); display: grid; gap: 8px; font-size: 13px;">
      <li>Basic WhatsApp registration checking</li>
      <li>Shared pool node access</li>
      <li>Standard scan speed &amp; CSV/TXT export</li>
      <li>Saved lists &amp; scan templates</li>
    </ul>
  </div>

  <div class="card" style="border-color: var(--accent);">
    <div class="card-header">
      <h2 class="card-title">PRO Tier</h2>
      <span class="badge badge-success">Recommended</span>
    </div>
    <ul style="margin: 0; padding-left: 18px; color: var(--text-muted); display: grid; gap: 8px; font-size: 13px;">
      <li>Higher concurrent checking limits</li>
      <li>REST API key &amp; automated webhooks</li>
      <li>Private WhatsApp node load balancing</li>
      <li>Priority support &amp; shared result links</li>
    </ul>
  </div>

  <div class="card">
    <div class="card-header">
      <h2 class="card-title">VIP Tier</h2>
      <span class="badge badge-warning">Enterprise</span>
    </div>
    <ul style="margin: 0; padding-left: 18px; color: var(--text-muted); display: grid; gap: 8px; font-size: 13px;">
      <li>Maximum throughput across multi-node clusters</li>
      <li>Full batch REST API access</li>
      <li>Secondary scoped API keys</li>
      <li>Dedicated account support</li>
    </ul>
  </div>
</div>

<?php if ($isOwner && is_array($plansData)): ?>
  <div class="card" style="margin-top: 16px;">
    <div class="card-header">
      <div>
        <h2 class="card-title">Owner Plans Metadata</h2>
        <p class="card-subtitle">Edit system plan definitions JSON (`POST /api/admin/plans`)</p>
      </div>
    </div>
    <form method="POST" action="/plans">
      <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action" value="save_plans">
      <div class="form-group">
        <textarea name="plansJson" class="textarea mono" rows="10"><?= e(json_encode($plansData, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)) ?></textarea>
      </div>
      <button type="submit" class="btn btn-primary btn-sm">Save Plans JSON</button>
    </form>
  </div>
<?php endif; ?>
<?php
render_app_end($ctx);
