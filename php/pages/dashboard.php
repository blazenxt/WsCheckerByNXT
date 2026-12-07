<?php
declare(strict_types=1);

$ctx = require_login();
$auth = $ctx['auth'];
$user = $ctx['user'];
$uid = (string)$user['id'];

if (is_post() && ($_POST['action'] ?? '') === 'resume_job') {
    if (!verify_post_csrf()) {
        set_flash('Security token mismatch.', 'error');
        redirect('/dashboard');
    }
    $res = api_request('POST', '/api/resume-job', ['uid' => (int)$uid], false, 10);
    if ($res['ok']) {
        $msg = !empty($res['data']['queued']) ? 'Resumed job queued cleanly.' : 'Resumed interrupted job! Check progress in Checker.';
        set_flash($msg, 'success');
        redirect('/checker');
    } else {
        set_flash((string)($res['error'] ?: 'Could not resume job.'), 'error');
        redirect('/dashboard');
    }
}

$sessRes = api_request('GET', '/api/my-sessions?uid=' . rawurlencode($uid), null, false, 4);
$histRes = api_request('GET', '/api/history/' . rawurlencode($uid), null, false, 4);
$resumeRes = api_request('GET', '/api/resume-info/' . rawurlencode($uid), null, false, 3);
$listsRes = api_request('GET', '/api/lists', null, false, 3);

$sessions = $sessRes['data']['sessions'] ?? [];
$history = $histRes['data']['history'] ?? [];
$resumeJob = $resumeRes['data']['job'] ?? null;
$savedLists = $listsRes['data']['lists'] ?? [];

$connectedMine = count(array_filter($sessions, static fn($s) => ($s['status'] ?? '') === 'Connected'));
$totalScanned = 0;
foreach ($history as $h) {
    $totalScanned += (int)($h['total'] ?? 0);
}
$remainingCount = is_array($resumeJob['remaining'] ?? null) ? count($resumeJob['remaining']) : 0;

render_app_start('Dashboard', '/dashboard', $ctx);
?>
<div class="stats-grid">
  <div class="stat-card">
    <div class="stat-label">Account Plan</div>
    <div class="stat-value" style="font-size: 20px;"><?= e(user_tier_label($auth)) ?></div>
    <div class="stat-meta"><?= e(fmt_expiry($user)) ?></div>
  </div>
  <div class="stat-card">
    <div class="stat-label">Your Active Nodes</div>
    <div class="stat-value mono"><?= $connectedMine ?> / <?= count($sessions) ?></div>
    <div class="stat-meta"><a href="/sessions" class="link-btn">Manage sessions</a></div>
  </div>
  <div class="stat-card">
    <div class="stat-label">Numbers Checked</div>
    <div class="stat-value mono"><?= number_format($totalScanned) ?></div>
    <div class="stat-meta">Across <?= count($history) ?> completed <?= count($history) === 1 ? 'scan' : 'scans' ?></div>
  </div>
  <div class="stat-card">
    <div class="stat-label">Saved Lists</div>
    <div class="stat-value mono"><?= count($savedLists) ?></div>
    <div class="stat-meta"><a href="/lists" class="link-btn">Open list library</a></div>
  </div>
</div>

<?php if ($remainingCount > 0): ?>
  <div class="alert alert-warning" style="margin-bottom: 18px;">
    <div>
      <strong>Interrupted check found:</strong>
      <?= number_format($remainingCount) ?> unchecked numbers remaining from an earlier job.
    </div>
    <form method="POST" action="/dashboard" style="margin: 0;">
      <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action" value="resume_job">
      <button type="submit" class="btn btn-amber btn-sm">Resume Remaining</button>
    </form>
  </div>
<?php endif; ?>

<div class="grid-2">
  <div class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title">Recent Checks</h2>
        <p class="card-subtitle">Latest verification runs on your account</p>
      </div>
      <a href="/history" class="btn btn-ghost btn-sm">View All</a>
    </div>

    <?php if (empty($history)): ?>
      <div class="empty-state">
        No scans completed yet. <a href="/checker" class="link-btn">Run your first check</a>
      </div>
    <?php else: ?>
      <div class="table-wrap">
        <table class="data-table">
          <thead>
            <tr>
              <th>Date</th>
              <th class="num-col">Reg</th>
              <th class="num-col">Biz</th>
              <th class="num-col">Total</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach (array_slice($history, 0, 8) as $row): ?>
              <tr>
                <td class="small"><?= e($row['date'] ?? '—') ?></td>
                <td class="num-col mono" style="color: var(--accent-fg);"><?= (int)($row['reg'] ?? 0) ?></td>
                <td class="num-col mono" style="color: var(--amber);"><?= (int)($row['isBiz'] ?? 0) ?></td>
                <td class="num-col mono"><strong><?= (int)($row['total'] ?? 0) ?></strong></td>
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
        <h2 class="card-title">Quick Actions</h2>
        <p class="card-subtitle">Common workflows &amp; shortcuts</p>
      </div>
    </div>

    <div style="display: grid; gap: 10px;">
      <a href="/checker" class="btn btn-primary">Launch Number Checker</a>
      <a href="/sessions" class="btn btn-secondary">Connect or Manage WhatsApp Nodes</a>
      <div class="grid-2" style="gap: 10px;">
        <a href="/lists" class="btn btn-ghost">Saved Target Lists</a>
        <a href="/templates" class="btn btn-ghost">Scan Templates</a>
      </div>
      <div class="grid-2" style="gap: 10px;">
        <a href="/profile" class="btn btn-ghost">API Keys &amp; Webhooks</a>
        <a href="/docs" class="btn btn-ghost">REST API Docs</a>
      </div>
      <?php if (!empty($auth['isAdmin'])): ?>
        <a href="/admin" class="btn btn-danger">Open Admin Console</a>
      <?php endif; ?>
    </div>
  </div>
</div>
<?php
render_app_end($ctx);
