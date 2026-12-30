<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../config/db.php'; // expects $conn (mysqli)

$userId = (int) ($_SESSION['user_id'] ?? $_SESSION['student_id'] ?? 0);
if ($userId <= 0) {
    header('Location: ../login.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax_submit_payment'])) {
    header('Content-Type: application/json; charset=utf-8');

    $bookingId = isset($_POST['booking_id']) ? (int) $_POST['booking_id'] : 0;
    $ref       = trim((string) ($_POST['ref'] ?? $_POST['booking_code'] ?? ''));
    $amount    = isset($_POST['amount']) ? (float) $_POST['amount'] : 0.0;
    $method    = trim((string) ($_POST['method'] ?? 'FPX Online'));

    if ($amount <= 0) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'message' => 'Invalid payment amount.']);
        exit;
    }

    $receiptPath = null;
    $fileKey = !empty($_FILES['receipt']['name']) ? 'receipt' : (!empty($_FILES['receipt_file']['name']) ? 'receipt_file' : null);

    if ($fileKey !== null && is_uploaded_file($_FILES[$fileKey]['tmp_name'])) {
        $file = $_FILES[$fileKey];
        if ($file['error'] !== UPLOAD_ERR_OK) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'message' => 'Receipt upload failed.']);
            exit;
        }
        if ($file['size'] > 5 * 1024 * 1024) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'message' => 'Receipt file must be 5 MB or smaller.']);
            exit;
        }
        $ext = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['pdf', 'jpg', 'jpeg', 'png'], true)) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'message' => 'Only PDF, JPG, JPEG, or PNG files are allowed.']);
            exit;
        }

        $uploadDir = __DIR__ . '/../uploads/receipts';
        if (!is_dir($uploadDir) && !mkdir($uploadDir, 0775, true)) {
            http_response_code(500);
            echo json_encode(['ok' => false, 'message' => 'Failed to create upload directory.']);
            exit;
        }

        $safeName = 'rcpt_' . $userId . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        if (!move_uploaded_file($file['tmp_name'], $uploadDir . '/' . $safeName)) {
            http_response_code(500);
            echo json_encode(['ok' => false, 'message' => 'Failed to save uploaded receipt.']);
            exit;
        }
        $receiptPath = 'uploads/receipts/' . $safeName;
    }

    $paymentCode = 'PAY-' . date('Y') . '-' . strtoupper(bin2hex(random_bytes(3)));
    $status      = 'Paid';

    $hasReceiptCol = false;
    $colChk = $conn->query("SHOW COLUMNS FROM `payments` LIKE 'receipt_path'");
    if ($colChk && $colChk->num_rows > 0) {
        $hasReceiptCol = true;
    }

    if ($hasReceiptCol) {
        $stmt = $conn->prepare(
            "INSERT INTO `payments` (`payment_code`, `booking_id`, `student_id`, `amount`, `method`, `status`, `receipt_path`) VALUES (?, ?, ?, ?, ?, ?, ?)"
        );
        if (!$stmt) {
            http_response_code(500);
            echo json_encode(['ok' => false, 'message' => 'Database prepare failed.']);
            exit;
        }
        $stmt->bind_param('siidsss', $paymentCode, $bookingId, $userId, $amount, $method, $status, $receiptPath);
    } else {
        $stmt = $conn->prepare(
            "INSERT INTO `payments` (`payment_code`, `booking_id`, `student_id`, `amount`, `method`, `status`) VALUES (?, ?, ?, ?, ?, ?)"
        );
        if (!$stmt) {
            http_response_code(500);
            echo json_encode(['ok' => false, 'message' => 'Database prepare failed.']);
            exit;
        }
        $stmt->bind_param('siidss', $paymentCode, $bookingId, $userId, $amount, $method, $status);
    }

    if (!$stmt->execute()) {
        $stmt->close();
        http_response_code(500);
        echo json_encode(['ok' => false, 'message' => 'Failed to save payment record.']);
        exit;
    }
    $stmt->close();

    if ($bookingId > 0) {
        if ($updBa = $conn->prepare("UPDATE booking_attendance SET payment_status = 'PAID' WHERE booking_id = ? AND student_id = ?")) {
            $updBa->bind_param('ii', $bookingId, $userId);
            $updBa->execute();
            $updBa->close();
        }
    }

    echo json_encode([
        'ok'           => true,
        'message'      => 'Payment submitted successfully.',
        'payment_code' => $paymentCode,
        'booking_id'   => $bookingId,
        'ref'          => $ref,
        'amount'       => number_format($amount, 2, '.', ''),
        'method'       => $method,
        'status'       => $status,
        'receipt_path' => $receiptPath,
    ]);
    exit;
}

$focusBookingId = isset($_GET['booking_id']) ? (int) $_GET['booking_id'] : 0;
$focusRef       = trim((string) ($_GET['ref'] ?? ''));
$focusAmount    = (float) ($_GET['amount'] ?? 0);

$studentName = 'Student';
$studentMatric = '';

$profileTable = null;
foreach (['user_profiles', 'students', 'users'] as $tbl) {
    $chk = $conn->query("SHOW TABLES LIKE '" . $conn->real_escape_string($tbl) . "'");
    if ($chk && $chk->num_rows > 0) {
        $profileTable = $tbl;
        break;
    }
}

