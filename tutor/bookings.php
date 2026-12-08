<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/slot_functions.php';
peerlearn_session_start();

$tutorId = (int) current_user_id();
if ($tutorId <= 0) {
    header('Location: ../login.php');
    exit;
}

$checkStmt = $conn->prepare("SELECT role, full_name, matric_no FROM USER_PROFILES WHERE user_id = ? LIMIT 1");
if (!$checkStmt) {
    die('Unable to verify user profile.');
}
$checkStmt->bind_param("i", $tutorId);
$checkStmt->execute();
$me = $checkStmt->get_result()->fetch_assoc();
$checkStmt->close();

if (!$me || strtoupper((string) ($me['role'] ?? '')) !== 'TUTOR') {
    header('Location: ../login.php');
    exit;
}

$fullName = !empty($me['full_name']) ? (string) $me['full_name'] : 'Muhammad Faris Bin Hasbullah';
$matricNo = !empty($me['matric_no']) ? (string) $me['matric_no'] : 'PT2024-001';

$initials = '';
foreach (preg_split('/\s+/', trim($fullName)) as $part) {
    if ($part !== '') {
        $initials .= strtoupper(mb_substr($part, 0, 1));
    }
    if (strlen($initials) >= 2) {
        break;
    }
}
if ($initials === '') {
    $initials = 'MF';
}

$message = '';
$error = '';

// Semak sama ada jadual BOOKINGS wujud bfr start query
$bookings = [];
$tableCheck = $conn->query("SHOW TABLES LIKE 'BOOKINGS'");
$hasBookingsTable = ($tableCheck && $tableCheck->num_rows > 0);
if ($tableCheck) {
    $tableCheck->free();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $hasBookingsTable) {
    $bookingId = (int) ($_POST['booking_id'] ?? 0);
    $action = (string) ($_POST['action'] ?? '');

    $newStatus = '';
    if ($action === 'approve_booking') {
        $newStatus = 'CONFIRMED';
    } elseif ($action === 'reject_booking') {
        $newStatus = 'CANCELLED';
    } elseif ($action === 'complete_booking') {
        $newStatus = 'COMPLETED';
    }

    if ($bookingId > 0 && $newStatus !== '') {
        $updStmt = $conn->prepare(
            "UPDATE BOOKINGS b
             INNER JOIN SUBJECT_TIMESLOTS s ON s.slot_id = b.slot_id
             SET b.status = ?
             WHERE b.booking_id = ? AND s.tutor_id = ?"
        );
        if ($updStmt) {
            $updStmt->bind_param("sii", $newStatus, $bookingId, $tutorId);
            if ($updStmt->execute() && $updStmt->affected_rows > 0) {
                $message = 'Booking status updated to ' . $newStatus . '.';
            } else {
                $error = 'Unable to update booking status (check column/table structure).';
            }
            $updStmt->close();
        }
    }
}

