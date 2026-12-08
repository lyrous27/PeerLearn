<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/slot_functions.php';
peerlearn_session_start();

$tutorId = (int) current_user_id();
if ($tutorId <= 0) {
  header('Location: ../login.php');
  exit;
}

/* ambik data tutor dlm db */
$tutorProfile = getMyProfile($conn, $tutorId);
$tutorName = $tutorProfile['full_name'] ?? ($tutorProfile['contact_info'] ?? 'Tutor');
$tutorMatric = $tutorProfile['matric_no'] ?? ('ID #' . $tutorId);

$nameParts = preg_split('/\s+/', trim($tutorName)) ?: ['TU'];
$initials = strtoupper(
  substr($nameParts[0], 0, 1) .
  (count($nameParts) > 1 ? substr($nameParts[count($nameParts) - 1], 0, 1) : '')
);

/*  Kira completed session, pending booking request, upcoming session and total students */
$slotSummary = getSlotSummary($conn, $tutorId);
$completedCount = (int) ($slotSummary['completed'] ?? 0);

$pendingCount = 0;
$stmtPendingCount = mysqli_prepare(
  $conn,
  "SELECT COUNT(*) AS total
   FROM booking_attendance b
   JOIN subject_timeslots sl ON sl.slot_id = b.slot_id
   WHERE sl.tutor_id = ?
     AND UPPER(TRIM(b.booking_status)) = 'PENDING'"
);
if ($stmtPendingCount) {
  mysqli_stmt_bind_param($stmtPendingCount, 'i', $tutorId);
  mysqli_stmt_execute($stmtPendingCount);
  $rowPending = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtPendingCount));
  $pendingCount = (int) ($rowPending['total'] ?? 0);
  mysqli_stmt_close($stmtPendingCount);
}

$upcomingCount = 0;
$stmtUpcomingCount = mysqli_prepare(
  $conn,
  "SELECT COUNT(*) AS total
   FROM booking_attendance b
   JOIN subject_timeslots sl ON sl.slot_id = b.slot_id
   WHERE sl.tutor_id = ?
     AND UPPER(TRIM(b.booking_status)) IN ('CONFIRMED', 'BOOKED')"
);
if ($stmtUpcomingCount) {
  mysqli_stmt_bind_param($stmtUpcomingCount, 'i', $tutorId);
  mysqli_stmt_execute($stmtUpcomingCount);
  $rowUpcoming = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtUpcomingCount));
  $upcomingCount = (int) ($rowUpcoming['total'] ?? 0);
  mysqli_stmt_close($stmtUpcomingCount);
}

$totalStudentsCount = 0;
$stmtStudentsCount = mysqli_prepare(
  $conn,
  "SELECT COUNT(DISTINCT b.student_id) AS total
   FROM booking_attendance b
   JOIN subject_timeslots sl ON sl.slot_id = b.slot_id
   WHERE sl.tutor_id = ?
     AND UPPER(TRIM(b.booking_status)) <> 'CANCELLED'"
);
if ($stmtStudentsCount) {
  mysqli_stmt_bind_param($stmtStudentsCount, 'i', $tutorId);
  mysqli_stmt_execute($stmtStudentsCount);
  $rowStudents = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtStudentsCount));
  $totalStudentsCount = (int) ($rowStudents['total'] ?? 0);
  mysqli_stmt_close($stmtStudentsCount);
}

/* senarai pending booking request */
$pendingRequests = [];
$stmtPendingList = mysqli_prepare(
  $conn,
  "SELECT b.booking_id,
          st.full_name,
          st.contact_info,
          st.matric_no,
          sub.subject_code,
          sub.subject_name,
          sl.`date`,
          sl.`time`
   FROM booking_attendance b
   JOIN subject_timeslots sl ON sl.slot_id = b.slot_id
   JOIN subject sub ON sub.subject_id = sl.subject_id
   JOIN user_profiles st ON st.user_id = b.student_id
   WHERE sl.tutor_id = ?
     AND UPPER(TRIM(b.booking_status)) = 'PENDING'
   ORDER BY sl.`date` ASC, sl.`time` ASC, b.booking_id DESC"
);
if ($stmtPendingList) {
  mysqli_stmt_bind_param($stmtPendingList, 'i', $tutorId);
  mysqli_stmt_execute($stmtPendingList);
  $pendingRequests = mysqli_fetch_all(mysqli_stmt_get_result($stmtPendingList), MYSQLI_ASSOC);
  mysqli_stmt_close($stmtPendingList);
}

