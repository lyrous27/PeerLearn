<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../config/db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit();
}

$studentId = (int) $_SESSION['user_id'];

$studentProfile = [];
$profStmt = $conn->prepare("SELECT full_name, matric_no, faculty, programme, semester FROM user_profiles WHERE user_id = ? LIMIT 1");
if ($profStmt) {
    $profStmt->bind_param('i', $studentId);
    $profStmt->execute();
    $profRes = $profStmt->get_result();
    if ($profRes && $profRow = $profRes->fetch_assoc()) {
        $studentProfile = $profRow;
    }
    $profStmt->close();
}

$studentName    = trim((string) ($studentProfile['full_name'] ?? ''));
$studentMatric  = trim((string) ($studentProfile['matric_no'] ?? ''));
$studentSem    = trim((string) ($studentProfile['semester'] ?? ''));
$studentFaculty = trim((string) ($studentProfile['faculty'] ?? ''));
$studentProg    = trim((string) ($studentProfile['programme'] ?? ''));

$bookings = [];
$counts = [
    'total'     => 0,
    'pending'   => 0,
    'confirmed' => 0,
    'completed' => 0,
    'cancelled' => 0,
];
$subjectOptions = [];

$sql = "SELECT
            ba.booking_id,
            ba.slot_id,
            ba.booking_status,
            ba.attendance_status,
            ba.payment_status,
            s.tutor_id,
            s.subject_id,
            s.date,
            s.time,
            s.end_time,
            s.venue,
            sub.subject_code,
            sub.subject_name,
            up.full_name AS tutor_name
        FROM booking_attendance ba
        INNER JOIN subject_timeslots s ON s.slot_id = ba.slot_id
        LEFT JOIN subject sub ON sub.subject_id = s.subject_id
        LEFT JOIN user_profiles up ON up.user_id = s.tutor_id
        WHERE ba.student_id = ?
        ORDER BY ba.booking_id DESC";

$stmt = $conn->prepare($sql);
if ($stmt) {
    $stmt->bind_param('i', $studentId);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $bookings[] = $row;
        $counts['total']++;

        $st = strtoupper(trim((string) ($row['booking_status'] ?? '')));
        if ($st === 'PENDING') {
            $counts['pending']++;
        } elseif ($st === 'CONFIRMED') {
            $counts['confirmed']++;
        } elseif ($st === 'COMPLETED') {
            $counts['completed']++;
        } elseif ($st === 'CANCELLED') {
            $counts['cancelled']++;
        }

        $code = trim((string) ($row['subject_code'] ?? ''));
        if ($code !== '' && !in_array($code, $subjectOptions, true)) {
            $subjectOptions[] = $code;
        }
    }
    $stmt->close();

    $subjects = [];

    // 1. Pull subjects from the `subject` table using $conn (mysqli)
    if (isset($conn) && $conn instanceof mysqli) {
        $resSubj = $conn->query("SELECT subject_code, subject_name FROM subject ORDER BY subject_code ASC");
        if ($resSubj) {
            while ($rowSubj = $resSubj->fetch_assoc()) {
                $subjects[] = $rowSubj;
            }
            $resSubj->free();
        }
    }

    // 2. Fallback to subjects already present in $bookings if needed
    if (empty($subjects) && !empty($bookings) && is_array($bookings)) {
        $seenCodes = [];
        foreach ($bookings as $b) {
            $code = trim((string) (($b['subject_code'] ?? $b['code'] ?? '')));
            $name = trim((string) (($b['subject_name'] ?? $b['subject_title'] ?? $b['name'] ?? '')));
            if ($code === '' || isset($seenCodes[$code])) {
                continue;
            }
            $seenCodes[$code] = true;
            $subjects[] = [
                'subject_code' => $code,
                'subject_name' => $name,
            ];
        }
    }
}

