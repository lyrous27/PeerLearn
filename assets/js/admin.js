const $ = (s) => document.querySelector(s);
const $$ = (s) => [...document.querySelectorAll(s)];
let toastTimer;

function showToast(msg) {
  let t = $("#toast");
  if (!t) {
    t = document.createElement("div");
    t.id = "toast";
    t.className = "toast";
    document.body.appendChild(t);
  }
  t.textContent = msg;
  t.classList.add("on");
  clearTimeout(toastTimer);
  toastTimer = setTimeout(() => t.classList.remove("on"), 2800);
}

// (Dashboard, Users, Reports)
const defaultMetrics = {
  users: 0,
  students: 0,
  tutors: 0,
  admins: 0,
  bookings: 0,
};

function getMetrics() {
  let base = { ...defaultMetrics };

  try {
    const saved = JSON.parse(localStorage.getItem("pl_admin_metrics") || "{}");
    base = Object.assign({}, base, saved);
  } catch (e) {}

  const dbMetrics = window.DB_USER_METRICS || window.DB_USER_MATRICS;
  if (dbMetrics) {
    if (dbMetrics.users !== undefined) base.users = Number(dbMetrics.users);
    if (dbMetrics.students !== undefined) base.students = Number(dbMetrics.students);
    if (dbMetrics.tutors !== undefined) base.tutors = Number(dbMetrics.tutors);
    if (dbMetrics.admins !== undefined) base.admins = Number(dbMetrics.admins);
    if (dbMetrics.bookings !== undefined) base.bookings = Number(dbMetrics.bookings);
  }
  return base;
}

function saveMetrics(m) {
  try {
    localStorage.setItem("pl_admin_metrics", JSON.stringify(m));
  } catch (e) {}
}

function renderMetrics() {
  const m = getMetrics();
  const fmt = (n) => String(Math.max(0, Number(n) || 0)).padStart(2, "0");

  $$(".stat").forEach((card) => {
    const label = (card.querySelector("small")?.innerText || "").toLowerCase();
    const valEl = card.querySelector("strong");
    if (!valEl) return;

    if (label.includes("total users")) valEl.textContent = String(m.users);
    else if (label.includes("total students")) valEl.textContent = String(m.students);
    else if (label.includes("peer tutor")) valEl.textContent = fmt(m.tutors);
    else if (label.includes("administrator")) valEl.textContent = fmt(m.admins);
    else if (label.includes("total bookings") && !$("#reportStartDate")) {
      valEl.textContent = String(m.bookings);
    }
  });

  if ($("#usersTable")) {
    const badge = $(".card-h .tag.blue");
    if (badge) badge.textContent = `${m.users} registered users`;
  }
}

function openViewModal(title, rows) {
  let modal = $("#viewDetailModal");
  if (!modal) {
    modal = document.createElement("div");
    modal.id = "viewDetailModal";
    modal.className = "modal";
    modal.innerHTML = `
      <div class="modal-card">
        <div class="card-h">
          <h2 id="viewModalTitle">Details</h2>
          <button type="button" class="btn ghost" onclick="document.getElementById('viewDetailModal').classList.remove('open')">✕</button>
        </div>
        <ul class="list" id="viewModalBody"></ul>
        <div class="actions">
          <button type="button" class="btn" onclick="document.getElementById('viewDetailModal').classList.remove('open')">Close</button>
        </div>
      </div>`;
    document.body.appendChild(modal);
  }
  $("#viewModalTitle").textContent = title;
  $("#viewModalBody").innerHTML = rows
    .map(([label, val]) => `<li><small>${label}</small><b>${val}</b></li>`)
    .join("");
  modal.classList.add("open");
}

if ($(".menu") && $(".side")) {
  $(".menu").onclick = () => $(".side").classList.toggle("open");
}

const topSearch = $('.top input[type="search"]');
if (topSearch) {
  topSearch.oninput = (e) => {
    const q = e.target.value.toLowerCase();
    $$("main table tbody tr").forEach((tr) => {
      if (!tr.classList.contains("sel")) {
        tr.style.display = tr.innerText.toLowerCase().includes(q) ? "" : "none";
      }
    });
  };
}

// Apply saved/DB metrics on page load
renderMetrics();

