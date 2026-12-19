<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../config/db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit();
}

$studentId = (int)($_SESSION['user_id'] ?? 0);

// Handle AJAX Check-In / Check-Out updates
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax_action'])) {
    header('Content-Type: application/json; charset=utf-8');
    $action = strtolower(trim((string)$_POST['ajax_action']));
    $bookingId = (int)($_POST['booking_id'] ?? 0);

    if ($bookingId <= 0 || !in_array($action, ['check_in', 'check_out'], true)) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Invalid action or booking.']);
        exit;
    }

    $nextStatus = $action === 'check_in' ? 'CHECKED_IN' : 'CHECKED_OUT';
    $stmt = $conn->prepare(
        "UPDATE booking_attendance
         SET attendance_status = ?
         WHERE booking_id = ? AND student_id = ?"
    );
    if (!$stmt) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => 'Database prepare failed.']);
        exit;
    }
    $stmt->bind_param('sii', $nextStatus, $bookingId, $studentId);
    $ok = $stmt->execute();
    $stmt->close();

    if (!$ok) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => 'Failed to save attendance.']);
        exit;
    }

    echo json_encode(['ok' => true, 'status' => $nextStatus]);
    exit;
}

// Active or upcoming session for My Session panel
$activeSession = null;
$activeSql = "
    SELECT ba.booking_id, ba.booking_status, ba.attendance_status,
           s.date, s.time, s.end_time, s.venue,
           sub.subject_code, sub.subject_name,
           up.full_name AS tutor_name
    FROM booking_attendance ba
    INNER JOIN subject_timeslots s ON s.slot_id = ba.slot_id
    LEFT JOIN subject sub ON sub.subject_id = s.subject_id
    LEFT JOIN user_profiles up ON up.user_id = s.tutor_id
    WHERE ba.student_id = ?
      AND (
        s.date = CURDATE()
        OR ba.booking_status IN ('CONFIRMED', 'CANCEL_REQUESTED')
      )
    ORDER BY
      CASE
        WHEN s.date = CURDATE()
         AND (
           (s.end_time > s.time AND CURTIME() BETWEEN s.time AND s.end_time)
           OR (s.end_time <= s.time AND (CURTIME() >= s.time OR CURTIME() <= s.end_time))
         ) THEN 0
        WHEN s.date = CURDATE() THEN 1
        WHEN s.date > CURDATE() THEN 2
        ELSE 3
      END ASC,
      s.date ASC,
      s.time ASC
    LIMIT 1
";
if ($stmt = $conn->prepare($activeSql)) {
    $stmt->bind_param('i', $studentId);
    $stmt->execute();
    $res = $stmt->get_result();
    $activeSession = ($res ? $res->fetch_assoc() : null) ?: null;
    $stmt->close();
}

$studentSemester = null;
if (!empty($studentId) && ($stmtSem = $conn->prepare("SELECT semester FROM user_profiles WHERE user_id = ? LIMIT 1"))) {
    $stmtSem->bind_param('i', $studentId);
    $stmtSem->execute();
    $resSem = $stmtSem->get_result();
    if ($rowSem = $resSem->fetch_assoc()) {
        $studentSemester = $rowSem['semester'];
    }
    $stmtSem->close();
}

// Past / history rows
$historyRows = [];
$histSql = "
    SELECT ba.booking_id, ba.attendance_status,
           s.date, s.time, s.end_time,
           sub.subject_code, sub.subject_name
    FROM booking_attendance ba
    INNER JOIN subject_timeslots s ON s.slot_id = ba.slot_id
    INNER JOIN subject sub ON sub.subject_id = s.subject_id
    WHERE ba.student_id = ?
    ORDER BY s.date DESC, s.time DESC
    LIMIT 20
";
if ($stmt = $conn->prepare($histSql)) {
    $stmt->bind_param('i', $studentId);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $historyRows[] = $row;
    }
    $stmt->close();
}

