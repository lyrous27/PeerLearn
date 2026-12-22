<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/slot_functions.php';
$authUserId = (int) require_tutor();

/* Selesaikan pemetaan user_id (cth. 23) ke subject_timeslots.tutor_id (cth. 2) */
$tutorId = $authUserId;
if ($stmtMap = mysqli_prepare(
  $conn,
  "SELECT tutor_id FROM tutor WHERE user_id = ? LIMIT 1"
)) {
  mysqli_stmt_bind_param($stmtMap, 'i', $authUserId);
  if (mysqli_stmt_execute($stmtMap)) {
    $resMap = mysqli_stmt_get_result($stmtMap);
    $rowMap = $resMap ? mysqli_fetch_assoc($resMap) : null;
    $mappedId = (int) ($rowMap['tutor_id'] ?? 0);
    if ($mappedId > 0 && ($chk = mysqli_prepare($conn, "SELECT COUNT(*) AS cnt FROM subject_timeslots WHERE tutor_id = ?"))) {
      mysqli_stmt_bind_param($chk, 'i', $authUserId);
      mysqli_stmt_execute($chk);
      $cntAuth = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($chk))['cnt'] ?? 0);

      mysqli_stmt_bind_param($chk, 'i', $mappedId);
      mysqli_stmt_execute($chk);
      $cntMapped = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($chk))['cnt'] ?? 0);
      mysqli_stmt_close($chk);

      if ($cntAuth === 0 && $cntMapped > 0) {
        $tutorId = $mappedId;
      }
    }
  }
  mysqli_stmt_close($stmtMap);
}

/* ambik data tutor dlm db */
$tutorProfile = getMyProfile($conn, $authUserId);
$tutorName = $tutorProfile['full_name'] ?? ($tutorProfile['contact_info'] ?? 'Tutor');
$tutorMatric = $tutorProfile['matric_no'] ?? ('ID #' . $authUserId);

$nameParts = preg_split('/\s+/', trim($tutorName)) ?: ['TU'];
$initials = strtoupper(
  substr($nameParts[0], 0, 1) .
    (count($nameParts) > 1 ? substr($nameParts[count($nameParts) - 1], 0, 1) : '')
);

/* Kira completed session, pending booking request, upcoming session and total students */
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

/* Senarai Upcoming / Confirmed Sessions */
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
          sl.end_time,
          sl.venue,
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
  <style>
    header.top {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 16px;
    }

    .section-head {
      display: flex;
      align-items: flex-start;
      gap: 14px;
    }

    .section-icon {
      width: 42px;
      height: 42px;
      border-radius: 12px;
      background: #eef4ff;
      color: #2563eb;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      font-size: 18px;
      flex-shrink: 0;
    }

    .venue-cell {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      color: #475569;
      font-size: 13px;
    }

    .qa-figma {
      display: flex;
      flex-direction: column;
      gap: 12px;
    }

    .qa-figma-item {
      display: flex;
      align-items: flex-start;
      gap: 14px;
      padding: 16px 18px;
      border: 1px solid #e2e8f0;
      border-radius: 14px;
      background: #ffffff;
      text-decoration: none;
      color: inherit;
      transition: border-color 0.15s ease, box-shadow 0.15s ease;
    }

    .qa-figma-item:hover {
      border-color: #bfdbfe;
      box-shadow: 0 4px 14px rgba(15, 23, 42, 0.05);
    }

    .qa-figma-ico {
      width: 40px;
      height: 40px;
      border-radius: 10px;
      background: #eef4ff;
      color: #2563eb;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      font-size: 16px;
      flex-shrink: 0;
    }

    .qa-figma-body {
      display: flex;
      flex-direction: column;
      gap: 3px;
    }

    .qa-figma-body b {
      font-size: 14px;
      color: #0f172a;
    }

    .qa-figma-body small {
      color: #64748b;
      font-size: 12.5px;
    }

    .qa-figma-link {
      margin-top: 4px;
      font-size: 12.5px;
      font-weight: 600;
      color: #2563eb;
    }

    .feed-figma {
      list-style: none;
      padding: 0;
      margin: 0;
      display: flex;
      flex-direction: column;
      gap: 10px;
    }

    .feed-figma li {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 12px;
      padding: 12px 14px;
      border: 1px solid #eef2f7;
      border-radius: 12px;
      background: #f8fafc;
    }

    .feed-figma-left {
      display: flex;
      align-items: center;
      gap: 12px;
    }

    .feed-figma-ico {
      width: 34px;
      height: 34px;
      border-radius: 9px;
      background: #eef4ff;
      color: #2563eb;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      font-size: 14px;
      flex-shrink: 0;
    }

    .feed-figma li b {
      display: block;
      font-size: 13.5px;
      color: #0f172a;
    }

    .feed-figma li small {
      color: #64748b;
      font-size: 12px;
    }

    .feed-figma-time {
      color: #94a3b8;
      font-size: 11.5px;
      white-space: nowrap;
    }

    .guide-figma {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 16px;
      text-decoration: none;
      color: inherit;
    }

    .guide-figma-left {
      display: flex;
      align-items: center;
      gap: 14px;
    }

    .guide-figma-cta {
      color: #2563eb;
      font-weight: 600;
      font-size: 13px;
      white-space: nowrap;
    }
  </style>