// Admin Dashboard interactions
if ($("#dashTable")) {
  const dashSearch = $("#dashSearch");
  if (dashSearch) {
    dashSearch.oninput = (e) => {
      const q = e.target.value.toLowerCase();
      $$("#dashTable tbody tr").forEach((r) => {
        r.style.display = r.innerText.toLowerCase().includes(q) ? "" : "none";
      });
    };
  }

  $$("#dashTable .btn.ghost").forEach((btn) => {
    btn.onclick = () => {
      const tr = btn.closest("tr");
      if (!tr) return;
      openViewModal(`Session Audit (${tr.cells[0].innerText.trim()})`, [
        ["Session ID", tr.cells[0].innerText.trim()],
        ["Student Name", tr.cells[1].innerText.trim()],
        ["Matric No.", tr.cells[2].innerText.trim()],
        ["Subject", tr.cells[3].innerText.replace("\n", " · ").trim()],
        ["Schedule", tr.cells[4].innerText.replace("\n", " · ").trim()],
        ["Status", tr.cells[5].innerText.trim()],
      ]);
    };
  });

  $$(".stat").forEach((card) => {
    if ((card.querySelector("small")?.innerText || "").toLowerCase().includes("total bookings")) {
      card.style.cursor = "pointer";
      card.title = "Click to simulate +1 new booking";
      card.onclick = () => {
        const m = getMetrics();
        m.bookings = (Number(m.bookings) || 0) + 1;
        saveMetrics(m);
        renderMetrics();
        showToast(`New booking recorded! Total Bookings: ${m.bookings}`);
      };
    }
  });
}

// 3. User Management interactions
if ($("#usersTable")) {
  let editingUserRow = null;

  const filterUsers = () => {
    const q = ($("#uSearch")?.value || "").toLowerCase();
    const r = $("#uRole")?.value || "";
    const s = $("#uStatus")?.value || "";
    $$("#usersTable tbody tr").forEach((row) => {
      const okText = row.innerText.toLowerCase().includes(q);
      const okRole = !r || row.dataset.role === r;
      const okStat = !s || row.dataset.status === s;
      row.style.display = okText && okRole && okStat ? "" : "none";
    });
  };

  if ($("#uSearch")) $("#uSearch").oninput = filterUsers;
  if ($("#uRole")) $("#uRole").onchange = filterUsers;
  if ($("#uStatus")) $("#uStatus").onchange = filterUsers;

  const bindUserRow = (tr) => {
    const viewBtn = tr.querySelector(".btn.ghost");
    const editBtn = tr.querySelector(".btn:not(.ghost)");

    if (viewBtn) {
      viewBtn.onclick = () => {
        openViewModal("User Account Profile", [
          ["User ID", tr.cells[0].innerText.trim()],
          ["Full Name", tr.cells[1].querySelector("b").innerText.trim()],
          ["Cohort / Dept", tr.cells[1].querySelector("small").innerText.trim()],
          ["Email Address", tr.cells[2].innerText.trim()],
          ["System Role", tr.dataset.role],
          ["Account Status", tr.dataset.status],
        ]);
      };
    }

    if (editBtn) {
      editBtn.onclick = () => {
        editingUserRow = tr;
        const modal = $("#editUserModal");
        if (!modal) return;

        const addModal = $("#userModal");
        if (addModal) {
          addModal.classList.remove("open");
          addModal.style.display = "none";
        }

        modal.querySelector("h3").textContent = `Edit User (${tr.cells[0].innerText.trim()})`;
        modal.querySelector('input[name="edit_full_name"]').value = tr.cells[1].querySelector("b").innerText.trim();
        modal.querySelector('input[name="edit_email"]').value = tr.cells[2].innerText.trim();

        const idInput = modal.querySelector('input[name="edit_user_id"]');
        if (idInput) idInput.value = tr.dataset.id || "";

        const isActive = (tr.dataset.status || "Active").toLowerCase() === "active";
        const toggle = modal.querySelector('input[type="checkbox"]');
        const statusText = modal.querySelector("span[id$='StatusText'], span[id$='AccessText']");
        if (toggle) toggle.checked = isActive;
        if (statusText) statusText.textContent = isActive ? "Active" : "Inactive";

        modal.style.display = "flex";
        modal.classList.add("open");
      };
    }
  };

  $$("#usersTable tbody tr").forEach(bindUserRow);

  const addBtn = $(".title .btn:not(.ghost)");
  if (addBtn) {
    addBtn.onclick = () => {
      editingUserRow = null;
      const modal = $("#userModal");
      if (!modal) return;

      const editModal = $("#editUserModal");
      if (editModal) {
        editModal.classList.remove("open");
        editModal.style.display = "none";
      }

      modal.style.display = "flex";
      modal.querySelector("h2").textContent = "Add New User Account";
      modal.querySelector("form").reset();
      modal.classList.add("open");
    };
  }
}

