<?php
declare(strict_types=1);

$ctx = require_login();

if (is_post()) {
    if (!verify_post_csrf()) {
        set_flash('Security token mismatch.', 'error');
        redirect('/webhooks');
    }
    $r = api_request('POST', '/api/webhook/test', [], false, 10);
    set_flash($r['ok'] ? 'Test webhook payload delivered!' : (string)($r['error'] ?: 'Webhook test failed.'), $r['ok'] ? 'success' : 'error');
    redirect('/webhooks');
}

$res = api_request('GET', '/api/webhook/logs', null, false, 4);
$logs = $res['data']['logs'] ?? [];

render_app_start('Webhook Logs', '/webhooks', $ctx);
?>
<div class="card">
  <div class="card-header">
    <div>
      <h2 class="card-title">Recent Deliveries (<?= count($logs) ?>)</h2>
      <p class="card-subtitle">Status codes and errors from outgoing webhook callbacks</p>
    </div>
    <div class="inline-form">
      <form method="POST" action="/webhooks" style="margin: 0;">
        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
        <button type="submit" class="btn btn-primary btn-sm">Send Test Ping</button>
      </form>
      <a href="/profile" class="btn btn-ghost btn-sm">Configure URL</a>
    </div>
  </div>

  <?php if (empty($logs)): ?>
    <div class="empty-state">No webhook deliveries recorded yet.</div>
  <?php else: ?>
    <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            <th>Status</th>
            <th>Type</th>
            <th>Timestamp</th>
            <th class="num-col">HTTP Code</th>
            <th>Error / Note</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($logs as $log):
            $ok = !empty($log['ok']);
          ?>
            <tr>
              <td><span class="badge <?= $ok ? 'badge-success' : 'badge-danger' ?>"><?= $ok ? 'Delivered' : 'Failed' ?></span></td>
              <td class="mono small"><?= e($log['type'] ?? 'webhook') ?></td>
              <td class="small"><?= e(fmt_iso_short($log['ts'] ?? null)) ?></td>
              <td class="num-col mono"><?= e((string)($log['status'] ?? '—')) ?></td>
              <td class="small muted"><?= e($log['error'] ?? '—') ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>
<?php
render_app_end($ctx);
