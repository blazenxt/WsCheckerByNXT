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

<section class="hero-split">
  <div>
    <div class="hero-eyebrow">
      <span class="status-dot <?= ($overall === 'operational' && !$maint) ? 'online' : 'warn' ?>"></span>
      <?= $maint ? 'Scheduled Maintenance Active' : ($overall === 'operational' ? 'Hub Infrastructure Operational' : 'Degraded Service Notice') ?>
    </div>
    <h1 class="hero-h1">Unified Verification Hub for High-Speed Checkers &amp; APIs.</h1>
    <p class="hero-lead">
      RichxGuyy Checkers Hub brings messaging, network, and account intelligence engines together under isolated per-user workspaces, non-sequential 8-digit UID identities, and standardized <span class="mono">BLAZE-</span> REST API keys.
    </p>
    <div style="display: flex; gap: 12px; flex-wrap: wrap;">
      <a href="<?= e($wsUrl) ?>" class="btn btn-primary"><?= icon('search') ?> Launch WS Checker</a>
      <a href="/tools" class="btn btn-secondary">Explore Suite Directory</a>
      <a href="/api-hub" class="btn btn-ghost"><?= icon('code') ?> Developer API Hub</a>
      <a href="/status" class="btn btn-ghost"><?= icon('activity') ?> Live Status</a>
    </div>
  </div>

  <div class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title">Live Infrastructure Telemetry</h2>
        <p class="card-subtitle">Real-time health synced across Hub &amp; WS Checker engines</p>
      </div>
      <a href="/status" class="badge <?= ($overall === 'operational' && !$maint) ? 'badge-success' : 'badge-warning' ?>" style="text-decoration: none;">
        <?= $maint ? 'Maintenance' : ucfirst(str_replace('_', ' ', $overall)) ?>
      </a>
    </div>

    <div class="crm-kv-list">
      <?php foreach ($components as $comp):
        $cst = (string)($comp['status'] ?? 'operational');
      ?>
        <div class="crm-kv-row">
          <div>
            <div style="font-weight: 600; color: var(--text);"><?= e((string)($comp['name'] ?? 'Service')) ?></div>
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
      <div class="crm-kv-row">
        <span class="crm-kv-key">Dedicated WS Checker Host</span>
        <span class="crm-kv-val mono"><a href="<?= e($wsUrl) ?>"><?= e(str_replace(['https://', 'http://'], '', $wsUrl)) ?></a></span>
      </div>
      <div class="crm-kv-row">
        <span class="crm-kv-key">API Token Standard</span>
        <span class="crm-kv-val mono">BLAZE-&lt;32 hex&gt;</span>
      </div>
    </div>
  </div>
</section>

