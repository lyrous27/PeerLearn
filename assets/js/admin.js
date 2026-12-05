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
  users: 133,
  students: 128,
  tutors: 1,
  admins: 4,
  bookings: 48,
};

function getMetrics() {
  try {
    return Object.assign(
      {},
      defaultMetrics,
      JSON.parse(localStorage.getItem("pl_admin_metrics") || "{}"),
    );
  } catch (e) {
    return { ...defaultMetrics };
  }
}

function saveMetrics(m) {
  try {
    localStorage.setItem("pl_admin_metrics", JSON.stringify(m));
  } catch (e) {}
}

function renderMetrics() {
  const m = getMetrics();
  const fmt = (n) => String(Math.max(0, n)).padStart(2, "0");

  // Sync top stat cards on any page by matching label text
  $$(".stat").forEach((card) => {
    const label = (card.querySelector("small")?.innerText || "").toLowerCase();
    const valEl = card.querySelector("strong");
    if (!valEl) return;

    if (label.includes("total users")) valEl.textContent = m.users;
    else if (label.includes("total students")) valEl.textContent = m.students;
    else if (label.includes("peer tutor")) valEl.textContent = fmt(m.tutors);
    else if (label.includes("administrator")) valEl.textContent = fmt(m.admins);
    else if (label.includes("total bookings") && !$("#reportsPage"))
      valEl.textContent = m.bookings;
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

if ($(".menu")) {
  $(".menu").onclick = () => $(".side").classList.toggle("open");
}
if ($('.top input[type="search"]')) {
  $('.top input[type="search"]').oninput = (e) => {
    const q = e.target.value.toLowerCase();
    $$("main table tbody tr").forEach((tr) => {
      if (!tr.classList.contains("sel")) {
        tr.style.display = tr.innerText.toLowerCase().includes(q) ? "" : "none";
      }
    });
  };
}

// Apply saved metrics on page load
renderMetrics();

//Admin Dashboard interactions
if ($("#dashTable")) {
  $("#dashSearch").oninput = (e) => {
    const q = e.target.value.toLowerCase();
    $$("#dashTable tbody tr").forEach((r) => {
      r.style.display = r.innerText.toLowerCase().includes(q) ? "" : "none";
    });
  };

  $$("#dashTable .btn.ghost").forEach((btn) => {
    btn.onclick = () => {
      const tr = btn.closest("tr");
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

  // Allow clicking Total Bookings card to simulate a live new booking increment
  $$(".stat").forEach((card) => {
    if (
      (card.querySelector("small")?.innerText || "")
        .toLowerCase()
        .includes("total bookings")
    ) {
      card.style.cursor = "pointer";
      card.title = "Click to simulate +1 new booking";
      card.onclick = () => {
        const m = getMetrics();
        m.bookings += 1;
        saveMetrics(m);
        renderMetrics();
        showToast(`New booking recorded! Total Bookings: ${m.bookings}`);
      };
    }
  });
}

// 3. User Management interactions (search, filters, View, Add, Edit & live stat sync)
if ($("#usersTable")) {
  let editingUserRow = null;

  const adjustRoleMetric = (metrics, role, delta) => {
    if (role === "STUDENT") metrics.students += delta;
    else if (role === "PEER TUTOR") metrics.tutors += delta;
    else if (role === "ADMIN") metrics.admins += delta;
  };

  const filterUsers = () => {
    const q = $("#uSearch").value.toLowerCase();
    const r = $("#uRole").value;
    const s = $("#uStatus").value;
    $$("#usersTable tbody tr").forEach((row) => {
      const okText = row.innerText.toLowerCase().includes(q);
      const okRole = !r || row.dataset.role === r;
      const okStat = !s || row.dataset.status === s;
      row.style.display = okText && okRole && okStat ? "" : "none";
    });
  };

  $("#uSearch").oninput = filterUsers;
  $("#uRole").onchange = filterUsers;
  $("#uStatus").onchange = filterUsers;

  const bindUserRow = (tr) => {
    const viewBtn = tr.querySelector(".btn.ghost");
    const editBtn = tr.querySelector(".btn:not(.ghost)");

    if (viewBtn) {
      viewBtn.onclick = () => {
        openViewModal("User Account Profile", [
          ["User ID", tr.cells[0].innerText.trim()],
          ["Full Name", tr.cells[1].querySelector("b").innerText.trim()],
          [
            "Cohort / Dept",
            tr.cells[1].querySelector("small").innerText.trim(),
          ],
          ["Email Address", tr.cells[2].innerText.trim()],
          ["System Role", tr.dataset.role],
          ["Account Status", tr.dataset.status],
        ]);
      };
    }
    if (editBtn) {
      editBtn.onclick = () => {
        editingUserRow = tr;
        const modal = $("#userModal");
        modal.querySelector("h2").textContent =
          `Edit User (${tr.cells[0].innerText.trim()})`;
        modal.querySelector('input[name="name"]').value = tr.cells[1]
          .querySelector("b")
          .innerText.trim();
        modal.querySelector('input[name="email"]').value =
          tr.cells[2].innerText.trim();
        modal.querySelector('select[name="role"]').value = tr.dataset.role;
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
      modal.querySelector("h2").textContent = "Add New User Account";
      modal.querySelector("form").reset();
      modal.classList.add("open");
    };
  }

  // Handle Save User (Add or Update row + sync Total Users/Students/Tutors/Admins)
  $("#userModal form").onsubmit = (e) => {
    e.preventDefault();
    const form = e.target;
    const name = form.querySelector('input[name="name"]').value.trim();
    const email = form.querySelector('input[name="email"]').value.trim();
    const role = form.querySelector('select[name="role"]').value;
    const rtag =
      role === "PEER TUTOR" ? "amber" : role === "ADMIN" ? "green" : "blue";
    const m = getMetrics();

    if (editingUserRow) {
      const oldRole = editingUserRow.dataset.role;
      if (oldRole !== role) {
        adjustRoleMetric(m, oldRole, -1);
        adjustRoleMetric(m, role, +1);
      }
      editingUserRow.dataset.role = role;
      editingUserRow.cells[1].querySelector("b").textContent = name;
      editingUserRow.cells[2].textContent = email;
      editingUserRow.cells[3].innerHTML = `<span class="tag ${rtag}">${role}</span>`;
      showToast(
        `Updated ${editingUserRow.cells[0].innerText.trim()} & synced stats.`,
      );
    } else {
      m.users += 1;
      adjustRoleMetric(m, role, +1);

      const tbody = $("#usersTable tbody");
      const prefix =
        role === "PEER TUTOR" ? "PT" : role === "ADMIN" ? "AD" : "ST";
      const newId = `${prefix}-2026-0${Math.floor(100 + Math.random() * 899)}`;
      const tr = document.createElement("tr");
      tr.dataset.role = role;
      tr.dataset.status = "Active";
      tr.innerHTML = `
        <td><b>${newId}</b></td>
        <td><b>${name}</b><br><small>UMPSA Foundation Intake</small></td>
        <td>${email}</td>
        <td><span class="tag ${rtag}">${role}</span></td>
        <td><span class="tag green">Active</span></td>
        <td>
          <button type="button" class="btn ghost">View</button>
          <button type="button" class="btn">Edit</button>
        </td>`;
      tbody.prepend(tr);
      bindUserRow(tr);
      showToast(`Added ${name} (${newId}) — Total Users: ${m.users}`);
    }

    saveMetrics(m);
    renderMetrics();
    $("#userModal").classList.remove("open");
  };
}

// 4. Subject Management interactions (tabs, View, Add, Edit, Delete & live counter)
if ($("#subsTable")) {
  let curTab = "";
  let editingSubRow = null;

  const updateCounts = () => {
    const rows = $$("#subsTable tbody tr");
    const total = rows.length;
    const active = rows.filter((r) => r.dataset.status === "Active").length;
    const inactive = rows.filter((r) => r.dataset.status === "Inactive").length;

    const pills = $$(".pills .pill");
    if (pills.length === 3) {
      pills[0].textContent = `ALL (${String(total).padStart(2, "0")})`;
      pills[1].textContent = `ACTIVE (${String(active).padStart(2, "0")})`;
      pills[2].textContent = `INACTIVE (${String(inactive).padStart(2, "0")})`;
    }
    const statCards = $$(".grid.c3 .stat strong");
    if (statCards.length === 3) {
      statCards[0].textContent = String(total).padStart(2, "0");
      statCards[1].textContent = String(active).padStart(2, "0");
      statCards[2].textContent = String(inactive).padStart(2, "0");
    }
  };

  const filterSubs = () => {
    const q = $("#subSearch").value.toLowerCase();
    $$("#subsTable tbody tr").forEach((r) => {
      const okText = r.innerText.toLowerCase().includes(q);
      const okTab = !curTab || r.dataset.status === curTab;
      r.style.display = okText && okTab ? "" : "none";
    });
  };

  $("#subSearch").oninput = filterSubs;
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
    const [viewBtn, editBtn, delBtn] = tr.querySelectorAll("button");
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
        modal.querySelector("h2").textContent =
          `Edit Subject (${tr.cells[1].innerText.trim()})`;
        modal.querySelector('input[name="code"]').value =
          tr.cells[1].innerText.trim();
        modal.querySelector('input[name="name"]').value = tr.cells[2]
          .querySelector("b")
          .innerText.trim();
        modal.querySelector('textarea[name="desc"]').value =
          tr.cells[3].innerText.trim();
        modal.classList.add("open");
      };
    }
    if (delBtn) {
      delBtn.onclick = () => {
        const code = tr.cells[1].innerText.trim();
        const name = tr.cells[2].querySelector("b").innerText.trim();
        if (confirm(`Are you sure you want to remove ${code} (${name})?`)) {
          tr.remove();
          updateCounts();
          showToast(`Subject ${code} removed.`);
        }
      };
    }
  };

  $$("#subsTable tbody tr").forEach(bindSubRow);

  const addSubBtn = $(".title .btn");
  if (addSubBtn) {
    addSubBtn.onclick = () => {
      editingSubRow = null;
      const modal = $("#subModal");
      modal.querySelector("h2").textContent = "Add New Subject";
      modal.querySelector("form").reset();
      modal.classList.add("open");
    };
  }

  // Handle Save Subject (Add or Update row via DOM/innerHTML)
  $("#subModal form").onsubmit = (e) => {
    e.preventDefault();
    const form = e.target;
    const code = form
      .querySelector('input[name="code"]')
      .value.trim()
      .toUpperCase();
    const name = form.querySelector('input[name="name"]').value.trim();
    const desc =
      form.querySelector('textarea[name="desc"]').value.trim() ||
      "Foundation module syllabus.";

    if (editingSubRow) {
      editingSubRow.cells[1].innerHTML = `<span class="tag blue">${code}</span>`;
      editingSubRow.cells[2].querySelector("b").textContent = name;
      editingSubRow.cells[3].textContent = desc;
      showToast(`Subject ${code} updated.`);
    } else {
      const tbody = $("#subsTable tbody");
      const nextNo = String(tbody.rows.length + 1).padStart(2, "0");
      const tr = document.createElement("tr");
      tr.dataset.status = "Active";
      tr.innerHTML = `
        <td>${nextNo}</td>
        <td><span class="tag blue">${code}</span></td>
        <td><b>${name}</b><br><small>Foundation module</small></td>
        <td style="max-width:340px;">${desc}</td>
        <td><span class="tag green">Active</span></td>
        <td>
          <button type="button" class="btn ghost">View</button>
          <button type="button" class="btn">Edit</button>
          <button type="button" class="btn danger">Delete</button>
        </td>`;
      tbody.appendChild(tr);
      bindSubRow(tr);
      updateCounts();
      showToast(`Subject ${code} added.`);
    }
    $("#subModal").classList.remove("open");
  };
}

// Reports & Analytics CSV export
function exportCSV() {
  const rows = [
    [
      "Subject Code",
      "Subject Name",
      "Total Bookings",
      "Completed Sessions",
      "Completion Rate",
    ],
    ["BUM1113", "Elementary Mathematics", "9", "6", "66.7%"],
    ["BUM1223", "Basic Mathematics", "8", "5", "62.5%"],
    ["BSP1123", "Physics", "7", "3", "42.9%"],
  ];
  const csv =
    "data:text/csv;charset=utf-8," + rows.map((e) => e.join(",")).join("\n");
  const a = document.createElement("a");
  a.href = encodeURI(csv);
  a.download = "PeerLearn_Admin_Report.csv";
  document.body.appendChild(a);
  a.click();
  document.body.removeChild(a);
  showToast("CSV report downloaded.");
}