?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PeerLearn | My Bookings</title>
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
            <a href="bookings.php" class="active"><i>▤</i>My Bookings</a>
            <a href="attendance.php"><i>▯</i>Attendance &amp; Learning Materials</a>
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
                    <small class="eyebrow">BOOKING MANAGEMENT</small>
                    <h1>My Bookings</h1>
                    <p>
                        Review your tutoring requests, session details, and current
                        booking status.
                    </p>
                </div>

                <span class="chip">Semester <?= htmlspecialchars($studentSem !== '' ? $studentSem : '-', ENT_QUOTES, 'UTF-8') ?> · 2026/2027</span>
            </div>

            <section class="card">
                <div class="card-h">
                    <div>
                        <small class="eyebrow">STUDENT INFORMATION</small>
                        <h2><?= htmlspecialchars($studentName !== '' ? $studentName : 'Student', ENT_QUOTES, 'UTF-8') ?></h2>
                    </div>
                </div>

                <p>
                    <?= htmlspecialchars($studentMatric !== '' ? $studentMatric : '-', ENT_QUOTES, 'UTF-8') ?> · Universiti Malaysia Pahang Al-Sultan Abdullah · Semester <?= htmlspecialchars($studentSem !== '' ? $studentSem : '-', ENT_QUOTES, 'UTF-8') ?>, 2026/2027
                </p>
            </section>

            <div class="grid c4">
                <div class="card stat">
                    <i class="blue">▤</i>
                    <div>
                        <small>Total Bookings</small>
                        <strong><?= (int) $counts['total'] ?></strong>
                        <small>All booking records</small>
                    </div>
                </div>

                <div class="card stat">
                    <i class="amber">◷</i>
                    <div>
                        <small>Pending Bookings</small>
                        <strong><?= (int) $counts['pending'] ?></strong>
                        <small>Awaiting tutor review</small>
                    </div>
                </div>

                <div class="card stat">
                    <i class="blue">✓</i>
                    <div>
                        <small>Confirmed Bookings</small>
                        <strong><?= (int) $counts['confirmed'] ?></strong>
                        <small>Ready for your session</small>
                    </div>
                </div>

                <div class="card stat">
                    <i class="green">✓</i>
                    <div>
                        <small>Completed Bookings</small>
                        <strong><?= (int) $counts['completed'] ?></strong>
                        <small>Sessions completed</small>
                    </div>
                </div>
            </div>

            <section class="card">
                <div class="card-h">
                    <div>
                        <small class="eyebrow">BOOKING STATUS FILTERS</small>
                        <h2>Filter booking records</h2>
                    </div>

                    <div class="pills">
                        <button type="button" class="btn pill on" data-s="All">All</button>
                        <button type="button" class="btn pill" data-s="Pending">Pending</button>
                        <button type="button" class="btn pill" data-s="Confirmed">Confirmed</button>
                        <button type="button" class="btn pill" data-s="Completed">Completed</button>
                        <button type="button" class="btn pill" data-s="Cancelled">Cancelled</button>
                    </div>
                </div>

                <div class="filters">
                    <input type="search" id="bSearch" placeholder="Search by booking ID, subject code or subject...">

                    <label>
                        Subject
                        <select id="subjectFilter" name="subject" class="input">
                            <option value="">All subjects</option>
                            <?php foreach ((array) ($subjects ?? []) as $subj): ?>
                                <?php
                                $subjCode = trim((string) (($subj['subject_code'] ?? $subj['code'] ?? '')));
                                $subjName = trim((string) (($subj['subject_name'] ?? $subj['name'] ?? '')));
                                if ($subjCode === '') continue;
                                $optionLabel = $subjName !== '' ? ($subjCode . ' · ' . $subjName) : $subjCode;
                                ?>
                                <option value="<?= htmlspecialchars($subjCode, ENT_QUOTES, 'UTF-8') ?>">
                                    <?= htmlspecialchars($optionLabel, ENT_QUOTES, 'UTF-8') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                </div>
            </section>

            <div class="grid c21">
                <section class="card">
                    <div class="card-h">
                        <div>
                            <small class="eyebrow">BOOKING SEARCH AND FILTER</small>
                            <h2>Booking Records Table</h2>
                        </div>
                    </div>

                    <div class="scroll">
                        <table id="bookings">
                            <thead>
                                <tr>
                                    <th>Booking ID</th>
                                    <th>Subject</th>
                                    <th>Session date</th>
                                    <th>Time / duration</th>
                                    <th>Status</th>
                                    <th></th>
                                </tr>
                            </thead>

                            <tbody>
                                <?php if (empty($bookings)): ?>
                                    <tr>
                                        <td colspan="6" style="text-align:center;padding:24px;color:var(--muted);">
                                            No booking records found yet.
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($bookings as $b): ?>
                                        <?php
                                        $bookingId   = (int) ($b['booking_id'] ?? 0);
                                        $displayId   = 'PL-2026-' . str_pad((string) $bookingId, 3, '0', STR_PAD_LEFT);
                                        $code        = trim((string) ($b['subject_code'] ?? ''));
                                        $name        = trim((string) ($b['subject_name'] ?? ''));
                                        $courseLabel = trim($code . ($name !== '' ? ' · ' . $name : ''));

                                        $rawDate  = trim((string) ($b['date'] ?? ''));
                                        $tsDate   = $rawDate !== '' ? strtotime($rawDate) : false;
                                        $dateText = $tsDate ? date('d M Y', $tsDate) : $rawDate;
                                        $dayText  = $tsDate ? date('l', $tsDate) : '';

                                        $rawStart  = trim((string) ($b['time'] ?? ''));
                                        $rawEnd    = trim((string) ($b['end_time'] ?? ''));
                                        $tsStart   = $rawStart !== '' ? strtotime($rawStart) : false;
                                        $tsEnd     = $rawEnd !== '' ? strtotime($rawEnd) : false;
                                        $startText = $tsStart ? date('g:i A', $tsStart) : $rawStart;
                                        $endText   = $tsEnd ? date('g:i A', $tsEnd) : $rawEnd;

                                        $mins = ($tsStart && $tsEnd && $tsEnd > $tsStart) ? (int) round(($tsEnd - $tsStart) / 60) : 0;
                                        $durText = $mins > 0 ? $mins . ' minutes' : '';

                                        $timeRange = trim($startText . ($endText !== '' ? ' - ' . $endText : ''));
                                        $dataTime  = trim($timeRange . ($durText !== '' ? ' · ' . $durText : ''));
                                        $dataDate  = trim($dateText . ($dayText !== '' ? ' · ' . $dayText : ''));

                                        $statusRaw   = trim((string) ($b['booking_status'] ?? 'Pending'));
                                        $statusUpper = strtoupper($statusRaw);
                                        $statusLabel = ucfirst(strtolower($statusRaw));

                                        $tagClass = 'amber';
                                        if ($statusUpper === 'CONFIRMED') {
                                            $tagClass = 'green';
                                        } elseif ($statusUpper === 'COMPLETED') {
                                            $tagClass = 'blue';
                                        } elseif ($statusUpper === 'CANCELLED') {
                                            $tagClass = 'red';
                                        }
                                        ?>
                                        <tr data-id="<?= htmlspecialchars($displayId, ENT_QUOTES, 'UTF-8') ?>"
                                            data-course="<?= htmlspecialchars($courseLabel, ENT_QUOTES, 'UTF-8') ?>"
                                            data-code="<?= htmlspecialchars($code, ENT_QUOTES, 'UTF-8') ?>"
                                            data-date="<?= htmlspecialchars($dataDate, ENT_QUOTES, 'UTF-8') ?>"
                                            data-time="<?= htmlspecialchars($dataTime, ENT_QUOTES, 'UTF-8') ?>"
                                            data-status="<?= htmlspecialchars($statusLabel, ENT_QUOTES, 'UTF-8') ?>">
                                            <td><b><?= htmlspecialchars($displayId, ENT_QUOTES, 'UTF-8') ?></b></td>
                                            <td><b><?= htmlspecialchars($code, ENT_QUOTES, 'UTF-8') ?></b><br><small><?= htmlspecialchars($name, ENT_QUOTES, 'UTF-8') ?></small></td>
                                            <td><?= htmlspecialchars($dateText, ENT_QUOTES, 'UTF-8') ?><br><small><?= htmlspecialchars($dayText, ENT_QUOTES, 'UTF-8') ?></small></td>
                                            <td><?= htmlspecialchars($timeRange, ENT_QUOTES, 'UTF-8') ?><br><small><?= htmlspecialchars($durText, ENT_QUOTES, 'UTF-8') ?></small></td>
                                            <td><span class="tag <?= $tagClass ?>"><?= htmlspecialchars($statusLabel, ENT_QUOTES, 'UTF-8') ?></span></td>
                                            <td>
                                                <button type="button" class="btn ghost view">View details</button>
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
                            <small class="eyebrow">SELECTED RECORD</small>
                            <h2>Booking Details Panel</h2>
                        </div>

                        <span class="tag" id="dStatus"></span>
                    </div>

                    <div class="box">
                        <small>Assigned Peer Tutor</small><br>
                        <b>Muhammad Faris Bin Hasbullah</b>
                    </div>

                    <ul class="list">
                        <li>
                            <small>Booking ID</small>
                            <b id="dId"></b>
                        </li>
                        <li>
                            <small>Course / Subject</small>
                            <b id="dCourse"></b>
                        </li>
                        <li>
                            <small>Session Date</small>
                            <b id="dDate"></b>
                        </li>
                        <li>
                            <small>Session Time &amp; Duration</small>
                            <b id="dTime"></b>
                        </li>
                        <li>
                            <small>Confirmed Venue</small>
                            <b id="dVen">UMPSA Library</b>
                        </li>
                        <li>
                            <small>Tutor Rate</small>
                            <b id="dRate">RM 25.00 / hour</b>
                        </li>
                    </ul>

                    <div class="steps" id="life">
                        <span>Request submitted</span>
                        <span>Tutor review</span>
                        <span>Booking confirmed</span>
                        <span>Session completed</span>
                    </div>

                    <div class="notice">
                        <b>Cancellation Policy Notice</b><br>
                        Cancellation requests must be submitted at least 2 days before the session and are subject to
                        tutor approval.
                    </div>

                    <button type="button" class="btn danger wide" id="cancel">
                        ✕ Request Cancellation
                    </button>

                    <div class="grid c2">
                        <button type="button" class="btn ghost">
                            Download Slip
                        </button>

                        <button type="button" class="btn ghost" onclick="window.print()">
                            Print Details
                        </button>
                    </div>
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