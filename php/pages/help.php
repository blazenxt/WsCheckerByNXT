<?php
declare(strict_types=1);

$ctx = require_login();

if (is_post()) {
    if (!verify_post_csrf()) {
        set_flash('Security token mismatch.', 'error');
        redirect('/help');
    }
    $text = trim((string)($_POST['text'] ?? ''));
    if ($text === '') {
        set_flash('Message cannot be empty.', 'error');
        redirect('/help');
    }
    $r = api_request('POST', '/api/support/send', ['text' => $text], false, 6);
    set_flash($r['ok'] ? 'Message sent to Support.' : (string)($r['error'] ?: 'Failed to send message.'), $r['ok'] ? 'success' : 'error');
    redirect('/help');
}

$res = api_request('GET', '/api/support/messages', null, false, 4);
$messages = $res['data']['history'] ?? [];

render_app_start('Help & Support', '/help', $ctx);
?>
<div class="grid-2" style="align-items: start;">
  <div class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title">Quick-Start Guide</h2>
        <p class="card-subtitle">Follow these steps to run your first batch cleanly</p>
      </div>
    </div>
    <ol style="margin: 0; padding-left: 18px; color: var(--text-muted); display: grid; gap: 10px; font-size: 13.5px;">
      <li>Open <a href="/sessions" class="link-btn">WhatsApp Nodes</a> and generate a pairing code to connect your number (Private or Public Pool).</li>
      <li>Go to <a href="/checker" class="link-btn">Number Checker</a>, paste targets or upload a `.txt` / `.csv` list, and click <strong>Start Check</strong>.</li>
      <li>Filter verified numbers by <strong>All / Business / Has DP</strong>, or export clean CSV/TXT logs.</li>
      <li>Need automation? Generate an API key on <a href="/profile" class="link-btn">API &amp; Webhooks</a> and check the examples under <a href="/docs" class="link-btn">API Docs</a>.</li>
    </ol>
  </div>

  <div class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title">Support Chat</h2>
        <p class="card-subtitle">Direct thread with system administrators</p>
      </div>
      <a href="/help" class="btn btn-ghost btn-sm">Refresh</a>
    </div>

    <div id="user-support-box" class="chat-messages" style="height: 300px; border: 1px solid var(--border); border-radius: var(--radius-md); background: var(--surface-2); margin-bottom: 12px;">
      <?php if (empty($messages)): ?>
        <div class="empty-state" style="border: none; margin: auto;">No messages yet. Ask a question below.</div>
      <?php else: ?>
        <?php foreach ($messages as $m):
          $isUser = ($m['sender'] ?? 'user') !== 'admin';
        ?>
          <div class="chat-bubble <?= $isUser ? 'self' : '' ?>">
            <div><?= e($m['text'] ?? '') ?></div>
            <div class="chat-meta"><?= $isUser ? 'You' : 'Support' ?> &middot; <?= e($m['ts'] ?? '') ?></div>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>

    <form method="POST" action="/help" class="inline-form">
      <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
      <input type="text" name="text" class="input" placeholder="Message admin support..." style="flex: 1;" required>
      <button type="submit" class="btn btn-primary">Send</button>
    </form>
  </div>
</div>

<script>
setInterval(async function () {
  try {
    const r = await window.apiFetch('/api/support/messages');
    const d = await r.json();
    const box = document.getElementById('user-support-box');
    if (d && d.ok && Array.isArray(d.history) && box) {
      if (!d.history.length) return;
      box.innerHTML = d.history.map(function (m) {
        const isUser = m.sender !== 'admin';
        return '<div class="chat-bubble ' + (isUser ? 'self' : '') + '">' +
          '<div>' + window.escHtml(m.text) + '</div>' +
          '<div class="chat-meta">' + (isUser ? 'You' : 'Support') + ' &middot; ' + window.escHtml(m.ts || '') + '</div>' +
        '</div>';
      }).join('');
      box.scrollTop = box.scrollHeight;
    }
  } catch (e) {}
}, 5000);
</script>
<?php
render_app_end($ctx);
