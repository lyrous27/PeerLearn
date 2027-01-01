<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/slot_functions.php';
peerlearn_session_start();

$tutorId = (int) current_user_id();
if ($tutorId <= 0) {
    header('Location: ../login.php');
    exit;
}
peerlearn_session_start();

$tutorId = (int) current_user_id();
if ($tutorId <= 0) {
    header('Location: ../login.php');
    exit;
}

$checkStmt = $conn->prepare("SELECT role, full_name, matric_no FROM user_profiles WHERE user_id = ? LIMIT 1");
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

// Ambil semua subjek untuk menu dropdown
$subjects = [];
$subjRes = $conn->query("SELECT subject_id, subject_code, subject_name FROM subject ORDER BY subject_name ASC");
if ($subjRes) {
    while ($sRow = $subjRes->fetch_assoc()) {
        $subjects[] = $sRow;
    }
    $subjRes->free();
}

// Tambah slot baharu ke jadual subject_timeslots
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add_slot') {
    $subjectId = (int) ($_POST['subject_id'] ?? 0);
    $date = trim((string) ($_POST['date'] ?? ''));
    $startTime = trim((string) ($_POST['start_time'] ?? ($_POST['time'] ?? '')));
    $endTime = trim((string) ($_POST['end_time'] ?? ''));
    $venue = trim((string) ($_POST['venue'] ?? ''));
    $statusIn = trim((string) ($_POST['status'] ?? 'Available'));
    $agenda = trim((string) ($_POST['agenda'] ?? ''));

    if ($subjectId <= 0 || $date === '' || $startTime === '') {
        $error = 'Please select a subject, date, and start time.';
    } else {
        if (strlen($startTime) === 5) {
            $startTime .= ':00';
        }

        $status = in_array($statusIn, ['Available', 'Unavailable'], true) ? $statusIn : 'Available';

        $endTimeVal = null;
        if ($endTime !== '') {
            $endTimeVal = (strlen($endTime) === 5) ? ($endTime . ':00') : $endTime;
        }

        $venueVal = ($venue !== '') ? $venue : null;
        $agendaVal = ($agenda !== '') ? $agenda : null;

        $insStmt = $conn->prepare(
            "INSERT INTO subject_timeslots (tutor_id, subject_id, `date`, `time`, `end_time`, `status`,venue, agenda)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
        );
        if (!$insStmt) {
            $error = 'Unable to prepare slot creation: ' . $conn->error;
        } else {
            $insStmt->bind_param("iissssss", $tutorId, $subjectId, $date, $startTime, $endTimeVal, $status, $venueVal, $agendaVal);
            if ($insStmt->execute()) {
                $message = 'New tutoring slot added.';
            } else {
                $error = 'Failed to add slot: ' . $insStmt->error;
            }
            $insStmt->close();
        }
    }
}

// Padam slot jika masih Available
// status between Available and Unavailable
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'toggle_slot_status') {
    $slotId = (int) ($_POST['slot_id'] ?? 0);
    $newStatus = trim((string) ($_POST['new_status'] ?? ''));
    if ($slotId > 0 && in_array($newStatus, ['Available', 'Unavailable'], true)) {
        $toggleStmt = $conn->prepare(
            "UPDATE subject_timeslots
             SET `status` = ?
             WHERE slot_id = ? AND tutor_id = ? AND UPPER(`status`) IN ('AVAILABLE', 'UNAVAILABLE')"
        );
        if ($toggleStmt) {
            $toggleStmt->bind_param("sii", $newStatus, $slotId, $tutorId);
            if ($toggleStmt->execute() && $toggleStmt->affected_rows > 0) {
                $message = "Slot marked as {$newStatus}.";
            } else {
                $error = "Unable to update slot status (booked or completed slots cannot be changed).";
            }
            $toggleStmt->close();
        } else {
            $error = "Unable to prepare status update: " . $conn->error;
        }
    }
}

// Senarai semua slot milik tutor
$slots = [];
$listStmt = $conn->prepare(
    "SELECT s.slot_id, s.`date`, s.`time`, s.end_time, s.`status`, s.venue, s.agenda, s.material_file,
            sub.subject_id, sub.subject_code, sub.subject_name,
            up.full_name AS student_name, up.matric_no AS student_code
     FROM subject_timeslots s
     LEFT JOIN subject sub ON sub.subject_id = s.subject_id
     LEFT JOIN (
         SELECT b1.slot_id, b1.student_id
         FROM booking_attendance b1
         WHERE UPPER(b1.booking_status) IN ('PENDING', 'CONFIRMED', 'COMPLETED')
           AND b1.booking_id = (
               SELECT MAX(b2.booking_id)
               FROM booking_attendance b2
               WHERE b2.slot_id = b1.slot_id
                 AND UPPER(b2.booking_status) IN ('PENDING', 'CONFIRMED', 'COMPLETED')
           )
     ) b ON b.slot_id = s.slot_id
     LEFT JOIN user_profiles up ON up.user_id = b.student_id
     WHERE s.tutor_id = ?
     ORDER BY s.`date` ASC, s.`time` ASC"
);
if ($listStmt) {
    $listStmt->bind_param("i", $tutorId);
    $listStmt->execute();
    $res = $listStmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $slots[] = $row;
    }
    $listStmt->close();
}

$weekParam = trim((string) ($_GET['week'] ?? ''));
$weekTs = strtotime($weekParam);
if ($weekParam === '' || $weekTs === false) {
    $weekTs = strtotime('today');
}
// Monday of the selected week
$weekStartTs = strtotime('monday this week', $weekTs);
$weekDays = [];
$weekSlotsByDay = [];

for ($i = 0; $i < 7; $i++) {
    $dayTs = strtotime("+{$i} days", $weekStartTs);
    $key = date('Y-m-d', $dayTs);
    $weekDays[] = [
        'key'   => $key,
        'label' => strtoupper(date('D', $dayTs)),
        'date'  => date('j M', $dayTs),
    ];
    $weekSlotsByDay[$key] = [];
}

foreach ($slots as $slotRow) {
    $slotDate = (string) ($slotRow['date'] ?? '');
    if (isset($weekSlotsByDay[$slotDate])) {
        $weekSlotsByDay[$slotDate][] = $slotRow;
    }
}

$prevWeek = date('Y-m-d', strtotime('-7 days', $weekStartTs));
$nextWeek = date('Y-m-d', strtotime('+7 days', $weekStartTs));
$weekStartFmt = date('j', $weekStartTs);
$weekEndTs = strtotime('+6 days', $weekStartTs);
$weekRangeLabel = (date('M Y', $weekStartTs) === date('M Y', $weekEndTs))
    ? strtoupper($weekStartFmt . '–' . date('j M Y', $weekEndTs))
    : strtoupper(date('j M Y', $weekStartTs) . ' – ' . date('j M Y', $weekEndTs));

$filterStatus = trim((string) ($_GET['filter_status'] ?? ''));
$filterSubject = trim((string) ($_GET['filter_subject'] ?? ''));

