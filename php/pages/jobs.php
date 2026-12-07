<?php
declare(strict_types=1);

$ctx = require_login();

if (is_post()) {
    if (!verify_post_csrf()) {
        set_flash('Security token mismatch.', 'error');
        redirect('/jobs');
    }
    $targetUid = (int)($_POST['uid'] ?? $ctx['user']['id']);
    $r = api_request('POST', '/api/resume-job', ['uid' => $targetUid], false, 10);
    if ($r['ok']) {
        set_flash(!empty($r['data']['queued']) ? 'Resumed job queued cleanly.' : 'Job resumed!', 'success');
        redirect('/checker');
    } else {
        set_flash((string)($r['error'] ?: 'Could not resume job.'), 'error');
        redirect('/jobs');
    }
}

$res = api_request('GET', '/api/jobs', null, false, 5);
$queued = $res['data']['queued'] ?? [];
$jobs = $res['data']['jobs'] ?? [];

render_app_start('Jobs & Queue', '/jobs', $ctx);
?>
<div class="grid-2" style="align-items: start;">
  <div class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title">Queued Jobs (<?= count($queued) ?>)</h2>
        <p class="card-subtitle">Waiting for available worker capacity</p>
      </div>
      <a href="/jobs" class="btn btn-ghost btn-sm">Refresh</a>
    </div>

    <?php if (empty($queued)): ?>
      <div class="empty-state">Queue is empty.</div>
    <?php else: ?>
      <div class="table-wrap">
        <table class="data-table">
          <thead>
            <tr>
              <th>#</th>
              <th>Numbers</th>
              <th>Queued At</th>
              <th>Status</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($queued as $i => $j): ?>
              <tr>
                <td class="mono"><?= $i + 1 ?></td>
                <td class="mono"><?= count($j['numbers'] ?? []) ?></td>
                <td class="small"><?= e(fmt_iso_short($j['queuedAt'] ?? null)) ?></td>
                <td><span class="badge badge-warning">Waiting</span></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>

  <div class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title">Checkpoints &amp; Resumable Jobs (<?= count($jobs) ?>)</h2>
        <p class="card-subtitle">Saved checkpoints from paused or interrupted runs</p>
      </div>
    </div>

    <?php if (empty($jobs)): ?>
      <div class="empty-state">No saved job checkpoints.</div>
    <?php else: ?>
      <div class="table-wrap">
        <table class="data-table">
          <thead>
            <tr>
              <th>User</th>
              <th>Progress</th>
              <th>Remaining</th>
              <th class="num-col">Action</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($jobs as $j):
              $remCount = count($j['remaining'] ?? []);
            ?>
              <tr>
                <td class="mono">#<?= e((string)($j['uid'] ?? '')) ?></td>
                <td>
                  <span class="badge"><?= e((string)($j['status'] ?? 'Job')) ?></span>
                  <div class="mono small muted" style="margin-top: 4px;">
                    <?= (int)($j['checked'] ?? 0) ?> / <?= (int)($j['total'] ?? 0) ?>
                  </div>
                </td>
                <td class="mono"><?= $remCount ?></td>
                <td class="num-col">
                  <?php if ($remCount > 0): ?>
                    <form method="POST" action="/jobs" style="margin: 0;">
                      <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                      <input type="hidden" name="uid" value="<?= e((string)($j['uid'] ?? '')) ?>">
                      <button type="submit" class="btn btn-primary btn-sm">Resume</button>
                    </form>
                  <?php else: ?>
                    <span class="small muted">Done</span>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</div>
<?php
render_app_end($ctx);
