<?php
date_default_timezone_set('Asia/Kuala_Lumpur');

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/slot_functions.php';
peerlearn_session_start();

$tutor_id = (int)current_user_id();
if ($tutor_id <= 0) {
    header('Location: ../login.php');
    exit;
}

$stmt = mysqli_prepare($conn, "SELECT role, contact_info FROM USER_PROFILES WHERE user_id = ? LIMIT 1");
if (!$stmt) {
    die('Unable to verify user profile.');
}
mysqli_stmt_bind_param($stmt, 'i', $tutor_id);
mysqli_stmt_execute($stmt);
$me = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

if (!$me || strtoupper((string)$me['role']) !== 'TUTOR') {
    header('Location: ../login.php');
    exit;
}

const SESSION_HOURS = 1;

$message = '';
$is_error = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $booking_id = (int)($_POST['booking_id'] ?? 0);
    $attendance = $_POST['attendance'] ?? '';

    $sql = "SELECT b.booking_status, b.attendance_status, s.slot_id, s.`date`, s.`time`
            FROM BOOKING_ATTENDANCE b
            JOIN SUBJECT_TIMESLOTS s ON s.slot_id = b.slot_id
            WHERE b.booking_id = ? AND s.tutor_id = ?";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'ii', $booking_id, $tutor_id);
    mysqli_stmt_execute($stmt);
    $b = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

    if (!$b) {
        $message = 'Booking not found.';
        $is_error = true;
    } elseif ($attendance !== 'PRESENT' && $attendance !== 'ABSENT') {
        $message = 'Please mark the student as Present or Absent.';
        $is_error = true;
    } elseif (strtoupper($b['booking_status']) !== 'CONFIRMED' || strtoupper($b['attendance_status']) !== 'PENDING') {
        $message = 'Attendance for this booking cannot be recorded (already recorded or not confirmed).';
        $is_error = true;
    } else {
        $end = strtotime($b['date'] . ' ' . $b['time']) + SESSION_HOURS * 3600;
        if (time() < $end) {
            $message = 'The session has not ended yet. Attendance can only be recorded after it ends.';
            $is_error = true;
        } else {
            $sql1 = "UPDATE BOOKING_ATTENDANCE b
                     JOIN SUBJECT_TIMESLOTS s ON s.slot_id = b.slot_id
                     SET b.attendance_status = ?, b.booking_status = 'COMPLETED'
                     WHERE b.booking_id = ? AND s.tutor_id = ?
                       AND b.booking_status = 'CONFIRMED' AND b.attendance_status = 'PENDING'";
            $stmt1 = mysqli_prepare($conn, $sql1);
            mysqli_stmt_bind_param($stmt1, 'sii', $attendance, $booking_id, $tutor_id);
            mysqli_stmt_execute($stmt1);
            if (mysqli_stmt_affected_rows($stmt1) > 0) {
                $stmt2 = mysqli_prepare($conn, "UPDATE SUBJECT_TIMESLOTS SET status = 'Completed' WHERE slot_id = ?");
                mysqli_stmt_bind_param($stmt2, 'i', $b['slot_id']);
                mysqli_stmt_execute($stmt2);
                $message = 'Attendance recorded. Session marked as completed.';
            } else {
                $message = 'Could not record attendance.';
                $is_error = true;
            }
        }
    }
}

$sql = "SELECT b.booking_id, u.contact_info, sub.subject_name, s.`date`, s.`time`
        FROM BOOKING_ATTENDANCE b
        JOIN SUBJECT_TIMESLOTS s ON s.slot_id = b.slot_id
        JOIN USER_PROFILES u     ON u.user_id = b.student_id
        JOIN SUBJECT sub         ON sub.subject_id = s.subject_id
        WHERE s.tutor_id = ? AND b.booking_status = 'CONFIRMED' AND b.attendance_status = 'PENDING'
        ORDER BY s.`date`, s.`time`";
$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, 'i', $tutor_id);
mysqli_stmt_execute($stmt);
$pending = mysqli_stmt_get_result($stmt);

