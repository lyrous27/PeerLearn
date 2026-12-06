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

$sql = "SELECT u.contact_info, sub.subject_name, s.`date`, s.`time`, b.booking_status, s.material_file
        FROM BOOKING_ATTENDANCE b
        JOIN SUBJECT_TIMESLOTS s ON s.slot_id = b.slot_id
        JOIN USER_PROFILES u     ON u.user_id = b.student_id
        JOIN SUBJECT sub         ON sub.subject_id = s.subject_id
        WHERE s.tutor_id = ? AND s.material_file IS NOT NULL
          AND b.booking_status IN ('PENDING', 'CONFIRMED', 'COMPLETED')
        ORDER BY s.`date`, s.`time`";
$stmt = mysqli_prepare($conn, $sql);
if (!$stmt) {
    die('Unable to load shared materials.');
}
mysqli_stmt_bind_param($stmt, 'i', $tutor_id);
mysqli_stmt_execute($stmt);
$rows = mysqli_stmt_get_result($stmt);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <title>Student Materials -- PeerLearn</title>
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
<h1>Materials Shared by Students</h1>

<?php if (mysqli_num_rows($rows) === 0): ?>
  <p>No learning materials have been shared yet.</p>
<?php else: ?>
<table>
  <tr><th>Student (contact)</th><th>Subject</th><th>Date</th><th>Time</th><th>Status</th><th>Material</th></tr>
  <?php while ($r = mysqli_fetch_assoc($rows)): ?>
  <tr>
    <td><?= htmlspecialchars($r['contact_info']) ?></td>
    <td><?= htmlspecialchars($r['subject_name']) ?></td>
    <td><?= htmlspecialchars($r['date']) ?></td>
    <td><?= htmlspecialchars(substr($r['time'], 0, 5)) ?></td>
    <td><?= htmlspecialchars($r['booking_status']) ?></td>
    <td><a href="../<?= htmlspecialchars($r['material_file']) ?>" target="_blank"><?= htmlspecialchars(substr(basename($r['material_file']), 13)) ?></a></td>
  </tr>
  <?php endwhile; ?>
</table>
<?php endif; ?>
</body>
</html>