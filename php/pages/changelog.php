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
        'ver' => 'v2.1 · PHP 8.2 Full MPA',
        'date' => 'December 2026',
        'badge' => 'Latest',
        'items' => [
            'Rebuilt the entire web interface in PHP 8.2 as a pure Multi-Page Application served behind Nginx.',
            'New Studio Dark & Light interface with persistent desktop sidebar and mobile drawer navigation.',
            'Server-rendered initial views, Post/Redirect/Get form handling, and role-based route protection.',
            'Added full UI coverage for secondary API keys, plan viewer, audit explorer, and owner backup scheduling.',
        ],
    ],
    [
        'ver' => 'v2.0 · Standalone Web Edition',
        'date' => '2026',
        'badge' => 'Core',
        'items' => [
            'Native username/password registration and scrypt-hashed authentication.',
            'Baileys v7.1.1 multi-node engine with PostgreSQL session and credential state storage.',
            'Residential proxy pool health tracking, saved target lists, scan templates, and webhook delivery logs.',
            'Shareable read-only scan snapshots, voucher management, white-label branding, and encrypted backups.',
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
