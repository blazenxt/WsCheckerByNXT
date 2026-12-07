<?php
declare(strict_types=1);

$ctx = require_login();
$isAdmin = !empty($ctx['auth']['isAdmin']);
$res = api_request('GET', '/api/sysinfo', null, false, 4);
$sysText = (string)($res['data']['text'] ?? 'WS CHECKER v2');

render_app_start('System Info', '/system', $ctx);

if ($isAdmin): ?>
  <div class="stats-grid">
    <div class="stat-card">
      <div class="stat-label">Frontend Runtime</div>
      <div class="stat-value mono" style="font-size: 18px;">PHP <?= e(PHP_VERSION) ?></div>
      <div class="stat-meta">Full Multi-Page Application</div>
    </div>
    <div class="stat-card">
      <div class="stat-label">Backend Engine</div>
      <div class="stat-value" style="font-size: 18px;">Node.js + Baileys v7.1</div>
      <div class="stat-meta">Isolated localhost service</div>
    </div>
    <div class="stat-card">
      <div class="stat-label">Gateway</div>
      <div class="stat-value" style="font-size: 18px;">Nginx + PHP-FPM</div>
      <div class="stat-meta">Container reverse proxy</div>
    </div>
  </div>
<?php endif; ?>

<div class="card">
  <div class="card-header">
    <div>
      <h2 class="card-title">System Notice</h2>
      <p class="card-subtitle">Software license and notice</p>
    </div>
  </div>
  <pre class="code-block"><?= e($sysText) ?></pre>
</div>
<?php
render_app_end($ctx);
