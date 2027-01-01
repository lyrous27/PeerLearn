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

require_once __DIR__ . '/../includes/avatar_helper.php';
$avatarUrl = peerlearn_get_avatar_url($tutorId, '../uploads/avatars/');
$tutorName = $fullName;
$tutorMatric = 'ID # ' . $tutorId;

$message = '';
$error = '';

// Ambil senarai subjek untuk dropdown filter
$subjects = [];
$seenSubj = [];
$subjRes = $conn->query("SELECT DISTINCT subject_id, subject_code, subject_name FROM SUBJECT ORDER BY subject_name ASC");
if ($subjRes) {
    while ($sRow = $subjRes->fetch_assoc()) {
        $codeKey = strtoupper(trim((string) ($sRow['subject_code'] ?? '')));
        if ($codeKey !== '' && isset($seenSubj[$codeKey])) {
            continue;
        }
        if ($codeKey !== '') {
            $seenSubj[$codeKey] = true;
        }
        $subjects[] = $sRow;
    }
    $subjRes->free();
}

// Semak jadual ATTENDANCE if wujud dalam database
$attendanceTable = null;
foreach (['ATTENDANCE', 'SESSION_ATTENDANCE', 'BOOKING_ATTENDANCE'] as $tbl) {
    $tCheck = $conn->query("SHOW TABLES LIKE '" . $conn->real_escape_string($tbl) . "'");
    if ($tCheck && $tCheck->num_rows > 0) {
        $attendanceTable = $tbl;
        $tCheck->free();
        break;
    }
    if ($tCheck) {
        $tCheck->free();
    }
}

// Proses tindakan Tutor Verification Actions jadual attendance dengan mengunakkan radio button
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $attendanceTable !== null) {
    $recordId = (int) ($_POST['record_id'] ?? 0);
    $verifyAction = (string) ($_POST['verify_action'] ?? '');
    $recordId = (int) ($_POST['record_id'] ?? $_POST['record_id'] ?? 0);
    $verifyAction = (string) ($_POST['verify_action'] ?? '');
    if ($verifyAction === '' && !empty($_POST['apply_verification'])) {
        $verifyAction = 'complete_session';
    }

    // Batch save from the "Save Attendance by Date" modal
    if (isset($_POST['save_attendance']) && !empty($_POST['attendance']) && is_array($_POST['attendance'])) {
        $allowedStatuses = ['CHECKED_OUT', 'CHECKED_IN', 'PENDING'];
        $updated = 0;


        $sqlBatch = "UPDATE booking_attendance ba
                     INNER JOIN subject_timeslots s ON s.slot_id = ba.slot_id
                     SET ba.attendance_status = ?,
                         ba.checked_in_at = CASE
                             WHEN ? = 'CHECKED_IN' OR ? = 'CHECKED_OUT'
                                 THEN COALESCE(ba.checked_in_at, NOW())
                             ELSE ba.checked_in_at
                         END,
                         ba.checked_out_at = CASE
                             WHEN ? = 'CHECKED_OUT'
                                 THEN COALESCE(ba.checked_out_at, NOW())
                             ELSE ba.checked_out_at
                         END
                     WHERE ba.booking_id = ? AND s.tutor_id = ? AND COALESCE(ba.attendance_status, '') <> 'VERIFIED'";

        if ($batchStmt = $conn->prepare($sqlBatch)) {
            foreach ($_POST['attendance'] as $bookingId => $newStatus) {
                $bId = (int) $bookingId;
                $newStatus = trim((string) $newStatus);
                $newStatus = strtoupper($newStatus);
                if ($newStatus === 'VERIFIED') {
                    $newStatus = 'CHECKED_OUT';
                }
                if ($bId <= 0 || !in_array($newStatus, $allowedStatuses, true)) {
                    continue;
                }

                $batchStmt->bind_param(
                    'ssssii',
                    $newStatus,
                    $newStatus,
                    $newStatus,
                    $newStatus,
                    $bId,
                    $tutorId
                );

                if ($batchStmt->execute()) {
                    $updated++;
                }
            }
            $batchStmt->close();
            $message = "Attendance updated for {$updated} session(s).";
        } else {
            $error = 'Unable to update attendance records.';
        }
    }

    if ($recordId > 0 && in_array($verifyAction, ['complete_session', 'flag_issue'], true)) {
        if ($verifyAction === 'complete_session') {
            $sqlUpd = "UPDATE booking_attendance ba
                       INNER JOIN subject_timeslots s ON s.slot_id = ba.slot_id
                       SET ba.attendance_status = 'VERIFIED',
                           ba.booking_status = 'COMPLETED',
                           ba.checked_in_at = COALESCE(ba.checked_in_at, NOW()),
                           ba.checked_out_at = COALESCE(ba.checked_out_at, NOW())
                       WHERE ba.booking_id = ? AND s.tutor_id = ?";
            if ($updStmt = $conn->prepare($sqlUpd)) {
                $updStmt->bind_param('ii', $recordId, $tutorId);
                if ($updStmt->execute()) {
                    $message = 'Tutor check-out & session completion recorded.';
                } else {
                    $error = 'Unable to update attendance verification status.';
                }
                $updStmt->close();
            }
        } else {
            $sqlFlag = "UPDATE booking_attendance ba
                        INNER JOIN subject_timeslots s ON s.slot_id = ba.slot_id
                        SET ba.attendance_status = 'FLAGGED'
                        WHERE ba.booking_id = ? AND s.tutor_id = ?";
            if ($updStmt = $conn->prepare($sqlFlag)) {
                $updStmt->bind_param('ii', $recordId, $tutorId);
                if ($updStmt->execute()) {
                    $message = 'Attendance issue flagged for review.';
                } else {
                    $error = 'Unable to update attendance verification status.';
                }
                $updStmt->close();
            }
        }
    }
}

// The real data of the student
$records = [];

