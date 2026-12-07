<?php
declare(strict_types=1);

$ctx = require_admin();
$ticketId = trim((string)($_GET['id'] ?? $_POST['ticketId'] ?? ''));
$filterStatus = strtolower(trim((string)($_GET['status'] ?? 'all')));

if (is_post()) {
    if (!verify_post_csrf()) {
        set_flash('Security token mismatch.', 'error');
        redirect('/admin-tickets');
    }
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'reply_ticket' && $ticketId !== '') {
        $msg = trim((string)($_POST['message'] ?? ''));
        $r = api_request('POST', '/api/tickets/' . rawurlencode($ticketId) . '/reply', [
            'message' => $msg,
            'asStaff' => true,
        ], false, 8);
        set_flash($r['ok'] ? "Staff reply sent on {$ticketId}." : (string)($r['error'] ?: 'Reply failed.'), $r['ok'] ? 'success' : 'error');
        redirect('/admin-tickets?id=' . rawurlencode($ticketId));
    }

    if ($action === 'set_status' && $ticketId !== '') {
        $st = (string)($_POST['status'] ?? 'closed');
        $r = api_request('POST', '/api/tickets/' . rawurlencode($ticketId) . '/status', [
            'status' => $st,
        ], false, 6);
        set_flash($r['ok'] ? "Ticket {$ticketId} set to " . strtoupper($st) . '.' : (string)($r['error'] ?: 'Status update failed.'), $r['ok'] ? 'success' : 'error');
        redirect('/admin-tickets?id=' . rawurlencode($ticketId));
    }
}

$res = api_request('GET', '/api/admin/tickets', null, false, 5);
$allTickets = $res['data']['tickets'] ?? [];
$counts = $res['data']['counts'] ?? ['total' => count($allTickets), 'open' => 0, 'answered' => 0, 'closed' => 0];

$filtered = array_values(array_filter($allTickets, static function ($t) use ($filterStatus) {
    if ($filterStatus === 'all' || $filterStatus === '') return true;
    return ($t['status'] ?? '') === $filterStatus;
}));

$activeTicket = null;
if ($ticketId !== '') {
    foreach ($allTickets as $item) {
        if (strcasecmp((string)($item['id'] ?? ''), $ticketId) === 0) {
            $activeTicket = $item;
            break;
        }
    }
} elseif (!empty($filtered[0])) {
    $activeTicket = $filtered[0];
}

$badgeForStatus = static function (string $st): array {
    return match ($st) {
        'answered' => ['badge-success', 'Answered'],
        'closed'   => ['', 'Closed'],
        default    => ['badge-info', 'Open'],
    };
};
$badgeForPrio = static function (string $p): array {
    return match ($p) {
        'high' => ['badge-danger', 'High'],
        'low'  => ['', 'Low'],
        default => ['badge-warning', 'Normal'],
    };
};

render_app_start('Ticket Desk', '/admin-tickets', $ctx);
?>
<div class="stats-grid">
  <div class="stat-card">
    <div class="stat-label">Total Tickets</div>
    <div class="stat-value mono"><?= (int)($counts['total'] ?? 0) ?></div>
  </div>
  <div class="stat-card">
    <div class="stat-label">Open / Needs Reply</div>
    <div class="stat-value mono" style="color: var(--blue);"><?= (int)($counts['open'] ?? 0) ?></div>
  </div>
  <div class="stat-card">
    <div class="stat-label">Answered</div>
    <div class="stat-value mono" style="color: var(--accent-fg);"><?= (int)($counts['answered'] ?? 0) ?></div>
  </div>
  <div class="stat-card">
    <div class="stat-label">Closed</div>
    <div class="stat-value mono"><?= (int)($counts['closed'] ?? 0) ?></div>
  </div>
</div>

<div class="inline-form" style="margin-bottom: 14px; justify-content: space-between;">
  <div class="seg-tabs">
    <?php foreach (['all' => 'All', 'open' => 'Open', 'answered' => 'Answered', 'closed' => 'Closed'] as $k => $lbl): ?>
      <a href="/admin-tickets?status=<?= e($k) ?>" class="seg-tab <?= $filterStatus === $k ? 'active' : '' ?>"><?= e($lbl) ?></a>
    <?php endforeach; ?>
  </div>
  <a href="/admin-tickets?status=<?= e(rawurlencode($filterStatus)) ?>" class="btn btn-ghost btn-sm"><?= icon('refresh') ?> Refresh Queue</a>
</div>