</head>

<body>
  <aside class="side">
    <div class="brand">
      <img src="../assets/images/logo.jpeg" alt="PeerLearn">
    </div>

    <small>TUTOR NAVIGATION</small>

    <nav>
      <a href="dashboard.php" class="active"><i>▦</i>Dashboard</a>
      <a href="profile.php"><i>☺</i>Manage Tutor Profile</a>
      <a href="schedule.php"><i>◷</i>Manage Schedule</a>
      <a href="bookings.php"><i>▤</i>Manage Bookings</a>
      <a href="attendance.php"><i>✓</i>Attendance Management</a>
      <a href="materials.php"><i>📄</i>Learning Materials</a>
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
          <table id="pendingTable">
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
                  $timeFmt = date('g:i A', strtotime((string) $req['time']));
                ?>
                  <tr>
                    <td>
                      <div class="who">
                        <span class="pav"><?= htmlspecialchars($sInit) ?></span>
                        <b><?= htmlspecialchars($studentLabel) ?></b>
                      </div>
                    </td>
                    <td><?= htmlspecialchars($req['matric_no'] ?? '-') ?></td>
                    <td>
                      <b><?= htmlspecialchars($req['subject_code'] ?? '') ?></b><br>
                      <small><?= htmlspecialchars($req['subject_name'] ?? '') ?></small>
                    </td>
                    <td><?= htmlspecialchars($dateFmt) ?></td>
                    <td><?= htmlspecialchars($timeFmt) ?></td>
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
          <table id="upcomingTable">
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
              <?php if (empty($upcomingSessions)): ?>
                <tr>
                  <td colspan="6">No upcoming sessions found.</td>
                </tr>
              <?php else: ?>
                <?php foreach ($upcomingSessions as $ses):
                  $studentLabel = $ses['full_name'] ?: ($ses['contact_info'] ?: 'Student');
                  $dateFmt = date('d M Y', strtotime((string) $ses['date']));
                  $startFmt = date('g:i A', strtotime((string) $ses['time']));
                  $endFmt = !empty($ses['end_time']) ? date('g:i A', strtotime((string) $ses['end_time'])) : '';
                  $timeWindow = $endFmt ? ($startFmt . ' – ' . $endFmt) : $startFmt;
                  $venueLabel = trim((string) ($ses['venue'] ?? 'UMPSA Library'));
                  $statusText = ucfirst(strtolower((string) ($ses['booking_status'] ?? 'Confirmed')));
                ?>
                  <tr>
                    <td>
                      <b><?= htmlspecialchars($studentLabel) ?></b><br>
                      <small><?= htmlspecialchars($ses['matric_no'] ?? '-') ?></small>
                    </td>
                    <td>
                      <b><?= htmlspecialchars($ses['subject_code'] ?? '') ?></b><br>
                      <small><?= htmlspecialchars($ses['subject_name'] ?? '') ?></small>
                    </td>
                    <td><?= htmlspecialchars($dateFmt) ?></td>
                    <td><?= htmlspecialchars($timeWindow) ?></td>
                    <td><span class="venue-cell">⌖ <?= htmlspecialchars($venueLabel !== '' ? $venueLabel : 'UMPSA Library') ?></span></td>
                    <td><span class="tag green">● <?= htmlspecialchars($statusText) ?></span></td>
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
            <div class="section-head">
              <span class="section-icon">✦</span>
              <div>
                <small class="eyebrow">TUTOR WORKSPACE</small>
                <h2>Quick Actions</h2>
              </div>
            </div>
          </div>

          <div class="qa-figma">
            <a class="qa-figma-item" href="schedule.php">
              <span class="qa-figma-ico">◷</span>
              <div class="qa-figma-body">
                <b>Manage Schedule</b>
                <small>Review availability and upcoming tutoring slots.</small>
                <span class="qa-figma-link">Open schedule ›</span>
              </div>
            </a>
            <a class="qa-figma-item" href="profile.php">
              <span class="qa-figma-ico">☺</span>
              <div class="qa-figma-body">
                <b>Manage Tutor Profile</b>
                <small>Review your academic and tutoring information.</small>
                <span class="qa-figma-link">Open profile ›</span>
              </div>
            </a>
            <a class="qa-figma-item" href="materials.php">
              <span class="qa-figma-ico">📄</span>
              <div class="qa-figma-body">
                <b>Manage Learning Materials</b>
                <small>Upload and organise resources for your students.</small>
                <span class="qa-figma-link">Open materials ›</span>
              </div>
            </a>
          </div>
        </section>

        <section class="card">
          <div class="card-h">
            <div class="section-head">
              <span class="section-icon">〰</span>
              <div>
                <small class="eyebrow">REAL-TIME AUDIT LOG</small>
                <h2>Recent Activities</h2>
              </div>
            </div>
            <span class="tag green">● Live</span>
          </div>

          <ul class="feed-figma">
            <li>
              <div class="feed-figma-left">
                <span class="feed-figma-ico">◷</span>
                <div>
                  <b>Pending booking requests</b>
                  <small><?= $pendingCount ?> booking request(s) awaiting review.</small>
                </div>
              </div>
              <span class="feed-figma-time">Now</span>
            </li>
            <li>
              <div class="feed-figma-left">
                <span class="feed-figma-ico">✓</span>
                <div>
                  <b>Upcoming sessions</b>
                  <small><?= $upcomingCount ?> session(s) scheduled.</small>
                </div>
              </div>
              <span class="feed-figma-time">Now</span>
            </li>
            <li>
              <div class="feed-figma-left">
                <span class="feed-figma-ico">▤</span>
                <div>
                  <b>Completed sessions</b>
                  <small><?= $completedCount ?> session(s) completed.</small>
                </div>
              </div>
              <span class="feed-figma-time">Now</span>
            </li>
          </ul>
        </section>
      </div>

      <a class="card guide-figma" href="#" data-msg="Guidelines are provided by the programme coordinator.">
        <div class="guide-figma-left">
          <i class="ico blue">📖</i>
          <div>
            <b>UMPSA PeerLearn Official Tutor Guidelines</b><br>
            <small>Review attendance, conduct, booking, and academic support requirements.</small>
          </div>
        </div>
        <span class="guide-figma-cta">View Official Guidelines ›</span>
      </a>

      <footer>
        &copy; 2026 PeerLearn · Tutor Portal
      </footer>
    </main>
  </div>

  <div class="toast" role="status"></div>

  <script src="../assets/js/tutor.js" defer></script>
  <script>
    (function() {
      function showToast(msg) {
        const toast = document.querySelector('.toast');
        if (!toast) return;
        toast.textContent = msg;
        toast.classList.add('show');
        setTimeout(() => toast.classList.remove('show'), 2200);
      }

      document.querySelectorAll('[data-msg]').forEach((el) => {
        el.addEventListener('click', function(e) {
          e.preventDefault();
          showToast(this.dataset.msg || '');
        });
      });
    })();
  </script>
</body>

</html>