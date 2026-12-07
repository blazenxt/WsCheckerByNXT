<?php
declare(strict_types=1);

$ctx = app_context();
$auth = $ctx['auth'];
$isLoggedIn = $auth !== null;
$hubHost = is_hub_host();
$wsUrl = ws_checker_origin();

if ($isLoggedIn && !$hubHost) {
    render_app_start('TG Checker', '/tg-checker', $ctx);
} elseif ($hubHost) {
    render_hub_start('TG Checker', $ctx, '/tg-checker');
} else {
    render_public_start('TG Checker', $ctx, '/tg-checker');
}

$maxBatch = 25;
if ($auth) {
    $maxBatch = (!empty($auth['isAdmin']) || !empty($auth['isVIP'])) ? 250 : (!empty($auth['isPro']) ? 100 : 25);
}
?>

<div class="card" style="margin-bottom: 20px;">
  <div class="crm-hero">
    <div style="display: flex; align-items: center; gap: 14px; min-width: 0;">
      <img src="/assets/tg-logo.svg?v=202612082" alt="TG Checker" width="46" height="46" style="border-radius: 12px; flex-shrink: 0;">
      <div>
        <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
          <h1 class="card-title" style="font-size: 20px; margin: 0;">TG Checker</h1>
          <span class="badge badge-success">Live Engine</span>
          <span class="badge mono">@handle &middot; t.me/+invite</span>
        </div>
        <p class="card-subtitle" style="margin-top: 3px;">
          Verify Telegram usernames, channels, bots, public groups, subscriber counts, and active invite links in real time.
        </p>
      </div>
    </div>
    <div style="display: flex; gap: 8px; flex-wrap: wrap;">
      <a href="/api-hub#tg" class="btn btn-ghost btn-sm"><?= icon('code') ?> TG API</a>
      <?php if (!$isLoggedIn): ?>
        <a href="<?= e($wsUrl . '/login?next=/tg-checker') ?>" class="btn btn-primary btn-sm">Sign In for Bulk</a>
      <?php else: ?>
        <span class="badge">Batch Limit: <strong class="mono"><?= $maxBatch ?></strong> / run</span>
      <?php endif; ?>
    </div>
  </div>
</div>

<!-- Instant Single Lookup (Works for Guests & Signed-In Users) -->
<div class="card" style="margin-bottom: 20px;">
  <div class="card-header">
    <div>
      <h2 class="card-title">Instant Single Target Lookup</h2>
      <p class="card-subtitle">Test any <span class="mono">@username</span>, <span class="mono">t.me/channel</span>, bot handle, or <span class="mono">t.me/+invite</span> link</p>
    </div>
  </div>
  <form onsubmit="runTgSingleCheck(event)" class="inline-form">
    <input type="text" id="tg-single-input" class="input mono inline-stretch" placeholder="e.g. @telegram, @BotFather, or https://t.me/durov" required>
    <button type="submit" id="tg-single-btn" class="btn btn-primary btn-sm">Check Target</button>
  </form>
  <div id="tg-single-result" class="hidden" style="margin-top: 14px;"></div>
</div>

