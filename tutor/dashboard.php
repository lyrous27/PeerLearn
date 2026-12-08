<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/slot_functions.php';
peerlearn_session_start();

$tutorId = (int) current_user_id();
if ($tutorId <= 0) {
  header('Location: ../login.php');
  exit;
}
peerlearn_session_start();

$tutorId = (int) current_user_id();
if ($tutorId <= 0) {
  header('Location: ../login.php');
  exit;
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>PeerLearn | Dashboard</title>
  <link
    href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;700&family=Manrope:wght@700;800&display=swap"
    rel="stylesheet">
  <link rel="stylesheet" href="../assets/css/student.css">
</head>

<body>
  <aside class="side">
    <div class="brand">
      <img src="../assets/images/logo.jpeg" alt="PeerLearn">
    </div>

    <small>TUTOR NAVIGATION</small>

    <nav>
      <a href="dashboard.php" class="active"><i>📊</i>Dashboard</a>
      <a href="profile.php" class=""><i>😄</i>Manage Tutor Profile</a>
      <a href="schedule.php" class=""><i>🕑</i>Manage Schedule</a>
      <a href="bookings.php" class=""><i>📑</i>Manage Bookings</a>
      <a href="attendance.php" class=""><i>✔️</i>Attendance Management</a>
      <a href="materials.php" class=""><i>📄</i>Learning Materials</a>
    </nav>

    <div class="help-box">
      <b>Need help?</b><br>
      Visit student support
    </div>

    <a class="logout" href="../login.html">⇥ Log out</a>
  </aside>

  <div class="wrap">
    <header class="top">
      <button class="menu" type="button" aria-label="Menu">☰</button>

      <input type="search" id="tutorSearch" placeholder="Search students, bookings, or tutoring sessions...">

      <div class="me">
        <span class="av">MF</span>
        <div>
          <b>Muhammad Faris Bin Hasbullah</b><br>
          <small>Tutor · PT2024-001</small>
        </div>
      </div>
    </header>

    <main>
      <div class="title">
        <div>
          <small class="eyebrow">TUTOR PORTAL</small>
          <h1>Welcome back, Muhammad Faris!</h1>
          <p>Manage your tutoring activities, verify students, and schedule sessions.</p>
        </div>

        <span class="tag green">● UMPSA Peer Tutor Active</span>
      </div>

      <section class="card note-card">
        <i class="ico blue">📖</i>
        <div>
          <small class="eyebrow">CURRENT TERM DIRECTIVE</small>
          <b>Active Tutoring Period · UMPSA Library Discussion Rooms</b><br>
          <small>All confirmed sessions follow the PeerLearn attendance policy.</small>
        </div>
        <a href="#" data-msg="Official guidelines are provided by the programme coordinator.">Official Guidelines ›</a>
      </section>

      <div class="grid c4">
        <div class="card stat">
          <i class="blue">♙</i>
          <div>
            <small>Total Students</small>
            <strong>18</strong>
            <small>Active student network</small>
          </div>
        </div>

        <div class="card stat">
          <i class="green">▦</i>
          <div>
            <small>Upcoming Sessions</small>
            <strong id="kpiUpcoming">05</strong>
            <small>Confirmed tutoring sessions</small>
          </div>
        </div>

        <div class="card stat">
          <i class="amber">◷</i>
          <div>
            <small>Pending Booking Requests</small>
            <strong id="kpiPending">03</strong>
            <small>Awaiting your review</small>
          </div>
        </div>

        <div class="card stat">
          <i class="blue">✓</i>
          <div>
            <small>Completed Sessions</small>
            <strong>42</strong>
            <small>Verified sessions</small>
          </div>
        </div>
      </div>

      <section class="card">
        <div class="card-h">
          <div>
            <small class="eyebrow">NEEDS YOUR ATTENTION</small>
            <h2>Pending Booking Requests</h2>
          </div>
          <span class="tag blue" id="pendingBadge">3 pending</span>
        </div>

        <div class="scroll">
          <table data-searchable id="pendingTable">
            <thead>
              <tr>
                <th>Student</th>
                <th>Matric Number</th>
                <th>Subject Module</th>
                <th>Requested Date</th>
                <th>Slot Window</th>
                <th>Proposed Rate</th>
                <th>Action</th>
              </tr>
            </thead>
            <tbody>
              <tr data-search="siti sarah ca22018 bum1113 elementary mathematics" data-student="Siti Sarah"
                data-matric="CA22018" data-code="BUM1113" data-subject="Elementary Mathematics" data-date="30 Oct 2026"
                data-time="10:00 AM - 11:30 AM">
                <td>
                  <div class="who">
                    <span class="pav">SS</span>
                    <b>Siti Sarah</b>
                  </div>
                </td>
                <td>CA22018</td>
                <td><b>BUM1113</b><br><small>Elementary Mathematics</small></td>
                <td>30 Oct 2026</td>
                <td>10:00 AM - 11:30 AM</td>
                <td><b>RM 18.00</b></td>
                <td>
                  <div class="tbl-actions">
                    <a class="btn ghost sm" href="bookings.html?id=1">View Details</a>
                    <button type="button" class="btn ok sm btn-confirm-req">✓ Confirm</button>
                    <button type="button" class="btn danger sm btn-reject-req">✕ Reject</button>
                  </div>
                </td>
              </tr>

              <tr data-search="ahmad daniel cb21045 bsp1123 physics" data-student="Ahmad Daniel" data-matric="CB21045"
                data-code="BSP1123" data-subject="Physics" data-date="31 Oct 2026" data-time="10:00 AM - 11:00 AM">
                <td>
                  <div class="who">
                    <span class="pav">AD</span>
                    <b>Ahmad Daniel</b>
                  </div>
                </td>
                <td>CB21045</td>
                <td><b>BSP1123</b><br><small>Physics</small></td>
                <td>31 Oct 2026</td>
                <td>10:00 AM - 11:00 AM</td>
                <td><b>RM 18.00</b></td>
                <td>
                  <div class="tbl-actions">
                    <a class="btn ghost sm" href="bookings.html?id=2">View Details</a>
                    <button type="button" class="btn ok sm btn-confirm-req">✓ Confirm</button>
                    <button type="button" class="btn danger sm btn-reject-req">✕ Reject</button>
                  </div>
                </td>
              </tr>

              <tr data-search="nur izzati cb21087 bum1223 basic mathematics" data-student="Nur Izzati"
                data-matric="CB21087" data-code="BUM1223" data-subject="Basic Mathematics" data-date="02 Nov 2026"
                data-time="04:00 PM - 05:00 PM">
                <td>
                  <div class="who">
                    <span class="pav">NI</span>
                    <b>Nur Izzati</b>
                  </div>
                </td>
                <td>CB21087</td>
                <td><b>BUM1223</b><br><small>Basic Mathematics</small></td>
                <td>02 Nov 2026</td>
                <td>04:00 PM - 05:00 PM</td>
                <td><b>RM 18.00</b></td>
                <td>
                  <div class="tbl-actions">
                    <a class="btn ghost sm" href="bookings.html?id=3">View Details</a>
                    <button type="button" class="btn ok sm btn-confirm-req">✓ Confirm</button>
                    <button type="button" class="btn danger sm btn-reject-req">✕ Reject</button>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>

      <section class="card">
        <div class="card-h">
          <div>
            <small class="eyebrow">CONFIRMED TIMETABLE</small>
            <h2>Upcoming Sessions</h2>
          </div>
          <a href="schedule.html">MANAGE SCHEDULE ›</a>
        </div>

        <div class="scroll">
          <table data-searchable id="upcomingTable">
            <thead>
              <tr>
                <th>Student</th>
                <th>Subject Module</th>
                <th>Session Date</th>
                <th>Time Window</th>
                <th>Assigned Venue</th>
                <th>Confirmation Status</th>
              </tr>
            </thead>
            <tbody>
              <tr data-search="nurul aina binti ahmad ca22042 bum1113 elementary mathematics">
                <td><b>Nurul Aina Binti Ahmad</b><br><small>CA22042</small></td>
                <td><b>BUM1113</b><br><small>Elementary Mathematics</small></td>
                <td>29 Oct 2026</td>
                <td>04:00 PM - 05:00 PM</td>
                <td>UMPSA Library</td>
                <td><span class="tag green">● Confirmed</span></td>
              </tr>

              <tr data-search="sofia abdullah cb21061 bum1223 basic mathematics">
                <td><b>Sofia Abdullah</b><br><small>CB21061</small></td>
                <td><b>BUM1223</b><br><small>Basic Mathematics</small></td>
                <td>30 Oct 2026</td>
                <td>10:00 AM - 11:30 AM</td>
                <td>UMPSA Library</td>
                <td><span class="tag green">● Confirmed</span></td>
              </tr>

              <tr data-search="aina sofea ca22012 bsp1123 physics">
                <td><b>Aina Sofea</b><br><small>CA22012</small></td>
                <td><b>BSP1123</b><br><small>Physics</small></td>
                <td>02 Nov 2026</td>
                <td>04:00 PM - 05:00 PM</td>
                <td>UMPSA Library</td>
                <td><span class="tag green">● Confirmed</span></td>
              </tr>

              <tr data-search="daniel lee cb22064 bum1113 elementary mathematics">
                <td><b>Daniel Lee</b><br><small>CB22064</small></td>
                <td><b>BUM1113</b><br><small>Elementary Mathematics</small></td>
                <td>04 Nov 2026</td>
                <td>02:00 PM - 03:30 PM</td>
                <td>UMPSA Library</td>
                <td><span class="tag green">● Confirmed</span></td>
              </tr>

              <tr data-search="priya nair cc21029 bsp1123 physics">
                <td><b>Priya Nair</b><br><small>CC21029</small></td>
                <td><b>BSP1123</b><br><small>Physics</small></td>
                <td>05 Nov 2026</td>
                <td>04:00 PM - 05:00 PM</td>
                <td>UMPSA Library</td>
                <td><span class="tag green">● Confirmed</span></td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>

      <div class="grid c21">
        <section class="card">
          <div class="card-h">
            <div>
              <small class="eyebrow">TUTOR WORKSPACE</small>
              <h2>Quick Actions</h2>
            </div>
          </div>

          <div class="qa">
            <a class="qa-item" href="schedule.html">
              <b>Manage Schedule</b>
              <small>Review availability and upcoming tutoring slots.</small>
              <span>Open schedule ›</span>
            </a>
            <a class="qa-item" href="profile.html">
              <b>Manage Tutor Profile</b>
              <small>Review your academic and tutoring information.</small>
              <span>Open profile ›</span>
            </a>
            <a class="qa-item" href="materials.html">
              <b>Manage Learning Materials</b>
              <small>Upload and organise resources for your students.</small>
              <span>Open materials ›</span>
            </a>
          </div>
        </section>

        <section class="card">
          <div class="card-h">
            <div>
              <small class="eyebrow">REAL-TIME AUDIT LOG</small>
              <h2>Recent Activities</h2>
            </div>
            <span class="tag green">● Live</span>
          </div>

          <ul class="feed">
            <li>
              <div>
                <b>New booking request received</b>
                <small>Siti Sarah requested Elementary Mathematics for 30 Oct 2026.</small>
              </div>
              <small>12m ago</small>
            </li>
            <li>
              <div>
                <b>Session confirmation completed</b>
                <small>Physics session with Aina Sofea was confirmed.</small>
              </div>
              <small>1h ago</small>
            </li>
            <li>
              <div>
                <b>Attendance verified</b>
                <small>Ahmad Daniel's Physics session was completed.</small>
              </div>
              <small>Today</small>
            </li>
            <li>
              <div>
                <b>Learning material uploaded</b>
                <small>Physics: Mechanics Essentials was added to the repository.</small>
              </div>
              <small>Yesterday</small>
            </li>
            <li>
              <div>
                <b>New student feedback</b>
                <small>A 5.0 rating was submitted for a tutoring session.</small>
              </div>
              <small>Yesterday</small>
            </li>
          </ul>
        </section>
      </div>

      <a class="card guide" href="#" data-msg="Guidelines are provided by the programme coordinator.">
        <i class="ico blue">📖</i>
        <div>
          <b>UMPSA PeerLearn Official Tutor Guidelines</b><br>
          <small>Review attendance, conduct, booking, and academic support requirements.</small>
        </div>
        <span>View Official Guidelines ›</span>
      </a>

      <footer>
        &copy; 2026 PeerLearn · Universiti Malaysia Pahang Al-Sultan Abdullah (UMPSA)
      </footer>
    </main>
  </div>

  <div class="toast" role="status"></div>

  <script src="../assets/js/tutor.js" defer></script>
  <script>
    (function () {
      const pendingBody = document.querySelector('#pendingTable tbody');
      const upcomingBody = document.querySelector('#upcomingTable tbody');
      const kpiPending = document.getElementById('kpiPending');
      const kpiUpcoming = document.getElementById('kpiUpcoming');
      const pendingBadge = document.getElementById('pendingBadge');
      const searchInput = document.getElementById('tutorSearch');

      function showToast(msg) {
        const toast = document.querySelector('.toast');
        if (!toast) return;
        toast.textContent = msg;
        toast.classList.add('show');
        setTimeout(() => toast.classList.remove('show'), 2200);
      }

      function updatePendingCount() {
        if (!pendingBody) return;
        const count = pendingBody.querySelectorAll('tr').length;
        if (kpiPending) kpiPending.textContent = String(count).padStart(2, '0');
        if (pendingBadge) pendingBadge.textContent = count + ' pending';
      }

      if (pendingBody) {
        pendingBody.querySelectorAll('.btn-confirm-req').forEach((btn) => {
          btn.addEventListener('click', function () {
            const tr = this.closest('tr');
            if (!tr) return;
            const student = tr.dataset.student || 'Student';
            const matric = tr.dataset.matric || '';
            const code = tr.dataset.code || '';
            const subject = tr.dataset.subject || '';
            const date = tr.dataset.date || '';
            const time = tr.dataset.time || '';

            if (upcomingBody) {
              const row = document.createElement('tr');
              row.innerHTML = `
                                <td><b>${student}</b><br><small>${matric}</small></td>
                                <td><b>${code}</b><br><small>${subject}</small></td>
                                <td>${date}</td>
                                <td>${time}</td>
                                <td>UMPSA Library</td>
                                <td><span class="tag green">● Confirmed</span></td>
                            `;
              upcomingBody.prepend(row);
            }

            if (kpiUpcoming) {
              const curr = parseInt(kpiUpcoming.textContent || '5', 10) || 5;
              kpiUpcoming.textContent = String(curr + 1).padStart(2, '0');
            }

            tr.remove();
            updatePendingCount();
            showToast('Booking confirmed for ' + student + '.');
          });
        });

        pendingBody.querySelectorAll('.btn-reject-req').forEach((btn) => {
          btn.addEventListener('click', function () {
            const tr = this.closest('tr');
            if (!tr) return;
            const student = tr.dataset.student || 'Student';
            if (!confirm('Reject this booking request? The slot will be released.')) return;
            tr.remove();
            updatePendingCount();
            showToast('Booking request rejected.');
          });
        });
      }

      if (searchInput) {
        searchInput.addEventListener('input', function () {
          const q = this.value.trim().toLowerCase();
          document.querySelectorAll('#pendingTable tbody tr, #upcomingTable tbody tr').forEach((tr) => {
            const haystack = (tr.dataset.search || tr.textContent).toLowerCase();
            tr.style.display = haystack.includes(q) ? '' : 'none';
          });
        });
      }

      document.querySelectorAll('[data-msg]').forEach((el) => {
        el.addEventListener('click', function (e) {
          e.preventDefault();
          showToast(this.dataset.msg || '');
        });
      });
    })();
  </script>
</body>

</html>