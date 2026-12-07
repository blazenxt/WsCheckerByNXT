<?php
declare(strict_types=1);

$ctx = app_context();
$sid = $shareId ?? '';
$res = $sid !== '' ? api_request('GET', '/api/share/' . rawurlencode($sid), null, false, 5) : ['ok' => false];
$share = $res['data']['share'] ?? null;

render_public_start('Shared Results', $ctx, '/share');

if (!$res['ok'] || !is_array($share)) {
    ?>
    <div class="auth-wrap" style="max-width: 520px;">
      <div class="card" style="text-align: center; padding: 36px 28px;">
        <div class="badge badge-danger" style="margin-bottom: 12px;">Unavailable</div>
        <h1 style="margin: 0 0 8px; font-size: 20px;">Share link expired or not found</h1>
        <p class="muted" style="margin: 0 0 20px;">Result shares remain active for 24 hours after creation.</p>
        <a href="/" class="btn btn-primary">Go to Home</a>
      </div>
    </div>
    <?php
    render_public_end($ctx);
    exit;
}

$results = $share['results'] ?? [];
$reg = is_array($results['reg'] ?? null) ? $results['reg'] : [];
$unreg = is_array($results['unreg'] ?? null) ? $results['unreg'] : [];
$failed = is_array($results['failed'] ?? null) ? $results['failed'] : [];

$allNums = [];
foreach ($reg as $item) {
    $allNums[] = is_array($item) ? (string)($item['num'] ?? '') : (string)$item;
}
foreach ($unreg as $u) {
    $allNums[] = is_array($u) ? (string)($u['num'] ?? '') : (string)$u;
}
foreach ($failed as $f) {
    $allNums[] = is_array($f) ? (string)($f['num'] ?? '') : (string)$f;
}
$allNums = array_values(array_filter($allNums, static fn($x) => $x !== ''));
?>
<div class="card">
  <div class="card-header">
    <div>
      <h2 class="card-title">Shared Scan Snapshot</h2>
      <p class="card-subtitle">Created <?= time_local($share['createdAt'] ?? null, 'datetime-tz') ?> &middot; ID: <span class="mono"><?= e($share['id'] ?? $sid) ?></span></p>
    </div>
    <button type="button" class="btn btn-primary btn-sm" onclick="copyText(<?= e(json_encode(implode("\n", $allNums))) ?>, 'Copied all shared numbers')">
      Copy All Numbers
    </button>
  </div>

  <div class="stats-grid">
    <div class="stat-card">
      <div class="stat-label">Registered</div>
      <div class="stat-value mono" style="color: var(--accent-fg);"><?= count($reg) ?></div>
    </div>
    <div class="stat-card">
      <div class="stat-label">Unregistered</div>
      <div class="stat-value mono" style="color: var(--danger);"><?= count($unreg) ?></div>
    </div>
    <div class="stat-card">
      <div class="stat-label">Failed / Unknown</div>
      <div class="stat-value mono" style="color: var(--amber);"><?= count($failed) ?></div>
    </div>
  </div>

  <div class="table-wrap" style="max-height: 500px; overflow-y: auto;">
    <table class="data-table">
      <thead>
        <tr>
          <th style="width: 60px;">#</th>
          <th>Number</th>
          <th>Status</th>
          <th>Details</th>
        </tr>
      </thead>
      <tbody>
        <?php
        $row = 0;
        foreach ($reg as $item):
            if ($row >= 400) break;
            $row++;
            $num = is_array($item) ? ($item['num'] ?? '') : $item;
            $isBiz = is_array($item) && !empty($item['isBiz']);
            $about = is_array($item) ? (string)($item['about'] ?? '') : '';
            ?>
            <tr>
              <td class="mono muted"><?= $row ?></td>
              <td class="mono"><?= e($num) ?></td>
              <td><span class="badge <?= $isBiz ? 'badge-warning' : 'badge-success' ?>"><?= $isBiz ? 'Business' : 'Registered' ?></span></td>
              <td class="muted small"><?= e($about !== '' ? mb_strimwidth($about, 0, 80, '...') : '—') ?></td>
            </tr>
        <?php endforeach; ?>
        <?php foreach ($unreg as $u):
            if ($row >= 400) break;
            $row++;
            $num = is_array($u) ? ($u['num'] ?? '') : $u;
            ?>
            <tr>
              <td class="mono muted"><?= $row ?></td>
              <td class="mono"><?= e($num) ?></td>
              <td><span class="badge badge-danger">Unregistered</span></td>
              <td class="muted small">—</td>
            </tr>
        <?php endforeach; ?>
        <?php foreach ($failed as $f):
            if ($row >= 400) break;
            $row++;
            $num = is_array($f) ? ($f['num'] ?? '') : $f;
            ?>
            <tr>
              <td class="mono muted"><?= $row ?></td>
              <td class="mono"><?= e($num) ?></td>
              <td><span class="badge badge-warning">Failed</span></td>
              <td class="muted small">—</td>
            </tr>
        <?php endforeach; ?>
        <?php if ($row === 0): ?>
            <tr><td colspan="4" class="muted" style="text-align: center; padding: 28px;">No numbers recorded in this snapshot.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>
<?php
render_public_end($ctx);
