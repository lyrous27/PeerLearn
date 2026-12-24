<?php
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

$message  = '';
$is_error = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $booking_id = (int)($_POST['booking_id'] ?? 0);
    $action     = $_POST['action'] ?? '';

    if ($action === 'accept' || $action === 'decline') {
        $new_status = ($action === 'accept') ? 'CONFIRMED' : 'DECLINED';

        $sql  = "UPDATE BOOKING_ATTENDANCE b
                 JOIN SUBJECT_TIMESLOTS s ON s.slot_id = b.slot_id
                 SET b.booking_status = ?
                 WHERE b.booking_id = ? AND b.booking_status = 'PENDING' AND s.tutor_id = ?";
        $stmt = mysqli_prepare($conn, $sql);
        if (!$stmt) {
            die('Unable to process booking request.');
        }
        mysqli_stmt_bind_param($stmt, 'sii', $new_status, $booking_id, $tutor_id);
        mysqli_stmt_execute($stmt);

        if (mysqli_stmt_affected_rows($stmt) > 0) {
            if ($action === 'decline') {
                $sql2  = "UPDATE SUBJECT_TIMESLOTS s
                          JOIN BOOKING_ATTENDANCE b ON b.slot_id = s.slot_id
                          SET s.status = 'Available', s.material_file = NULL WHERE b.booking_id = ?";
                $stmt2 = mysqli_prepare($conn, $sql2);
                if ($stmt2) {
                    mysqli_stmt_bind_param($stmt2, 'i', $booking_id);
                    mysqli_stmt_execute($stmt2);
                }
            }
            $message = 'Booking ' . strtolower($new_status) . '.';
        } else {
            $message = 'Request not found or already handled.';
            $is_error = true;
        }
    }
}

$sql = "SELECT b.booking_id, u.contact_info, sub.subject_name, s.`date`, s.`time`
        FROM BOOKING_ATTENDANCE b
        JOIN SUBJECT_TIMESLOTS s ON s.slot_id = b.slot_id
        JOIN USER_PROFILES u     ON u.user_id = b.student_id
        JOIN SUBJECT sub         ON sub.subject_id = s.subject_id
        WHERE s.tutor_id = ? AND b.booking_status = 'PENDING'
        ORDER BY s.`date`, s.`time`";
$stmt = mysqli_prepare($conn, $sql);
if (!$stmt) {
    die('Unable to load tutoring requests.');
}
mysqli_stmt_bind_param($stmt, 'i', $tutor_id);
mysqli_stmt_execute($stmt);
$requests = mysqli_stmt_get_result($stmt);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Tutoring Requests -- PeerLearn</title>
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
<h1>Tutoring Requests</h1>

<?php if ($message): ?>
  <div class="msg <?= $is_error ? 'err' : 'ok' ?>"><?= htmlspecialchars($message) ?></div>
<?php endif; ?>

<?php if (mysqli_num_rows($requests) === 0): ?>
  <p>No pending requests.</p>
<?php else: ?>
<table>
  <tr><th>Student (contact)</th><th>Subject</th><th>Date</th><th>Time</th><th>Action</th></tr>
  <?php while ($r = mysqli_fetch_assoc($requests)): ?>
  <tr>
    <td><?= htmlspecialchars($r['contact_info']) ?></td>
    <td><?= htmlspecialchars($r['subject_name']) ?></td>
    <td><?= htmlspecialchars($r['date']) ?></td>
    <td><?= htmlspecialchars(substr($r['time'], 0, 5)) ?></td>
    <td>
      <form method="post" style="display:inline">
        <input type="hidden" name="booking_id" value="<?= (int)$r['booking_id'] ?>">
        <button name="action" value="accept">Accept</button>
        <button name="action" value="decline">Decline</button>
      </form>
    </td>
  </tr>
  <?php endwhile; ?>
</table>
<?php endif; ?>
</body>
</html>