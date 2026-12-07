<?php
declare(strict_types=1);

$ctx = require_owner();

if (is_post()) {
    if (!verify_post_csrf()) {
        set_flash('Security token mismatch.', 'error');
        redirect('/branding');
    }
    $payload = [
        'appName'      => trim((string)($_POST['appName'] ?? 'WS CHECKER')),
        'poweredBy'    => trim((string)($_POST['poweredBy'] ?? '')),
        'support'      => trim((string)($_POST['support'] ?? '')),
        'customDomain' => trim((string)($_POST['customDomain'] ?? '')),
        'footer'       => trim((string)($_POST['footer'] ?? '')),
        'primaryColor' => sanitize_hex_color((string)($_POST['primaryColor'] ?? '#16a34a')),
        'logoData'     => trim((string)($_POST['logoData'] ?? '')),
    ];
    $r = api_request('POST', '/api/admin/whitelabel', $payload, false, 8);
    set_flash($r['ok'] ? 'White-label branding updated across all pages.' : (string)($r['error'] ?: 'Branding update failed.'), $r['ok'] ? 'success' : 'error');
    redirect('/branding');
}

$wl = $ctx['brand'];

render_app_start('White-Label Branding', '/branding', $ctx);
?>
<div class="grid-2" style="align-items: start;">
  <div class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title">Brand Configuration</h2>
        <p class="card-subtitle">Customize application title, logo, footer, and accent color site-wide.</p>
      </div>
    </div>

    <form method="POST" action="/branding">
      <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
      <div class="form-row">
        <div class="form-group">
          <label class="form-label" for="b-app">App Name</label>
          <input class="input" id="b-app" name="appName" value="<?= e($wl['appName'] ?? '') ?>" required>
        </div>
        <div class="form-group">
          <label class="form-label" for="b-color">Primary Accent Color (Hex)</label>
          <input class="input mono" id="b-color" name="primaryColor" value="<?= e($wl['primaryColor'] ?? '#16a34a') ?>" placeholder="#16a34a">
        </div>
      </div>

      <div class="form-row">
        <div class="form-group">
          <label class="form-label" for="b-powered">Powered By Label</label>
          <input class="input" id="b-powered" name="poweredBy" value="<?= e($wl['poweredBy'] ?? '') ?>">
        </div>
        <div class="form-group">
          <label class="form-label" for="b-support">Support Contact / Username</label>
          <input class="input" id="b-support" name="support" value="<?= e($wl['support'] ?? '') ?>">
        </div>
      </div>

      <div class="form-row">
        <div class="form-group">
          <label class="form-label" for="b-domain">Custom Domain</label>
          <input class="input" id="b-domain" name="customDomain" value="<?= e($wl['customDomain'] ?? '') ?>" placeholder="https://example.com">
        </div>
        <div class="form-group">
          <label class="form-label" for="b-footer">Footer Notice</label>
          <input class="input" id="b-footer" name="footer" value="<?= e($wl['footer'] ?? '') ?>">
        </div>
      </div>

      <div class="form-group">
        <label class="form-label" for="b-logo-file">Upload Brand Logo (optional)</label>
        <input type="file" id="b-logo-file" class="input" accept="image/*" onchange="encodeBrandLogo(this.files[0])">
        <input type="hidden" id="b-logo-data" name="logoData" value="<?= e($wl['logoData'] ?? '') ?>">
      </div>

      <button type="submit" class="btn btn-primary btn-block">Save Branding</button>
    </form>
  </div>

  <div class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title">Live Logo &amp; Payload Preview</h2>
        <p class="card-subtitle">Rendered server-side on every PHP page</p>
      </div>
    </div>
    <div style="padding: 16px; border: 1px solid var(--border); border-radius: var(--radius-md); background: var(--surface-2); display: flex; align-items: center; gap: 14px; margin-bottom: 16px;">
      <img id="brand-preview-img" src="<?= e(brand_logo_src($wl)) ?>" alt="Brand Logo" width="48" height="48" style="border-radius: 8px; object-fit: cover;">
      <div>
        <div style="font-weight: 700; font-size: 16px;"><?= e($wl['appName'] ?? 'WS CHECKER') ?></div>
        <div class="small muted"><?= e($wl['poweredBy'] ?? '') ?></div>
      </div>
    </div>
    <pre class="code-block"><?= e(json_encode($wl, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)) ?></pre>
  </div>
</div>

<script>
function encodeBrandLogo(file) {
  if (!file) return;
  const reader = new FileReader();
  reader.onload = function (ev) {
    const val = String(ev.target?.result || '');
    const inp = document.getElementById('b-logo-data');
    const img = document.getElementById('brand-preview-img');
    if (inp) inp.value = val;
    if (img) img.src = val;
    window.toast('Logo ready — click Save Branding to apply', 'info');
  };
  reader.readAsDataURL(file);
}
</script>
<?php
render_app_end($ctx);