if ($conn instanceof mysqli) {
    $sql = "
        SELECT
            ba.booking_id,
            ba.student_id,
            ba.booking_status,
            ba.attendance_status,
            s.date AS session_date,
            ba.checked_in_at AS check_in_time,
            ba.checked_out_at AS check_out_time,
            s.time AS start_time,
            s.end_time,
            s.venue,
            sub.subject_id,
            sub.subject_code,
            sub.subject_name,
            up.full_name AS student_name,
            up.matric_no,
            up.faculty
        FROM booking_attendance ba
        INNER JOIN subject_timeslots s ON s.slot_id = ba.slot_id
        INNER JOIN subject sub ON sub.subject_id = s.subject_id
        LEFT JOIN user_profiles up ON up.user_id = ba.student_id
        WHERE s.tutor_id = ?
          AND ba.booking_status IN ('CONFIRMED', 'CANCEL_REQUESTED', 'COMPLETED')
        ORDER BY s.date DESC, s.time DESC
    ";

    if ($stmt = $conn->prepare($sql)) {
        $stmt->bind_param('i', $tutorId);
        $stmt->execute();
        $res = $stmt->get_result();

        while ($row = $res->fetch_assoc()) {
            $studentName = !empty($row['student_name']) ? (string) $row['student_name'] : 'Student #' . (int) $row['student_id'];
            $matric      = !empty($row['matric_no']) ? (string) $row['matric_no'] : '-';
            $faculty     = !empty($row['faculty']) ? (string) $row['faculty'] : 'Faculty of Computing';

            $initials = '';
            foreach (preg_split('/\s+/', trim($studentName)) as $part) {
                if ($part !== '') {
                    $initials .= strtoupper(mb_substr($part, 0, 1));
                }
                if (strlen($initials) >= 2) {
                    break;
                }
            }
            if ($initials === '') {
                $initials = 'ST';
            }

            $bookingUpper = strtoupper(trim((string) ($row['booking_status'] ?? '')));
            $attUpper = strtoupper(trim((string) ($row['attendance_status'] ?? '')));

            if ($bookingUpper === 'COMPLETED' || $attUpper === 'VERIFIED') {
                $status = 'Completed';
                $tutorStatus = 'Verified';
                $tutorVerified = true;
            } elseif ($attUpper === 'CHECKED_OUT') {
                $status = 'Checked Out';
                $tutorStatus = 'Pending review';
                $tutorVerified = false;
            } elseif ($attUpper === 'CHECKED_IN') {
                $status = 'Checked In';
                $tutorStatus = 'Pending review';
                $tutorVerified = false;
            } else {
                $status = 'Incomplete';
                $tutorStatus = 'Pending review';
                $tutorVerified = false;
            }

            $rawCheckIn  = $row['check_in_time']  ?? $row['checked_in_at']  ?? null;
            $rawCheckOut = $row['check_out_time'] ?? $row['checked_out_at'] ?? null;

            $checkIn  = !empty($rawCheckIn)  ? date('g:i A', strtotime((string) $rawCheckIn))  : '-';
            $checkOut = (!empty($rawCheckOut) && $attUpper !== 'CHECKED_IN') ? date('g:i A', strtotime((string) $rawCheckOut)) : '-';

            $dateTs    = !empty($row['session_date']) ? strtotime((string) $row['session_date']) : false;
            $dateLabel = $dateTs ? date('d M Y', $dateTs) : (string) ($row['session_date'] ?? '-');

            $startFmt  = !empty($row['start_time']) ? date('g:i A', strtotime((string) $row['start_time'])) : '';
            $endFmt    = !empty($row['end_time']) ? date('g:i A', strtotime((string) $row['end_time'])) : '';
            $timeLabel = ($startFmt && $endFmt) ? ($startFmt . ' - ' . $endFmt) : ($startFmt ?: '-');

            $records[] = [
                'id'             => (int) $row['booking_id'],
                'student_name'   => $studentName,
                'matric_no'      => $matric,
                'faculty'        => $faculty,
                'initials'       => $initials,
                'subject_id'     => (int) ($row['subject_id'] ?? 0),
                'subject_code'   => (string) ($row['subject_code'] ?? ''),
                'subject_name'   => (string) ($row['subject_name'] ?? ''),
                'session_date'   => (string) ($row['session_date'] ?? ''),
                'date_label'     => $dateLabel,
                'time_label'     => $timeLabel,
                'venue'          => (string) ($row['venue'] ?? '-'),
                'check_in'       => $checkIn,
                'check_out'      => $checkOut,
                'status'         => $status,
                'tutor_status'   => $tutorStatus,
                'tutor_verified' => $tutorVerified,
                'created_note'   => 'Booked via PeerLearn (' . ($row['booking_status'] ?? 'CONFIRMED') . ')',
                'checkin_note'   => ($checkIn !== '-') ? 'Check-in recorded' : 'No check-in recorded',
                'checkout_note'  => ($checkOut !== '-') ? 'Check-out recorded' : 'Awaiting check-out',
                'confirm_note'   => $tutorVerified ? ('Verified by ' . $fullName) : ('Awaiting confirmation by ' . $fullName),
            ];
        }
        $stmt->close();
    }

    $paymentsByBooking = [];
    $paymentTableExists = false;
    $pCheck = $conn->query("SHOW TABLES LIKE 'payments'");
    if ($pCheck && $pCheck->num_rows > 0) {
        $paymentTableExists = true;
        $pCheck->free();
    }

    if ($paymentTableExists) {
        $pRes = $conn->query("
        SELECT booking_id, student_id, payment_code, amount, status, method, receipt_path, created_at
        FROM payments
        WHERE booking_id > 0
        ORDER BY payment_id ASC
    ");
        if ($pRes) {
            while ($pRow = $pRes->fetch_assoc()) {
                $paymentsByBooking[(int)$pRow['booking_id']] = [
                    'receipt_no'     => $pRow['payment_code'],
                    'amount'         => $pRow['amount'],
                    'payment_status' => $pRow['status'],
                    'method'         => $pRow['method'],
                    'receipt_path'   => $pRow['receipt_path'],
                    'paid_at'        => $pRow['created_at'],
                ];
            }
            $pRes->free();
        }
    }
}

$totalSessions   = count($records);
$checkedInCount  = count(array_filter($records, static fn($r) => ($r['status'] ?? '') === 'Checked In'));
$checkedOutCount = count(array_filter($records, static fn($r) => ($r['status'] ?? '') === 'Checked Out'));
$incompleteCount = count(array_filter($records, static fn($r) => ($r['status'] ?? '') === 'Incomplete'));

$selectedId = isset($_GET['id']) ? (int) $_GET['id'] : (int) ($records[0]['id'] ?? 0);
foreach ($records as &$rec) {
    $pay = $paymentsByBooking[(int)$rec['id']] ?? null;
    $rec['payment_status']  = strtoupper(trim((string)($pay['payment_status'] ?? 'UNPAID'))) ?: 'UNPAID';
    $rec['receipt_no']      = trim((string)($pay['receipt_no'] ?? ''));
    $rec['amount_paid']     = isset($pay['amount']) ? number_format((float)$pay['amount'], 2, '.', '') : '0.00';
    $rec['paid_at']         = $pay['paid_at'] ?? null;
    $rec['payment_method']  = trim((string)($pay['method'] ?? ''));
    $rec['transaction_ref'] = trim((string)($pay['receipt_no'] ?? ''));
    $rec['receipt_path'] = trim((string)($pay['receipt_path'] ?? ''));
}
unset($rec);
$selectedRecord = $records[0] ?? [
    'id'             => 0,
    'student_name'   => 'No session selected',
    'matric_no'      => '-',
    'faculty'        => '-',
    'initials'       => '--',
    'subject_id'     => 0,
    'subject_code'   => '-',
    'subject_name'   => '',
    'session_date'   => '',
    'date_label'     => '-',
    'time_label'     => '-',
    'venue'          => '-',
    'check_in'       => '-',
    'check_out'      => '-',
    'status'         => 'Incomplete',
    'tutor_status'   => 'Pending review',
    'tutor_verified' => false,
    'created_note'   => '-',
    'checkin_note'   => '-',
    'checkout_note'  => '-',
    'confirm_note'   => '-',
];

$filterSubject = trim((string) ($_GET['subject'] ?? ''));
$filterDate    = trim((string) ($_GET['date'] ?? ''));
$filterStatus = trim((string) ($_GET['status'] ?? ''));
$filterStatusNorm = strtolower($filterStatus);
if ($filterStatusNorm === 'complete') {
    $filterStatusNorm = 'completed';
}
$filterQuery = trim((string) ($_GET['q'] ?? ''));

$filteredRecords = array_values(array_filter(
    $records,
    static function (array $r) use ($filterSubject, $filterDate, $filterStatusNorm, $filterQuery): bool {
        if ($filterSubject !== '' && strcasecmp((string) ($r['subject_code'] ?? ''), $filterSubject) !== 0) {
            return false;
        }
        if ($filterDate !== '' && (string) ($r['session_date'] ?? '') !== $filterDate) {
            return false;
        }
        if ($filterStatusNorm !== '') {
            $rowStatusNorm = strtolower(trim((string) ($r['status'] ?? '')));
            if ($filterStatusNorm === 'completed') {
                if (!in_array($rowStatusNorm, ['completed', 'verified'], true) && empty($r['tutor_verified'])) {
                    return false;
                }
            } elseif ($rowStatusNorm !== $filterStatusNorm) {
                return false;
            }
        }
        if ($filterQuery !== '') {
            $haystack = strtolower(
                (string) ($r['student_name'] ?? '') . ' ' . (string) ($r['matric_no'] ?? '')
            );
            if (strpos($haystack, strtolower($filterQuery)) === false) {
                return false;
            }
        }
        return true;
    }
));

$selectedRecord = $filteredRecords[0] ?? $selectedRecord;
foreach ($filteredRecords as $rec) {
    if ((int) $rec['id'] === $selectedId) {
        $selectedRecord = $rec;
        break;
    }
}

$hasCheckIn  = !empty($selectedRecord['check_in']) && $selectedRecord['check_in'] !== '-';
$hasCheckOut = !empty($selectedRecord['check_out']) && $selectedRecord['check_out'] !== '-';
$isVerified  = !empty($selectedRecord['tutor_verified']) || strcasecmp((string) ($selectedRecord['tutor_status'] ?? ''), 'Verified') === 0;
$isFlagged   = strcasecmp((string) ($selectedRecord['tutor_status'] ?? ''), 'Flagged') === 0;

$auditCheckInSub  = $hasCheckIn
    ? $selectedRecord['check_in'] . ' · QR verified'
    : 'No check-in recorded';

$auditCheckOutSub = $hasCheckOut
    ? $selectedRecord['check_out'] . ' · Check-out recorded'
    : 'Check-out log is pending';

$auditConfirmSub  = $isVerified
    ? 'Verified by ' . $fullName
    : ($isFlagged
        ? 'Flagged for review by ' . $fullName
        : 'Awaiting confirmation by ' . $fullName);

if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="peerlearn-attendance-log.csv"');
    header('Pragma: no-cache');
    header('Expires: 0');

    $out = fopen('php://output', 'w');
    // UTF-8 BOM so Excel / WPS Office opens symbols and accents cleanly
    fwrite($out, "\xEF\xBB\xBF");

    fputcsv($out, [
        'Student Name',
        'Matric Number',
        'Subject',
        'Session Date',
        'Student Check-In',
        'Student Check-Out',
        'Tutor Attendance',
        'Status',
    ]);

    $exportRows = $filteredRecords ?? $records;

    foreach ($exportRows as $row) {
        $studentName = $row['student_name'] ?? '';
        $matricNo    = $row['matric_no'] ?? '';

        $subjectCode = trim((string)($row['subject_code'] ?? ''));
        $subjectName = trim((string)($row['subject_name'] ?? ''));
        $subject     = trim($subjectCode . ' ' . $subjectName);

        $sessionDate = !empty($row['date_label'])
            ? (string)$row['date_label']
            : (!empty($row['session_date']) ? date('j-M-y', strtotime($row['session_date'])) : '');

        $rawCheckIn  = trim((string)($row['check_in'] ?? ''));
        $rawCheckOut = trim((string)($row['check_out'] ?? ''));
        $checkIn     = ($rawCheckIn !== '' && $rawCheckIn !== '-') ? $rawCheckIn : '—';
        $checkOut    = ($rawCheckOut !== '' && $rawCheckOut !== '-') ? $rawCheckOut : '—';

        $tutorAtt = (string)($row['tutor_status'] ?? (!empty($row['tutor_verified']) ? 'Verified' : 'Pending review'));
        $status   = (string)($row['status'] ?? 'Incomplete');

        fputcsv($out, [
            $studentName,
            $matricNo,
            $subject,
            $sessionDate,
            $checkIn,
            $checkOut,
            $tutorAtt,
            $status,
        ]);
    }

    fclose($out);
    exit;
}

