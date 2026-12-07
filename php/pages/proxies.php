<?php
declare(strict_types=1);

$ctx = require_admin();
$isOwner = !empty($ctx['auth']['isOwner']);

if (is_post()) {
    if (!verify_post_csrf()) {
        set_flash('Security token mismatch.', 'error');
        redirect('/proxies');
    }
    $action = (string)($_POST['action'] ?? '');
    if ($action === 'reload') {
        $r = api_request('POST', '/api/admin/proxies/reload', [], false, 6);
        set_flash($r['ok'] ? 'Proxy pool reloaded from disk.' : 'Proxy reload failed.', $r['ok'] ? 'success' : 'error');
    }
    if ($action === 'toggle' && $isOwner) {
        $enabled = ($_POST['enabled'] ?? '') === '1';
        $r = api_request('POST', '/api/admin/proxies/toggle', ['enabled' => $enabled], false, 6);
        set_flash($r['ok'] ? ('Proxy pool ' . ($enabled ? 'enabled.' : 'disabled.')) : 'Owner permission required.', $r['ok'] ? 'success' : 'error');
    }
    redirect('/proxies');
}

$res = api_request('GET', '/api/admin/proxies', null, false, 4);
$enabled = !empty($res['data']['enabled']);
$total = (int)($res['data']['total'] ?? 0);
$file = (string)($res['data']['file'] ?? '');
$proxies = $res['data']['proxies'] ?? [];

render_app_start('Proxy Pool', '/proxies', $ctx);
?>
<div class="card">
  <div class="card-header">
    <div>
      <h2 class="card-title">Residential Proxy Pool</h2>
      <p class="card-subtitle">Loaded from <span class="mono"><?= e($file ?: 'proxies.txt') ?></span> &middot; <?= $total ?> proxies</p>
    </div>
    <div class="inline-form">
      <span class="badge <?= $enabled ? 'badge-success' : '' ?>"><?= $enabled ? 'Pool Enabled' : 'Pool Disabled' ?></span>
      <form method="POST" action="/proxies" style="margin: 0;">
        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="reload">
        <button type="submit" class="btn btn-secondary btn-sm">Reload File</button>
      </form>
      <?php if ($isOwner): ?>
        <form method="POST" action="/proxies" style="margin: 0;">
          <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
          <input type="hidden" name="action" value="toggle">
          <input type="hidden" name="enabled" value="<?= $enabled ? '0' : '1' ?>">
          <button type="submit" class="btn <?= $enabled ? 'btn-danger' : 'btn-primary' ?> btn-sm">
            <?= $enabled ? 'Disable Pool' : 'Enable Pool' ?>
          </button>
        </form>
      <?php endif; ?>
    </div>
  </div>

  <?php if (empty($proxies)): ?>
    <div class="empty-state">
      No proxies loaded. Add proxy lines (e.g. <span class="mono">http://user:pass@host:port</span>) to <span class="mono">proxies.txt</span> and reload.
    </div>
  <?php else: ?>
    <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            <th>Proxy ID</th>
            <th>Masked Endpoint</th>
            <th class="num-col">Assigned</th>
            <th class="num-col">Success</th>
            <th class="num-col">Fail</th>
            <th class="num-col">Avg Latency</th>
            <th>Last Error</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($proxies as $p):
            $h = $p['health'] ?? [];
          ?>
            <tr>
              <td class="mono small"><?= e($p['id'] ?? '') ?></td>
              <td class="mono small"><?= e($p['masked'] ?? '') ?></td>
              <td class="num-col mono"><?= (int)($p['assigned'] ?? 0) ?></td>
              <td class="num-col mono" style="color: var(--accent-fg);"><?= (int)($h['success'] ?? 0) ?></td>
              <td class="num-col mono" style="color: var(--danger);"><?= (int)($h['fail'] ?? 0) ?></td>
              <td class="num-col mono"><?= (int)($h['avgLatency'] ?? 0) ?> ms</td>
              <td class="small muted"><?= e($h['lastError'] ?? '—') ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>
<?php
render_app_end($ctx);
