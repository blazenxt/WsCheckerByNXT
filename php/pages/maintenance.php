<?php
declare(strict_types=1);

$ctx = app_context();
render_public_start('Scheduled Maintenance', $ctx, '/status');
?>
<div class="auth-wrap" style="max-width: 520px;">
  <div class="card" style="text-align: center; padding: 36px 28px;">
    <div class="badge badge-warning" style="margin-bottom: 12px;">Maintenance Active</div>
    <h1 style="margin: 0 0 8px; font-size: 22px;">System Temporarily Paused</h1>
    <p class="muted" style="margin: 0 0 22px;">
      The engine is currently in lockdown for maintenance or upgrades. Please check back shortly.
    </p>
    <div style="display: flex; gap: 10px; justify-content: center; flex-wrap: wrap;">
      <a href="<?= e(status_origin()) ?>" class="btn btn-secondary">Check System Status</a>
      <a href="/login" class="btn btn-ghost">Admin Sign In</a>
    </div>
  </div>
</div>
<?php
render_public_end($ctx);
