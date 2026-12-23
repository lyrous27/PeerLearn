<?php
$bootstrap = __DIR__ . '/../includes/bootstrap.php';
if (file_exists($bootstrap)) {
    require_once $bootstrap;
}
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($conn)) {
    require_once __DIR__ . '/../config/db.php';
}

if (empty($_SESSION['user_id'])) {
    die('Access denied. Akaun ini bukan ADMIN.');
}

$admin_id = (int) $_SESSION['user_id'];
$stmt = mysqli_prepare($conn, "SELECT role FROM USER_PROFILES WHERE user_id = ?");
mysqli_stmt_bind_param($stmt, 'i', $admin_id);
mysqli_stmt_execute($stmt);
$res = mysqli_stmt_get_result($stmt);
$me = $res ? mysqli_fetch_assoc($res) : null;
mysqli_stmt_close($stmt);

if (!$me || strtoupper(trim($me['role'])) !== 'ADMIN') {
    die('Access denied. Akaun ini bukan ADMIN.');
}

$message = '';
$is_error = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $booking_id = (int) ($_POST['booking_id'] ?? 0);
    $new_value = strtoupper(trim($_POST['attendance'] ?? ''));

    $stmt = mysqli_prepare($conn, "SELECT booking_status, attendance_status FROM BOOKING_ATTENDANCE WHERE booking_id = ?");
    mysqli_stmt_bind_param($stmt, 'i', $booking_id);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    $b = $res ? mysqli_fetch_assoc($res) : null;
    mysqli_stmt_close($stmt);

    if (!$b) {
        $message = 'Attendance record not found.';
        $is_error = true;
    } elseif ($new_value !== 'PRESENT' && $new_value !== 'ABSENT') {
        $message = 'Please choose Present or Absent.';
        $is_error = true;
    } elseif (strtoupper($b['booking_status']) !== 'COMPLETED' || strtoupper($b['attendance_status']) === 'PENDING') {
        $message = 'Only recorded attendance can be corrected.';
        $is_error = true;
    } elseif (strtoupper($b['attendance_status']) === $new_value) {
        $message = 'No change: attendance is already ' . $new_value . '.';
        $is_error = true;
    } else {
        $stmt1 = mysqli_prepare(
            $conn,
            "UPDATE BOOKING_ATTENDANCE SET attendance_status = ?
             WHERE booking_id = ? AND booking_status = 'COMPLETED'"
        );
        mysqli_stmt_bind_param($stmt1, 'si', $new_value, $booking_id);
        mysqli_stmt_execute($stmt1);
        $affected = mysqli_stmt_affected_rows($stmt1);
        mysqli_stmt_close($stmt1);

        if ($affected > 0) {
            $message = 'Attendance corrected to ' . $new_value . '.';
        } else {
            $message = 'Could not update the attendance record.';
            $is_error = true;
        }
    }
}

$sql = "SELECT b.booking_id, st.contact_info AS student, tu.contact_info AS tutor,
               sub.subject_name, s.`date`, s.`time`, b.booking_status, b.attendance_status
        FROM BOOKING_ATTENDANCE b
        JOIN SUBJECT_TIMESLOTS s ON s.slot_id = b.slot_id
        JOIN SUBJECT sub         ON sub.subject_id = s.subject_id
        JOIN USER_PROFILES st    ON st.user_id = b.student_id
        JOIN USER_PROFILES tu    ON tu.user_id = s.tutor_id
        ORDER BY s.`date` DESC, s.`time` DESC, b.booking_id DESC";
$rows = mysqli_query($conn, $sql);
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Attendance Records (Admin)</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            margin: 30px;
        }

        table {
            border-collapse: collapse;
            width: 100%;
        }

        th,
        td {
            border: 1px solid #ccc;
            padding: 8px;
            text-align: left;
        }

        th {
            background: #1f3a5f;
            color: #fff;
        }

        .msg {
            padding: 10px;
            background: #e8f5e9;
            margin-bottom: 15px;
        }

        .err {
            background: #fdecea;
        }

        .muted {
            color: #777;
        }

        button {
            padding: 5px 12px;
            cursor: pointer;
        }
    </style>
</head>

<body>
    <h2>Attendance Records</h2>
    <?php if ($message): ?>
        <div class="msg<?= $is_error ? ' err' : '' ?>"><?= htmlspecialchars($message) ?></div>
    <?php endif; ?>

    <?php if (!$rows || mysqli_num_rows($rows) === 0): ?>
        <p>No booking records found.</p>
    <?php else: ?>
        <table>
            <tr>
                <th>ID</th>
                <th>Student</th>
                <th>Tutor</th>
                <th>Subject</th>
                <th>Date</th>
                <th>Time</th>
                <th>Booking</th>
                <th>Attendance</th>
                <th>Correct</th>
            </tr>
            <?php while ($r = mysqli_fetch_assoc($rows)):
                $recorded = strtoupper($r['booking_status']) === 'COMPLETED' && strtoupper($r['attendance_status']) !== 'PENDING'; ?>
                <tr>
                    <td><?= (int) $r['booking_id'] ?></td>
                    <td><?= htmlspecialchars($r['student']) ?></td>
                    <td><?= htmlspecialchars($r['tutor']) ?></td>
                    <td><?= htmlspecialchars($r['subject_name']) ?></td>
                    <td><?= htmlspecialchars($r['date']) ?></td>
                    <td><?= htmlspecialchars(substr($r['time'], 0, 5)) ?></td>
                    <td><?= htmlspecialchars($r['booking_status']) ?></td>
                    <td><?= $recorded ? htmlspecialchars($r['attendance_status']) : '<span class="muted">Not recorded</span>' ?>
                    </td>
                    <td>
                        <?php if ($recorded): ?>
                            <form method="post">
                                <input type="hidden" name="booking_id" value="<?= (int) $r['booking_id'] ?>">
                                <select name="attendance">
                                    <option value="PRESENT" <?= strtoupper($r['attendance_status']) === 'PRESENT' ? ' selected' : '' ?>>Present</option>
                                    <option value="ABSENT" <?= strtoupper($r['attendance_status']) === 'ABSENT' ? ' selected' : '' ?>>
                                        Absent</option>
                                </select>
                                <button type="submit">Save</button>
                            </form>
                        <?php else: ?>
                            <span class="muted">-</span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endwhile; ?>
        </table>
        <?php mysqli_free_result($rows); ?>
    <?php endif; ?>
</body>

</html>