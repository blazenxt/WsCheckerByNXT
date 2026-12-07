<?php
declare(strict_types=1);

$ctx = app_context();
$pub = $ctx['publicStatus'];
$storage = $pub['storage'] ?? [];
$isLoggedIn = $ctx['auth'] !== null;

if ($isLoggedIn) {
    render_app_start('System Status', '/status', $ctx);
} else {
    render_public_start('System Status', $ctx, '/status');
}
?>
<div class="card">
  <div class="card-header">
    <div>
      <h2 class="card-title">Live Infrastructure Status</h2>
      <p class="card-subtitle">Real-time health of the Node engine, WhatsApp nodes, and PostgreSQL store.</p>
    </div>
    <div style="display: flex; align-items: center; gap: 10px;">
      <span class="badge <?= !empty($pub['maintenance']) ? 'badge-warning' : 'badge-success' ?>">
        <?= !empty($pub['maintenance']) ? 'Maintenance Lockdown' : 'All Systems Operational' ?>
      </span>
      <a href="/status" class="btn btn-ghost btn-sm">Refresh</a>
    </div>
  </div>

  <div class="stats-grid">
    <div class="stat-card">
      <div class="stat-label">Connected WA Nodes</div>
      <div class="stat-value mono"><?= (int)($pub['sessions'] ?? 0) ?></div>
      <div class="stat-meta">Live socket connections</div>
    </div>
    <div class="stat-card">
      <div class="stat-label">Queued Jobs</div>
      <div class="stat-value mono"><?= (int)($pub['queue'] ?? 0) ?></div>
      <div class="stat-meta">Waiting for worker slots</div>
    </div>
    <div class="stat-card">
      <div class="stat-label">Backend Uptime</div>
      <div class="stat-value mono" style="font-size: 19px;"><?= e(fmt_uptime((float)($pub['uptime'] ?? 0))) ?></div>
      <div class="stat-meta">Continuous process runtime</div>
    </div>
    <div class="stat-card">
      <div class="stat-label">Database Persistence</div>
      <div class="stat-value" style="font-size: 17px;">
        <?= !empty($storage['pgConnected']) ? 'PostgreSQL Connected' : 'Local Storage' ?>
      </div>
      <div class="stat-meta">Durable: <?= !empty($storage['durable']) ? 'Yes' : 'Ephemeral' ?></div>
    </div>
  </div>

  <h3 class="card-title" style="margin-bottom: 10px;">Diagnostics Payload</h3>
  <pre class="code-block"><?= e(json_encode($pub, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)) ?></pre>
</div>
<?php
if ($isLoggedIn) {
    render_app_end($ctx);
} else {
    render_public_end($ctx);
}
