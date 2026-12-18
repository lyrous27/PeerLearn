// assets/js/tutor.js
document.addEventListener("DOMContentLoaded", () => {
  //  mobile sidebar toggle
  const menuToggle = document.querySelector(
    ".menu, .menu-toggle, #menuToggle, .nav-toggle",
  );
  const sidebar = document.querySelector(".side, .sidebar, aside");
  if (menuToggle && sidebar) {
    menuToggle.addEventListener("click", () => {
      sidebar.classList.toggle("open");
    });
  }

  // close modal when clicking outside the modal card
  document.querySelectorAll(".modal").forEach((modal) => {
    modal.addEventListener("click", (e) => {
      if (e.target === modal) {
        modal.classList.remove("open");
        modal.style.display = "none";
        modal.hidden = true;
      }
    });
  });

  // Filter table rows dengan search input
  const searchInputs = document.querySelectorAll('input[type="search"]');
  searchInputs.forEach((input) => {
    input.addEventListener("input", () => {
      const q = input.value.trim().toLowerCase();
      const targetId = input.dataset.target;
      const tables = targetId
        ? [document.getElementById(targetId)].filter(Boolean)
        : input.closest("section, .card")
          ? [input.closest("section, .card").querySelector("table")].filter(
              Boolean,
            )
          : Array.from(document.querySelectorAll("main table"));

      tables.forEach((table) => {
        table.querySelectorAll("tbody tr").forEach((row) => {
          const text = (row.dataset.search || row.innerText).toLowerCase();
          row.style.display = text.includes(q) ? "" : "none";
        });
      });
    });
  });
});

//  Open / CLOSE modal helpers
function openModal(id) {
  const el = document.getElementById(id);
  if (!el) return;
  el.hidden = false;
  el.classList.add("open");
  el.style.display = "flex";
}

function closeModal(id) {
  const el = document.getElementById(id);
  if (!el) return;
  el.classList.remove("open");
  el.style.display = "none";
  el.hidden = true;
}

// Toast notification helper
function showToast(msg) {
  let toast = document.querySelector(".toast");
  if (!toast) {
    toast = document.createElement("div");
    toast.id = "toast";
    toast.className = "toast";
    toast.setAttribute("role", "status");
    document.body.appendChild(toast);
  }
  toast.textContent = msg;
  toast.classList.add("on", "show");
  setTimeout(() => toast.classList.remove("on", "show"), 2500);
}

function sendBookingAction(id, action, nextState, onSuccess) {
  const body = new URLSearchParams({
    ajax_action: action,
    booking_id: String(id)
  });

  const actionUrl = window.location.pathname.includes('/tutor/')
    ? 'bookings.php'
    : 'tutor/bookings.php';

  fetch(actionUrl, { method: 'POST', body })
    .then((res) => res.json())
    .then((data) => {
      if (!data.ok) throw new Error(data.error || 'Save failed');
      const item = bookings.find((b) => Number(b.id) === Number(id));
      if (item) Object.assign(item, nextState);
      if (typeof refreshAll === 'function') refreshAll();
      if (typeof onSuccess === 'function') onSuccess();
    })
    .catch((err) => alert(err.message));
}

function confirmBooking(id) {
  sendBookingAction(id, 'confirm', {
    st: 'CONFIRMED',
    grp: 'Confirmed',
    label: 'Confirmed',
    color: 'green'
  });
}

function declineBooking(id) {
  if (!confirm('Reject this booking? The slot will be released.')) return; 
  sendBookingAction(id, 'reject', {
    st: 'CANCELLED',
    grp: 'Cancelled',
    label: 'Cancelled',
    color: 'red'
  });
}