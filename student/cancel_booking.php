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
    if (!headers_sent()) {
        header('Location: ../login.php');
        exit;
    }
    die('Access denied.');
}

$student_id = (int) $_SESSION['user_id'];
$stmt = mysqli_prepare($conn, "SELECT role FROM USER_PROFILES WHERE user_id = ?");
mysqli_stmt_bind_param($stmt, 'i', $student_id);
mysqli_stmt_execute($stmt);
$res = mysqli_stmt_get_result($stmt);
$me = $res ? mysqli_fetch_assoc($res) : null;
mysqli_stmt_close($stmt);

if (!$me || strtoupper(trim($me['role'])) !== 'STUDENT') {
    if (!headers_sent()) {
        header('Location: ../login.php');
        exit;
    }
    die('Access denied.');
}

$message = '';
$is_error = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $booking_id = (int) ($_POST['booking_id'] ?? 0);

    $sql = "SELECT b.booking_status, s.slot_id, s.`date`, s.`time`
            FROM BOOKING_ATTENDANCE b
            JOIN SUBJECT_TIMESLOTS s ON s.slot_id = b.slot_id
            WHERE b.booking_id = ? AND b.student_id = ?";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'ii', $booking_id, $student_id);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    $b = $res ? mysqli_fetch_assoc($res) : null;
    mysqli_stmt_close($stmt);

    if (!$b) {
        $message = 'Booking not found.';
        $is_error = true;
    } elseif (strtoupper($b['booking_status']) !== 'CONFIRMED') {
        $message = 'Only confirmed bookings can be cancelled.';
        $is_error = true;
    } else {
        $start = strtotime($b['date'] . ' ' . $b['time']);
        if ($start - time() < 12 * 3600) {
            $message = 'Cannot cancel less than 12 hours before the session.';
            $is_error = true;
        } else {
            $sql1 = "UPDATE BOOKING_ATTENDANCE SET booking_status = 'CANCELLED'
                     WHERE booking_id = ? AND student_id = ? AND booking_status = 'CONFIRMED'";
            $stmt1 = mysqli_prepare($conn, $sql1);
            mysqli_stmt_bind_param($stmt1, 'ii', $booking_id, $student_id);
            mysqli_stmt_execute($stmt1);

            if (mysqli_stmt_affected_rows($stmt1) > 0) {
                mysqli_stmt_close($stmt1);
                $sql2 = "UPDATE SUBJECT_TIMESLOTS SET status = 'Available', material_file = NULL WHERE slot_id = ?";
                $stmt2 = mysqli_prepare($conn, $sql2);
                mysqli_stmt_bind_param($stmt2, 'i', $b['slot_id']);
                mysqli_stmt_execute($stmt2);
                mysqli_stmt_close($stmt2);
                $message = 'Booking cancelled.';
            } else {
                mysqli_stmt_close($stmt1);
                $message = 'Could not cancel this booking.';
                $is_error = true;
            }
        }
    }
}

$sql = "SELECT b.booking_id, b.booking_status, sub.subject_name, t.contact_info AS tutor,
               s.`date`, s.`time`
        FROM BOOKING_ATTENDANCE b
        JOIN SUBJECT_TIMESLOTS s ON s.slot_id = b.slot_id
        JOIN SUBJECT sub         ON sub.subject_id = s.subject_id
        JOIN USER_PROFILES t     ON t.user_id = s.tutor_id
        WHERE b.student_id = ?
        ORDER BY s.`date` DESC, s.`time` DESC";
$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, 'i', $student_id);
mysqli_stmt_execute($stmt);
$bookings = mysqli_stmt_get_result($stmt);
?>
<!DOCTYPE html>
<html>

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    
    <title>My Bookings - Cancel</title>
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

        button {
            padding: 5px 12px;
            cursor: pointer;
        }
    </style>
</head>

<body>
    <h2>My Bookings</h2>
    <?php if ($message): ?>
        <div class="msg<?= $is_error ? ' err' : '' ?>"><?= htmlspecialchars($message) ?></div>
    <?php endif; ?>

    <?php if (mysqli_num_rows($bookings) === 0): ?>
        <p>You have no bookings.</p>
    <?php else: ?>
        <table>
            <tr>
                <th>Subject</th>
                <th>Tutor</th>
                <th>Date</th>
                <th>Time</th>
                <th>Status</th>
                <th>Action</th>
            </tr>
            <?php while ($r = mysqli_fetch_assoc($bookings)): ?>
                <tr>
                    <td><?= htmlspecialchars($r['subject_name']) ?></td>
                    <td><?= htmlspecialchars($r['tutor']) ?></td>
                    <td><?= htmlspecialchars($r['date']) ?></td>
                    <td><?= htmlspecialchars(substr($r['time'], 0, 5)) ?></td>
                    <td><?= htmlspecialchars($r['booking_status']) ?></td>
                    <td>
                        <?php if (strtoupper($r['booking_status']) === 'CONFIRMED'): ?>
                            <form method="post" onsubmit="return confirm('Cancel this booking?');">
                                <input type="hidden" name="booking_id" value="<?= (int) $r['booking_id'] ?>">
                                <button type="submit">Cancel Booking</button>
                            </form>
                        <?php else: ?>-<?php endif; ?>
                    </td>
                </tr>
            <?php endwhile; ?>
        </table>
    <?php endif; ?>
</body>

</html>