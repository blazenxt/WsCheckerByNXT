// ============================================================
//   RICHXGUYY CHECKERS HUB | php/assets/tg.js
//   Telegram Handle, Bot, Channel & Invite Checker Frontend
// ============================================================

(function () {
  let tgResults = [];
  let tgFilter = 'all';

  function badgeClassForStatus(st) {
    if (st === 'registered' || st === 'valid_invite') return 'badge-success';
    if (st === 'available') return 'badge-info';
    if (st === 'phone_unsupported' || st === 'error') return 'badge-warning';
    return 'badge-danger';
  }

  function labelForStatus(st) {
    if (st === 'registered') return 'Registered';
    if (st === 'available') return 'Available';
    if (st === 'valid_invite') return 'Valid Invite';
    if (st === 'invalid_invite') return 'Invalid Invite';
    if (st === 'phone_unsupported') return 'MTProto Req.';
    if (st === 'error') return 'Error';
    return 'Invalid';
  }

  function renderSingleCard(r) {
    const box = document.getElementById('tg-single-result');
    if (!box) return;
    box.classList.remove('hidden');
    box.textContent = '';

    const wrap = document.createElement('div');
    wrap.className = 'tg-preview-card';

    const left = document.createElement('div');
    left.className = 'tg-preview-left';

    if (r.photo) {
      const img = document.createElement('img');
      img.src = r.photo;
      img.alt = r.title || r.target || 'Telegram';
      img.className = 'tg-avatar';
      left.appendChild(img);
    } else {
      const ph = document.createElement('div');
      ph.className = 'tg-avatar tg-avatar-fallback mono';
      const label = (r.title || r.handle || r.target || 'TG').replace(/^[@+]/, '');
      ph.textContent = label.slice(0, 2).toUpperCase();
      left.appendChild(ph);
    }

    const info = document.createElement('div');
    info.style.minWidth = '0';

    const topLine = document.createElement('div');
    topLine.style.display = 'flex';
    topLine.style.alignItems = 'center';
    topLine.style.gap = '8px';
    topLine.style.flexWrap = 'wrap';

    const titleEl = document.createElement('strong');
    titleEl.style.fontSize = '15px';
    titleEl.textContent = r.title || r.target || '';
    topLine.appendChild(titleEl);

    if (r.verified) {
      const vb = document.createElement('span');
      vb.className = 'badge badge-info';
      vb.textContent = 'Verified';
      topLine.appendChild(vb);
    }

    const stPill = document.createElement('span');
    stPill.className = 'badge ' + badgeClassForStatus(r.status);
    stPill.textContent = labelForStatus(r.status);
    topLine.appendChild(stPill);

    const typePill = document.createElement('span');
    typePill.className = 'badge';
    typePill.textContent = r.entityType || 'Unknown';
    topLine.appendChild(typePill);

    info.appendChild(topLine);

    const meta = document.createElement('div');
    meta.className = 'small muted';
    meta.style.marginTop = '4px';
    const metaParts = [r.target];
    if (r.extra && r.extra !== r.target) metaParts.push(r.extra);
    if (typeof r.latencyMs === 'number' && r.latencyMs > 0) metaParts.push(r.latencyMs + ' ms');
    meta.textContent = metaParts.filter(Boolean).join(' · ');
    info.appendChild(meta);

    if (r.description) {
      const desc = document.createElement('div');
      desc.className = 'small';
      desc.style.marginTop = '6px';
      desc.style.color = 'var(--text-muted)';
      desc.textContent = r.description;
      info.appendChild(desc);
    }

    left.appendChild(info);
    wrap.appendChild(left);

    if (r.url) {
      const act = document.createElement('a');
      act.href = r.url;
      act.target = '_blank';
      act.rel = 'noopener noreferrer';
      act.className = 'btn btn-secondary btn-sm';
      act.textContent = 'Open on t.me';
      wrap.appendChild(act);
    }

    box.appendChild(wrap);
  }

  window.runTgSingleCheck = async function (e) {
    if (e) e.preventDefault();
    const inp = document.getElementById('tg-single-input');
    const btn = document.getElementById('tg-single-btn');
    const target = (inp?.value || '').trim();
    if (!target) return window.toast('Enter a @username or t.me/ link first', 'error');
    if (btn) { btn.disabled = true; btn.textContent = 'Checking...'; }
    try {
      const r = await fetch('/api/tg/preview?target=' + encodeURIComponent(target));
      const d = await r.json();
      if (!d || !d.ok || !d.result) {
        return window.toast(d?.error || 'Lookup failed', 'error');
      }
      renderSingleCard(d.result);
    } catch (err) {
      window.toast('Network error checking handle', 'error');
    } finally {
      if (btn) { btn.disabled = false; btn.textContent = 'Check Target'; }
    }
  };

  function updateBatchStats() {
    const reg = tgResults.filter(r => r.status === 'registered' || r.status === 'valid_invite').length;
    const avail = tgResults.filter(r => r.status === 'available').length;
    const inv = tgResults.filter(r => !['registered', 'valid_invite', 'available'].includes(r.status)).length;
    const elT = document.getElementById('tg-stat-total');
    const elR = document.getElementById('tg-stat-reg');
    const elA = document.getElementById('tg-stat-avail');
    const elI = document.getElementById('tg-stat-inv');
    if (elT) elT.textContent = String(tgResults.length);
    if (elR) elR.textContent = String(reg);
    if (elA) elA.textContent = String(avail);
    if (elI) elI.textContent = String(inv);
  }

  window.setTgFilter = function (f, btn) {
    tgFilter = f;
    document.querySelectorAll('#tg-filter-tabs .hub-filter-pill').forEach(function (b) { b.classList.remove('active'); });
    if (btn) btn.classList.add('active');
    renderBatchTable();
  };

  function matchesFilter(r) {
    if (tgFilter === 'all') return true;
    if (tgFilter === 'registered') return r.status === 'registered' || r.status === 'valid_invite';
    if (tgFilter === 'available') return r.status === 'available';
    if (tgFilter === 'channels') return r.entityType === 'Channel' || r.entityType === 'Group' || r.entityType === 'Channel Invite' || r.entityType === 'Group Invite';
    if (tgFilter === 'bots') return r.entityType === 'Bot';
    if (tgFilter === 'invalid') return !['registered', 'valid_invite', 'available'].includes(r.status);
    return true;
  }

  function renderBatchTable() {
    const tbody = document.getElementById('tg-results-body');
    if (!tbody) return;
    tbody.textContent = '';
    const rows = tgResults.filter(matchesFilter);
    if (!rows.length) {
      const tr = document.createElement('tr');
      const td = document.createElement('td');
      td.colSpan = 5;
      td.className = 'muted small';
      td.style.textAlign = 'center';
      td.style.padding = '20px';
      td.textContent = tgResults.length ? 'No rows match this filter.' : 'Run a batch check to see live Telegram results.';
      tr.appendChild(td);
      tbody.appendChild(tr);
      return;
    }

    rows.forEach(function (r) {
      const tr = document.createElement('tr');

      const tdTgt = document.createElement('td');
      tdTgt.className = 'mono';
      if (r.url) {
        const a = document.createElement('a');
        a.href = r.url;
        a.target = '_blank';
        a.rel = 'noopener noreferrer';
        a.textContent = r.target || r.input;
        tdTgt.appendChild(a);
      } else {
        tdTgt.textContent = r.target || r.input;
      }
      tr.appendChild(tdTgt);

      const tdSt = document.createElement('td');
      const sb = document.createElement('span');
      sb.className = 'badge ' + badgeClassForStatus(r.status);
      sb.textContent = labelForStatus(r.status);
      tdSt.appendChild(sb);
      tr.appendChild(tdSt);

      const tdType = document.createElement('td');
      const tb = document.createElement('span');
      tb.className = 'badge';
      tb.textContent = r.entityType || '—';
      tdType.appendChild(tb);
      tr.appendChild(tdType);

      const tdInfo = document.createElement('td');
      tdInfo.className = 'small';
      const titleSpan = document.createElement('div');
      titleSpan.style.fontWeight = '600';
      titleSpan.textContent = r.title || (r.status === 'available' ? 'Unclaimed on t.me' : (r.description || '—'));
      tdInfo.appendChild(titleSpan);
      if (r.extra && r.extra !== r.target) {
        const ex = document.createElement('div');
        ex.className = 'muted';
        ex.style.fontSize = '11.5px';
        ex.textContent = r.extra;
        tdInfo.appendChild(ex);
      }
      tr.appendChild(tdInfo);

      const tdMs = document.createElement('td');
      tdMs.className = 'mono small muted num-col';
      tdMs.textContent = (r.latencyMs ? r.latencyMs + 'ms' : '—');
      tr.appendChild(tdMs);

      tbody.appendChild(tr);
    });
  }

  window.runTgBatch = async function () {
    const inp = document.getElementById('tg-batch-input');
    const btn = document.getElementById('tg-batch-btn');
    const raw = (inp?.value || '').trim();
    const list = raw.split(/[\r\n,;]+/).map(s => s.trim()).filter(Boolean);
    if (!list.length) return window.toast('Paste @usernames or t.me/ links first', 'error');

    if (btn) { btn.disabled = true; btn.textContent = 'Checking Batch...'; }
    try {
      const r = await window.apiFetch('/api/tg/batch', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ targets: list }),
      });
      const d = await r.json();
      if (!d || !d.ok) {
        return window.toast(d?.error || 'Batch check failed', 'error');
      }
      tgResults = Array.isArray(d.results) ? d.results : [];
      updateBatchStats();
      renderBatchTable();
      window.toast('Checked ' + tgResults.length + ' Telegram target(s)', 'success');
      if (typeof loadTgHistory === 'function') loadTgHistory();
    } catch (e) {
      window.toast('Network error running Telegram batch', 'error');
    } finally {
      if (btn) { btn.disabled = false; btn.textContent = 'Run Batch Check'; }
    }
  };

  window.loadTgSample = function () {
    const inp = document.getElementById('tg-batch-input');
    if (inp) inp.value = '@telegram\n@BotFather\n@durov\nhttps://t.me/unclaimed_sample_83910';
  };

  window.uploadTgFile = function (fileInput) {
    const file = fileInput?.files?.[0];
    if (!file) return;
    const reader = new FileReader();
    reader.onload = function () {
      const inp = document.getElementById('tg-batch-input');
      if (inp) inp.value = String(reader.result || '').trim();
      window.toast('Loaded targets from ' + file.name, 'info');
    };
    reader.readAsText(file);
  };

  window.copyTgAvailable = function () {
    const avail = tgResults.filter(r => r.status === 'available').map(r => r.target);
    if (!avail.length) return window.toast('No available handles found yet', 'error');
    window.copyText(avail.join('\n'));
  };

  window.exportTgCsv = function () {
    if (!tgResults.length) return window.toast('Nothing to export yet', 'error');
    const esc = s => '"' + String(s || '').replace(/"/g, '""') + '"';
    let csv = 'Target,Status,EntityType,Title,Extra,Description,URL\n';
    tgResults.forEach(function (r) {
      csv += [esc(r.target), esc(r.status), esc(r.entityType), esc(r.title), esc(r.extra), esc(r.description), esc(r.url)].join(',') + '\n';
    });
    window.downloadFile('TGChecker_' + Date.now() + '.csv', 'text/csv;charset=utf-8', csv);
  };

  async function loadTgHistory() {
    const box = document.getElementById('tg-history-list');
    if (!box) return;
    try {
      const r = await window.apiFetch('/api/tg/history');
      if (!r.ok) return;
      const d = await r.json();
      if (!d.ok || !Array.isArray(d.history) || !d.history.length) {
        box.innerHTML = '<div class="small muted">No Telegram batch runs recorded yet.</div>';
        return;
      }
      box.textContent = '';
      d.history.slice(0, 8).forEach(function (item) {
        const row = document.createElement('div');
        row.className = 'crm-kv-row';
        const left = document.createElement('div');
        left.innerHTML = '<strong class="mono">' + window.escHtml(item.id || '') + '</strong> <span class="small muted">' + Number(item.total || 0) + ' targets · ' + Number(item.registered || 0) + ' registered · ' + Number(item.available || 0) + ' available</span>';
        const right = document.createElement('span');
        right.className = 'small muted';
        right.textContent = window.formatLocalTime ? window.formatLocalTime(item.ts, 'short') : (item.ts || '');
        row.appendChild(left);
        row.appendChild(right);
        box.appendChild(row);
      });
    } catch (_) {}
  }

  renderBatchTable();
  if (document.getElementById('tg-history-list')) loadTgHistory();
})();
