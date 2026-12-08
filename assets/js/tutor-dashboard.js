// PeerLearn tutor pages: shared helpers + one small module per page (body[data-page]).
// Data comes from the PHP pages (JSON blocks / data-* attributes); everything is written with
// textContent so names typed by users can never inject HTML.
const $ = (s, r = document) => r.querySelector(s);
const $$ = (s, r = document) => [...r.querySelectorAll(s)];
const page = document.body.dataset.page;
let timer;

function toast(text) {
  const t = $('#toast');
  if (!t) return;
  t.textContent = text;
  t.classList.add('on');
  clearTimeout(timer);
  timer = setTimeout(() => t.classList.remove('on'), 3500);
}
function setText(id, v) { const el = typeof id === 'string' ? $('#' + id) : id; if (el) el.textContent = v; }
function json(id) { try { return JSON.parse($('#' + id).textContent); } catch (e) { return []; } }

// ---------- shared behaviour ----------
const flash = $('#flash');
if (flash) toast(flash.textContent.trim());
const menu = $('.menu');
if (menu) menu.onclick = () => $('.side').classList.toggle('open');
$$('[data-msg]').forEach(a => a.addEventListener('click', e => { e.preventDefault(); toast(a.dataset.msg); }));

// confirm popups on any button/link that has data-confirm
document.addEventListener('click', e => {
  const b = e.target.closest('[data-confirm]');
  if (b && !confirm(b.dataset.confirm)) e.preventDefault();
}, true);

// modals
function openModal(id) { const m = $('#' + id); if (m) m.hidden = false; }
function closeModals() { $$('.modal').forEach(m => m.hidden = true); }
document.addEventListener('click', e => {
  const o = e.target.closest('[data-open]');
  if (o) openModal(o.dataset.open);
  if (e.target.closest('[data-close]') || e.target.classList.contains('modal')) closeModals();
});
document.addEventListener('keydown', e => { if (e.key === 'Escape') closeModals(); });

// client-side list with filtering, sorting and pages
function makeList(o) {
  let cur = 1;
  const render = () => {
    const list = o.filter();
    const pages = Math.max(1, Math.ceil(list.length / o.size));
    cur = Math.min(cur, pages);
    o.rows.forEach(r => r.classList.add('gone'));
    const slice = list.slice((cur - 1) * o.size, cur * o.size);
    slice.forEach(r => { r.classList.remove('gone'); r.parentNode.appendChild(r); });
    if (o.empty) { o.empty.classList.toggle('gone', list.length > 0); o.empty.parentNode.appendChild(o.empty); }
    if (o.onCount) o.onCount(list.length, slice.length);
    if (o.pager) {
      const p = o.pager; p.textContent = '';
      const info = document.createElement('span');
      const from = list.length ? (cur - 1) * o.size + 1 : 0;
      info.textContent = `Showing ${from}–${from + slice.length - (list.length ? 1 : 0)} of ${list.length}`;
      const box = document.createElement('div'); box.className = 'pages';
      const mk = (label, n, on, dis) => {
        const b = document.createElement('button'); b.type = 'button'; b.textContent = label;
        if (on) b.className = 'on'; b.disabled = !!dis; b.onclick = () => { cur = n; render(); }; box.appendChild(b);
      };
      mk('‹', cur - 1, false, cur === 1);
      for (let i = 1; i <= pages; i++) mk(String(i), i, i === cur, false);
      mk('›', cur + 1, false, cur === pages);
      p.append(info, box);
    }
    return list;
  };
  return { render, reset() { cur = 1; return render(); } };
}
const norm = s => (s || '').toLowerCase().trim();

// header search box
const gs = $('#globalSearch');
if (gs) gs.addEventListener('input', () => {
  const q = norm(gs.value);
  if (window.onGlobalSearch) return window.onGlobalSearch(gs.value);
  $$('table[data-searchable] tbody tr[data-search]').forEach(r => r.classList.toggle('gone', q && !r.dataset.search.includes(q)));
});

