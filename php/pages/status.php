<?php
declare(strict_types=1);

$ctx = app_context();
$pub = $ctx['publicStatus'] ?? [];
$uStat = $ctx['userStatus'] ?? [];
$auth = $ctx['auth'];
$isLoggedIn = $auth !== null;
$isAdmin = !empty($auth['isAdmin']);

if ($isAdmin && is_post()) {
    if (!verify_post_csrf()) {
        set_flash('Security token mismatch.', 'error');
        redirect('/status');
    }
    $act = trim((string)($_POST['action'] ?? ''));

    if ($act === 'create_incident') {
        $comps = isset($_POST['components']) && is_array($_POST['components']) ? array_values($_POST['components']) : ['web', 'api', 'db', 'nodes'];
        $r = api_request('POST', '/api/admin/incidents', [
            'title' => trim((string)($_POST['title'] ?? '')),
            'impact' => trim((string)($_POST['impact'] ?? 'degraded_performance')),
            'status' => trim((string)($_POST['incStatus'] ?? 'investigating')),
            'message' => trim((string)($_POST['message'] ?? '')),
            'components' => $comps,
        ], false, 6);
        $err = (string)($r['data']['error'] ?? $r['error'] ?? 'Could not create incident.');
        set_flash($r['ok'] ? 'Incident published to status page.' : $err, $r['ok'] ? 'success' : 'error');
        redirect('/status');
    }

    if ($act === 'update_incident') {
        $incId = trim((string)($_POST['incidentId'] ?? ''));
        if ($incId !== '') {
            $r = api_request('POST', '/api/admin/incidents/' . rawurlencode($incId) . '/update', [
                'status' => trim((string)($_POST['incStatus'] ?? 'monitoring')),
                'message' => trim((string)($_POST['message'] ?? '')),
            ], false, 6);
            $err = (string)($r['data']['error'] ?? $r['error'] ?? 'Could not update incident.');
            set_flash($r['ok'] ? 'Incident update posted.' : $err, $r['ok'] ? 'success' : 'error');
        }
        redirect('/status');
    }

    if ($act === 'delete_incident') {
        $incId = trim((string)($_POST['incidentId'] ?? ''));
        if ($incId !== '') {
            $r = api_request('DELETE', '/api/admin/incidents/' . rawurlencode($incId), null, false, 6);
            set_flash($r['ok'] ? 'Incident removed.' : 'Could not delete incident.', $r['ok'] ? 'success' : 'error');
        }
        redirect('/status');
    }
}

$overall = (string)($pub['status'] ?? 'operational');
$maint = !empty($pub['maintenance']);
if ($maint && $overall === 'operational') {
    $overall = 'maintenance';
}
$components = is_array($pub['components'] ?? null) ? $pub['components'] : [];
$days90 = is_array($pub['days'] ?? null) ? $pub['days'] : [];
$activeIncidents = is_array($pub['activeIncidents'] ?? null) ? $pub['activeIncidents'] : [];
$incidents = is_array($pub['incidents'] ?? null) ? $pub['incidents'] : [];
$trackingSince = (string)($pub['trackingSince'] ?? gmdate('Y-m-d'));
$checkedAt = (string)($pub['checkedAt'] ?? gmdate('c'));

$statusMeta = [
    'operational' => [
        'headline' => "We're fully operational",
        'body' => "We're not aware of any issues affecting our systems.",
        'label' => 'Operational',
        'icon' => 'check-circle',
        'badge' => 'badge-success',
    ],
    'maintenance' => [
        'headline' => 'Scheduled maintenance active',
        'body' => 'Systems are currently in a scheduled maintenance window. Core checks will resume automatically once complete.',
        'label' => 'Maintenance',
        'icon' => 'settings',
        'badge' => 'badge-info',
    ],
    'degraded_performance' => [
        'headline' => 'Degraded performance detected',
        'body' => 'One or more platform components are operating in degraded state or awaiting execution nodes.',
        'label' => 'Degraded',
        'icon' => 'alert-triangle',
        'badge' => 'badge-warning',
    ],
    'partial_outage' => [
        'headline' => 'Partial system outage',
        'body' => 'Some verification subsystems are experiencing interruptions.',
        'label' => 'Partial Outage',
        'icon' => 'alert-triangle',
        'badge' => 'badge-warning',
    ],
    'full_outage' => [
        'headline' => 'Major service outage',
        'body' => 'Core services are currently disrupted. Our team is investigating.',
        'label' => 'Major Outage',
        'icon' => 'x-circle',
        'badge' => 'badge-danger',
    ],
];
$hero = $statusMeta[$overall] ?? $statusMeta['operational'];