<div class="chat-layout">
  <div class="chat-sidebar">
    <div style="padding: 12px 14px; border-bottom: 1px solid var(--border); font-weight: 600; font-size: 13px;">
      Queue (<?= count($filtered) ?>)
    </div>
    <?php if (empty($filtered)): ?>
      <div class="small muted" style="padding: 20px 14px;">No tickets match this filter.</div>
    <?php else: ?>
      <?php foreach ($filtered as $t):
        $tid = (string)($t['id'] ?? '');
        $isAct = $activeTicket && strcasecmp((string)($activeTicket['id'] ?? ''), $tid) === 0;
        [$stC, $stL] = $badgeForStatus((string)($t['status'] ?? 'open'));
        [$prC, $prL] = $badgeForPrio((string)($t['priority'] ?? 'normal'));
      ?>
        <a href="/admin-tickets?status=<?= e(rawurlencode($filterStatus)) ?>&amp;id=<?= e(rawurlencode($tid)) ?>" class="chat-thread-link <?= $isAct ? 'active' : '' ?>">
          <div style="display: flex; justify-content: space-between; align-items: center; gap: 6px; margin-bottom: 4px;">
            <span class="mono small" style="font-weight: 600;"><?= e($tid) ?></span>
            <span class="badge <?= $stC ?>" style="font-size: 10.5px;"><?= e($stL) ?></span>
          </div>
          <div style="font-weight: 600; font-size: 13px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">
            <?= e($t['subject'] ?? '') ?>
          </div>
          <div class="small muted" style="margin-top: 3px; display: flex; justify-content: space-between;">
            <span>@<?= e($t['username'] ?? (string)($t['uid'] ?? '')) ?></span>
            <span class="badge <?= $prC ?>" style="font-size: 10px;"><?= e($prL) ?></span>
          </div>
        </a>
      <?php endforeach; ?>
    <?php endif; ?>
  </div>

  <div class="chat-pane" style="height: auto; min-height: 540px;">
    <?php if (!$activeTicket): ?>
      <div class="empty-state" style="border: none; margin: auto;">Select a ticket from the queue on the left to inspect and reply.</div>
    <?php else:
      $aId = (string)($activeTicket['id'] ?? '');
      [$stC, $stL] = $badgeForStatus((string)($activeTicket['status'] ?? 'open'));
      [$prC, $prL] = $badgeForPrio((string)($activeTicket['priority'] ?? 'normal'));
      $msgs = is_array($activeTicket['messages'] ?? null) ? $activeTicket['messages'] : [];
    ?>
      <div style="padding: 14px 16px; border-bottom: 1px solid var(--border); display: flex; justify-content: space-between; align-items: start; gap: 12px; flex-wrap: wrap;">
        <div>
          <div style="display: flex; gap: 6px; align-items: center; flex-wrap: wrap; margin-bottom: 5px;">
            <span class="badge mono"><?= e($aId) ?></span>
            <span class="badge <?= $stC ?>"><?= e($stL) ?></span>
            <span class="badge <?= $prC ?>"><?= e($prL) ?></span>
            <span class="badge"><?= e($activeTicket['category'] ?? 'General') ?></span>
          </div>
          <div style="font-weight: 600; font-size: 15px;"><?= e($activeTicket['subject'] ?? '') ?></div>
          <div class="small muted" style="margin-top: 2px;">
            User: <strong><?= e($activeTicket['userName'] ?? '') ?></strong>
            (@<?= e($activeTicket['username'] ?? '') ?> &middot; <a href="/admin?inspect=<?= e(rawurlencode((string)($activeTicket['uid'] ?? ''))) ?>" class="link-btn">#<?= e((string)($activeTicket['uid'] ?? '')) ?></a>)
            <?php if (!empty($activeTicket['userEmail'])): ?>
              &middot; <?= e($activeTicket['userEmail']) ?>
            <?php endif; ?>
          </div>
        </div>

        <form method="POST" action="/admin-tickets" class="inline-form" style="margin: 0;">
          <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
          <input type="hidden" name="ticketId" value="<?= e($aId) ?>">
          <input type="hidden" name="action" value="set_status">
          <?php if (($activeTicket['status'] ?? '') !== 'open'): ?>
            <button type="submit" name="status" value="open" class="btn btn-secondary btn-sm">Mark Open</button>
          <?php endif; ?>
          <?php if (($activeTicket['status'] ?? '') !== 'closed'): ?>
            <button type="submit" name="status" value="closed" class="btn btn-danger btn-sm">Close Ticket</button>
          <?php endif; ?>
        </form>
      </div>

      <div class="chat-messages" style="flex: 1; max-height: 360px;">
        <?php foreach ($msgs as $m):
          $isStaff = ($m['sender'] ?? '') === 'staff';
        ?>
          <div class="chat-bubble <?= $isStaff ? 'self' : '' ?>">
            <div style="white-space: pre-wrap;"><?= e($m['text'] ?? '') ?></div>
            <div class="chat-meta">
              <strong><?= e($m['authorName'] ?? ($isStaff ? 'Support Staff' : 'User')) ?></strong>
              &middot; <?= time_local($m['ts'] ?? null, 'short-tz') ?>
            </div>
          </div>
        <?php endforeach; ?>
      </div>

      <form method="POST" action="/admin-tickets" class="chat-compose" style="align-items: flex-end;">
        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="ticketId" value="<?= e($aId) ?>">
        <input type="hidden" name="action" value="reply_ticket">
        <textarea name="message" class="textarea" rows="2" placeholder="Write staff reply (ticket status will update to Answered)..." style="min-height: 44px; flex: 1;" required></textarea>
        <button type="submit" class="btn btn-primary"><?= icon('send') ?> Send Staff Reply</button>
      </form>
    <?php endif; ?>
  </div>
</div>
<?php
render_app_end($ctx);
