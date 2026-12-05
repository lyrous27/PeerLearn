const steps = document.querySelectorAll('.step');
const form = document.getElementById('register');
const back = document.getElementById('back');
const next = document.getElementById('next');
const msg = form.querySelector('.msg');
const pw1 = document.getElementById('pw1'), pw2 = document.getElementById('pw2');
let current = 0;

function show(n) {
  current = n;
  steps.forEach((s, i) => s.hidden = i !== n);
  document.querySelectorAll('.wizard li').forEach((li, i) => li.classList.toggle('on', i === n));
  document.getElementById('stepno').textContent = `STEP ${n + 1} OF 3`;
  back.textContent = n === 0 ? '← Return to Login' : '← Back';
  next.textContent = ['NEXT: ACADEMIC INFORMATION →', 'NEXT: DOCUMENT UPLOAD →', 'SUBMIT REGISTRATION'][n];
}
function check() {
  pw2.setCustomValidity(pw1.value === pw2.value ? '' : 'Passwords do not match');
  return [...steps[current].querySelectorAll('input, select')].every(el => el.reportValidity());
}
back.onclick = () => current === 0 ? location.href = 'login.html' : show(current - 1);
pw2.oninput = pw1.oninput = () => pw2.setCustomValidity('');
document.getElementById('showpw').onchange = e =>
  pw1.type = pw2.type = e.target.checked ? 'text' : 'password';
form.noValidate = true;
form.onsubmit = e => {
  e.preventDefault(); // Demo only: change this when the PHP backend is ready
  if (!check()) return;
  if (current < 2) return show(current + 1);
  msg.textContent = 'Demo only: nothing was sent or saved.';
};
show(0);
