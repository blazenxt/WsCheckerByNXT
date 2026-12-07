<?php
declare(strict_types=1);

$ctx = require_admin();
$auth = $ctx['auth'];
$adminUid = (string)$ctx['user']['id'];
$isOwner = !empty($auth['isOwner']);

if (is_post()) {
    if (!verify_post_csrf()) {
        set_flash('Security token mismatch.', 'error');
        redirect('/admin');
    }
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'broadcast') {
        $text = trim((string)($_POST['text'] ?? ''));
        $r = api_request('POST', '/api/admin/broadcast', ['adminUid' => (int)$adminUid, 'text' => $text], false, 8);
        set_flash($r['ok'] ? 'Broadcast delivered to ' . (int)($r['data']['sent'] ?? 0) . ' users.' : (string)($r['error'] ?: 'Broadcast failed.'), $r['ok'] ? 'success' : 'error');
        redirect('/admin');
    }

    if ($action === 'maintenance') {
        $stateVal = ($_POST['state'] ?? '') === '1';
        $r = api_request('POST', '/api/admin/maintenance', ['adminUid' => (int)$adminUid, 'state' => $stateVal], false, 6);
        set_flash($r['ok'] ? ('Maintenance lockdown ' . ($stateVal ? 'ENABLED.' : 'DISABLED.')) : 'Failed to toggle maintenance.', $r['ok'] ? 'success' : 'error');
        redirect('/admin');
    }

    if ($action === 'warmup') {
        $r = api_request('POST', '/api/admin/warmup', ['adminUid' => (int)$adminUid], false, 20);
        set_flash($r['ok'] ? ((int)($r['data']['sent'] ?? 0) . ' node warmup pings sent.') : (string)($r['data']['msg'] ?? $r['error'] ?? 'Warmup failed.'), $r['ok'] ? 'success' : 'error');
        redirect('/admin');
    }

    if ($action === 'system_mode' && $isOwner) {
        $mode = (string)($_POST['mode'] ?? 'subscription');
        $r = api_request('POST', '/api/admin/system-mode', ['mode' => $mode], false, 6);
        set_flash($r['ok'] ? 'System mode updated to ' . strtoupper($mode) . '.' : (string)($r['error'] ?: 'Mode update failed.'), $r['ok'] ? 'success' : 'error');
        redirect('/admin');
    }

    if ($action === 'del_session') {
        $sid = trim((string)($_POST['sessionId'] ?? ''));
        $r = api_request('POST', '/api/admin/del_session', ['adminUid' => (int)$adminUid, 'sessionId' => $sid], false, 10);
        set_flash($r['ok'] ? 'Session terminated and deleted.' : 'Could not delete session.', $r['ok'] ? 'success' : 'error');
        redirect('/admin');
    }

    if ($action === 'gen_voucher') {
        $r = api_request('POST', '/api/admin/voucher', [
            'adminUid' => (int)$adminUid,
            'type' => (string)($_POST['type'] ?? 'PRO'),
            'days' => max(1, (int)($_POST['days'] ?? 30)),
            'count' => max(1, (int)($_POST['count'] ?? 1)),
        ], false, 6);
        set_flash($r['ok'] ? 'Voucher generated: ' . (string)($r['data']['code'] ?? '') : 'Voucher generation failed.', $r['ok'] ? 'success' : 'error');
        redirect('/admin');
    }

    if ($action === 'user_action') {
        $targetUid = trim((string)($_POST['targetUid'] ?? ''));
        $act = trim((string)($_POST['userAct'] ?? ''));
        $days = max(1, (int)($_POST['days'] ?? 30));
        if ($targetUid === '' || $act === '') {
            set_flash('Target UID, @username, or email and action are required.', 'error');
            redirect('/admin');
        }
        $r = api_request('POST', '/api/admin/action', [
            'adminUid' => (int)$adminUid,
            'action' => $act,
            'targetUid' => $targetUid,
            'days' => $days,
        ], false, 6);
        $resolvedUid = (string)($r['data']['uid'] ?? '');
        $errMsg = (string)($r['data']['error'] ?? $r['error'] ?? 'Action failed.');
        set_flash($r['ok'] ? 'User action (' . $act . ') applied to #' . ($resolvedUid !== '' ? $resolvedUid : $targetUid) . '.' : $errMsg, $r['ok'] ? 'success' : 'error');
        redirect('/admin?inspect=' . rawurlencode($resolvedUid !== '' ? $resolvedUid : $targetUid));
    }

    if ($action === 'add_note') {
        $targetUid = trim((string)($_POST['targetUid'] ?? ''));
        $text = trim((string)($_POST['text'] ?? ''));
        $resolvedUid = $targetUid;
        if ($targetUid !== '' && $text !== '') {
            $r = api_request('POST', '/api/admin/user/' . rawurlencode($targetUid) . '/notes', ['text' => $text], false, 6);
            if (!empty($r['data']['uid'])) $resolvedUid = (string)$r['data']['uid'];
            $errMsg = (string)($r['data']['error'] ?? $r['error'] ?? 'Failed to save note.');
            set_flash($r['ok'] ? 'Admin note added.' : $errMsg, $r['ok'] ? 'success' : 'error');
        }
        redirect('/admin?inspect=' . rawurlencode($resolvedUid));
    }

    if ($action === 'reset_pass') {
        $targetUid = trim((string)($_POST['targetUid'] ?? ''));
        if ($targetUid === '') {
            set_flash('Target user is required.', 'error');
            redirect('/admin');
        }
        $r = api_request('POST', '/api/admin/user/' . rawurlencode($targetUid) . '/reset-pass', [], false, 6);
        $resolvedUid = (string)($r['data']['uid'] ?? $targetUid);
        $newPass = (string)($r['data']['password'] ?? '');
        $errMsg = (string)($r['data']['error'] ?? $r['error'] ?? 'Failed to reset web password.');
        set_flash($r['ok'] ? 'Temporary Web Pass for #' . $resolvedUid . ': ' . $newPass : $errMsg, $r['ok'] ? 'success' : 'error');
        redirect('/admin?inspect=' . rawurlencode($resolvedUid));
    }

    if ($action === 'delete_note') {
        $targetUid = trim((string)($_POST['targetUid'] ?? ''));
        $noteId = trim((string)($_POST['noteId'] ?? ''));
        $resolvedUid = $targetUid;
        if ($targetUid !== '' && $noteId !== '') {
            $r = api_request('DELETE', '/api/admin/user/' . rawurlencode($targetUid) . '/notes/' . rawurlencode($noteId), null, false, 6);
            if (!empty($r['data']['uid'])) $resolvedUid = (string)$r['data']['uid'];
            set_flash($r['ok'] ? 'Admin note removed.' : (string)($r['data']['error'] ?? $r['error'] ?? 'Failed to delete note.'), $r['ok'] ? 'success' : 'error');
        }
        redirect('/admin?inspect=' . rawurlencode($resolvedUid) . '&tab=notes');
    }

    if ($action === 'add_payment') {
        $targetUid = trim((string)($_POST['targetUid'] ?? ''));
        $resolvedUid = $targetUid;
        if ($targetUid !== '') {
            $r = api_request('POST', '/api/admin/user/' . rawurlencode($targetUid) . '/payment', [
                'amount' => (float)($_POST['amount'] ?? 0),
                'currency' => trim((string)($_POST['currency'] ?? 'USD')),
                'method' => trim((string)($_POST['method'] ?? 'manual')),
                'note' => trim((string)($_POST['note'] ?? '')),
            ], false, 6);
            if (!empty($r['data']['uid'])) $resolvedUid = (string)$r['data']['uid'];
            set_flash($r['ok'] ? 'Payment recorded cleanly.' : (string)($r['data']['error'] ?? $r['error'] ?? 'Failed to record payment.'), $r['ok'] ? 'success' : 'error');
        }
        redirect('/admin?inspect=' . rawurlencode($resolvedUid) . '&tab=payments');
    }

    if ($action === 'revoke_keys') {
        $targetUid = trim((string)($_POST['targetUid'] ?? ''));
        $resolvedUid = $targetUid;
        if ($targetUid !== '') {
            $r = api_request('POST', '/api/admin/user/' . rawurlencode($targetUid) . '/revoke-keys', [], false, 6);
            if (!empty($r['data']['uid'])) $resolvedUid = (string)$r['data']['uid'];
            set_flash($r['ok'] ? 'All API keys revoked for #' . $resolvedUid . '.' : (string)($r['data']['error'] ?? $r['error'] ?? 'Revoke failed.'), $r['ok'] ? 'success' : 'error');
        }
        redirect('/admin?inspect=' . rawurlencode($resolvedUid));
    }

    if ($action === 'force_logout') {
        $targetUid = trim((string)($_POST['targetUid'] ?? ''));
        $resolvedUid = $targetUid;
        if ($targetUid !== '') {
            $r = api_request('POST', '/api/admin/user/' . rawurlencode($targetUid) . '/logout-devices', [], false, 6);
            if (!empty($r['data']['uid'])) $resolvedUid = (string)$r['data']['uid'];
            $cnt = (int)($r['data']['revoked'] ?? 0);
            set_flash($r['ok'] ? "Signed out {$cnt} active device session(s)." : (string)($r['data']['error'] ?? $r['error'] ?? 'Force logout failed.'), $r['ok'] ? 'success' : 'error');
        }
        redirect('/admin?inspect=' . rawurlencode($resolvedUid) . '&tab=nodes');
    }

    if ($action === 'backup_now' && $isOwner) {
        $r = api_request('POST', '/api/admin/backup-encrypted', [], false, 15);
        set_flash($r['ok'] ? 'Encrypted DB backup saved: ' . (string)($r['data']['file'] ?? '') : 'Backup failed.', $r['ok'] ? 'success' : 'error');
        redirect('/admin');
    }
}

