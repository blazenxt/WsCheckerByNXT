<?php
declare(strict_types=1);

$ctx = app_context();
$pub = $ctx['publicStatus'];
$uStat = $ctx['userStatus'] ?? [];
$auth = $ctx['auth'];
$isLoggedIn = $auth !== null;
$isAdmin = !empty($auth['isAdmin']);
$maint = !empty($pub['maintenance']);

if ($isLoggedIn) {
    render_app_start('System Status', '/status', $ctx);
} else {
    render_public_start('System Status', $ctx, '/status');
}

if (!$isLoggedIn): ?>
  <div class="card" style="max-width: 680px; margin: 0 auto;">
    <div class="card-header">
      <div>
        <h2 class="card-title">Public Service Status</h2>
        <p class="card-subtitle">High-level availability status for <?= e($ctx['brand']['appName']) ?></p>
      </div>
      <span class="badge <?= $maint ? 'badge-warning' : 'badge-success' ?>">
        <?= $maint ? 'Maintenance Active' : 'All Systems Operational' ?>
      </span>
    </div>
    <p class="muted" style="margin: 0 0 18px;">
      Per-user node status, active checks, and workspace diagnostics are private. Sign in to view the status of your own linked nodes and jobs.
    </p>
    <a href="/login" class="btn btn-primary btn-sm">Sign In to View Your Status</a>
  </div>
<?php elseif (!$isAdmin):
  $myNodes = (int)($uStat['myNodes'] ?? 0);
  $myTotal = (int)($uStat['myTotalNodes'] ?? 0);
  $poolNodes = (int)($uStat['publicPoolNodes'] ?? 0);
  $myJobs = (int)($uStat['myRunning'] ?? 0) + (int)($uStat['myQueueCount'] ?? 0);
?>
  <div class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title">Your Account Service Status</h2>
        <p class="card-subtitle">Scoped exclusively to your account (other users' private nodes and activity are hidden).</p>
      </div>
      <div class="inline-form">
        <span class="badge <?= $maint ? 'badge-warning' : 'badge-success' ?>">
          <?= $maint ? 'Maintenance Active' : 'Operational' ?>
        </span>
        <a href="/status" class="btn btn-ghost btn-sm">Refresh</a>
      </div>
    </div>

    <div class="stats-grid" style="margin-bottom: 0;">
      <div class="stat-card">
        <div class="stat-label">Your Linked Nodes</div>
        <div class="stat-value mono"><?= $myNodes ?> / <?= $myTotal ?></div>
        <div class="stat-meta"><a href="/sessions" class="link-btn">Manage your sessions</a></div>
      </div>
      <div class="stat-card">
        <div class="stat-label">Shared Public Pool</div>
        <div class="stat-value mono"><?= $poolNodes ?></div>
        <div class="stat-meta">Opt-in shared nodes only</div>
      </div>
      <div class="stat-card">
        <div class="stat-label">Your Active / Queued Jobs</div>
        <div class="stat-value mono"><?= $myJobs ?></div>
        <div class="stat-meta"><a href="/history" class="link-btn">View your history &amp; jobs</a></div>
      </div>
      <div class="stat-card">
        <div class="stat-label">Account Mode</div>
        <div class="stat-value" style="font-size: 18px;"><?= e(user_tier_label($auth)) ?></div>
      </div>
    </div>
  </div>
<?php else:
  $sessList = is_array($uStat['sessions'] ?? null) ? $uStat['sessions'] : [];
  $connNodes = count(array_filter($sessList, static fn($s) => ($s['status'] ?? '') === 'Connected'));
  $queueCount = (int)($uStat['queue'] ?? 0);
  $storage = $uStat['storage'] ?? [];
?>
  <div class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title">Administrator Infrastructure Status</h2>
        <p class="card-subtitle">Full cluster telemetry (visible to administrators only).</p>
      </div>
      <div class="inline-form">
        <span class="badge <?= $maint ? 'badge-warning' : 'badge-success' ?>">
          <?= $maint ? 'Maintenance Lockdown' : 'All Systems Operational' ?>
        </span>
        <a href="/status" class="btn btn-ghost btn-sm">Refresh</a>
      </div>
    </div>

    <div class="stats-grid">
      <div class="stat-card">
        <div class="stat-label">Connected WA Nodes</div>
        <div class="stat-value mono"><?= $connNodes ?> / <?= count($sessList) ?></div>
        <div class="stat-meta">Cluster total</div>
      </div>
      <div class="stat-card">
        <div class="stat-label">Global Queue</div>
        <div class="stat-value mono"><?= $queueCount ?></div>
        <div class="stat-meta">Waiting jobs</div>
      </div>
      <div class="stat-card">
        <div class="stat-label">Backend Uptime</div>
        <div class="stat-value mono" style="font-size: 19px;"><?= e(fmt_uptime((float)($uStat['uptime'] ?? 0))) ?></div>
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

    <h3 class="card-title" style="margin-bottom: 10px;">Admin Diagnostics Payload</h3>
    <pre class="code-block"><?= e(json_encode($uStat, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)) ?></pre>
  </div>
<?php endif;

if ($isLoggedIn) {
    render_app_end($ctx);
} else {
    render_public_end($ctx);
}
