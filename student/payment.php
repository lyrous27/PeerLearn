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
    $ref = trim((string) ($_POST['ref'] ?? $_POST['booking_code'] ?? ''));
    $amount = isset($_POST['amount']) ? (float) $_POST['amount'] : 0.0;
    $method = trim((string) ($_POST['method'] ?? 'FPX Online'));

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
    $status = 'Paid';

    if ($receiptPath === null) {
        $uploadDir = __DIR__ . '/../uploads/receipts';
        if (is_dir($uploadDir) || mkdir($uploadDir, 0775, true)) {
            $fileName = 'rcpt_' . $userId . '_' . time() . '_' . bin2hex(random_bytes(3)) . '.html';
            $content = '<!doctype html><html><body>'
                . '<h2>PeerLearn Payment Receipt</h2>'
                . '<p>Code: ' . htmlspecialchars($paymentCode) . '</p>'
                . '<p>Booking ID: ' . (int) $bookingId . '</p>'
                . '<p>Amount: RM ' . number_format($amount, 2) . '</p>'
                . '<p>Method: ' . htmlspecialchars($method) . '</p>'
                . '<p>Status: ' . htmlspecialchars($status) . '</p>'
                . '</body></html>';
            if (file_put_contents($uploadDir . '/' . $fileName, $content) !== false) {
                $receiptPath = 'uploads/receipts/' . $fileName;
            }
        }
    }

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
        $updAtt = $conn->prepare(
            "UPDATE booking_attendance SET payment_status = 'PAID' WHERE booking_id = ?"
        );
        if ($updAtt) {
            $updAtt->bind_param('i', $bookingId);
            $updAtt->execute();
            $updAtt->close();
        }
    }

    echo json_encode([
        'ok' => true,
        'message' => 'Payment submitted successfully.',
        'payment_code' => $paymentCode,
        'booking_id' => $bookingId,
        'ref' => $ref,
        'amount' => number_format($amount, 2, '.', ''),
        'method' => $method,
        'status' => $status,
        'receipt_path' => $receiptPath,
    ]);
    exit;
}

$focusBookingId = isset($_GET['booking_id']) ? (int) $_GET['booking_id'] : 0;
$focusRef = trim((string) ($_GET['ref'] ?? ''));
$focusAmount = (float) ($_GET['amount'] ?? 0);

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
            $studentName = $row['full_name'] ?: $studentName;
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
    $st = strtolower((string) ($r['status'] ?? ''));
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
}