$subjectOptions = [];
foreach ($slots as $sRow) {
    $sId = (string) ($sRow['subject_id'] ?? '');
    $sCode = trim((string) ($sRow['subject_code'] ?? ''));
    $sName = trim((string) ($sRow['subject_name'] ?? ''));
    if ($sId !== '' && !isset($subjectOptions[$sId]) && ($sCode !== '' || $sName !== '')) {
        $subjectOptions[$sId] = trim($sCode . ($sCode !== '' && $sName !== '' ? ' - ' : '') . $sName);
    }
}

$metricCapacityTotal = 0;
$metricCapacityAvail = 0;
$metricEngagement    = 0;
$metricConstraints   = 0;

$tutorFilterId = (int) ($_SESSION['tutor_id'] ?? $_SESSION['user_id'] ?? 0);
$metricSql = "SELECT `status` FROM `subject_timeslots`";
if ($tutorFilterId > 0) {
    $metricSql .= " WHERE `tutor_id` = " . $tutorFilterId;
}

$metricRes = $conn->query($metricSql);
if ($metricRes) {
    while ($mRow = $metricRes->fetch_assoc()) {
        $metricCapacityTotal++;
        $st = strtoupper(trim((string) ($mRow['status'] ?? '')));
        if ($st === 'AVAILABLE') {
            $metricCapacityAvail++;
        } elseif (in_array($st, ['BOOKED', 'CONFIRMED', 'RESERVED'], true)) {
            $metricEngagement++;
        } elseif (in_array($st, ['UNAVAILABLE', 'BLOCKED', 'BLACKOUT', 'CLOSED'], true)) {
            $metricConstraints++;
        }
    }
    $metricRes->free();
}
$avatarUrl = $avatarUrl ?? null;

$rawTutorName = trim((string) ($tutorName ?? ($fullName ?? ($tutorRow['full_name'] ?? ($user['full_name'] ?? 'MUHAMMAD FARIS BIN HASBULLAH')))));
$nameParts    = preg_split('/\s+/', $rawTutorName) ?: ['Muhammad', 'Faris'];
$tutorName    = strtoupper($rawTutorName);

$initials     = $initials ?? strtoupper(
    substr($nameParts[0] ?? 'M', 0, 1) .
        substr($nameParts[1] ?? ($nameParts[0] ?? 'F'), 0, 1)
);