$statsRes = api_request('GET', '/api/admin/stats/' . rawurlencode($adminUid), null, false, 5);
$usersRes = api_request('GET', '/api/admin/users/' . rawurlencode($adminUid), null, false, 5);
$statusRes = api_request('GET', '/api/status?uid=' . rawurlencode($adminUid), null, false, 5);

$stats = $statsRes['data'] ?? [];
$usersMap = $usersRes['data']['users'] ?? [];
$ownersList = $usersRes['data']['owners'] ?? [1];
$adminsList = $usersRes['data']['admins'] ?? [];
$subsList = $usersRes['data']['subs'] ?? [];
$vipsList = $usersRes['data']['vips'] ?? [];
$allSessions = $statusRes['data']['sessions'] ?? [];
$isMaintenance = !empty($statusRes['data']['maintenance']);

$inspectUid = trim((string)($_GET['inspect'] ?? ''));
$inspectData = null;
$inspectNotFound = false;
if ($inspectUid !== '') {
    $ir = api_request('GET', '/api/admin/user/' . rawurlencode($inspectUid), null, false, 4);
    if ($ir['ok'] && !empty($ir['data']['user'])) {
        $inspectData = $ir['data'];
        $inspectUid = (string)$ir['data']['user']['id'];
    } else {
        $inspectNotFound = true;
    }
}

$graph = $stats['graph'] ?? [];
$graphSlice = is_array($graph) ? array_slice($graph, -7, 7, true) : [];
$maxGraph = 1;
foreach ($graphSlice as $g) {
    $maxGraph = max($maxGraph, (int)($g['total'] ?? 0));
}