<!-- Suite Catalog with Interactive Filters -->
<section class="hub-section" id="suite">
  <div class="hub-section-head">
    <div>
      <h2 class="hub-section-title">Checkers Suite &amp; Modules</h2>
      <p class="hub-section-sub">Live production engines alongside upcoming modules built for unified workspace billing.</p>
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
    <!-- 1. WS Checker -->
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
        <ul class="hub-tool-list">
          <li>Bulk <span class="mono">.txt</span> / <span class="mono">.csv</span> &amp; single WhatsApp existence lookup</li>
          <li>Business profile, category, About status &amp; avatar extraction</li>
          <li>Strict per-account Baileys 8-digit pairing nodes &amp; resume checkpoints</li>
          <li>Live REST API (<span class="mono">/api/v1/check</span>, <span class="mono">/batch-check</span>) + signed webhooks</li>
        </ul>
      </div>
      <div class="hub-tool-foot">
        <a href="<?= e($wsUrl) ?>" class="btn btn-primary btn-sm">Launch Workspace</a>
        <a href="/tools/ws-checker" class="btn btn-ghost btn-sm">Full Specs</a>
      </div>
    </article>

    <!-- 2. Proxy Pool Verifier -->
    <article class="card hub-tool-card" data-cats="live infra">
      <div>
        <div class="hub-tool-top">
          <div style="display: flex; gap: 12px; align-items: center;">
            <span class="hub-tool-ic"><?= icon('globe') ?></span>
            <div>
              <h3 class="card-title">Proxy Verifier &amp; Pool</h3>
              <div class="small mono muted">HTTP / HTTPS / SOCKS5</div>
            </div>
          </div>
          <span class="badge badge-success">Active Sub-Module</span>
        </div>
        <ul class="hub-tool-list">
          <li>Real-time connectivity, TLS &amp; round-trip latency probing</li>
          <li>Per-session proxy binding for safer distributed WhatsApp checks</li>
          <li>Automatic dead-proxy failover &amp; rotation controls</li>
          <li>Zero credential leakage in public telemetry routes</li>
        </ul>
      </div>
      <div class="hub-tool-foot">
        <a href="<?= e($wsUrl . '/sessions') ?>" class="btn btn-secondary btn-sm">Configure Nodes</a>
        <a href="/tools" class="btn btn-ghost btn-sm">Module Matrix</a>
      </div>
    </article>

    <!-- 3. Hub REST API & Webhook Gateway -->
    <article class="card hub-tool-card" data-cats="live infra">
      <div>
        <div class="hub-tool-top">
          <div style="display: flex; gap: 12px; align-items: center;">
            <span class="hub-tool-ic"><?= icon('key') ?></span>
            <div>
              <h3 class="card-title">Developer API Gateway</h3>
              <div class="small mono muted">BLAZE-&lt;32 Hex&gt; Standard</div>
            </div>
          </div>
          <span class="badge badge-success">Live</span>
        </div>
        <ul class="hub-tool-list">
          <li>Primary key + optional 7-day / 30-day expiring secondary API keys</li>
          <li>Interactive request builder &amp; curl/Node/Python snippets</li>
          <li>Asynchronous webhook completion events with private-IP SSRF guard</li>
          <li>Shared ticket desk &amp; usage tracking per 8-digit UID</li>
        </ul>
      </div>
      <div class="hub-tool-foot">
        <a href="/api-hub" class="btn btn-secondary btn-sm">Read API Docs</a>
        <a href="<?= e($wsUrl . '/docs') ?>" class="btn btn-ghost btn-sm">Interactive Explorer</a>
      </div>
    </article>

    <!-- 4. TG Checker -->
    <article class="card hub-tool-card" data-cats="messaging roadmap">
      <div>
        <div class="hub-tool-top">
          <div style="display: flex; gap: 12px; align-items: center;">
            <span class="hub-tool-ic"><?= icon('chat') ?></span>
            <div>
              <h3 class="card-title">TG Checker</h3>
              <div class="small mono muted">Planned Sub-Domain Module</div>
            </div>
          </div>
          <span class="badge badge-info">In Roadmap</span>
        </div>
        <ul class="hub-tool-list">
          <li>Username availability &amp; public channel/group handle resolution</li>
          <li>Privacy-safe phone lookup integrated into Hub batch queues</li>
          <li>Shared 8-digit account balance, tickets &amp; <span class="mono">BLAZE-</span> API keys</li>
        </ul>
      </div>
      <div class="hub-tool-foot">
        <a href="/tools#roadmap" class="btn btn-ghost btn-sm">View Roadmap Specs</a>
      </div>
    </article>

    <!-- 5. Email & MX Verifier -->
    <article class="card hub-tool-card" data-cats="infra roadmap">
      <div>
        <div class="hub-tool-top">
          <div style="display: flex; gap: 12px; align-items: center;">
            <span class="hub-tool-ic"><?= icon('shield') ?></span>
            <div>
              <h3 class="card-title">Email &amp; MX Verifier</h3>
              <div class="small mono muted">SMTP / Disposable Intelligence</div>
            </div>
          </div>
          <span class="badge badge-info">In Roadmap</span>
        </div>
        <ul class="hub-tool-list">
          <li>RFC syntax normalization &amp; disposable domain blacklist checks</li>
          <li>Live DNS MX record inspection &amp; catch-all/SMTP probing</li>
          <li>Bulk CSV export &amp; unified Hub REST integration</li>
        </ul>
      </div>
      <div class="hub-tool-foot">
        <a href="/tools#roadmap" class="btn btn-ghost btn-sm">View Roadmap Specs</a>
      </div>
    </article>

    <!-- 6. Carrier & E.164 Sanitizer -->
    <article class="card hub-tool-card" data-cats="messaging infra roadmap">
      <div>
        <div class="hub-tool-top">
          <div style="display: flex; gap: 12px; align-items: center;">
            <span class="hub-tool-ic"><?= icon('list') ?></span>
            <div>
              <h3 class="card-title">E.164 List Sanitizer</h3>
              <div class="small mono muted">Country &amp; Carrier Formatting</div>
            </div>
          </div>
          <span class="badge badge-info">In Roadmap</span>
        </div>
        <ul class="hub-tool-list">
          <li>Standalone pre-check pipeline before running WA/TG batches</li>
          <li>Country prefix auto-repair, deduplication &amp; invalid strip</li>
          <li>Feeds cleanly into Saved Lists inside WS Checker</li>
        </ul>
      </div>
      <div class="hub-tool-foot">
        <a href="/tools#roadmap" class="btn btn-ghost btn-sm">View Roadmap Specs</a>
      </div>
    </article>
  </div>