// ---------- bookings ----------
if (page === 'bookings') {
  const data = json('bk-data'), byId = Object.fromEntries(data.map(d => [d.id, d]));
  const rows = $$('#bkTable tbody tr[data-id]');
  let tab = new URLSearchParams(location.search).get('tab') || 'All', q = '';
  const list = makeList({
    rows, size: 8, pager: $('#bkPager'), empty: $('#bkEmpty'),
    onCount: n => { setText('bkShown', n + ' shown'); setText('bkCount', n + ' booking records'); },
    filter() {
      const sub = $('#bkSubject').value, dir = $('#bkSort').value === 'old' ? 1 : -1;
      return rows.filter(r => (tab === 'All' || r.dataset.grp === tab) && (!sub || r.dataset.subject === sub) && (!q || r.dataset.search.includes(q)))
        .sort((a, b) => dir * (a.dataset.ts - b.dataset.ts));
    }
  });
  $$('#bkTabs button').forEach(b => {
    b.classList.toggle('on', b.dataset.tab === tab);
    b.onclick = () => { tab = b.dataset.tab; $$('#bkTabs button').forEach(x => x.classList.toggle('on', x === b)); list.reset(); };
  });
  $('#bkSubject').onchange = $('#bkSort').onchange = () => list.reset();
  window.onGlobalSearch = v => { q = norm(v); list.reset(); };

  const stages = { PENDING: ['g', 'a', ''], CONFIRMED: ['g', 'g', 'a'], COMPLETED: ['g', 'g', 'g'], CANCEL_REQUESTED: ['g', 'r', ''], DECLINED: ['g', 'r', 'r'], CANCELLED: ['g', 'r', 'r'] };
  const panel = $('#bkPanel');
  const closePanel = () => { panel.hidden = true; rows.forEach(r => r.classList.remove('sel')); };
  const open = id => {
    const d = byId[id]; if (!d) return;
    setText('pCode', d.code); setText('pIni', d.ini); setText('pName', d.name);
    setText('pSub2', [d.matric, d.faculty].filter(Boolean).join(' · '));
    setText('pSubj', d.scode + ' · ' + d.sname); setText('pWhen', d.date + ' · ' + d.time); setText('pVenue', d.venue);
    setText('pRate', 'RM ' + d.rate.toFixed(2) + ' / hour'); setText('pDur', d.min + ' minutes'); setText('pTotal', 'RM ' + d.total.toFixed(2));
    setText('pStage', d.label); setText('pNotes', d.notes || 'No notes from the student.');
    $$('.stage i').forEach((el, i) => el.className = (stages[d.st] || ['g', '', ''])[i]);
    $('#pId').value = d.id;
    const pend = d.st === 'PENDING';
    $('#pAccept').hidden = $('#pDecline').hidden = !pend;
    $('#pResched').hidden = !(pend || d.st === 'CONFIRMED');
    rows.forEach(r => r.classList.toggle('sel', +r.dataset.id === id));
    panel.hidden = false;
  };
  $$('[data-view]').forEach(b => b.onclick = () => open(+b.dataset.view));
  $('#pClose').onclick = $('#pClose2').onclick = closePanel;
  $('#pResched').addEventListener('click', () => {
    const d = byId[$('#pId').value]; $('#rId').value = d.id;
    let n = 0;
    $$('#rSlot option[data-subject]').forEach(o => { const ok = +o.dataset.subject === d.subject_id; o.hidden = o.disabled = !ok; if (ok) n++; });
    $('#rSlot').value = ''; $('#rNone').hidden = n > 0; $('#rGo').disabled = n === 0;
  });
  const want = +(new URLSearchParams(location.search).get('id') || 0);
  if (want) { tab = 'All'; open(want); }
  list.render();
}

// ---------- schedule ----------
if (page === 'schedule') {
  const rows = $$('#schTable tbody tr[data-status]');
  let q = '';
  const list = makeList({
    rows, size: 1000, empty: $('#schEmpty'),
    onCount: n => setText('schCount', n + ' slots'),
    filter() {
      const st = $('#fStatus').value, sub = $('#fSubject').value;
      return rows.filter(r => (!st || r.dataset.status === st) && (!sub || r.dataset.subject === sub) && (!q || r.dataset.search.includes(q)));
    }
  });
  $('#fStatus').onchange = $('#fSubject').onchange = () => list.render();
  $('#fReset').onclick = () => { $('#fStatus').value = ''; $('#fSubject').value = ''; q = ''; if (gs) gs.value = ''; list.render(); };
  window.onGlobalSearch = v => { q = norm(v); list.render(); };
  $$('[data-edit]').forEach(b => b.onclick = () => {
    const d = b.dataset;
    $('#eId').value = d.id; $('#eDate').value = d.date; $('#eStart').value = d.start; $('#eEnd').value = d.end; $('#eVenue').value = d.venue;
    setText('eTitle', d.title); openModal('editModal');
  });
  list.render();
}

