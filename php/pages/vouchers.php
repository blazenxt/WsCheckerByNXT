<?php
declare(strict_types=1);

$ctx = require_admin();
$adminUid = (string)$ctx['user']['id'];

if (is_post()) {
    if (!verify_post_csrf()) {
        set_flash('Security token mismatch.', 'error');
        redirect('/vouchers');
    }
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'disable') {
        $code = trim((string)($_POST['code'] ?? ''));
        $r = api_request('POST', '/api/admin/vouchers/' . rawurlencode($code) . '/disable', [], false, 6);
        set_flash($r['ok'] ? "Disabled voucher $code." : 'Failed to disable voucher.', $r['ok'] ? 'success' : 'error');
        redirect('/vouchers');
    }

    if ($action === 'generate') {
        $type = (string)($_POST['type'] ?? 'PRO');
        $days = max(1, (int)($_POST['days'] ?? 30));
        $uses = max(1, (int)($_POST['uses'] ?? 1));
        $bulk = max(1, (int)($_POST['bulk'] ?? 1));
        $expStr = trim((string)($_POST['expiresAt'] ?? ''));
        $expMs = $expStr !== '' ? (strtotime($expStr . ' 23:59:59') * 1000) : null;

        if ($bulk > 1) {
            $r = api_request('POST', '/api/admin/vouchers/bulk', [
                'adminUid' => (int)$adminUid,
                'type' => $type,
                'days' => $days,
                'uses' => $uses,
                'count' => $bulk,
                'expiresAt' => $expMs,
            ], false, 8);
            $cnt = is_array($r['data']['codes'] ?? null) ? count($r['data']['codes']) : 0;
            set_flash($r['ok'] ? "Generated $cnt bulk voucher codes." : 'Bulk generation failed.', $r['ok'] ? 'success' : 'error');
        } else {
            $r = api_request('POST', '/api/admin/voucher', [
                'adminUid' => (int)$adminUid,
                'type' => $type,
                'days' => $days,
                'count' => $uses,
                'expiresAt' => $expMs,
            ], false, 6);
            set_flash($r['ok'] ? 'Generated code: ' . (string)($r['data']['code'] ?? '') : 'Failed to generate voucher.', $r['ok'] ? 'success' : 'error');
        }
        redirect('/vouchers');
    }
}

$res = api_request('GET', '/api/admin/vouchers', null, false, 4);
$vouchers = $res['data']['vouchers'] ?? [];

render_app_start('Vouchers', '/vouchers', $ctx);
?>
<div class="card">
  <div class="card-header">
    <div>
      <h2 class="card-title">Generate Promo Vouchers</h2>
      <p class="card-subtitle">Create single or bulk activation codes for PRO or VIP access.</p>
    </div>
    <a href="/api/admin/vouchers-export" class="btn btn-secondary btn-sm">Export All CSV</a>
  </div>

  <form method="POST" action="/vouchers" class="inline-form">
    <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
    <input type="hidden" name="action" value="generate">
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(120px, 1fr)); gap: 10px; width: 100%;">
      <div>
        <label class="form-label">Tier</label>
        <select name="type" class="select">
          <option value="PRO">PRO</option>
          <option value="VIP">VIP</option>
        </select>
      </div>
      <div>
        <label class="form-label">Validity (Days)</label>
        <input type="number" name="days" class="input mono" value="30" min="1" required>
      </div>
      <div>
        <label class="form-label">Max Uses Each</label>
        <input type="number" name="uses" class="input mono" value="1" min="1" required>
      </div>
      <div>
        <label class="form-label">Batch Count</label>
        <input type="number" name="bulk" class="input mono" value="1" min="1" max="500" required>
      </div>
      <div>
        <label class="form-label">Expiry Date (Optional)</label>
        <input type="date" name="expiresAt" class="input">
      </div>
      <div style="display: flex; align-items: flex-end;">
        <button type="submit" class="btn btn-primary btn-block">Generate</button>
      </div>
    </div>
  </form>
</div>

<div class="card">
  <div class="card-header">
    <div>
      <h2 class="card-title">Issued Vouchers (<?= count($vouchers) ?>)</h2>
      <p class="card-subtitle">Redemption tracking and active limits</p>
    </div>
  </div>

  <?php if (empty($vouchers)): ?>
    <div class="empty-state">No promo vouchers generated yet.</div>
  <?php else: ?>
    <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            <th>Code</th>
            <th>Tier</th>
            <th class="num-col">Days</th>
            <th class="num-col">Remaining Uses</th>
            <th>Status</th>
            <th>Redeemed By</th>
            <th class="num-col">Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($vouchers as $code => $v):
            $disabled = !empty($v['disabled']) || ((int)($v['uses'] ?? 0) <= 0);
          ?>
            <tr>
              <td class="mono"><strong><?= e((string)$code) ?></strong></td>
              <td><span class="badge <?= ($v['type'] ?? '') === 'VIP' ? 'badge-warning' : 'badge-success' ?>"><?= e((string)($v['type'] ?? 'PRO')) ?></span></td>
              <td class="num-col mono"><?= (int)($v['days'] ?? 0) ?></td>
              <td class="num-col mono"><?= (int)($v['uses'] ?? 0) ?></td>
              <td>
                <span class="badge <?= !empty($v['disabled']) ? 'badge-danger' : ((int)($v['uses'] ?? 0) > 0 ? 'badge-success' : '') ?>">
                  <?= !empty($v['disabled']) ? 'Disabled' : ((int)($v['uses'] ?? 0) > 0 ? 'Active' : 'Exhausted') ?>
                </span>
              </td>
              <td class="mono small muted"><?= !empty($v['usedBy']) ? e(implode(', ', $v['usedBy'])) : '—' ?></td>
              <td class="num-col">
                <div class="inline-form" style="justify-content: flex-end;">
                  <button type="button" class="btn btn-ghost btn-sm" onclick="copyText(<?= e(json_encode((string)$code)) ?>, 'Voucher copied')">Copy</button>
                  <?php if (empty($v['disabled'])): ?>
                    <form method="POST" action="/vouchers" style="margin: 0;">
                      <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                      <input type="hidden" name="action" value="disable">
                      <input type="hidden" name="code" value="<?= e((string)$code) ?>">
                      <button type="submit" class="btn btn-danger btn-sm">Disable</button>
                    </form>
                  <?php endif; ?>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>
<?php
render_app_end($ctx);
