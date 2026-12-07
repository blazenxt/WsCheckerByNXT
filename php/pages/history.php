<?php
declare(strict_types=1);

$ctx = require_login();
$uid = (string)$ctx['user']['id'];

$res = api_request('GET', '/api/history/' . rawurlencode($uid), null, false, 5);
$history = $res['data']['history'] ?? [];

render_app_start('Scan History', '/history', $ctx);
?>
<div class="card">
  <div class="card-header">
    <div>
      <h2 class="card-title">Completed Scans</h2>
      <p class="card-subtitle">Summary logs of previous verification batches.</p>
    </div>
    <a href="/checker" class="btn btn-primary btn-sm">New Scan</a>
  </div>

  <?php if (empty($history)): ?>
    <div class="empty-state">No scan history recorded yet.</div>
  <?php else: ?>
    <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            <th style="width: 56px;">#</th>
            <th>Date</th>
            <th class="num-col">Registered</th>
            <th class="num-col">Business</th>
            <th class="num-col">Unregistered</th>
            <th class="num-col">Total</th>
            <th class="num-col">Export</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($history as $i => $h):
            $txtPayload = "WS CHECKER v2 — HISTORY LOG\nDate: " . ($h['date'] ?? '') .
              "\nTotal: " . ($h['total'] ?? 0) .
              "\nRegistered: " . ($h['reg'] ?? 0) .
              "\nBusiness: " . ($h['isBiz'] ?? 0) .
              "\nUnregistered: " . ($h['unreg'] ?? 0) . "\n";
          ?>
            <tr>
              <td class="mono muted"><?= $i + 1 ?></td>
              <td><?= e($h['date'] ?? '—') ?></td>
              <td class="num-col mono" style="color: var(--accent-fg);"><?= (int)($h['reg'] ?? 0) ?></td>
              <td class="num-col mono" style="color: var(--amber);"><?= (int)($h['isBiz'] ?? 0) ?></td>
              <td class="num-col mono" style="color: var(--danger);"><?= (int)($h['unreg'] ?? 0) ?></td>
              <td class="num-col mono"><strong><?= (int)($h['total'] ?? 0) ?></strong></td>
              <td class="num-col">
                <button
                  type="button"
                  class="btn btn-ghost btn-sm"
                  onclick="downloadFile('HistoryLog_Scan_<?= $i + 1 ?>.txt', 'text/plain;charset=utf-8', <?= e(json_encode($txtPayload)) ?>)"
                >
                  Download TXT
                </button>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>
<?php
render_app_end($ctx);
