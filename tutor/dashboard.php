<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/slot_functions.php';
require_once __DIR__ . '/../includes/avatar_helper.php';
$authUserId = (int) require_tutor();

/* Selesaikan pemetaan user_id (cth. 23) ke subject_timeslots.tutor_id (cth. 2) */
$tutorId = $authUserId;
if (
  $stmtMap = mysqli_prepare(
    $conn,
    "SELECT tutor_id FROM tutor WHERE user_id = ? LIMIT 1"
  )
) {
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
$avatarUrl = $authUserId > 0
  ? peerlearn_get_avatar_url($authUserId, '../uploads/avatars/')
  : null;

$nameParts = preg_split('/\s+/', trim($tutorName)) ?: ['TU'];
$initials = strtoupper(
  substr($nameParts[0], 0, 1) .
  (count($nameParts) > 1 ? substr($nameParts[count($nameParts) - 1], 0, 1) : '')
);

/* Kira completed session, pending booking request, upcoming session and total students */
$slotSummary = getSlotSummary($conn, $tutorId);

$completedCount = 0;
$stmtCompletedCount = mysqli_prepare(
  $conn,
  "SELECT COUNT(*) AS total
     FROM booking_attendance b
     JOIN subject_timeslots s1 ON s1.slot_id = b.slot_id
     WHERE s1.tutor_id = ?
       AND (
         UPPER(TRIM(b.booking_status)) = 'COMPLETED'
         OR UPPER(TRIM(COALESCE(b.attendance_status, ''))) = 'VERIFIED'
       )"
);
if ($stmtCompletedCount) {
  mysqli_stmt_bind_param($stmtCompletedCount, 'i', $tutorId);
  mysqli_stmt_execute($stmtCompletedCount);
  $rowCompleted = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtCompletedCount));
  $completedCount = (int) ($rowCompleted['total'] ?? 0);
  mysqli_stmt_close($stmtCompletedCount);
}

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
  <link rel="stylesheet" href="../assets/css/tutor_dashboard.css?v=2">
  <link rel="stylesheet" href="../assets/css/dark-mode.css">
  <style>
    html body .wrap header.top .top-right-tools button#notifBell,
    html body .wrap header.top .top-right-tools .notif-bell {
      position: relative !important;
      display: inline-flex !important;
      align-items: center !important;
      justify-content: center !important;
      width: 38px !important;
      height: 36px !important;
      min-width: 38px !important;
      padding: 0 !important;
      border-radius: 10px !important;
      border: 1px solid #e2e8f0 !important;
      background: #f8fafc !important;
      color: #f59e0b !important;
      overflow: visible !important;
    }

    html body .wrap header.top .top-right-tools #notifBell .notif-count,
    html body .wrap header.top .top-right-tools .notif-bell .notif-count {
      position: absolute !important;
      top: -6px !important;
      right: -6px !important;
      left: auto !important;
      margin: 0 !important;
      min-width: 18px !important;
      height: 18px !important;
      padding: 0 4px !important;
      border-radius: 999px !important;
      background: #ef4444 !important;
      color: #ffffff !important;
      font-size: 10px !important;
      font-weight: 700 !important;
      line-height: 18px !important;
      text-align: center !important;
      box-shadow: 0 0 0 2px #ffffff !important;
    }


    /* For the icon */
    .card.stat i svg {
      width: 19px;
      height: 19px;
      display: block;
    }

    /* Icon for the tutor workspace and real-time audit log */
    .section-icon svg,
    .qa-figma-ico svg,
    .feed-figma-ico svg {
      width: 20px;
      height: 20px;
      display: block;
    }

    /* Dashboard table pagination (Pending Booking Requests & Upcoming Sessions) */
    #pendingPager,
    #upcomingPager {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 12px;
      margin-top: 14px;
      padding-top: 14px;
      border-top: 1px solid #e5e7eb;
    }

    #pendingPageIndicator,
    #upcomingPageIndicator {
      font-size: 13px;
      color: #6b7280;
      white-space: nowrap;
    }

    #pendingPaginationButtons,
    #upcomingPaginationButtons {
      display: inline-flex;
      align-items: center;
      gap: 8px;
    }

    #pendingPager .page-btn,
    #upcomingPager .page-btn {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      min-width: 34px;
      height: 34px;
      padding: 0 10px;
      border: 1px solid #d1d5db;
      border-radius: 8px;
      background: #ffffff;
      color: #111827;
      font-size: 13px;
      font-weight: 600;
      line-height: 1;
      cursor: pointer;
      transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease;
    }

    #pendingPager .page-btn:hover:not(.active),
    #upcomingPager .page-btn:hover:not(.active) {
      background: #f3f4f6;
      border-color: #9ca3af;
    }

    #pendingPager .page-btn.active,
    #upcomingPager .page-btn.active {
      background: #1d4ed8;
      border-color: #1d4ed8;
      color: #ffffff;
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

     <button type="button" class="help-box dark-mode-toggle" id="darkModeToggle" aria-label="Toggle dark mode">
  <span class="dark-mode-icon" id="darkModeIcon">🌙</span>
  <span class="dark-mode-text">
    <span class="dark-mode-title" id="darkModeTitle">Dark Mode</span>
    <span class="dark-mode-sub" id="darkModeSub">Switch to dark theme</span>
  </span>
  <span class="dark-mode-switch">
    <span class="dark-mode-knob"></span>
  </span>
