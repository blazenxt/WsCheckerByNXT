(function () {
  'use strict';

  function readCookie(name) {
    const m = document.cookie.match(new RegExp('(?:^|;\\s*)' + name + '=([^;]*)'));
    return m ? decodeURIComponent(m[1]) : '';
  }

  window.getCsrfToken = function () {
    return readCookie('csrf_token') ||
      (document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '');
  };

  window.escHtml = function (val) {
    return String(val ?? '').replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  };

  window.apiFetch = function (url, opts) {
    const options = Object.assign({}, opts || {});
    options.credentials = 'same-origin';
    options.headers = Object.assign({}, options.headers || {});
    const method = String(options.method || 'GET').toUpperCase();
    if (!['GET', 'HEAD', 'OPTIONS'].includes(method)) {
      const csrf = window.getCsrfToken();
      if (csrf) options.headers['X-CSRF-Token'] = csrf;
    }
    return window.fetch(url, options);
  };

  window.toast = function (msg, type) {
    const stack = document.getElementById('toast-stack');
    if (!stack) return;
    const item = document.createElement('div');
    item.className = 'toast toast-' + (type || 'info');
    item.textContent = String(msg || '');
    stack.appendChild(item);
    setTimeout(function () { item.remove(); }, 3500);
  };

  window.toggleTheme = function () {
    const cur = document.documentElement.getAttribute('data-theme') || 'dark';
    const next = cur === 'light' ? 'dark' : 'light';
    document.documentElement.setAttribute('data-theme', next);
    try { localStorage.setItem('ws_theme', next); } catch (e) {}
  };

  window.toggleSidebar = function (force) {
    const sb = document.getElementById('app-sidebar');
    const bd = document.getElementById('sidebar-backdrop');
    if (!sb || !bd) return;
    const open = typeof force === 'boolean' ? force : !sb.classList.contains('open');
    sb.classList.toggle('open', open);
    bd.classList.toggle('show', open);
  };

  window.copyText = function (text, okMsg) {
    if (!text) return window.toast('Nothing to copy', 'error');
    const done = function () { window.toast(okMsg || 'Copied to clipboard', 'success'); };
    if (navigator.clipboard && window.isSecureContext) {
      navigator.clipboard.writeText(text).then(done).catch(fallbackCopy);
    } else {
      fallbackCopy();
    }
    function fallbackCopy() {
      const ta = document.createElement('textarea');
      ta.value = text;
      ta.style.position = 'fixed';
      ta.style.opacity = '0';
      document.body.appendChild(ta);
      ta.select();
      try {
        document.execCommand('copy');
        done();
      } catch (e) {
        window.toast('Copy failed', 'error');
      }
      ta.remove();
    }
  };

  window.downloadFile = function (filename, mimeType, content) {
    const blob = new Blob(['\ufeff', content], { type: mimeType || 'text/plain;charset=utf-8' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = filename;
    document.body.appendChild(a);
    a.click();
    a.remove();
    URL.revokeObjectURL(url);
  };

  window.toggleNotifMenu = function () {
    const menu = document.getElementById('notif-menu');
    if (menu) menu.classList.toggle('hidden');
  };

  document.addEventListener('click', function (ev) {
    const wrap = ev.target.closest('.notif-wrap');
    const menu = document.getElementById('notif-menu');
    if (menu && !wrap) menu.classList.add('hidden');
  });

  window.clearNotifications = async function () {
    const isAdmin = document.body.getAttribute('data-admin') === '1';
    const uid = document.body.getAttribute('data-uid') || '';
    const url = isAdmin ? '/api/admin/notifs/clear' : '/api/notifications/clear';
    try {
      await window.apiFetch(url, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ adminUid: uid })
      });
      const badge = document.getElementById('notif-count');
      const box = document.getElementById('notif-items');
      if (badge) { badge.textContent = '0'; badge.classList.add('hidden'); }
      if (box) box.innerHTML = '<div class="notif-empty">No notifications yet.</div>';
    } catch (e) {}
  };

  async function refreshHeaderLiveState() {
    const statusText = document.getElementById('live-status-text');
    const pill = document.getElementById('live-status-pill');
    if (!statusText && !pill) return;
    try {
      const r = await fetch('/api/public-status');
      const d = await r.json();
      if (d && d.ok && statusText) {
        const n = Number(d.sessions || 0);
        const q = Number(d.queue || 0);
        statusText.textContent = n + ' ' + (n === 1 ? 'node' : 'nodes') + ' · ' + q + ' queue';
        const dot = pill?.querySelector('.status-dot');
        if (dot) {
          dot.classList.toggle('online', n > 0);
          dot.classList.toggle('warn', n === 0);
        }
      }
    } catch (e) {}

    const uid = document.body.getAttribute('data-uid');
    if (!uid) return;
    const isAdmin = document.body.getAttribute('data-admin') === '1';
    try {
      const url = isAdmin ? '/api/admin/notifs/' + encodeURIComponent(uid) : '/api/notifications';
      const nr = await window.apiFetch(url);
      const nd = await nr.json();
      if (nd && nd.ok && Array.isArray(nd.notifs)) {
        const badge = document.getElementById('notif-count');
        const box = document.getElementById('notif-items');
        if (badge) {
          badge.textContent = String(nd.notifs.length);
          badge.classList.toggle('hidden', nd.notifs.length === 0);
        }
        if (box) {
          box.innerHTML = nd.notifs.length
            ? nd.notifs.slice(0, 15).map(function (n) {
                return '<div class="notif-item"><div class="notif-msg">' + window.escHtml(n.text) + '</div><div class="notif-time">' + window.escHtml(n.time || '') + '</div></div>';
              }).join('')
            : '<div class="notif-empty">No notifications yet.</div>';
        }
      }
    } catch (e) {}
  }

  if (document.body.classList.contains('app-body')) {
    setInterval(refreshHeaderLiveState, 15000);
  }

  if ('serviceWorker' in navigator) {
    window.addEventListener('load', function () {
      navigator.serviceWorker.register('/sw.js').catch(function () {});
    });
  }
})();
