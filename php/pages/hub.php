<?php
declare(strict_types=1);

$ctx = app_context();
$pub = $ctx['publicStatus'] ?? [];
$maint = !empty($pub['maintenance']);
$overall = (string)($pub['status'] ?? 'operational');
$components = is_array($pub['components'] ?? null) ? $pub['components'] : [];
$wsUrl = ws_checker_origin();

render_hub_start('Checkers & Verification Suite', $ctx, '/');
?>

<!-- Flagship Startup Hero -->
<section class="hub-hero-shell">
  <div class="hub-hero-grid">
    <div>
      <div class="hub-emblem-row">
        <span class="hub-emblem-wrap">
          <img src="/assets/logo.svg?v=202612082" alt="RichxGuyy Brand Emblem" width="34" height="34">
        </span>
        <div class="hero-eyebrow" style="margin-bottom: 0;">
          <span class="status-dot <?= ($overall === 'operational' && !$maint) ? 'online' : 'warn' ?>"></span>
          <?= $maint ? 'Scheduled Maintenance Active' : ($overall === 'operational' ? 'All Checkers Operational' : 'Degraded Service Notice') ?>
        </div>
      </div>

      <h1 class="hero-h1">Verification Intelligence Built for Scale.</h1>
      <p class="hero-lead">
        <strong>RichxGuyy Checkers Hub</strong> unifies multi-protocol account verification across WhatsApp and Telegram inside isolated workspaces, 8-digit non-sequential UIDs, and standardized <span class="mono">BLAZE-</span> REST APIs.
      </p>

      <div style="display: flex; gap: 10px; flex-wrap: wrap;">
        <a href="<?= e($wsUrl) ?>" class="btn btn-primary"><?= icon('search') ?> Launch WS Checker</a>
        <a href="/tg-checker" class="btn btn-secondary"><?= icon('send') ?> Open TG Checker</a>
        <a href="/api-hub" class="btn btn-ghost"><?= icon('code') ?> Developer API</a>
      </div>

      <div class="hub-kpi-strip">
        <div class="hub-kpi-item">
          <div class="hub-kpi-val">2 Engines Live</div>
          <div class="hub-kpi-lbl">WS Checker &amp; TG Checker</div>
        </div>
        <div class="hub-kpi-item">
          <div class="hub-kpi-val mono">600 req/m</div>
          <div class="hub-kpi-lbl">API Rate Ceiling</div>
        </div>
        <div class="hub-kpi-item">
          <div class="hub-kpi-val mono">BLAZE-</div>
          <div class="hub-kpi-lbl">Unified Key Format</div>
        </div>
        <div class="hub-kpi-item">
          <div class="hub-kpi-val">Strict UID</div>
          <div class="hub-kpi-lbl">Private Node Isolation</div>
        </div>
      </div>
    </div>

    <!-- Interactive Live Engine Console Preview -->
    <div class="hub-console">
      <div class="hub-console-bar">
        <div class="hub-console-tabs" role="tablist" aria-label="Engine preview tabs">
          <button type="button" class="hub-console-tab active" onclick="switchHeroPreview('ws', this)">WS Checker</button>
          <button type="button" class="hub-console-tab" onclick="switchHeroPreview('tg', this)">TG Checker</button>
          <button type="button" class="hub-console-tab" onclick="switchHeroPreview('health', this)">Live Health</button>
        </div>
        <a href="/status" class="badge <?= ($overall === 'operational' && !$maint) ? 'badge-success' : 'badge-warning' ?>" style="text-decoration: none;">
          <?= $maint ? 'Maintenance' : ucfirst(str_replace('_', ' ', $overall)) ?>
        </a>
      </div>

      <div class="hub-console-body">
        <div id="hero-pane-ws">
          <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px;">
            <span class="mono small muted">GET ws-checker.richxguyy.com/api/v1/check</span>
            <span class="badge badge-success">Baileys MD</span>
          </div>
          <pre class="code-block" style="margin: 0;">{
  "ok": true,
  "number": "919876543210",
  "exists": true,
  "isBusiness": true,
  "category": "Shopping &amp; Retail",
  "about": "Verified Business Profile",
  "dp": "https://pps.whatsapp.net/..."
}</pre>
          <div style="display: flex; justify-content: space-between; align-items: center; margin-top: 12px; gap: 10px; flex-wrap: wrap;">
            <span class="small muted">Supports private linked nodes &amp; opt-in shared pool</span>
            <a href="<?= e($wsUrl) ?>" class="btn btn-primary btn-sm">Open Workspace &rarr;</a>
          </div>
        </div>

        <div id="hero-pane-tg" class="hidden">
          <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px;">
            <span class="mono small muted">GET /api/v1/tg/check?target=@telegram</span>
            <span class="badge badge-info">TG Engine</span>
          </div>
          <pre class="code-block" style="margin: 0;">{
  "ok": true,
  "target": "@telegram",
  "status": "registered",
  "exists": true,
  "entityType": "Channel",
  "title": "Telegram News",
  "verified": true
}</pre>
          <div style="display: flex; justify-content: space-between; align-items: center; margin-top: 12px; gap: 10px; flex-wrap: wrap;">
            <span class="small muted">Test handles, bots, channels &amp; t.me/+invite links</span>
            <a href="/tg-checker" class="btn btn-primary btn-sm">Try TG Checker &rarr;</a>
          </div>
        </div>

        <div id="hero-pane-health" class="hidden">
          <div class="crm-kv-list">
            <?php foreach ($components as $comp):
              $cst = (string)($comp['status'] ?? 'operational');
            ?>
              <div class="crm-kv-row">
                <div>
                  <div style="font-weight: 600; color: var(--text); font-size: 13px;"><?= e((string)($comp['name'] ?? 'Service')) ?></div>
                  <div class="small muted"><?= e((string)($comp['description'] ?? '')) ?></div>
                </div>
                <div style="display: flex; align-items: center; gap: 8px;">
                  <span class="mono small muted"><?= e((string)($comp['uptimePct'] ?? '100.00')) ?>%</span>
                  <span class="badge <?= $cst === 'operational' ? 'badge-success' : 'badge-warning' ?>">
                    <?= $cst === 'operational' ? 'Operational' : ucfirst(str_replace('_', ' ', $cst)) ?>
                  </span>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- Flagship Live Engines Spotlight -->