$nodeMetrics = $stats['nodeMetrics'] ?? [];
$nodeHealth = $stats['nodeHealth'] ?? [];
$nodeKeys = !empty($nodeMetrics) ? array_keys($nodeMetrics) : (is_array($nodeHealth) ? array_keys($nodeHealth) : []);

render_app_start('Admin Console', '/admin', $ctx);
?>
<div class="stats-grid">
  <div class="stat-card">
    <div class="stat-label">Total Users</div>
    <div class="stat-value mono"><?= (int)($stats['totalUsers'] ?? 0) ?></div>
    <div class="stat-meta">Banned: <?= (int)($stats['totalBanned'] ?? 0) ?></div>
  </div>
  <div class="stat-card">
    <div class="stat-label">PRO / VIP</div>
    <div class="stat-value mono"><?= (int)($stats['totalPro'] ?? 0) ?> / <?= (int)($stats['totalVIP'] ?? 0) ?></div>
    <div class="stat-meta">Mode: <?= strtoupper(e((string)($stats['systemMode'] ?? 'subscription'))) ?></div>
  </div>
  <div class="stat-card">
    <div class="stat-label">Connected Nodes</div>
    <div class="stat-value mono"><?= (int)($stats['connectedSessions'] ?? 0) ?> / <?= (int)($stats['sessions'] ?? 0) ?></div>
    <div class="stat-meta">Active jobs: <?= (int)($stats['activeJobs'] ?? 0) ?></div>
  </div>
  <div class="stat-card">
    <div class="stat-label">Memory &amp; Uptime</div>
    <div class="stat-value mono" style="font-size: 18px;"><?= e((string)($stats['memUsageMB'] ?? '0')) ?> MB</div>
    <div class="stat-meta">Up <?= e(fmt_uptime((float)($stats['uptime'] ?? 0))) ?></div>
  </div>
</div>

<!-- Controls Row -->
<div class="grid-2" style="align-items: start; margin-bottom: 16px;">
  <div class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title">System Controls</h2>
        <p class="card-subtitle">Maintenance lockdown, warmup pings, and global broadcast</p>
      </div>
    </div>

    <div class="inline-form" style="margin-bottom: 16px;">
      <form method="POST" action="/admin" style="margin: 0;">
        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="maintenance">
        <input type="hidden" name="state" value="<?= $isMaintenance ? '0' : '1' ?>">
        <button type="submit" class="btn <?= $isMaintenance ? 'btn-primary' : 'btn-danger' ?> btn-sm">
          <?= $isMaintenance ? 'Disable Maintenance Lockdown' : 'Enable Maintenance Lockdown' ?>
        </button>
      </form>

      <form method="POST" action="/admin" style="margin: 0;">
        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="warmup">
        <button type="submit" class="btn btn-secondary btn-sm">Ping / Warmup Nodes</button>
      </form>

      <?php if ($isOwner): ?>
        <form method="POST" action="/admin" style="margin: 0;">
          <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
          <input type="hidden" name="action" value="backup_now">
          <button type="submit" class="btn btn-amber btn-sm">Encrypted Backup</button>
        </form>
      <?php endif; ?>
    </div>

    <?php if ($isOwner): ?>
      <form method="POST" action="/admin" class="inline-form" style="padding: 12px; border-radius: var(--radius-md); background: var(--surface-2); border: 1px solid var(--border); margin-bottom: 16px;">
        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="system_mode">
        <label for="owner-mode-sel" class="small muted">Owner Mode:</label>
        <select id="owner-mode-sel" name="mode" class="select inline-stretch">
          <option value="subscription" <?= ($stats['systemMode'] ?? '') !== 'free' ? 'selected' : '' ?>>Subscription Mode</option>
          <option value="free" <?= ($stats['systemMode'] ?? '') === 'free' ? 'selected' : '' ?>>Free Mode (Open)</option>
        </select>
        <button type="submit" class="btn btn-primary btn-sm">Apply Mode</button>
      </form>
    <?php endif; ?>

    <form method="POST" action="/admin" class="inline-form">
      <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action" value="broadcast">
      <input type="text" name="text" class="input inline-stretch" placeholder="Global notification message to all users..." required>
      <button type="submit" class="btn btn-primary btn-sm"><?= icon('send') ?> Broadcast</button>
    </form>
  </div>

  <div class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title">7-Day Check Volume</h2>
        <p class="card-subtitle">Daily checked numbers across all accounts</p>
      </div>
    </div>

    <?php if (empty($graphSlice)): ?>
      <div class="empty-state">No analytics data recorded yet.</div>
    <?php else: ?>
      <div class="bar-chart">
        <?php foreach ($graphSlice as $day => $vals):
          $tot = (int)($vals['total'] ?? 0);
          $pct = max(4, (int)round(($tot / $maxGraph) * 100));
        ?>
          <div class="bar-col">
            <div class="bar-num"><?= $tot ?></div>
            <div class="bar-track">
              <div class="bar-fill" style="height: <?= $pct ?>%;" title="<?= e((string)$day) ?>: <?= $tot ?>"></div>
            </div>
            <div class="bar-lbl"><?= e(substr((string)$day, 5)) ?></div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</div>

