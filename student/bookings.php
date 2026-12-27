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
//  Student request to cancel booking (awaits tutor approval)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['ajax_action'] ?? '') === 'request_cancel') {
    header('Content-Type: application/json; charset=utf-8');

    $bookingId = (int) ($_POST['booking_id'] ?? 0);
    $reason    = trim((string) ($_POST['reason'] ?? ''));

    if ($bookingId <= 0) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Invalid booking ID']);
        exit;
    }

    $chkSql = '
        SELECT ba.booking_id, ba.booking_status, s.date AS session_date
        FROM booking_attendance ba
        INNER JOIN subject_timeslots s ON s.slot_id = ba.slot_id
        WHERE ba.booking_id = ? AND ba.student_id = ?
        LIMIT 1';
    $chkStmt = $conn->prepare($chkSql);
    if (!$chkStmt) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => 'DB prepare failed']);
        exit;
    }
    $chkStmt->bind_param('ii', $bookingId, $studentId);
    $chkStmt->execute();
    $bookingRow = $chkStmt->get_result()->fetch_assoc();
    $chkStmt->close();

    if (!$bookingRow) {
        http_response_code(404);
        echo json_encode(['ok' => false, 'error' => 'Booking not found']);
        exit;
    }

    $currentStatus = strtoupper(trim((string) $bookingRow['booking_status']));
    if (in_array($currentStatus, ['CANCELLED', 'COMPLETED', 'CANCEL_REQUESTED'], true)) {
        http_response_code(409);
        echo json_encode(['ok' => false, 'error' => 'Booking cannot be requested for cancellation']);
        exit;
    }

    $sessionTs = strtotime((string) $bookingRow['session_date'] . ' 00:00:00');
    $cutoffTs  = strtotime('+2 days 00:00:00');
    if ($sessionTs !== false && $sessionTs < $cutoffTs) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Cancellation requests must be submitted at least 2 days before the session']);
        exit;
    }

    $newStatus = 'CANCEL_REQUESTED';
    $updStmt = $conn->prepare('UPDATE booking_attendance SET booking_status = ? WHERE booking_id = ? AND student_id = ?');
    if (!$updStmt) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => 'Update prepare failed']);
        exit;
    }
    $updStmt->bind_param('sii', $newStatus, $bookingId, $studentId);
    $ok = $updStmt->execute();
    $updStmt->close();

    echo json_encode(['ok' => $ok, 'status' => $newStatus]);
    exit;
}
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
            up.full_name AS tutor_name,
            t.hourly_rate AS tutor_rate
        FROM booking_attendance ba
        INNER JOIN subject_timeslots s ON s.slot_id = ba.slot_id
        LEFT JOIN subject sub ON sub.subject_id = s.subject_id
        LEFT JOIN user_profiles up ON up.user_id = s.tutor_id
        LEFT JOIN tutor t ON t.user_id = s.tutor_id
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
        <link rel="stylesheet" href="../assets/css/student.css?v=<?= (int) (is_file(__DIR__ . '/../assets/css/student.css') ? filemtime(__DIR__ . '/../assets/css/student.css') : 0) ?>">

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
                                        } elseif ($statusUpper === 'CANCEL_REQUESTED') {
                                            $statusLabel = 'Cancel requested';
                                            $tagClass = 'amber';
                                        }
                                        ?>
                                        <tr
                                            data-booking-id="<?= $bookingId ?>"
                                            data-raw-date="<?= htmlspecialchars($rawDate, ENT_QUOTES, 'UTF-8') ?>"
                                            data-id="<?= htmlspecialchars($displayId, ENT_QUOTES, 'UTF-8') ?>"
                                            data-course="<?= htmlspecialchars($courseLabel, ENT_QUOTES, 'UTF-8') ?>"
                                            data-code="<?= htmlspecialchars($code, ENT_QUOTES, 'UTF-8') ?>"
                                            data-date="<?= htmlspecialchars($dataDate, ENT_QUOTES, 'UTF-8') ?>"
                                            data-time="<?= htmlspecialchars($dataTime, ENT_QUOTES, 'UTF-8') ?>"
                                            data-status="<?= htmlspecialchars($statusLabel, ENT_QUOTES, 'UTF-8') ?>"
                                            data-tutor="<?= htmlspecialchars(trim((string) ($b['tutor_name'] ?? 'Assigned Tutor')), ENT_QUOTES, 'UTF-8') ?>"
                                            data-venue="<?= htmlspecialchars(trim((string) ($b['venue'] ?? '-')), ENT_QUOTES, 'UTF-8') ?>"
                                            data-rate="<?= htmlspecialchars(trim((string) ($b['tutor_rate'] ?? '')), ENT_QUOTES, 'UTF-8') ?>"
                                            data-mins="<?= (int) ($mins ?? 0) ?>">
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
                </section>

                <section class="card" id="printDetailsCard">
                    <div class="card-h">
                        <div>
                            <small class="eyebrow">SELECTED RECORD</small>
                            <h2>Booking Details Panel</h2>
                        </div>

                        <span class="tag" id="dStatus"></span>
                    </div>

                    <div class="box">
                        <small>Assigned Peer Tutor</small><br>
                        <b id="dTutor">-</b>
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
                        <b>🕒 Cancellation Policy Notice</b><br>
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

    <style>
        @media print {
            @page {
                size: A4 portrait;
                margin: 12mm;
            }

            /* Hide all elements by default in print mode */
            body * {
                display: none !important;
            }

            /* Restore visibility and layout only along the path to #printDetailsCard */
            html,
            body,
            body:has(#printDetailsCard) .wrap,
            body:has(#printDetailsCard) main,
            body:has(#printDetailsCard) .grid.c21 {
                display: block !important;
                width: 100% !important;
                max-width: 100% !important;
                margin: 0 !important;
                padding: 0 !important;
                background: #ffffff !important;
            }

            #printDetailsCard,
            #printDetailsCard * {
                display: revert !important;
            }

            /* Keep action buttons hidden when printing */
            #printDetailsCard #cancel,
            #printDetailsCard .grid.c2,
            #printDetailsCard button {
                display: none !important;
            }

            /* Format the Booking Details Panel cleanly for printing */
            #printDetailsCard {
                display: block !important;
                width: 100% !important;
                max-width: 100% !important;
                box-shadow: none !important;
                border: 1px solid #e5e7eb !important;
                padding: 20px !important;
                page-break-inside: avoid;
                break-inside: avoid;
            }

            /* Align each list item so label is on the left and value is on the right */
            #printDetailsCard ul.list {
                display: block !important;
                list-style: none !important;
                margin: 12px 0 !important;
                padding: 0 !important;
            }

            #printDetailsCard ul.list li {
                display: flex !important;
                justify-content: space-between !important;
                align-items: center !important;
                gap: 16px !important;
                padding: 10px 0 !important;
                border-bottom: 1px solid #eef0f3 !important;
            }

            #printDetailsCard ul.list li small {
                text-align: left !important;
                flex: 0 0 auto !important;
            }

            #printDetailsCard ul.list li b {
                text-align: right !important;
                margin-left: auto !important;
            }

            /* Spread lifecycle steps evenly across 4 columns when printing */
            #printDetailsCard #life {
                display: flex !important;
                justify-content: space-between !important;
                align-items: flex-start !important;
                gap: 12px !important;
                margin: 16px 0 !important;
                padding: 12px 0 !important;
                width: 100% !important;
            }

            #printDetailsCard #life span {
                display: flex !important;
                flex-direction: column !important;
                align-items: center !important;
                justify-content: center !important;
                text-align: center !important;
                flex: 1 1 0 !important;
                font-size: 12px !important;
                line-height: 1.3 !important;
            }
        }
    </style>

    <script src="../assets/js/student.js?v=2"></script>
    <script>
        (function() {
            const bookingsTable = document.getElementById("bookings");
            if (!bookingsTable) return;

            const tbody = bookingsTable.querySelector("tbody");
            const searchInput = document.getElementById("bSearch");
            const subjectFilter = document.getElementById("subjectFilter");
            const pills = Array.from(document.querySelectorAll(".pills .btn.pill"));
            const pagerInfo = document.getElementById("pagerInfo");
            const pagerBtns = document.getElementById("pagerBtns");

            const dId = document.getElementById("dId");
            const dCourse = document.getElementById("dCourse");
            const dDate = document.getElementById("dDate");
            const dTime = document.getElementById("dTime");
            const dStatus = document.getElementById("dStatus");
            const dTutor = document.getElementById("dTutor");
            const dVen = document.getElementById("dVen");

            const rows = tbody ? Array.from(tbody.querySelectorAll("tr[data-id]")) : [];
            const perPage = 4;
            let currentPage = 1;
            let activeStatus = "all";
            let currentSlipData = null;

            function showDetails(row) {
                if (!row) return;
                const status = (row.dataset.status || "").trim();

                if (dId) dId.textContent = row.dataset.id || "-";
                if (dCourse) dCourse.textContent = row.dataset.course || "-";
                if (dDate) dDate.textContent = row.dataset.date || "-";
                if (dTime) dTime.textContent = row.dataset.time || "-";
                if (dTutor) dTutor.textContent = row.dataset.tutor || "-";
                if (dVen) dVen.textContent = row.dataset.venue || "-";

                if (dRate) {
                    const rawRate = (row.dataset.rate || "").trim();
                    const mins = Number(row.dataset.mins || 0);
                    const hourly = parseFloat(rawRate.replace(/[^\d.]/g, ""));

                    if (!Number.isFinite(hourly)) {
                        dRate.textContent = rawRate || "-";
                    } else if (mins > 0) {
                        const total = hourly * (mins / 60);
                        dRate.textContent = `RM ${total.toFixed(2)}`;
                    } else {
                        dRate.textContent = `RM ${hourly.toFixed(2)} / hour`;
                    }
                }

                if (dStatus) {
                    dStatus.textContent = status;
                    const s = status.toLowerCase();
                    dStatus.className = "tag " + (
                        s === "confirmed" ? "green" :
                        s === "completed" ? "blue" :
                        s === "cancelled" ? "red" : "amber"
                    );
                    const rawRate = (row.dataset.rate || "").trim();
                    const mins = Number(row.dataset.mins || 0);
                    const hourly = parseFloat(rawRate.replace(/[^\d.]/g, ""));
                    const validRate = Number.isFinite(hourly) ? hourly : 0;
                    const total = mins > 0 ? validRate * (mins / 60) : 0;

                    currentSlipData = {
                        bookingId: (row.dataset.code || row.dataset.id || "-").trim(),
                        course: (row.dataset.course || "-").trim(),
                        tutor: (row.dataset.tutor || "-").trim(),
                        date: (row.dataset.date || "-").trim(),
                        timeAndDuration: (row.dataset.time || "-").trim(),
                        venue: (row.dataset.venue || "-").trim(),
                        rate: validRate,
                        total: total,
                        status: status || "-"
                    };
                }

                // Sync cancellation button state and booking ID with the currently selected row
                const rawStatus = status.toUpperCase();
                const bookingId = Number(row.dataset.bookingId || 0);
                const cancelBtn = document.getElementById("cancel");

                if (cancelBtn) {
                    // Lock cancellation on finalized or already-requested bookings
                    const locked = ["CANCELLED", "COMPLETED", "CANCEL_REQUESTED"].includes(rawStatus);
                    cancelBtn.disabled = locked;
                    cancelBtn.dataset.bookingId = String(bookingId);
                    cancelBtn.textContent = rawStatus === "CANCEL_REQUESTED" ?
                        "Cancellation Pending" :
                        "✕ Request Cancellation";
                }
            }

            function getFilteredRows() {
                const q = searchInput ? searchInput.value.trim().toLowerCase() : "";
                const subRaw = subjectFilter ? subjectFilter.value.trim().toLowerCase() : "";

                return rows.filter(function(row) {
                    const rowId = (row.dataset.id || "").toLowerCase();
                    const rowCode = (row.dataset.code || "").trim().toLowerCase();
                    const rowCourse = (row.dataset.course || "").trim().toLowerCase();
                    const rowStatus = (row.dataset.status || "").trim().toLowerCase();

                    const matchStatus = (activeStatus === "all") || (rowStatus === activeStatus);
                    const matchSubject = !subRaw || rowCode === subRaw || rowCourse.includes(subRaw);
                    const matchSearch = !q || rowId.includes(q) || rowCode.includes(q) || rowCourse.includes(q);

                    return matchStatus && matchSubject && matchSearch;
                });
            }

            // Trigger AJAX cancellation request for the active booking
            const cancelBtn = document.getElementById("cancel");
            if (cancelBtn) {
                cancelBtn.addEventListener("click", function() {
                    if (cancelBtn.disabled) return;
                    const id = Number(cancelBtn.dataset.bookingId || 0);
                    if (!id || typeof window.requestBookingCancellation !== "function") return;
                    window.requestBookingCancellation(id);
                });
            }

            function renderPagination(total, totalPages) {
                if (pagerInfo) {
                    if (total === 0) {
                        pagerInfo.textContent = "Showing 0-0 of 0";
                    } else {
                        const start = (currentPage - 1) * perPage + 1;
                        const end = Math.min(currentPage * perPage, total);
                        pagerInfo.textContent = "Showing " + start + "-" + end + " of " + total;
                    }
                }

                if (!pagerBtns) return;
                pagerBtns.innerHTML = "";
                if (totalPages <= 1) return;

                for (let i = 1; i <= totalPages; i++) {
                    const btn = document.createElement("button");
                    btn.type = "button";
                    btn.className = "btn " + (i === currentPage ? "primary" : "ghost");
                    btn.textContent = String(i);
                    btn.addEventListener("click", function() {
                        currentPage = i;
                        renderTable();
                    });
                    pagerBtns.appendChild(btn);
                }
            }

            function renderTable() {
                const matched = getFilteredRows();
                const total = matched.length;
                const totalPages = Math.max(1, Math.ceil(total / perPage));
                if (currentPage > totalPages) currentPage = totalPages;

                rows.forEach(function(row) {
                    row.style.display = "none";
                });

                const startIdx = (currentPage - 1) * perPage;
                matched.slice(startIdx, startIdx + perPage).forEach(function(row) {
                    row.style.display = "";
                });

                renderPagination(total, totalPages);
            }

            // Status pills (uses .on class and data-s attribute from bookings.php)
            pills.forEach(function(pill) {
                pill.addEventListener("click", function() {
                    pills.forEach(function(p) {
                        p.classList.remove("on");
                    });
                    pill.classList.add("on");
                    activeStatus = (pill.dataset.s || pill.textContent || "all").trim().toLowerCase();
                    currentPage = 1;
                    renderTable();
                });
            });

            // Search & subject dropdown
            if (searchInput) {
                searchInput.addEventListener("input", function() {
                    currentPage = 1;
                    renderTable();
                });
            }
            if (subjectFilter) {
                subjectFilter.addEventListener("change", function() {
                    currentPage = 1;
                    renderTable();
                });
            }

            // Click "View details" button on any row
            if (tbody) {
                tbody.addEventListener("click", function(e) {
                    const btn = e.target.closest(".view");
                    if (!btn) return;
                    showDetails(btn.closest("tr[data-id]"));
                });
            }

            // Initial render + auto-load the first booking into the panel
            renderTable();
            if (rows.length > 0) showDetails(rows[0]);

            document.addEventListener("click", function(e) {
                const slipBtn = e.target.closest("#downloadSlipBtn, button");
                if (!slipBtn) return;
                if (slipBtn.id !== "downloadSlipBtn" && !/download\s*slip/i.test(slipBtn.textContent || "")) {
                    return;
                }
                if (!currentSlipData) return;

                e.preventDefault();

                const slipText = [
                    "PeerLearn UMPSA Booking Slip",
                    `Booking ID: ${currentSlipData.bookingId}`,
                    `Course / Subject: ${currentSlipData.course}`,
                    `Assigned Peer Tutor: ${currentSlipData.tutor}`,
                    `Session Date: ${currentSlipData.date}`,
                    `Session Time & Duration: ${currentSlipData.timeAndDuration}`,
                    `Confirmed Venue: ${currentSlipData.venue}`,
                    `Tutor Rate: RM ${currentSlipData.rate.toFixed(2)} / hour`,
                    `Session Estimation: RM ${currentSlipData.total.toFixed(2)}`,
                    `Booking Status: ${currentSlipData.status}`
                ].join("\n");

                const safeFileId = currentSlipData.bookingId.replace(/[^a-zA-Z0-9_-]/g, "") || "booking";
                const blob = new Blob([slipText], {
                    type: "text/plain;charset=utf-8"
                });
                const url = URL.createObjectURL(blob);
                const a = document.createElement("a");
                a.href = url;
                a.download = `${safeFileId}-booking-slip.txt`;
                document.body.appendChild(a);
                a.click();
                a.remove();
                URL.revokeObjectURL(url);
            });
        })();
    </script>
</body>

</html>