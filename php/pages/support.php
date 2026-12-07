<?php
declare(strict_types=1);

$ctx = require_admin();
$adminUid = (string)$ctx['user']['id'];

if (is_post()) {
    if (!verify_post_csrf()) {
        set_flash('Security token mismatch.', 'error');
        redirect('/support');
    }
    $targetUid = trim((string)($_POST['targetUid'] ?? ''));
    $text = trim((string)($_POST['text'] ?? ''));
    if ($targetUid !== '' && $text !== '') {
        $r = api_request('POST', '/api/admin/chat/send', [
            'adminUid' => (int)$adminUid,
            'targetUid' => $targetUid,
            'text' => $text,
        ], false, 8);
        set_flash($r['ok'] ? 'Reply sent.' : 'Failed to deliver reply.', $r['ok'] ? 'success' : 'error');
    }
    redirect('/support?uid=' . rawurlencode($targetUid));
}

$chatsRes = api_request('GET', '/api/admin/chats/' . rawurlencode($adminUid), null, false, 5);
$chats = $chatsRes['data']['chats'] ?? [];

$selectedUid = trim((string)($_GET['uid'] ?? ''));
if ($selectedUid === '' && !empty($chats[0]['uid'])) {
    $selectedUid = (string)$chats[0]['uid'];
}

$selectedName = '';
foreach ($chats as $c) {
    if ((string)($c['uid'] ?? '') === $selectedUid) {
        $selectedName = (string)($c['name'] ?? '');
        break;
    }
}

$history = [];
if ($selectedUid !== '') {
    $hr = api_request('GET', '/api/admin/chat/' . rawurlencode($adminUid) . '/' . rawurlencode($selectedUid), null, false, 4);
    if ($hr['ok']) {
        $history = $hr['data']['history'] ?? [];
    }
}

render_app_start('Support Inbox', '/support', $ctx);
?>
<div class="chat-layout">
  <div class="chat-sidebar">
    <div style="padding: 12px 14px; border-bottom: 1px solid var(--border); font-weight: 600; font-size: 13px;">
      Conversations (<?= count($chats) ?>)
    </div>
    <?php if (empty($chats)): ?>
      <div class="muted small" style="padding: 20px 14px;">No support messages yet.</div>
    <?php else: ?>
      <?php foreach ($chats as $c):
        $cUid = (string)($c['uid'] ?? '');
        $isAct = ($cUid === $selectedUid);
      ?>
        <a href="/support?uid=<?= e(rawurlencode($cUid)) ?>" class="chat-thread-link <?= $isAct ? 'active' : '' ?>">
          <div style="font-weight: 600; font-size: 13px;"><?= e($c['name'] ?? ('User #' . $cUid)) ?></div>
          <div class="small muted" style="white-space: nowrap; overflow: hidden; text-overflow: ellipsis; margin-top: 2px;">
            <?= e($c['last']['text'] ?? 'No preview') ?>
          </div>
        </a>
      <?php endforeach; ?>
    <?php endif; ?>
  </div>

  <div class="chat-pane">
    <div style="padding: 12px 16px; border-bottom: 1px solid var(--border); display: flex; justify-content: space-between; align-items: center;">
      <div>
        <strong><?= $selectedUid !== '' ? e(($selectedName ?: 'User') . ' (#' . $selectedUid . ')') : 'Select a conversation' ?></strong>
      </div>
      <?php if ($selectedUid !== ''): ?>
        <a href="/support?uid=<?= e(rawurlencode($selectedUid)) ?>" class="btn btn-ghost btn-sm">Refresh</a>
      <?php endif; ?>
    </div>

    <div id="admin-chat-box" class="chat-messages">
      <?php if ($selectedUid === ''): ?>
        <div class="empty-state" style="border: none; margin: auto;">Choose a user thread from the left sidebar.</div>
      <?php elseif (empty($history)): ?>
        <div class="empty-state" style="border: none; margin: auto;">No messages in this conversation yet.</div>
      <?php else: ?>
        <?php foreach ($history as $m):
          $isAdm = ($m['sender'] ?? '') === 'admin';
        ?>
          <div class="chat-bubble <?= $isAdm ? 'self' : '' ?>">
            <div><?= e($m['text'] ?? '') ?></div>
            <div class="chat-meta"><?= $isAdm ? 'Support (Admin)' : 'User' ?> &middot; <?= e($m['ts'] ?? '') ?></div>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>

    <?php if ($selectedUid !== ''): ?>
      <form method="POST" action="/support" class="chat-compose">
        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="targetUid" value="<?= e($selectedUid) ?>">
        <input type="text" name="text" class="input" placeholder="Type reply to user..." style="flex: 1;" required autofocus>
        <button type="submit" class="btn btn-primary">Send Reply</button>
      </form>
    <?php endif; ?>
  </div>
</div>

<?php if ($selectedUid !== ''): ?>
<script>
const ADMIN_UID = <?= json_encode($adminUid) ?>;
const TARGET_UID = <?= json_encode($selectedUid) ?>;
setInterval(async function () {
  try {
    const r = await window.apiFetch('/api/admin/chat/' + encodeURIComponent(ADMIN_UID) + '/' + encodeURIComponent(TARGET_UID));
    const d = await r.json();
    const box = document.getElementById('admin-chat-box');
    if (d && d.ok && Array.isArray(d.history) && box) {
      box.innerHTML = d.history.map(function (m) {
        const isAdm = m.sender === 'admin';
        return '<div class="chat-bubble ' + (isAdm ? 'self' : '') + '">' +
          '<div>' + window.escHtml(m.text) + '</div>' +
          '<div class="chat-meta">' + (isAdm ? 'Support (Admin)' : 'User') + ' &middot; ' + window.escHtml(m.ts || '') + '</div>' +
        '</div>';
      }).join('');
      box.scrollTop = box.scrollHeight;
    }
  } catch (e) {}
}, 4000);
</script>
<?php endif; ?>
<?php
render_app_end($ctx);