// ---------- attendance ----------
if (page === 'attendance') {
  const data = json('att-data'), byId = Object.fromEntries(data.map(d => [d.id, d]));
  const rows = $$('#attTable tbody tr[data-id]');
  let q = '', shown = [];
  const list = makeList({
    rows, size: 5, pager: $('#attPager'), empty: $('#attEmpty'),
    onCount: n => setText('attShown', n + ' records'),
    filter() {
      const sub = $('#aSubject').value, dt = $('#aDate').value, st = $('#aStatus').value;
      shown = rows.filter(r => (!sub || r.dataset.subject === sub) && (!dt || r.dataset.iso === dt) && (!st || r.dataset.status === st) && (!q || r.dataset.search.includes(q)));
      return shown;
    }
  });
  ['aSubject', 'aDate', 'aStatus'].forEach(id => $('#' + id).onchange = () => list.reset());
  $('#pageSearch').oninput = e => { q = norm(e.target.value); list.reset(); };
  window.onGlobalSearch = v => { $('#pageSearch').value = v; q = norm(v); list.reset(); };
  $('#aReset').onclick = () => { ['aSubject', 'aDate', 'aStatus', 'pageSearch'].forEach(id => $('#' + id).value = ''); q = ''; if (gs) gs.value = ''; list.reset(); };

  const panel = $('#attPanel');
  const step = (done, title, sub) => {
    const li = document.createElement('li'); li.className = done ? 'done' : 'wait';
    const i = document.createElement('i'); i.textContent = done ? '✓' : '◷';
    const d = document.createElement('div'), b = document.createElement('b'), s = document.createElement('small');
    b.textContent = title; s.textContent = sub; d.append(b, s); li.append(i, d); return li;
  };
  const open = id => {
    const d = byId[id]; if (!d) return;
    setText('aIni', d.ini); setText('aName', d.name); setText('aSub2', [d.matric, d.faculty].filter(Boolean).join(' · '));
    setText('aSubj', d.scode + ' · ' + d.sname); setText('aWhen', d.date); setText('aTime', d.time); setText('aVenue', d.venue); setText('aCode', d.code);
    setText('aTag', d.label); $('#aTag').className = 'tag ' + d.color; $('#aId').value = d.id;
    const tl = $('#aTl'); tl.textContent = '';
    tl.append(step(true, 'Session record created', d.created || 'Booking record'),
      step(!!d.in, 'Student check-in', d.in || 'Awaiting student check-in'),
      step(!!d.out, 'Student check-out', d.out || 'Check-out log is pending'),
      step(d.tutor !== 'Pending review', 'Tutor attendance confirmation', d.tutor === 'Pending review' ? 'Awaiting confirmation by tutor' : d.tutor));
    const ok = d.can && d.ended;
    $('#aComplete').disabled = $('#aAbsent').disabled = !ok;
    $('#aFlag').textContent = d.flagged ? 'Remove Flag' : '⚑ Flag Attendance Issue';
    setText('aNote', !d.can ? 'Attendance for this session is already recorded.' : (!d.ended ? 'Verification opens after the session ends.' : 'Verification actions are recorded under your account.'));
    rows.forEach(r => r.classList.toggle('sel', +r.dataset.id === id));
    $$('[data-view]').forEach(b => b.textContent = +b.dataset.view === id ? 'Viewing Data' : 'View Details');
    panel.hidden = false;
  };
  $$('[data-view]').forEach(b => b.onclick = () => open(+b.dataset.view));

  $('#expCsv').onclick = () => {
    list.render();
    const head = ['Student', 'Matric', 'Subject', 'Date', 'Time', 'Status', 'Check-in', 'Check-out', 'Tutor attendance'];
    const esc = v => '"' + String(v ?? '').replace(/"/g, '""') + '"';
    const lines = [head.map(esc).join(',')].concat(shown.map(r => { const d = byId[r.dataset.id];
      return [d.name, d.matric, d.scode + ' ' + d.sname, d.date, d.time, d.label, d.in, d.out, d.tutor].map(esc).join(','); }));
    const a = document.createElement('a');
    a.href = URL.createObjectURL(new Blob(['﻿' + lines.join('\n')], { type: 'text/csv;charset=utf-8' }));
    a.download = 'attendance-log.csv'; a.click(); URL.revokeObjectURL(a.href);
    toast('Attendance log exported (' + shown.length + ' records).');
  };
  list.render();
}

// ---------- materials ----------
if (page === 'materials') {
  const data = json('mat-data'), byId = Object.fromEntries(data.map(d => [d.id, d]));
  $$('#matTabs button').forEach(b => b.onclick = () => {
    $$('#matTabs button').forEach(x => x.classList.toggle('on', x === b));
    $('#tabMine').hidden = b.dataset.tab !== 'mine'; $('#tabRecv').hidden = b.dataset.tab !== 'recv';
  });
  const rows = $$('#matTable tbody tr[data-id]');
  let q = '';
  const list = makeList({
    rows, size: 5, pager: $('#matPager'), empty: $('#matEmpty'),
    filter() {
      const sub = $('#mSubject').value, dir = $('#mSort').value === 'old' ? 1 : -1;
      return rows.filter(r => (!sub || r.dataset.subject === sub) && (!q || r.dataset.search.includes(q))).sort((a, b) => dir * (a.dataset.ts - b.dataset.ts));
    }
  });
  $('#mSubject').onchange = $('#mSort').onchange = () => list.reset();
  $('#pageSearch').oninput = e => { q = norm(e.target.value); list.reset(); };
  window.onGlobalSearch = v => { $('#pageSearch').value = v; q = norm(v); list.reset(); };

  // upload form: enable button only when title + file are present, support drag & drop
  const f = $('#upFile'), form = $('#upForm'), btn = $('#upBtn');
  const check = () => { btn.disabled = !(form.elements.title.value.trim() && f.files.length); setText('upName', f.files.length ? f.files[0].name : ''); };
  btn.disabled = true;
  f.onchange = check; form.elements.title.oninput = check;
  $('#upClear').onclick = () => setTimeout(check, 0);
  const dz = $('.dropzone');
  ['dragover', 'dragenter'].forEach(ev => dz.addEventListener(ev, e => { e.preventDefault(); dz.classList.add('drag'); }));
  ['dragleave', 'drop'].forEach(ev => dz.addEventListener(ev, e => { e.preventDefault(); dz.classList.remove('drag'); }));
  dz.addEventListener('drop', e => { if (e.dataTransfer.files.length) { f.files = e.dataTransfer.files; check(); } });

  // edit panel
  const panel = $('#matPanel');
  const open = id => {
    const d = byId[id]; if (!d) return;
    $('#mId').value = d.id; $('#mAction').value = 'update'; $('#mTitle').value = d.title; $('#mDesc').value = d.desc; $('#mSubj').value = d.subject_id;
    setText('mFile', d.file); setText('mMeta', d.type + ' · ' + d.size + ' · Uploaded ' + d.date); $('#mNew').value = ''; setText('mNewName', '');
    rows.forEach(r => r.classList.toggle('sel', +r.dataset.id === id));
    $$('#matTable [data-view]').forEach(b => b.textContent = +b.dataset.view === id ? 'Editing' : 'Edit Material');
    panel.hidden = false;
  };
  $$('#matTable [data-view]').forEach(b => b.onclick = () => open(+b.dataset.view));
  const close = () => { panel.hidden = true; rows.forEach(r => r.classList.remove('sel')); $$('#matTable [data-view]').forEach(b => b.textContent = 'Edit Material'); };
  $('#mClose').onclick = $('#mCancel').onclick = close;
  $('#mReplace').onclick = () => $('#mNew').click();
  $('#mNew').onchange = e => setText('mNewName', e.target.files.length ? 'New file: ' + e.target.files[0].name : '');
  $('#mRemove').onclick = () => {
    if (confirm('Remove this material and its file? Students will no longer see it.')) { $('#mAction').value = 'delete'; $('#mForm').submit(); }
  };
  list.render();
}

// ---------- profile ----------
if (page === 'profile') {
  const pin = $('#photoIn');
  if (pin) pin.onchange = () => {
    const f = pin.files[0]; if (!f) return;
    const box = $('#photoBox'); box.textContent = '';
    const img = document.createElement('img'); img.alt = 'Profile photo preview'; img.src = URL.createObjectURL(f); box.appendChild(img);
  };
  const upd = () => setText('subjCount', $$('input[name="subjects[]"]:checked').length + ' active offerings');
  $$('input[name="subjects[]"]').forEach(c => c.onchange = () => { c.closest('.subj-card').classList.toggle('on', c.checked); upd(); });
}
