<?php
declare(strict_types=1);

check_maintenance_gate();
$ctx = app_context();
$pub = $ctx['publicStatus'];
$nodes = (int)($pub['sessions'] ?? 0);
$queue = (int)($pub['queue'] ?? 0);
$auth = $ctx['auth'];

render_public_start('WhatsApp Verification Suite', $ctx, '/');
?>
<section class="hero-split">
  <div>
    <div class="hero-eyebrow">
      <span class="status-dot <?= $nodes > 0 ? 'online' : 'warn' ?>"></span>
      <?= $nodes > 0 ? "$nodes Live Checking " . ($nodes === 1 ? 'Node' : 'Nodes') : 'Engine Standby' ?>
    </div>
    <h1 class="hero-h1">Verify WhatsApp numbers reliably, with clean multi-page control.</h1>
    <p class="hero-lead">
      Run single or bulk checks, balance load across private and shared WhatsApp nodes, manage saved lists and proxy pools, or automate everything through our REST API and webhooks.
    </p>
    <div style="display: flex; gap: 12px; flex-wrap: wrap;">
      <?php if ($auth): ?>
        <a href="/dashboard" class="btn btn-primary">Open Dashboard</a>
        <a href="/checker" class="btn btn-secondary">Launch Number Checker</a>
      <?php else: ?>
        <a href="/login" class="btn btn-primary">Sign In to Workspace</a>
        <a href="/signup" class="btn btn-secondary">Create Account</a>
      <?php endif; ?>
      <a href="/status" class="btn btn-ghost">Live Cluster Status</a>
    </div>
  </div>

  <div class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title">Engine Snapshot</h2>
        <p class="card-subtitle">Real-time server telemetry</p>
      </div>
      <span class="badge <?= !empty($pub['maintenance']) ? 'badge-warning' : 'badge-success' ?>">
        <?= !empty($pub['maintenance']) ? 'Maintenance' : 'Operational' ?>
      </span>
    </div>
    <div class="stats-grid" style="margin-bottom: 0;">
      <div class="stat-card">
        <div class="stat-label">Active Nodes</div>
        <div class="stat-value mono"><?= $nodes ?></div>
      </div>
      <div class="stat-card">
        <div class="stat-label">Queued Jobs</div>
        <div class="stat-value mono"><?= $queue ?></div>
      </div>
      <div class="stat-card">
        <div class="stat-label">Uptime</div>
        <div class="stat-value mono" style="font-size: 18px;"><?= e(fmt_uptime((float)($pub['uptime'] ?? 0))) ?></div>
      </div>
      <div class="stat-card">
        <div class="stat-label">Persistence</div>
        <div class="stat-value" style="font-size: 16px;">
          <?= !empty($pub['storage']['pgConnected']) ? 'PostgreSQL Ready' : e($pub['storage']['backend'] ?? 'File Store') ?>
        </div>
      </div>
    </div>
  </div>
</section>

<section class="grid-3">
  <div class="card">
    <h3 class="card-title" style="margin-bottom: 6px;">Bulk Number Checker</h3>
    <p class="muted" style="margin: 0; font-size: 13px;">
      Upload `.txt` or `.csv` lists, deduplicate automatically, inspect business accounts &amp; bios, filter results live, retry failed rows, and export clean reports.
    </p>
  </div>
  <div class="card">
    <h3 class="card-title" style="margin-bottom: 6px;">Private &amp; Shared Nodes</h3>
    <p class="muted" style="margin: 0; font-size: 13px;">
      Pair your own WhatsApp session via 8-digit pairing code cleanly stored in PostgreSQL, or route traffic through dedicated residential proxies.
    </p>
  </div>
  <div class="card">
    <h3 class="card-title" style="margin-bottom: 6px;">REST API &amp; Webhooks</h3>
    <p class="muted" style="margin: 0; font-size: 13px;">
      Integrate single and batch endpoints directly into your own software, inspect webhook delivery logs, and manage secondary scoped API keys.
    </p>
  </div>
</section>
<?php
render_public_end($ctx);
