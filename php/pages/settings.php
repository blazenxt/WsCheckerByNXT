<?php
declare(strict_types=1);

$ctx = require_login();
$user = $ctx['user'];

if (is_post()) {
    if (!verify_post_csrf()) {
        set_flash('Security token mismatch.', 'error');
        redirect('/settings');
    }
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'set_lang') {
        $lang = (string)($_POST['lang'] ?? 'en');
        $r = api_request('POST', '/api/user/language', ['lang' => $lang], false, 6);
        set_flash($r['ok'] ? 'Language preference updated.' : 'Could not update language.', $r['ok'] ? 'success' : 'error');
        redirect('/settings');
    }

    if ($action === 'change_password') {
        $cur = (string)($_POST['currentPassword'] ?? '');
        $new = (string)($_POST['newPassword'] ?? '');
        if (strlen($new) < 6) {
            set_flash('New password must be at least 6 characters.', 'error');
            redirect('/settings');
        }
        $r = api_request('POST', '/api/user/change-password', [
            'currentPassword' => $cur,
            'newPassword' => $new,
        ], false, 8);
        set_flash($r['ok'] ? 'Password changed successfully.' : (string)($r['error'] ?: 'Incorrect current password.'), $r['ok'] ? 'success' : 'error');
        redirect('/settings');
    }

    if ($action === 'logout_all') {
        api_request('POST', '/api/security/logout-all', [], true, 6);
        clear_auth_cookies();
        set_flash('All active device sessions have been revoked.', 'success');
        redirect('/login');
    }
}

$sessRes = api_request('GET', '/api/security/sessions', null, false, 4);
$devices = $sessRes['data']['sessions'] ?? [];
$curLang = (string)($user['lang'] ?? 'en');

render_app_start('Account Settings', '/settings', $ctx);
?>
<div class="grid-2" style="align-items: start;">
  <div class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title">Appearance &amp; Language</h2>
        <p class="card-subtitle">Customize your workspace look and regional preference.</p>
      </div>
    </div>

    <div class="form-group">
      <label class="form-label">Color Theme</label>
      <div class="inline-form">
        <button type="button" class="btn btn-secondary btn-sm" onclick="document.documentElement.setAttribute('data-theme','dark');localStorage.setItem('ws_theme','dark');toast('Studio Dark activated','success')">Studio Dark</button>
        <button type="button" class="btn btn-secondary btn-sm" onclick="document.documentElement.setAttribute('data-theme','light');localStorage.setItem('ws_theme','light');toast('Studio Light activated','success')">Studio Light</button>
      </div>
    </div>

    <form method="POST" action="/settings" style="border-top: 1px solid var(--border); padding-top: 14px;">
      <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action" value="set_lang">
      <div class="form-group">
        <label class="form-label" for="lang-select">Preferred Language</label>
        <select name="lang" id="lang-select" class="select">
          <option value="en" <?= $curLang === 'en' ? 'selected' : '' ?>>English (EN)</option>
          <option value="hi" <?= $curLang === 'hi' ? 'selected' : '' ?>>Hindi (HI)</option>
          <option value="ar" <?= $curLang === 'ar' ? 'selected' : '' ?>>Arabic (AR)</option>
        </select>
      </div>
      <button type="submit" class="btn btn-primary btn-sm">Save Language</button>
    </form>
  </div>

  <div class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title">Change Password</h2>
        <p class="card-subtitle">Update your scrypt-hashed sign-in password.</p>
      </div>
    </div>

    <form method="POST" action="/settings">
      <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action" value="change_password">
      <div class="form-group">
        <label class="form-label" for="cur-pass">Current Password</label>
        <input class="input" id="cur-pass" name="currentPassword" type="password" autocomplete="current-password" required>
      </div>
      <div class="form-group">
        <label class="form-label" for="new-pass">New Password (min 6 characters)</label>
        <input class="input" id="new-pass" name="newPassword" type="password" autocomplete="new-password" required>
      </div>
      <button type="submit" class="btn btn-primary btn-block">Update Password</button>
    </form>
  </div>
</div>

<div class="card">
  <div class="card-header">
    <div>
      <h2 class="card-title">Active Signed-In Sessions (<?= count($devices) ?>)</h2>
      <p class="card-subtitle">Devices holding valid authentication tokens for your account</p>
    </div>
    <form method="POST" action="/settings" style="margin: 0;" onsubmit="return confirm('Sign out of every browser and device immediately?');">
      <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action" value="logout_all">
      <button type="submit" class="btn btn-danger btn-sm">Log Out All Devices</button>
    </form>
  </div>

  <?php if (empty($devices)): ?>
    <div class="empty-state">No tracked device sessions.</div>
  <?php else: ?>
    <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            <th>Session</th>
            <th>IP Address</th>
            <th>Last Login</th>
            <th>User Agent</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($devices as $dev): ?>
            <tr>
              <td>
                <span class="badge <?= !empty($dev['current']) ? 'badge-success' : '' ?>">
                  <?= !empty($dev['current']) ? 'Current Device' : 'Other Session' ?>
                </span>
              </td>
              <td class="mono small"><?= e($dev['ip'] ?? '—') ?></td>
              <td class="small"><?= e(fmt_iso_short($dev['lastLogin'] ?? null)) ?></td>
              <td class="small muted"><?= e(mb_strimwidth((string)($dev['ua'] ?? ''), 0, 75, '...')) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>
<?php
render_app_end($ctx);
