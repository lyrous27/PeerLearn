<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/slot_functions.php';
peerlearn_session_start();

$student_id = (int) current_user_id();
if ($student_id <= 0) {
    header('Location: ../login.php');
    exit;
}

$stmt = mysqli_prepare($conn, "SELECT role, contact_info FROM USER_PROFILES WHERE user_id = ? LIMIT 1");
if (!$stmt) {
    die('Unable to verify user profile.');
}
mysqli_stmt_bind_param($stmt, 'i', $student_id);
mysqli_stmt_execute($stmt);
$me = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

if (!$me || strtoupper((string) $me['role']) !== 'STUDENT') {
    header('Location: ../login.php');
    exit;
}

$message = '';
$is_error = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $booking_id = (int) ($_POST['booking_id'] ?? 0);
    $rating = (int) ($_POST['rating'] ?? 0);
    $comments = trim($_POST['comments'] ?? '');

    $sql = "SELECT b.booking_status, b.attendance_status,
                   (SELECT COUNT(*) FROM FEEDBACK_REPORT f WHERE f.booking_id = b.booking_id) AS has_feedback
            FROM BOOKING_ATTENDANCE b
            WHERE b.booking_id = ? AND b.student_id = ?";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'ii', $booking_id, $student_id);
    mysqli_stmt_execute($stmt);
    $b = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

    if (!$b) {
        $message = 'Booking not found.';
        $is_error = true;
    } elseif (strtoupper($b['booking_status']) !== 'COMPLETED') {
        $message = 'Feedback can only be given for completed sessions.';
        $is_error = true;
    } elseif (strtoupper($b['attendance_status']) !== 'PRESENT') {
        $message = 'Feedback can only be given for sessions you attended.';
        $is_error = true;
    } elseif ((int) $b['has_feedback'] > 0) {
        $message = 'You have already submitted feedback for this session.';
        $is_error = true;
    } elseif ($rating < 1 || $rating > 5) {
        $message = 'Please select a rating from 1 to 5.';
        $is_error = true;
    } elseif (strlen($comments) > 1000) {
        $message = 'Comments are too long (maximum 1000 characters).';
        $is_error = true;
    } else {
        $sql1 = "INSERT INTO FEEDBACK_REPORT (booking_id, rating, comments) VALUES (?, ?, ?)";
        $stmt1 = mysqli_prepare($conn, $sql1);
        mysqli_stmt_bind_param($stmt1, 'iis', $booking_id, $rating, $comments);
        if (mysqli_stmt_execute($stmt1)) {
            $message = 'Thank you! Your feedback has been submitted.';
        } else {
            $message = 'Could not save your feedback.';
            $is_error = true;
        }
    }
}

$sql = "SELECT b.booking_id, b.attendance_status, sub.subject_name, t.contact_info AS tutor,
               s.`date`, s.`time`, f.rating, f.comments
        FROM BOOKING_ATTENDANCE b
        JOIN SUBJECT_TIMESLOTS s ON s.slot_id = b.slot_id
        JOIN SUBJECT sub         ON sub.subject_id = s.subject_id
        JOIN USER_PROFILES t     ON t.user_id = s.tutor_id
        LEFT JOIN FEEDBACK_REPORT f ON f.booking_id = b.booking_id
        WHERE b.student_id = ? AND b.booking_status = 'COMPLETED'
        ORDER BY s.`date` DESC, s.`time` DESC";
$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, 'i', $student_id);
mysqli_stmt_execute($stmt);
$sessions = mysqli_stmt_get_result($stmt);
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PeerLearn | Session Feedback</title>
    <link
        href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;700&family=Manrope:wght@700;800&display=swap"
        rel="stylesheet">

    <link rel="stylesheet"
        href="../assets/css/student.css?v=<?= (int) (is_file(__DIR__ . '/../assets/css/student.css') ? filemtime(__DIR__ . '/../assets/css/student.css') : 0) ?>">
        <link rel="stylesheet" href="../assets/css/dark-mode.css">
    <style>
        .notice.ok {
            background: #e4f7ee;
            border-color: #b7e2c0;
        }

        .notice.bad {
            background: #fdeaea;
            border-color: #f3bdbd;
        }

        .muted {
            color: #6b7a90;
        }

        td form {
            margin: 0;
        }
    </style>
</head>

