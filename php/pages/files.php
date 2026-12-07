<?php
declare(strict_types=1);

$ctx = require_login();
$createdShareUrl = '';

if (is_post()) {
    if (!verify_post_csrf()) {
        set_flash('Security token mismatch.', 'error');
        redirect('/files');
    }
    $r = api_request('POST', '/api/share-result', [], false, 6);
    if ($r['ok'] && !empty($r['data']['url'])) {
        $createdShareUrl = (string)$r['data']['url'];
        set_flash('24-hour share link created!', 'success');
    } else {
        set_flash((string)($r['error'] ?: 'Failed to generate share link.'), 'error');
        redirect('/files');
    }
}

$res = api_request('GET', '/api/files', null, false, 4);
$files = $res['data']['files'] ?? [];

render_app_start('Files & Share', '/files', $ctx);
?>
<div class="card">
  <div class="card-header">
    <div>
      <h2 class="card-title">Share Latest Results</h2>
      <p class="card-subtitle">Generate a 24-hour public read-only link for your most recent scan results.</p>
    </div>
    <form method="POST" action="/files" style="margin: 0;">
      <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
      <button type="submit" class="btn btn-primary btn-sm">Create Share Link</button>
    </form>
  </div>

  <?php if ($createdShareUrl !== ''):
    $scheme = request_is_https() ? 'https' : 'http';
    $host = (string)($_SERVER['HTTP_HOST'] ?? '');
    $full = $host !== '' ? "{$scheme}://{$host}{$createdShareUrl}" : $createdShareUrl;
  ?>
    <div class="alert alert-success">
      <div>
        Share Link: <a href="<?= e($createdShareUrl) ?>" target="_blank" class="link-btn mono"><?= e($full) ?></a>
      </div>
      <button type="button" class="btn btn-secondary btn-sm" onclick="copyText(<?= e(json_encode($full)) ?>, 'Share link copied')">Copy URL</button>
    </div>
  <?php endif; ?>
</div>

<div class="card">
  <div class="card-header">
    <div>
      <h2 class="card-title">Saved Files (<?= count($files) ?>)</h2>
      <p class="card-subtitle">Archived result artifacts stored on your account</p>
    </div>
  </div>

  <?php if (empty($files)): ?>
    <div class="empty-state">No saved file records yet. Export CSV or TXT reports directly from the Checker.</div>
  <?php else: ?>
    <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            <th>#</th>
            <th>File / ID</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($files as $i => $f): ?>
            <tr>
              <td class="mono muted"><?= $i + 1 ?></td>
              <td class="mono"><?= e($f['name'] ?? $f['id'] ?? 'Record') ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>
<?php
render_app_end($ctx);