$sql = "SELECT u.contact_info, sub.subject_name, s.`date`, s.`time`, b.attendance_status
        FROM BOOKING_ATTENDANCE b
        JOIN SUBJECT_TIMESLOTS s ON s.slot_id = b.slot_id
        JOIN USER_PROFILES u     ON u.user_id = b.student_id
        JOIN SUBJECT sub         ON sub.subject_id = s.subject_id
        WHERE s.tutor_id = ? AND b.booking_status = 'COMPLETED'
        ORDER BY s.`date` DESC, s.`time` DESC";
$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, 'i', $tutor_id);
mysqli_stmt_execute($stmt);
$done = mysqli_stmt_get_result($stmt);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <title>Record Attendance -- PeerLearn</title>
  <style>
    body  { font-family: system-ui, sans-serif; margin: 40px; color: #222; }
    table { border-collapse: collapse; width: 100%; margin-top: 16px; }
    th, td { border: 1px solid #d6d6d6; padding: 8px 10px; text-align: left; }
    th    { background: #f4f4f4; }
    .msg  { padding: 10px 14px; border-radius: 6px; margin: 14px 0; }
    .ok   { background: #e6f6ea; border: 1px solid #b7e2c0; }
    .err  { background: #fdecec; border: 1px solid #f3bdbd; }
    .muted { color: #777; }
    button { cursor: pointer; }
  </style>
</head>
<body>
<h1>Record Attendance</h1>

<?php if ($message): ?>
  <div class="msg <?= $is_error ? 'err' : 'ok' ?>"><?= htmlspecialchars($message) ?></div>
<?php endif; ?>

<h3>Confirmed sessions</h3>
<?php if (mysqli_num_rows($pending) === 0): ?>
  <p>No confirmed sessions waiting for attendance.</p>
<?php else: ?>
<table>
  <tr><th>Student (contact)</th><th>Subject</th><th>Date</th><th>Time</th><th>Attendance</th></tr>
  <?php while ($r = mysqli_fetch_assoc($pending)):
      $ended = time() >= strtotime($r['date'] . ' ' . $r['time']) + SESSION_HOURS * 3600; ?>
  <tr>
    <td><?= htmlspecialchars($r['contact_info']) ?></td>
    <td><?= htmlspecialchars($r['subject_name']) ?></td>
    <td><?= htmlspecialchars($r['date']) ?></td>
    <td><?= htmlspecialchars(substr($r['time'], 0, 5)) ?></td>
    <td>
      <?php if ($ended): ?>
      <form method="post">
        <input type="hidden" name="booking_id" value="<?= (int)$r['booking_id'] ?>">
        <label><input type="radio" name="attendance" value="PRESENT" required> Present</label>
        <label><input type="radio" name="attendance" value="ABSENT"> Absent</label>
        <button type="submit">Save</button>
      </form>
      <?php else: ?>
        <span class="muted">Session has not ended yet</span>
      <?php endif; ?>
    </td>
  </tr>
  <?php endwhile; ?>
</table>
<?php endif; ?>

<h3 style="margin-top:30px">Recorded attendance</h3>
<?php if (mysqli_num_rows($done) === 0): ?>
  <p>No attendance recorded yet.</p>
<?php else: ?>
<table>
  <tr><th>Student (contact)</th><th>Subject</th><th>Date</th><th>Time</th><th>Attendance</th></tr>
  <?php while ($r = mysqli_fetch_assoc($done)): ?>
  <tr>
    <td><?= htmlspecialchars($r['contact_info']) ?></td>
    <td><?= htmlspecialchars($r['subject_name']) ?></td>
    <td><?= htmlspecialchars($r['date']) ?></td>
    <td><?= htmlspecialchars(substr($r['time'], 0, 5)) ?></td>
    <td><?= htmlspecialchars($r['attendance_status']) ?></td>
  </tr>
  <?php endwhile; ?>
</table>
<?php endif; ?>
</body>
</html>