// 4. Subject Management interactions
if ($("#subsTable")) {
  let curTab = "";
  let editingSubRow = null;

  const filterSubs = () => {
    const q = ($("#subSearch")?.value || "").toLowerCase();
    $$("#subsTable tbody tr").forEach((r) => {
      const okText = r.innerText.toLowerCase().includes(q);
      const okTab = !curTab || r.dataset.status === curTab;
      r.style.display = okText && okTab ? "" : "none";
    });
  };

  if ($("#subSearch")) $("#subSearch").oninput = filterSubs;

  $$(".pills .pill").forEach((btn, idx) => {
    const map = ["", "Active", "Inactive"];
    btn.onclick = () => {
      $$(".pills .pill").forEach((b) => b.classList.remove("on"));
      btn.classList.add("on");
      curTab = map[idx];
      filterSubs();
    };
  });

  const bindSubRow = (tr) => {
    const [viewBtn, editBtn] = tr.querySelectorAll("button");
    if (viewBtn) {
      viewBtn.onclick = () => {
        openViewModal(`Subject Details (${tr.cells[1].innerText.trim()})`, [
          ["Subject Code", tr.cells[1].innerText.trim()],
          ["Subject Name", tr.cells[2].querySelector("b").innerText.trim()],
          ["Assigned Tutor", "Muhammad Faris Bin Hasbullah (PT-2024-001)"],
          ["Status", tr.dataset.status],
          ["Syllabus Overview", tr.cells[3].innerText.trim()],
        ]);
      };
    }
    if (editBtn) {
      editBtn.onclick = () => {
        editingSubRow = tr;
        const modal = $("#subModal");
        if (!modal) return;
        const actionInput = $("#subAction");
        const idInput = $("#subId");
        const rowId = editBtn.dataset.id || tr.querySelector('input[name="subject_id"]')?.value || "";

        if (actionInput) actionInput.value = "edit";
        if (idInput) idInput.value = rowId;

        modal.querySelector("h2").textContent = `Edit Subject (${tr.cells[1].innerText.trim()})`;
        modal.querySelector('input[name="code"]').value = tr.cells[1].innerText.trim();
        modal.querySelector('input[name="name"]').value = tr.cells[2].querySelector("b").innerText.trim();
        modal.querySelector('textarea[name="desc"]').value = tr.cells[3].innerText.trim();
        modal.classList.add("open");
      };
    }
  };

  $$("#subsTable tbody tr").forEach(bindSubRow);

  const addSubBtn = $(".title .btn");
  if (addSubBtn) {
    addSubBtn.onclick = () => {
      editingSubRow = null;
      const modal = $("#subModal");
      if (!modal) return;
      const actionInput = $("#subAction");
      const idInput = $("#subId");

      modal.querySelector("h2").textContent = "Add New Subject";
      modal.querySelector("form").reset();
      if (actionInput) actionInput.value = "add";
      if (idInput) idInput.value = "";
      modal.classList.add("open");
    };
  }
}
function toggleAdminNotif(event) {
  if (event) event.stopPropagation();
  const menu = document.getElementById("notifMenu");
  if (!menu) return;
  menu.hidden = !menu.hidden;
}

function clearAdminNotif() {
  const badge = document.getElementById("notifBadge");
  if (badge) badge.hidden = true;
  if (typeof showToast === "function") {
    showToast("All notifications marked as read");
  }
}

document.addEventListener("click", (e) => {
  const menu = document.getElementById("notifMenu");
  if (!menu || menu.hidden) return;
  if (!e.target.closest(".top-right")) {
    menu.hidden = true;
  }
});