?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PeerLearn | Attendance &amp; Learning Materials</title>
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

        <small>STUDENT NAVIGATION</small>

        <nav>
            <a href="dashboard.php"><i>▦</i>Dashboard</a>
            <a href="tutor-profile.php"><i>♙</i>Tutor Profile</a>
            <a href="schedule.php"><i>◷</i>Available Schedule</a>
            <a href="bookings.php"><i>▤</i>My Bookings</a>
            <a href="attendance.php" class="active"><i>▯</i>Attendance &amp; Learning Materials</a>
            <a href="feedback.php"><i>✎</i>Feedback</a>
            <a href="profile.php"><i>☺</i>My Profile</a>
        </nav>

        <div class="help-box">
            <b>Need help?</b><br>
            Visit student support
        </div>

        <a class="logout" href="../login.php">⇥ Log out</a>
    </aside>

    <div class="wrap">
        <?php require_once __DIR__ . '/../includes/student_header.php'; ?>

        <main>
            <div class="title">
                <div>
                    <small class="eyebrow">STUDENT LEARNING WORKSPACE</small>
                    <h1>Attendance &amp; Learning Materials</h1>
                    <p>Manage your tutoring session attendance and access learning materials.</p>
                </div>
                <!-- For the semester database key in automatically inside the attendance.php interface !-->
                <?php
                $semNum = $studentSemester ?? ($activeSession['student_semester'] ?? null);
                $semesterChip = ($semNum !== null && $semNum !== '')
                    ? 'Semester ' . (int)$semNum . ' · 2026/2027'
                    : 'Semester · Unassigned';
                ?>
                <span class="chip"><?= htmlspecialchars($semesterChip, ENT_QUOTES, 'UTF-8') ?></span>
            </div>

            <div class="tabs2">
                <button type="button" class="btn pill on" data-tab="att">
                    Session Attendance Management
                </button>
                <button type="button" class="btn pill" data-tab="mat">
                    Learning Materials Repository
                </button>
            </div>

            <div id="att">
                <?php
                $bookingId    = (int)($activeSession['booking_id'] ?? 0);
                $attUpper     = strtoupper((string)($activeSession['attendance_status'] ?? ''));
                $isCheckedIn  = in_array($attUpper, ['CHECKED_IN', 'CHECKED_OUT', 'VERIFIED', 'PRESENT'], true);
                $isCheckedOut = in_array($attUpper, ['CHECKED_OUT', 'VERIFIED', 'PRESENT'], true);
                $isVerified   = in_array($attUpper, ['VERIFIED', 'PRESENT'], true);

                $attLabel = $isCheckedOut ? 'Checked Out' : ($isCheckedIn ? 'Checked In' : 'Not Checked In');
                $attClass = $isCheckedOut ? 'tag green' : ($isCheckedIn ? 'tag blue' : 'tag');

                $dateTs   = !empty($activeSession['date']) ? strtotime((string)$activeSession['date']) : false;
                $dateText = $dateTs ? date('d M Y', $dateTs) : '-';
                $dayText  = $dateTs ? date('l', $dateTs) : '-';

                $startTs = !empty($activeSession['time']) ? strtotime((string) $activeSession['time']) : false;
                $endTs   = !empty($activeSession['end_time']) ? strtotime((string) $activeSession['end_time']) : false;
                $endTsAdj = $endTs;
                if ($startTs && $endTs && $endTsAdj <= $startTs) {
                    $endTsAdj += 86400; // 12:00 AM next day
                }
                $timeText = ($startTs && $endTs)
                    ? date('g:i A', $startTs) . ' - ' . date('g:i A', $endTs)
                    : ($startTs ? date('g:i A', $startTs) : '-');
                $durText = ($startTs && $endTs)
                    ? (int) round(($endTsAdj - $startTs) / 60) . ' minutes'
                    : '-';

                $nowTs = time();
                $sessionDate = (string) ($activeSession['date'] ?? '');
                $startDt = ($sessionDate && $startTs) ? strtotime($sessionDate . ' ' . date('H:i:s', $startTs)) : false;
                $endDt   = ($sessionDate && $endTs)   ? strtotime($sessionDate . ' ' . date('H:i:s', $endTs))   : false;

                if ($startDt && $endDt && $endDt <= $startDt) {
                    $endDt += 86400;
                }

                $sessionPhase = 'none';
                $phaseBanner  = 'No active class right now.';
                if ($startDt && $endDt) {
                    if ($nowTs < $startDt) {
                        $sessionPhase = 'upcoming';
                        $phaseBanner  = 'Upcoming class — check-in opens closer to start time.';
                    } elseif ($nowTs <= $endDt) {
                        $sessionPhase = 'live';
                        $phaseBanner  = 'Class in progress — confirm your attendance.';
                    } else {
                        $sessionPhase = 'ended';
                        $phaseBanner  = 'Scheduled class time has ended.';
                    }
                }

                $inDisabled  = ($bookingId <= 0 || $isCheckedIn) ? 'disabled' : '';
                $outDisabled = ($bookingId <= 0 || !$isCheckedIn || $isCheckedOut) ? 'disabled' : '';
                ?>

                <section class="card session-phase-<?= htmlspecialchars($sessionPhase, ENT_QUOTES, 'UTF-8') ?>" data-session-phase="<?= htmlspecialchars($sessionPhase, ENT_QUOTES, 'UTF-8') ?>">
                    <div class="card-h">
                        <div>
                            <small class="eyebrow">PART 1 · ACTIVE SESSION PANEL</small>
                            <h2>My Session</h2>
                        </div>
                        <span class="<?= $attClass ?>" id="attStatus"><?= htmlspecialchars($attLabel, ENT_QUOTES, 'UTF-8') ?></span>
                    </div>

                    <div class="phase-banner phase-<?= htmlspecialchars($sessionPhase, ENT_QUOTES, 'UTF-8') ?>">
                        <?= htmlspecialchars($phaseBanner, ENT_QUOTES, 'UTF-8') ?>
                    </div>

                    <?php if (!$activeSession): ?>
                        <div class="box">
                            <small>NO ACTIVE SESSION</small><br>
                            <b>You have no confirmed upcoming session.</b><br>
                            <small>Book a tutoring slot from Available Schedule to check in.</small>
                        </div>
                    <?php else: ?>
                        <div class="box">
                            <small>SUBJECT NAME</small><br>
                            <b><?= htmlspecialchars((string)($activeSession['subject_name'] ?? '-'), ENT_QUOTES, 'UTF-8') ?></b><br>
                            <small><?= htmlspecialchars((string)($activeSession['subject_code'] ?? ''), ENT_QUOTES, 'UTF-8') ?></small>
                        </div>

                        <div class="grid c4">
                            <style>
                                #att .grid.c4 {
                                    display: grid;
                                    grid-template-columns: repeat(4, minmax(0, 1fr));
                                    gap: 12px;
                                    align-items: stretch;
                                }

                                #att .grid.c4>.box {
                                    height: 100%;
                                    box-sizing: border-box;
                                }

                                #att .phase-banner {
                                    margin: 0 0 12px;
                                    padding: 8px 12px;
                                    border-radius: 8px;
                                    font-size: 13px;
                                    font-weight: 500;
                                    border: 1px solid #d0d7de;
                                    background: #f6f8fa;
                                    color: #24292f;
                                }

                                #att .phase-upcoming {
                                    background: #eff6ff;
                                    border-color: #bfdbfe;
                                    color: #1d4ed8;
                                }

                                #att .phase-live {
                                    background: #ecfdf5;
                                    border-color: #a7f3d0;
                                    color: #047857;
                                }

                                #att .phase-ended {
                                    background: #f4f4f5;
                                    border-color: #d4d4d8;
                                    color: #52525b;
                                }

                                #att .card.session-phase-live {
                                    border-color: #10b981;
                                }

                                #att .card.session-phase-ended {
                                    opacity: 0.94;
                                }
                            </style>
                            <div class="box">
                                <small>ASSIGNED TUTOR</small><br>
                                <b><?= htmlspecialchars((string)($activeSession['tutor_name'] ?? 'Assigned Tutor'), ENT_QUOTES, 'UTF-8') ?></b><br>
                                <small>Peer Tutor</small>
                            </div>

                            <div class="box">
                                <small>DATE</small><br>
                                <b><?= htmlspecialchars($dateText, ENT_QUOTES, 'UTF-8') ?></b><br>
                                <small><?= htmlspecialchars($dayText, ENT_QUOTES, 'UTF-8') ?></small>
                            </div>

                            <div class="box">
                                <small>TIME & DURATION</small><br>
                                <b><?= htmlspecialchars($timeText, ENT_QUOTES, 'UTF-8') ?></b><br>
                                <small><?= htmlspecialchars($durText, ENT_QUOTES, 'UTF-8') ?></small>
                            </div>

                            <div class="box">
                                <small>VENUE</small><br>
                                <b><?= htmlspecialchars((string)($activeSession['venue'] ?? '-'), ENT_QUOTES, 'UTF-8') ?></b><br>
                                <small>In-person session</small>
                            </div>
                        </div>
                    <?php endif; ?>

                    <!-- This for the Student Check-In, Student Check-Out and Tutor Verification !-->
                    <?php
                    $st = strtoupper((string)($activeSession['attendance_status'] ?? 'PENDING'));

                    $activeDateRaw  = (string)($activeSession['date'] ?? $activeSession['slot_date'] ?? $activeSession['session_date'] ?? '');
                    $activeStartRaw = (string)($activeSession['time'] ?? $activeSession['start_time'] ?? '00:00:00');
                    $activeStartTs  = $activeDateRaw !== '' ? strtotime(trim("$activeDateRaw $activeStartRaw")) : false;
                    $isPastDue      = $activeStartTs && (time() > ($activeStartTs + 1800)); // 30-min grace
                    $isMissedSession = in_array($st, ['ABSENT', 'MISSED'], true) || ($st === 'PENDING' && $isPastDue);

                    if ($isMissedSession) {
                        $st         = 'ABSENT';
                        $step1State = '';
                        $step2State = '';
                        $step3State = '';

                        $step1Sub   = 'Session missed';
                        $step2Sub   = 'Unavailable';
                        $step3Sub   = 'Not verified';

                        $line1Done  = false;
                        $line2Done  = false;

                        $inDisabled  = 'disabled';
                        $outDisabled = 'disabled';
                    } else {
                        $step1State = ($st === 'CHECKED_IN' || $st === 'CHECKED_OUT' || !empty($isCheckedIn)) ? 'done' : 'active';
                        $step2State = ($st === 'CHECKED_OUT' || !empty($isCheckedOut)) ? 'done' : (($st === 'CHECKED_IN') ? 'active' : 'upcoming');
                        $step3State = (!empty($isVerified)) ? 'done' : (($st === 'CHECKED_OUT') ? 'active' : 'upcoming');

                        $step1Sub   = ($step1State === 'done') ? 'Completed' : 'Waiting for check-in';
                        $step2Sub   = ($step2State === 'done') ? 'Completed' : (($step2State === 'active') ? 'Ready to check out' : 'Available after session');
                        $step3Sub   = ($step3State === 'done') ? 'Verified' : (($step3State === 'active') ? 'Awaiting tutor verification' : 'Pending session completion');

                        $line1Done  = ($step1State === 'done');
                        $line2Done  = ($step2State === 'done');

                        $inDisabled  = ($step1State === 'done') ? 'disabled' : '';
                        $outDisabled = ($step1State !== 'done' || $step2State === 'done') ? 'disabled' : '';
                    }
                    ?>

                    <div class="steps att-stepper" id="attSteps" data-status="<?= htmlspecialchars($st) ?>">
                        <div class="att-step <?= $step1State ?>" data-step="1">
                            <div class="att-step-circle"><?= $step1State === 'done' ? '✓' : '1' ?></div>
                            <div class="att-step-title">Student Check-In</div>
                            <div class="att-step-sub"><?= htmlspecialchars($step1Sub) ?></div>
                        </div>

                        <div class="att-step-line <?= $line1Done ? 'done' : '' ?>"></div>

                        <div class="att-step <?= $step2State ?>" data-step="2">
                            <div class="att-step-circle"><?= $step2State === 'done' ? '✓' : '2' ?></div>
                            <div class="att-step-title">Student Check-Out</div>
                            <div class="att-step-sub"><?= htmlspecialchars($step2Sub) ?></div>
                        </div>

                        <div class="att-step-line <?= $line2Done ? 'done' : '' ?>"></div>

                        <div class="att-step <?= $step3State ?>" data-step="3">
                            <div class="att-step-circle"><?= $step3State === 'done' ? '✓' : '3' ?></div>
                            <div class="att-step-title">Tutor Verification</div>
                            <div class="att-step-sub"><?= htmlspecialchars($step3Sub) ?></div>
                        </div>
                    </div>

                    <div class="actions">
                        <button type="button" class="btn" id="in" data-booking-id="<?= $bookingId ?>" <?= $inDisabled ?>>✓ Check In</button>
                        <button type="button" class="btn ghost" id="out" data-booking-id="<?= $bookingId ?>" <?= $outDisabled ?>>
                            Check Out
                        </button>
                    </div>
                </section>

                <section class="card">
                    <div class="card-h">
                        <div>
                            <small class="eyebrow">PAST SESSIONS</small>
                            <h2>Attendance History</h2>
                        </div>
                        <span class="tag blue"><?= count($historyRows) ?> <?= count($historyRows) === 1 ? 'session' : 'sessions' ?></span>
                    </div>

                    <div class="scroll">
                        <table id="">
                            <thead>
                                <tr>
                                    <th>Session date</th>
                                    <th>Subject</th>
                                    <th>Check-in time</th>
                                    <th>Check-out time</th>
                                    <th>Attendance status</th>
                                </tr>
                            </thead>

                            <tbody>
                                <?php if (empty($historyRows)): ?>
                                    <tr>
                                        <td colspan="5">No attendance history yet.</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($historyRows as $row): ?>
                                        <?php
                                        $statusUpper = strtoupper(trim((string)($row['attendance_status'] ?? 'PENDING')));
                                        $badgeClass  = 'tag';
                                        $badgeText   = $statusUpper !== '' ? $statusUpper : 'PENDING';

                                        $dateRaw   = (string)($row['date'] ?? $row['slot_date'] ?? $row['session_date'] ?? '');
                                        $startRaw  = (string)($row['time'] ?? $row['start_time'] ?? '00:00:00');
                                        $sessionTs = $dateRaw !== '' ? strtotime(trim("$dateRaw $startRaw")) : false;
                                        $isPastDue = $sessionTs && (time() > ($sessionTs + 1800)); // 30-min grace after start

                                        if ($statusUpper === 'CHECKED_OUT' || $statusUpper === 'VERIFIED' || $statusUpper === 'PRESENT') {
                                            $badgeClass = 'tag green';
                                            $badgeText  = 'Checked Out · Verified';
                                        } elseif ($statusUpper === 'CHECKED_IN') {
                                            $badgeClass = 'tag blue';
                                            $badgeText  = 'Checked In';
                                        } elseif ($statusUpper === 'ABSENT' || $statusUpper === 'MISSED' || ($statusUpper === 'PENDING' && $isPastDue)) {
                                            $badgeClass = 'tag red';
                                            $badgeText  = 'Absent / Missed';
                                        } else {
                                            $badgeClass = 'tag';
                                            $badgeText  = 'PENDING';
                                        }

                                        $dateText     = $dateRaw !== '' ? date('d M Y', strtotime($dateRaw)) : '-';
                                        $checkInText  = (in_array($statusUpper, ['CHECKED_IN', 'CHECKED_OUT', 'VERIFIED', 'PRESENT'], true) && !empty($row['time']))
                                            ? date('g:i A', strtotime((string)$row['time'])) : '-';
                                        $checkOutText = (in_array($statusUpper, ['CHECKED_OUT', 'VERIFIED'], true) && !empty($row['end_time']))
                                            ? date('g:i A', strtotime((string)$row['end_time'])) : '-';
                                        ?>
                                        <tr>
                                            <td><?= htmlspecialchars($dateText, ENT_QUOTES, 'UTF-8') ?></td>
                                            <td>
                                                <b><?= htmlspecialchars((string)($row['subject_code'] ?? ''), ENT_QUOTES, 'UTF-8') ?></b><br>
                                                <small><?= htmlspecialchars((string)($row['subject_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?></small>
                                            </td>
                                            <td><?= htmlspecialchars($checkInText, ENT_QUOTES, 'UTF-8') ?></td>
                                            <td><?= htmlspecialchars($checkOutText, ENT_QUOTES, 'UTF-8') ?></td>
                                            <td><span class="<?= htmlspecialchars($badgeClass, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($badgeText, ENT_QUOTES, 'UTF-8') ?></span></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </section>
            </div>

            <div id="mat" hidden>
                <section class="card">
                    <div class="card-h">
                        <div>
                            <small class="eyebrow">PART 2</small>
                            <h2>Learning Materials Repository</h2>
                        </div>
                    </div>

                    <ul class="list">
                        <li>
                            <div>
                                <b>Algebra revision notes.pdf</b><br>
                                <small>BUM1113 · Elementary Mathematics</small>
                            </div>
                            <button type="button" class="btn ghost"
                                data-msg="Sample file only. Downloads need the backend.">
                                Download
                            </button>
                        </li>

                        <li>
                            <div>
                                <b>Functions practice set.pdf</b><br>
                                <small>BUM1223 · Basic Mathematics</small>
                            </div>
                            <button type="button" class="btn ghost"
                                data-msg="Sample file only. Downloads need the backend.">
                                Download
                            </button>
                        </li>

                        <li>
                            <div>
                                <b>Forces and motion slides.pptx</b><br>
                                <small>BSP1123 · Physics</small>
                            </div>
                            <button type="button" class="btn ghost"
                                data-msg="Sample file only. Downloads need the backend.">
                                Download
                            </button>
                        </li>
                    </ul>
                </section>
            </div>

            <footer>
                &copy; 2026 PeerLearn · Universiti Malaysia Pahang Al-Sultan Abdullah (UMPSA)
            </footer>
        </main>
    </div>

    <div class="toast" role="status"></div>

    <script src="../assets/js/student.js"></script>
</body>

</html>