</section>

<!-- Architecture & Security Pillars -->
<section class="hub-section">
  <div class="hub-section-head">
    <div>
      <h2 class="hub-section-title">Engineering &amp; Isolation Architecture</h2>
      <p class="hub-section-sub">Every module inside the RichxGuyy Hub adheres to strict tenant privacy and durability rules.</p>
    </div>
  </div>

  <div class="hub-pillars">
    <div class="card">
      <div class="hub-tool-ic" style="margin-bottom: 12px;"><?= icon('lock') ?></div>
      <h3 class="card-title" style="margin-bottom: 6px;">Strict User Isolation</h3>
      <p class="small muted" style="margin: 0; line-height: 1.55;">
        Paired WhatsApp nodes, saved target lists, scan history, webhook delivery logs, and support tickets are scoped exclusively to the owning user account.
      </p>
    </div>
    <div class="card">
      <div class="hub-tool-ic" style="margin-bottom: 12px;"><?= icon('layers') ?></div>
      <h3 class="card-title" style="margin-bottom: 6px;">PostgreSQL Sync Engine</h3>
      <p class="small muted" style="margin: 0; line-height: 1.55;">
        Account state and Baileys socket credentials persist across deploys via PostgreSQL synchronization and owner-triggered AES-256-GCM encrypted backups.
      </p>
    </div>
    <div class="card">
      <div class="hub-tool-ic" style="margin-bottom: 12px;"><?= icon('shield') ?></div>
      <h3 class="card-title" style="margin-bottom: 6px;">Hardened Identity</h3>
      <p class="small muted" style="margin: 0; line-height: 1.55;">
        Cryptographically random 8-digit UIDs hide signup sequence, backed by scrypt password hashing, anti-CSRF cookies, login lockouts, and human challenges.
      </p>
    </div>
    <div class="card">
      <div class="hub-tool-ic" style="margin-bottom: 12px;"><?= icon('activity') ?></div>
      <h3 class="card-title" style="margin-bottom: 6px;">Real-Time Status &amp; SLA</h3>
      <p class="small muted" style="margin: 0; line-height: 1.55;">
        Public <a href="/status">Status</a> monitoring tracks live Web, API, DB, and Node pool readiness without exposing internal telemetry or private customer IDs.
      </p>
    </div>
  </div>
</section>

