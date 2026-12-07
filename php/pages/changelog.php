<?php
declare(strict_types=1);

$ctx = app_context();
$isLoggedIn = $ctx['auth'] !== null;

if ($isLoggedIn) {
    render_app_start('Changelog', '/changelog', $ctx);
} else {
    render_public_start('Changelog', $ctx, '/changelog');
}

$releases = [
    [
        'ver' => 'v2.1 · Workspace Refresh',
        'date' => 'December 2026',
        'badge' => 'Latest',
        'items' => [
            'Refreshed Studio Dark and Light interface with cleaner layout and responsive sidebar navigation.',
            'Strict per-user isolation across sessions, check queues, saved lists, and telemetry views.',
            'Role-scoped administration tools, improved voucher management, and secondary API key controls.',
        ],
    ],
    [
        'ver' => 'v2.0 · Standalone Web Edition',
        'date' => '2026',
        'badge' => 'Core',
        'items' => [
            'Native username and password sign-in with per-device session management.',
            'Bulk WhatsApp verification engine with Business profile detection and CSV/TXT exports.',
            'Saved target lists, reusable scan templates, webhooks, and public share links.',
        ],
    ],
];

foreach ($releases as $idx => $rel): ?>
  <div class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title"><?= e($rel['ver']) ?></h2>
        <p class="card-subtitle"><?= e($rel['date']) ?></p>
      </div>
      <span class="badge <?= $idx === 0 ? 'badge-success' : '' ?>"><?= e($rel['badge']) ?></span>
    </div>
    <ul style="margin: 0; padding-left: 18px; color: var(--text-muted); display: grid; gap: 6px;">
      <?php foreach ($rel['items'] as $item): ?>
        <li><?= e($item) ?></li>
      <?php endforeach; ?>
    </ul>
  </div>
<?php endforeach;

if ($isLoggedIn) {
    render_app_end($ctx);
} else {
    render_public_end($ctx);
}