</button>


    <a class="logout" href="../logout.php">⇥ Log out</a>
  </aside>

  <div class="wrap">
    <header class="top">
      <button class="menu" type="button" aria-label="Menu">☰</button>
      <div class="top-right-tools">
        <button type="button" class="notif-bell" id="notifBell" aria-label="Notifications">
          🔔
          <span class="notif-count">3</span>
        </button>

        <div class="me">
          <?php if ($avatarUrl !== null): ?>
            <img class="av" src="<?= htmlspecialchars($avatarUrl, ENT_QUOTES, 'UTF-8') ?>"
              alt="<?= htmlspecialchars($tutorName, ENT_QUOTES, 'UTF-8') ?>"
              style="width:36px;height:36px;border-radius:50%;object-fit:cover;flex:0 0 36px;">
          <?php else: ?>
            <span class="av">
              <?= htmlspecialchars($initials) ?>
            </span>
          <?php endif; ?>
          <div>
            <b>
              <?= htmlspecialchars($tutorName) ?>
            </b><br>
            <small>
              <?= htmlspecialchars(preg_replace('/^ID\s*#?\s*/i', 'ID # ', trim((string) $tutorMatric)), ENT_QUOTES, 'UTF-8') ?>
              • Peer Tutor Active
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
          <i class="blue">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"
              stroke-linejoin="round">
              <circle cx="9" cy="8" r="3" />
              <path d="M3 20v-2a6 6 0 0 1 12 0v2" />
              <path d="M16 5.5a3 3 0 0 1 0 5.5" />
              <path d="M18 14a5 5 0 0 1 3 4.5V20" />
            </svg>
          </i>
          <div>
            <small>Total Students</small>
            <strong>
              <?= str_pad((string) $totalStudentsCount, 2, '0', STR_PAD_LEFT) ?>
            </strong>
            <small>Active student network</small>
          </div>
        </div>

        <div class="card stat">
          <i class="green">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"
              stroke-linejoin="round">
              <rect x="3" y="5" width="18" height="16" rx="2" />
              <path d="M7 3v4M17 3v4M3 10h18" />
              <circle cx="12" cy="15" r="3" />
              <path d="M12 13.5V15l1 1" />
            </svg>
          </i>
          <div>
            <small>Upcoming Sessions</small>
            <strong id="kpiUpcoming">
              <?= str_pad((string) $upcomingCount, 2, '0', STR_PAD_LEFT) ?>
            </strong>
            <small>Confirmed tutoring sessions</small>
          </div>
        </div>
        <div class="card stat">
          <i class="amber">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"
              stroke-linejoin="round">
              <circle cx="12" cy="12" r="9" />
              <path d="M12 7v5l3 2" />
              <path d="M16.5 3.8 19 4l-.2 2.5" />
            </svg>
          </i>
          <div>
            <small>Pending Booking Requests</small>
            <strong id="kpiPending">
              <?= str_pad((string) $pendingCount, 2, '0', STR_PAD_LEFT) ?>
            </strong>
            <small>Awaiting your review</small>
          </div>
        </div>

        <div class="card stat">
          <i class="blue">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"
              stroke-linejoin="round">
              <rect x="3" y="5" width="18" height="16" rx="2" />
              <path d="M7 3v4M17 3v4M3 10h18" />
              <path d="m8 15 2.5 2.5L16 12" />
            </svg>
          </i>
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
          <?php $pendingTotalPages = max(1, (int) ceil(count($pendingRequests) / 5)); ?>
          <div class="pager" id="pendingPager" <?= empty($pendingRequests) ? ' style="display:none;"' : '' ?>>
            <span id="pendingPageIndicator">Page 1 of <?= $pendingTotalPages ?></span>
            <div class="page-btns" id="pendingPaginationButtons"></div>
          </div>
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
                      <?= htmlspecialchars($timeWindow) ?>
                    </td>
                    <td><span class="venue-cell">⌖
                        <?= htmlspecialchars($venueLabel !== '' ? $venueLabel : 'UMPSA Library') ?>
                      </span></td>
                    <td><span class="tag green">●
                        <?= htmlspecialchars($statusText) ?>
                      </span></td>
                  </tr>
                <?php endforeach; ?>
              <?php endif; ?>
            </tbody>
          </table>
          <?php $upcomingTotalPages = max(1, (int) ceil(count($upcomingSessions) / 5)); ?>
          <div class="pager" id="upcomingPager" <?= empty($upcomingSessions) ? ' style="display:none;"' : '' ?>>
            <span id="upcomingPageIndicator">Page 1 of <?= $upcomingTotalPages ?></span>
            <div class="page-btns" id="upcomingPaginationButtons"></div>
          </div>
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
              <span class="qa-figma-ico">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"
                  stroke-linejoin="round">
                  <rect x="3" y="5" width="18" height="16" rx="2" />
                  <path d="M7 3v4M17 3v4M3 10h18" />
                  <circle cx="12" cy="15" r="3" />
                  <path d="M12 13.5V15l1.5 1" />
                </svg>
              </span>
              <div class="qa-figma-body">
                <b>Manage Schedule</b>
                <small>Review availability and upcoming tutoring slots.</small>
                <span class="qa-figma-link">Open schedule ›</span>
              </div>
            </a>
            <a class="qa-figma-item" href="profile.php">
              <span class="qa-figma-ico">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"
                  stroke-linejoin="round">
                  <circle cx="12" cy="8" r="4" />
                  <path d="M4 21v-2a8 8 0 0 1 16 0v2" />
                </svg>
              </span>
              <div class="qa-figma-body">
                <b>Manage Tutor Profile</b>
                <small>Review your academic and tutoring information.</small>
                <span class="qa-figma-link">Open profile ›</span>
              </div>
            </a>
            <a class="qa-figma-item" href="materials.php">
              <span class="qa-figma-ico">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"
                  stroke-linejoin="round">
                  <path d="M12 7v14" />
                  <path d="M12 7C9 4.5 5 4 3 5v14c3-1 6-.5 9 2" />
                  <path d="M12 7c3-2.5 7-3 9-2v14c-3-1-6-.5-9 2" />
                  <path d="M6 9h3M6 12h3M15 9h3M15 12h3" />
                </svg>
              </span>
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
                <span class="feed-figma-ico">
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"
                    stroke-linejoin="round">
                    <circle cx="12" cy="12" r="9" />
                    <path d="M12 7v5l3 2" />
                  </svg>
                </span>
                <div>
                  <b>Pending booking requests</b>
                  <small>
                    <?= $pendingCount ?> booking request(s) awaiting review.
                  </small>
                </div>
              </div>
              <span class="feed-figma-time">Now</span>
            </li>
            <li>
              <div class="feed-figma-left">
                <span class="feed-figma-ico">
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"
                    stroke-linejoin="round">
                    <rect x="3" y="5" width="18" height="16" rx="2" />
                    <path d="M7 3v4M17 3v4M3 10h18" />
                    <path d="m8 15 2.5 2.5L16 12" />
                  </svg>
                </span>
                <div>
                  <b>Upcoming sessions</b>
                  <small>
                    <?= $upcomingCount ?> session(s) scheduled.
                  </small>
                </div>
              </div>
              <span class="feed-figma-time">Now</span>
            </li>
            <li>
              <div class="feed-figma-left">
                <span class="feed-figma-ico">
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"
                    stroke-linejoin="round">
                    <rect x="5" y="3" width="14" height="18" rx="2" />
                    <path d="M9 8h6M9 12h3" />
                    <path d="m9 16 2 2 4-4" />
                  </svg>
                </span>
                <div>
                  <b>Completed sessions</b>
                  <small>
                    <?= $completedCount ?> session(s) completed.
                  </small>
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
        &copy; 2026 PeerLearn · Universiti Malaysia Pahang Al-Sultan Abdullah (UMPSA)
      </footer>
    </main>
  </div>

  <div class="toast" role="status"></div>

  <script src="../assets/js/tutor.js" defer></script>
  <script>
    (function () {
      function showToast(msg) {
        const toast = document.querySelector('.toast');
        if (!toast) return;
        toast.textContent = msg;
        toast.classList.add('show');
        setTimeout(() => toast.classList.remove('show'), 2200);
      }

      document.querySelectorAll('[data-msg]').forEach((el) => {
        el.addEventListener('click', function (e) {
          e.preventDefault();
          showToast(this.dataset.msg || '');
        });
      });
    })();
  </script>
  <script>
    (function () {
      const PER_PAGE = 5;

      function initTablePager({
        tableId,
        indicatorId,
        buttonsId,
        pagerId
      }) {
        const tbody = document.querySelector(`#${tableId} tbody`);
        const indicator = document.getElementById(indicatorId);
        const wrap = document.getElementById(buttonsId);
        const pager = document.getElementById(pagerId);
        if (!tbody || !wrap) return;

        let currentPage = 1;

        function render() {
          const rows = Array.from(tbody.querySelectorAll('tr')).filter(
            (tr) => !tr.querySelector('td[colspan]')
          );
          const totalPages = Math.max(1, Math.ceil(rows.length / PER_PAGE));
          currentPage = Math.min(Math.max(1, currentPage), totalPages);

          const start = (currentPage - 1) * PER_PAGE;
          const end = start + PER_PAGE;

          rows.forEach((tr, i) => {
            tr.style.display = i >= start && i < end ? '' : 'none';
          });

          if (pager) pager.style.display = rows.length === 0 ? 'none' : '';
          if (indicator) indicator.textContent = `Page ${currentPage} of ${totalPages}`;

          wrap.innerHTML = '';

          for (let p = 1; p <= totalPages; p++) {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'page-btn' + (p === currentPage ? ' active' : '');
            btn.dataset.page = String(p);
            btn.textContent = String(p);
            btn.addEventListener('click', () => {
              currentPage = p;
              render();
            });
            wrap.appendChild(btn);
          }
        }

        render();
      }

      initTablePager({
        tableId: 'pendingTable',
        indicatorId: 'pendingPageIndicator',
        buttonsId: 'pendingPaginationButtons',
        pagerId: 'pendingPager',
      });

      initTablePager({
        tableId: 'upcomingTable',
        indicatorId: 'upcomingPageIndicator',
        buttonsId: 'upcomingPaginationButtons',
        pagerId: 'upcomingPager',
      });
    })();
  </script>
  <script src="../assets/js/darkmode.js"></script>
</body>

</html>