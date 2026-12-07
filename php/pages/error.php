<?php
declare(strict_types=1);

$ctx = app_context();
$code = $errCode ?? 404;
$title = $errTitle ?? 'Page Not Found';
$message = $errMessage ?? 'The requested page could not be found.';

render_public_start($title, $ctx, '');
?>
<div class="auth-wrap" style="max-width: 520px;">
  <div class="card" style="text-align: center; padding: 36px 28px;">
    <div class="badge badge-danger mono" style="margin-bottom: 12px;">HTTP <?= (int)$code ?></div>
    <h1 style="margin: 0 0 8px; font-size: 22px;"><?= e($title) ?></h1>
    <p class="muted" style="margin: 0 0 22px;"><?= e($message) ?></p>
    <div style="display: flex; gap: 10px; justify-content: center; flex-wrap: wrap;">
      <a href="<?= $ctx['auth'] ? '/dashboard' : '/' ?>" class="btn btn-primary">
        <?= $ctx['auth'] ? 'Back to Dashboard' : 'Back to Home' ?>
      </a>
      <a href="<?= e(status_origin()) ?>" class="btn btn-ghost">System Status</a>
    </div>
  </div>
</div>
<?php
render_public_end($ctx);