$dbTutorId    = trim((string) ($tutorId ?? ($tutorRow['tutor_id'] ?? ($user['tutor_id'] ?? '2'))));
$tutorMatric  = $tutorMatric ?? ($dbTutorId !== '' ? 'ID#' . $dbTutorId : ($matricNo ?? 'ID#2'));
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PeerLearn | Manage Schedule</title>
    <link
        href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;700&family=Manrope:wght@700;800&display=swap"
        rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/student.css">
    <link rel="stylesheet" href="../assets/css/tutor-profile.css?v=<?= filemtime(__DIR__ . '/../assets/css/tutor-profile.css') ?>">
    <link rel="stylesheet" href="../assets/css/dark-mode.css">
    <style>
        .grid.c3 {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 16px;
            width: 100%;
            align-items: stretch;
        }

        .grid.c3>.card {
            height: 100%;
            margin: 0;
            box-sizing: border-box;
            min-width: 0;
        }

        .slot-grid-3 {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 16px 18px;
            align-items: end;
            width: 100%;
        }

        .slot-field {
            display: flex;
            flex-direction: column;
            gap: 6px;
            margin: 0;
            width: 100%;
            min-width: 0;
        }

        .slot-field input,
        .slot-field select {
            width: 100%;
            max-width: 100%;
            min-width: 0;
            height: 44px;
            padding: 0 12px;
            font-size: 14px;
            line-height: 44px;
            box-sizing: border-box;
            margin: 0;
        }

        .slot-spacer {
            display: block;
        }

        .slot-agenda-mid {
            grid-column: 2;
        }

        .slot-form-actions {
            grid-column: 3;
            display: flex;
            justify-content: flex-end;
            align-items: center;
            gap: 12px;
            margin-top: 0;
            width: 100%;
        }

        .slot-form-actions .btn {
            width: auto;
            flex: 0 0 auto;
            white-space: nowrap;
        }

        @media (max-width: 900px) {
            .slot-grid-3 {
                grid-template-columns: 1fr;
            }

            .slot-spacer {
                display: none;
            }

            .slot-agenda-mid,
            .slot-form-actions {
                grid-column: auto;
            }

            .slot-form-actions {
                justify-content: flex-end;
                margin-top: 8px;
            }
        }

        .tutor-sched-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: auto;
        }

        .tutor-sched-table th,
        .tutor-sched-table td {
            padding: 12px 14px;
            vertical-align: middle;
        }

        .tutor-sched-table th:nth-child(5),
        .tutor-sched-table td:nth-child(5) {
            text-align: left;
            white-space: nowrap;
            width: 120px;
        }

        .tutor-sched-table th:nth-child(6),
        .tutor-sched-table td:nth-child(6) {
            text-align: right;
            white-space: nowrap;
            width: 110px;
        }

        .tutor-sched-table {
            width: 100%;
            border-collapse: collapse;
        }

        .tutor-sched-table th,
        .tutor-sched-table td {
            padding: 12px 14px;
            vertical-align: middle;
        }

        /* Allow long Agenda text to wrap onto new lines cleanly */
        .tutor-sched-table th:nth-child(5),
        .tutor-sched-table td:nth-child(5) {
            max-width: 240px;
            white-space: normal;
            overflow-wrap: anywhere;
            word-break: break-word;
            line-height: 1.45;
        }

        /* Keep Status column compact and right under STATUS header */
        .tutor-sched-table th:nth-child(6),
        .tutor-sched-table td:nth-child(6) {
            width: 120px;
            white-space: nowrap;
            text-align: left;
        }

        /* Keep Action column right under ACTION header */
        .tutor-sched-table td:nth-child(7) .tutor-sched-table td:nth-child(7) {
            width: 110px;
            white-space: nowrap;
            text-align: right;
        }

        .bm-backdrop {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(15, 23, 42, 0.55);
            z-index: 9999;
            align-items: center;
            justify-content: center;
            padding: 16px;
        }

        .bm-backdrop.is-open {
            display: flex;
        }

        .bm-card {
            background: #fff;
            width: 100%;
            max-width: 540px;
            border-radius: 16px;
            padding: 24px;
            box-shadow: 0 20px 50px rgba(0, 0, 0, 0.2);
            position: relative;
        }

        .bm-close {
            position: absolute;
            top: 18px;
            right: 20px;
            background: none;
            border: none;
            font-size: 22px;
            color: #64748b;
            cursor: pointer;
        }

        .bm-eyebrow {
            font-size: 12px;
            font-weight: 700;
            letter-spacing: 0.06em;
            color: #2563eb;
            text-transform: uppercase;
            margin-bottom: 6px;
        }

        .bm-subject {
            margin: 0 0 18px;
            font-size: 22px;
            color: #0f172a;
        }

        .bm-student-box {
            display: flex;
            align-items: center;
            gap: 14px;
            background: #f8fafc;
            border-radius: 12px;
            padding: 14px 16px;
            margin-bottom: 14px;
        }

        .bm-initials {
            width: 42px;
            height: 42px;
            border-radius: 10px;
            background: #e2e8f0;
            color: #334155;
            font-weight: 700;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 14px;
        }

        .bm-student-label {
            font-size: 12px;
            color: #64748b;
        }

        .bm-student-line {
            font-size: 16px;
            font-weight: 700;
            color: #0f172a;
        }

        .bm-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 12px;
            margin-bottom: 20px;
        }

        .bm-info-box {
            background: #f8fafc;
            border-radius: 12px;
            padding: 14px 16px;
        }

        .bm-info-label {
            font-size: 11px;
            font-weight: 700;
            color: #94a3b8;
            text-transform: uppercase;
            margin-bottom: 4px;
        }

        .bm-info-value {
            font-size: 15px;
            font-weight: 600;
            color: #1e293b;
        }

        .bm-done-btn {
            width: 100%;
            padding: 12px 16px;
            border: none;
            border-radius: 10px;
            background: #1d4ed8;
            color: #fff;
            font-size: 15px;
            font-weight: 600;
            cursor: pointer;
        }

        .view-booking-btn,
        .btn.danger {
            min-width: 112px;
            padding: 6px 14px;
            font-size: 13px;
            line-height: 1.2;
            text-align: center;
            white-space: nowrap;
            box-sizing: border-box;
        }

        /* Weekly Schedule Calendar — exact 7-day grid + header */
        .card.wk-cal-card {
            width: 100%;
            max-width: 100%;
            align-self: stretch;
            box-sizing: border-box;
            margin: 0 0 20px;
        }

        .wk-cal-card .wk-cal-head {
            display: flex !important;
            align-items: center !important;
            justify-content: space-between !important;
            gap: 16px;
            flex-wrap: wrap;
            margin-bottom: 18px;
        }

        .wk-cal-card .wk-cal-title-wrap {
            display: flex !important;
            align-items: center !important;
            gap: 12px;
        }

        .wk-cal-card .wk-cal-icon {
            width: 44px;
            height: 44px;
            flex: 0 0 44px;
            border-radius: 12px;
            background: #eff6ff;
            color: #1d4ed8;
            display: grid !important;
            place-items: center;
            font-size: 20px;
        }

        .wk-cal-card .wk-cal-meta {
            display: flex !important;
            align-items: center !important;
            gap: 14px;
            flex-wrap: wrap;
            margin-left: auto;
            font-size: 13px;
            color: #475569;
        }

        .wk-cal-card .wk-legend {
            display: inline-flex !important;
            align-items: center !important;
            gap: 6px;
            white-space: nowrap;
        }

        .wk-cal-card .wk-dot {
            width: 8px;
            height: 8px;
            border-radius: 999px;
            display: inline-block;
            flex: 0 0 8px;
        }

        .wk-cal-card .wk-dot.is-available {
            background: #16a34a;
        }

        .wk-cal-card .wk-dot.is-booked {
            background: #2563eb;
        }

        .wk-cal-card .wk-dot.is-unavailable {
            background: #64748b;
        }

        .wk-cal-card .wk-week-nav {
            display: inline-flex !important;
            gap: 6px;
        }

        .wk-cal-card .wk-step-btn {
            width: 30px;
            height: 30px;
            flex: 0 0 30px;
            border-radius: 8px;
            border: 1px solid #cbd5e1;
            background: #fff;
            color: #0f172a;
            text-decoration: none;
            display: inline-flex !important;
            align-items: center;
            justify-content: center;
            font-size: 18px;
            line-height: 1;
        }

        .wk-cal-card .wk-cal-grid {
            display: grid !important;
            grid-template-columns: repeat(7, minmax(175px, 1fr)) !important;
            grid-auto-flow: column;
            width: 100%;
            overflow-x: auto;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            background: #fff;
        }

        .wk-cal-card .wk-day-col {
            min-width: 175px;
            min-height: 220px;
            border-right: 1px solid #e2e8f0;
            display: flex !important;
            flex-direction: column !important;
        }

        .wk-cal-card .wk-day-col:last-child {
            border-right: none;
        }

        .wk-cal-card .wk-day-head {
            display: flex !important;
            justify-content: space-between !important;
            align-items: baseline !important;
            padding: 12px 14px;
            border-bottom: 1px solid #e2e8f0;
            font-size: 12px;
        }

        .wk-cal-card .wk-day-name {
            font-weight: 700;
            color: #334155;
        }

        .wk-cal-card .wk-day-date {
            color: #94a3b8;
        }

        .wk-cal-card .wk-day-body {
            padding: 12px;
            display: flex !important;
            flex-direction: column !important;
            gap: 10px;
        }

        .wk-cal-card .wk-slot-pill {
            position: relative;
            overflow: hidden;
            border-radius: 12px;
            padding: 12px 14px 12px 18px;
            font-size: 12px;
            line-height: 1.45;
            border: 1px solid rgba(15, 23, 42, 0.05);
        }

        .wk-cal-card .wk-slot-pill::before {
            content: "";
            position: absolute;
            left: 0;
            top: 0;
            bottom: 0;
            width: 5px;
            border-radius: 12px 0 0 12px;
        }

        .wk-cal-card .wk-slot-pill.is-available {
            background: #edf9f3;
            color: #15803d;
        }

        .wk-cal-card .wk-slot-pill.is-available::before {
            background: #16a34a;
        }

        .wk-cal-card .wk-slot-pill.is-booked {
            background: #eef4fc;
            color: #1d4ed8;
        }

        .wk-cal-card .wk-slot-pill.is-booked::before {
            background: #2563eb;
        }

        .wk-cal-card .wk-slot-pill.is-unavailable {
            background: #f1f3f6;
            color: #64748b;
        }

        .wk-cal-card .wk-slot-pill.is-unavailable::before {
            background: #64748b;
        }

        .wk-cal-card .wk-slot-code {
            font-size: 13px;
            font-weight: 700;
            margin-bottom: 4px;
        }

        .wk-cal-card .wk-slot-time {
            font-weight: 600;
            margin-bottom: 3px;
        }

        .wk-cal-card .wk-slot-venue {
            font-size: 11.5px;
            opacity: 0.78;
        }

        .wk-cal-card .wk-empty {
            color: #94a3b8;
            font-size: 12px;
            padding: 8px 2px;
        }
    </style>
</head>