<body>
    <?php $page = basename($_SERVER['PHP_SELF']); ?>
    <aside class="side">
        <div class="brand">
            <img src="../assets/images/logo.jpeg" alt="PeerLearn" onerror="this.remove()">
        </div>

        <small>STUDENT NAVIGATION</small>

        <nav>
            <a href="dashboard.php"><i>▦</i>Dashboard</a>
            <a href="tutor-profile.php"><i>♙</i>Tutor Profile</a>
            <a href="schedule.php"><i>◷</i>Available Schedule</a>
            <a href="bookings.php"><i>▤</i>My Bookings</a>
            <a href="payment.php"><i>▯</i>My Payment</a>
            <a href="cancel_booking.php" class="<?= $page == 'cancel_booking.php' ? 'active' : '' ?>"><i>✕</i>Cancel
                Booking</a>
            <a href="materials.php" class="<?= $page == 'materials.php' ? 'active' : '' ?>"><i>▯</i>Learning
                Materials</a>
            <a href="session_feedback.php"
                class="<?= $page == 'session_feedback.php' ? 'active' : '' ?>"><i>✎</i>Session Feedback</a>
            <a href="profile.php"><i>☺</i>My Profile</a>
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


        <a class="logout" href="../login.php">⇥ Log out</a>
    </aside>

    <div class="wrap">
        <header class="top">
            <button class="menu" type="button" aria-label="Menu">☰</button>
            <div class="me">
                <span class="av"><?= htmlspecialchars(strtoupper(substr($me['contact_info'], 0, 2))) ?></span>
                <div>
                    <b><?= htmlspecialchars($me['contact_info']) ?></b><br>
                    <small>Student</small>
                </div>
            </div>
        </header>

        <main>
            <div class="title">
                <div>
                    <small class="eyebrow">FEEDBACK</small>
                    <h1>Session Feedback</h1>
                    <p>Rate the completed sessions you attended. Each session can be rated once.</p>
                </div>
            </div>

            <?php if ($message): ?>
                <div class="notice <?= $is_error ? 'bad' : 'ok' ?>"><?= htmlspecialchars($message) ?></div>
            <?php endif; ?>

            <section class="card">
                <div class="card-h">
                    <div>
                        <h2>Completed Sessions</h2>
                    </div>
                </div>
                <?php if (mysqli_num_rows($sessions) === 0): ?>
                    <p>You have no completed sessions yet.</p>
                <?php else: ?>
                    <div class="scroll">
                        <table>
                            <thead>
                                <tr>
                                    <th>Subject</th>
                                    <th>Tutor</th>
                                    <th>Date</th>
                                    <th>Time</th>
                                    <th>Your feedback</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php while ($r = mysqli_fetch_assoc($sessions)): ?>
                                    <tr>
                                        <td><?= htmlspecialchars($r['subject_name']) ?></td>
                                        <td><?= htmlspecialchars($r['tutor']) ?></td>
                                        <td><?= htmlspecialchars($r['date']) ?></td>
                                        <td><?= htmlspecialchars(substr($r['time'], 0, 5)) ?></td>
                                        <td>
                                            <?php if ($r['rating'] !== null): ?>
                                                Rating: <?= (int) $r['rating'] ?> / 5<br>
                                                <?= $r['comments'] !== '' ? htmlspecialchars($r['comments']) : '<span class="muted">(no comment)</span>' ?>
                                            <?php elseif (strtoupper($r['attendance_status']) !== 'PRESENT'): ?>
                                                <span class="muted">Not available (you were not marked present)</span>
                                            <?php else: ?>
                                                <form method="post">
                                                    <input type="hidden" name="booking_id" value="<?= (int) $r['booking_id'] ?>">
                                                    Rating:
                                                    <select name="rating" required>
                                                        <option value="">Select</option>
                                                        <option value="5">5 - Excellent</option>
                                                        <option value="4">4 - Good</option>
                                                        <option value="3">3 - Average</option>
                                                        <option value="2">2 - Poor</option>
                                                        <option value="1">1 - Very poor</option>
                                                    </select><br>
                                                    <textarea name="comments" maxlength="1000" placeholder="Comments (optional)"
                                                        style="width:95%;height:50px"></textarea><br>
                                                    <button class="btn" type="submit">Submit Feedback</button>
                                                </form>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>
        </main>
    </div>
</body>
<script src="../assets/js/darkmode.js"></script>

</html>