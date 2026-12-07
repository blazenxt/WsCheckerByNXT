<?php
declare(strict_types=1);

$ctx = require_admin();
$res = api_request('GET', '/api/admin/audit', null, false, 5);
$logs = $res['data']['logs'] ?? [];

render_app_start('Audit Logs', '/audit', $ctx);
?>
<div class="card">
  <div class="card-header">
    <div>
      <h2 class="card-title">Administrative &amp; Security Audit Trail (<?= count($logs) ?>)</h2>
      <p class="card-subtitle">Chronological log of system mutations, API key actions, and admin changes</p>
    </div>
    <input type="search" id="audit-filter" class="input" placeholder="Filter logs..." style="width: 240px;" oninput="filterAuditRows()">
  </div>

  <?php if (empty($logs)): ?>
    <div class="empty-state">No audit logs recorded yet.</div>
  <?php else: ?>
    <div class="table-wrap" style="max-height: 620px; overflow-y: auto;">
      <table class="data-table" id="audit-table">
        <thead>
          <tr>
            <th>Timestamp</th>
            <th>Action</th>
            <th>Actor</th>
            <th>Target</th>
            <th>Details</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($logs as $row): ?>
            <tr>
              <td class="small mono"><?= time_local($row['ts'] ?? null, 'datetime-tz') ?></td>
              <td><span class="badge badge-warning mono"><?= e((string)($row['action'] ?? '')) ?></span></td>
              <td class="mono small">#<?= e((string)($row['actor'] ?? '')) ?></td>
              <td class="mono small"><?= e((string)($row['target'] ?? '—')) ?></td>
              <td class="mono small muted"><?= e(json_encode($row['details'] ?? [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<script>
function filterAuditRows() {
  const q = (document.getElementById('audit-filter')?.value || '').trim().toLowerCase();
  document.querySelectorAll('#audit-table tbody tr').forEach(function (tr) {
    tr.style.display = tr.textContent.toLowerCase().includes(q) ? '' : 'none';
  });
}
</script>
<?php
render_app_end($ctx);
