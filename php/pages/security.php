<?php
declare(strict_types=1);

$ctx = require_owner();

if (is_post()) {
    if (!verify_post_csrf()) {
        set_flash('Security token mismatch.', 'error');
        redirect('/security');
    }
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'session_ttl') {
        $days = max(1, min(90, (int)($_POST['sessionTtlDays'] ?? 7)));
        $r = api_request('POST', '/api/admin/security', ['sessionTtlDays' => $days], false, 6);
        set_flash($r['ok'] ? "Session lifetime set to $days days." : 'Could not update session TTL.', $r['ok'] ? 'success' : 'error');
        redirect('/security');
    }

    if ($action === 'feature_flags') {
        $keys = ['api', 'batchApi', 'webhooks', 'publicShare', 'proxyPool', 'pwa'];
        $features = [];
        foreach ($keys as $k) {
            $features[$k] = !empty($_POST['ff_' . $k]);
        }
        $r = api_request('POST', '/api/admin/feature-flags', ['features' => $features], false, 6);
        set_flash($r['ok'] ? 'System feature flags saved.' : 'Could not save feature flags.', $r['ok'] ? 'success' : 'error');
        redirect('/security');
    }

    if ($action === 'backup_now') {
        $r = api_request('POST', '/api/admin/backup-encrypted', [], false, 15);
        set_flash($r['ok'] ? 'Encrypted backup created: ' . (string)($r['data']['file'] ?? '') : 'Backup creation failed.', $r['ok'] ? 'success' : 'error');
        redirect('/security');
    }

    if ($action === 'backup_schedule') {
        $r = api_request('POST', '/api/admin/backup-schedule', [
            'enabled' => !empty($_POST['enabled']),
            'intervalHours' => max(1, (int)($_POST['intervalHours'] ?? 6)),
            'keep' => max(1, (int)($_POST['keep'] ?? 10)),
        ], false, 6);
        set_flash($r['ok'] ? 'Backup schedule updated.' : 'Schedule update failed.', $r['ok'] ? 'success' : 'error');
        redirect('/security');
    }
}

$res = api_request('GET', '/api/admin/security-center', null, false, 5);
$suspects = $res['data']['suspects'] ?? [];
$features = $res['data']['features'] ?? [];
$security = $res['data']['security'] ?? [];
$ttlDays = (int)($security['sessionTtlDays'] ?? 7);

$flagDefs = [
    'api' => 'REST API v1 (`/api/v1/check`)',
    'batchApi' => 'Batch API (`/api/v1/batch-check`)',
    'webhooks' => 'Outgoing Webhook Callbacks',
    'publicShare' => 'Public 24h Result Share Links',
    'proxyPool' => 'Residential Proxy Pool Routing',
    'pwa' => 'PWA Manifest & Offline Worker',
];

render_app_start('Security Center', '/security', $ctx);
?>
<div class="grid-2" style="align-items: start; margin-bottom: 16px;">
  <div class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title">Session Policy &amp; Backups</h2>
        <p class="card-subtitle">Manage auth cookie expiration and AES-256-GCM encrypted snapshots.</p>
      </div>
    </div>

    <form method="POST" action="/security" class="inline-form" style="margin-bottom: 18px;">
      <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action" value="session_ttl">
      <div style="flex: 1;">
        <label class="form-label" for="ttl-days">Auth Token Lifetime (Days, 1–90)</label>
        <input id="ttl-days" name="sessionTtlDays" type="number" min="1" max="90" class="input mono" value="<?= $ttlDays ?>">
      </div>
      <div style="align-self: flex-end;">
        <button type="submit" class="btn btn-primary btn-sm">Update TTL</button>
      </div>
    </form>

    <div style="border-top: 1px solid var(--border); padding-top: 14px;">
      <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px;">
        <div>
          <strong>Encrypted Database Snapshot</strong>
          <div class="small muted">AES-256-GCM archive saved to data directory</div>
        </div>
        <form method="POST" action="/security" style="margin: 0;">
          <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
          <input type="hidden" name="action" value="backup_now">
          <button type="submit" class="btn btn-amber btn-sm">Run Backup Now</button>
        </form>
      </div>

      <form method="POST" action="/security" class="inline-form" style="padding: 12px; background: var(--surface-2); border: 1px solid var(--border); border-radius: var(--radius-md);">
        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="backup_schedule">
        <label class="check-label">
          <input type="checkbox" name="enabled" value="1" checked>
          <span>Auto-Schedule</span>
        </label>
        <input type="number" name="intervalHours" value="6" min="1" class="input mono" style="width: 75px;" title="Interval (hours)">
        <span class="small muted">hrs · keep</span>
        <input type="number" name="keep" value="10" min="1" class="input mono" style="width: 75px;" title="Max snapshots">
        <button type="submit" class="btn btn-secondary btn-sm">Save Schedule</button>
      </form>
    </div>
  </div>

  <div class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title">System Feature Flags</h2>
        <p class="card-subtitle">Enable or disable platform capabilities globally</p>
      </div>
    </div>

    <form method="POST" action="/security">
      <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action" value="feature_flags">
      <div style="display: grid; gap: 10px; margin-bottom: 16px;">
        <?php foreach ($flagDefs as $key => $label):
          $checked = !array_key_exists($key, $features) || !empty($features[$key]);
        ?>
          <label class="check-label" style="padding: 8px 10px; border: 1px solid var(--border); border-radius: var(--radius-sm); background: var(--surface-2);">
            <input type="checkbox" name="ff_<?= e($key) ?>" value="1" <?= $checked ? 'checked' : '' ?>>
            <span><?= e($label) ?></span>
          </label>
        <?php endforeach; ?>
      </div>
      <button type="submit" class="btn btn-primary btn-block">Save Feature Flags</button>
    </form>
  </div>
</div>

<div class="card">
  <div class="card-header">
    <div>
      <h2 class="card-title">Flagged &amp; High-Volume Accounts (<?= count($suspects) ?>)</h2>
      <p class="card-subtitle">Banned accounts or accounts exceeding 100,000 cumulative checks</p>
    </div>
  </div>

  <?php if (empty($suspects)): ?>
    <div class="empty-state">No flagged accounts detected.</div>
  <?php else: ?>
    <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            <th>User ID</th>
            <th>Name</th>
            <th class="num-col">Checks</th>
            <th>Status</th>
            <th class="num-col">Inspect</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($suspects as $s): ?>
            <tr>
              <td class="mono">#<?= e((string)($s['id'] ?? '')) ?></td>
              <td><?= e($s['name'] ?? '—') ?></td>
              <td class="num-col mono"><?= number_format((int)($s['count'] ?? 0)) ?></td>
              <td><span class="badge <?= !empty($s['banned']) ? 'badge-danger' : 'badge-warning' ?>"><?= !empty($s['banned']) ? 'Banned' : 'High Volume' ?></span></td>
              <td class="num-col"><a href="/admin?inspect=<?= e(rawurlencode((string)($s['id'] ?? ''))) ?>" class="btn btn-ghost btn-sm">Inspect</a></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>
<?php
render_app_end($ctx);
