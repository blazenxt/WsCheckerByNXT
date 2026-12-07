<?php
declare(strict_types=1);

$ctx = require_login();
$uid = (string)$ctx['user']['id'];
$ticketId = trim((string)($_GET['id'] ?? $_POST['ticketId'] ?? ''));

if (is_post()) {
    if (!verify_post_csrf()) {
        set_flash('Security token mismatch.', 'error');
        redirect('/tickets');
    }
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'create_ticket') {
        $subject = trim((string)($_POST['subject'] ?? ''));
        $category = trim((string)($_POST['category'] ?? 'General'));
        $priority = trim((string)($_POST['priority'] ?? 'normal'));
        $message = trim((string)($_POST['message'] ?? ''));

        $r = api_request('POST', '/api/tickets', [
            'subject' => $subject,
            'category' => $category,
            'priority' => $priority,
            'message' => $message,
        ], false, 8);

        if ($r['ok'] && !empty($r['data']['ticket']['id'])) {
            $newId = (string)$r['data']['ticket']['id'];
            set_flash("Ticket {$newId} created successfully.", 'success');
            redirect('/tickets?id=' . rawurlencode($newId));
        } else {
            set_flash((string)($r['error'] ?: 'Could not create ticket.'), 'error');
            redirect('/tickets');
        }
    }

    if ($action === 'reply_ticket' && $ticketId !== '') {
        $msg = trim((string)($_POST['message'] ?? ''));
        $r = api_request('POST', '/api/tickets/' . rawurlencode($ticketId) . '/reply', [
            'message' => $msg,
            'asStaff' => false,
        ], false, 8);
        set_flash($r['ok'] ? 'Reply posted to ticket.' : (string)($r['error'] ?: 'Could not send reply.'), $r['ok'] ? 'success' : 'error');
        redirect('/tickets?id=' . rawurlencode($ticketId));
    }

    if ($action === 'set_status' && $ticketId !== '') {
        $nextStatus = (string)($_POST['status'] ?? 'closed');
        $r = api_request('POST', '/api/tickets/' . rawurlencode($ticketId) . '/status', [
            'status' => $nextStatus,
        ], false, 6);
        set_flash($r['ok'] ? ('Ticket marked ' . strtoupper($nextStatus) . '.') : (string)($r['error'] ?: 'Could not update status.'), $r['ok'] ? 'success' : 'error');
        redirect('/tickets?id=' . rawurlencode($ticketId));
    }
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

if ($ticketId !== '') {
    $tr = api_request('GET', '/api/tickets/' . rawurlencode($ticketId), null, false, 5);
    $ticket = $tr['ok'] ? ($tr['data']['ticket'] ?? null) : null;
    if (!is_array($ticket)) {
        set_flash((string)($tr['error'] ?: 'Ticket not found or access denied.'), 'error');
        redirect('/tickets');
    }

    [$stClass, $stText] = $badgeForStatus((string)($ticket['status'] ?? 'open'));
    [$prClass, $prText] = $badgeForPrio((string)($ticket['priority'] ?? 'normal'));
    $isClosed = ($ticket['status'] ?? '') === 'closed';
    $messages = is_array($ticket['messages'] ?? null) ? $ticket['messages'] : [];

    render_app_start('Ticket ' . ($ticket['id'] ?? $ticketId), '/tickets', $ctx);
    ?>
    <div style="margin-bottom: 14px;">
      <a href="/tickets" class="btn btn-ghost btn-sm">&larr; Back to Your Tickets</a>
    </div>

    <div class="card">
      <div class="card-header">
        <div>
          <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap; margin-bottom: 6px;">
            <span class="badge mono"><?= e($ticket['id'] ?? '') ?></span>
            <span class="badge <?= $stClass ?>"><?= e($stText) ?></span>
            <span class="badge <?= $prClass ?>"><?= e($prText) ?> Priority</span>
            <span class="badge"><?= e($ticket['category'] ?? 'General') ?></span>
          </div>
          <h2 class="card-title" style="font-size: 17px;"><?= e($ticket['subject'] ?? '') ?></h2>
          <p class="card-subtitle">Created <?= time_local($ticket['createdAt'] ?? null, 'datetime-tz') ?> &middot; Updated <?= time_local($ticket['updatedAt'] ?? null, 'datetime-tz') ?></p>
        </div>

        <form method="POST" action="/tickets" style="margin: 0;">
          <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
          <input type="hidden" name="ticketId" value="<?= e($ticket['id'] ?? '') ?>">
          <input type="hidden" name="action" value="set_status">
          <input type="hidden" name="status" value="<?= $isClosed ? 'open' : 'closed' ?>">
          <button type="submit" class="btn <?= $isClosed ? 'btn-secondary' : 'btn-danger' ?> btn-sm">
            <?= $isClosed ? 'Reopen Ticket' : 'Close Ticket' ?>
          </button>
        </form>
      </div>

      <div class="chat-messages" style="max-height: 440px; min-height: 220px; border: 1px solid var(--border); border-radius: var(--radius-md); background: var(--surface-2); margin-bottom: 14px;">
        <?php foreach ($messages as $m):
          $isUser = ($m['sender'] ?? 'user') === 'user';
        ?>
          <div class="chat-bubble <?= $isUser ? 'self' : '' ?>">
            <div style="white-space: pre-wrap;"><?= e($m['text'] ?? '') ?></div>
            <div class="chat-meta">
              <strong><?= e($m['authorName'] ?? ($isUser ? 'You' : 'Support Staff')) ?></strong>
              &middot; <?= time_local($m['ts'] ?? null, 'short-tz') ?>
            </div>
          </div>
        <?php endforeach; ?>
      </div>

      <form method="POST" action="/tickets">
        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="ticketId" value="<?= e($ticket['id'] ?? '') ?>">
        <input type="hidden" name="action" value="reply_ticket">
        <div class="form-group">
          <label class="form-label" for="reply-msg"><?= $isClosed ? 'Reply to reopen this ticket' : 'Add a reply' ?></label>
          <textarea class="textarea" id="reply-msg" name="message" rows="3" placeholder="Write your message..." required></textarea>
        </div>
        <button type="submit" class="btn btn-primary btn-sm"><?= icon('send') ?> Send Reply</button>
      </form>
    </div>
    <?php
    render_app_end($ctx);
    exit;
}