$paidBookingIds = [];
foreach ($paymentRows as $payRow) {
    $bid = (int) ($payRow['booking_id'] ?? 0);
    if (
        $bid > 0 && (
            strtolower((string) ($payRow['status'] ?? '')) === 'paid' ||
                strtoupper((string) ($payRow['attendance_payment_status'] ?? '')) === 'PAID'
        )
    ) {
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
        'booking_id' => $focusBookingId,
        'booking_code' => $focusRef !== '' ? $focusRef : (string) ($_GET['code'] ?? ''),
        'subject_code' => (string) ($_GET['code'] ?? ''),
        'subject_name' => (string) ($_GET['course'] ?? 'Tutoring Session'),
        'tutor_name' => (string) ($_GET['tutor'] ?? ''),
        'session_date' => (string) ($_GET['date'] ?? ''),
        'start_time' => (string) ($_GET['time'] ?? ''),
        'end_time' => '',
        'venue' => (string) ($_GET['venue'] ?? ''),
        'amount' => $pendingAmount,
        'method' => '',
        'status' => 'Pending',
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
    $pendingCode = (string) ($pendingRow['payment_code'] ?? '');
    $alreadyInHistory = ($pendingBid > 0 && isset($paidBookingIds[$pendingBid]));

    if (!$alreadyInHistory) {
        foreach ($historyRows as $hRow) {
            $hBid = (int) ($hRow['booking_id'] ?? 0);
            if ($pendingBid > 0 && $hBid === $pendingBid) {
                $alreadyInHistory = true;
                break;
            }
            if ($pendingBid === 0 && $pendingCode !== '' && (string) ($hRow['payment_code'] ?? '') === $pendingCode) {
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
        <link rel="stylesheet" href="../assets/css/dark-mode.css">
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


        <a class="logout" href="../logout.php">⇥ &nbsp; Log out</a>
    </aside>

    <div class="wrap">
        <header class="top">
            <button type="button" class="menu" aria-label="Toggle navigation" aria-expanded="false">☰</button>
            <div class="me">
                <span class="av"><?= htmlspecialchars($studentInitials) ?></span>
                <div><b><?= htmlspecialchars($studentName) ?></b><br><small>Student ·
                    <?= htmlspecialchars($studentMatric) ?></small></div>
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

                $pCode = (string) ($pendingRow['payment_code'] ?? '');
                $bCode = (string) ($pendingRow['booking_code'] ?? '');
                $subjText = trim(($pendingRow['subject_code'] ?? '') . ' · ' . ($pendingRow['subject_name'] ?? ''), ' ·');
                $tutor = (string) ($pendingRow['tutor_name'] ?? 'Assigned Tutor');
                $amtFmt = 'RM ' . number_format((float) ($pendingRow['amount'] ?? 0), 2);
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
                            <p>◷ &nbsp; <?= htmlspecialchars($dateLabel) ?> &nbsp;&nbsp; ♙ &nbsp; Tutor:
                <?= htmlspecialchars($tutor) ?>
                            </p>
                        </div>
                    </div>
                    <div class="pay-pending-right">
                        <div>
                            <small>Amount due</small>
                            <strong> <?= htmlspecialchars($amtFmt) ?></strong>
                        </div>
                        <button type="button" class="btn open-pay-modal" data-pay-id="<?= htmlspecialchars($pCode) ?>"
                            data-booking="<?= htmlspecialchars($pCode) ?>" data-subject="<?= htmlspecialchars($subjText) ?>"
                            data-tutor=<?= htmlspecialchars($tutor) ?>
                                        data-amount=" <?= htmlspecialchars($amtFmt) ?>">Pay Now &nbsp; ›</button>
                    </div>
                </section>
            <?php endif; ?>

            <section class="card">
                <div class="pay-toolbar">
                    <div>
                        <h2>Payment History</h2>
                        <small id="paymentCountText"><?= count($historyRows) ?> of <?= count($historyRows) ?> payment
                            records</small>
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

                                $statusLower = strtolower(trim((string)($r['status'] ?? 'pending')));
                                $isPaid = ($statusLower === 'paid');
                                $pCode = (string)($r['payment_code'] ?? '');
                                $bCode = (string)($r['booking_code'] ?? '');
                                if ($bCode === '' && !empty($r['booking_id'])) {
                                    $bCode = 'BK-' . (int) $r['booking_id'];
                                }

                                $subjCode = trim((string)($r['subject_code'] ?? ''));
                                $subjName = trim((string)($r['subject_name'] ?? ''));
                                $subjText = trim($subjCode . ($subjCode !== '' && $subjName !== '' ? ' - ' : '') . $subjName);
                                if ($subjText === '') {
                                    $subjText = '-';
                                }

                                $rawDate = trim((string)($r['session_date'] ?? ''));
                                $ts = ($rawDate !== '') ? strtotime($rawDate) : false;
                                $dateText = ($ts !== false) ? date('d M Y', $ts) : '-';
                                $timeShort = substr((string)($r['start_time'] ?? ''), 0, 5);
                                if ($dateText !== '-' && $timeShort !== '') {
                                    $dateText .= ' · ' . $timeShort;
                                }

                                $amtFmt = 'RM ' . number_format((float)($r['amount'] ?? 0), 2);
                                $methodText = trim((string)($r['method'] ?? ''));
                                $tutorText = trim((string)($r['tutor_name'] ?? ''));
                                $receiptPath = trim((string)($r['receipt_path'] ?? ''));
                                ?>
                                <tr data-status="<?= htmlspecialchars($statusLower, ENT_QUOTES, 'UTF-8') ?>"
                                    data-pay-id="<?= htmlspecialchars($pCode, ENT_QUOTES, 'UTF-8') ?>">
                                    <td><b><?= htmlspecialchars($pCode, ENT_QUOTES, 'UTF-8') ?></b></td>
                                    <td><?= htmlspecialchars($bCode !== '' ? $bCode : '-', ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><?= htmlspecialchars($subjText, ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><?= htmlspecialchars($dateText, ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><?= htmlspecialchars($amtFmt, ENT_QUOTES, 'UTF-8') ?></td>
                                    <td
                                        class="col-method"><?= htmlspecialchars($methodText !== '' ? $methodText : '-', ENT_QUOTES, 'UTF-8') ?></td>
                                    <td class="col-status">
                                <?php if ($isPaid): ?>
                                    <span class="tag green">● Paid</span>
                                <?php else: ?>
                                    <span class="tag amber">● Pending</span>
                                <?php endif; ?>
                                    </td>
                                    <td class="col-action">
                                <?php if ($isPaid): ?>
                                    <button type="button" class="btn ghost open-receipt-modal"
                                        data-pay-id="<?= htmlspecialchars($pCode, ENT_QUOTES, 'UTF-8') ?>"
                                        data-booking="<?= htmlspecialchars($bCode, ENT_QUOTES, 'UTF-8') ?>"
                                        data-method="<?= htmlspecialchars($methodText, ENT_QUOTES, 'UTF-8') ?>"
                                        data-amount="<?= htmlspecialchars($amtFmt, ENT_QUOTES, 'UTF-8') ?>"
                                        data-receipt="<?= htmlspecialchars($receiptPath, ENT_QUOTES, 'UTF-8') ?>">Receipt</button>
                                <?php else: ?>
                                    <button type="button" class="btn ghost open-pay-modal"
                                        data-pay-id="<?= htmlspecialchars($pCode, ENT_QUOTES, 'UTF-8') ?>"
                                        data-booking="<?= htmlspecialchars($bCode, ENT_QUOTES, 'UTF-8') ?>"
                                        data-subject="<?= htmlspecialchars($subjText, ENT_QUOTES, 'UTF-8') ?>"
                                        data-tutor="<?= htmlspecialchars($tutorText, ENT_QUOTES, 'UTF-8') ?>"
                                        data-amount="<?= htmlspecialchars($amtFmt, ENT_QUOTES, 'UTF-8') ?>">Pay
                                        Now</button>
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

    <!-- Modal Direct Payment & Auto Receipt -->
    <div id="payModal" class="pay-backdrop" aria-hidden="true">
        <div class="pay-modal" role="dialog" aria-modal="true" aria-labelledby="payModalTitle">
            <div class="pay-modal-h">
                <div>
                    <small class="eyebrow" id="payModalMeta"></small>
                    <h2 id="payModalTitle">Pay &amp; Send Receipt</h2>
                </div>
                <button type="button" class="pay-x" id="closePayModal" aria-label="Close">&times;</button>
            </div>

            <form id="payReceiptForm" method="POST" action="pay_submit.php">
                <input type="hidden" name="payment_id" id="payIdInput" value="">
                <input type="hidden" name="booking_id" id="bookingIdInput" value="">
                <input type="hidden" name="auto_receipt" value="1">

                <div class="pay-modal-b">
                    <div class="pay-box">
                        <div><span>Subject</span><strong id="paySubject">—</strong></div>
                        <div><span>Assigned Tutor</span><strong id="payTutor">—</strong></div>
                        <div><span>Amount Due</span><strong id="payAmount">—</strong></div>
                    </div>

                    <label for="mMethod">Payment Method
                        <select id="mMethod" name="payment_method" required>
                            <option value="FPX Online">FPX Online</option>
                            <option value="DuitNow QR">DuitNow QR</option>
                            <option value="Bank Transfer">Bank Transfer</option>
                        </select>
                    </label>

                    <div class="pay-auto-box" id="autoReceiptBox">
                        <b>Automatic Payment &amp; Receipt Delivery</b><br>
                        <small id="autoReceiptHint">
                            Once payment succeeds, your receipt will be generated automatically and sent to your tutor
                            for
                            verification.
                        </small>
                    </div>
                </div>

                <div class="pay-modal-f">
                    <button type="button" class="btn ghost" id="cancelPayModal">Cancel</button>
                    <button type="submit" class="btn" id="sendReceiptBtn">Pay &amp; Send Receipt</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Receipt Preview -->
    <div id="receiptModal" class="pay-backdrop" aria-hidden="true">
        <div class="pay-modal" role="dialog" aria-modal="true" aria-labelledby="receiptModalTitle">
            <div class="pay-modal-h">
                <div>
                    <small class="eyebrow" id="rMeta"></small>
                    <h2 id="receiptModalTitle">Payment Receipt</h2>
                </div>
                <button type="button" class="pay-x" id="closeReceiptModal" aria-label="Close">&times;</button>
            </div>

            <div class="pay-modal-b">
                <div class="pay-box">
                    <div><span>Receipt No.</span><strong id="rNo">—</strong></div>
                    <div><span>Payment Method</span><strong id="rMethod">—</strong></div>
                    <div><span>Amount Paid</span><strong id="rAmount">—</strong></div>
                    <div><span>Status</span><strong id="rStatus">Sent to Tutor · Pending Verification</strong></div>
                </div>
                <small id="rNote">Receipt generated automatically after payment and sent to your tutor.</small>
            </div>

            <div class="pay-modal-f">
                <button type="button" class="btn" id="doneReceiptModal">Close</button>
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
            const open = sidebar?.classList.toggle('open');
            menuButton.setAttribute('aria-expanded', String(Boolean(open)));
        });

        const payModal = document.getElementById('payModal');
        const receiptModal = document.getElementById('receiptModal');
        const payForm = document.getElementById('payReceiptForm');
        const sendReceiptBtn = document.getElementById('sendReceiptBtn');
        const payToast = document.getElementById('payToast');
        const payToastMsg = document.getElementById('payToastMsg');

        let activePayId = '';
        let activeBooking = '';
        let activeAmount = '';
        let activeSubject = '';
        let activeTutor = '';
        let toastTimer = null;

        function showToast(message = 'Payment successfully.') {
            if (!payToast) return;
            if (payToastMsg) payToastMsg.textContent = message;
            payToast.classList.add('show');
            clearTimeout(toastTimer);
            toastTimer = setTimeout(() => payToast.classList.remove('show'), 4000);
        }

        document.getElementById('closePayToast')?.addEventListener('click', () => {
            payToast?.classList.remove('show');
        });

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

        function fillReceiptModal({
            payId,
            booking,
            receiptNo,
            method,
            amount,
            status,
            receiptPath
        }) {
            const rMeta = document.getElementById('rMeta');
            const rNo = document.getElementById('rNo');
            const rMethod = document.getElementById('rMethod');
            const rAmount = document.getElementById('rAmount');
            const rStatus = document.getElementById('rStatus');
            const rImg = document.getElementById('rReceiptImg');

            if (rMeta) rMeta.textContent = `${payId || ''} · ${booking || ''}`;
            if (rNo) rNo.textContent = receiptNo || `RCP-${Date.now().toString().slice(-6)}`;
            if (rMethod) rMethod.textContent = method || '-';
            if (rAmount) rAmount.textContent = amount || '-';
            if (rStatus) rStatus.textContent = status || 'Sent to Tutor · Pending Verification';

            if (rImg) {
                const cleanPath = (receiptPath || '').trim().replace(/^\/+/, '');
                rImg.src = cleanPath ? `../${cleanPath}` : '';
                rImg.style.display = cleanPath ? 'block' : 'none';
            }
        }

        function parseAmount(text) {
            const num = parseFloat(String(text || '').replace(/[^0-9.]/g, ''));
            return Number.isFinite(num) ? num : 0;
        }

        function syncTotalsAndBanner() {
            const rows = Array.from(document.querySelectorAll('#paymentTableBody tr'));
            const paidRows = rows.filter((r) => r.dataset.status === 'paid');
            const pendingRows = rows.filter((r) => r.dataset.status === 'pending');

            const paidTotal = paidRows.reduce((sum, r) => sum + parseAmount(r.children[4]?.textContent), 0);
            const pendingTotal = pendingRows.reduce((sum, r) => sum + parseAmount(r.children[4]?.textContent), 0);

            const kpiTotalPaid = document.getElementById('kpiTotalPaid');
            const kpiPaidCount = document.getElementById('kpiPaidCount');
            const kpiPendingAmt = document.getElementById('kpiPendingAmt');
            const kpiPendingCount = document.getElementById('kpiPendingCount');

            if (kpiTotalPaid) kpiTotalPaid.textContent = `RM ${paidTotal.toFixed(2)}`;
            if (kpiPaidCount) kpiPaidCount.textContent = `${paidRows.length} paid payments`;
            if (kpiPendingAmt) kpiPendingAmt.textContent = `RM ${pendingTotal.toFixed(2)}`;
            if (kpiPendingCount) kpiPendingCount.textContent = `${pendingRows.length} awaiting payment`;

            const banner = document.getElementById('pendingPaymentBanner');
            if (banner) banner.style.display = pendingRows.length === 0 ? 'none' : '';
        }

        document.addEventListener('click', (e) => {
            const openPay = e.target.closest('.open-pay-modal');
            if (openPay) {
                e.preventDefault();
                activePayId = openPay.dataset.payId || '';
                activeBooking = openPay.dataset.booking || '';
                activeAmount = openPay.dataset.amount || '—';
                activeSubject = openPay.dataset.subject || '—';
                activeTutor = openPay.dataset.tutor || '—';

                const metaEl = document.getElementById('payModalMeta');
                const subjEl = document.getElementById('paySubject');
                const tutorEl = document.getElementById('payTutor');
                const amtEl = document.getElementById('payAmount');
                const payIdInput = document.getElementById('payIdInput');
                const bookingIdInput = document.getElementById('bookingIdInput');

                if (metaEl) metaEl.textContent = `${activePayId} · ${activeBooking}`;
                if (subjEl) subjEl.textContent = activeSubject;
                if (tutorEl) tutorEl.textContent = activeTutor;
                if (amtEl) amtEl.textContent = activeAmount;
                if (payIdInput) payIdInput.value = activePayId;
                if (bookingIdInput) bookingIdInput.value = activeBooking;

                openModal(payModal);
                return;
            }

            const openRcpt = e.target.closest('.open-receipt-modal');
            if (openRcpt) {
                e.preventDefault();
                fillReceiptModal({
                    payId: openRcpt.dataset.payId || '',
                    booking: openRcpt.dataset.booking || '',
                    receiptNo: openRcpt.dataset.receiptNo || openRcpt.dataset.receipt || `RCP-${openRcpt.dataset.payId || ''}`,
                    method: openRcpt.dataset.method || '-',
                    amount: openRcpt.dataset.amount || '-',
                    status: 'Paid · Receipt Sent to Tutor',
                    receiptPath: openRcpt.dataset.receipt || ''
                });
                openModal(receiptModal);
            }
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

        payForm?.addEventListener('submit', async (e) => {
            e.preventDefault();
            if (!sendReceiptBtn) return;

            const method = document.getElementById('mMethod')?.value || 'FPX Online';
            const oldText = sendReceiptBtn.textContent;
            sendReceiptBtn.disabled = true;
            sendReceiptBtn.textContent = 'Processing...';

            let receiptNo = `RCP-${Date.now().toString().slice(-6)}`;
            let statusText = 'Sent to Tutor · Pending Verification';

            let paidOk = false;

            try {
                const fd = new FormData(payForm);
                fd.set('ajax_submit_payment', '1');
                fd.set('booking_id', String(bookingIdInput?.value || activeBooking || '').replace(/\D+/g, ''));
                fd.set('amount', String(parseAmount(activeAmount || document.getElementById('payAmount')?.textContent || '0')));
                fd.set('method', method);

                const res = await fetch('payment.php', {
                    method: 'POST',
                    body: fd,
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest'
                    }
                });

                const contentType = res.headers.get('content-type') || '';
                const data = contentType.includes('application/json') ? await res.json() : {};
                if (!res.ok || data.ok === false) {
                    throw new Error(data.message || data.error || 'Payment failed.');
                }

                if (data.receipt_no) receiptNo = data.receipt_no;
                if (data.status) statusText = data.status;
                paidOk = true;
            } catch (err) {
                console.error('Payment submit failed:', err);
                showToast(err.message || 'Payment failed to save.');
                return;
            } finally {
                sendReceiptBtn.disabled = false;
                sendReceiptBtn.textContent = oldText;
            }

            if (!paidOk) return;

            const row = document.querySelector(`#paymentTableBody tr[data-pay-id="${CSS.escape(activePayId)}"]`);
            if (row) {
                row.dataset.status = 'paid';
                const methodCell = row.querySelector('.col-method') || row.children[5];
                const statusCell = row.querySelector('.col-status') || row.children[6];
                const actionCell = row.querySelector('.col-action') || row.children[7];

                if (methodCell) methodCell.textContent = method;
                if (statusCell) statusCell.innerHTML = '<span class="tag green">● Pending Verify</span>';
                if (actionCell) {
                    actionCell.innerHTML = `<button type="button" class="btn ghost open-receipt-modal" data-pay-id="${activePayId}" data-booking="${activeBooking}" data-receipt-no="${receiptNo}" data-method="${method}" data-amount="${activeAmount}">Receipt</button>`;
                }
            }

            syncTotalsAndBanner();
            closeModals();
            applyFilters();
            showToast('Payment completed. Receipt sent automatically to your tutor.');

            fillReceiptModal({
                payId: activePayId,
                booking: activeBooking,
                receiptNo,
                method,
                amount: activeAmount,
                status: statusText
            });
            openModal(receiptModal);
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
<script src="../assets/js/darkmode.js"></script>

</html>