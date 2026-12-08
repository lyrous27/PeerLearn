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

$message = '';
$error   = '';

// Ambil senarai subjek untuk dropdown filter
$subjects = [];
$subjRes = $conn->query("SELECT subject_id, subject_code, subject_name FROM SUBJECT ORDER BY subject_name ASC");
if ($subjRes) {
    while ($sRow = $subjRes->fetch_assoc()) {
        $subjects[] = $sRow;
    }
    $subjRes->free();
}

// Semak jadual ATTENDANCE jika wujud dalam database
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

// Proses tindakan Tutor Verification Actions jika jadual attendance tersedia
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $attendanceTable !== null) {
    $recordId = (int) ($_POST['record_id'] ?? 0);
    $verifyAction = (string) ($_POST['verify_action'] ?? '');

    if ($recordId > 0 && in_array($verifyAction, ['complete_session', 'flag_issue'], true)) {
        $newTutorStatus = ($verifyAction === 'complete_session') ? 'VERIFIED' : 'FLAGGED';
        $updStmt = $conn->prepare("UPDATE `$attendanceTable` SET tutor_status = ? WHERE attendance_id = ?");
        if ($updStmt) {
            $updStmt->bind_param("si", $newTutorStatus, $recordId);
            if ($updStmt->execute()) {
                $message = ($verifyAction === 'complete_session')
                    ? 'Tutor check-out & session completion recorded.'
                    : 'Attendance issue flagged for review.';
            } else {
                $error = 'Unable to update attendance verification status.';
            }
            $updStmt->close();
        }
    }
}