$firstDate = !empty($days90[0]['date']) ? $days90[0]['date'] : gmdate('Y-m-d', time() - 89 * 86400);
$lastDate = !empty($days90) ? (string)($days90[count($days90) - 1]['date'] ?? gmdate('Y-m-d')) : gmdate('Y-m-d');
$periodLabel = gmdate('M Y', strtotime($firstDate . ' UTC')) . ' - ' . gmdate('M Y', strtotime($lastDate . ' UTC'));
$sinceLabel = gmdate('M j, Y', strtotime($trackingSince . ' UTC'));
$checkedLabel = gmdate('M j, H:i', strtotime($checkedAt)) . ' UTC';

$incLabels = [
    'investigating' => 'Investigating',
    'identified' => 'Identified',
    'monitoring' => 'Monitoring',
    'in_progress' => 'In Progress',
    'resolved' => 'Resolved',
];

$compNamesMap = ['web' => 'Web App', 'api' => 'API Engine', 'db' => 'Database', 'nodes' => 'WA Nodes'];

if ($isLoggedIn) {
    render_app_start('System Status', '/status', $ctx);
} else {
    render_public_start('System Status', $ctx, '/status');
}
?>

<div class="status-shell">
  <!-- Status Top Header (Arena Style) -->
  <div class="status-headbar">
    <div class="status-head-left">
      <img src="<?= e(brand_logo_src($ctx['brand'])) ?>" alt="<?= e($ctx['brand']['appName']) ?>" class="status-head-logo">
      <div>
        <h1 class="status-head-title"><?= e($ctx['brand']['appName']) ?> Status</h1>
        <div class="status-head-sub">Last checked <span class="mono"><?= e($checkedLabel) ?></span></div>
      </div>
    </div>
    <div class="status-head-actions">
      <a href="/status" class="btn btn-secondary btn-sm"><?= icon('refresh') ?> Refresh</a>
      <?php if ($isAdmin): ?>
        <button type="button" class="btn btn-primary btn-sm" onclick="toggleIncDrawer()">Report Incident</button>
      <?php elseif ($isLoggedIn): ?>
        <a href="/tickets" class="btn btn-ghost btn-sm"><?= icon('ticket') ?> Support</a>
      <?php else: ?>
        <a href="/login" class="btn btn-primary btn-sm">Sign In</a>
      <?php endif; ?>
    </div>
  </div>

  <?php if ($isAdmin): ?>
    <!-- Admin Incident Publisher (Hidden Until Clicked) -->
    <div id="inc-drawer" class="arena-card" style="display: none;">
      <div class="arena-card-head">
        <span class="arena-card-head-title"><?= icon('alert-triangle') ?> Publish Service Incident</span>
        <button type="button" class="btn btn-ghost btn-sm" onclick="toggleIncDrawer()">Close</button>
      </div>
      <div class="arena-card-body">
        <form method="POST" action="/status" style="display: grid; gap: 12px;">
          <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
          <input type="hidden" name="action" value="create_incident">
          <div class="form-row">
            <div class="form-group" style="margin-bottom: 0;">
              <label class="form-label" for="inc-title">Incident Title</label>
              <input id="inc-title" name="title" class="input" placeholder="e.g. Elevated API verification latency" required>
            </div>
            <div class="form-group" style="margin-bottom: 0;">
              <label class="form-label" for="inc-impact">Severity</label>
              <select id="inc-impact" name="impact" class="select">
                <option value="degraded_performance">Degraded Performance</option>
                <option value="partial_outage">Partial Outage</option>
                <option value="full_outage">Major Outage</option>
                <option value="maintenance">Scheduled Maintenance</option>
              </select>
            </div>
          </div>
          <div class="form-row">
            <div class="form-group" style="margin-bottom: 0;">
              <label class="form-label" for="inc-status">Current State</label>
              <select id="inc-status" name="incStatus" class="select">
                <option value="investigating">Investigating</option>
                <option value="identified">Identified</option>
                <option value="monitoring">Monitoring</option>
                <option value="in_progress">In Progress</option>
                <option value="resolved">Resolved</option>
              </select>
            </div>
            <div class="form-group" style="margin-bottom: 0;">
              <label class="form-label">Affected Components</label>
              <div style="display: flex; flex-wrap: wrap; gap: 10px; padding-top: 6px; font-size: 13px;">
                <label><input type="checkbox" name="components[]" value="web" checked> Web App</label>
                <label><input type="checkbox" name="components[]" value="api" checked> API Engine</label>
                <label><input type="checkbox" name="components[]" value="db"> Database</label>
                <label><input type="checkbox" name="components[]" value="nodes"> WA Nodes</label>
              </div>
            </div>
          </div>
          <div class="form-group" style="margin-bottom: 0;">
            <label class="form-label" for="inc-msg">Initial Update Message</label>
            <textarea id="inc-msg" name="message" rows="2" class="textarea" placeholder="Describe the issue or update..." required></textarea>
          </div>
          <div style="display: flex; justify-content: flex-end; gap: 8px;">
            <button type="submit" class="btn btn-primary btn-sm">Publish Incident</button>
          </div>
        </form>
      </div>
    </div>
  <?php endif; ?>

  <!-- Heads-Up Banner Card (Arena Style) -->
  <div class="arena-card arena-<?= e($overall) ?>" data-testid="heads-up">
    <div class="arena-card-head">
      <div class="arena-card-head-title">
        <span class="arena-status-ic" style="display: inline-flex;"><?= icon($hero['icon']) ?></span>
        <span><?= e($hero['headline']) ?></span>
      </div>
      <span class="badge <?= e($hero['badge']) ?>"><?= e($hero['label']) ?></span>
    </div>
    <div class="arena-card-body">
      <?php if (!empty($activeIncidents)): ?>
        <div style="display: grid; gap: 12px;">
          <?php foreach ($activeIncidents as $ai):
            $latestUpd = $ai['updates'][0] ?? null;
          ?>
            <div>
              <div style="display: flex; align-items: center; justify-content: space-between; gap: 8px; flex-wrap: wrap;">
                <strong style="color: var(--text); font-size: 14px;"><?= e((string)($ai['title'] ?? 'Active Incident')) ?></strong>
                <span class="badge badge-warning"><?= e($incLabels[$ai['status'] ?? 'investigating'] ?? 'Active') ?></span>
              </div>
              <?php if ($latestUpd): ?>
                <div style="margin-top: 4px;"><?= e((string)($latestUpd['message'] ?? '')) ?></div>
                <div class="muted" style="font-size: 11.5px; margin-top: 3px;"><?= e(fmt_iso_short($latestUpd['ts'] ?? $ai['updatedAt'] ?? null)) ?></div>
              <?php endif; ?>
            </div>
          <?php endforeach; ?>
        </div>
      <?php else: ?>
        <?= e($hero['body']) ?>
      <?php endif; ?>
    </div>
  </div>

  <!-- System Status + 90-Day Uptime Bars (Arena Style) -->
  <div class="arena-card" data-testid="system-status">
    <div class="arena-card-head">
      <div class="arena-card-head-title">
        <span>System status</span>
      </div>
      <div class="arena-period-nav">
        <span class="mono"><?= e($periodLabel) ?></span>
      </div>
    </div>
    <div class="comp-list">
      <?php if (empty($components)): ?>
        <div class="arena-card-body">Status telemetry is temporarily unavailable.</div>
      <?php else: ?>
        <?php foreach ($components as $comp):
          $cStatus = (string)($comp['status'] ?? 'operational');
          $cMeta = $statusMeta[$cStatus] ?? $statusMeta['operational'];
          $cDays = is_array($comp['days'] ?? null) ? $comp['days'] : [];
          $cPct = (string)($comp['uptimePct'] ?? '100.00');
          $trackedDays = (int)($comp['trackedDays'] ?? 0);
        ?>
          <div class="comp-row">
            <div class="comp-top">
              <div class="comp-name-wrap">
                <span class="arena-status-ic" style="display: inline-flex; color: <?= $cStatus === 'operational' ? '#10b981' : ($cStatus === 'maintenance' ? '#3b82f6' : ($cStatus === 'full_outage' ? '#ef4444' : '#f59e0b')) ?>;">
                  <?= icon($cMeta['icon']) ?>
                </span>
                <div>
                  <div class="comp-name"><?= e((string)($comp['name'] ?? 'Service')) ?></div>
                  <?php if (!empty($comp['description'])): ?>
                    <div class="comp-desc"><?= e((string)$comp['description']) ?></div>
                  <?php endif; ?>
                </div>
              </div>
              <div class="comp-right">
                <span class="badge <?= e($cMeta['badge']) ?>"><?= e($cMeta['label']) ?></span>
                <span class="comp-uptime"><?= e($cPct) ?>% uptime</span>
              </div>
            </div>

            <div class="uptime-bars" role="group" aria-label="<?= e((string)($comp['name'] ?? 'Service')) ?> 90-day uptime">
              <?php foreach ($cDays as $d):
                $dDate = (string)($d['date'] ?? '');
                $dStat = (string)($d['status'] ?? 'no_data');
                $dLabel = $dStat === 'no_data' ? 'No recorded data' : ($statusMeta[$dStat]['label'] ?? ucfirst(str_replace('_', ' ', $dStat)));
              ?>
                <button
                  type="button"
                  class="ubar ubar-<?= e($dStat) ?>"
                  data-comp="<?= e((string)($comp['name'] ?? 'Service')) ?>"
                  data-date="<?= e($dDate) ?>"
                  data-status="<?= e($dStat) ?>"
                  data-label="<?= e($dLabel) ?>"
                  aria-label="<?= e($dDate . ': ' . $dLabel) ?>"
                ></button>
              <?php endforeach; ?>
            </div>

            <div class="comp-legend">
              <span><span class="comp-legend-desk">90 days ago</span><span class="comp-legend-mob">45 days ago</span></span>
              <span>Monitoring since <?= e($sinceLabel) ?> (<?= $trackedDays ?> <?= $trackedDays === 1 ? 'day' : 'days' ?> recorded)</span>
              <span>Today</span>
            </div>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>
  </div>

  <!-- Incident Calendar Card (Arena Style) -->
  <div class="arena-card" data-testid="incident-calendar-card">
    <div class="arena-card-head">
      <div class="arena-card-head-title">
        <?= icon('calendar') ?>
        <span>Calendar</span>
      </div>
      <div class="arena-period-nav">
        <button type="button" class="icon-step-btn" id="cal-prev" aria-label="Previous month" onclick="stepCalMonth(-1)"><?= icon('chevron-left') ?></button>
        <span id="cal-month-label" class="mono" style="min-width: 78px; text-align: center;"><?= e(gmdate('M Y')) ?></span>
        <button type="button" class="icon-step-btn" id="cal-next" aria-label="Next month" onclick="stepCalMonth(1)" disabled><?= icon('chevron-right') ?></button>
      </div>
    </div>
    <div>
      <div class="cal-weekdays" aria-hidden="true">
        <div>M</div><div>T</div><div>W</div><div>T</div><div>F</div><div>S</div><div>S</div>
      </div>
      <div class="cal-grid" id="cal-grid"></div>
      <div class="cal-detail-bar" id="cal-detail">
        <span>Select any date to inspect recorded availability and incidents.</span>
      </div>
    </div>
  </div>

  <!-- Past Incidents Timeline -->
  <div class="arena-card" data-testid="past-incidents">
    <div class="arena-card-head">
      <div class="arena-card-head-title">
        <span>Past Incidents</span>
      </div>
      <span class="small muted"><?= count($incidents) ?> logged</span>
    </div>
    <?php if (empty($incidents)): ?>
      <div class="arena-card-body">No incidents reported in this monitoring window.</div>
    <?php else: ?>
      <div class="inc-list">
        <?php foreach ($incidents as $inc):
          $incId = (string)($inc['id'] ?? '');
          $incSt = (string)($inc['status'] ?? 'investigating');
          $incImp = (string)($inc['impact'] ?? 'degraded_performance');
          $impBadge = $incImp === 'maintenance' ? 'badge-info' : ($incImp === 'full_outage' ? 'badge-danger' : 'badge-warning');
          $stBadge = $incSt === 'resolved' ? 'badge-success' : $impBadge;
        ?>
          <div class="inc-item">
            <div class="inc-item-head">
              <div>
                <div style="font-weight: 600; font-size: 14px; color: var(--text);"><?= e((string)($inc['title'] ?? 'Incident')) ?></div>
                <div class="small muted" style="margin-top: 3px;">
                  <?= e(fmt_iso_short($inc['createdAt'] ?? null)) ?>
                  <?php if (!empty($inc['resolvedAt'])): ?>
                    &middot; Resolved <?= e(fmt_iso_short($inc['resolvedAt'])) ?>
                  <?php endif; ?>
                  <?php if (!empty($inc['components'])): ?>
                    &middot; <?= e(implode(', ', array_map(static fn($c) => $compNamesMap[$c] ?? $c, (array)$inc['components']))) ?>
                  <?php endif; ?>
                </div>
              </div>
              <span class="badge <?= e($stBadge) ?>"><?= e($incLabels[$incSt] ?? ucfirst($incSt)) ?></span>
            </div>

            <?php if (!empty($inc['updates'])): ?>
              <div class="inc-timeline">
                <?php foreach ($inc['updates'] as $upd): ?>
                  <div class="inc-step">
                    <div class="inc-step-meta">
                      <strong><?= e($incLabels[$upd['status'] ?? ''] ?? ucfirst((string)($upd['status'] ?? ''))) ?></strong>
                      &middot; <?= e(fmt_iso_short($upd['ts'] ?? null)) ?>
                    </div>
                    <div><?= e((string)($upd['message'] ?? '')) ?></div>
                  </div>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>

            <?php if ($isAdmin && $incId !== ''): ?>
              <div style="margin-top: 12px; padding-top: 10px; border-top: 1px dashed var(--border); display: flex; flex-wrap: wrap; gap: 8px; align-items: center;">
                <?php if ($incSt !== 'resolved'): ?>
                  <form method="POST" action="/status" class="inline-form" style="flex: 1 1 320px;">
                    <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="update_incident">
                    <input type="hidden" name="incidentId" value="<?= e($incId) ?>">
                    <select name="incStatus" class="select" style="max-width: 140px;">
                      <option value="monitoring">Monitoring</option>
                      <option value="identified">Identified</option>
                      <option value="resolved" selected>Resolved</option>
                    </select>
                    <input name="message" class="input inline-stretch" placeholder="Post update or resolution note..." required>
                    <button type="submit" class="btn btn-primary btn-sm">Update</button>
                  </form>
                <?php endif; ?>
                <form method="POST" action="/status" style="margin-left: auto;">
                  <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                  <input type="hidden" name="action" value="delete_incident">
                  <input type="hidden" name="incidentId" value="<?= e($incId) ?>">
                  <button type="submit" class="btn btn-ghost btn-sm" style="color: var(--danger-fg);">Remove</button>
                </form>
              </div>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>

  <?php if ($isLoggedIn && !$isAdmin):
    $myNodes = (int)($uStat['myNodes'] ?? 0);
    $myTotal = (int)($uStat['myTotalNodes'] ?? 0);
    $poolNodes = (int)($uStat['publicPoolNodes'] ?? 0);
    $myJobs = (int)($uStat['myRunning'] ?? 0) + (int)($uStat['myQueueCount'] ?? 0);
  ?>
    <div class="arena-card">
      <div class="arena-card-head">
        <div class="arena-card-head-title"><?= icon('wifi') ?> Your Workspace Connection</div>
        <a href="/sessions" class="btn btn-ghost btn-sm">Manage Sessions</a>
      </div>
      <div class="arena-card-body">
        <div class="stats-grid" style="margin-bottom: 0;">
          <div class="stat-card">
            <div class="stat-label">Linked Nodes</div>
            <div class="stat-value mono"><?= $myNodes ?> / <?= $myTotal ?></div>
          </div>
          <div class="stat-card">
            <div class="stat-label">Shared Pool</div>
            <div class="stat-value mono"><?= $poolNodes ?></div>
          </div>
          <div class="stat-card">
            <div class="stat-label">Active / Queued Jobs</div>
            <div class="stat-value mono"><?= $myJobs ?></div>
          </div>
          <div class="stat-card">
            <div class="stat-label">Account Plan</div>
            <div class="stat-value" style="font-size: 18px;"><?= e(user_tier_label($auth)) ?></div>
          </div>
        </div>
      </div>
    </div>
  <?php elseif ($isAdmin):
    $sessList = is_array($uStat['sessions'] ?? null) ? $uStat['sessions'] : [];
    $connNodes = count(array_filter($sessList, static fn($s) => ($s['status'] ?? '') === 'Connected'));
    $queueCount = (int)($uStat['queue'] ?? 0);
    $storage = is_array($uStat['storage'] ?? null) ? $uStat['storage'] : [];
  ?>
    <div class="arena-card">
      <div class="arena-card-head">
        <div class="arena-card-head-title"><?= icon('activity') ?> Cluster Infrastructure Summary</div>
        <a href="/admin" class="btn btn-ghost btn-sm">Admin Console</a>
      </div>
      <div class="arena-card-body">
        <div class="stats-grid" style="margin-bottom: 0;">
          <div class="stat-card">
            <div class="stat-label">Connected WA Nodes</div>
            <div class="stat-value mono"><?= $connNodes ?> / <?= count($sessList) ?></div>
          </div>
          <div class="stat-card">
            <div class="stat-label">Global Queue</div>
            <div class="stat-value mono"><?= $queueCount ?></div>
          </div>
          <div class="stat-card">
            <div class="stat-label">Backend Uptime</div>
            <div class="stat-value mono" style="font-size: 18px;"><?= e(fmt_uptime((float)($uStat['uptime'] ?? 0))) ?></div>
          </div>
          <div class="stat-card">
            <div class="stat-label">Database Sync</div>
            <div class="stat-value" style="font-size: 16px;">
              <?= !empty($storage['pgConnected']) ? 'PostgreSQL Connected' : 'Local Storage' ?>
            </div>
          </div>
        </div>
      </div>
    </div>
  <?php endif; ?>
