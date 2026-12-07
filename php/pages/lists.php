<?php
declare(strict_types=1);

$ctx = require_login();

if (is_post()) {
    if (!verify_post_csrf()) {
        set_flash('Security token mismatch.', 'error');
        redirect('/lists');
    }
    $action = (string)($_POST['action'] ?? 'create');
    if ($action === 'delete') {
        $id = trim((string)($_POST['id'] ?? ''));
        if ($id !== '') {
            $r = api_request('DELETE', '/api/lists/' . rawurlencode($id), null, false, 6);
            set_flash($r['ok'] ? 'Saved list deleted.' : 'Delete failed.', $r['ok'] ? 'success' : 'error');
        }
        redirect('/lists');
    }

    $name = trim((string)($_POST['name'] ?? ''));
    $rawNumbers = (string)($_POST['numbers'] ?? '');
    $parts = preg_split('/[\r\n,;\s]+/', $rawNumbers) ?: [];
    $cleaned = [];
    foreach ($parts as $p) {
        $digits = preg_replace('/[^0-9]/', '', $p) ?? '';
        if (strlen($digits) >= 7 && strlen($digits) <= 15) {
            $cleaned[$digits] = true;
        }
    }
    $nums = array_keys($cleaned);
    if (empty($nums)) {
        set_flash('Please enter at least one valid phone number (7–15 digits).', 'error');
        redirect('/lists');
    }
    $r = api_request('POST', '/api/lists', [
        'name' => $name !== '' ? $name : 'List ' . date('Y-m-d H:i'),
        'numbers' => $nums,
    ], false, 8);
    set_flash($r['ok'] ? 'List saved (' . count($nums) . ' numbers).' : (string)($r['error'] ?: 'Failed to save list.'), $r['ok'] ? 'success' : 'error');
    redirect('/lists');
}

$res = api_request('GET', '/api/lists', null, false, 5);
$lists = $res['data']['lists'] ?? [];

render_app_start('Saved Lists', '/lists', $ctx);
?>
<div class="grid-2" style="align-items: start;">
  <div class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title">Create Target List</h2>
        <p class="card-subtitle">Store clean batches for quick reuse in the Checker.</p>
      </div>
    </div>

    <form method="POST" action="/lists">
      <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action" value="create">
      <div class="form-group">
        <label class="form-label" for="list-name">List Name</label>
        <input class="input" id="list-name" name="name" type="text" placeholder="e.g. UAE Leads Batch 1" required>
      </div>
      <div class="form-group">
        <label class="form-label" for="list-numbers">Phone Numbers (one per line or comma-separated)</label>
        <textarea class="textarea mono" id="list-numbers" name="numbers" rows="7" placeholder="971501234567&#10;919876543210" required></textarea>
      </div>
      <button type="submit" class="btn btn-primary btn-block">Save List</button>
    </form>
  </div>

  <div class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title">Saved Library (<?= count($lists) ?>)</h2>
        <p class="card-subtitle">One-click load into Number Checker</p>
      </div>
    </div>

    <?php if (empty($lists)): ?>
      <div class="empty-state">No saved lists yet. Create one using the form.</div>
    <?php else: ?>
      <div style="display: grid; gap: 10px;">
        <?php foreach ($lists as $l):
          $nums = $l['numbers'] ?? [];
          $lid = (string)($l['id'] ?? '');
        ?>
          <div style="padding: 14px; border: 1px solid var(--border); border-radius: var(--radius-md); background: var(--surface-2);">
            <div style="display: flex; justify-content: space-between; align-items: start; gap: 10px; flex-wrap: wrap;">
              <div>
                <strong><?= e($l['name'] ?? 'Untitled') ?></strong>
                <span class="badge mono" style="margin-left: 6px;"><?= count($nums) ?> nums</span>
                <div class="small muted" style="margin-top: 3px;"><?= time_local($l['createdAt'] ?? null, 'datetime-tz') ?></div>
              </div>
              <div class="inline-form">
                <a href="/checker?list=<?= e(rawurlencode($lid)) ?>" class="btn btn-primary btn-sm"><?= icon('play') ?> Load in Checker</a>
                <button type="button" class="btn btn-ghost btn-sm" onclick="copyText(<?= e(json_encode(implode("\n", $nums))) ?>, 'Copied <?= count($nums) ?> numbers')"><?= icon('copy') ?> Copy</button>
                <form method="POST" action="/lists" style="margin: 0;" onsubmit="return confirm('Delete list?');">
                  <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="id" value="<?= e($lid) ?>">
                  <button type="submit" class="btn btn-danger btn-sm"><?= icon('trash') ?> Delete</button>
                </form>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</div>
<?php
render_app_end($ctx);