// Contoh data untuk interface je
$records = [
    [
        'id'             => 1,
        'student_name'   => 'Nurul Aina Binti Ahmad',
        'matric_no'      => 'CA23042',
        'faculty'        => 'Faculty of Computing',
        'initials'       => 'NA',
        'subject_id'     => 0,
        'subject_code'   => 'BOPT123',
        'subject_name'   => 'Physics',
        'session_date'   => '2026-10-24',
        'date_label'     => '24 Oct 2026',
        'time_label'     => '10:00 AM - 11:00 AM',
        'venue'          => 'UMPSA Library',
        'check_in'       => '9:54 AM',
        'check_out'      => '-',
        'status'         => 'Checked In',
        'tutor_status'   => 'Pending review',
        'tutor_verified' => false,
        'created_note'   => '20 Oct 2026 · Approved via booking system',
        'checkin_note'   => '9:54 AM · QR verified',
        'checkout_note'  => 'Awaiting student check-out',
        'confirm_note'   => 'Awaiting confirmation by ' . $fullName,
    ],
    [
        'id'             => 2,
        'student_name'   => 'Siti Sarah',
        'matric_no'      => 'CB23019',
        'faculty'        => 'Faculty of Computing',
        'initials'       => 'SS',
        'subject_id'     => 0,
        'subject_code'   => 'BUM1113',
        'subject_name'   => 'Elementary Mathematics',
        'session_date'   => '2026-10-23',
        'date_label'     => '23 Oct 2026',
        'time_label'     => '10:00 AM - 11:00 AM',
        'venue'          => 'FK Block B · Room 2.4',
        'check_in'       => '9:56 AM',
        'check_out'      => '-',
        'status'         => 'Checked In',
        'tutor_status'   => 'Pending review',
        'tutor_verified' => false,
        'created_note'   => '19 Oct 2026 · Approved via booking system',
        'checkin_note'   => '9:56 AM · QR verified',
        'checkout_note'  => 'Awaiting student check-out',
        'confirm_note'   => 'Awaiting confirmation by ' . $fullName,
    ],
    [
        'id'             => 3,
        'student_name'   => 'Nur Izzati',
        'matric_no'      => 'CD23088',
        'faculty'        => 'Faculty of Industrial Sciences and Technology',
        'initials'       => 'NI',
        'subject_id'     => 0,
        'subject_code'   => 'BUM1223',
        'subject_name'   => 'Basic Mathematics',
        'session_date'   => '2026-10-22',
        'date_label'     => '22 Oct 2026',
        'time_label'     => '4:00 PM - 5:00 PM',
        'venue'          => 'UMPSA Library',
        'check_in'       => '3:56 PM',
        'check_out'      => '5:02 PM',
        'status'         => 'Checked Out',
        'tutor_status'   => 'Verified',
        'tutor_verified' => true,
        'created_note'   => '18 Oct 2026 · Approved via booking system',
        'checkin_note'   => '3:56 PM · QR verified',
        'checkout_note'  => '5:02 PM · Session completed',
        'confirm_note'   => 'Verified by ' . $fullName,
    ],
    [
        'id'             => 4,
        'student_name'   => 'Hafiz Rahman',
        'matric_no'      => 'CE23051',
        'faculty'        => 'Faculty of Computing',
        'initials'       => 'HR',
        'subject_id'     => 0,
        'subject_code'   => 'BUM1113',
        'subject_name'   => 'Elementary Mathematics',
        'session_date'   => '2026-10-22',
        'date_label'     => '22 Oct 2026',
        'time_label'     => '4:00 PM - 5:00 PM',
        'venue'          => 'FK Block A · Room 1.2',
        'check_in'       => '4:03 PM',
        'check_out'      => '-',
        'status'         => 'Incomplete',
        'tutor_status'   => 'Pending review',
        'tutor_verified' => false,
        'created_note'   => '18 Oct 2026 · Approved via booking system',
        'checkin_note'   => '4:03 PM · QR verified',
        'checkout_note'  => 'Missing check-out timestamp',
        'confirm_note'   => 'Awaiting confirmation by ' . $fullName,
    ],
    [
        'id'             => 5,
        'student_name'   => 'Aina Sofea',
        'matric_no'      => 'CA23104',
        'faculty'        => 'Faculty of Computing',
        'initials'       => 'AS',
        'subject_id'     => 0,
        'subject_code'   => 'BOPT123',
        'subject_name'   => 'Physics',
        'session_date'   => '2026-10-21',
        'date_label'     => '21 Oct 2026',
        'time_label'     => '2:00 PM - 3:00 PM',
        'venue'          => 'UMPSA Library',
        'check_in'       => '-',
        'check_out'      => '-',
        'status'         => 'Incomplete',
        'tutor_status'   => 'Pending review',
        'tutor_verified' => false,
        'created_note'   => '17 Oct 2026 · Approved via booking system',
        'checkin_note'   => 'No check-in recorded',
        'checkout_note'  => 'No check-out recorded',
        'confirm_note'   => 'Awaiting confirmation by ' . $fullName,
    ],
    [
        'id'             => 6,
        'student_name'   => 'Amir Hakim',
        'matric_no'      => 'CB23044',
        'faculty'        => 'Faculty of Computing',
        'initials'       => 'AH',
        'subject_id'     => 0,
        'subject_code'   => 'BUM1223',
        'subject_name'   => 'Basic Mathematics',
        'session_date'   => '2026-10-19',
        'date_label'     => '19 Oct 2026',
        'time_label'     => '5:00 PM - 6:00 PM',
        'venue'          => 'UMPSA Library',
        'check_in'       => '4:59 PM',
        'check_out'      => '6:04 PM',
        'status'         => 'Checked Out',
        'tutor_status'   => 'Verified',
        'tutor_verified' => true,
        'created_note'   => '19 Oct 2026 · PeerLearn booking system',
        'checkin_note'   => '4:59 PM · QR verified',
        'checkout_note'  => '6:04 PM · Session completed',
        'confirm_note'   => 'Verified by ' . $fullName,
    ],
    [
        'id'             => 7,
        'student_name'   => 'Farah Nabila',
        'matric_no'      => 'CA23118',
        'faculty'        => 'Faculty of Computing',
        'initials'       => 'FN',
        'subject_id'     => 0,
        'subject_code'   => 'BOPT123',
        'subject_name'   => 'Physics',
        'session_date'   => '2026-10-19',
        'date_label'     => '19 Oct 2026',
        'time_label'     => '2:00 PM - 3:00 PM',
        'venue'          => 'FK Block B · Room 2.1',
        'check_in'       => '1:55 PM',
        'check_out'      => '3:00 PM',
        'status'         => 'Checked Out',
        'tutor_status'   => 'Verified',
        'tutor_verified' => true,
        'created_note'   => '15 Oct 2026 · Approved via booking system',
        'checkin_note'   => '1:55 PM · QR verified',
        'checkout_note'  => '3:00 PM · Session completed',
        'confirm_note'   => 'Verified by ' . $fullName,
    ],
    [
        'id'             => 8,
        'student_name'   => 'Luqman Zaki',
        'matric_no'      => 'CD23045',
        'faculty'        => 'Faculty of Industrial Sciences and Technology',
        'initials'       => 'LZ',
        'subject_id'     => 0,
        'subject_code'   => 'BUM1223',
        'subject_name'   => 'Basic Mathematics',
        'session_date'   => '2026-10-18',
        'date_label'     => '18 Oct 2026',
        'time_label'     => '4:00 PM - 5:00 PM',
        'venue'          => 'UMPSA Library',
        'check_in'       => '3:59 PM',
        'check_out'      => '5:00 PM',
        'status'         => 'Checked Out',
        'tutor_status'   => 'Verified',
        'tutor_verified' => true,
        'created_note'   => '14 Oct 2026 · Approved via booking system',
        'checkin_note'   => '3:59 PM · QR verified',
        'checkout_note'  => '5:00 PM · Session completed',
        'confirm_note'   => 'Verified by ' . $fullName,
    ],
    [
        'id'             => 9,
        'student_name'   => 'Wan Syafiqah',
        'matric_no'      => 'CB23092',
        'faculty'        => 'Faculty of Computing',
        'initials'       => 'WS',
        'subject_id'     => 0,
        'subject_code'   => 'BUM1113',
        'subject_name'   => 'Elementary Mathematics',
        'session_date'   => '2026-10-17',
        'date_label'     => '17 Oct 2026',
        'time_label'     => '10:00 AM - 11:00 AM',
        'venue'          => 'FK Block A · Room 1.5',
        'check_in'       => '9:52 AM',
        'check_out'      => '11:03 AM',
        'status'         => 'Checked Out',
        'tutor_status'   => 'Verified',
        'tutor_verified' => true,
        'created_note'   => '13 Oct 2026 · Approved via booking system',
        'checkin_note'   => '9:52 AM · QR verified',
        'checkout_note'  => '11:03 AM · Session completed',
        'confirm_note'   => 'Verified by ' . $fullName,
    ],
    [
        'id'             => 10,
        'student_name'   => 'Amirul Irfan',
        'matric_no'      => 'CA23130',
        'faculty'        => 'Faculty of Computing',
        'initials'       => 'AI',
        'subject_id'     => 0,
        'subject_code'   => 'BOPT123',
        'subject_name'   => 'Physics',
        'session_date'   => '2026-10-16',
        'date_label'     => '16 Oct 2026',
        'time_label'     => '2:00 PM - 3:00 PM',
        'venue'          => 'UMPSA Library',
        'check_in'       => '1:58 PM',
        'check_out'      => '3:02 PM',
        'status'         => 'Checked Out',
        'tutor_status'   => 'Verified',
        'tutor_verified' => true,
        'created_note'   => '12 Oct 2026 · Approved via booking system',
        'checkin_note'   => '1:58 PM · QR verified',
        'checkout_note'  => '3:02 PM · Session completed',
        'confirm_note'   => 'Verified by ' . $fullName,
    ],
    [
        'id'             => 11,
        'student_name'   => 'Nadia Batrisyia',
        'matric_no'      => 'CD23061',
        'faculty'        => 'Faculty of Industrial Sciences and Technology',
        'initials'       => 'NB',
        'subject_id'     => 0,
        'subject_code'   => 'BUM1223',
        'subject_name'   => 'Basic Mathematics',
        'session_date'   => '2026-10-15',
        'date_label'     => '15 Oct 2026',
        'time_label'     => '4:00 PM - 5:00 PM',
        'venue'          => 'UMPSA Library',
        'check_in'       => '4:01 PM',
        'check_out'      => '5:00 PM',
        'status'         => 'Checked Out',
        'tutor_status'   => 'Verified',
        'tutor_verified' => true,
        'created_note'   => '11 Oct 2026 · Approved via booking system',
        'checkin_note'   => '4:01 PM · QR verified',
        'checkout_note'  => '5:00 PM · Session completed',
        'confirm_note'   => 'Verified by ' . $fullName,
    ],
    [
        'id'             => 12,
        'student_name'   => 'Zulhilmi Azman',
        'matric_no'      => 'CB23033',
        'faculty'        => 'Faculty of Computing',
        'initials'       => 'ZA',
        'subject_id'     => 0,
        'subject_code'   => 'BUM1113',
        'subject_name'   => 'Elementary Mathematics',
        'session_date'   => '2026-10-14',
        'date_label'     => '14 Oct 2026',
        'time_label'     => '10:00 AM - 11:00 AM',
        'venue'          => 'FK Block B · Room 2.4',
        'check_in'       => '9:55 AM',
        'check_out'      => '11:00 AM',
        'status'         => 'Checked Out',
        'tutor_status'   => 'Verified',
        'tutor_verified' => true,
        'created_note'   => '10 Oct 2026 · Approved via booking system',
        'checkin_note'   => '9:55 AM · QR verified',
        'checkout_note'  => '11:00 AM · Session completed',
        'confirm_note'   => 'Verified by ' . $fullName,
    ],
    [
        'id'             => 13,
        'student_name'   => 'Puteri Balqis',
        'matric_no'      => 'CA23084',
        'faculty'        => 'Faculty of Computing',
        'initials'       => 'PB',
        'subject_id'     => 0,
        'subject_code'   => 'BOPT123',
        'subject_name'   => 'Physics',
        'session_date'   => '2026-10-13',
        'date_label'     => '13 Oct 2026',
        'time_label'     => '2:00 PM - 3:00 PM',
        'venue'          => 'UMPSA Library',
        'check_in'       => '1:57 PM',
        'check_out'      => '3:00 PM',
        'status'         => 'Checked Out',
        'tutor_status'   => 'Verified',
        'tutor_verified' => true,
        'created_note'   => '09 Oct 2026 · Approved via booking system',
        'checkin_note'   => '1:57 PM · QR verified',
        'checkout_note'  => '3:00 PM · Session completed',
        'confirm_note'   => 'Verified by ' . $fullName,
    ],
    [
        'id'             => 14,
        'student_name'   => 'Iskandar Zulkarnain',
        'matric_no'      => 'CD23019',
        'faculty'        => 'Faculty of Industrial Sciences and Technology',
        'initials'       => 'IZ',
        'subject_id'     => 0,
        'subject_code'   => 'BUM1223',
        'subject_name'   => 'Basic Mathematics',
        'session_date'   => '2026-10-12',
        'date_label'     => '12 Oct 2026',
        'time_label'     => '4:00 PM - 5:00 PM',
        'venue'          => 'UMPSA Library',
        'check_in'       => '3:57 PM',
        'check_out'      => '5:01 PM',
        'status'         => 'Checked Out',
        'tutor_status'   => 'Verified',
        'tutor_verified' => true,
        'created_note'   => '08 Oct 2026 · Approved via booking system',
        'checkin_note'   => '3:57 PM · QR verified',
        'checkout_note'  => '5:01 PM · Session completed',
        'confirm_note'   => 'Verified by ' . $fullName,
    ],
    [
        'id'             => 15,
        'student_name'   => 'Maisarah Aqilah',
        'matric_no'      => 'CB23058',
        'faculty'        => 'Faculty of Computing',
        'initials'       => 'MA',
        'subject_id'     => 0,
        'subject_code'   => 'BUM1113',
        'subject_name'   => 'Elementary Mathematics',
        'session_date'   => '2026-10-11',
        'date_label'     => '11 Oct 2026',
        'time_label'     => '10:00 AM - 11:00 AM',
        'venue'          => 'FK Block A · Room 1.2',
        'check_in'       => '9:54 AM',
        'check_out'      => '11:00 AM',
        'status'         => 'Checked Out',
        'tutor_status'   => 'Verified',
        'tutor_verified' => true,
        'created_note'   => '07 Oct 2026 · Approved via booking system',
        'checkin_note'   => '9:54 AM · QR verified',
        'checkout_note'  => '11:00 AM · Session completed',
        'confirm_note'   => 'Verified by ' . $fullName,
    ],
    [
        'id'             => 16,
        'student_name'   => 'Syakir Danial',
        'matric_no'      => 'CA23142',
        'faculty'        => 'Faculty of Computing',
        'initials'       => 'SD',
        'subject_id'     => 0,
        'subject_code'   => 'BOPT123',
        'subject_name'   => 'Physics',
        'session_date'   => '2026-10-10',
        'date_label'     => '10 Oct 2026',
        'time_label'     => '2:00 PM - 3:00 PM',
        'venue'          => 'UMPSA Library',
        'check_in'       => '1:56 PM',
        'check_out'      => '3:00 PM',
        'status'         => 'Checked Out',
        'tutor_status'   => 'Verified',
        'tutor_verified' => true,
        'created_note'   => '06 Oct 2026 · Approved via booking system',
        'checkin_note'   => '1:56 PM · QR verified',
        'checkout_note'  => '3:00 PM · Session completed',
        'confirm_note'   => 'Verified by ' . $fullName,
    ],
];