<script>
    (function() {
        let draggedSlotId = null;

        document.addEventListener('dragstart', function(e) {
            const item = e.target.closest('[data-slot-id]');
            if (!item) return;
            draggedSlotId = item.getAttribute('data-slot-id');
            e.dataTransfer.effectAllowed = 'move';
            e.dataTransfer.setData('text/plain', draggedSlotId);
            item.classList.add('dragging');
        });

        document.addEventListener('dragend', function(e) {
            const item = e.target.closest('[data-slot-id]');
            if (item) item.classList.remove('dragging');
            document.querySelectorAll('.drag-over').forEach(el => el.classList.remove('drag-over'));
            draggedSlotId = null;
        });

        document.addEventListener('dragover', function(e) {
            const target = e.target.closest('[data-day-date], [data-slot-id]');
            if (!target || !draggedSlotId) return;
            e.preventDefault();
            target.classList.add('drag-over');
        });

        document.addEventListener('dragleave', function(e) {
            const target = e.target.closest('[data-day-date], [data-slot-id]');
            if (target) target.classList.remove('drag-over');
        });

        document.addEventListener('drop', function(e) {
            const dropZone = e.target.closest('[data-day-date]');
            const slotId = draggedSlotId || e.dataTransfer.getData('text/plain');
            document.querySelectorAll('.drag-over').forEach(el => el.classList.remove('drag-over'));
            if (!dropZone || !slotId) return;
            e.preventDefault();

            const newDate = dropZone.getAttribute('data-day-date');
            const draggedEl = document.querySelector('[data-slot-id="' + slotId + '"]');
            if (draggedEl) {
                dropZone.appendChild(draggedEl);
            }
        });
    })();
</script>