?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PeerLearn | Attendance Management</title>
    <link
        href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;700&family=Manrope:wght@700;800&display=swap"
        rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/student.css">
    <link rel="stylesheet" href="../assets/css/tutor-profile.css?v=<?= filemtime(__DIR__ . '/../assets/css/tutor-profile.css') ?>">
    <link rel="stylesheet" href="../assets/css/dark-mode.css">
    <style>
        .att-wrap {
            display: flex;
            flex-direction: column;
            gap: 18px;
        }

        .att-head {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 16px;
            flex-wrap: wrap;
        }

        .att-actions-top {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }

        .att-kpi-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 16px;
        }

        .att-kpi {
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            padding: 16px 18px;
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
        }

        .att-kpi small.k-title {
            display: block;
            font-size: 12px;
            font-weight: 700;
            color: #475569;
            margin-bottom: 6px;
        }

        .att-kpi .k-num {
            font-size: 28px;
            font-weight: 800;
            color: #0f172a;
            line-height: 1.1;
            margin-bottom: 6px;
        }

        .att-kpi small.k-sub {
            font-size: 12px;
            color: #64748b;
        }

        .att-kpi .k-ico {
            width: 34px;
            height: 34px;
            border-radius: 10px;
            display: grid;
            place-items: center;
            font-size: 15px;
            background: #eff6ff;
            color: #1d4ed8;
            flex-shrink: 0;
        }

        .att-filter-bar {
            display: grid;
            grid-template-columns: 1.2fr 1fr 1fr 1.5fr auto auto;
            gap: 12px;
            align-items: end;
        }

        .att-filter-bar label {
            display: flex;
            flex-direction: column;
            gap: 6px;
            font-size: 12px;
            font-weight: 600;
            color: #334155;
        }

        .att-filter-bar select,
        .att-filter-bar input {
            height: 38px;
            padding: 0 12px;
            border: 1px solid #cbd5e1;
            border-radius: 10px;
            font-size: 13px;
            background: #fff;
            color: #0f172a;
        }

        .att-main-split {
            display: grid;
            grid-template-columns: minmax(0, 1.4fr) minmax(350px, 0.95fr);
            gap: 18px;
            align-items: start;
        }

        .student-cell {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .mini-av {
            width: 34px;
            height: 34px;
            border-radius: 10px;
            background: #dbeafe;
            color: #1d4ed8;
            font-weight: 700;
            font-size: 12px;
            display: grid;
            place-items: center;
            flex-shrink: 0;
        }

        .pill-status {
            display: inline-flex;
            align-items: center;
            padding: 4px 10px;
            border-radius: 999px;
            font-size: 11px;
            font-weight: 700;
        }

        .pill-in {
            background: #fef3c7;
            color: #926d0e;
        }

        .pill-out {
            background: #dcfce7;
            color: #a6580a;
        }

        .pill-done {
            background: #dcfce7;
            color: #0a612b;
            border: 1px solid #bbf7d0;
        }

        .pill-inc {
            background: #fee2e2;
            color: #991b1b;
        }

        .row-selected {
            background: #f8fafc;
        }

        .page-btns {
            display: flex;
            gap: 6px;
            align-items: center;
        }

        .page-btn {
            border: 1px solid #cbd5e1;
            background: #fff;
            color: #334155;
            min-width: 30px;
            height: 30px;
            padding: 0 8px;
            border-radius: 8px;
            font-size: 12px;
            font-weight: 700;
            cursor: pointer;
        }

        .page-btn.active {
            background: #1d4ed8;
            border-color: #1d4ed8;
            color: #fff;
        }

        .panel-head-box {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            margin-bottom: 14px;
        }

        .panel-title-wrap {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .panel-ico {
            width: 36px;
            height: 36px;
            border-radius: 10px;
            background: #eff6ff;
            color: #1d4ed8;
            display: grid;
            place-items: center;
            font-weight: 700;
            flex-shrink: 0;
        }

        .inspect-student {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            padding: 12px;
            border-radius: 12px;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            margin-bottom: 14px;
        }

        .qr-pill {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            padding: 4px 10px;
            border-radius: 999px;
            background: #dcfce7;
            color: #166534;
            font-size: 11px;
            font-weight: 700;
            white-space: nowrap;
        }

        .inspect-rows {
            display: flex;
            flex-direction: column;
            border-top: 1px solid #f1f5f9;
            margin-bottom: 16px;
        }

        .inspect-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            padding: 9px 0;
            border-bottom: 1px solid #f1f5f9;
            font-size: 12px;
        }

        .inspect-row small {
            color: #64748b;
            font-weight: 500;
        }

        .inspect-row span {
            color: #0f172a;
            font-weight: 700;
            text-align: right;
        }

        .audit-list {
            list-style: none;
            padding: 0;
            margin: 10px 0 16px;
            display: flex;
            flex-direction: column;
            gap: 12px;
        }

        .audit-list li {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            font-size: 12px;
        }

        .audit-dot {
            width: 22px;
            height: 22px;
            border-radius: 999px;
            background: #dcfce7;
            color: #16a34a;
            display: grid;
            place-items: center;
            font-size: 11px;
            font-weight: 700;
            flex-shrink: 0;
            margin-top: 1px;
        }

        .audit-list li b {
            display: block;
            color: #0f172a;
        }

        .audit-list li small {
            color: #64748b;
        }

        .policy-box {
            background: #eff6ff;
            border: 1px solid #bfdbfe;
            border-radius: 10px;
            padding: 10px 12px;
            font-size: 12px;
            color: #1e3a8a;
            margin-bottom: 14px;
        }

        .verify-stack {
            display: flex;
            flex-direction: column;
            gap: 10px;
        }

        .btn-complete-soft {
            background: #94a3b8;
            color: #fff;
            border: none;
        }

        .btn-complete-soft.is-active {
            background: #1d4ed8;
            color: #fff;
        }

        .btn-outline-danger {
            background: #fff;
            color: #dc2626;
            border: 1px solid #fca5a5;
        }

        @media (max-width: 1100px) {
            .att-kpi-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .att-filter-bar {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .att-main-split {
                grid-template-columns: 1fr;
            }
        }

        .tutor-status {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font-size: 13px;
            font-weight: 500;
            line-height: 1.2;
            white-space: nowrap;
        }

        .tutor-status svg {
            flex-shrink: 0;
        }

        .tutor-status--pending {
            color: #9b9107;
        }

        .tutor-status--verified {
            color: #05591e;
        }

        .timeline-item.is-done .timeline-icon {
            color: #16a34a;
            background: #dcfce7;
            border-color: #86efac;
        }

        .timeline-item.is-pending .timeline-icon {
            color: #d97706;
            background: #fef3c7;
            border-color: #fcd34d;
        }


        .audit-list .audit-dot {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 24px;
            height: 24px;
            border-radius: 999px;
            font-size: 13px;
            font-weight: 700;
            opacity: 1 !important;
        }

        .audit-list .audit-dot.is-done {
            background: #dcfce7 !important;
            color: #16a34a !important;
            border: 1px solid #86efac !important;
        }

        .audit-list .audit-dot.is-pending {
            background: #fef3c7 !important;
            color: #d97706 !important;
            border: 1px solid #fcd34d !important;
        }

        #verifyActionForm .btn-complete-soft,
        button.btn.wide.btn-complete-soft {
            background: #2563eb;
            border-color: #2563eb;
            color: #ffffff;
        }

        #verifyActionForm .btn-complete-soft:hover,
        button.btn.wide.btn-complete-soft:hover {
            background: #1d4ed8;
            border-color: #1d4ed8;
            color: #ffffff;
        }

        #verifyActionForm .btn-complete-soft:disabled,
        button.btn.wide.btn-complete-soft:disabled {
            background: #93c5fd;
            border-color: #93c5fd;
            color: #ffffff;
            opacity: 0.85;
        }

        .tutor-status--unverified {
            color: #dc2626;
            background: transparent;
            border: none;
            padding: 0;
            border-radius: 0;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font-weight: 500;
        }

        .page-btns .page-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }

        .page-btns .page-arrow svg {
            display: block;
        }

        .att-kpi .k-ico {
            width: 48px;
            height: 48px;
            border-radius: 14px;
            background: #eff6ff;
            color: #2563eb;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            margin-top: 2px;
            align-self: flex-start;
        }

        .att-kpi .k-ico {
            width: 48px;
            height: 48px;
            border-radius: 14px;
            background: #eff6ff;
            color: #2563eb;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            margin-top: 2px;
            align-self: flex-start;
        }

        .att-kpi .k-ico {
            width: 48px;
            height: 48px;
            border-radius: 14px;
            background: #eff6ff;
            color: #2563eb;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }

        .att-kpi .k-ico--inc {
            background: #fffbeb;
            color: #2563eb;
        }

        .att-kpi .k-ico svg {
            display: block;
        }

        .att-kpi .k-body {
            min-width: 0;
            flex: 1;
        }

        .att-kpi .k-sub {
            white-space: nowrap;
            font-size: 12px;
        }

        .att-kpi-grid {
            align-items: stretch;
        }

        .att-kpi {
            display: flex;
            align-items: flex-start;
            gap: 12px;
            height: 100%;
        }

        @media print {
            @page {
                margin: 12mm;
            }

            .sidebar,
            aside,
            nav,
            header,
            .topbar,
            .toast,
            #paymentReceiptModal button {
                display: none !important;
            }

            body * {
                visibility: hidden;
            }

            #paymentReceiptModal,
            #paymentReceiptModal * {
                visibility: visible;
            }

            html,
            body {
                height: auto !important;
                min-height: 0 !important;
                overflow: visible !important;
                margin: 0 !important;
                padding: 0 !important;
                background: #fff !important;
            }

            #paymentReceiptModal {
                position: absolute !important;
                top: 0 !important;
                left: 0 !important;
                width: 100% !important;
                display: block !important;
                background: #fff !important;
                padding: 0 !important;
                box-shadow: none !important;
            }

            #paymentReceiptModal>div {
                max-width: 100% !important;
                width: 100% !important;
                margin: 0 !important;
                box-shadow: none !important;
                break-inside: avoid;
                page-break-inside: avoid;
            }
        }
    </style>