$selectedId = isset($_GET['id']) ? (int) $_GET['id'] : (int) ($records[0]['id'] ?? 1);
$selectedRecord = $records[0];
foreach ($records as $rec) {
    if ((int) $rec['id'] === $selectedId) {
        $selectedRecord = $rec;
        break;
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PeerLearn | Attendance Management</title>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;700&family=Manrope:wght@700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/student.css">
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
            color: #92400e;
        }

        .pill-out {
            background: #dcfce7;
            color: #166534;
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
    </style>
</head>

<body>
    <aside class="side">
        <div class="brand">
            <img src="../assets/images/logo.jpeg" alt="PeerLearn">
        </div>

        <small>TUTOR NAVIGATION</small>

        <nav>
            <a href="dashboard.php" class=""><i>▦</i>Dashboard</a>
            <a href="profile.php" class=""><i>☺</i>Manage Tutor Profile</a>
            <a href="schedule.php" class=""><i>◷</i>Manage Schedule</a>
            <a href="bookings.php" class=""><i>▤</i>Manage Bookings</a>
            <a href="attendance.php" class="active"><i>✓</i>Attendance Management</a>
            <a href="materials.php" class=""><i>📄</i>Learning Materials</a>
        </nav>

        <div class="help-box">
            <b>Need help?</b><br>
            Visit tutor support
        </div>

        <a class="logout" href="../logout.php">⇥ Log out</a>
    </aside>

    <div class="wrap">
        <header class="top">
            <button class="menu" type="button" aria-label="Menu">☰</button>

            <input type="search" id="tutorSearch" placeholder="Search students, bookings, or tutoring sessions...">

            <div class="me">
                <span class="av"><?= htmlspecialchars($initials) ?></span>
                <div>
                    <b><?= htmlspecialchars($fullName) ?></b><br>
                    <small>ID: <?= htmlspecialchars($matricNo) ?> · UMPSA Peer Tutor · Active</small>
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
                    <button type="button" class="btn ghost" onclick="window.print();">Export Attendance Log</button>
                    <button type="button" class="btn" id="openQrModalBtn">Generate QR Code</button>
                </div>
            </div>

            <!-- 4 Kad Ringkasan -->
            <section class="att-kpi-grid">
                <div class="att-kpi">
                    <div>
                        <small class="k-title">Total Sessions</small>
                        <div class="k-num">16</div>
                        <small class="k-sub">Semester attendance records</small>
                    </div>
                    <div class="k-ico">▤</div>
                </div>

                <div class="att-kpi">
                    <div>
                        <small class="k-title">Students Checked in</small>
                        <div class="k-num">02</div>
                        <small class="k-sub">2 Active</small>
                    </div>
                    <div class="k-ico">◷</div>
                </div>

                <div class="att-kpi">
                    <div>
                        <small class="k-title">Students Checked Out</small>
                        <div class="k-num">12</div>
                        <small class="k-sub">12 Completed</small>
                    </div>
                    <div class="k-ico">✓</div>
                </div>

                <div class="att-kpi">
                    <div>
                        <small class="k-title">Incomplete Attendance</small>
                        <div class="k-num">02</div>
                        <small class="k-sub">2 Missing log</small>
                    </div>
                    <div class="k-ico">!</div>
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
                                <option value="<?= htmlspecialchars((string) ($subj['subject_code'] ?? '')) ?>">
                                    <?= htmlspecialchars(trim(($subj['subject_code'] ?? '') . ' ' . ($subj['subject_name'] ?? ''))) ?>
                                </option>
                            <?php endforeach; ?>
                            <option value="BOPT123">BOPT123 Physics</option>
                            <option value="BUM1113">BUM1113 Elementary Mathematics</option>
                            <option value="BUM1223">BUM1223 Basic Mathematics</option>
                        </select>
                    </label>

                    <label>
                        Session Date
                        <input type="date" name="date" id="filterDate">
                    </label>

                    <label>
                        Attendance Status
                        <select name="status" id="filterStatus">
                            <option value="">All statuses</option>
                            <option value="Checked In">Checked In</option>
                            <option value="Checked Out">Checked Out</option>
                            <option value="Incomplete">Incomplete</option>
                        </select>
                    </label>

                    <label>
                        Student Search
                        <input type="text" name="q" id="filterStudent" placeholder="Name or matric number...">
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
                                    $stClass = 'pill-in';
                                    if ($st === 'Checked Out') {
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
                                    <tr data-id="<?= (int) $rec['id'] ?>"
                                        data-search="<?= htmlspecialchars($searchBlob) ?>"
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
                                                    <span class="pill-status <?= htmlspecialchars($stClass) ?>"><?= htmlspecialchars($st) ?></span>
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
                                        <td><?= htmlspecialchars($rec['check_in']) ?></td>
                                        <td><?= htmlspecialchars($rec['check_out']) ?></td>
                                        <td>
                                            <small><?= htmlspecialchars($rec['tutor_status']) ?></small>
                                        </td>
                                        <td>
                                            <button type="button"
                                                    class="btn ghost view-details-btn"
                                                    data-id="<?= (int) $rec['id'] ?>">
                                                View Details
                                            </button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <div style="display:flex;justify-content:space-between;align-items:center;margin-top:14px;font-size:12px;color:#64748b;">
                        <span id="showingRangeText">Showing 1–5 of <?= count($records) ?></span>
                        <div class="page-btns" id="paginationButtons">
                            <button type="button" class="page-btn active" data-page="1">1</button>
                            <button type="button" class="page-btn" data-page="2">2</button>
                            <button type="button" class="page-btn" data-page="3">3</button>
                            <button type="button" class="page-btn" data-page="4">4</button>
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
                        $selStatus = (string) $selectedRecord['status'];
                        $selStatusClass = 'pill-in';
                        if ($selStatus === 'Checked Out') {
                            $selStatusClass = 'pill-out';
                        } elseif ($selStatus === 'Incomplete') {
                            $selStatusClass = 'pill-inc';
                        }
                        ?>
                        <span class="pill-status <?= htmlspecialchars($selStatusClass) ?>" id="panelStatusBadge">
                            <?= htmlspecialchars($selStatus) ?>
                        </span>
                    </div>

                    <div class="inspect-student">
                        <div class="student-cell">
                            <span class="mini-av" id="panelInitials"><?= htmlspecialchars($selectedRecord['initials']) ?></span>
                            <div>
                                <small style="display:block;color:#64748b;">Student &amp; Session Profile</small>
                                <b id="panelStudentName"><?= htmlspecialchars($selectedRecord['student_name']) ?></b><br>
                                <small id="panelStudentMeta"><?= htmlspecialchars($selectedRecord['matric_no'] . ' · ' . $selectedRecord['faculty']) ?></small>
                            </div>
                        </div>
                        <span class="qr-pill">✓ QR verified</span>
                    </div>

                    <div class="inspect-rows">
                        <div class="inspect-row">
                            <small>Subject</small>
                            <span id="panelSubject"><?= htmlspecialchars($selectedRecord['subject_code'] . ' · ' . $selectedRecord['subject_name']) ?></span>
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
                    <ul class="audit-list">
                        <li>
                            <span class="audit-dot">✓</span>
                            <div>
                                <b>Session record created</b>
                                <small id="panelCreatedNote"><?= htmlspecialchars($selectedRecord['created_note']) ?></small>
                            </div>
                        </li>
                        <li>
                            <span class="audit-dot">✓</span>
                            <div>
                                <b>Student QR check-in</b>
                                <small id="panelCheckinNote"><?= htmlspecialchars($selectedRecord['checkin_note']) ?></small>
                            </div>
                        </li>
                        <li>
                            <span class="audit-dot">✓</span>
                            <div>
                                <b>Student check-out</b>
                                <small id="panelCheckoutNote"><?= htmlspecialchars($selectedRecord['checkout_note']) ?></small>
                            </div>
                        </li>
                        <li>
                            <span class="audit-dot">✓</span>
                            <div>
                                <b>Tutor attendance confirmation</b>
                                <small id="panelConfirmNote"><?= htmlspecialchars($selectedRecord['confirm_note']) ?></small>
                            </div>
                        </li>
                    </ul>

                    <div class="policy-box">
                        <b>Attendance Verification Policy</b><br>
                        Tutor completion actions confirm both student attendance timestamps and the academic session record under UMPSA PeerLearn regulations.
                    </div>

                    <small class="eyebrow">TUTOR VERIFICATION ACTIONS</small>
                    <form method="post" action="attendance.php" class="verify-stack" style="margin-top:8px;">
                        <input type="hidden" name="record_id" id="panelRecordId" value="<?= (int) $selectedRecord['id'] ?>">
                        <button type="submit"
                                name="verify_action"
                                value="complete_session"
                                id="panelCompleteBtn"
                                class="btn wide btn-complete-soft <?= !empty($selectedRecord['tutor_verified']) ? '' : 'is-active' ?>">
                            <?= !empty($selectedRecord['tutor_verified']) ? '◷ Session Completed' : '✓ Tutor Check Out / Complete Session' ?>
                        </button>
                        <button type="submit"
                                name="verify_action"
                                value="flag_issue"
                                class="btn btn-outline-danger wide">
                            ⚑ Flag Attendance Issue
                        </button>
                    </form>
                    <small style="display:block;text-align:center;margin-top:8px;color:#64748b;">
                        Verification actions are recorded under <?= htmlspecialchars($fullName) ?>.
                    </small>
                </aside>
            </div>

            <footer>
                &copy; 2026 PeerLearn · Universiti Malaysia Pahang Al-Sultan Abdullah (UMPSA)
            </footer>
        </main>
    </div>

    <div class="toast" role="status"></div>

    <script src="../assets/js/tutor.js" defer></script>
    <script>
        (function () {
            const recordsData = <?= json_encode($records, JSON_UNESCAPED_UNICODE) ?>;
            const recordsById = {};
            recordsData.forEach((item) => {
                recordsById[Number(item.id)] = item;
            });

            const form = document.getElementById('attendanceFilterForm');
            const subjEl = document.getElementById('filterSubject');
            const dateEl = document.getElementById('filterDate');
            const statEl = document.getElementById('filterStatus');
            const studEl = document.getElementById('filterStudent');
            const resetBtn = document.getElementById('resetFilterBtn');
            const rows = Array.from(document.querySelectorAll('#attendanceTable tbody tr'));
            const pageBtns = Array.from(document.querySelectorAll('#paginationButtons .page-btn'));
            const rangeText = document.getElementById('showingRangeText');
            const viewDetailBtns = Array.from(document.querySelectorAll('.view-details-btn'));

            const perPage = 5;
            let currentPage = 1;
            let activeRecordId = Number(document.getElementById('panelRecordId')?.value || 1);

            function selectSession(id) {
                const rec = recordsById[Number(id)];
                if (!rec) return;
                activeRecordId = Number(rec.id);

                rows.forEach((tr) => {
                    tr.classList.toggle('row-selected', Number(tr.dataset.id) === activeRecordId);
                });

                const badgeEl = document.getElementById('panelStatusBadge');
                if (badgeEl) {
                    badgeEl.textContent = rec.status;
                    badgeEl.className = 'pill-status ' + (
                        rec.status === 'Checked Out' ? 'pill-out' :
                        rec.status === 'Incomplete' ? 'pill-inc' : 'pill-in'
                    );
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
            }

            viewDetailBtns.forEach((btn) => {
                btn.addEventListener('click', function () {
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

                const startIdx = (currentPage - 1) * perPage;
                const endIdx = startIdx + perPage;

                rows.forEach((tr) => {
                    tr.style.display = 'none';
                });

                matchingRows.forEach((tr, idx) => {
                    if (idx >= startIdx && idx < endIdx) {
                        tr.style.display = '';
                    }
                });

                pageBtns.forEach((btn) => {
                    const p = parseInt(btn.dataset.page || '1', 10);
                    btn.classList.toggle('active', p === currentPage);
                });

                if (rangeText) {
                    if (totalMatched === 0) {
                        rangeText.textContent = 'Showing 0 of 0';
                    } else {
                        const fromNum = startIdx + 1;
                        const toNum = Math.min(endIdx, totalMatched);
                        rangeText.textContent = `Showing ${fromNum}–${toNum} of ${totalMatched}`;
                    }
                }
            }

            pageBtns.forEach((btn) => {
                btn.addEventListener('click', function () {
                    currentPage = parseInt(this.dataset.page || '1', 10) || 1;
                    renderTable();
                });
            });

            if (form) {
                form.addEventListener('submit', function (e) {
                    e.preventDefault();
                    currentPage = 1;
                    renderTable();
                });
            }
            if (resetBtn) {
                resetBtn.addEventListener('click', function () {
                    currentPage = 1;
                    setTimeout(renderTable, 0);
                });
            }
            if (studEl) {
                studEl.addEventListener('input', function () {
                    currentPage = 1;
                    renderTable();
                });
            }

            renderTable();
            selectSession(activeRecordId);
        })();
    </script>
</body>

</html>