if ($hasBookingsTable) {
    $sql = "SELECT b.booking_id, b.status, s.`date`, s.`time`,
                   sub.subject_code, sub.subject_name,
                   u.full_name AS student_name, u.matric_no AS student_matric
            FROM BOOKINGS b
            INNER JOIN SUBJECT_TIMESLOTS s ON s.slot_id = b.slot_id
            LEFT JOIN SUBJECT sub ON sub.subject_id = s.subject_id
            LEFT JOIN USER_PROFILES u ON u.user_id = b.student_id
            WHERE s.tutor_id = ?
            ORDER BY s.`date` ASC, s.`time` ASC";

    $bStmt = $conn->prepare($sql);
    if ($bStmt) {
        $bStmt->bind_param("i", $tutorId);
        if ($bStmt->execute()) {
            $res = $bStmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $bookings[] = $row;
            }
        }
        $bStmt->close();
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PeerLearn | Manage Bookings</title>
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
            Visit tutor support
        </div>

        <a class="logout" href="../logout.php">⇥ Log out</a>
    </aside>

    <div class="wrap">
        <header class="top">
            <button class="menu" type="button" aria-label="Menu">☰</button>

            <input type="search" id="tutorSearch" placeholder="Search students, subjects, dates, or status...">

            <div class="me">
                <span class="av"><?= htmlspecialchars($initials) ?></span>
                <div>
                    <b><?= htmlspecialchars($fullName) ?></b><br>
                    <small>Tutor · <?= htmlspecialchars($matricNo) ?></small>
                </div>
            </div>
        </header>

        <main>
            <div class="title">
                <div>
                    <small class="eyebrow">TUTOR PORTAL</small>
                    <h1>Manage Bookings</h1>
                    <p>Review student session requests, confirm bookings, and manage upcoming sessions.</p>
                </div>

                <span class="chip blue"><?= count($bookings) ?> Bookings</span>
            </div>

            <?php if ($message !== ''): ?>
                <div class="card" style="background:#e6f6ea;border-color:#b7e2c0;color:#166534;">
                    <?= htmlspecialchars($message) ?>
                </div>
            <?php elseif ($error !== ''): ?>
                <div class="card" style="background:#fdecec;border-color:#f3bdbd;color:#991b1b;">
                    <?= htmlspecialchars($error) ?>
                </div>
            <?php endif; ?>

            <section class="card">
                <div class="card-h">
                    <div>
                        <small class="eyebrow">STUDENT REQUESTS</small>
                        <h2>Tutoring Session Bookings</h2>
                    </div>
                </div>

                <?php if (empty($bookings)): ?>
                    <p>No student bookings found yet. Once students book your available slots, requests will appear here.
                    </p>
                <?php else: ?>
                    <div class="scroll">
                        <table>
                            <thead>
                                <tr>
                                    <th>Student</th>
                                    <th>Subject</th>
                                    <th>Date</th>
                                    <th>Time</th>
                                    <th>Status</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($bookings as $bk): ?>
                                    <?php
                                    $st = strtoupper((string) ($bk['status'] ?? 'PENDING'));
                                    $badge = 'ghost';
                                    if ($st === 'PENDING') {
                                        $badge = 'amber';
                                    } elseif ($st === 'CONFIRMED' || $st === 'APPROVED') {
                                        $badge = 'green';
                                    } elseif ($st === 'COMPLETED') {
                                        $badge = 'blue';
                                    }
                                    $subjLabel = trim(($bk['subject_code'] ?? '') . ' ' . ($bk['subject_name'] ?? ''));
                                    $studLabel = trim(($bk['student_name'] ?? 'Student') . (!empty($bk['student_matric']) ? ' (' . $bk['student_matric'] . ')' : ''));
                                    ?>
                                    <tr>
                                        <td><b><?= htmlspecialchars($studLabel) ?></b></td>
                                        <td><?= htmlspecialchars($subjLabel !== '' ? $subjLabel : 'Subject') ?></td>
                                        <td><?= htmlspecialchars((string) ($bk['date'] ?? '')) ?></td>
                                        <td><?= htmlspecialchars(substr((string) ($bk['time'] ?? ''), 0, 5)) ?></td>
                                        <td>
                                            <span class="tag <?= htmlspecialchars($badge) ?>">
                                                <?= htmlspecialchars($st) ?>
                                            </span>
                                        </td>
                                        <td>
                                            <form method="post" action="bookings.php" style="display:inline;">
                                                <input type="hidden" name="booking_id" value="<?= (int) $bk['booking_id'] ?>">
                                                <?php if ($st === 'PENDING'): ?>
                                                    <button type="submit" name="action" value="approve_booking"
                                                        class="btn">Confirm</button>
                                                    <button type="submit" name="action" value="reject_booking"
                                                        class="btn danger">Reject</button>
                                                <?php elseif ($st === 'CONFIRMED' || $st === 'APPROVED'): ?>
                                                    <button type="submit" name="action" value="complete_booking"
                                                        class="btn">Complete</button>
                                                <?php else: ?>
                                                    <small>-</small>
                                                <?php endif; ?>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>

            <footer>
                &copy; 2026 PeerLearn · Universiti Malaysia Pahang Al-Sultan Abdullah (UMPSA)
            </footer>
        </main>
    </div>

    <div class="toast" role="status"></div>

    <script src="../assets/js/tutor.js" defer></script>
</body>

</html>