// Show and hide password
const eye = document.querySelector('.eye');
if (eye) {
  eye.addEventListener('click', () => {
    const p = document.getElementById('pass');
    p.type = p.type === 'password' ? 'text' : 'password';
  });
}