<!-- Bulk Batch TG Checker -->
<div class="grid-2" style="margin-bottom: 20px;">
  <div class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title">Bulk Handle &amp; Invite Batch</h2>
        <p class="card-subtitle">One <span class="mono">@username</span> or <span class="mono">t.me/</span> link per line</p>
      </div>
      <button type="button" class="btn btn-ghost btn-sm" onclick="loadTgSample()">Load Sample</button>
    </div>

    <div class="form-group">
      <textarea id="tg-batch-input" class="textarea mono" rows="7" placeholder="@telegram&#10;@BotFather&#10;https://t.me/durov&#10;t.me/+inviteCode"></textarea>
    </div>

    <div class="inline-form" style="justify-content: space-between; margin-bottom: 12px;">
      <label class="btn btn-secondary btn-sm" style="cursor: pointer;">
        <?= icon('upload') ?> Upload .txt / .csv
        <input type="file" accept=".txt,.csv" style="display: none;" onchange="uploadTgFile(this)">
      </label>

      <?php if ($isLoggedIn): ?>
        <button type="button" id="tg-batch-btn" class="btn btn-primary btn-sm" onclick="runTgBatch()"><?= icon('play') ?> Run Batch Check</button>
      <?php else: ?>
        <a href="<?= e($wsUrl . '/login?next=/tg-checker') ?>" class="btn btn-primary btn-sm">Sign In to Run Batch</a>
      <?php endif; ?>
    </div>

    <div class="small muted" style="padding: 10px 12px; border-radius: var(--radius-sm); background: var(--surface-2); border: 1px solid var(--border);">
      <strong>Scope Note:</strong> Checks Telegram usernames, bots, channels, groups, and invite links via live <span class="mono">t.me</span> resolution. Raw phone numbers require an authenticated MTProto user session (<span class="mono">contacts.importContacts</span>) and are automatically flagged rather than guessed.
    </div>
  </div>

  <div class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title">Batch Results</h2>
        <p class="card-subtitle">Real-time breakdown &amp; exports</p>
      </div>
      <div class="inline-form">
        <button type="button" class="btn btn-ghost btn-sm" onclick="copyTgAvailable()"><?= icon('copy') ?> Copy Available</button>
        <button type="button" class="btn btn-secondary btn-sm" onclick="exportTgCsv()"><?= icon('download') ?> CSV</button>
      </div>
    </div>

    <div class="stats-grid" style="margin-bottom: 14px;">
      <div class="stat-card" style="padding: 12px;">
        <div class="stat-label">Checked</div>
        <div class="stat-value mono" id="tg-stat-total" style="font-size: 20px;">0</div>
      </div>
      <div class="stat-card" style="padding: 12px;">
        <div class="stat-label">Registered</div>
        <div class="stat-value mono" id="tg-stat-reg" style="font-size: 20px; color: #10b981;">0</div>
      </div>
      <div class="stat-card" style="padding: 12px;">
        <div class="stat-label">Available</div>
        <div class="stat-value mono" id="tg-stat-avail" style="font-size: 20px; color: var(--blue);">0</div>
      </div>
      <div class="stat-card" style="padding: 12px;">
        <div class="stat-label">Invalid / Phone</div>
        <div class="stat-value mono" id="tg-stat-inv" style="font-size: 20px;">0</div>
      </div>
    </div>

    <div id="tg-filter-tabs" class="hub-filter-bar" style="margin-bottom: 12px;">
      <button type="button" class="hub-filter-pill active" onclick="setTgFilter('all', this)">All</button>
      <button type="button" class="hub-filter-pill" onclick="setTgFilter('registered', this)">Registered</button>
      <button type="button" class="hub-filter-pill" onclick="setTgFilter('available', this)">Available</button>
      <button type="button" class="hub-filter-pill" onclick="setTgFilter('channels', this)">Channels/Groups</button>
      <button type="button" class="hub-filter-pill" onclick="setTgFilter('bots', this)">Bots</button>
      <button type="button" class="hub-filter-pill" onclick="setTgFilter('invalid', this)">Invalid</button>
    </div>

    <div class="table-wrap" style="max-height: 360px; overflow-y: auto;">
      <table class="data-table">
        <thead>
          <tr><th>Target</th><th>Status</th><th>Type</th><th>Title / Details</th><th class="num-col">Latency</th></tr>
        </thead>
        <tbody id="tg-results-body"></tbody>
      </table>
    </div>
  </div>
</div>

<?php if ($isLoggedIn): ?>
  <div class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title">Your Recent TG Batch Runs</h2>
        <p class="card-subtitle">Saved privately under your account UID</p>
      </div>
    </div>
    <div id="tg-history-list" class="crm-kv-list">
      <div class="small muted">Loading history...</div>
    </div>
  </div>
<?php endif; ?>

<script src="/php-assets/tg.js?v=202612082"></script>
<?php
if ($isLoggedIn && !$hubHost) {
    render_app_end($ctx);
} elseif ($hubHost) {
    render_hub_end($ctx);
} else {
    render_public_end($ctx);
}