<!-- Quick API Snippet Switcher -->
<section class="hub-section">
  <div class="grid-2">
    <div class="card">
      <div class="card-header">
        <div>
          <h2 class="card-title">Quick API Integration</h2>
          <p class="card-subtitle">Call <span class="mono">ws-checker.richxguyy.com/api/v1/check</span> directly from any stack</p>
        </div>
        <a href="/api-hub" class="link-btn">Full API Docs &rarr;</a>
      </div>

      <div class="hub-code-tabs" role="tablist">
        <button type="button" class="hub-filter-pill active" onclick="showHubCode('curl', this)">cURL</button>
        <button type="button" class="hub-filter-pill" onclick="showHubCode('node', this)">Node.js</button>
        <button type="button" class="hub-filter-pill" onclick="showHubCode('py', this)">Python</button>
        <button type="button" class="hub-filter-pill" onclick="showHubCode('php', this)">PHP</button>
      </div>
      <pre class="code-block" id="hub-code-block" style="margin: 0;">curl "https://ws-checker.richxguyy.com/api/v1/check?key=BLAZE-YOUR_32_HEX_KEY&amp;number=919876543210"</pre>
    </div>

    <div class="card">
      <div class="card-header">
        <div>
          <h2 class="card-title">Account Access Tiers</h2>
          <p class="card-subtitle">Unified across WS Checker &amp; upcoming Hub tools</p>
        </div>
        <a href="/tools/ws-checker" class="link-btn">Tier Specs &rarr;</a>
      </div>
      <div class="crm-kv-list">
        <div class="crm-kv-row">
          <div>
            <div style="font-weight: 600;">Free Workspace</div>
            <div class="small muted">Single &amp; starter batches using private linked nodes</div>
          </div>
          <span class="badge">Standard</span>
        </div>
        <div class="crm-kv-row">
          <div>
            <div style="font-weight: 600;">PRO Tier</div>
            <div class="small muted">Larger batch limits, <span class="mono">/api/v1/*</span> access, secondary keys &amp; webhooks</div>
          </div>
          <span class="badge badge-success">PRO</span>
        </div>
        <div class="crm-kv-row">
          <div>
            <div style="font-weight: 600;">VIP / Reseller Tier</div>
            <div class="small muted">Highest batch ceiling, voucher &amp; automation throughput, priority ticket desk</div>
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
      <p class="hub-section-sub">How the Hub, dedicated sub-domains, and isolation model work together.</p>
    </div>
  </div>

  <div class="hub-faq">
    <details>
      <summary>Why is WS Checker hosted on ws-checker.richxguyy.com instead of richxguyy.com/?</summary>
      <p>
        Separating <strong>richxguyy.com</strong> as the central Checkers Hub and <strong>ws-checker.richxguyy.com</strong> as the dedicated WhatsApp verification workspace keeps session cookies, worker dashboards, and upcoming checkers cleanly modularized as more tools launch.
      </p>
    </details>
    <details>
      <summary>Are paired WhatsApp nodes private or shared across users?</summary>
      <p>
        Every paired node defaults to strict <strong>private</strong> ownership tied only to your 8-digit account UID. Only nodes explicitly configured as <strong>public</strong> contribute to the shared fallback pool, and regular accounts never see private node identifiers belonging to other users.
      </p>
    </details>
    <details>
      <summary>What API key format do the Checkers use?</summary>
      <p>
        All newly issued primary and expiring secondary keys use the <span class="mono">BLAZE-&lt;32 uppercase hex&gt;</span> format. Existing active keys remain backward-compatible until rotated or revoked in your Account &amp; API settings.
      </p>
    </details>
    <details>
      <summary>Where can I check real-time uptime or open a support ticket?</summary>
      <p>
        Live component availability and daily uptime bars are always public at <a href="/status">richxguyy.com/status</a>. Signed-in workspace users can open and track technical or billing support tickets inside <a href="<?= e($wsUrl . '/tickets') ?>">Support Tickets</a>.
      </p>
    </details>
  </div>
</section>

<!-- Final Callout Banner -->
<section class="hub-section">
  <div class="card" style="display: flex; justify-content: space-between; align-items: center; gap: 18px; flex-wrap: wrap;">
    <div>
      <h2 class="card-title" style="font-size: 18px;">Ready to run live WhatsApp verification?</h2>
      <p class="card-subtitle" style="margin-top: 4px;">Open your isolated workspace on <span class="mono">ws-checker.richxguyy.com</span>, pair a node, or test <span class="mono">/api/v1/check</span>.</p>
    </div>
    <div style="display: flex; gap: 10px; flex-wrap: wrap;">
      <a href="<?= e($wsUrl) ?>" class="btn btn-primary">Open WS Checker &rarr;</a>
      <a href="<?= e($wsUrl . '/signup') ?>" class="btn btn-secondary">Create Account</a>
    </div>
  </div>
</section>

<script>
function filterHubTools(cat, btn) {
  document.querySelectorAll('.hub-filter-bar .hub-filter-pill').forEach(function (p) { p.classList.remove('active'); });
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
    curl: 'curl "https://ws-checker.richxguyy.com/api/v1/check?key=BLAZE-YOUR_32_HEX_KEY&number=919876543210"',
    node: 'const res = await fetch("https://ws-checker.richxguyy.com/api/v1/check?key=BLAZE-YOUR_32_HEX_KEY&number=919876543210");\nconst data = await res.json();\nconsole.log(data.exists, data.isBusiness, data.category);',
    py: 'import requests\nr = requests.get("https://ws-checker.richxguyy.com/api/v1/check", params={"key": "BLAZE-YOUR_32_HEX_KEY", "number": "919876543210"})\nprint(r.json())',
    php: '$json = file_get_contents("https://ws-checker.richxguyy.com/api/v1/check?key=BLAZE-YOUR_32_HEX_KEY&number=919876543210");\n$data = json_decode($json, true);'
  };
  const pre = document.getElementById('hub-code-block');
  if (pre) pre.textContent = snippets[lang] || snippets.curl;
}
</script>
<?php
render_hub_end($ctx);