<!-- Sessions & Node Health -->
<div class="grid-2" style="align-items: start; margin-bottom: 16px;">
  <div class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title">All WhatsApp Sessions (<?= count($allSessions) ?>)</h2>
        <p class="card-subtitle">Inspect owners, node types, and assigned proxies</p>
      </div>
    </div>

    <?php if (empty($allSessions)): ?>
      <div class="empty-state">No WhatsApp sessions configured.</div>
    <?php else: ?>
      <div class="table-wrap" style="max-height: 300px; overflow-y: auto;">
        <table class="data-table">
          <thead>
            <tr>
              <th>Session ID</th>
              <th>Owner</th>
              <th>Type</th>
              <th>Status</th>
              <th class="num-col">Action</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($allSessions as $s):
              $st = (string)($s['status'] ?? 'Offline');
            ?>
              <tr>
                <td class="mono small"><?= e($s['id'] ?? '') ?></td>
                <td class="mono small">#<?= e((string)($s['owner'] ?? '')) ?></td>
                <td><span class="badge"><?= strtoupper(e((string)($s['type'] ?? 'private'))) ?></span></td>
                <td><span class="badge <?= $st === 'Connected' ? 'badge-success' : ($st === 'Connecting' ? 'badge-warning' : 'badge-danger') ?>"><?= e($st) ?></span></td>
                <td class="num-col">
                  <form method="POST" action="/admin" style="margin: 0;" onsubmit="return confirm('Delete session <?= e($s['id'] ?? '') ?>?');">
                    <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="del_session">
                    <input type="hidden" name="sessionId" value="<?= e((string)($s['id'] ?? '')) ?>">
                    <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>

  <div class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title">Node Health Telemetry</h2>
        <p class="card-subtitle">Success rates and latency per WhatsApp session</p>
      </div>
    </div>

    <?php if (empty($nodeKeys)): ?>
      <div class="empty-state">No check telemetry recorded yet.</div>
    <?php else: ?>
      <div class="table-wrap" style="max-height: 300px; overflow-y: auto;">
        <table class="data-table">
          <thead>
            <tr>
              <th>Node</th>
              <th class="num-col">Latency</th>
              <th class="num-col">Success</th>
              <th class="num-col">Fail</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($nodeKeys as $nk):
              $m = $nodeMetrics[$nk] ?? [];
              $lat = (int)($m['avgLatency'] ?? ($nodeHealth[$nk] ?? 0));
            ?>
              <tr>
                <td class="mono small"><?= e($nk) ?></td>
                <td class="num-col mono"><?= $lat ?> ms</td>
                <td class="num-col mono" style="color: var(--accent-fg);"><?= (int)($m['success'] ?? 0) ?></td>
                <td class="num-col mono" style="color: var(--danger);"><?= (int)($m['fail'] ?? 0) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</div>

