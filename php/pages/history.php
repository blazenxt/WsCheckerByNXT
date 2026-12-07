<?php
declare(strict_types=1);

$ctx = require_login();
$uid = (string)$ctx['user']['id'];

if (is_post()) {
    if (!verify_post_csrf()) {
        set_flash('Security token mismatch.', 'error');
        redirect('/history');
    }
    $targetUid = (int)($_POST['uid'] ?? $uid);
    $r = api_request('POST', '/api/resume-job', ['uid' => $targetUid], false, 10);
    if ($r['ok']) {
        set_flash(!empty($r['data']['queued']) ? 'Resumed job queued cleanly.' : 'Job resumed!', 'success');
        redirect('/checker');
    } else {
        set_flash((string)($r['error'] ?: 'Could not resume job.'), 'error');
        redirect('/history');
    }
}

$histRes = api_request('GET', '/api/history/' . rawurlencode($uid), null, false, 5);
$history = $histRes['data']['history'] ?? [];

$jobsRes = api_request('GET', '/api/jobs', null, false, 4);
$queuedJobs = $jobsRes['data']['queued'] ?? [];
$checkpointJobs = array_values(array_filter(
    $jobsRes['data']['jobs'] ?? [],
    static fn($j) => !empty($j['remaining']) && count($j['remaining']) > 0
));

render_app_start('Scan History', '/history', $ctx);

if (!empty($queuedJobs) || !empty($checkpointJobs)): ?>
  <div class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title">Active &amp; Resumable Jobs</h2>
        <p class="card-subtitle">Queued batches and interrupted checkpoints you can resume</p>
      </div>
    </div>
    <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            <th>State</th>
            <th>Details</th>
            <th class="num-col">Remaining / Total</th>
            <th class="num-col">Action</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($queuedJobs as $qj): ?>
            <tr>
              <td><span class="badge badge-warning">Queued</span></td>
              <td class="small"><?= time_local($qj['queuedAt'] ?? null, 'short-tz') ?></td>
              <td class="num-col mono"><?= count($qj['numbers'] ?? []) ?> numbers</td>
              <td class="num-col"><span class="small muted">Waiting</span></td>
            </tr>
          <?php endforeach; ?>
          <?php foreach ($checkpointJobs as $cj): ?>
            <tr>
              <td><span class="badge"><?= e((string)($cj['status'] ?? 'Paused')) ?></span></td>
              <td class="small"><?= time_local($cj['updatedAt'] ?? null, 'short-tz') ?></td>
              <td class="num-col mono"><?= count($cj['remaining'] ?? []) ?> / <?= (int)($cj['total'] ?? 0) ?></td>
              <td class="num-col">
                <form method="POST" action="/history" style="margin: 0;">
                  <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                  <input type="hidden" name="uid" value="<?= e((string)($cj['uid'] ?? $uid)) ?>">
                  <button type="submit" class="btn btn-primary btn-sm">Resume</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
<?php endif; ?>

<div class="card">
  <div class="card-header">
    <div>
      <h2 class="card-title">Completed Scans (<?= count($history) ?>)</h2>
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
                  <?= icon('download') ?> Download TXT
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