if ($profileTable !== null) {
    $idCol = ($profileTable === 'users') ? 'id' : 'user_id';
    $sqlProfile = "SELECT full_name, matric_no FROM `{$profileTable}` WHERE `{$idCol}` = ? LIMIT 1";
    if ($stmt = $conn->prepare($sqlProfile)) {
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        if ($row = $stmt->get_result()->fetch_assoc()) {
            $studentName   = $row['full_name'] ?: $studentName;
            $studentMatric = $row['matric_no'] ?? '';
        }
        $stmt->close();
    }
}
$parts = preg_split('/\s+/', trim($studentName));
$studentInitials = strtoupper(
    substr($parts[0] ?? 'S', 0, 1) . (count($parts) > 1 ? substr(end($parts), 0, 1) : '')
);

$paymentRows = [];
$sql = "
    SELECT
        p.payment_id,
        p.payment_code,
        p.booking_id,
        CONCAT('BK-', p.booking_id) AS booking_code,
        p.amount,
        p.method,
        p.status,
        p.receipt_path,
        p.created_at,
        ba.payment_status AS attendance_payment_status,
        ba.booking_status,
        st.slot_id,
        st.date AS session_date,
        st.time AS start_time,
        st.end_time,
        st.venue,
        s.subject_code,
        s.subject_name,
        t.full_name AS tutor_name
    FROM payments p
    LEFT JOIN booking_attendance ba ON ba.booking_id = p.booking_id
    LEFT JOIN subject_timeslots st ON st.slot_id = ba.slot_id
    LEFT JOIN subject s ON s.subject_id = st.subject_id
    LEFT JOIN tutor t ON t.tutor_id = st.tutor_id
    WHERE p.student_id = ?
    ORDER BY p.payment_id DESC
";
if ($stmt = $conn->prepare($sql)) {
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($r = $res->fetch_assoc()) {
        $paymentRows[] = $r;
    }
    $stmt->close();
}

$totalPaid = 0.0;
$paidCount = 0;
$pendingTotal = 0.0;
$pendingCount = 0;
$pendingRow = null;

foreach ($paymentRows as $r) {
    $amt = (float) ($r['amount'] ?? 0);
    $st  = strtolower((string) ($r['status'] ?? ''));
    if ($st === 'paid') {
        $totalPaid += $amt;
        $paidCount++;
    } elseif ($st === 'pending') {
        $pendingTotal += $amt;
        $pendingCount++;

        if (
            ($focusBookingId > 0 && (int) $r['booking_id'] === $focusBookingId) ||
            ($focusRef !== '' && strcasecmp((string) $r['booking_code'], $focusRef) === 0) ||
            $pendingRow === null
        ) {
            $pendingRow = $r;
        }
    }
    $paidBookingIds = [];
    foreach ($paymentRows as $payRow) {
        $bid = (int) ($payRow['booking_id'] ?? 0);
        if ($bid > 0 && (
            strtolower((string) ($payRow['status'] ?? '')) === 'paid' ||
            strtoupper((string) ($payRow['attendance_payment_status'] ?? '')) === 'PAID'
        )) {
            $paidBookingIds[$bid] = true;
        }
    }

    if ($focusBookingId > 0 && !isset($paidBookingIds[$focusBookingId])) {
        if ($chkBa = $conn->prepare("SELECT payment_status FROM booking_attendance WHERE booking_id = ? AND student_id = ? LIMIT 1")) {
            $chkBa->bind_param('ii', $focusBookingId, $userId);
            $chkBa->execute();
            if ($baRow = $chkBa->get_result()->fetch_assoc()) {
                if (strtoupper((string) ($baRow['payment_status'] ?? '')) === 'PAID') {
                    $paidBookingIds[$focusBookingId] = true;
                }
            }
            $chkBa->close();
        }
    }
}
/*
if ($pendingRow === null && $focusBookingId > 0) {
    $bSql = "
        SELECT
            b.booking_id,
            b.booking_code,
            b.session_date,
            b.start_time,
            b.end_time,
            b.fee AS amount,
            'Pending' AS status,
            '' AS method,
            s.subject_code,
            s.subject_name,
            '' AS tutor_name
        FROM bookings b
        LEFT JOIN subjects s ON s.subject_id = b.subject_id
        WHERE b.booking_id = ? AND b.student_id = ?
        LIMIT 1
    ";
    if ($stmt = $conn->prepare($bSql)) {
        $stmt->bind_param('ii', $focusBookingId, $userId);
        $stmt->execute();
        if ($b = $stmt->get_result()->fetch_assoc()) {
            $b['payment_code'] = 'PENDING-' . (int) $b['booking_id'];
            $pendingRow = $b;
        }
        $stmt->close();
    }
}
*/

$isAlreadyPaid = ($focusBookingId > 0 && isset($paidBookingIds[$focusBookingId]));
if (!$isAlreadyPaid && $pendingRow === null && ($focusBookingId > 0 || $focusRef !== '' || !empty($_GET['course']) || $focusAmount > 0)) {
    $pendingAmount = (float) ($_GET['amount'] ?? 0);
    $pendingRow = [
        'payment_code' => 'PENDING-' . ($focusBookingId > 0 ? $focusBookingId : 'NEW'),
        'booking_id'   => $focusBookingId,
        'booking_code' => $focusRef !== '' ? $focusRef : (string) ($_GET['code'] ?? ''),
        'subject_code' => (string) ($_GET['code'] ?? ''),
        'subject_name' => (string) ($_GET['course'] ?? 'Tutoring Session'),
        'tutor_name'   => (string) ($_GET['tutor'] ?? ''),
        'session_date' => (string) ($_GET['date'] ?? ''),
        'start_time'   => (string) ($_GET['time'] ?? ''),
        'end_time'     => '',
        'venue'        => (string) ($_GET['venue'] ?? ''),
        'amount'       => $pendingAmount,
        'method'       => '',
        'status'       => 'Pending',
    ];
    $pendingTotal += $pendingAmount;
    $pendingCount++;
}

