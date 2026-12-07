<?php
declare(strict_types=1);

$ctx = require_login();

if (is_post()) {
    if (!verify_post_csrf()) {
        set_flash('Security token mismatch.', 'error');
        redirect('/templates');
    }
    $name = trim((string)($_POST['name'] ?? ''));
    $speed = trim((string)($_POST['speed'] ?? 'balanced'));
    $deep = !empty($_POST['deepScan']);
    $r = api_request('POST', '/api/templates', [
        'name' => $name !== '' ? $name : 'Template',
        'speed' => $speed,
        'deepScan' => $deep,
    ], false, 6);
    set_flash($r['ok'] ? 'Template saved.' : (string)($r['error'] ?: 'Failed to save template.'), $r['ok'] ? 'success' : 'error');
    redirect('/templates');
}

$res = api_request('GET', '/api/templates', null, false, 4);
$templates = $res['data']['templates'] ?? [];
$speedLabels = ['safe' => 'Safe', 'balanced' => 'Balanced', 'fast' => 'Fast', 'beast' => 'Max'];

render_app_start('Scan Templates', '/templates', $ctx);
?>
<div class="grid-2" style="align-items: start;">
  <div class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title">Create Scan Template</h2>
        <p class="card-subtitle">Save preferred speed and bio/profile deep-scan settings.</p>
      </div>
    </div>

    <form method="POST" action="/templates">
      <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
      <div class="form-group">
        <label class="form-label" for="tpl-name">Template Name</label>
        <input class="input" id="tpl-name" name="name" type="text" placeholder="e.g. Fast Business Sweep" required>
      </div>
      <div class="form-group">
        <label class="form-label" for="tpl-speed">Scan Speed Profile</label>
        <select class="select" id="tpl-speed" name="speed">
          <option value="safe">Safe (Lowest Ban Risk)</option>
          <option value="balanced" selected>Balanced</option>
          <option value="fast">Fast</option>
          <option value="beast">Max</option>
        </select>
      </div>
      <div class="form-group">
        <label class="check-label">
          <input type="checkbox" name="deepScan" value="1" checked>
          <span>Include Business Profile, Bio &amp; Profile Picture Lookup</span>
        </label>
      </div>
      <button type="submit" class="btn btn-primary btn-block">Save Template</button>
    </form>
  </div>

  <div class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title">Saved Templates (<?= count($templates) ?>)</h2>
        <p class="card-subtitle">Apply directly in the Checker workspace</p>
      </div>
    </div>

    <?php if (empty($templates)): ?>
      <div class="empty-state">No saved templates yet.</div>
    <?php else: ?>
      <div class="table-wrap">
        <table class="data-table">
          <thead>
            <tr>
              <th>Name</th>
              <th>Speed</th>
              <th>Deep Scan</th>
              <th class="num-col">Use</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($templates as $t):
              $sp = (string)($t['speed'] ?? 'balanced');
              $deep = !empty($t['deepScan']);
            ?>
              <tr>
                <td><strong><?= e($t['name'] ?? 'Template') ?></strong></td>
                <td><span class="badge"><?= e($speedLabels[$sp] ?? $sp) ?></span></td>
                <td><span class="badge <?= $deep ? 'badge-success' : '' ?>"><?= $deep ? 'Enabled' : 'Off' ?></span></td>
                <td class="num-col">
                  <a href="/checker?speed=<?= e(rawurlencode($sp)) ?>&deep=<?= $deep ? '1' : '0' ?>" class="btn btn-primary btn-sm">Launch Checker</a>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</div>
<?php
render_app_end($ctx);