</head>

<body>
    <aside class="side">
        <div class="brand">
            <img src="../assets/images/logo.jpeg" alt="PeerLearn">
        </div>

        <small>TUTOR NAVIGATION</small>

        <nav>
            <a href="dashboard.php"><i>▦</i>Dashboard</a>
            <a href="profile.php"><i>☺</i>Manage Tutor Profile</a>
            <a href="schedule.php"><i>◷</i>Manage Schedule</a>
            <a href="bookings.php"><i>▤</i>Manage Bookings</a>
            <a href="attendance.php" class="active"><i>✓</i>Attendance Management</a>
            <a href="materials.php"><i>📄</i>Learning Materials</a>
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


        <a class="logout" href="../logout.php">⇥ Log out</a>
    </aside>

    <div class="wrap">
        <header class="top">
            <button class="menu" type="button" aria-label="Menu">☰</button>
            <div class="top-right-tools">
                <button type="button" class="notif-bell" id="notifBell" aria-label="Notifications">
                    🔔
                    <span class="notif-count">3</span>
                </button>

                <div class="me">
                    <?php if ($avatarUrl !== null): ?>
                        <img class="av" src="<?= htmlspecialchars($avatarUrl) ?>" alt="<?= htmlspecialchars($tutorName) ?>"
                            style="object-fit:cover;">
                    <?php else: ?>
                        <span class="av">
                            <?= htmlspecialchars($initials) ?>
                        </span>
                    <?php endif; ?>
                    <div>
                        <b>
                            <?= htmlspecialchars($tutorName) ?>
                        </b><br>
                        <small>
                            <?= htmlspecialchars(preg_replace('/^ID\s*#?\s*/i', 'ID # ', trim((string) $tutorMatric)), ENT_QUOTES, 'UTF-8') ?> • Peer Tutor Active
                        </small>
                    </div>
                </div>
        </header>

        <main class="att-wrap">
            <?php if ($message !== ''): ?>
                <div class="card" style="background:#e6f6ea;border-color:#b7e2c0;color:#166534;">
                    <?= htmlspecialchars($message) ?>
                </div>
            <?php elseif ($error !== ''): ?>
                <div class="card" style="background:#fdecec;border-color:#f3bdbd;color:#991b1b;">
                    <?= htmlspecialchars($error) ?>
                </div>
            <?php endif; ?>

            <div class="att-head">
                <div>
                    <small class="eyebrow">TUTOR ATTENDANCE WORKSPACE</small>
                    <h1>Attendance Management</h1>
                    <p>Monitor and manage student attendance for tutoring sessions.</p>
                </div>

                <div class="att-actions-top">
                    <a href="attendance.php?<?= htmlspecialchars(http_build_query(array_merge($_GET, ['export' => 'csv'])), ENT_QUOTES, 'UTF-8') ?>" class="btn ghost">Export Attendance Log</a>
                    <button type="button" class="btn" id="openSaveAttendanceBtn">Save Attendance</button>
                </div>
            </div>

            <!-- 4 Kad Ringkasan -->
            <section class="att-kpi-grid">
                <!-- 1. Total Sessions -->
                <div class="att-kpi">
                    <div class="k-ico k-ico--cal" aria-hidden="true">
                        <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <rect x="3" y="4" width="18" height="18" rx="2"></rect>
                            <line x1="16" y1="2" x2="16" y2="6"></line>
                            <line x1="8" y1="2" x2="8" y2="6"></line>
                            <line x1="3" y1="10" x2="21" y2="10"></line>
                            <circle cx="17" cy="17" r="4" fill="#2563eb" stroke="#ffffff" stroke-width="1.5"></circle>
                        </svg>
                    </div>
                    <div class="k-body">
                        <small class="k-title">Total Sessions</small>
                        <div class="k-num"><?= $totalSessions ?></div>
                        <small class="k-sub">Semester attendance records</small>
                    </div>
                </div>

                <!-- 2. Students Checked in -->
                <div class="att-kpi">
                    <div class="k-ico k-ico--in" aria-hidden="true">
                        <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"></path>
                            <circle cx="9" cy="7" r="4"></circle>
                            <circle cx="18" cy="17" r="4" fill="#2563eb" stroke="#ffffff" stroke-width="1.5"></circle>
                            <polyline points="16.3 17 17.5 18.2 19.9 15.8" stroke="#ffffff" stroke-width="1.8"></polyline>
                        </svg>
                    </div>
                    <div class="k-body">
                        <small class="k-title">Students Checked in</small>
                        <div class="k-num"><?= sprintf('%02d', $checkedInCount) ?></div>
                        <small class="k-sub"><?= $checkedInCount ?> Active</small>
                    </div>
                </div>

                <!-- 3. Students Checked Out -->
                <div class="att-kpi">
                    <div class="k-ico k-ico--out" aria-hidden="true">
                        <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"></path>
                            <circle cx="9" cy="7" r="4"></circle>
                            <circle cx="18" cy="17" r="4" fill="#2563eb" stroke="#ffffff" stroke-width="1.5"></circle>
                            <path d="M16.2 17h3.4M18 15.3l1.7 1.7-1.7 1.7" stroke="#ffffff" stroke-width="1.7"></path>
                        </svg>
                    </div>
                    <div class="k-body">
                        <small class="k-title">Students Checked Out</small>
                        <div class="k-num"><?= sprintf('%02d', $checkedOutCount) ?></div>
                        <small class="k-sub"><?= $checkedOutCount ?> Completed</small>
                    </div>
                </div>

                <!-- 4. Incomplete Attendance -->
                <div class="att-kpi">
                    <div class="k-ico k-ico--inc" aria-hidden="true">
                        <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2"></path>
                            <rect x="9" y="3" width="6" height="4" rx="1"></rect>
                            <line x1="9" y1="12" x2="13" y2="12"></line>
                            <line x1="9" y1="16" x2="12" y2="16"></line>
                            <circle cx="18" cy="17" r="4" fill="#d97706" stroke="#ffffff" stroke-width="1.5"></circle>
                            <line x1="18" y1="15.2" x2="18" y2="17.6" stroke="#ffffff" stroke-width="1.8"></line>
                            <circle cx="18" cy="19.1" r="0.6" fill="#ffffff" stroke="none"></circle>
                        </svg>
                    </div>
                    <div class="k-body">
                        <small class="k-title">Incomplete Attendance</small>
                        <div class="k-num"><?= sprintf('%02d', $incompleteCount) ?></div>
                        <small class="k-sub"><?= $incompleteCount ?> Missing log</small>
                    </div>
                </div>
            </section>

            <!-- Filter & Search Parameters -->
            <section class="card">
                <div class="card-h">
                    <div>
                        <small class="eyebrow">FILTER &amp; SEARCH PARAMETERS</small>
                        <h2>Find attendance records</h2>
                    </div>
                    <span class="chip blue" id="totalRecordsChip"><?= count($records) ?> records</span>
                </div>

                <form method="get" action="attendance.php" class="att-filter-bar" id="attendanceFilterForm">
                    <label>
                        Subject
                        <select name="subject" id="filterSubject">
                            <option value="">All subjects</option>
                            <?php foreach ($subjects as $subj): ?>
                                <?php $subjCode = trim((string) ($subj['subject_code'] ?? '')); ?>
                                <option value="<?= htmlspecialchars($subjCode, ENT_QUOTES, 'UTF-8') ?>"
                                    <?= strcasecmp($subjCode, $filterSubject) === 0 ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($subjCode . ' · ' . ($subj['subject_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label>

                    <label>
                        Session Date
                        <input type="date" name="date" id="filterDate" value="<?= htmlspecialchars($filterDate, ENT_QUOTES, 'UTF-8') ?>">
                    </label>

                    <label>
                        Attendance Status
                        <select name="status" id="filterStatus">
                            <option value="">All statuses</option>
                            <option value="Checked In" <?= strcasecmp($filterStatus, 'Checked In') === 0 ? 'selected' : '' ?>>Checked In</option>
                            <option value="Checked Out" <?= strcasecmp($filterStatus, 'Checked Out') === 0 ? 'selected' : '' ?>>Checked Out</option>
                            <option value="Incomplete" <?= strcasecmp($filterStatus, 'Incomplete') === 0 ? 'selected' : '' ?>>Incomplete</option>
                            <option value="Completed" <?= in_array(strtolower($filterStatus), ['complete', 'completed'], true) ? 'selected' : '' ?>>Completed</option>
                        </select>
                    </label>

                    <label>
                        Student Search
                        <input type="text" name="q" id="filterStudent" placeholder="Name or matric number..." value="<?= htmlspecialchars($filterQuery, ENT_QUOTES, 'UTF-8') ?>">
                    </label>

                    <button type="reset" class="btn ghost" id="resetFilterBtn">Reset</button>
                    <button type="submit" class="btn">Search</button>
                </form>
            </section>

            <!-- Jadual Kiri + Panel Semakan Kanan -->
            <div class="att-main-split">
                <section class="card">
                    <div class="card-h">
                        <div>
                            <small class="eyebrow">ATTENDANCE LOG</small>
                            <h2>Session Attendance Records</h2>
                        </div>
                        <span class="chip blue"><?= count($records) ?> records</span>
                    </div>

                    <div class="scroll">
                        <table id="attendanceTable">
                            <thead>
                                <tr>
                                    <th>STUDENT NAME &amp; MATRIC</th>
                                    <th>SUBJECT</th>
                                    <th>SESSION DATE &amp; TIME</th>
                                    <th>STUDENT CHECK-IN</th>
                                    <th>STUDENT CHECK-OUT</th>
                                    <th>TUTOR ATTENDANCE</th>
                                    <th>ACTION</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($records as $rec): ?>
                                    <?php
                                    $st = (string) $rec['status'];
                                    $stLower = strtolower(trim($st));
                                    $stClass = 'pill-in';

                                    if (in_array($stLower, ['completed', 'verified'], true) || !empty($rec['tutor_verified'])) {
                                        $stClass = 'pill-done';
                                    } elseif ($st === 'Checked Out') {
                                        $stClass = 'pill-out';
                                    } elseif ($st === 'Incomplete') {
                                        $stClass = 'pill-inc';
                                    }

                                    $searchBlob = strtolower(
                                        $rec['student_name'] . ' ' .
                                            $rec['matric_no'] . ' ' .
                                            $rec['subject_code'] . ' ' .
                                            $rec['subject_name'] . ' ' .
                                            $rec['session_date'] . ' ' .
                                            $rec['status']
                                    );
                                    $isSel = ((int) $rec['id'] === (int) $selectedRecord['id']);
                                    ?>
                                    <tr data-id="<?= (int) $rec['id'] ?>" data-search="<?= htmlspecialchars($searchBlob) ?>"
                                        data-subject="<?= htmlspecialchars($rec['subject_code']) ?>"
                                        data-date="<?= htmlspecialchars($rec['session_date']) ?>"
                                        data-status="<?= htmlspecialchars($rec['status']) ?>"
                                        class="<?= $isSel ? 'row-selected' : '' ?>">
                                        <td>
                                            <div class="student-cell">
                                                <span class="mini-av"><?= htmlspecialchars($rec['initials']) ?></span>
                                                <div>
                                                    <b><?= htmlspecialchars($rec['student_name']) ?></b><br>
                                                    <small><?= htmlspecialchars($rec['matric_no']) ?></small><br>
                                                    <span
                                                        class="pill-status <?= htmlspecialchars($stClass) ?>"><?= htmlspecialchars($st) ?></span>
                                                </div>
                                            </div>
                                        </td>
                                        <td>
                                            <b><?= htmlspecialchars($rec['subject_code']) ?></b><br>
                                            <small><?= htmlspecialchars($rec['subject_name']) ?></small>
                                        </td>
                                        <td>
                                            <b><?= htmlspecialchars($rec['date_label']) ?></b><br>
                                            <small><?= htmlspecialchars($rec['time_label']) ?></small>
                                        </td>
                                        <td><?= htmlspecialchars(!empty($rec['check_in']) ? $rec['check_in'] : '-') ?></td>
                                        <td><?= htmlspecialchars(!empty($rec['check_out']) ? $rec['check_out'] : '-') ?></td>
                                        <td>
                                            <?php
                                            $attStatus = strtolower(trim((string) ($rec['status'] ?? '')));
                                            $tutorStatusLabel = trim((string) ($rec['tutor_status'] ?? ''));
                                            ?>
                                            <?php if (!empty($rec['tutor_verified'])): ?>
                                                <span class="tutor-status tutor-status--verified">
                                                    <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                                        <circle cx="12" cy="12" r="9"></circle>
                                                        <path d="M8.5 12.5l2.2 2.2 4.8-5.2"></path>
                                                    </svg>
                                                    <span><?= htmlspecialchars($tutorStatusLabel !== '' ? $tutorStatusLabel : 'Verified') ?></span>
                                                </span>
                                            <?php elseif ($attStatus === 'incomplete'): ?>
                                                <span class="tutor-status tutor-status--unverified">
                                                    <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                                        <circle cx="12" cy="12" r="9"></circle>
                                                        <path d="M15 9l-6 6M9 9l6 6"></path>
                                                    </svg>
                                                    <span>Not verified</span>
                                                </span>
                                            <?php else: ?>
                                                <span class="tutor-status tutor-status--pending">
                                                    <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                                        <circle cx="12" cy="12" r="9"></circle>
                                                        <path d="M12 7v5l3 2"></path>
                                                    </svg>
                                                    <span><?= htmlspecialchars($tutorStatusLabel !== '' ? $tutorStatusLabel : 'Pending review') ?></span>
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <button type="button"
                                                class="btn ghost view-details-btn"
                                                data-id="<?= (int) $rec['id'] ?>"
                                                data-status="<?= htmlspecialchars((string) ($rec['status'] ?? '')) ?>"
                                                data-checkin="<?= htmlspecialchars((string) ($rec['check_in'] ?? '')) ?>"
                                                data-checkout="<?= htmlspecialchars((string) ($rec['check_out'] ?? '')) ?>"
                                                data-verified="<?= !empty($rec['tutor_verified']) ? '1' : '0' ?>">
                                                View Details
                                            </button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <!-- Fixing the total pages at the buttom to of session attendance records to be automatically insert from the database !-->
                    <?php
                    $perPage    = 5;
                    $totalCount = count($records);
                    $totalPages = max(1, (int) ceil($totalCount / $perPage));
                    $currentPage = 1;
                    $rangeStart = ($totalCount === 0) ? 0 : 1;
                    $rangeEnd   = min($totalCount, $perPage);

                    if ($totalCount === 0) {
                        $rangeText = 'Showing 0 of 0';
                    } elseif ($totalCount === 1) {
                        $rangeText = 'Showing 1 of 1';
                    } else {
                        $rangeText = "Showing {$rangeStart}-{$rangeEnd} of {$totalCount}";
                    }
                    ?>
                    <div style="display:flex;justify-content:space-between;align-items:center;margin-top:14px;font-size:12px;color:#64748b;">
                        <span id="pageIndicator">Page <?= $currentPage ?> of <?= $totalPages ?></span>
                        <div class="page-btns" id="paginationButtons">
                            <button type="button" class="page-btn page-arrow" id="attPrevBtn" aria-label="Previous page">
                                <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M15 18l-6-6 6-6" />
                                </svg>
                            </button>
                            <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                                <button type="button" class="page-btn<?= $p === 1 ? ' active' : '' ?>" data-page="<?= $p ?>"><?= $p ?></button>
                            <?php endfor; ?>
                            <button type="button" class="page-btn page-arrow" id="attNextBtn" aria-label="Next page">
                                <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M9 18l6-6-6-6" />
                                </svg>
                            </button>
                        </div>
                    </div>
                </section>

                <aside class="card" id="inspectionPanel">
                    <div class="panel-head-box">
                        <div class="panel-title-wrap">
                            <span class="panel-ico">∿</span>
                            <div>
                                <small class="eyebrow">SELECTED SESSION</small>
                                <h2 style="margin:0;">Session Inspection Panel</h2>
                            </div>
                        </div>
                        <?php
                        $selStatus = (string) ($selectedRecord['status'] ?? '');
                        $selStatusLower = strtolower(trim($selStatus));

                        if (in_array($selStatusLower, ['completed', 'verified'], true)) {
                            $selStatusClass = 'pill-done';
                        } elseif ($selStatus === 'Checked Out') {
                            $selStatusClass = 'pill-out';
                        } elseif ($selStatus === 'Incomplete') {
                            $selStatusClass = 'pill-inc';
                        } else {
                            $selStatusClass = 'pill-in';
                        }
                        ?>
                        <span class="pill-status <?= htmlspecialchars($selStatusClass) ?>" id="panelStatusBadge">
                            <?= htmlspecialchars($selStatus) ?>
                        </span>
                    </div>

                    <div class="inspect-student">
                        <div class="student-cell">
                            <span class="mini-av"
                                id="panelInitials"><?= htmlspecialchars($selectedRecord['initials']) ?></span>
                            <div>
                                <small style="display:block;color:#64748b;">Student &amp; Session Profile</small>
                                <b
                                    id="panelStudentName"><?= htmlspecialchars($selectedRecord['student_name']) ?></b><br>
                                <small
                                    id="panelStudentMeta"><?= htmlspecialchars($selectedRecord['matric_no'] . ' · ' . $selectedRecord['faculty']) ?></small>
                            </div>
                        </div>
                        <?php
                        $panelStatus = trim((string) ($selectedRecord['status'] ?? ''));
                        $isNotCheckedIn = ($panelStatus === '' || strcasecmp($panelStatus, 'Not Checked In') === 0);
                        ?>
                        <?php if ($isNotCheckedIn): ?>
                            <span class="qr-pill qr-pill--none" id="panelQrPill">✕ Not Checked In</span>
                        <?php elseif (!empty($selectedRecord['tutor_verified']) || (($selectedRecord['tutor_status'] ?? '') === 'Verified')): ?>
                            <span class="qr-pill qr-pill--verified" id="panelQrPill">✓ Attendance verified</span>
                        <?php else: ?>
                            <span class="qr-pill qr-pill--pending" id="panelQrPill">Awaiting verification</span>
                        <?php endif; ?>
                    </div>

                    <div class="inspect-rows">
                        <div class="inspect-row">
                            <small>Subject</small>
                            <span
                                id="panelSubject"><?= htmlspecialchars($selectedRecord['subject_code'] . ' · ' . $selectedRecord['subject_name']) ?></span>
                        </div>
                        <div class="inspect-row">
                            <small>Session Date</small>
                            <span id="panelDate"><?= htmlspecialchars($selectedRecord['date_label']) ?></span>
                        </div>
                        <div class="inspect-row">
                            <small>Time</small>
                            <span id="panelTime"><?= htmlspecialchars($selectedRecord['time_label']) ?></span>
                        </div>
                        <div class="inspect-row">
                            <small>Venue</small>
                            <span id="panelVenue"><?= htmlspecialchars($selectedRecord['venue']) ?></span>
                        </div>
                        <div class="inspect-row">
                            <small>Assigned Peer Tutor</small>
                            <span id="panelTutor"><?= htmlspecialchars($fullName) ?></span>
                        </div>
                    </div>

                    <small class="eyebrow">TIMESTAMP LOGS &amp; AUDIT TRAIL</small>
                    <?php
                    $status = strtoupper((string) ($selectedRecord['attendance_status'] ?? ''));
                    $checkInDone  = !empty($selectedRecord['checked_in_at']) || in_array($status, ['CHECKED_IN', 'CHECKED_OUT', 'VERIFIED'], true);
                    $checkOutDone = !empty($selectedRecord['checked_out_at']) || in_array($status, ['CHECKED_OUT', 'VERIFIED'], true);
                    $confirmed    = ($status === 'VERIFIED') || !empty($selectedRecord['tutor_verified']);
                    ?>
                    <ul class="audit-list">
                        <li class="audit-item is-done">
                            <span class="audit-dot is-done">✓</span>
                            <div>
                                <b>Session record created</b>
                                <small id="panelCreatedNote"><?= htmlspecialchars($selectedRecord['created_note']) ?></small>
                            </div>
                        </li>
                        <li class="audit-item <?= $checkInDone ? 'is-done' : 'is-pending' ?>">
                            <span class="audit-dot <?= $checkInDone ? 'is-done' : 'is-pending' ?>"><?= $checkInDone ? '✓' : '⌛' ?></span>
                            <div>
                                <b>Student check-in</b>
                                <small id="panelCheckinNote"><?= htmlspecialchars($selectedRecord['checkin_note']) ?></small>
                            </div>
                        </li>
                        <li class="audit-item <?= $checkOutDone ? 'is-done' : 'is-pending' ?>">
                            <span class="audit-dot <?= $checkOutDone ? 'is-done' : 'is-pending' ?>"><?= $checkOutDone ? '✓' : '⌛' ?></span>
                            <div>
                                <b>Student check-out</b>
                                <small id="panelCheckoutNote"><?= htmlspecialchars($selectedRecord['checkout_note']) ?></small>
                            </div>
                        </li>
                        <li class="audit-item <?= $confirmed ? 'is-done' : 'is-pending' ?>">
                            <span class="audit-dot <?= $confirmed ? 'is-done' : 'is-pending' ?>"><?= $confirmed ? '✓' : '⌛' ?></span>
                            <div>
                                <b>Tutor attendance confirmation</b>
                                <small id="panelConfirmNote"><?= htmlspecialchars($selectedRecord['confirm_note']) ?></small>
                            </div>
                        </li>
                    </ul>

                    <div class="policy-box">
                        <b>Attendance Verification Policy</b><br>
                        Tutor completion actions confirm both student attendance timestamps and the academic session
                        record under UMPSA PeerLearn regulations.
                    </div>

                    <small class="eyebrow">TUTOR VERIFICATION ACTIONS</small>
                    <form method="post" action="attendance.php" id="verifyActionForm">
                        <input type="hidden" name="record_id" id="verifyRecordId" value="<?= (int)($selectedRecord['id'] ?? 0) ?>">

                        <button type="button" class="btn wide btn-complete-soft" id="openReceiptSummaryBtn" style="margin-bottom:10px;">
                            Payment Receipt Summary
                        </button>

                        <button type="submit" name="apply_verification" value="1" class="btn wide btn-complete-soft">Apply Verification</button>
                    </form>
                </aside>
            </div>

            <footer>
                &copy; 2026 PeerLearn · Universiti Malaysia Pahang Al-Sultan Abdullah (UMPSA)
            </footer>

            <div class="modal-backdrop" id="saveAttendanceModal" style="display:none;position:fixed;inset:0;background:rgba(15,23,42,.5);align-items:center;justify-content:center;z-index:999;">
                <div class="modal-card" style="background:#fff;border-radius:12px;padding:20px;width:min(640px,92vw);max-height:85vh;overflow:auto;">
                    <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;margin-bottom:12px;">
                        <h3 style="margin:0;">Save Attendance by Date</h3>
                        <button type="button" class="btn ghost" id="closeSaveAttendanceBtn">✕</button>
                    </div>

                    <label style="display:block;margin-bottom:12px;">
                        Session Date
                        <input type="date" id="modalAttendanceDate" value="<?= htmlspecialchars($filterDate ?: date('Y-m-d'), ENT_QUOTES, 'UTF-8') ?>">
                    </label>

                    <form method="post" action="attendance.php" id="modalAttendanceForm">
                        <input type="hidden" name="save_attendance" value="1">
                        <input type="hidden" name="attendance_date" id="modalAttendanceDateHidden" value="">
                        <div id="modalSessionList"></div>
                        <div style="display:flex;justify-content:flex-end;gap:8px;margin-top:16px;">
                            <button type="button" class="btn ghost" id="cancelSaveAttendanceBtn">Cancel</button>
                            <button type="submit" class="btn">Save Attendance</button>
                        </div>
                    </form>
                </div>
            </div>
            <!-- example nk kne buat utk payment nnti !-->
            <div class="modal-backdrop" id="paymentReceiptModal" style="display:none;position:fixed;inset:0;background:rgba(15,23,42,.5);align-items:center;justify-content:center;z-index:999;">
                <div class="card modal-card" style="width:min(520px,92vw);padding:22px;border-radius:16px;background:#fff;">
                    <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px;border-bottom:1px solid #e5e7eb;padding-bottom:12px;">
                        <div>
                            <small class="eyebrow" style="display:block;" id="rcptEyebrow">PAYMENT SUMMARY</small>
                            <h3 style="margin:2px 0 0;" id="rcptHeading">Payment Receipt</h3>
                        </div>
                        <button type="button" class="btn ghost" id="closeReceiptModalBtn" aria-label="Close receipt modal">✕</button>
                    </div>

                    <div id="rcptSummaryView" style="margin-top:16px;display:grid;gap:10px;font-size:14px;">
                        <div style="display:flex;justify-content:space-between;gap:12px;">
                            <span style="color:#64748b;">Status</span>
                            <strong id="rcptSumStatus">-</strong>
                        </div>
                        <div style="display:flex;justify-content:space-between;gap:12px;">
                            <span style="color:#64748b;">Receipt No.</span>
                            <span id="rcptSumNumber">-</span>
                        </div>
                        <div style="display:flex;justify-content:space-between;gap:12px;">
                            <span style="color:#64748b;">Amount Paid</span>
                            <strong id="rcptSumAmount" style="color:#1d4ed8;">-</strong>
                        </div>

                        <div style="display:flex;justify-content:flex-end;gap:10px;margin-top:14px;">
                            <button type="button" class="btn ghost" id="doneReceiptSummaryBtn">Close</button>
                            <button type="button" class="btn primary" id="openFullReceiptBtn">Open Full Receipt</button>
                        </div>
                    </div>

                    <div id="rcptFullView" style="display:none;margin-top:16px;">
                        <div style="display:grid;gap:10px;font-size:14px;">
                            <div style="display:flex;justify-content:space-between;gap:12px;">
                                <span style="color:#64748b;">Receipt No.</span>
                                <strong id="rcptNumber">-</strong>
                            </div>
                            <div style="display:flex;justify-content:space-between;gap:12px;">
                                <span style="color:#64748b;">Student</span>
                                <span id="rcptStudent">-</span>
                            </div>
                            <div style="display:flex;justify-content:space-between;gap:12px;">
                                <span style="color:#64748b;">Subject & Session</span>
                                <span id="rcptSession">-</span>
                            </div>
                            <div style="display:flex;justify-content:space-between;gap:12px;">
                                <span style="color:#64748b;">Payment Method</span>
                                <span id="rcptMethod">-</span>
                            </div>
                            <div style="display:flex;justify-content:space-between;gap:12px;">
                                <span style="color:#64748b;">Payment Status</span>
                                <span id="rcptStatus">-</span>
                            </div>
                            <div style="display:flex;justify-content:space-between;gap:12px;border-top:1px solid #e5e7eb;padding-top:10px;">
                                <span style="color:#64748b;">Amount Paid</span>
                                <strong id="rcptAmount" style="color:#1d4ed8;">-</strong>
                            </div>
                        </div>

                        <div style="display:flex;justify-content:space-between;gap:10px;margin-top:20px;">
                            <button type="button" class="btn ghost" id="backToSummaryBtn">← Summary</button>
                            <div style="display:flex;gap:10px;">
                                <button type="button" class="btn ghost" id="printReceiptBtn">Print Receipt</button>
                                <button type="button" class="btn primary" id="doneReceiptModalBtn">Close</button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <div class="toast" role="status"></div>

    <script src="../assets/js/tutor.js" defer></script>
    <script>
        (function() {
            const recordsData = <?= json_encode($records, JSON_UNESCAPED_UNICODE) ?>;
            const recordsById = {};
            recordsData.forEach((item) => {
                recordsById[Number(item.id)] = item;
                window.recordsById = recordsById;
            });

            const modal = document.getElementById('saveAttendanceModal');
            const openBtn = document.getElementById('openSaveAttendanceBtn');
            const closeBtn = document.getElementById('closeSaveAttendanceBtn');
            const cancelBtn = document.getElementById('cancelSaveAttendanceBtn');
            const dateInput = document.getElementById('modalAttendanceDate');
            const dateHidden = document.getElementById('modalAttendanceDateHidden');
            const listEl = document.getElementById('modalSessionList');

            function escapeHtml(value) {
                return String(value ?? '')
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;')
                    .replace(/'/g, '&#39;');
            }

            function renderSessionsForDate(targetDate) {
                dateHidden.value = targetDate;
                const matches = recordsData.filter((r) => String(r.session_date || '') === targetDate);

                if (!matches.length) {
                    listEl.innerHTML = '<p>No subjects/sessions scheduled on this date.</p>';
                    return;
                }

                listEl.innerHTML = matches.map((r) => {
                    const id = Number(r.id);
                    const cur = String(r.status || '').toUpperCase();
                    return `
      
                    <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;padding:10px 0;border-bottom:1px solid #e5e7eb;">
                   <div>
                   <strong>${escapeHtml(r.subject_code)}</strong> — ${escapeHtml(r.subject_name)}<br>
                        <small>${escapeHtml(r.student_name)} (${escapeHtml(r.matric_no)}) · ${escapeHtml(r.time_label || '')}</small>
                   </div>
                   <div style="display:flex;gap:10px;flex-wrap:wrap;">
                        <label><input type="radio" name="attendance[${id}]" value="VERIFIED" ${(cur === 'CHECKED OUT' || cur === 'VERIFIED' || cur === 'COMPLETED') ? 'checked' : ''}> Present</label>
                        <label><input type="radio" name="attendance[${id}]" value="CHECKED_IN" ${(cur === 'CHECKED IN' || cur === 'CHECKED_IN') ? 'checked' : ''}> Late</label>
                        <label><input type="radio" name="attendance[${id}]" value="Pending" ${(cur === 'INCOMPLETE' || cur === 'PENDING') ? 'checked' : ''}> Absent</label>
                    </div> 
                    </div>`;
                }).join('');
            }

            openBtn?.addEventListener('click', () => {
                modal.style.display = 'flex';
                renderSessionsForDate(dateInput.value);
            });
            dateInput?.addEventListener('change', () => renderSessionsForDate(dateInput.value));
            [closeBtn, cancelBtn].forEach((btn) => btn?.addEventListener('click', () => {
                modal.style.display = 'none';
            }));

            const form = document.getElementById('attendanceFilterForm');
            const subjEl = document.getElementById('filterSubject');
            const dateEl = document.getElementById('filterDate');
            const statEl = document.getElementById('filterStatus');
            const studEl = document.getElementById('filterStudent');
            const resetBtn = document.getElementById('resetFilterBtn');
            const rows = Array.from(document.querySelectorAll('#attendanceTable tbody tr'));
            let pageBtns = Array.from(document.querySelectorAll('#paginationButtons .page-btn'));
            const rangeText = document.getElementById('showingRangeText');
            const viewDetailBtns = Array.from(document.querySelectorAll('.view-details-btn'));
            const paginationWrap = document.getElementById('paginationButtons');
            const pageIndicator = document.getElementById('pageIndicator');

            const perPage = 5;
            let currentPage = 1;
            let activeRecordId = Number(document.getElementById('panelRecordId')?.value || 1);

            function setAuditStep(index, isDone) {
                const items = document.querySelectorAll('.audit-list .audit-item');
                const item = items[index];
                if (!item) return;

                const dot = item.querySelector('.audit-dot');
                item.classList.toggle('is-done', isDone);
                item.classList.toggle('is-pending', !isDone);

                if (dot) {
                    dot.classList.toggle('is-done', isDone);
                    dot.classList.toggle('is-pending', !isDone);
                    dot.textContent = isDone ? '✓' : '⏰';
                }
            }

            function syncAuditTrail(rec) {
                const statusText = String(rec.status || '').trim().toLowerCase();
                const tutorStatus = String(rec.tutor_status || '').trim().toLowerCase();
                const checkInNote = String(rec.checkin_note || '').trim().toLowerCase();
                const checkoutNote = String(rec.checkout_note || '').trim().toLowerCase();

                const hasCheckIn =
                    (checkInNote !== '' && !checkInNote.includes('no check-in') && !checkInNote.includes('awaiting')) ||
                    statusText.includes('checked in') ||
                    statusText.includes('checked out') ||
                    tutorStatus === 'verified';

                const hasCheckOut =
                    (checkoutNote !== '' && !checkoutNote.includes('awaiting') && !checkoutNote.includes('no check-out')) ||
                    statusText.includes('checked out') ||
                    tutorStatus === 'verified';

                const isVerified = Boolean(rec.tutor_verified) || tutorStatus === 'verified';

                setAuditStep(0, true);
                setAuditStep(1, hasCheckIn);
                setAuditStep(2, hasCheckOut);
                setAuditStep(3, isVerified);
            }

            function selectSession(id) {
                const rec = recordsById[Number(id)];
                if (!rec) return;
                activeRecordId = Number(rec.id);
                window.currentReceiptPath = rec.receipt_path || '';

                rows.forEach((tr) => {
                    tr.classList.toggle('row-selected', Number(tr.dataset.id) === activeRecordId);
                });

                const badgeEl = document.getElementById('panelStatusBadge');
                if (badgeEl) {
                    const statusLower = String(rec.status || '').trim().toLowerCase();
                    const badgeClass =
                        (statusLower === 'completed' || statusLower === 'verified' || Boolean(rec.tutor_verified)) ?
                        'pill-done' :
                        (rec.status === 'Checked Out' ?
                            'pill-out' :
                            (rec.status === 'Incomplete' ? 'pill-inc' : 'pill-in'));
                    badgeEl.className = 'pill-status ' + badgeClass;
                }

                const qrPill = document.getElementById('panelQrPill');
                if (qrPill) {
                    const statusText = String(rec.status || '').trim();
                    const isNotCheckedIn = statusText === '' || statusText.toLowerCase() === 'not checked in';
                    const isVerified = Boolean(rec.tutor_verified) || rec.tutor_status === 'Verified';

                    qrPill.classList.remove('qr-pill--none', 'qr-pill--verified', 'qr-pill--pending');
                    if (isNotCheckedIn) {
                        qrPill.classList.add('qr-pill--none');
                        qrPill.textContent = '✕ Not Checked In';
                    } else if (isVerified) {
                        qrPill.classList.add('qr-pill--verified');
                        qrPill.textContent = '✓ Attendance verified';
                    } else {
                        qrPill.classList.add('qr-pill--pending');
                        qrPill.textContent = 'Awaiting verification';
                    }
                }

                const setText = (elId, val) => {
                    const el = document.getElementById(elId);
                    if (el) el.textContent = val;
                };

                setText('panelInitials', rec.initials);
                setText('panelStudentName', rec.student_name);
                setText('panelStudentMeta', rec.matric_no + ' · ' + rec.faculty);
                setText('panelSubject', rec.subject_code + ' · ' + rec.subject_name);
                setText('panelDate', rec.date_label);
                setText('panelTime', rec.time_label);
                setText('panelVenue', rec.venue);
                setText('panelCreatedNote', rec.created_note);
                setText('panelCheckinNote', rec.checkin_note);
                setText('panelCheckoutNote', rec.checkout_note);
                setText('panelConfirmNote', rec.confirm_note);

                const idInput = document.getElementById('panelRecordId');
                if (idInput) idInput.value = rec.id;

                const verifyIdInput = document.getElementById('verifyRecordId');
                if (verifyIdInput) verifyIdInput.value = rec.id;

                const completeBtn = document.getElementById('panelCompleteBtn');
                if (completeBtn) {
                    if (rec.tutor_verified) {
                        completeBtn.textContent = '◷ Session Completed';
                        completeBtn.classList.remove('is-active');
                    } else {
                        completeBtn.textContent = '✓ Tutor Check Out / Complete Session';
                        completeBtn.classList.add('is-active');
                    }
                }
                syncAuditTrail(rec);
            }

            viewDetailBtns.forEach((btn) => {
                btn.addEventListener('click', function() {
                    const id = Number(this.dataset.id || 0);
                    selectSession(id);
                });
            });

            function renderTable() {
                const sVal = (subjEl ? subjEl.value : '').toLowerCase();
                const dVal = (dateEl ? dateEl.value : '').trim();
                const stVal = (statEl ? statEl.value : '').toLowerCase();
                const qVal = (studEl ? studEl.value : '').trim().toLowerCase();

                const matchingRows = rows.filter((tr) => {
                    const rSubj = (tr.dataset.subject || '').toLowerCase();
                    const rDate = tr.dataset.date || '';
                    const rStat = (tr.dataset.status || '').toLowerCase();
                    const rBlob = tr.dataset.search || '';

                    const matchSubj = !sVal || rSubj === sVal;
                    const matchDate = !dVal || rDate === dVal;
                    const matchStat = !stVal || rStat === stVal;
                    const matchQ = !qVal || rBlob.includes(qVal);

                    return matchSubj && matchDate && matchStat && matchQ;
                });

                const totalMatched = matchingRows.length;
                const totalPages = Math.max(1, Math.ceil(totalMatched / perPage));
                if (currentPage > totalPages) {
                    currentPage = 1;
                }

                const prevSvg = `<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 18l-6-6 6-6" /></svg>`;
                const nextSvg = `<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 18l6-6-6-6" /></svg>`;

                if (paginationWrap) {
                    paginationWrap.innerHTML = '';

                    const prevBtn = document.createElement('button');
                    prevBtn.type = 'button';
                    prevBtn.className = 'page-btn page-arrow';
                    prevBtn.id = 'attPrevBtn';
                    prevBtn.setAttribute('aria-label', 'Previous page');
                    prevBtn.innerHTML = prevSvg;
                    prevBtn.disabled = currentPage <= 1;
                    prevBtn.addEventListener('click', function() {
                        if (currentPage > 1) {
                            currentPage -= 1;
                            renderTable();
                        }
                    });
                    paginationWrap.appendChild(prevBtn);

                    for (let p = 1; p <= totalPages; p++) {
                        const btn = document.createElement('button');
                        btn.type = 'button';
                        btn.className = 'page-btn' + (p === currentPage ? ' active' : '');
                        btn.dataset.page = String(p);
                        btn.textContent = String(p);
                        btn.addEventListener('click', function() {
                            currentPage = p;
                            renderTable();
                        });
                        paginationWrap.appendChild(btn);
                    }

                    const nextBtn = document.createElement('button');
                    nextBtn.type = 'button';
                    nextBtn.className = 'page-btn page-arrow';
                    nextBtn.id = 'attNextBtn';
                    nextBtn.setAttribute('aria-label', 'Next page');
                    nextBtn.innerHTML = nextSvg;
                    nextBtn.disabled = currentPage >= totalPages;
                    nextBtn.addEventListener('click', function() {
                        if (currentPage < totalPages) {
                            currentPage += 1;
                            renderTable();
                        }
                    });
                    paginationWrap.appendChild(nextBtn);

                    pageBtns = Array.from(paginationWrap.querySelectorAll('.page-btn[data-page]'));
                }

                const startIdx = (currentPage - 1) * perPage;
                const endIdx = startIdx + perPage;

                const visibleRows = matchingRows.slice(startIdx, endIdx);

                rows.forEach((tr) => {
                    const shouldShow = visibleRows.includes(tr);
                    tr.classList.toggle('is-page-hidden', !shouldShow);
                    tr.style.setProperty('display', shouldShow ? '' : 'none', 'important');
                });

                pageBtns.forEach((btn) => {
                    const p = parseInt(btn.dataset.page || '1', 10);
                    btn.classList.toggle('active', p === currentPage);
                });
                if (rangeText) {
                    if (totalMatched === 0) {
                        rangeText.textContent = 'Showing 0 of 0';
                    } else if (totalMatched === 1) {
                        rangeText.textContent = 'Showing 1 of 1';
                    } else {
                        const fromNum = startIdx + 1;
                        const toNum = Math.min(endIdx, totalMatched);
                        rangeText.textContent = `Showing ${fromNum}-${toNum} of ${totalMatched}`;
                    }
                }
            }

            if (form) {
                form.addEventListener('submit', function(e) {
                    e.preventDefault();
                    currentPage = 1;
                    renderTable();
                });
            }
            if (resetBtn) {
                resetBtn.addEventListener('click', function() {
                    currentPage = 1;
                    setTimeout(renderTable, 0);
                });
            }
            if (studEl) {
                studEl.addEventListener('input', function() {
                    currentPage = 1;
                    renderTable();
                });
            }

            renderTable();
            selectSession(activeRecordId);

            /* This is for the payment one */
            const receiptModal = document.getElementById('paymentReceiptModal');
            const openReceiptSummaryBtn = document.getElementById('openReceiptSummaryBtn');
            const openFullReceiptBtn = document.getElementById('openFullReceiptBtn');
            const backToSummaryBtn = document.getElementById('backToSummaryBtn');
            const closeReceiptBtn = document.getElementById('closeReceiptModalBtn');
            const doneReceiptSummaryBtn = document.getElementById('doneReceiptSummaryBtn');
            const doneReceiptBtn = document.getElementById('doneReceiptModalBtn');
            const printReceiptBtn = document.getElementById('printReceiptBtn');

            const rcptSummaryView = document.getElementById('rcptSummaryView');
            const rcptFullView = document.getElementById('rcptFullView');
            const rcptEyebrow = document.getElementById('rcptEyebrow');
            const rcptHeading = document.getElementById('rcptHeading');

            function populateReceiptData() {
                const currentId =
                    (typeof activeRecordId !== 'undefined' && activeRecordId) ||
                    document.getElementById('verifyRecordId')?.value ||
                    0;
                const rec = (typeof recordsById !== 'undefined' && recordsById[Number(currentId)]) || {};

                const amountRaw = rec.amount_paid ?? rec.amount ?? rec.fee ?? rec.payment_amount ?? null;
                const numericAmount = (amountRaw !== null && amountRaw !== '') ? Number(amountRaw) : 0;
                const amountText = Number.isFinite(numericAmount) ? `RM ${numericAmount.toFixed(2)}` : 'RM 0.00';

                const hasReceipt = Boolean(rec.receipt_no || rec.transaction_ref || rec.payment_code);
                const receiptNo = hasReceipt ?
                    (rec.receipt_no || rec.transaction_ref || rec.payment_code) :
                    'No receipt recorded';

                const payStatusUpper = String(rec.payment_status || rec.status || '').trim().toUpperCase();
                const isPaid = payStatusUpper === 'PAID' || payStatusUpper === 'VERIFIED' || Boolean(rec.tutor_verified);
                const statusText = isPaid ?
                    'Paid / Verified' :
                    (payStatusUpper ? payStatusUpper : 'Pending / Unverified');

                const setText = (id, text) => {
                    const el = document.getElementById(id);
                    if (el) el.textContent = text;
                };

                setText('rcptSumStatus', statusText);
                setText('rcptSumNumber', receiptNo);
                setText('rcptSumAmount', amountText);

                setText('rcptNumber', receiptNo);
                setText('rcptStudent', `${rec.student_name || '-'} (${rec.matric_no || '-'})`);
                setText('rcptSession', `${rec.subject_code || ''} · ${rec.date_label || rec.session_date || ''}`.trim());
                setText(
                    'rcptMethod',
                    rec.payment_method || rec.payment_channel || rec.method || rec.paymentMethod || '-'
                );
                setText('rcptStatus', isPaid ? 'Paid' : statusText);
                setText('rcptAmount', amountText);
            }

            function showSummaryStep() {
                if (rcptSummaryView) rcptSummaryView.style.display = 'grid';
                if (rcptFullView) rcptFullView.style.display = 'none';
                if (rcptEyebrow) rcptEyebrow.textContent = 'PAYMENT SUMMARY';
                if (rcptHeading) rcptHeading.textContent = 'Transaction Overview';
            }

            function showFullReceiptStep() {
                if (rcptSummaryView) rcptSummaryView.style.display = 'none';
                if (rcptFullView) rcptFullView.style.display = 'block';
                if (rcptEyebrow) rcptEyebrow.textContent = 'TRANSACTION RECORD';
                if (rcptHeading) rcptHeading.textContent = 'Payment Receipt';
            }

            function openReceiptModal() {
                populateReceiptData();
                showSummaryStep();
                if (receiptModal) receiptModal.style.display = 'flex';
            }

            function closeReceiptModal() {
                if (receiptModal) receiptModal.style.display = 'none';
            }

            openReceiptSummaryBtn?.addEventListener('click', openReceiptModal);
            openFullReceiptBtn?.addEventListener('click', showFullReceiptStep);
            backToSummaryBtn?.addEventListener('click', showSummaryStep);
            closeReceiptBtn?.addEventListener('click', closeReceiptModal);
            doneReceiptSummaryBtn?.addEventListener('click', closeReceiptModal);
            doneReceiptBtn?.addEventListener('click', closeReceiptModal);

            function printViaIframe(bodyHtml, title = 'Payment Receipt') {
                const oldFrame = document.getElementById('receiptPrintFrame');
                if (oldFrame) oldFrame.remove();

                const iframe = document.createElement('iframe');
                iframe.id = 'receiptPrintFrame';
                iframe.style.cssText = 'position:fixed;right:0;bottom:0;width:0;height:0;border:0;';
                iframe.setAttribute('aria-hidden', 'true');
                document.body.appendChild(iframe);

                const doc = iframe.contentWindow.document;
                doc.open();
                doc.write(`<!doctype html><html><head><title>${title}</title><style>@page{margin:12mm;}body{font-family:Arial,sans-serif;margin:0;padding:16px;color:#0f172a;background:#fff;}img{max-width:100%;height:auto;display:block;margin:0 auto;}</style></head><body>${bodyHtml}</body></html>`);
                doc.close();

                iframe.contentWindow.focus();
                setTimeout(() => {
                    iframe.contentWindow.print();
                    setTimeout(() => iframe.remove(), 1000);
                }, 250);
            }

            printReceiptBtn?.addEventListener('click', async () => {
                const activeId = (typeof activeRecordId !== 'undefined' && activeRecordId) ?
                    activeRecordId :
                    (window.selectedAttendanceId || window.currentReceiptBookingId);
                const rec = (typeof recordsById !== 'undefined' && activeId) ?
                    recordsById[Number(activeId)] || recordsById[String(activeId)] :
                    null;

                const rawPath = (rec && rec.receipt_path) || window.currentReceiptPath || '';
                const clean = String(rawPath).replace(/^\/+/, '');
                const validUrl = /^uploads\/receipts\/[A-Za-z0-9._-]+$/.test(clean) ?
                    '../' + clean :
                    '';

                if (!validUrl) {
                    window.print();
                    return;
                }

                const lower = validUrl.toLowerCase();
                if (lower.endsWith('.png') || lower.endsWith('.jpg') || lower.endsWith('.jpeg') || lower.endsWith('.webp')) {
                    printViaIframe(`<img src="${validUrl}" alt="Receipt">`);
                    return;
                }

                if (lower.endsWith('.pdf')) {
                    const pdfWin = window.open(validUrl, '_blank');
                    if (pdfWin) {
                        pdfWin.addEventListener('load', () => pdfWin.print(), {
                            once: true
                        });
                    } else {
                        window.print();
                    }
                    return;
                }

                try {
                    const res = await fetch(validUrl, {
                        cache: 'no-store'
                    });
                    if (!res.ok) throw new Error('Receipt fetch failed');
                    const html = await res.text();
                    printViaIframe(html);
                } catch (err) {
                    window.print();
                }
            });

            receiptModal?.addEventListener('click', (e) => {
                if (e.target === receiptModal) closeReceiptModal();
            });
        })();
    </script>
    <script src="../assets/js/darkmode.js"></script>
</body>

</html>