<!-- User Management + Quick Voucher + User Lookup -->
<div class="grid-2" style="align-items: start; margin-bottom: 16px;">
  <div class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title">User Role &amp; Tier Actions</h2>
        <p class="card-subtitle">Grant or revoke PRO, VIP, Admin, or Ban state</p>
      </div>
    </div>

    <form method="POST" action="/admin">
      <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action" value="user_action">
      <div class="form-row">
        <div class="form-group">
          <label class="form-label" for="act-uid">Target UID / @Username / Email</label>
          <input class="input mono" id="act-uid" name="targetUid" value="<?= e($inspectUid) ?>" placeholder="e.g. 48291047, @hussein, or email" required>
        </div>
        <div class="form-group">
          <label class="form-label" for="act-days">Duration (Days)</label>
          <input class="input mono" id="act-days" name="days" type="number" value="30" min="1">
        </div>
      </div>
      <div class="action-grid">
        <button type="submit" name="userAct" value="add_sub" class="btn btn-primary btn-sm">Grant PRO</button>
        <button type="submit" name="userAct" value="add_vip" class="btn btn-amber btn-sm">Grant VIP</button>
        <button type="submit" name="userAct" value="rem_sub" class="btn btn-ghost btn-sm">Revoke PRO</button>
        <button type="submit" name="userAct" value="rem_vip" class="btn btn-ghost btn-sm">Revoke VIP</button>
        <button type="submit" name="userAct" value="ban" class="btn btn-danger btn-sm">Ban</button>
        <button type="submit" name="userAct" value="unban" class="btn btn-secondary btn-sm">Unban</button>
        <button type="submit" name="userAct" value="add_adm" class="btn btn-ghost btn-sm">Make Admin</button>
        <button type="submit" name="userAct" value="rem_adm" class="btn btn-ghost btn-sm">Remove Admin</button>
        <?php if ($isOwner): ?>
          <button type="submit" name="userAct" value="add_own" class="btn btn-amber btn-sm">Make Owner</button>
          <button type="submit" name="userAct" value="rem_own" class="btn btn-danger btn-sm">Remove Owner</button>
        <?php endif; ?>
      </div>
    </form>

    <div style="margin-top: 18px; border-top: 1px solid var(--border); padding-top: 16px;">
      <div style="display: flex; justify-content: space-between; align-items: center; gap: 8px; flex-wrap: wrap; margin-bottom: 10px;">
        <h3 class="card-title" style="font-size: 14px;">Quick Promo Code</h3>
        <a href="/vouchers" class="link-btn">Open Full Voucher Manager</a>
      </div>
      <form method="POST" action="/admin" class="promo-grid">
        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="gen_voucher">
        <div>
          <label class="form-label" for="qv-type">Tier</label>
          <select id="qv-type" name="type" class="select">
            <option value="PRO">PRO</option>
            <option value="VIP">VIP</option>
          </select>
        </div>
        <div>
          <label class="form-label" for="qv-days">Days</label>
          <input id="qv-days" type="number" name="days" value="30" min="1" class="input mono">
        </div>
        <div>
          <label class="form-label" for="qv-uses">Uses</label>
          <input id="qv-uses" type="number" name="count" value="1" min="1" class="input mono">
        </div>
        <button type="submit" class="btn btn-amber btn-sm promo-submit">Generate Code</button>
      </form>
    </div>
  </div>

  <!-- Inspect User CRM -->
  <div class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title">Inspect User &amp; CRM</h2>
        <p class="card-subtitle">Type any 8-digit UID, @username, name, or email</p>
      </div>
    </div>

    <div class="crm-search-wrap">
      <form method="GET" action="/admin" class="inline-form">
        <input type="text" id="inspect-search-input" name="inspect" class="input mono inline-stretch" value="<?= e($inspectUid) ?>" placeholder="Search UID, @username, name, or email..." autocomplete="off">
        <button type="submit" class="btn btn-secondary btn-sm">Inspect</button>
      </form>
      <div id="inspect-suggest" class="crm-suggest hidden" role="listbox" aria-label="Matching users"></div>
    </div>

    <?php if ($inspectData && !empty($inspectData['user'])):
      $iu = $inspectData['user'];
      $iuRoles = is_array($inspectData['roles'] ?? null) ? $inspectData['roles'] : [];
      $iuNotes = is_array($iu['notes'] ?? null) ? $iu['notes'] : [];
      $iuPays = is_array($iu['payments'] ?? null) ? $iu['payments'] : [];
      $iuHist = is_array($inspectData['history'] ?? null) ? $inspectData['history'] : [];
      $iuWa = is_array($inspectData['waSessions'] ?? null) ? $inspectData['waSessions'] : [];
      $iuDevices = is_array($inspectData['devices'] ?? null) ? $inspectData['devices'] : [];
      $iuTickets = is_array($inspectData['tickets'] ?? null) ? $inspectData['tickets'] : [];
      $iuAudit = is_array($inspectData['recentAudit'] ?? null) ? $inspectData['recentAudit'] : [];
      $waOnlineCount = count(array_filter($iuWa, static fn($s) => ($s['status'] ?? '') === 'Connected'));
      $activeTab = (string)($_GET['tab'] ?? 'notes');
      if (!in_array($activeTab, ['notes', 'payments', 'history', 'nodes'], true)) $activeTab = 'notes';
      $iuIsTargetOwner = !empty($iuRoles['isOwner']);
      $roleTag = !empty($iuRoles['isOwner']) ? 'Owner' : (!empty($iuRoles['isAdmin']) ? 'Admin' : (!empty($iuRoles['isVIP']) ? 'VIP' : (!empty($iuRoles['isPro']) ? 'PRO' : 'Free')));
      $roleCls = !empty($iuRoles['isOwner']) || !empty($iuRoles['isAdmin']) ? 'badge-danger' : (!empty($iuRoles['isVIP']) ? 'badge-warning' : (!empty($iuRoles['isPro']) ? 'badge-success' : ''));
    ?>
      <div style="padding: 12px; background: var(--surface-2); border: 1px solid var(--border); border-radius: var(--radius-md); margin-bottom: 12px;">
        <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 8px; flex-wrap: wrap;">
          <div style="min-width: 0;">
            <div style="display: flex; align-items: center; gap: 6px; flex-wrap: wrap;">
              <strong style="font-size: 15px;"><?= e($iu['name'] ?: $iu['username']) ?></strong>
              <span class="mono muted small">@<?= e($iu['username'] ?? '') ?></span>
              <button type="button" class="badge mono" style="cursor: pointer;" onclick="window.copyText('<?= e((string)$iu['id']) ?>')" title="Copy UID">#<?= e((string)$iu['id']) ?> <?= icon('copy') ?></button>
              <span class="badge <?= e($roleCls) ?>"><?= e($roleTag) ?></span>
              <?php if (!empty($iu['banned'])): ?><span class="badge badge-danger">Banned</span><?php endif; ?>
            </div>
            <div class="small muted" style="margin-top: 4px; word-break: break-word;">
              <?php if (!empty($iu['email'])): ?>Email: <strong><?= e($iu['email']) ?></strong> &middot; <?php endif; ?>
              <?php if (!empty($iu['joinedAt'])): ?>Joined: <?= time_local($iu['joinedAt'], 'date') ?><?php endif; ?>
              <?php if (!empty($iu['legacyUid'])): ?> &middot; Prev UID: <span class="mono">#<?= e((string)$iu['legacyUid']) ?></span><?php endif; ?>
            </div>
          </div>
        </div>

        <div class="crm-stats">
          <div class="crm-stat">
            <div class="crm-stat-label">Plan &amp; Expiry</div>
            <div class="crm-stat-val"><?= e(fmt_expiry($iu)) ?></div>
          </div>
          <div class="crm-stat">
            <div class="crm-stat-label">Checks Run</div>
            <div class="crm-stat-val mono"><?= number_format((int)($iu['count'] ?? 0)) ?></div>
          </div>
          <div class="crm-stat">
            <div class="crm-stat-label">WA Nodes</div>
            <div class="crm-stat-val mono"><?= $waOnlineCount ?> / <?= count($iuWa) ?> online</div>
          </div>
          <div class="crm-stat">
            <div class="crm-stat-label">API Key</div>
            <div class="crm-stat-val mono"><?= !empty($iu['apiKey']) ? 'BLAZE Active' : 'None' ?><?= !empty($iu['apiKeys']) ? ' (+' . count($iu['apiKeys']) . ')' : '' ?></div>
          </div>
          <div class="crm-stat">
            <div class="crm-stat-label">Saved Lists / Webhook</div>
            <div class="crm-stat-val"><?= count($iu['savedLists'] ?? []) ?> lists &middot; <?= !empty($iu['webhookUrl']) ? 'Webhook On' : 'No Webhook' ?></div>
          </div>
          <div class="crm-stat">
            <div class="crm-stat-label">Tickets / Devices</div>
            <div class="crm-stat-val mono"><?= count($iuTickets) ?> tickets &middot; <?= count($iuDevices) ?> web</div>
          </div>
        </div>

        <div class="crm-actions">
          <form method="POST" action="/admin" style="display: inline;">
            <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="reset_pass">
            <input type="hidden" name="targetUid" value="<?= e((string)$iu['id']) ?>">
            <button type="submit" class="btn btn-secondary btn-sm">Reset Web Pass</button>
          </form>
          <form method="POST" action="/admin" style="display: inline;">
            <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="revoke_keys">
            <input type="hidden" name="targetUid" value="<?= e((string)$iu['id']) ?>">
            <button type="submit" class="btn btn-ghost btn-sm">Revoke API Keys</button>
          </form>
          <form method="POST" action="/admin" style="display: inline;">
            <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="force_logout">
            <input type="hidden" name="targetUid" value="<?= e((string)$iu['id']) ?>">
            <button type="submit" class="btn btn-ghost btn-sm">Force Logout</button>
          </form>
          <?php if (!$iuIsTargetOwner): ?>
            <form method="POST" action="/admin" style="display: inline;">
              <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
              <input type="hidden" name="action" value="user_action">
              <input type="hidden" name="targetUid" value="<?= e((string)$iu['id']) ?>">
              <input type="hidden" name="days" value="30">
              <button type="submit" name="userAct" value="add_sub" class="btn btn-primary btn-sm">+30d PRO</button>
              <button type="submit" name="userAct" value="add_vip" class="btn btn-amber btn-sm">+30d VIP</button>
              <button type="submit" name="userAct" value="<?= !empty($iu['banned']) ? 'unban' : 'ban' ?>" class="btn <?= !empty($iu['banned']) ? 'btn-secondary' : 'btn-danger' ?> btn-sm"><?= !empty($iu['banned']) ? 'Unban' : 'Ban' ?></button>
            </form>
          <?php endif; ?>
        </div>
      </div>

      <div class="crm-tabs" role="tablist">
        <button type="button" class="crm-tab <?= $activeTab === 'notes' ? 'active' : '' ?>" onclick="switchCrmTab('notes', this)">Notes (<?= count($iuNotes) ?>)</button>
        <button type="button" class="crm-tab <?= $activeTab === 'payments' ? 'active' : '' ?>" onclick="switchCrmTab('payments', this)">Payments (<?= count($iuPays) ?>)</button>
        <button type="button" class="crm-tab <?= $activeTab === 'history' ? 'active' : '' ?>" onclick="switchCrmTab('history', this)">Scans (<?= count($iuHist) ?>)</button>
        <button type="button" class="crm-tab <?= $activeTab === 'nodes' ? 'active' : '' ?>" onclick="switchCrmTab('nodes', this)">Nodes &amp; Tickets</button>
      </div>

      <!-- Tab: Notes -->
      <div id="crm-panel-notes" class="crm-panel <?= $activeTab === 'notes' ? 'active' : '' ?>">
        <form method="POST" action="/admin" class="inline-form" style="margin-bottom: 10px;">
          <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
          <input type="hidden" name="action" value="add_note">
          <input type="hidden" name="targetUid" value="<?= e((string)$iu['id']) ?>">
          <input type="text" name="text" class="input inline-stretch" placeholder="Add internal admin note..." required>
          <button type="submit" class="btn btn-primary btn-sm">Add Note</button>
        </form>
        <?php if (!empty($iuNotes)): ?>
          <div class="crm-item-list">
            <?php foreach ($iuNotes as $note): ?>
              <div class="crm-item-row" style="display: flex; justify-content: space-between; align-items: flex-start; gap: 8px;">
                <div style="min-width: 0;">
                  <div><?= e($note['text'] ?? '') ?></div>
                  <div class="muted" style="font-size: 11px; margin-top: 2px;">By #<?= e((string)($note['admin'] ?? '')) ?> &middot; <?= time_local($note['ts'] ?? null, 'short-tz') ?></div>
                </div>
                <form method="POST" action="/admin">
                  <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                  <input type="hidden" name="action" value="delete_note">
                  <input type="hidden" name="targetUid" value="<?= e((string)$iu['id']) ?>">
                  <input type="hidden" name="noteId" value="<?= e((string)($note['id'] ?? '')) ?>">
                  <button type="submit" class="btn btn-ghost btn-sm" title="Delete note" aria-label="Delete note"><?= icon('trash') ?></button>
                </form>
              </div>
            <?php endforeach; ?>
          </div>
        <?php else: ?>
          <div class="small muted">No internal notes recorded for this user.</div>
        <?php endif; ?>
      </div>

      <!-- Tab: Payments -->
      <div id="crm-panel-payments" class="crm-panel <?= $activeTab === 'payments' ? 'active' : '' ?>">
        <form method="POST" action="/admin" style="margin-bottom: 10px;">
          <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
          <input type="hidden" name="action" value="add_payment">
          <input type="hidden" name="targetUid" value="<?= e((string)$iu['id']) ?>">
          <div class="crm-pay-grid">
            <input type="number" step="0.01" min="0" name="amount" class="input mono" placeholder="Amount (e.g. 15)" required>
            <input type="text" name="currency" class="input mono" value="USD" maxlength="8" required>
            <select name="method" class="select">
              <option value="UPI">UPI</option>
              <option value="Crypto">Crypto / USDT</option>
              <option value="PayPal">PayPal</option>
              <option value="Card">Card</option>
              <option value="Manual" selected>Manual</option>
            </select>
          </div>
          <div class="inline-form">
            <input type="text" name="note" class="input inline-stretch" placeholder="Txn ID or billing reference note...">
            <button type="submit" class="btn btn-primary btn-sm">Log Payment</button>
          </div>
        </form>
        <?php if (!empty($iuPays)): ?>
          <div class="crm-item-list">
            <?php foreach ($iuPays as $pay): ?>
              <div class="crm-item-row" style="display: flex; justify-content: space-between; gap: 8px; flex-wrap: wrap;">
                <div>
                  <strong class="mono"><?= e((string)($pay['currency'] ?? 'USD')) ?> <?= e((string)($pay['amount'] ?? 0)) ?></strong>
                  <span class="badge" style="margin-left: 4px;"><?= e((string)($pay['method'] ?? 'Manual')) ?></span>
                  <?php if (!empty($pay['note'])): ?><span class="muted"> &middot; <?= e((string)$pay['note']) ?></span><?php endif; ?>
                </div>
                <div class="muted" style="font-size: 11px;">By #<?= e((string)($pay['admin'] ?? '')) ?> &middot; <?= time_local($pay['ts'] ?? null, 'short-tz') ?></div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php else: ?>
          <div class="small muted">No payments logged yet.</div>
        <?php endif; ?>
      </div>

      <!-- Tab: Scan History -->
      <div id="crm-panel-history" class="crm-panel <?= $activeTab === 'history' ? 'active' : '' ?>">
        <?php if (!empty($iuHist)): ?>
          <div class="crm-item-list">
            <?php foreach (array_slice($iuHist, 0, 12) as $h): ?>
              <div class="crm-item-row" style="display: flex; justify-content: space-between; gap: 8px; flex-wrap: wrap;">
                <div>
                  <strong class="mono"><?= (int)($h['total'] ?? count($h['numbers'] ?? [])) ?> numbers</strong>
                  <span class="muted"> &middot; Reg: <?= (int)($h['registered'] ?? $h['reg'] ?? 0) ?> &middot; Unreg: <?= (int)($h['unregistered'] ?? $h['unreg'] ?? 0) ?></span>
                </div>
                <div class="muted" style="font-size: 11px;"><?= !empty($h['ts']) ? time_local((string)$h['ts'], 'short-tz') : e((string)($h['date'] ?? '—')) ?></div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php else: ?>
          <div class="small muted">No scan history recorded for this user.</div>
        <?php endif; ?>
      </div>

      <!-- Tab: Nodes, Devices & Tickets -->
      <div id="crm-panel-nodes" class="crm-panel <?= $activeTab === 'nodes' ? 'active' : '' ?>">
        <div class="crm-item-list">
          <?php if (!empty($iuWa)): foreach ($iuWa as $ws): ?>
            <div class="crm-item-row" style="display: flex; justify-content: space-between; gap: 8px; flex-wrap: wrap;">
              <div><strong class="mono"><?= e((string)($ws['sid'] ?? 'node')) ?></strong> <span class="badge"><?= e(strtoupper((string)($ws['type'] ?? 'private'))) ?></span></div>
              <span class="badge <?= ($ws['status'] ?? '') === 'Connected' ? 'badge-success' : 'badge-warning' ?>"><?= e((string)($ws['status'] ?? 'Offline')) ?></span>
            </div>
          <?php endforeach; endif; ?>

          <?php if (!empty($iuTickets)): foreach ($iuTickets as $tk): ?>
            <div class="crm-item-row" style="display: flex; justify-content: space-between; gap: 8px; flex-wrap: wrap;">
              <div>
                <a href="/admin-tickets?id=<?= e(rawurlencode((string)$tk['id'])) ?>" class="mono"><strong><?= e((string)$tk['id']) ?></strong></a>
                <span> &middot; <?= e((string)($tk['subject'] ?? '')) ?></span>
              </div>
              <span class="badge <?= ($tk['status'] ?? '') === 'closed' ? '' : (($tk['status'] ?? '') === 'answered' ? 'badge-success' : 'badge-warning') ?>"><?= e(ucfirst((string)($tk['status'] ?? 'open'))) ?></span>
            </div>
          <?php endforeach; endif; ?>

          <?php if (!empty($iuDevices)): foreach ($iuDevices as $dv): ?>
            <div class="crm-item-row" style="display: flex; justify-content: space-between; gap: 8px; flex-wrap: wrap;">
              <div><strong class="mono"><?= e((string)($dv['ip'] ?? 'Unknown IP')) ?></strong> <span class="muted small"><?= e(substr((string)($dv['ua'] ?? ''), 0, 48)) ?></span></div>
              <div class="muted" style="font-size: 11px;"><?= !empty($dv['lastLogin']) ? time_local((string)$dv['lastLogin'], 'short-tz') : '—' ?></div>
            </div>
          <?php endforeach; endif; ?>

          <?php if (empty($iuWa) && empty($iuTickets) && empty($iuDevices)): ?>
            <div class="small muted">No linked WA nodes, open tickets, or active web sessions.</div>
          <?php endif; ?>
        </div>
      </div>
    <?php elseif ($inspectNotFound): ?>
      <div class="empty-state">No user found matching <span class="mono"><?= e($inspectUid) ?></span>. Try UID, @username, or email.</div>
    <?php else: ?>
      <div class="empty-state">Select "Inspect" on any user below or type in the search box above.</div>
    <?php endif; ?>
  </div>