if ($pendingRow === null && $focusBookingId === 0 && $focusRef === '' && empty($_GET['course']) && $focusAmount <= 0) {
    $uSql = "
    SELECT
        ba.booking_id,
        CONCAT('BK-', ba.booking_id) AS booking_code,
        CONCAT('PENDING-', ba.booking_id) AS payment_code,
        ba.payment_status AS attendance_payment_status,
        ba.booking_status,
        st.date AS session_date,
        st.time AS start_time,
        st.end_time,
        st.venue,
        s.subject_code,
        s.subject_name,
        t.full_name AS tutor_name,
        20.00 AS amount,
        '' AS method,
        'Pending' AS status
    FROM booking_attendance ba
    LEFT JOIN subject_timeslots st ON st.slot_id = ba.slot_id
    LEFT JOIN subject s ON s.subject_id = st.subject_id
    LEFT JOIN tutor t ON t.tutor_id = st.tutor_id
    WHERE ba.student_id = ?
      AND UPPER(COALESCE(ba.payment_status, 'UNPAID')) <> 'PAID'
      AND UPPER(COALESCE(ba.booking_status, '')) NOT IN ('CANCELLED', 'CANCEL_REQUESTED', 'COMPLETED')
      AND NOT EXISTS (
          SELECT 1 FROM payments p2
          WHERE p2.booking_id = ba.booking_id
            AND p2.student_id = ba.student_id
            AND LOWER(COALESCE(p2.status, '')) = 'paid'
      )
    ORDER BY ba.booking_id DESC
    LIMIT 1
";
    if ($stmt = $conn->prepare($uSql)) {
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        if ($uRow = $stmt->get_result()->fetch_assoc()) {
            $uBid = (int) ($uRow['booking_id'] ?? 0);
            if ($uBid <= 0 || !isset($paidBookingIds[$uBid])) {
                $pendingRow = $uRow;
                $pendingTotal += (float) $uRow['amount'];
                $pendingCount++;
            }
        }
        $stmt->close();
    }
}

$historyRows = $paymentRows;