<section class="hub-section">
  <div class="hub-section-head">
    <div>
      <h2 class="hub-section-title">Flagship Production Checkers</h2>
      <p class="hub-section-sub">Deploy-isolated verification modules sharing one RichxGuyy UID &amp; API identity.</p>
    </div>
    <a href="/tools" class="btn btn-ghost btn-sm">View Full Matrix &rarr;</a>
  </div>

  <div class="hub-featured-row">
    <!-- Flagship 1: WS Checker -->
    <div class="hub-featured-card">
      <div>
        <div class="hub-tool-top">
          <div style="display: flex; align-items: center; gap: 14px;">
            <span class="hub-logo-box">
              <img src="/assets/ws-logo.svg?v=202612082" alt="WS Checker" width="38" height="38">
            </span>
            <div>
              <h3 class="card-title" style="font-size: 17px;">WS Checker</h3>
              <div class="small mono muted">ws-checker.richxguyy.com</div>
            </div>
          </div>
          <span class="badge badge-success">Live Engine</span>
        </div>
        <p class="small muted" style="margin: 12px 0 0; line-height: 1.55;">
          High-throughput WhatsApp verification powered by Baileys MD nodes. Detect live registration, Business accounts, categories, About text, and display pictures with checkpointed resume.
        </p>
        <ul class="hub-tool-list">
          <li>Private per-UID WhatsApp node pairing &amp; optional public fallback pool</li>
          <li>Instant single lookup + queued bulk CSV/TXT scans with Saved Lists</li>
          <li>Authenticated <span class="mono">/api/v1/check</span> &amp; <span class="mono">/batch-check</span> + webhook callbacks</li>
        </ul>
      </div>
      <div class="hub-tool-foot">
        <a href="<?= e($wsUrl) ?>" class="btn btn-primary btn-sm">Launch WS Checker &rarr;</a>
        <a href="/tools/ws-checker" class="btn btn-secondary btn-sm">Architecture Specs</a>
      </div>
    </div>

    <!-- Flagship 2: TG Checker -->
    <div class="hub-featured-card">
      <div>
        <div class="hub-tool-top">
          <div style="display: flex; align-items: center; gap: 14px;">
            <span class="hub-logo-box">
              <img src="/assets/tg-logo.svg?v=202612082" alt="TG Checker" width="38" height="38">
            </span>
            <div>
              <h3 class="card-title" style="font-size: 17px;">TG Checker</h3>
              <div class="small mono muted">tg-checker.richxguyy.com</div>
            </div>
          </div>
          <span class="badge badge-success">Live Engine</span>
        </div>
        <p class="small muted" style="margin: 12px 0 0; line-height: 1.55;">
          Real-time Telegram verifier for <span class="mono">@usernames</span>, public channels, groups, bots, and <span class="mono">t.me/+invite</span> links — classifying availability, verified status, and member counts instantly.
        </p>
        <ul class="hub-tool-list">
          <li>Public single lookup tool + signed-in bulk batch scanner (up to 250 / run)</li>
          <li>Instant entity classification: User, Bot, Channel, Group, Invite Link</li>
          <li>Live <span class="mono">/api/v1/tg/check</span> &amp; <span class="mono">/batch-check</span> + clean CSV export</li>
        </ul>
      </div>
      <div class="hub-tool-foot">
        <a href="/tg-checker" class="btn btn-primary btn-sm">Open TG Checker &rarr;</a>
        <a href="/api-hub#tg" class="btn btn-secondary btn-sm">TG API Reference</a>
      </div>
    </div>
  </div>
