<?php
declare(strict_types=1);

$ctx = require_login();
$uid = (string)$ctx['user']['id'];

if (is_post()) {
    if (!verify_post_csrf()) {
        set_flash('Security token mismatch.', 'error');
        redirect('/sessions');
    }
    $action = (string)($_POST['action'] ?? '');
    $sid = trim((string)($_POST['sid'] ?? ''));

    if ($action === 'delete' && $sid !== '') {
        $r = api_request('DELETE', '/api/session/' . rawurlencode($sid), null, false, 10);
        set_flash($r['ok'] ? 'WhatsApp node removed.' : (string)($r['error'] ?: 'Failed to delete session.'), $r['ok'] ? 'success' : 'error');
        redirect('/sessions');
    }
    if ($action === 'reconnect' && $sid !== '') {
        $r = api_request('POST', '/api/session/' . rawurlencode($sid) . '/reconnect', [], false, 12);
        set_flash($r['ok'] ? 'Reconnection initiated. Refresh in a few seconds.' : (string)($r['error'] ?: 'Reconnect failed.'), $r['ok'] ? 'success' : 'error');
        redirect('/sessions');
    }
}

$res = api_request('GET', '/api/my-sessions?uid=' . rawurlencode($uid), null, false, 4);
$sessions = $res['data']['sessions'] ?? [];

render_app_start('WhatsApp Nodes', '/sessions', $ctx);
?>
<div class="grid-2" style="align-items: start;">
  <div class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title">Pair New WhatsApp Node</h2>
        <p class="card-subtitle">Generate an 8-digit pairing code to link a WhatsApp session.</p>
      </div>
    </div>

    <div class="form-group">
      <label class="form-label">Node Visibility</label>
      <div class="seg-tabs">
        <button type="button" class="seg-tab active" data-ptype="private" onclick="selectPairType('private', this)">Private Node</button>
        <button type="button" class="seg-tab" data-ptype="public" onclick="selectPairType('public', this)">Public Pool Node</button>
      </div>
      <p id="pair-note" class="small muted" style="margin: 8px 0 0;">
        Private node: reserved exclusively for your checks (recommended).
      </p>
    </div>

    <div class="form-group">
      <label class="form-label" for="pair-phone">WhatsApp Phone Number (digits with country code)</label>
      <input type="text" id="pair-phone" class="input mono" placeholder="e.g. 919876543210" onkeydown="if(event.key==='Enter') requestPairingCode()">
    </div>

    <button type="button" id="btn-pair" class="btn btn-primary btn-block" onclick="requestPairingCode()"><?= icon('wifi') ?> Generate Pairing Code</button>

    <div id="pair-result" class="pairing-code-box hidden"></div>
    <div id="pair-help" class="small muted hidden" style="margin-top: 10px; text-align: center;">
      Open WhatsApp &rarr; Linked Devices &rarr; Link with phone number &rarr; Enter this code.
    </div>
  </div>

  <div class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title">Your Linked Nodes (<?= count($sessions) ?>)</h2>
        <p class="card-subtitle">Live Baileys v7.1.1 sessions persisted to PostgreSQL</p>
      </div>
      <a href="/sessions" class="btn btn-ghost btn-sm"><?= icon('refresh') ?> Refresh</a>
    </div>

    <?php if (empty($sessions)): ?>
      <div class="empty-state">
        No WhatsApp nodes linked yet. Generate a pairing code on the left to connect one.
      </div>
    <?php else: ?>
      <div style="display: grid; gap: 10px;">
        <?php foreach ($sessions as $s):
          $st = (string)($s['status'] ?? 'Offline');
          $badgeClass = $st === 'Connected' ? 'badge-success' : ($st === 'Connecting' ? 'badge-warning' : 'badge-danger');
          $typeLabel = ($s['type'] ?? 'private') === 'public' ? 'Public Pool' : 'Private';
          $sid = (string)($s['sid'] ?? '');
        ?>
          <div style="padding: 14px; border: 1px solid var(--border); border-radius: var(--radius-md); background: var(--surface-2);">
            <div style="display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap;">
              <div>
                <span class="badge <?= $badgeClass ?>"><?= e($st) ?></span>
                <span class="badge" style="margin-left: 4px;"><?= e($typeLabel) ?></span>
              </div>
              <div class="inline-form">
                <?php if ($st === 'Offline' && empty($s['banFlag'])): ?>
                  <form method="POST" action="/sessions" style="margin: 0;">
                    <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="reconnect">
                    <input type="hidden" name="sid" value="<?= e($sid) ?>">
                    <button type="submit" class="btn btn-secondary btn-sm"><?= icon('refresh') ?> Reconnect</button>
                  </form>
                <?php endif; ?>
                <form method="POST" action="/sessions" style="margin: 0;" onsubmit="return confirm('Remove node <?= e($sid) ?> and log out?');">
                  <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="sid" value="<?= e($sid) ?>">
                  <button type="submit" class="btn btn-danger btn-sm"><?= icon('trash') ?> Delete</button>
                </form>
              </div>
            </div>
            <div class="mono small muted" style="margin-top: 8px; word-break: break-all;">
              ID: <?= e($sid) ?>
              <?php if (!empty($s['connectedAt'])): ?>
                &middot; Connected <?= time_local(gmdate('c', (int)round(((float)$s['connectedAt']) / 1000)), 'short') ?>
              <?php endif; ?>
            </div>
            <?php if (!empty($s['banFlag'])): ?>
              <div class="small" style="margin-top: 6px; color: var(--danger);">
                Blocked/logged out by WhatsApp — delete this node before re-pairing.
              </div>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</div>

<script>
let selectedPairType = 'private';
function selectPairType(type, btn) {
  selectedPairType = type;
  document.querySelectorAll('[data-ptype]').forEach(el => el.classList.remove('active'));
  if (btn) btn.classList.add('active');
  const note = document.getElementById('pair-note');
  if (note) {
    note.textContent = type === 'public'
      ? 'Public pool node: shared with users who have no private node (higher traffic).'
      : 'Private node: reserved exclusively for your checks (recommended).';
  }
}

async function requestPairingCode() {
  const phone = (document.getElementById('pair-phone')?.value || '').trim();
  if (!phone) return window.toast('Please enter a phone number', 'error');
  const btn = document.getElementById('btn-pair');
  const box = document.getElementById('pair-result');
  const help = document.getElementById('pair-help');
  if (btn) { btn.disabled = true; btn.textContent = 'Requesting Pairing Code...'; }
  try {
    const r = await window.apiFetch('/api/add-session', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ uid: <?= json_encode($uid) ?>, phone: phone, type: selectedPairType })
    });
    const d = await r.json();
    if (!d.ok) throw new Error(d.error || 'Failed to generate pairing code');
    if (box) { box.textContent = d.code; box.classList.remove('hidden'); }
    if (help) help.classList.remove('hidden');
    window.toast('Pairing code ready! Link within 60 seconds.', 'success');
    setTimeout(() => location.reload(), 12000);
  } catch (e) {
    window.toast(e.message || 'Error generating code', 'error');
  } finally {
    if (btn) { btn.disabled = false; btn.textContent = 'Generate Pairing Code'; }
  }
}
</script>
<?php
render_app_end($ctx);