if ($pendingRow !== null) {
    $pendingBid = (int) ($pendingRow['booking_id'] ?? 0);
    $alreadyInHistory = isset($paidBookingIds[$pendingBid]);

    if (!$alreadyInHistory) {
        foreach ($historyRows as $hRow) {
            if ($pendingBid > 0 && (int) ($hRow['booking_id'] ?? 0) === $pendingBid) {
                $alreadyInHistory = true;
                break;
            }
        }
    }

    if (!$alreadyInHistory) {
        $historyRows[] = $pendingRow;
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PeerLearn | My Payment</title>
    <link
        href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@600;700;800&display=swap"
        rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/student.css">
    <style>
        body.student-dashboard .wrap {
            width: calc(100% - 220px);
            overflow-x: clip;
        }

        body.student-dashboard main {
            max-width: 100%;
        }

        .pay-pending {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            flex-wrap: wrap;
            border-left: 4px solid #f59e0b !important;
            border-top-left-radius: 12px;
            border-bottom-left-radius: 12px;
        }

        .pay-pending>div:first-child {
            flex: 1 1 340px;
            min-width: 0;
        }

        .pay-pending-meta {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
            margin-bottom: 6px;
        }

        .pay-pending-right {
            display: flex;
            align-items: center;
            gap: 14px;
            flex-shrink: 0;
        }

        .pay-toolbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
            margin-bottom: 12px;
        }

        .pay-filters {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
            max-width: 100%;
        }

        .pay-search {
            width: 220px;
            max-width: 100%;
            margin-top: 0;
        }

        .pay-pill.on {
            background: #1668dc;
            color: #fff;
            border-color: #1668dc;
        }

        .pay-backdrop {
            position: fixed;
            inset: 0;
            background: rgba(20, 41, 75, 0.55);
            display: none;
            align-items: center;
            justify-content: center;
            padding: 16px;
            z-index: 999;
        }

        .pay-backdrop.open {
            display: flex;
        }

        /* payment box */
        .pay-modal {
            width: 100%;
            max-width: 600px;
            background: #fff;
            border: 1px solid #e1e7f0;
            border-radius: 12px;
            box-shadow: 0 20px 50px rgba(20, 41, 75, 0.22);
            overflow: hidden;
        }

        .pay-modal-h {
            padding: 16px 20px;
            border-bottom: 1px solid #e1e7f0;
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 12px;
        }

        /* payment method input box */
        #mMethod {
            width: 100%;
            min-height: 48px;
            padding: 12px 14px;
            font-size: 15px;
            margin-top: 6px;
            border-radius: 10px;
        }

        .pay-x {
            border: 0;
            background: #f1f5f9;
            font-size: 26px;
            font-weight: 700;
            color: #334155;
            line-height: 1;
            width: 36px;
            height: 36px;
            border-radius: 8px;
            display: grid;
            place-items: center;
            flex-shrink: 0;
            cursor: pointer;
        }

        .pay-x:hover {
            background: #e2e8f0;
            color: #0f172a;
        }

        .pay-modal-b {
            padding: 18px 20px;
            display: grid;
            gap: 12px;
        }

        .pay-box {
            background: #f5f8fd;
            border: 1px solid #e1e7f0;
            border-radius: 8px;
            padding: 12px 14px;
            display: grid;
            gap: 6px;
        }

        .pay-box>div {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
        }

        .pay-box span {
            color: #6b7a90;
        }

        .pay-step-row {
            background: #fffbeb;
            border: 1px solid #fde68a;
            border-radius: 8px;
            padding: 12px 14px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
        }

        .pay-step-row.done {
            background: #f0fdf4;
            border-color: #bbf7d0;
        }

        .pay-drop-locked {
            opacity: 0.55;
            cursor: not-allowed !important;
        }

        .pay-picked {
            color: #0b63d6;
            font-weight: 700;
            font-size: 12px;
            margin-top: 4px;
            display: block;
        }

        .pay-modal-f {
            padding: 12px 20px;
            border-top: 1px solid #e1e7f0;
            display: flex;
            justify-content: flex-end;
            gap: 8px;
        }

        @media (max-width: 700px) {
            body.student-dashboard .wrap {
                width: 100%;
            }
        }

        .pay-footer {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
            margin-top: 14px;
            padding-top: 14px;
            border-top: 1px solid #e6ecf5;
            font-size: 13px;
            color: #334155;
        }

        .pay-pagination {
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .pay-page-btn {
            min-width: 34px;
            height: 34px;
            padding: 0 10px;
            border: 1px solid #dbe3ef;
            background: #fff;
            color: #64748b;
            border-radius: 8px;
            font-weight: 600;
            cursor: pointer;
        }

        .pay-page-btn.active {
            background: #1668dc;
            border-color: #1668dc;
            color: #fff;
        }

        .pay-page-btn:disabled {
            opacity: 0.45;
            cursor: not-allowed;
        }

        .pay-toast {
            position: fixed;
            top: 20px;
            right: 24px;
            left: 244px;
            background: #fff;
            border: 1px solid #e1e7f0;
            border-left: 4px solid #16a34a;
            border-radius: 10px;
            padding: 14px 18px;
            box-shadow: 0 12px 30px rgba(20, 41, 75, 0.14);
            font-size: 14px;
            color: #0f172a;
            display: none;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            z-index: 10000;
        }

        .pay-toast.show {
            display: flex;
        }

        @media (max-width: 700px) {
            .pay-toast {
                left: 16px;
                right: 16px;
            }
        }

        .pay-pending-left {
            display: flex;
            align-items: center;
            gap: 14px;
            flex: 1 1 340px;
            min-width: 0;
        }

        .pay-pending-icon {
            width: 48px;
            height: 48px;
            border-radius: 12px;
            background: #eef4ff;
            color: #1668dc;
            display: grid;
            place-items: center;
            flex-shrink: 0;
        }

        .pay-section-title {
            margin: 18px 0 10px;
            font-size: 16px;
            font-weight: 700;
            color: #0f172a;
            line-height: 1.3;
        }

        .pay-pending {
            margin-top: 0 !important;
            border-left: 4px solid #f59e0b !important;
            border-radius: 12px;
            overflow: hidden;
        }
    </style>
</head>

<body class="student-dashboard">
    <aside class="side">
        <div class="brand"><img src="../assets/images/logo.jpeg" alt="PeerLearn"></div>
        <small>STUDENT NAVIGATION</small>
        <nav>
            <a href="dashboard.php"><i>▦</i>Student Dashboard</a>
            <a href="tutor-profile.php"><i>♙</i>Tutor Profile</a>
            <a href="schedule.php"><i>◷</i>Available Schedule</a>
            <a href="bookings.php"><i>▤</i>My Bookings</a>
            <a href="payment.php" class="active"><i>▯</i>My Payment</a>
            <a href="attendance.php"><i>▯</i>Attendance &amp; Learning Materials</a>
            <a href="feedback.php"><i>✎</i>Feedback</a>
            <a href="profile.php"><i>☺</i>My Profile</a>
        </nav>
        <div class="help-box"><span class="dash-help-icon">▤</span>
            <div><b>Need help?</b><br><small>Visit student support</small></div>
        </div>
        <a class="logout" href="../logout.php">⇥ &nbsp; Log out</a>
    </aside>

    <div class="wrap">
        <header class="top">
            <button type="button" class="menu" aria-label="Toggle navigation" aria-expanded="false">☰</button>
            <div class="me">
                <span class="av"><?= htmlspecialchars($studentInitials) ?></span>
                <div><b><?= htmlspecialchars($studentName) ?></b><br><small>Student · <?= htmlspecialchars($studentMatric) ?></small></div>
            </div>
        </header>

        <main>
            <div class="title dash-intro">
                <div>
                    <small class="eyebrow">STUDENT PORTAL / PAYMENT</small>
                    <h1>My Payment</h1>
                    <p>View your tutoring fee summary, pending payments, and payment history.</p>
                </div>
            </div>

            <div class="grid c2 dash-stats">
                <div class="card stat">
                    <i class="green" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                            stroke-linecap="round" stroke-linejoin="round" width="18" height="18">
                            <circle cx="12" cy="12" r="9" />
                            <polyline points="8.5 12.2 10.8 14.5 15.5 9.5" />
                        </svg>
                    </i>
                    <div>
                        <small>Total Paid</small>
                        <strong id="kpiTotalPaid">RM <?= number_format($totalPaid, 2) ?></strong>
                        <small id="kpiPaidCount"><?= $paidCount ?> paid payments</small>
                    </div>
                </div>
                <div class="card stat">
                    <i class="amber" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                            stroke-linecap="round" stroke-linejoin="round" width="18" height="18">
                            <circle cx="12" cy="12" r="9" />
                            <polyline points="12 7 12 12 15.5 14" />
                        </svg>
                    </i>
                    <div>
                        <small>Pending Payment</small>
                        <strong id="kpiPendingAmt">RM <?= number_format($pendingTotal, 2) ?></strong>
                        <small id="kpiPendingCount"><?= $pendingCount ?> awaiting payment</small>
                    </div>
                </div>
            </div>

            <h2 class="pay-section-title">Pending Payment</h2>
            <?php if ($pendingRow): ?>
                <?php
                $pCode     = (string) ($pendingRow['payment_code'] ?? '');
                $bCode     = (string) ($pendingRow['booking_code'] ?? '');
                $subjText  = trim(($pendingRow['subject_code'] ?? '') . ' · ' . ($pendingRow['subject_name'] ?? ''), ' ·');
                $tutor     = (string) ($pendingRow['tutor_name'] ?? 'Assigned Tutor');
                $amtFmt    = 'RM ' . number_format((float) ($pendingRow['amount'] ?? 0), 2);
                $timeRange = substr((string) ($pendingRow['start_time'] ?? ''), 0, 5)
                    . (!empty($pendingRow['end_time']) ? ' – ' . substr((string) $pendingRow['end_time'], 0, 5) : '');
                $rawDate = trim((string) ($pendingRow['session_date'] ?? ''));
                $ts = $rawDate !== '' ? strtotime($rawDate) : false;
                $datePart = $ts !== false ? date('d M Y', $ts) : $rawDate;
                $dateLabel = $datePart !== ''
                    ? $datePart . ($timeRange !== '' ? ' · ' . $timeRange : '')
                    : $timeRange;
                ?>
                <section class="card pay-pending" id="pendingPaymentBanner">
                    <div class="pay-pending-left">
                        <div class="pay-pending-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"
                                stroke-linecap="round" stroke-linejoin="round" width="22" height="22">
                                <rect x="3" y="6" width="18" height="12" rx="2" />
                                <circle cx="12" cy="12" r="2.3" />
                                <path d="M6 9h.01M18 15h.01" />
                            </svg>
                        </div>
                        <div>
                            <div class="pay-pending-meta">
                                <span class="tag amber">● Awaiting payment</span>
                                <small class="eyebrow"><?= htmlspecialchars($bCode) ?></small>
                            </div>
                            <h2><?= htmlspecialchars($subjText) ?></h2>
                            <p><?= htmlspecialchars($dateLabel) ?>   <b>·</b>   Tutor: <?= htmlspecialchars($tutor) ?></p>
                        </div>
                    </div>
                    <div class="pay-pending-right">
                        <div>
                            <small>Amount due</small>
                            <strong><?= htmlspecialchars($amtFmt) ?></strong>
                        </div>
                        <button type="button" class="btn open-pay-modal"
                            data-pay-id="<?= htmlspecialchars($pCode) ?>"
                            data-booking="<?= htmlspecialchars($bCode) ?>"
                            data-subject="<?= htmlspecialchars($subjText) ?>"
                            data-tutor="<?= htmlspecialchars($tutor) ?>"
                            data-amount="<?= htmlspecialchars($amtFmt) ?>">Pay Now ›</button>
                    </div>
                </section>
            <?php endif; ?>

            <section class="card">
                <div class="pay-toolbar">
                    <div>
                        <h2>Payment History</h2>
                        <small id="paymentCountText"><?= count($historyRows) ?> of <?= count($historyRows) ?> payment records</small>
                    </div>
                    <div class="pay-filters">
                        <input type="search" id="paySearch" class="pay-search"
                            placeholder="Search ID, ref, or subject...">
                        <button type="button" class="btn pill pay-pill on" data-filter="all">All</button>
                        <button type="button" class="btn pill pay-pill" data-filter="paid">Paid</button>
                        <button type="button" class="btn pill pay-pill" data-filter="pending">Pending</button>
                    </div>
                </div>

                <div class="scroll">
                    <table>
                        <thead>
                            <tr>
                                <th>Payment ID</th>
                                <th>Booking Ref</th>
                                <th>Subject</th>
                                <th>Session Date</th>
                                <th>Amount</th>
                                <th>Method</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody id="paymentTableBody">
                            <?php foreach ($historyRows as $r): ?>
                                <?php
                                $statusLower = strtolower((string) ($r['status'] ?? 'pending'));
                                $isPaid      = $statusLower === 'paid';
                                $pCode       = (string) ($r['payment_code'] ?? '');
                                $bCode       = (string) ($r['booking_code'] ?? '');
                                if ($bCode === '' && !empty($r['booking_id'])) {
                                    $bCode = 'BK-' . (int) $r['booking_id'];
                                }
                                $subjCode    = trim((string) ($r['subject_code'] ?? ''));
                                $subjName    = trim((string) ($r['subject_name'] ?? ''));
                                $subjText    = trim($subjCode . ($subjCode !== '' && $subjName !== '' ? ' - ' : '') . $subjName);
                                if ($subjText === '') {
                                    $subjText = '—';
                                }

                                $rawDate = trim((string) ($r['session_date'] ?? ''));
                                $ts      = $rawDate !== '' ? strtotime($rawDate) : false;
                                $dateText = $ts !== false ? date('d M Y', $ts) : '—';
                                $timeShort = substr((string) ($r['start_time'] ?? ''), 0, 5);
                                if ($dateText !== '—' && $timeShort !== '') {
                                    $dateText .= ' · ' . $timeShort;
                                }

                                $amtFmt      = 'RM ' . number_format((float) ($r['amount'] ?? 0), 2);
                                $methodText  = (string) ($r['method'] ?? '');
                                $tutorText   = (string) ($r['tutor_name'] ?? '');
                                $receiptPath = (string) ($r['receipt_path'] ?? '');
                                ?>
                                <tr data-status="<?= htmlspecialchars($statusLower) ?>" data-pay-id="<?= htmlspecialchars($pCode) ?>">
                                    <td><b><?= htmlspecialchars($pCode) ?></b></td>
                                    <td><?= htmlspecialchars($bCode !== '' ? $bCode : '—') ?></td>
                                    <td><?= htmlspecialchars($subjText) ?></td>
                                    <td><?= htmlspecialchars($dateText) ?></td>
                                    <td><?= htmlspecialchars($amtFmt) ?></td>
                                    <td class="col-method"><?= htmlspecialchars($methodText !== '' ? $methodText : '—') ?></td>
                                    <td class="col-status">
                                        <?php if ($isPaid): ?>
                                            <span class="tag green">Paid</span>
                                        <?php else: ?>
                                            <span class="tag amber">Pending</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="col-action">
                                        <?php if ($isPaid): ?>
                                            <button type="button" class="btn ghost open-receipt-modal"
                                                data-pay-id="<?= htmlspecialchars($pCode) ?>"
                                                data-booking="<?= htmlspecialchars($bCode) ?>"
                                                data-method="<?= htmlspecialchars($methodText) ?>"
                                                data-amount="<?= htmlspecialchars($amtFmt) ?>"
                                                data-receipt="<?= htmlspecialchars($receiptPath) ?>">Receipt</button>
                                        <?php else: ?>
                                            <button type="button" class="btn ghost open-pay-modal"
                                                data-pay-id="<?= htmlspecialchars($pCode) ?>"
                                                data-booking="<?= htmlspecialchars($bCode) ?>"
                                                data-subject="<?= htmlspecialchars($subjText) ?>"
                                                data-tutor="<?= htmlspecialchars($tutorText) ?>"
                                                data-amount="<?= htmlspecialchars($amtFmt) ?>">Pay Now</button>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div class="pay-footer">
                    <span id="payShowingText">Showing 5 of 5 records</span>
                    <div class="pay-pagination" id="payPagination">
                        <button type="button" class="pay-page-btn" id="prevPageBtn"
                            aria-label="Previous page">&lsaquo;</button>
                        <button type="button" class="pay-page-btn active" data-page="1">1</button>
                        <button type="button" class="pay-page-btn" id="nextPageBtn"
                            aria-label="Next page">&rsaquo;</button>
                    </div>
                </div>
            </section>

            <footer>© 2026 PeerLearn | UMPSA. All Rights Reserved.</footer>
        </main>
    </div>

    <!-- Modal Upload Receipt -->
    <div id="payModal" class="pay-backdrop" aria-hidden="true">
        <div class="pay-modal" role="dialog" aria-modal="true" aria-labelledby="payModalTitle">
            <div class="pay-modal-h">
                <div>
                    <small class="eyebrow" id="payModalMeta">PAY-2026-015 · BK-1048</small>
                    <h2 id="payModalTitle">Submit Payment Receipt</h2>
                </div>
                <button type="button" class="pay-x" id="closePayModal" aria-label="Close">&times;</button>
            </div>
            <form id="payProofForm" class="pay-modal-b" onsubmit="return false;">
                <div class="pay-box">
                    <div><span>Subject</span><strong id="mSubject">—</strong></div>
                    <div><span>Assigned Tutor</span><strong id="mTutor">—</strong></div>
                    <div><span>Amount Due</span><strong id="mAmount">—</strong></div>
                </div>
                <label>Payment Method
                    <select id="mMethod" required>
                        <option value="FPX Online">FPX Online</option>
                        <option value="DuitNow QR">DuitNow QR</option>
                        <option value="Bank Transfer">Bank Transfer</option>
                    </select>
                </label>
                <div class="pay-step-row" id="downloadStepBox">
                    <div>
                        <b>Step 1: Download Payment Receipt / Slip</b><br>
                        <small id="downloadHint">Download the receipt first to unlock upload.</small>
                    </div>
                    <button type="button" class="btn ghost" id="downloadReceiptBtn">Download Receipt</button>
                </div>
                <label class="drop pay-drop-locked" id="uploadDropLabel" for="mReceiptFile">
                    <b>Step 2: Upload Receipt File</b><br>
                    <small>PDF, JPG, or PNG (max 5 MB)</small>
                    <span class="pay-picked" id="mReceiptFileName">Locked — download receipt first</span>
                    <input type="file" id="mReceiptFile" accept=".pdf,.jpg,.jpeg,.png" hidden required disabled>
                </label>
                <small>Receipt will be sent to your tutor for verification</small>
                <div class="pay-modal-f">
                    <button type="button" class="btn ghost" id="cancelPayModal">Cancel</button>
                    <button type="submit" class="btn" id="sendReceiptBtn" disabled>Pay &amp; Send Receipt</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Receipt Preview -->
    <div id="receiptModal" class="pay-backdrop" aria-hidden="true">
        <div class="pay-modal" role="dialog" aria-modal="true" aria-labelledby="receiptModalTitle">
            <div class="pay-modal-h">
                <div>
                    <small class="eyebrow" id="rMeta">PAY-2026-014 · BK-1042</small>
                    <h2 id="receiptModalTitle">Payment Receipt</h2>
                </div>
                <button type="button" class="pay-x" id="closeReceiptModal" aria-label="Close">&times;</button>
            </div>
            <div class="pay-modal-b">
                <div class="pay-box">
                    <div><span>Payment Method</span><strong id="rMethod">—</strong></div>
                    <div><span>Amount Paid</span><strong id="rAmount">—</strong></div>
                    <div><span>Status</span><strong>Verified / Paid</strong></div>
                </div>
                <small>Preview resit statik untuk fasa HTML sebelum sambung ke backend.</small>
                <div class="pay-modal-f">
                    <button type="button" class="btn" id="doneReceiptModal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <div id="payToast" class="pay-toast" role="status" aria-live="polite">
        <span id="payToastMsg">Payment successfully.</span>
        <button type="button" class="pay-x" id="closePayToast" aria-label="Dismiss"
            style="width:28px;height:28px;font-size:18px;">&times;</button>
    </div>

    <script>
        const menuButton = document.querySelector('.menu');
        const sidebar = document.querySelector('.side');
        menuButton?.addEventListener('click', () => {
            const open = sidebar.classList.toggle('open');
            menuButton.setAttribute('aria-expanded', String(open));
        });

        const payModal = document.getElementById('payModal');
        const receiptModal = document.getElementById('receiptModal');
        const payForm = document.getElementById('payProofForm');
        const fileInput = document.getElementById('mReceiptFile');
        const fileNameEl = document.getElementById('mReceiptFileName');
        const downloadBtn = document.getElementById('downloadReceiptBtn');
        const downloadStepBox = document.getElementById('downloadStepBox');
        const downloadHint = document.getElementById('downloadHint');
        const uploadDropLabel = document.getElementById('uploadDropLabel');
        const sendReceiptBtn = document.getElementById('sendReceiptBtn');
        const payToast = document.getElementById('payToast');
        const payToastMsg = document.getElementById('payToastMsg');

        let activePayId = '',
            activeBooking = '',
            activeAmount = '',
            activeSubject = '',
            activeTutor = '';
        let receiptDownloaded = false;
        let toastTimer = null;

        function showToast(message = 'Payment successfully.') {
            if (!payToast || !payToastMsg) return;
            payToastMsg.textContent = message;
            payToast.classList.add('show');
            clearTimeout(toastTimer);
            toastTimer = setTimeout(() => payToast.classList.remove('show'), 4000);
        }

        document.getElementById('closePayToast')?.addEventListener('click', () => {
            payToast?.classList.remove('show');
        });

        function setUploadUnlocked(unlocked) {
            receiptDownloaded = unlocked;
            if (fileInput) fileInput.disabled = !unlocked;
            if (sendReceiptBtn) sendReceiptBtn.disabled = !unlocked;
            if (uploadDropLabel) {
                uploadDropLabel.classList.toggle('pay-drop-locked', !unlocked);
                uploadDropLabel.style.cursor = unlocked ? 'pointer' : 'not-allowed';
            }
            if (downloadStepBox) downloadStepBox.classList.toggle('done', unlocked);
            if (downloadHint) {
                downloadHint.textContent = unlocked ?
                    'Receipt downloaded. You can now upload your receipt file.' :
                    'Download the receipt first to unlock upload.';
            }
            if (fileNameEl && !unlocked) {
                fileNameEl.textContent = 'Locked — download receipt first';
            }
        }

        function openModal(modal) {
            if (!modal) return;
            modal.classList.add('open');
            modal.setAttribute('aria-hidden', 'false');
        }

        function closeModals() {
            [payModal, receiptModal].forEach((m) => {
                if (!m) return;
                m.classList.remove('open');
                m.setAttribute('aria-hidden', 'true');
            });
        }

        document.addEventListener('click', (e) => {
            const openPay = e.target.closest('.open-pay-modal');
            if (openPay) {
                e.preventDefault();
                activePayId = openPay.dataset.payId || '';
                activeBooking = openPay.dataset.booking || '';
                activeAmount = openPay.dataset.amount || '';
                activeSubject = openPay.dataset.subject || '—';
                activeTutor = openPay.dataset.tutor || '—';

                document.getElementById('payModalMeta').textContent = `${activePayId} · ${activeBooking}`;
                document.getElementById('mSubject').textContent = activeSubject;
                document.getElementById('mTutor').textContent = activeTutor;
                document.getElementById('mAmount').textContent = activeAmount || '—';

                if (fileInput) fileInput.value = '';
                setUploadUnlocked(false);
                openModal(payModal);
                return;
            }

            const openRcpt = e.target.closest('.open-receipt-modal');
            if (openRcpt) {
                e.preventDefault();
                document.getElementById('rMeta').textContent = `${openRcpt.dataset.payId || ''} · ${openRcpt.dataset.booking || ''}`;
                document.getElementById('rMethod').textContent = openRcpt.dataset.method || '—';
                document.getElementById('rAmount').textContent = openRcpt.dataset.amount || '—';
                openModal(receiptModal);
            }
        });

        downloadBtn?.addEventListener('click', () => {
            const method = document.getElementById('mMethod')?.value || 'FPX Online';
            const content = [
                'PeerLearn | UMPSA - Payment Slip',
                `Payment ID : ${activePayId}`,
                `Booking Ref: ${activeBooking}`,
                `Subject    : ${activeSubject}`,
                `Tutor      : ${activeTutor}`,
                `Amount Due : ${activeAmount}`,
                `Method     : ${method}`
            ].join('\n');

            const blob = new Blob([content], {
                type: 'text/plain;charset=utf-8'
            });
            const url = URL.createObjectURL(blob);
            const link = document.createElement('a');
            link.href = url;
            link.download = `Receipt-${activePayId || 'payment'}.txt`;
            document.body.appendChild(link);
            link.click();
            link.remove();
            URL.revokeObjectURL(url);

            setUploadUnlocked(true);
            if (fileNameEl) fileNameEl.textContent = 'No file selected';
        });

        document.getElementById('closePayModal')?.addEventListener('click', closeModals);
        document.getElementById('cancelPayModal')?.addEventListener('click', closeModals);
        document.getElementById('closeReceiptModal')?.addEventListener('click', closeModals);
        document.getElementById('doneReceiptModal')?.addEventListener('click', closeModals);

        payModal?.addEventListener('click', (e) => {
            if (e.target === payModal) closeModals();
        });
        receiptModal?.addEventListener('click', (e) => {
            if (e.target === receiptModal) closeModals();
        });

        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') {
                closeModals();
                sidebar?.classList.remove('open');
            }
        });

        fileInput?.addEventListener('change', () => {
            fileNameEl.textContent = fileInput.files?.[0]?.name || 'No file selected';
        });

        payForm?.addEventListener('submit', async (e) => {
            e.preventDefault();
            if (!receiptDownloaded) {
                showToast('Please download the receipt first before uploading.');
                return;
            }
            if (!fileInput?.files?.length) {
                showToast('Please select a receipt file to upload.');
                return;
            }

            const method = document.getElementById('mMethod')?.value || 'FPX Online';
            const fd = new FormData();
            fd.append('ajax_submit_payment', '1');
            fd.append('payment_code', activePayId);
            fd.append('booking_code', activeBooking);
            fd.append('booking_id', new URLSearchParams(window.location.search).get('booking_id') || '0');
            const urlAmount = new URLSearchParams(window.location.search).get('amount') || '';
            const modalAmountText = document.getElementById('mAmount')?.textContent || payModal?.textContent || '';
            const parsedModalAmount = (modalAmountText.match(/RM\s*([0-9]+(?:\.[0-9]{1,2})?)/i) || [])[1] || '';
            const submitAmount = (typeof activeAmount !== 'undefined' && Number(activeAmount) > 0) ?
                String(activeAmount) :
                (urlAmount || parsedModalAmount);
            fd.append('amount', submitAmount);
            fd.append('method', method);
            fd.append('receipt', fileInput.files[0]);

            if (sendReceiptBtn) sendReceiptBtn.disabled = true;
            try {
                const res = await fetch(window.location.href, {
                    method: 'POST',
                    body: fd
                });
                const data = await res.json();
                if (!res.ok || !data.ok) {
                    showToast(data.message || 'Failed to submit payment.');
                    if (sendReceiptBtn) sendReceiptBtn.disabled = false;
                    return;
                }
                closeModals();
                showToast('Payment submitted.');
                window.location.reload();
            } catch (err) {
                showToast('Network error while submitting payment.');
                if (sendReceiptBtn) sendReceiptBtn.disabled = false;
            }
        });

        let currentFilter = 'all';
        let currentPage = 1;
        const pageSize = 5;
        const searchInput = document.getElementById('paySearch');
        const pills = document.querySelectorAll('.pay-pill');
        const showingText = document.getElementById('payShowingText');
        const paginationEl = document.getElementById('payPagination');

        function renderPagination(totalPages) {
            if (!paginationEl) return;
            const prevDisabled = currentPage <= 1 ? 'disabled' : '';
            const nextDisabled = currentPage >= totalPages ? 'disabled' : '';
            let buttons = `<button type="button" class="pay-page-btn" id="prevPageBtn" aria-label="Previous page" ${prevDisabled}>&lsaquo;</button>`;
            for (let p = 1; p <= totalPages; p++) {
                const active = p === currentPage ? 'active' : '';
                buttons += `<button type="button" class="pay-page-btn ${active}" data-page="${p}">${p}</button>`;
            }
            buttons += `<button type="button" class="pay-page-btn" id="nextPageBtn" aria-label="Next page" ${nextDisabled}>&rsaquo;</button>`;
            paginationEl.innerHTML = buttons;
        }

        function applyFilters() {
            const q = (searchInput?.value || '').trim().toLowerCase();
            const rows = Array.from(document.querySelectorAll('#paymentTableBody tr'));
            const matched = rows.filter((row) => {
                const matchStatus = currentFilter === 'all' || row.dataset.status === currentFilter;
                const matchQuery = !q || row.textContent.toLowerCase().includes(q);
                return matchStatus && matchQuery;
            });

            const total = matched.length;
            const totalPages = Math.max(1, Math.ceil(total / pageSize));
            if (currentPage > totalPages) currentPage = totalPages;

            const start = (currentPage - 1) * pageSize;
            const end = start + pageSize;

            rows.forEach((row) => {
                row.style.display = 'none';
            });
            matched.slice(start, end).forEach((row) => {
                row.style.display = '';
            });

            const countEl = document.getElementById('paymentCountText');
            if (countEl) countEl.textContent = `${total} of ${rows.length} payment records`;

            if (showingText) {
                const shownStart = total === 0 ? 0 : start + 1;
                const shownEnd = Math.min(end, total);
                showingText.textContent = total === 0 ?
                    'Showing 0 of 0 records' :
                    `Showing ${shownStart}–${shownEnd} of ${total} records`;
            }

            renderPagination(totalPages);
        }

        paginationEl?.addEventListener('click', (e) => {
            const btn = e.target.closest('.pay-page-btn');
            if (!btn || btn.disabled) return;
            if (btn.id === 'prevPageBtn') currentPage--;
            else if (btn.id === 'nextPageBtn') currentPage++;
            else if (btn.dataset.page) currentPage = Number(btn.dataset.page);
            applyFilters();
        });

        pills.forEach((pill) => {
            pill.addEventListener('click', () => {
                pills.forEach((p) => p.classList.remove('on'));
                pill.classList.add('on');
                currentFilter = pill.dataset.filter;
                currentPage = 1;
                applyFilters();
            });
        });

        searchInput?.addEventListener('input', () => {
            currentPage = 1;
            applyFilters();
        });

        applyFilters();
    </script>
</body>

</html>