</div>

<!-- Users Directory -->
<div class="card">
  <div class="card-header">
    <div>
      <h2 class="card-title">Users Directory (<?= count($usersMap) ?>)</h2>
      <p class="card-subtitle">All registered accounts</p>
    </div>
    <div class="inline-form table-toolbar">
      <input type="search" id="user-filter" class="input inline-stretch" placeholder="Filter by ID, username, email..." oninput="filterUsersTable()">
      <button type="button" class="btn btn-secondary btn-sm" onclick="downloadUsersCsv()"><?= icon('download') ?> Export CSV</button>
    </div>
  </div>

  <div class="table-wrap" style="max-height: 440px; overflow-y: auto;">
    <table class="data-table" id="admin-users-table">
      <thead>
        <tr>
          <th>ID</th>
          <th>Username</th>
          <th>Display Name</th>
          <th class="hide-sm">Email</th>
          <th>Role / Tier</th>
          <th>Status</th>
          <th class="num-col">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($usersMap as $uidKey => $u):
          $nId = (int)$uidKey;
          $roleLabel = in_array($nId, $ownersList, true) ? 'Owner' : (in_array($nId, $adminsList, true) ? 'Admin' : (in_array($nId, $vipsList, true) ? 'VIP' : (in_array($nId, $subsList, true) ? 'PRO' : 'Free')));
          $roleBadge = in_array($roleLabel, ['Owner', 'Admin'], true) ? 'badge-danger' : ($roleLabel === 'VIP' ? 'badge-warning' : ($roleLabel === 'PRO' ? 'badge-success' : ''));
        ?>
          <tr>
            <td class="mono">#<?= e((string)$uidKey) ?></td>
            <td class="mono">@<?= e($u['username'] ?? '—') ?></td>
            <td><?= e($u['name'] ?? '—') ?></td>
            <td class="small muted hide-sm"><?= e(!empty($u['email']) ? $u['email'] : '—') ?></td>
            <td><span class="badge <?= $roleBadge ?>"><?= e($roleLabel) ?></span></td>
            <td>
              <?php if (!empty($u['banned'])): ?>
                <span class="badge badge-danger">Banned</span>
              <?php else: ?>
                <span class="badge badge-success">Active</span>
              <?php endif; ?>
            </td>
            <td class="num-col">
              <a href="/admin?inspect=<?= e(rawurlencode((string)$uidKey)) ?>" class="btn btn-ghost btn-sm">Inspect</a>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<script>