</section>

<!-- Suite Catalog with Interactive Filters -->
<section class="hub-section" id="suite">
  <div class="hub-section-head">
    <div>
      <h2 class="hub-section-title">Complete Hub Suite &amp; Roadmap</h2>
      <p class="hub-section-sub">Filter live production checkers, infrastructure modules, and upcoming releases.</p>
    </div>
    <div class="hub-filter-bar" role="group" aria-label="Filter checkers">
      <button type="button" class="hub-filter-pill active" onclick="filterHubTools('all', this)">All Modules (6)</button>
      <button type="button" class="hub-filter-pill" onclick="filterHubTools('live', this)">Live Now</button>
      <button type="button" class="hub-filter-pill" onclick="filterHubTools('messaging', this)">Messaging</button>
      <button type="button" class="hub-filter-pill" onclick="filterHubTools('infra', this)">Network &amp; API</button>
      <button type="button" class="hub-filter-pill" onclick="filterHubTools('roadmap', this)">In Roadmap</button>
    </div>
  </div>

  <div class="hub-suite-grid">
    <article class="card hub-tool-card" data-cats="live messaging">
      <div>
        <div class="hub-tool-top">
          <div style="display: flex; gap: 12px; align-items: center;">
            <span class="hub-tool-ic"><?= icon('search') ?></span>
            <div>
              <h3 class="card-title">WS Checker</h3>
              <div class="small mono muted">ws-checker.richxguyy.com</div>
            </div>
          </div>
          <span class="badge badge-success">Live</span>
        </div>
        <p class="small muted" style="margin: 12px 0 0;">Baileys MD WhatsApp registration, business category, bio, and DP lookup engine.</p>
      </div>
      <div class="hub-tool-foot">
        <a href="<?= e($wsUrl) ?>" class="btn btn-primary btn-sm">Launch</a>
        <a href="/tools/ws-checker" class="btn btn-secondary btn-sm">Specs</a>
      </div>
    </article>

    <article class="card hub-tool-card" data-cats="live messaging">
      <div>
        <div class="hub-tool-top">
          <div style="display: flex; gap: 12px; align-items: center;">
            <span class="hub-tool-ic"><?= icon('send') ?></span>
            <div>
              <h3 class="card-title">TG Checker</h3>
              <div class="small mono muted">tg-checker.richxguyy.com</div>
            </div>
          </div>
          <span class="badge badge-success">Live</span>
        </div>
        <p class="small muted" style="margin: 12px 0 0;">Telegram handle, bot, channel, group, and invite link status checker with CSV export.</p>
      </div>
      <div class="hub-tool-foot">
        <a href="/tg-checker" class="btn btn-primary btn-sm">Open Tool</a>
        <a href="/api-hub#tg" class="btn btn-secondary btn-sm">API</a>
      </div>
    </article>

    <article class="card hub-tool-card" data-cats="live infra">
      <div>
        <div class="hub-tool-top">
          <div style="display: flex; gap: 12px; align-items: center;">
            <span class="hub-tool-ic"><?= icon('globe') ?></span>
            <div>
              <h3 class="card-title">Proxy Pool Verifier</h3>
              <div class="small mono muted">HTTP · SOCKS5</div>
            </div>
          </div>
          <span class="badge badge-success">Live</span>
        </div>
        <p class="small muted" style="margin: 12px 0 0;">Admin-managed residential and datacenter proxy health verifier wired into WS nodes.</p>
      </div>
      <div class="hub-tool-foot">
        <a href="<?= e($wsUrl . '/sessions') ?>" class="btn btn-secondary btn-sm">Node Console</a>
      </div>
    </article>

    <article class="card hub-tool-card" data-cats="live infra">
      <div>
        <div class="hub-tool-top">
          <div style="display: flex; gap: 12px; align-items: center;">
            <span class="hub-tool-ic"><?= icon('code') ?></span>
            <div>
              <h3 class="card-title">Developer API Gateway</h3>
              <div class="small mono muted">REST · Webhooks</div>
            </div>
          </div>
          <span class="badge badge-success">Live</span>
        </div>
        <p class="small muted" style="margin: 12px 0 0;">JSON endpoints under <span class="mono">/api/v1/*</span> with <span class="mono">BLAZE-</span> bearer keys and SSRF-safe webhooks.</p>
      </div>
      <div class="hub-tool-foot">
        <a href="/api-hub" class="btn btn-secondary btn-sm">API Reference</a>
        <a href="<?= e($wsUrl . '/docs') ?>" class="btn btn-ghost btn-sm">Explorer</a>
      </div>
    </article>

    <article class="card hub-tool-card" data-cats="roadmap infra">
      <div>
        <div class="hub-tool-top">
          <div style="display: flex; gap: 12px; align-items: center;">
            <span class="hub-tool-ic"><?= icon('mail') ?></span>
            <div>
              <h3 class="card-title">Email &amp; MX Verifier</h3>
              <div class="small mono muted">DNS · SMTP</div>
            </div>
          </div>
          <span class="badge badge-info">In Roadmap</span>
        </div>
        <p class="small muted" style="margin: 12px 0 0;">Disposable domain detection, MX resolution, and SMTP deliverability scoring.</p>
      </div>
      <div class="hub-tool-foot">
        <a href="/tools#roadmap" class="btn btn-ghost btn-sm">View Roadmap</a>
      </div>
    </article>

    <article class="card hub-tool-card" data-cats="roadmap infra">
      <div>
        <div class="hub-tool-top">
          <div style="display: flex; gap: 12px; align-items: center;">
            <span class="hub-tool-ic"><?= icon('list') ?></span>
            <div>
              <h3 class="card-title">E.164 Number Normalizer</h3>
              <div class="small mono muted">ISO · Dedupe</div>
            </div>
          </div>
          <span class="badge badge-info">In Roadmap</span>
        </div>
        <p class="small muted" style="margin: 12px 0 0;">Clean country-code stripping, prefix validation, and deduplication directly into Saved Lists.</p>
      </div>
      <div class="hub-tool-foot">
        <a href="/tools#roadmap" class="btn btn-ghost btn-sm">View Roadmap</a>
      </div>
    </article>
  </div>
</section>

<!-- Engineering Architecture Pillars -->
<section class="hub-section">
  <div class="hub-section-head">
    <div>
      <h2 class="hub-section-title">Startup Core Architecture</h2>
      <p class="hub-section-sub">Consistent security and operational standards shared across every module we ship.</p>
    </div>
  </div>

  <div class="hub-pillars">
    <div class="card">
      <div class="hub-tool-ic" style="margin-bottom: 12px;"><?= icon('shield') ?></div>
      <h3 class="card-title" style="margin-bottom: 6px;">UID Tenant Isolation</h3>
      <p class="small muted" style="margin: 0; line-height: 1.55;">
        Randomized 8-digit UIDs isolate sessions, batch jobs, saved lists, TG scan history, and API logs strictly per account.
      </p>
    </div>
    <div class="card">
      <div class="hub-tool-ic" style="margin-bottom: 12px;"><?= icon('wifi') ?></div>
      <h3 class="card-title" style="margin-bottom: 6px;">Private &amp; Pool Nodes</h3>
      <p class="small muted" style="margin: 0; line-height: 1.55;">
        Keep paired WhatsApp sockets 100% private or opt in to share capacity cleanly without ever leaking node identifiers.
      </p>
    </div>
    <div class="card">
      <div class="hub-tool-ic" style="margin-bottom: 12px;"><?= icon('history') ?></div>
      <h3 class="card-title" style="margin-bottom: 6px;">Resumable Checkpoints</h3>
      <p class="small muted" style="margin: 0; line-height: 1.55;">
        Bulk verification persists job progress continuously so worker restarts never discard completed scan batches.
      </p>
    </div>
    <div class="card">
      <div class="hub-tool-ic" style="margin-bottom: 12px;"><?= icon('key') ?></div>
      <h3 class="card-title" style="margin-bottom: 6px;">Unified BLAZE- API</h3>
      <p class="small muted" style="margin: 0; line-height: 1.55;">
        One PRO/VIP key unlocks both WhatsApp and Telegram endpoints with scoped secondary keys and automatic expiry.
      </p>
    </div>
  </div>
</section>

<!-- Developer Quickstart & Account Tiers -->
<section class="hub-section">
  <div class="grid-2">
    <div class="card">
      <div class="card-header">
        <div>
          <h2 class="card-title">Unified API Quickstart</h2>
          <p class="card-subtitle">Call WhatsApp or Telegram checks using the exact same <span class="mono">BLAZE-</span> bearer key</p>
        </div>
        <a href="/api-hub" class="btn btn-ghost btn-sm">Full Reference &rarr;</a>
      </div>

      <div class="hub-code-tabs" role="tablist" aria-label="Code language selector">
        <button type="button" class="hub-filter-pill active" onclick="showHubCode('curl_ws', this)">cURL (WS)</button>
        <button type="button" class="hub-filter-pill" onclick="showHubCode('curl_tg', this)">cURL (TG)</button>
        <button type="button" class="hub-filter-pill" onclick="showHubCode('node', this)">Node.js</button>
        <button type="button" class="hub-filter-pill" onclick="showHubCode('py', this)">Python</button>
      </div>

      <pre id="hub-code-block" class="code-block">curl "https://ws-checker.richxguyy.com/api/v1/check?key=BLAZE-YOUR_32_HEX_KEY&amp;number=919876543210"</pre>
    </div>

    <div class="card">
      <div class="card-header">
        <div>
          <h2 class="card-title">Workspace Access Tiers</h2>
          <p class="card-subtitle">Shared plan entitlements across Hub tools &amp; dedicated sub-domains</p>
        </div>
        <a href="<?= e($wsUrl . '/signup') ?>" class="btn btn-primary btn-sm">Create Account</a>
      </div>
      <div class="crm-kv-list">
        <div class="crm-kv-row">
          <div>
            <div style="font-weight: 600;">Standard Free</div>
            <div class="small muted">Single WS/TG lookups + starter batches using private linked nodes</div>
          </div>
          <span class="badge">Standard</span>
        </div>
        <div class="crm-kv-row">
          <div>
            <div style="font-weight: 600;">PRO Tier</div>
            <div class="small muted">Larger WA &amp; TG batches (100/run), <span class="mono">/api/v1/*</span> keys &amp; webhooks</div>
          </div>
          <span class="badge badge-success">PRO</span>
        </div>
        <div class="crm-kv-row">
          <div>
            <div style="font-weight: 600;">VIP / Reseller Tier</div>
            <div class="small muted">Max throughput (250/run TG), voucher provisioning &amp; priority support desk</div>
          </div>
          <span class="badge badge-warning">VIP</span>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- Detailed FAQ -->
<section class="hub-section">
  <div class="hub-section-head">
    <div>
      <h2 class="hub-section-title">Frequently Asked Questions</h2>
      <p class="hub-section-sub">Domains, workspace isolation, TG Checker capabilities, and API usage.</p>
    </div>
  </div>

  <div class="hub-faq">
    <details>
      <summary>How are richxguyy.com, ws-checker.richxguyy.com, and tg-checker.richxguyy.com connected?</summary>
      <p>
        <strong>richxguyy.com</strong> serves as our main startup Checkers Hub, documentation portal, and API reference. <strong>ws-checker.richxguyy.com</strong> hosts the dedicated WhatsApp workspace and authenticated <span class="mono">/api/v1/*</span> gateway, while <strong>tg-checker.richxguyy.com</strong> routes directly to our live TG Checker engine.
      </p>
    </details>
    <details>
      <summary>What can TG Checker verify right now?</summary>
      <p>
        TG Checker resolves public <span class="mono">@usernames</span>, channels, groups, bots, verified badges, titles, descriptions, member/subscriber labels, and <span class="mono">t.me/+invite</span> links in real time. Raw phone number checks require an authenticated MTProto session (<span class="mono">contacts.importContacts</span>) and are explicitly labeled as unsupported rather than returning false guesses.
      </p>
    </details>
    <details>
      <summary>Are paired WhatsApp nodes private or shared across users?</summary>
      <p>
        Every paired node defaults to strict <strong>private</strong> ownership under your 8-digit UID. Only nodes explicitly switched to <strong>public</strong> contribute capacity to the shared pool, and ordinary users can never view private node names belonging to other tenants.
      </p>
    </details>
    <details>
      <summary>Do my BLAZE- API keys work for both WS Checker and TG Checker?</summary>
      <p>
        Yes. Any active <span class="mono">BLAZE-</span> primary or expiring secondary key owned by an active PRO or VIP account authorizes both <span class="mono">/api/v1/check</span> (WhatsApp) and <span class="mono">/api/v1/tg/check</span> (Telegram).
      </p>
    </details>
  </div>
</section>

<!-- Final Launch CTA -->
<section class="hub-section">
  <div class="card" style="display: flex; justify-content: space-between; align-items: center; gap: 18px; flex-wrap: wrap;">
    <div style="display: flex; align-items: center; gap: 14px;">
      <img src="/assets/logo.svg?v=202612082" alt="RichxGuyy" width="40" height="40" style="border-radius: 10px;">
      <div>
        <h2 class="card-title" style="font-size: 18px;">Start verifying across WhatsApp &amp; Telegram today.</h2>
        <p class="card-subtitle" style="margin-top: 4px;">Open your workspace on <span class="mono">ws-checker.richxguyy.com</span> or run instant handle checks in <span class="mono">/tg-checker</span>.</p>
      </div>
    </div>
    <div style="display: flex; gap: 10px; flex-wrap: wrap;">
      <a href="<?= e($wsUrl) ?>" class="btn btn-primary">Launch WS Checker &rarr;</a>
      <a href="/tg-checker" class="btn btn-secondary">Open TG Checker</a>
    </div>
  </div>
</section>

<script>
function switchHeroPreview(tab, btn) {
  document.querySelectorAll('.hub-console-tab').forEach(function (b) { b.classList.remove('active'); });
  if (btn) btn.classList.add('active');
  ['ws', 'tg', 'health'].forEach(function (k) {
    const el = document.getElementById('hero-pane-' + k);
    if (el) el.classList.toggle('hidden', k !== tab);
  });
}

function filterHubTools(cat, btn) {
  document.querySelectorAll('.hub-suite-grid ~ *, #suite .hub-filter-pill').forEach(function () {});
  document.querySelectorAll('#suite .hub-filter-pill').forEach(function (p) { p.classList.remove('active'); });
  if (btn) btn.classList.add('active');
  document.querySelectorAll('.hub-tool-card').forEach(function (card) {
    if (cat === 'all') { card.classList.remove('hidden'); return; }
    const cats = String(card.getAttribute('data-cats') || '').split(/\s+/);
    card.classList.toggle('hidden', cats.indexOf(cat) === -1);
  });
}

function showHubCode(lang, btn) {
  document.querySelectorAll('.hub-code-tabs .hub-filter-pill').forEach(function (p) { p.classList.remove('active'); });
  if (btn) btn.classList.add('active');
  const snippets = {
    curl_ws: 'curl "https://ws-checker.richxguyy.com/api/v1/check?key=BLAZE-YOUR_32_HEX_KEY&number=919876543210"',
    curl_tg: 'curl "https://ws-checker.richxguyy.com/api/v1/tg/check?key=BLAZE-YOUR_32_HEX_KEY&target=@telegram"',
    node: 'const res = await fetch("https://ws-checker.richxguyy.com/api/v1/tg/check?key=BLAZE-YOUR_32_HEX_KEY&target=@telegram");\nconst data = await res.json();\nconsole.log(data.status, data.entityType, data.title);',
    py: 'import requests\nr = requests.get("https://ws-checker.richxguyy.com/api/v1/check", params={"key": "BLAZE-YOUR_32_HEX_KEY", "number": "919876543210"})\nprint(r.json())'
  };
  const pre = document.getElementById('hub-code-block');
  if (pre) pre.textContent = snippets[lang] || snippets.curl_ws;
}
</script>
<?php
render_hub_end($ctx);