$res = api_request('GET', '/api/tickets', null, false, 5);
$tickets = $res['data']['tickets'] ?? [];

render_app_start('Support Tickets', '/tickets', $ctx);
?>
<div class="grid-2" style="align-items: start;">
  <div class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title">Your Tickets (<?= count($tickets) ?>)</h2>
        <p class="card-subtitle">Private support threads visible strictly to your account</p>
      </div>
      <a href="/tickets" class="btn btn-ghost btn-sm">Refresh</a>
    </div>

    <?php if (empty($tickets)): ?>
      <div class="empty-state">No support tickets yet. Need help? Open a ticket on the right.</div>
    <?php else: ?>
      <div class="table-wrap">
        <table class="data-table">
          <thead>
            <tr>
              <th>Ticket</th>
              <th>Status</th>
              <th>Updated</th>
              <th class="num-col">View</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($tickets as $t):
              [$stClass, $stText] = $badgeForStatus((string)($t['status'] ?? 'open'));
              [$prClass, $prText] = $badgeForPrio((string)($t['priority'] ?? 'normal'));
            ?>
              <tr>
                <td>
                  <a href="/tickets?id=<?= e(rawurlencode((string)$t['id'])) ?>" style="font-weight: 600; display: block;">
                    <?= e($t['subject'] ?? 'Ticket') ?>
                  </a>
                  <span class="mono small muted"><?= e($t['id'] ?? '') ?></span>
                  <span class="badge" style="margin-left: 4px;"><?= e($t['category'] ?? 'General') ?></span>
                  <span class="badge <?= $prClass ?>" style="margin-left: 2px;"><?= e($prText) ?></span>
                </td>
                <td><span class="badge <?= $stClass ?>"><?= e($stText) ?></span></td>
                <td class="small muted"><?= time_local($t['updatedAt'] ?? null, 'short-tz') ?></td>
                <td class="num-col">
                  <a href="/tickets?id=<?= e(rawurlencode((string)$t['id'])) ?>" class="btn btn-secondary btn-sm">Open</a>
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
        <h2 class="card-title">Open a New Ticket</h2>
        <p class="card-subtitle">Create a direct support request tracked end-to-end</p>
      </div>
    </div>

    <form method="POST" action="/tickets">
      <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action" value="create_ticket">
      <div class="form-group">
        <label class="form-label" for="t-subject">Subject</label>
        <input class="input" id="t-subject" name="subject" type="text" placeholder="Brief summary of your request" minlength="3" maxlength="140" required>
      </div>

      <div class="form-row">
        <div class="form-group">
          <label class="form-label" for="t-cat">Category</label>
          <select class="select" id="t-cat" name="category">
            <option value="General">General</option>
            <option value="Checking Nodes">Checking Nodes</option>
            <option value="API & Webhooks">API &amp; Webhooks</option>
            <option value="Billing & Upgrades">Billing &amp; Upgrades</option>
            <option value="Bug Report">Bug Report</option>
          </select>
        </div>
        <div class="form-group">
          <label class="form-label" for="t-prio">Priority</label>
          <select class="select" id="t-prio" name="priority">
            <option value="low">Low</option>
            <option value="normal" selected>Normal</option>
            <option value="high">High</option>
          </select>
        </div>
      </div>

      <div class="form-group">
        <label class="form-label" for="t-msg">Message</label>
        <textarea class="textarea" id="t-msg" name="message" rows="5" placeholder="Describe the issue or request clearly..." minlength="2" maxlength="2000" required></textarea>
      </div>

      <button type="submit" class="btn btn-primary btn-block"><?= icon('send') ?> Submit Ticket</button>
    </form>
  </div>
</div>
<?php
render_app_end($ctx);