</div>

<div id="ubar-popover" class="ubar-popover" role="status" aria-hidden="true"></div>

<script>
(function () {
  var daysData = <?= json_encode($days90, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES) ?>;
  var incidentsData = <?= json_encode($incidents, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES) ?>;
  var todayStr = <?= json_encode($lastDate, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;

  var statusMap = {};
  (daysData || []).forEach(function (d) { if (d && d.date) statusMap[d.date] = d.status || 'no_data'; });

  var incByDay = {};
  (incidentsData || []).forEach(function (inc) {
    if (!inc || !inc.createdAt) return;
    var dt = String(inc.createdAt).slice(0, 10);
    if (!incByDay[dt]) incByDay[dt] = [];
    incByDay[dt].push(inc);
  });

  var labelNames = {
    operational: 'Operational',
    maintenance: 'Scheduled Maintenance',
    degraded_performance: 'Degraded Performance',
    partial_outage: 'Partial Outage',
    full_outage: 'Major Outage',
    no_data: 'No telemetry recorded'
  };

  // Interactive uptime bar hover / tap popover
  var pop = document.getElementById('ubar-popover');
  function showBarTip(btn) {
    if (!pop) return;
    var dt = btn.getAttribute('data-date') || '';
    var comp = btn.getAttribute('data-comp') || '';
    var lbl = btn.getAttribute('data-label') || '';
    var st = btn.getAttribute('data-status') || 'no_data';
    var dayIncs = incByDay[dt] || [];
    pop.textContent = '';
    var head = document.createElement('div');
    head.style.fontWeight = '600';
    head.textContent = dt + ' — ' + lbl;
    pop.appendChild(head);
    var sub = document.createElement('div');
    sub.style.color = 'var(--text-dim)';
    sub.style.marginTop = '2px';
    sub.textContent = comp + (dayIncs.length ? (' · ' + dayIncs.length + ' incident(s)') : (st === 'no_data' ? '' : ' · 0 incidents'));
    pop.appendChild(sub);

    pop.classList.add('show');
    var rect = btn.getBoundingClientRect();
    var pw = pop.offsetWidth || 190;
    var ph = pop.offsetHeight || 54;
    var left = Math.min(Math.max(8, rect.left + rect.width / 2 - pw / 2), window.innerWidth - pw - 8);
    var top = rect.top - ph - 8;
    if (top < 8) top = rect.bottom + 8;
    pop.style.left = left + 'px';
    pop.style.top = top + 'px';
  }
  function hideBarTip() { if (pop) pop.classList.remove('show'); }

  document.querySelectorAll('.ubar').forEach(function (btn) {
    btn.addEventListener('mouseenter', function () { showBarTip(btn); });
    btn.addEventListener('focus', function () { showBarTip(btn); });
    btn.addEventListener('click', function () { showBarTip(btn); });
    btn.addEventListener('mouseleave', hideBarTip);
    btn.addEventListener('blur', hideBarTip);
  });
  document.addEventListener('click', function (e) {
    if (!e.target.closest || !e.target.closest('.ubar')) hideBarTip();
  });

  // Incident Calendar renderer
  var nowParts = todayStr.split('-').map(Number);
  var curYear = nowParts[0] || new Date().getUTCFullYear();
  var curMonth = (nowParts[1] || (new Date().getUTCMonth() + 1)) - 1; // 0-indexed
  var minDate = new Date(Date.UTC(curYear, curMonth - 3, 1));
  var maxDate = new Date(Date.UTC(curYear, curMonth, 1));
  var viewYear = curYear;
  var viewMonth = curMonth;
  var selectedDate = todayStr;
  var monthNames = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

  function pad2(n) { return n < 10 ? '0' + n : String(n); }

  function renderCalendar() {
    var grid = document.getElementById('cal-grid');
    var labelEl = document.getElementById('cal-month-label');
    var prevBtn = document.getElementById('cal-prev');
    var nextBtn = document.getElementById('cal-next');
    if (!grid || !labelEl) return;

    labelEl.textContent = monthNames[viewMonth] + ' ' + viewYear;
    var curMonthObj = new Date(Date.UTC(viewYear, viewMonth, 1));
    if (prevBtn) prevBtn.disabled = curMonthObj <= minDate;
    if (nextBtn) nextBtn.disabled = curMonthObj >= maxDate;

    grid.textContent = '';
    var firstDow = new Date(Date.UTC(viewYear, viewMonth, 1)).getUTCDay(); // 0=Sun..6=Sat
    var leadingEmpty = (firstDow + 6) % 7; // Convert to Mon=0..Sun=6
    var totalDays = new Date(Date.UTC(viewYear, viewMonth + 1, 0)).getUTCDate();

    for (var e = 0; e < leadingEmpty; e++) {
      var emptyCell = document.createElement('div');
      emptyCell.className = 'cal-cell is-empty';
      grid.appendChild(emptyCell);
    }

    for (var day = 1; day <= totalDays; day++) {
      var dateStr = viewYear + '-' + pad2(viewMonth + 1) + '-' + pad2(day);
      var st = statusMap[dateStr] || 'no_data';
      var dayIncs = incByDay[dateStr] || [];
      if (dayIncs.length && st === 'no_data') st = dayIncs[0].impact || 'degraded_performance';

      var cell = document.createElement('div');
      cell.className = 'cal-cell' + (dateStr === todayStr ? ' is-today' : '');

      var btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'cal-day-btn cal-day-' + st + (dateStr === selectedDate ? ' is-selected' : '');
      btn.setAttribute('data-date', dateStr);
      btn.textContent = String(day);
      btn.addEventListener('click', (function (ds, s) {
        return function () {
          selectedDate = ds;
          renderCalendar();
          updateCalDetail(ds, s);
        };
      })(dateStr, st));
      cell.appendChild(btn);
      grid.appendChild(cell);
    }

    var remainder = (leadingEmpty + totalDays) % 7;
    if (remainder !== 0) {
      for (var t = 0; t < 7 - remainder; t++) {
        var trail = document.createElement('div');
        trail.className = 'cal-cell is-empty';
        grid.appendChild(trail);
      }
    }
    updateCalDetail(selectedDate, statusMap[selectedDate] || 'no_data');
  }

  function updateCalDetail(ds, st) {
    var box = document.getElementById('cal-detail');
    if (!box) return;
    var dayIncs = incByDay[ds] || [];
    box.textContent = '';
    var left = document.createElement('span');
    var strong = document.createElement('strong');
    strong.className = 'mono';
    strong.textContent = ds;
    left.appendChild(strong);
    left.appendChild(document.createTextNode(' — ' + (labelNames[st] || st)));
    box.appendChild(left);

    var right = document.createElement('span');
    right.className = 'muted';
    if (dayIncs.length) {
      right.textContent = dayIncs.map(function (x) { return x.title; }).join(' · ');
    } else {
      right.textContent = st === 'no_data' ? 'No monitoring data before activation' : 'No incidents reported';
    }
    box.appendChild(right);
  }

  window.stepCalMonth = function (delta) {
    var d = new Date(Date.UTC(viewYear, viewMonth + delta, 1));
    if (d < minDate || d > maxDate) return;
    viewYear = d.getUTCFullYear();
    viewMonth = d.getUTCMonth();
    renderCalendar();
  };

  window.toggleIncDrawer = function () {
    var d = document.getElementById('inc-drawer');
    if (!d) return;
    d.style.display = d.style.display === 'none' ? 'block' : 'none';
  };

  renderCalendar();
})();
</script>
<?php
if ($isLoggedIn) {
    render_app_end($ctx);
} else {
    render_public_end($ctx);
}