const USERS_EXPORT_DATA = <?= json_encode(array_map(static fn($u) => [
    'id' => $u['id'] ?? null,
    'name' => $u['name'] ?? '',
    'username' => $u['username'] ?? '',
    'email' => $u['email'] ?? '',
    'proExpiry' => $u['proExpiry'] ?? null,
    'vipExpiry' => $u['vipExpiry'] ?? null,
    'banned' => !empty($u['banned']),
], $usersMap), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES) ?>;

function switchCrmTab(name, btn) {
  document.querySelectorAll('.crm-tab').forEach(function (t) { t.classList.remove('active'); });
  document.querySelectorAll('.crm-panel').forEach(function (p) { p.classList.remove('active'); });
  if (btn) btn.classList.add('active');
  const panel = document.getElementById('crm-panel-' + name);
  if (panel) panel.classList.add('active');
}

(function initInspectAutocomplete() {
  const inp = document.getElementById('inspect-search-input');
  const box = document.getElementById('inspect-suggest');
  if (!inp || !box) return;
  const rows = Object.values(USERS_EXPORT_DATA || {});

  function hideBox() { box.classList.add('hidden'); }
  function renderSuggest(q) {
    const clean = (q || '').trim().replace(/^[#@]+/, '').toLowerCase();
    if (!clean) { hideBox(); return; }
    const hits = rows.filter(function (u) {
      return String(u.id || '').includes(clean)
        || String(u.username || '').toLowerCase().includes(clean)
        || String(u.name || '').toLowerCase().includes(clean)
        || String(u.email || '').toLowerCase().includes(clean);
    }).slice(0, 8);
    if (!hits.length) { hideBox(); return; }
    box.textContent = '';
    hits.forEach(function (u) {
      const btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'crm-suggest-item';
      const left = document.createElement('span');
      const strong = document.createElement('strong');
      strong.textContent = u.name || u.username || ('#' + u.id);
      left.appendChild(strong);
      left.appendChild(document.createTextNode(' @' + (u.username || '')));
      if (u.email) {
        const em = document.createElement('span');
        em.className = 'muted';
        em.textContent = ' · ' + u.email;
        left.appendChild(em);
      }
      const right = document.createElement('span');
      right.className = 'mono muted';
      right.textContent = '#' + u.id;
      btn.appendChild(left);
      btn.appendChild(right);
      btn.addEventListener('click', function () {
        window.location.href = '/admin?inspect=' + encodeURIComponent(String(u.id));
      });
      box.appendChild(btn);
    });
    box.classList.remove('hidden');
  }

  inp.addEventListener('input', function () { renderSuggest(inp.value); });
  inp.addEventListener('focus', function () { renderSuggest(inp.value); });
  document.addEventListener('click', function (e) {
    if (!e.target.closest || !e.target.closest('.crm-search-wrap')) hideBox();
  });
})();

function filterUsersTable() {
  const q = (document.getElementById('user-filter')?.value || '').trim().toLowerCase();
  document.querySelectorAll('#admin-users-table tbody tr').forEach(function (tr) {
    tr.style.display = tr.textContent.toLowerCase().includes(q) ? '' : 'none';
  });
}

function downloadUsersCsv() {
  const ids = Object.keys(USERS_EXPORT_DATA || {});
  if (!ids.length) return window.toast('No user data to export', 'error');
  let csv = 'ID,Name,Username,PRO_Expiry,VIP_Expiry,Banned\n';
  ids.forEach(function (id) {
    const u = USERS_EXPORT_DATA[id] || {};
    const q = function (s) { return '"' + String(s || '').replace(/"/g, '""') + '"'; };
    csv += [
      id,
      q(u.name),
      q(u.username),
      q(u.proExpiry ? new Date(u.proExpiry).toISOString() : ''),
      q(u.vipExpiry ? new Date(u.vipExpiry).toISOString() : ''),
      String(!!u.banned)
    ].join(',') + '\n';
  });
  window.downloadFile('WSCheckUsers_' + Date.now() + '.csv', 'text/csv;charset=utf-8', csv);
}
</script>
<?php
render_app_end($ctx);