/* 4. Senarai Upcoming / Confirmed Sessions */
$upcomingSessions = [];
$stmtUpcomingList = mysqli_prepare(
  $conn,
  "SELECT b.booking_id,
          st.full_name,
          st.contact_info,
          st.matric_no,
          sub.subject_code,
          sub.subject_name,
          sl.`date`,
          sl.`time`,
          b.booking_status
   FROM booking_attendance b
   JOIN subject_timeslots sl ON sl.slot_id = b.slot_id
   JOIN subject sub ON sub.subject_id = sl.subject_id
   JOIN user_profiles st ON st.user_id = b.student_id
   WHERE sl.tutor_id = ?
     AND UPPER(TRIM(b.booking_status)) IN ('CONFIRMED', 'BOOKED')
   ORDER BY sl.`date` ASC, sl.`time` ASC, b.booking_id DESC"
);
if ($stmtUpcomingList) {
  mysqli_stmt_bind_param($stmtUpcomingList, 'i', $tutorId);
  mysqli_stmt_execute($stmtUpcomingList);
  $upcomingSessions = mysqli_fetch_all(mysqli_stmt_get_result($stmtUpcomingList), MYSQLI_ASSOC);
  mysqli_stmt_close($stmtUpcomingList);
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

    <a class="logout" href="../logout.php">⇥ Log out</a>
  </aside>

  <div class="wrap">
    <header class="top">
      <button class="menu" type="button" aria-label="Menu">☰</button>

      <input type="search" id="tutorSearch" placeholder="Search students, bookings, or tutoring sessions...">

      <div class="me">
        <span class="av">
          <?= htmlspecialchars($initials) ?>
        </span>
        <div>
          <b>
            <?= htmlspecialchars($tutorName) ?>
          </b><br>
          <small>Tutor ·
            <?= htmlspecialchars($tutorMatric) ?>
          </small>
        </div>
      </div>
    </header>

    <main>
      <div class="title">
        <div>
          <small class="eyebrow">TUTOR PORTAL</small>
          <h1>Welcome back,
            <?= htmlspecialchars($tutorName) ?>!
          </h1>
          <p>Manage your tutoring activities, verify students, and schedule sessions.</p>
        </div>

        <span class="tag green">● Peer Tutor Active</span>
      </div>

      <section class="card note-card">
        <i class="ico blue">📖</i>
        <div>
          <small class="eyebrow">CURRENT TERM DIRECTIVE</small>
          <b>Active Tutoring Period · PeerLearn Session Guidelines</b><br>
          <small>All confirmed sessions follow the PeerLearn attendance policy.</small>
        </div>
        <a href="#" data-msg="Official guidelines are provided by the programme coordinator.">Official Guidelines ›</a>
      </section>

      <div class="grid c4">
        <div class="card stat">
          <i class="blue">♙</i>
          <div>
            <small>Total Students</small>
            <strong>
              <?= str_pad((string) $totalStudentsCount, 2, '0', STR_PAD_LEFT) ?>
            </strong>
            <small>Active student network</small>
          </div>
        </div>

        <div class="card stat">
          <i class="green">▦</i>
          <div>
            <small>Upcoming Sessions</small>
            <strong id="kpiUpcoming">
              <?= str_pad((string) $upcomingCount, 2, '0', STR_PAD_LEFT) ?>
            </strong>
            <small>Confirmed tutoring sessions</small>
          </div>
        </div>

        <div class="card stat">
          <i class="amber">◷</i>
          <div>
            <small>Pending Booking Requests</small>
            <strong id="kpiPending">
              <?= str_pad((string) $pendingCount, 2, '0', STR_PAD_LEFT) ?>
            </strong>
            <small>Awaiting your review</small>
          </div>
        </div>

        <div class="card stat">
          <i class="blue">✓</i>
          <div>
            <small>Completed Sessions</small>
            <strong>
              <?= str_pad((string) $completedCount, 2, '0', STR_PAD_LEFT) ?>
            </strong>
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
          <span class="tag blue" id="pendingBadge">
            <?= $pendingCount ?> pending
          </span>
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
                <th>Action</th>
              </tr>
            </thead>
            <tbody>
              <?php if (empty($pendingRequests)): ?>
                <tr>
                  <td colspan="6">No pending booking requests at the moment.</td>
                </tr>
              <?php else: ?>
                <?php foreach ($pendingRequests as $req):
                  $studentLabel = $req['full_name'] ?: ($req['contact_info'] ?: 'Student');
                  $sParts = preg_split('/\s+/', trim($studentLabel)) ?: ['ST'];
                  $sInit = strtoupper(
                    substr($sParts[0], 0, 1) .
                    (count($sParts) > 1 ? substr($sParts[count($sParts) - 1], 0, 1) : '')
                  );
                  $dateFmt = date('d M Y', strtotime((string) $req['date']));
                  $timeFmt = substr((string) $req['time'], 0, 5);
                  $searchText = strtolower(
                    $studentLabel . ' ' .
                    ($req['matric_no'] ?? '') . ' ' .
                    ($req['subject_code'] ?? '') . ' ' .
                    ($req['subject_name'] ?? '') . ' ' .
                    $dateFmt . ' ' .
                    $timeFmt
                  );
                  ?>
                  <tr data-search="<?= htmlspecialchars($searchText) ?>">
                    <td>
                      <div class="who">
                        <span class="pav">
                          <?= htmlspecialchars($sInit) ?>
                        </span>
                        <b>
                          <?= htmlspecialchars($studentLabel) ?>
                        </b>
                      </div>
                    </td>
                    <td>
                      <?= htmlspecialchars($req['matric_no'] ?? '-') ?>
                    </td>
                    <td>
                      <b>
                        <?= htmlspecialchars($req['subject_code'] ?? '') ?>
                      </b><br>
                      <small>
                        <?= htmlspecialchars($req['subject_name'] ?? '') ?>
                      </small>
                    </td>
                    <td>
                      <?= htmlspecialchars($dateFmt) ?>
                    </td>
                    <td>
                      <?= htmlspecialchars($timeFmt) ?>
                    </td>
                    <td>
                      <div class="tbl-actions">
                        <a class="btn ghost sm" href="bookings.php?id=<?= (int) $req['booking_id'] ?>">View Details</a>
                      </div>
                    </td>
                  </tr>
                <?php endforeach; ?>
              <?php endif; ?>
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
          <a href="schedule.php">MANAGE SCHEDULE ›</a>
        </div>

        <div class="scroll">
          <table data-searchable id="upcomingTable">
            <thead>
              <tr>
                <th>Student</th>
                <th>Subject Module</th>
                <th>Session Date</th>
                <th>Time Window</th>
                <th>Confirmation Status</th>
              </tr>
            </thead>
            <tbody>
              <?php if (empty($upcomingSessions)): ?>
                <tr>
                  <td colspan="5">No upcoming sessions found.</td>
                </tr>
              <?php else: ?>
                <?php foreach ($upcomingSessions as $ses):
                  $studentLabel = $ses['full_name'] ?: ($ses['contact_info'] ?: 'Student');
                  $dateFmt = date('d M Y', strtotime((string) $ses['date']));
                  $timeFmt = substr((string) $ses['time'], 0, 5);
                  $searchText = strtolower(
                    $studentLabel . ' ' .
                    ($ses['matric_no'] ?? '') . ' ' .
                    ($ses['subject_code'] ?? '') . ' ' .
                    ($ses['subject_name'] ?? '') . ' ' .
                    $dateFmt . ' ' .
                    $timeFmt
                  );
                  ?>
                  <tr data-search="<?= htmlspecialchars($searchText) ?>">
                    <td>
                      <b>
                        <?= htmlspecialchars($studentLabel) ?>
                      </b><br>
                      <small>
                        <?= htmlspecialchars($ses['matric_no'] ?? '-') ?>
                      </small>
                    </td>
                    <td>
                      <b>
                        <?= htmlspecialchars($ses['subject_code'] ?? '') ?>
                      </b><br>
                      <small>
                        <?= htmlspecialchars($ses['subject_name'] ?? '') ?>
                      </small>
                    </td>
                    <td>
                      <?= htmlspecialchars($dateFmt) ?>
                    </td>
                    <td>
                      <?= htmlspecialchars($timeFmt) ?>
                    </td>
                    <td><span class="tag green">●
                        <?= htmlspecialchars($ses['booking_status']) ?>
                      </span></td>
                  </tr>
                <?php endforeach; ?>
              <?php endif; ?>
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
            <a class="qa-item" href="schedule.php">
              <b>Manage Schedule</b>
              <small>Review availability and upcoming tutoring slots.</small>
              <span>Open schedule ›</span>
            </a>
            <a class="qa-item" href="profile.php">
              <b>Manage Tutor Profile</b>
              <small>Review your academic and tutoring information.</small>
              <span>Open profile ›</span>
            </a>
            <a class="qa-item" href="materials.php">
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
                <b>Pending requests</b>
                <small>
                  <?= $pendingCount ?> booking request(s) awaiting review.
                </small>
              </div>
              <small>Now</small>
            </li>
            <li>
              <div>
                <b>Upcoming sessions</b>
                <small>
                  <?= $upcomingCount ?> session(s) scheduled.
                </small>
              </div>
              <small>Now</small>
            </li>
            <li>
              <div>
                <b>Completed sessions</b>
                <small>
                  <?= $completedCount ?> session(s) completed.
                </small>
              </div>
              <small>Now</small>
            </li>
          </ul>
        </section>
      </div>

      <a class="card guide" href="#" data-msg="Guidelines are provided by the programme coordinator.">
        <i class="ico blue">📖</i>
        <div>
          <b>PeerLearn Official Tutor Guidelines</b><br>
          <small>Review attendance, conduct, booking, and academic support requirements.</small>
        </div>
        <span>View Official Guidelines ›</span>
      </a>

      <footer>
        &copy; 2026 PeerLearn · Tutor Portal
      </footer>
    </main>
  </div>

  <div class="toast" role="status"></div>

  <script src="../assets/js/tutor.js" defer></script>
  <script>
    (function () {
      const searchInput = document.getElementById('tutorSearch');

      function showToast(msg) {
        const toast = document.querySelector('.toast');
        if (!toast) return;
        toast.textContent = msg;
        toast.classList.add('show');
        setTimeout(() => toast.classList.remove('show'), 2200);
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