<body>
    <aside class="side">
        <div class="brand">
            <img src="../assets/images/logo.jpeg" alt="PeerLearn">
        </div>

        <small>TUTOR NAVIGATION</small>

        <nav>
            <a href="dashboard.php" class=""><i>▦</i>Dashboard</a>
            <a href="profile.php" class=""><i>☺</i>Manage Tutor Profile</a>
            <a href="schedule.php" class="active"><i>◷</i>Manage Schedule</a>
            <a href="bookings.php" class=""><i>▤</i>Manage Bookings</a>
            <a href="attendance.php" class=""><i>✓</i>Attendance Management</a>
            <a href="materials.php" class=""><i>📄</i>Learning Materials</a>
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
        <header class="top" style="display:flex; align-items:center; justify-content:space_between; gap:16px; width:100%">
            <div style="display:flex; align-items:center; gap:12px; flex:1; min-width:0;">
                <button class="menu" type="button" aria-label="Menu">☰</button>
            </div>
            <div style="display:flex; align-items:center; gap:14px; flex-shrink:0;">
                <div class="top-right-tools" style="display:flex; align-items:center;">
                    <button type="button" class="notif-bell" id="notifBell" aria-label="Notifications">
                        🔔
                        <span class="notif-count">3</span>
                    </button>

                    <?php
                    require_once __DIR__ . '/../includes/avatar_helper.php';
                    $avatarUrl = peerlearn_get_avatar_url($tutorId, '../uploads/avatars/');
                    ?>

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

        <main>
            <div style="margin-bottom: 16px;">
                <small class="eyebrow">TUTOR PORTAL</small>
                <h1 style="margin: 2px 0 4px;">Manage Schedule</h1>

                <div style="display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap; width:100%;">
                    <p style="margin:0;">Create new tutoring slots and manage your scheduled teaching sessions.</p>

                    <?php
                    $rawName = trim((string) ($fullName ?? ($tutorRow['full_name'] ?? ($user['full_name'] ?? 'Tutor'))));
                    $nameParts = preg_split('/\s+/', $rawName) ?: ['Tutor'];
                    $shortName = ucwords(strtolower(implode(' ', array_slice($nameParts, 0, 2))));

                    $dbTutorId = trim((string) ($tutorId ?? ($tutorRow['tutor_id'] ?? ($user['tutor_id'] ?? '2'))));
                    $cleanTutorId = preg_replace('/^ID\s*#?\s*/i', '', $dbTutorId);
                    $formattedTutorId = $cleanTutorId !== '' ? 'ID # ' . $cleanTutorId : '';
                    ?>
                    <div style="display:inline-flex; align-items:center; gap:5px; padding:3px 9px; border-radius:999px; background:#ecfdf5; border:1px solid #a7f3d0; font-size:11px; line-height:1.15; color:#166534; white-space:nowrap; flex-shrink:0; margin-left:auto;">
                        <span aria-hidden="true" style="width:6px; height:6px; border-radius:999px; background:#16a34a; display:inline-block; flex-shrink:0;"></span>
                        <span><?= htmlspecialchars($shortName !== '' ? $shortName : 'Tutor') ?></span>
                        <?php if ($formattedTutorId !== ''): ?>
                            <span style="color:#4ade80;">·</span>
                            <span style="font-weight:600; color:#14532d;"><?= htmlspecialchars($formattedTutorId) ?></span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="grid c3" style="margin: 16px 0 20px;">
                <div class="card" style="display:flex; align-items:flex-start; gap:14px;">
                    <div aria-hidden="true" style="width:44px;height:44px;border-radius:12px;background:linear-gradient(145deg,#f0f6ff,#dceaff);color:#2563eb;display:flex;align-items:center;justify-content:center;box-shadow:0 3px 7px rgba(37,99,235,.12);flex-shrink:0;">
                        <svg viewBox="0 0 24 24" width="25" height="25" fill="none">
                            <rect x="3" y="5" width="18" height="16" rx="3" fill="url(#calBlue)" stroke="#2563eb" stroke-width="1.2" />
                            <path d="M3 9h18" stroke="#2563eb" stroke-width="1.2" />
                            <path d="M8 3v4M16 3v4" stroke="#2563eb" stroke-width="2" stroke-linecap="round" />
                            <g fill="#fff">
                                <rect x="6" y="11" width="3" height="2.5" rx=".7" />
                                <rect x="10.5" y="11" width="3" height="2.5" rx=".7" />
                                <rect x="15" y="11" width="3" height="2.5" rx=".7" />
                                <rect x="6" y="15" width="3" height="2.5" rx=".7" />
                                <rect x="10.5" y="15" width="3" height="2.5" rx=".7" />
                            </g>
                            <defs>
                                <linearGradient id="calBlue" x1="3" y1="5" x2="21" y2="21">
                                    <stop stop-color="#60a5fa" />
                                    <stop offset="1" stop-color="#2563eb" />
                                </linearGradient>
                            </defs>
                        </svg>
                    </div>
                    <div>
                        <small class="eyebrow">METRIC 01 · CAPACITY</small>
                        <h2 style="margin: 4px 0; font-size:28px; line-height:1.1;"><?= str_pad((string) $metricCapacityTotal, 2, '0', STR_PAD_LEFT) ?></h2>
                        <small>Total Slots · <?= (int) $metricCapacityAvail ?> available</small>
                    </div>
                </div>

                <div class="card" style="display:flex; align-items:flex-start; gap:14px;">
                    <div aria-hidden="true" style="width:44px;height:44px;border-radius:12px;background:linear-gradient(145deg,#effdf7,#d1fae5);color:#059669;display:flex;align-items:center;justify-content:center;box-shadow:0 3px 7px rgba(5,150,105,.12);flex-shrink:0;">
                        <svg viewBox="0 0 24 24" width="25" height="25" fill="none">
                            <rect x="3" y="5" width="18" height="16" rx="3" fill="url(#calGreen)" stroke="#059669" stroke-width="1.2" />
                            <path d="M3 9h18M8 3v4M16 3v4" stroke="#059669" stroke-width="1.5" stroke-linecap="round" />
                            <path d="m7 14 3 3 7-7" stroke="white" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" />
                            <defs>
                                <linearGradient id="calGreen" x1="3" y1="5" x2="21" y2="21">
                                    <stop stop-color="#6ee7b7" />
                                    <stop offset="1" stop-color="#10b981" />
                                </linearGradient>
                            </defs>
                        </svg>
                    </div>
                    <div>
                        <small class="eyebrow">METRIC 02 · ENGAGEMENT</small>
                        <h2 style="margin: 4px 0; font-size:28px; line-height:1.1;"><?= str_pad((string) $metricEngagement, 2, '0', STR_PAD_LEFT) ?></h2>
                        <small>Upcoming Sessions · Confirmed bookings</small>
                    </div>
                </div>

                <div class="card" style="display:flex; align-items:flex-start; gap:14px;">
                    <div aria-hidden="true" style="width:44px;height:44px;border-radius:12px;background:linear-gradient(145deg,#fffbeb,#fef0c7);color:#d97706;display:flex;align-items:center;justify-content:center;box-shadow:0 3px 7px rgba(217,119,6,.12);flex-shrink:0;">
                        <svg viewBox="0 0 24 24" width="25" height="25" fill="none">
                            <circle cx="12" cy="14" r="8" fill="url(#clockGold)" stroke="#d97706" stroke-width="1.2" />
                            <path d="M9 3h6M12 3v3M17.5 7l1.5-1.5" stroke="#b45309" stroke-width="2" stroke-linecap="round" />
                            <path d="M12 9v5l3 2" stroke="white" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                            <circle cx="12" cy="14" r="1" fill="white" />
                            <defs>
                                <linearGradient id="clockGold" x1="5" y1="6" x2="19" y2="22">
                                    <stop stop-color="#fde68a" />
                                    <stop offset="1" stop-color="#f59e0b" />
                                </linearGradient>
                            </defs>
                        </svg>
                    </div>
                    <div>
                        <small class="eyebrow">METRIC 03 · CONSTRAINTS</small>
                        <h2 style="margin: 4px 0; font-size:28px; line-height:1.1;"><?= str_pad((string) $metricConstraints, 2, '0', STR_PAD_LEFT) ?></h2>
                        <small>Unavailable Slots · Blackout periods</small>
                    </div>
                </div>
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
            <aside class="card" style="width:100%; box-sizing:border-box; margin:0 0 20px 0;">
                <div class="card-h" style="display:flex !important; flex-direction:row !important; align-items:center !important; justify-content:flex-start !important; gap:12px !important;">
                    <span aria-hidden="true" style="width:38px;height:38px;border-radius:11px;background:linear-gradient(145deg,#eff6ff,#dbeafe);color:#2563eb;display:inline-flex;align-items:center;justify-content:center;box-shadow:0 3px 7px rgba(37,99,235,.12);flex-shrink:0;">
                        <svg viewBox="0 0 24 24" width="23" height="23" fill="none">
                            <rect x="3" y="5" width="18" height="16" rx="3" fill="url(#addBlue)" stroke="#2563eb" stroke-width="1.2" />
                            <path d="M3 9h18M8 3v4M16 3v4" stroke="#2563eb" stroke-width="1.5" stroke-linecap="round" />
                            <path d="M12 12v6M9 15h6" stroke="white" stroke-width="2.2" stroke-linecap="round" />
                            <defs>
                                <linearGradient id="addBlue" x1="3" y1="5" x2="21" y2="21">
                                    <stop stop-color="#93c5fd" />
                                    <stop offset="1" stop-color="#3b82f6" />
                                </linearGradient>
                            </defs>
                        </svg>
                    </span>
                    <div style="display:flex; flex-direction:column; align-items:flex-start; text-align:left; margin:0 !important; margin-left:0 !important;">
                        <small class="eyebrow" style="display:block; text-align:left; margin:0 !important;">CREATE A TUTORING SLOT</small>
                        <h2 style="margin:2px 0 0 0 !important; text-align:left;">Add New Schedule</h2>
                    </div>
                </div>

                <form method="post" action="schedule.php">
                    <input type="hidden" name="action" value="add_slot">

                    <div class="slot-grid-3">
                        <label class="slot-field">
                            <span?>Select Subject </span>
                                <select name="subject_id" required>
                                    <option value="">-- Select Subject --</option>
                                    <?php foreach ($subjects as $subj): ?>
                                        <option value="<?= (int) $subj['subject_id'] ?>">
                                            <?= htmlspecialchars(trim(($subj['subject_code'] ?? '') . ' - ' . ($subj['subject_name'] ?? ''))) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                        </label>

                        <label>
                            Date
                            <input type="date" name="date" required>
                        </label>

                        <label>
                            Start Time
                            <input type="time" name="start_time" required>
                        </label>

                        <label>
                            End Time
                            <input type="time" name="end_time" required>
                        </label>

                        <label>
                            Venue / Location
                            <input type="text" name="venue" placeholder="e.g. UMPSA Library Disccussion Room 1" required>
                        </label>

                        <label>
                            Initial Slot Availability
                            <select name="status">
                                <option value="Available" selected>Available</option>
                                <option value="Unavailable">Unavailable</option>
                            </select>
                        </label>

                        <div class="slot-field slot-spacer" aria-hidden="true"></div>
                        <lable class="slot-field slot-agenda-mid">
                            <span>Agenda (optional)
                                <input type="text" name="agenda" placeholder="e.g. Algebra & Equations Revision">
                        </lable>

                        <div class="slot-form-actions slot-action-right">
                            <button type="reset" class="btn ghost">Reset Form</button>
                            <button type="submit" class="btn wide">+ Add Slot</button>
                        </div>
                </form>
            </aside>
            <section class="card wk-cal-card">
                <div class="wk-cal-head">
                    <div class="wk-cal-title-wrap">
                        <div class="wk-cal-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" width="22" height="22" fill="none">
                                <rect x="3.5" y="5" width="17" height="15.5" rx="3" stroke="url(#wkCalGrad)" stroke-width="1.8" />
                                <path d="M3.5 9.5h17" stroke="url(#wkCalGrad)" stroke-width="1.8" />
                                <path d="M8 3.5v3M16 3.5v3" stroke="url(#wkCalGrad)" stroke-width="1.8" stroke-linecap="round" />
                                <circle cx="8.5" cy="13.5" r="1.2" fill="#2563eb" />
                                <circle cx="12" cy="13.5" r="1.2" fill="#2563eb" />
                                <circle cx="15.5" cy="13.5" r="1.2" fill="#3b82f6" />
                                <defs>
                                    <linearGradient id="wkCalGrad" x1="3.5" y1="3.5" x2="20.5" y2="20.5" gradientUnits="userSpaceOnUse">
                                        <stop stop-color="#3b82f6" />
                                        <stop offset="1" stop-color="#2563eb" />
                                    </linearGradient>
                                </defs>
                            </svg>
                        </div>
                        <div>
                            <small class="eyebrow"><?= htmlspecialchars($weekRangeLabel) ?></small>
                            <h2 style="margin:2px 0 0;"><strong>Weekly Schedule Calendar</strong></h2>
                        </div>
                    </div>

                    <div class="wk-cal-meta">
                        <span class="wk-legend"><i class="wk-dot is-available"></i>Available</span>
                        <span class="wk-legend"><i class="wk-dot is-booked"></i>Booked</span>
                        <span class="wk-legend"><i class="wk-dot is-unavailable"></i>Unavailable</span>
                        <div class="wk-week-nav">
                            <a class="wk-step-btn" href="?week=<?= urlencode($prevWeek) ?>" aria-label="Previous week">‹</a>
                            <a class="wk-step-btn" href="?week=<?= urlencode($nextWeek) ?>" aria-label="Next week">›</a>
                        </div>
                    </div>
                </div>

                <div class="wk-cal-grid">
                    <?php foreach ($weekDays as $day): ?>
                        <div class="wk-day-col">
                            <div class="wk-day-head">
                                <span class="wk-day-name"><?= htmlspecialchars($day['label']) ?></span>
                                <span class="wk-day-date"><?= htmlspecialchars($day['date']) ?></span>
                            </div>

                            <div class="wk-day-body">
                                <?php if (empty($weekSlotsByDay[$day['key']])): ?>
                                    <div class="wk-empty">No slots</div>
                                <?php else: ?>
                                    <?php foreach ($weekSlotsByDay[$day['key']] as $s): ?>
                                        <?php
                                        $stUpper = strtoupper(trim((string) ($s['status'] ?? 'AVAILABLE')));
                                        $tone = 'is-available';
                                        if (in_array($stUpper, ['BOOKED', 'CONFIRMED', 'RESERVED', 'COMPLETED'], true)) {
                                            $tone = 'is-booked';
                                        } elseif (in_array($stUpper, ['UNAVAILABLE', 'BLOCKED', 'BLACKOUT', 'CLOSED'], true)) {
                                            $tone = 'is-unavailable';
                                        }
                                        $startFmt = !empty($s['time']) ? date('g:i A', strtotime((string) $s['time'])) : '';
                                        $endFmt   = !empty($s['end_time']) ? date('g:i A', strtotime((string) $s['end_time'])) : '';
                                        $timeText = $endFmt ? "{$startFmt} – {$endFmt}" : $startFmt;
                                        ?>
                                        <div class="wk-slot-pill <?= $tone ?>">
                                            <div class="wk-slot-code"><?= htmlspecialchars((string) ($s['subject_code'] ?? '')) ?></div>
                                            <div class="wk-slot-time"><?= $timeText ?></div>
                                            <div class="wk-slot-venue"><?= htmlspecialchars((string) ($s['venue'] ?? 'TBA')) ?></div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>
            <div style="width:100%;">
                <section class="card">
                    <?php
                    $filteredSlotCount = 0;
                    foreach ($slots as $cntSlot) {
                        if (($filterStatus ?? '') !== '' && strtoupper(trim((string) ($cntSlot['status'] ?? ''))) !== strtoupper($filterStatus)) {
                            continue;
                        }
                        if (($filterSubject ?? '') !== '' && (string) ($cntSlot['subject_id'] ?? '') !== (string) $filterSubject) {
                            continue;
                        }
                        $filteredSlotCount++;
                    }
                    ?>
                    <div class="card-h" style="display:flex; align-items:center; justify-content:space-between; gap:12px;">
                        <div style="display:flex; align-items:center; gap:12px;">
                            <span aria-hidden="true" style="display:inline-flex; align-items:center; justify-content:center; width:40px; height:40px; flex:0 0 40px; border-radius:12px; background:linear-gradient(145deg,#eff6ff,#dbeafe);">
                                <svg viewBox="0 0 24 24" width="22" height="22" fill="none">
                                    <rect x="4" y="4" width="16" height="16" rx="3" stroke="url(#scheduleDoc)" stroke-width="1.8" />
                                    <path d="M8 9h8M8 13h8M8 17h5" stroke="url(#scheduleDoc)" stroke-width="1.8" stroke-linecap="round" />
                                    <defs>
                                        <linearGradient id="scheduleDoc" x1="4" y1="3" x2="20" y2="21" gradientUnits="userSpaceOnUse">
                                            <stop stop-color="#3b82f6" />
                                            <stop offset="1" stop-color="#2563eb" />
                                        </linearGradient>
                                    </defs>
                                </svg>
                            </span>
                            <div>
                                <small class="eyebrow">SLOT ADMINISTRATION</small>
                                <h2 style="margin:2px 0 0;"><strong>Existing Schedule Management</strong></h2>
                            </div>
                        </div>
                        <span style="display:inline-flex; align-items:center; padding:6px 12px; border-radius:999px; background:#f3f4f6; color:#374151; font-size:13px; font-weight:600; white-space:nowrap;">
                            <?= (int) $filteredSlotCount ?> <?= (int) $filteredSlotCount === 1 ? 'slot' : 'slots' ?>
                        </span>
                    </div>
                    <?php if (empty($slots)): ?>
                        <p>No tutoring slots scheduled yet. Use the form on the right to offer a slot.</p>
                    <?php else: ?>

                        <form method="get" action="schedule.php" id="scheduleFilterForm" style="display:grid; grid-template-columns:1fr 1fr auto; gap:16px; align-items:end; margin:14px 0 16px;">
                            <?php if (!empty($_GET['week'])): ?>
                                <input type="hidden" name="week" value="<?= htmlspecialchars((string) $_GET['week']) ?>">
                            <?php endif; ?>

                            <div>
                                <label for="filterStatus" style="display:block; font-size:13px; font-weight:600; margin-bottom:6px;">Status</label>
                                <select name="filter_status" id="filterStatus" onchange="this.form.submit()" style="width:100%; padding:10px 12px; border:1px solid #cbd5e1; border-radius:8px; background:#fff;">
                                    <option value="" <?= ($filterStatus ?? '') === '' ? 'selected' : '' ?>>All statuses</option>
                                    <option value="AVAILABLE" <?= strtoupper($filterStatus ?? '') === 'AVAILABLE' ? 'selected' : '' ?>>Available</option>
                                    <option value="BOOKED" <?= strtoupper($filterStatus ?? '') === 'BOOKED' ? 'selected' : '' ?>>Booked</option>
                                    <option value="UNAVAILABLE" <?= strtoupper($filterStatus ?? '') === 'UNAVAILABLE' ? 'selected' : '' ?>>Unavailable</option>
                                </select>
                            </div>

                            <div>
                                <label for="filterSubject" style="display:block; font-size:13px; font-weight:600; margin-bottom:6px;">Subject</label>
                                <select name="filter_subject" id="filterSubject" onchange="this.form.submit()" style="width:100%; padding:10px 12px; border:1px solid #cbd5e1; border-radius:8px; background:#fff;">
                                    <option value="" <?= ($filterSubject ?? '') === '' ? 'selected' : '' ?>>All subjects</option>
                                    <?php foreach (($subjectOptions ?? []) as $optId => $optLabel): ?>
                                        <option value="<?= htmlspecialchars((string) $optId) ?>" <?= (string) ($filterSubject ?? '') === (string) $optId ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($optLabel) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <?php
                            $resetHref = 'schedule.php' . (!empty($_GET['week']) ? '?week=' . urlencode((string) $_GET['week']) : '');
                            $hasActiveFilter = (($filterStatus ?? '') !== '' || ($filterSubject ?? '') !== '');
                            ?>
                            <a href="<?= htmlspecialchars($resetHref) ?>"
                                class="reset-filters-btn<?= $hasActiveFilter ? ' is-active' : '' ?>"
                                style="display:inline-flex; align-items:center; gap:6px; height:40px; padding:0 12px; border-radius:8px; font-size:12px; font-weight:700; letter-spacing:0.04em; text-transform:uppercase; text-decoration:none; white-space:nowrap; color:#64748b; background:transparent; border:1px solid transparent;">
                                <span aria-hidden="true">✕</span>
                                <span>RESET FILTERS</span>
                            </a>
                        </form>
                        <div class="scroll">
                            <table>
                                <table class="tutor-sched-table">
                                    <thead>
                                        <tr>
                                            <th>Subject</th>
                                            <th>Date</th>
                                            <th>START / END TIME</th>
                                            <th>Venue</th>
                                            <th>Agenda</th>
                                            <th>Status</th>
                                            <th>Action</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php
                                        $slotPerPage    = 5;
                                        $slotPage       = max(1, (int) ($_GET['slot_page'] ?? 1));
                                        $filteredSlots  = array_values(array_filter($slots ?? [], function ($slot) use ($filterStatus, $filterSubject) {
                                            if (($filterStatus ?? '') !== '' && strtoupper(trim((string) ($slot['status'] ?? ''))) !== strtoupper($filterStatus)) {
                                                return false;
                                            }
                                            if (($filterSubject ?? '') !== '' && (string) ($slot['subject_id'] ?? '') !== (string) $filterSubject) {
                                                return false;
                                            }
                                            return true;
                                        }));
                                        $slotTotalCount = count($filteredSlots);
                                        $slotTotalPages = max(1, (int) ceil($slotTotalCount / $slotPerPage));
                                        if ($slotPage > $slotTotalPages) {
                                            $slotPage = $slotTotalPages;
                                        }
                                        $pagedSlots = array_slice($filteredSlots, ($slotPage - 1) * $slotPerPage, $slotPerPage);
                                        ?>
                                        <?php foreach ($pagedSlots as $slot): ?>
                                            <?php
                                            if ($filterStatus !== '' && strtoupper(trim((string) ($slot['status'] ?? ''))) !== strtoupper($filterStatus)) {
                                                continue;
                                            }
                                            if ($filterSubject !== '' && (string) ($slot['subject_id'] ?? '') !== (string) $filterSubject) {
                                                continue;
                                            }
                                            $st = (string) ($slot['status'] ?? 'Available');
                                            $stUpper = strtoupper($st);
                                            $badge = 'ghost';
                                            if ($stUpper === 'AVAILABLE') {
                                                $badge = 'green';
                                            } elseif ($stUpper === 'BOOKED') {
                                                $badge = 'amber';
                                            } elseif ($stUpper === 'COMPLETED') {
                                                $badge = 'blue';
                                            }
                                            $subjCode = trim((string) ($slot['subject_code'] ?? ''));
                                            $subjName = trim((string) ($slot['subject_name'] ?? ''));
                                            $subjLabel = trim($subjCode . ' ' . $subjName);
                                            ?>
                                            <?php
                                            $startRaw  = trim((string) ($slot['time'] ?? ''));
                                            $startTs   = $startRaw !== '' ? strtotime($startRaw) : false;
                                            $startText = $startTs ? date('g:i A', $startTs) : ($startRaw !== '' ? substr($startRaw, 0, 5) : '-');

                                            $endRaw    = trim((string) ($slot['end_time'] ?? ''));
                                            if ($endRaw === '' && preg_match('/End:\s*([^|\)]+)/i', (string) ($slot['agenda'] ?? ''), $mEnd)) {
                                                $endRaw = trim($mEnd[1]);
                                            }
                                            $endTs     = $endRaw !== '' ? strtotime($endRaw) : false;
                                            $endText   = $endTs ? date('g:i A', $endTs) : ($endRaw !== '' ? substr($endRaw, 0, 5) : '-');

                                            $startEndDisplay = ($endText !== '-') ? ($startText . ' - ' . $endText) : $startText;
                                            ?>
                                            <?php
                                            $rawVenueText = trim((string) ($slot['venue'] ?? ''));
                                            $rawAgendaText = (string) ($slot['agenda'] ?? '');
                                            $venueDisplay = $rawVenueText !== '' ? $rawVenueText : '-';

                                            if ($venueDisplay === '-' && preg_match('/Venue:\s*([^\r\n]+)/i', $rawAgendaText, $mVenue)) {
                                                $venueDisplay = trim($mVenue[1]);
                                            }

                                            $agendaTextOnly = preg_replace('/\s*\|\s*Venue:\s*[^\)\r\n]+/i', '', $rawAgendaText);
                                            $agendaTextOnly = preg_replace('/\(?End:\s*[^|\)\r\n]+\s*\|?\s*/i', '', (string) $agendaTextOnly);
                                            $agendaTextOnly = trim((string) $agendaTextOnly, " \t\n\r\0\x0B()");
                                            ?>
                                            <tr>
                                                <td>
                                                    <?php if ($subjCode !== '' || $subjName !== ''): ?>
                                                        <b><?= htmlspecialchars($subjCode !== '' ? $subjCode : ('Subject #' . (int) $slot['slot_id'])) ?></b>
                                                        <?php if ($subjName !== ''): ?>
                                                            <div style="font-size:13px; color:#555; margin-top:2px;"><?= htmlspecialchars($subjName) ?></div>
                                                        <?php endif; ?>
                                                    <?php else: ?>
                                                        <b><?= htmlspecialchars('Subject #' . (int) $slot['slot_id']) ?></b>
                                                    <?php endif; ?>
                                                </td>
                                                <td><?= htmlspecialchars((string) ($slot['date'] ?? '')) ?></td>
                                                <td><?= htmlspecialchars((string) ($startEndDisplay ?? '-')) ?></td>
                                                <td><?= htmlspecialchars((string) ($venueDisplay ?? '-')) ?></td>
                                                <td><?= htmlspecialchars($agendaTextOnly !== '' ? $agendaTextOnly : '-') ?></td>
                                                <td>
                                                    <span class="tag <?= htmlspecialchars($badge) ?>">
                                                        <?= htmlspecialchars($st) ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <div style="display:flex; flex-direction:column; gap:6px; align-items:flex-end;">
                                                        <?php if ($stUpper === 'BOOKED'): ?>
                                                            <button
                                                                type="button"
                                                                class="btn view-booking-btn slot-action-btn"
                                                                data-subject="<?= htmlspecialchars($subjLabel !== '' ? $subjLabel : 'Subject #' . (int) $slot['slot_id']) ?>"
                                                                data-student="<?= htmlspecialchars((string) ($slot['student_name'] ?? 'Student')) ?>"
                                                                data-student-id="<?= htmlspecialchars((string) ($slot['student_code'] ?? '')) ?>"
                                                                data-date="<?= htmlspecialchars((string) ($slot['date'] ?? '')) ?>"
                                                                data-time="<?= htmlspecialchars((string) ($startEndDisplay ?? '')) ?>"
                                                                data-venue="<?= htmlspecialchars($venueDisplay !== '-' ? $venueDisplay : 'TBA') ?>"
                                                                data-tutor="<?= htmlspecialchars((string) ($tutorName ?? '')) ?>">
                                                                View Booking
                                                            </button>
                                                        <?php endif; ?>

                                                        <?php if (in_array($stUpper, ['AVAILABLE', 'UNAVAILABLE'], true)): ?>
                                                            <?php
                                                            $nextStatus = ($stUpper === 'AVAILABLE') ? 'Unavailable' : 'Available';
                                                            $toggleLabel = ($stUpper === 'AVAILABLE') ? 'Mark Unavailable' : 'Mark Available';
                                                            ?>
                                                            <form method="post" action="schedule.php" style="margin:0; width:120px;">
                                                                <input type="hidden" name="action" value="toggle_slot_status">
                                                                <input type="hidden" name="slot_id" value="<?= (int) $slot['slot_id'] ?>">
                                                                <input type="hidden" name="new_status" value="<?= htmlspecialchars($nextStatus, ENT_QUOTES, 'UTF-8') ?>">
                                                                <button type="submit" class="btn danger slot-toggle-btn">
                                                                    <?= $stUpper === 'AVAILABLE' ? 'Mark<br>Unavailable' : 'Mark<br>Available' ?>
                                                                </button>
                                                            </form>
                                                        <?php endif; ?>

                                                        <form method="post" action="schedule.php" style="display:inline;" onsubmit="return confirm('Delete this unavailable slot?');">
                                                            <input type="hidden" name="action" value="delete_slot">
                                                            <input type="hidden" name="slot_id" value="<?= (int) $slot['slot_id'] ?>">
                                                            <button type="submit" class="btn danger">Delete</button>
                                                        </form>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                        </div>
                        <?php
                        $baseQuery = array_filter([
                            'filter_status'  => $filterStatus ?? '',
                            'filter_subject' => $filterSubject ?? '',
                        ], fn($v) => $v !== '');
                        ?>
                        <div class="pager" id="slotPager" style="display:flex;justify-content:space-between;align-items:center;margin-top:14px;font-size:12px;color:#64748b;">
                            <span id="slotsPageIndicator">Page <?= $slotPage ?> of <?= $slotTotalPages ?></span>
                            <div class="page-btns" id="slotsPaginationButtons">
                                <?php for ($p = 1; $p <= $slotTotalPages; $p++): ?>
                                    <?php $url = 'schedule.php?' . http_build_query(array_merge($baseQuery, ['slot_page' => $p])); ?>
                                    <a class="page-btn<?= $p === $slotPage ? ' active' : '' ?>" href="<?= htmlspecialchars($url, ENT_QUOTES, 'UTF-8') ?>"><?= $p ?></a>
                                <?php endfor; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                </section>
            </div>

            <footer>
                &copy; 2026 PeerLearn · Universiti Malaysia Pahang Al-Sultan Abdullah (UMPSA)
            </footer>
        </main>
    </div>

    <div class="toast" role="status"></div>

    <script src="../assets/js/tutor.js" defer></script>
    <div id="bookingModal" class="bm-backdrop" aria-hidden="true">
        <div class="bm-card">
            <button type="button" id="closeBookingModalX" class="bm-close" aria-label="Close">×</button>

            <div class="bm-eyebrow">CONFIRMED SLOT BOOKING</div>
            <h3 id="bmSubject" class="bm-subject"></h3>

            <div class="bm-student-box">
                <div id="bmInitials" class="bm-initials"></div>
                <div>
                    <div class="bm-student-label">Student</div>
                    <div id="bmStudentLine" class="bm-student-line"></div>
                </div>
            </div>

            <div class="bm-grid">
                <div class="bm-info-box">
                    <div class="bm-info-label">DATE</div>
                    <div id="bmDate" class="bm-info-value"></div>
                </div>
                <div class="bm-info-box">
                    <div class="bm-info-label">TIME</div>
                    <div id="bmTime" class="bm-info-value"></div>
                </div>
                <div class="bm-info-box">
                    <div class="bm-info-label">VENUE</div>
                    <div id="bmVenue" class="bm-info-value"></div>
                </div>
                <div class="bm-info-box">
                    <div class="bm-info-label">TUTOR</div>
                    <div id="bmTutor" class="bm-info-value"></div>
                </div>
            </div>

            <button type="button" id="bmDoneBtn" class="bm-done-btn">Done</button>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const modal = document.getElementById('bookingModal');
            const closeX = document.getElementById('closeBookingModalX');
            const doneBtn = document.getElementById('bmDoneBtn');

            function getInitials(name) {
                const parts = (name || '').trim().split(/\s+/).filter(Boolean);
                if (!parts.length) return 'ST';
                return ((parts[0][0] || '') + (parts[parts.length - 1][0] || '')).toUpperCase();
            }

            document.querySelectorAll('.view-booking-btn').forEach(function(btn) {
                btn.addEventListener('click', function() {
                    const studentName = btn.dataset.student || 'Student';
                    const studentId = btn.dataset.studentId || '';
                    document.getElementById('bmSubject').textContent = btn.dataset.subject || '';
                    document.getElementById('bmInitials').textContent = getInitials(studentName);
                    document.getElementById('bmStudentLine').textContent = studentId ? (studentName + ' · ' + studentId) : studentName;
                    document.getElementById('bmDate').textContent = btn.dataset.date || '';
                    document.getElementById('bmTime').textContent = btn.dataset.time || '';
                    document.getElementById('bmVenue').textContent = btn.dataset.venue || '';
                    document.getElementById('bmTutor').textContent = btn.dataset.tutor || '';
                    modal.classList.add('is-open');
                });
            });

            function closeModal() {
                modal.classList.remove('is-open');
            }

            if (closeX) closeX.addEventListener('click', closeModal);
            if (doneBtn) doneBtn.addEventListener('click', closeModal);
            if (modal) {
                modal.addEventListener('click', function(e) {
                    if (e.target === modal) closeModal();
                });
            }
        });
    </script>
    <script src="../assets/js/darkmode.js"></script>
</body>

</html>