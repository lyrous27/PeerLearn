// Show / hide password
const eye = document.querySelector('.eye');
if (eye) {
  eye.addEventListener('click', () => {
    const p = document.getElementById('pass');
    p.type = p.type === 'password' ? 'text' : 'password';
  });
}

// Demo only: remove this part when the PHP backend is ready
document.querySelectorAll('form').forEach(f => {
  f.addEventListener('submit', e => {
    e.preventDefault();
    f.querySelector('.msg').textContent = 'Demo only: the form works, but nothing was sent.';
    f.reset();
  });
});
