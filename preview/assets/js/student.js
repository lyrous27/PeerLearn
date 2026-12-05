// Front end demo only. Replace these actions with PHP later.
const $ = s => document.querySelector(s);
const $$ = s => [...document.querySelectorAll(s)];
let timer;
function toast(text) {
  const t = $('.toast');
  t.textContent = text;
  t.classList.add('on');
  clearTimeout(timer);
  timer = setTimeout(() => t.classList.remove('on'), 3000);
}
$('.menu').onclick = () => $('.side').classList.toggle('open');
$$('[data-msg]').forEach(b => b.onclick = () => toast(b.dataset.msg));

// Dashboard memo (kept in this browser only)
if ($('#memo')) {
  try { $('#memo').value = localStorage.getItem('memo') || ''; } catch (e) {}
  $('#saveMemo').onclick = () => {
    try { localStorage.setItem('memo', $('#memo').value); toast('Memo saved in this browser.'); }
    catch (e) { toast('Could not save the memo.'); }
  };
}

// Available schedule
if ($('#sessions')) {
  const rows = $$('#sessions tbody tr');
  let chosen = rows[0];
  const update = () => {
    const d = chosen.dataset, rate = Number($('#budget').value) || 0;
    $('#sSub').textContent = $('[name=subject]:checked').value;
    $('#sDate').textContent = d.date;
    $('#sTime').textContent = d.time;
    $('#sDur').textContent = d.min + ' minutes';
    $('#sVen').textContent = d.venue;
    $('#sRate').textContent = 'RM ' + rate.toFixed(2);
    $('#sTotal').textContent = 'RM ' + (rate * d.min / 60).toFixed(2);
    rows.forEach(r => {
      const on = r === chosen, b = r.querySelector('button');
      r.classList.toggle('sel', on);
      b.textContent = on ? '✓ Selected' : 'Select';
      b.classList.toggle('ghost', !on);
    });
  };
  rows.forEach(r => r.querySelector('button').onclick = () => { chosen = r; update(); });
  $$('[name=subject]').forEach(i => i.onchange = update);
  $('#budget').oninput = update;
  $$('[data-f]').forEach(s => s.onchange = () => {
    rows.forEach(r => r.hidden = $$('[data-f]').some(f => f.selectedIndex > 0 && r.dataset[f.dataset.f] !== f.value));
    const visible = rows.filter(r => !r.hidden);
    $('#count').textContent = visible.length;
    if (chosen.hidden && visible.length) chosen = visible[0];
    $('#agree').disabled = !visible.length;
    if (!visible.length) $('#agree').checked = false;
    $('#request').disabled = !$('#agree').checked;
    update();
  });
  $('#agree').onchange = e => $('#request').disabled = !e.target.checked;
  $('#request').onclick = () => toast('Demo only: booking request not sent.');
  update();
}

// My bookings
if ($('#bookings')) {
  const rows = $$('#bookings tbody tr');
  let status = 'All';
  const pick = r => {
    const d = r.dataset;
    $('#dId').textContent = d.id;
    $('#dCourse').textContent = d.course;
    $('#dDate').textContent = d.date;
    $('#dTime').textContent = d.time;
    const tag = $('#dStatus');
    tag.textContent = d.status;
    tag.className = 'tag ' + { Confirmed: 'green', Pending: 'amber', Completed: 'blue', Cancelled: 'red' }[d.status];
    const done = { Pending: 2, Confirmed: 3, Completed: 4, Cancelled: 1 }[d.status];
    $$('#life span').forEach((s, i) => s.classList.toggle('done', i < done));
    $('#cancel').disabled = d.status === 'Completed' || d.status === 'Cancelled';
    rows.forEach(x => {
      const on = x === r, b = x.querySelector('button');
      x.classList.toggle('sel', on);
      b.textContent = on ? 'Viewing' : 'View details';
      b.classList.toggle('ghost', !on);
    });
  };
  const filter = () => {
    const q = $('#bSearch').value.toLowerCase(), sub = $('#bSub').value;
    rows.forEach(r => r.hidden = !(
      (status === 'All' || r.dataset.status === status) &&
      (sub === 'All subjects' || r.dataset.code === sub) &&
      (r.dataset.id + ' ' + r.dataset.course).toLowerCase().includes(q)));
  };
  rows.forEach(r => r.querySelector('button').onclick = () => pick(r));
  $$('[data-s]').forEach(b => b.onclick = () => {
    status = b.dataset.s;
    $$('[data-s]').forEach(x => x.classList.toggle('on', x === b));
    filter();
  });
  $('#bSearch').oninput = $('#bSub').onchange = filter;
  $('#cancel').onclick = () => toast('Demo only: cancellation request not sent.');
  pick(rows[0]);
}

// Attendance
$$('[data-tab]').forEach(b => b.onclick = () => {
  $$('[data-tab]').forEach(x => x.classList.toggle('on', x === b));
  $('#att').hidden = b.dataset.tab !== 'att';
  $('#mat').hidden = b.dataset.tab !== 'mat';
});
if ($('#in')) {
  $('#in').onclick = () => {
    $('#in').disabled = true;
    $('#out').disabled = false;
    $('#attStatus').textContent = 'Checked In';
    $$('#attSteps span')[1].classList.add('done');
  };
  $('#out').onclick = () => {
    $('#out').disabled = true;
    $('#attStatus').textContent = 'Waiting for tutor verification';
    $$('#attSteps span')[2].classList.add('done');
  };
}

// Feedback
if ($('#fb')) {
  const stars = n => {
    $('#rating').value = n;
    $('#score').textContent = n + '.0 / 5.0';
    $$('.stars button').forEach(b => b.classList.toggle('on', Number(b.dataset.v) <= n));
  };
  $$('.stars button').forEach(b => b.onclick = () => stars(Number(b.dataset.v)));
  $('#comment').oninput = e => $('#chars').textContent = e.target.value.length;
  $('#fb').onreset = () => { stars(4); $('#chars').textContent = 0; };
  $('#fb').onsubmit = e => { e.preventDefault(); toast('Demo only: feedback not sent.'); };
}

// Profile
if ($('#edit')) {
  $('#edit').onclick = () => {
    const editing = $('#edit').textContent === 'Edit Profile';
    $$('[data-edit]').forEach(i => i.readOnly = !editing);
    $('#edit').textContent = editing ? 'Done' : 'Edit Profile';
    if (!editing) toast('Demo only: changes are not saved.');
  };
}
