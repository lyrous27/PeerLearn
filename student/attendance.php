<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../config/db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit();
}

$studentId = (int) ($_SESSION['user_id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['download_material'])) {
    $materialId = (int) ($_GET['download_material'] ?? 0);
    $forceDl = isset($_GET['dl']) && $_GET['dl'] === '1';

    if ($materialId <= 0 || !($conn instanceof mysqli)) {
        http_response_code(400);
        exit('Invalid material request.');
    }

    $stmt = $conn->prepare(
        "SELECT tutor_id, student_id, source_type, file_name, stored_path, file_type
         FROM learning_materials
         WHERE material_id = ?
         LIMIT 1"
    );
    if (!$stmt) {
        http_response_code(500);
        exit('Database query failed.');
    }

    $stmt->bind_param('i', $materialId);
    $stmt->execute();
    $stmt->bind_result($tutorId, $studentIdRow, $sourceType, $fileName, $storedPath, $fileType);
    $found = $stmt->fetch();
    $stmt->close();

    if (!$found) {
        http_response_code(404);
        exit('Material not found.');
    }

    $isOwner = ((int) $studentIdRow === $studentId);
    $isTutorShare = ($sourceType === 'TUTOR_UPLOAD') || ($studentIdRow === null && $tutorId !== null);

    if (!$isOwner && !$isTutorShare) {
        http_response_code(403);
        exit('Access denied.');
    }

    $projectRoot = realpath(dirname(__DIR__));
    $relPath = ltrim((string) $storedPath, '/\\');
    $candidate = $projectRoot ? ($projectRoot . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $relPath)) : '';
    $realFile = $candidate ? realpath($candidate) : false;

    if (
        !$projectRoot ||
        !$realFile ||
        !str_starts_with(strtolower($realFile), strtolower($projectRoot . DIRECTORY_SEPARATOR)) ||
        !is_file($realFile)
    ) {
        http_response_code(404);
        exit('File not found on server.');
    }

    $ext = strtolower(pathinfo((string) $fileName, PATHINFO_EXTENSION));
    $mimeMap = [
        'pdf' => 'application/pdf',
        'doc' => 'application/msword',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'ppt' => 'application/vnd.ms-powerpoint',
        'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
    ];

    $mime = $mimeMap[$ext] ?? 'application/octet-stream';
    $safeName = preg_replace('/[^A-Za-z0-9._-]/', '_', (string) $fileName) ?: 'material';
    $disposition = ($forceDl || !in_array($ext, ['pdf', 'png', 'jpg', 'jpeg'], true)) ? 'attachment' : 'inline';

    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    header('Content-Type: ' . $mime);
    header('Content-Disposition: ' . $disposition . '; filename="' . $safeName . '"');
    header('Content-Length: ' . (string) filesize($realFile));
    header('X-Content-Type-Options: nosniff');

    readfile($realFile);
    exit;
}

// Handle AJAX Check-In / Check-Out updates
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax_action'])) {
    header('Content-Type: application/json; charset=utf-8');
    $action = strtolower(trim((string) $_POST['ajax_action']));
    $bookingId = (int) ($_POST['booking_id'] ?? 0);

    if ($bookingId <= 0 || !in_array($action, ['check_in', 'check_out'], true)) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Invalid action or booking.']);
        exit;
    }

    $isCheckIn  = ($action === 'check_in');
    $nextStatus = $isCheckIn ? 'CHECKED_IN' : 'CHECKED_OUT';

    $sql = $isCheckIn
        ? "UPDATE booking_attendance
       SET attendance_status = ?,
           checked_in_at = COALESCE(checked_in_at, NOW())
       WHERE booking_id = ? AND student_id = ?"
        : "UPDATE booking_attendance
       SET attendance_status = ?,
           checked_in_at = COALESCE(checked_in_at, NOW()),
           checked_out_at = COALESCE(checked_out_at, NOW())
       WHERE booking_id = ? AND student_id = ?";

    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => 'Database prepare failed.']);
        exit;
    }

    $stmt->bind_param('sii', $nextStatus, $bookingId, $studentId);
    $ok = $stmt->execute();
    $stmt->close();

    if (!$ok) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => 'Failed to save attendance.']);
        exit;
    }

    echo json_encode(['ok' => true, 'status' => $nextStatus]);
    exit;
}

$uploadFlash = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['student_action'] ?? '') === 'upload_material') {
    $subjectCode = trim((string) ($_POST['subject_code'] ?? ''));
    $folderName = trim((string) ($_POST['folder_name'] ?? 'My Study Notes'));
    $file = $_FILES['material_file'] ?? null;

    if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        $uploadFlash = ['ok' => false, 'msg' => 'Please choose a file before uploading.'];
    } else {
        $origName = basename((string) $file['name']);
        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        $allowed = ['pdf', 'doc', 'docx', 'ppt', 'pptx', 'png', 'jpg', 'jpeg'];

        if (!in_array($ext, $allowed, true)) {
            $uploadFlash = ['ok' => false, 'msg' => 'Unsupported file type.'];
        } else {
            $subjectId = null;
            $stmtSub = $conn->prepare("SELECT subject_id FROM subject WHERE subject_code = ? LIMIT 1");
            if ($stmtSub) {
                $foundSubId = null;
                $stmtSub->bind_param('s', $subjectCode);
                $stmtSub->execute();
                $stmtSub->bind_result($foundSubId);
                if ($stmtSub->fetch()) {
                    $subjectId = (int) $foundSubId;
                }
                $stmtSub->close();
            }

            $relDir = 'uploads/materials/student_' . $studentId;
            $absDir = dirname(__DIR__) . '/' . $relDir;
            if (!is_dir($absDir)) {
                mkdir($absDir, 0775, true);
            }

            $safeBase = preg_replace('/[^A-Za-z0-9._-]/', '_', pathinfo($origName, PATHINFO_FILENAME));
            $storedName = $safeBase . '_' . time() . '_' . bin2hex(random_bytes(3)) . '.' . $ext;
            $relPath = $relDir . '/' . $storedName;
            $absPath = $absDir . '/' . $storedName;

            if (!move_uploaded_file((string) $file['tmp_name'], $absPath)) {
                $uploadFlash = ['ok' => false, 'msg' => 'Failed to save uploaded file on server.'];
            } else {
                $title = pathinfo($origName, PATHINFO_FILENAME);
                $fileType = strtoupper($ext);
                $sizeBytes = (int) ($file['size'] ?? 0);
                $sourceType = 'STUDENT_UPLOAD';

                $stmtIns = $conn->prepare(
                    "INSERT INTO learning_materials
                        (tutor_id, student_id, subject_id, source_type, title, description, file_name, stored_path, file_type, file_size_bytes)
                     VALUES (NULL, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
                );
                if ($stmtIns) {
                    $stmtIns->bind_param(
                        'iissssssi',
                        $studentId,
                        $subjectId,
                        $sourceType,
                        $title,
                        $folderName,
                        $origName,
                        $relPath,
                        $fileType,
                        $sizeBytes
                    );
                    if ($stmtIns->execute()) {
                        header('Location: attendance.php?uploaded=1#mat');
                        exit;
                    }
                    $stmtIns->close();
                }
                $uploadFlash = ['ok' => false, 'msg' => 'Database insert failed.'];
            }
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['student_action'] ?? '') === 'delete_material') {
    $materialId = (int) ($_POST['material_id'] ?? 0);

    if ($materialId > 0 && $studentId > 0 && $conn instanceof mysqli) {
        $storedPath = '';
        $stmtSel = $conn->prepare(
            "SELECT stored_path FROM learning_materials WHERE material_id = ? AND student_id = ? LIMIT 1"
        );
        if ($stmtSel) {
            $stmtSel->bind_param('ii', $materialId, $studentId);
            $stmtSel->execute();
            $stmtSel->bind_result($storedPath);
            $found = $stmtSel->fetch();
            $stmtSel->close();

            if ($found) {
                $stmtDel = $conn->prepare(
                    "DELETE FROM learning_materials WHERE material_id = ? AND student_id = ?"
                );
                if ($stmtDel) {
                    $stmtDel->bind_param('ii', $materialId, $studentId);
                    if ($stmtDel->execute()) {
                        $relPath = ltrim((string) $storedPath, '/');
                        if ($relPath !== '' && str_starts_with($relPath, 'uploads/materials/student_' . $studentId . '/')) {
                            $absFile = dirname(__DIR__) . '/' . $relPath;
                            if (is_file($absFile)) {
                                @unlink($absFile);
                            }
                        }
                    }
                    $stmtDel->close();
                }
            }
        }
    }

    header('Location: attendance.php?deleted=1#mat');
    exit;
}

$uploadSubjects = [];
if ($conn instanceof mysqli) {
    try {
        $resSub = $conn->query(
            "SELECT subject_id, subject_code, subject_name
             FROM subject
             ORDER BY subject_code ASC, subject_name ASC"
        );
        if ($resSub) {
            while ($row = $resSub->fetch_assoc()) {
                $uploadSubjects[] = $row;
            }
            $resSub->free();
        }
    } catch (Throwable $e) {
        $uploadSubjects = [];
    }
}

$myUploadedMaterials = [];
$tutorSharedMaterials = [];

if ($conn instanceof mysqli) {
    // 1) Student's own uploaded materials from learning_materials
    if ($studentId > 0) {
        try {
            $stmtMy = $conn->prepare(
                "SELECT lm.material_id, lm.title, lm.description, lm.file_name, lm.stored_path,
                            lm.file_type, lm.created_at, sub.subject_code, sub.subject_name
                     FROM learning_materials lm
                     LEFT JOIN subject sub ON sub.subject_id = lm.subject_id
                     WHERE lm.student_id = ?
                     ORDER BY lm.created_at DESC, lm.material_id DESC"
            );
            if ($stmtMy) {
                $stmtMy->bind_param('i', $studentId);
                if ($stmtMy->execute()) {
                    $resMy = $stmtMy->get_result();
                    while ($row = $resMy->fetch_assoc()) {
                        $myUploadedMaterials[] = $row;
                    }
                }
                $stmtMy->close();
            }
        } catch (Throwable $e) {
            $myUploadedMaterials = [];
        }
    }

    // 2) Tutor-shared materials from learning_materials
    try {
        $sqlShared = "SELECT lm.material_id, lm.tutor_id, lm.title, lm.description, lm.file_name,
                             lm.stored_path, lm.file_type, lm.created_at,
                             sub.subject_code, sub.subject_name
                      FROM learning_materials lm
                      LEFT JOIN subject sub ON sub.subject_id = lm.subject_id
                      WHERE lm.source_type = 'TUTOR_UPLOAD' OR (lm.student_id IS NULL AND lm.tutor_id IS NOT NULL)
                      ORDER BY lm.created_at DESC, lm.material_id DESC";
        $resShared = $conn->query($sqlShared);
        if ($resShared) {
            while ($row = $resShared->fetch_assoc()) {
                $tutorSharedMaterials[] = $row;
            }
            $resShared->free();
        }
    } catch (Throwable $e) {
        $tutorSharedMaterials = [];
    }
}

// Active or upcoming session for My Session panel
$activeSession = null;
$activeSql = "
    SELECT ba.booking_id, ba.booking_status, ba.attendance_status,
           s.date, s.time, s.end_time, s.venue,
           sub.subject_code, sub.subject_name,
           up.full_name AS tutor_name
    FROM booking_attendance ba
    INNER JOIN subject_timeslots s ON s.slot_id = ba.slot_id
    LEFT JOIN subject sub ON sub.subject_id = s.subject_id
    LEFT JOIN user_profiles up ON up.user_id = s.tutor_id
   WHERE ba.student_id = ?
      AND (
        (s.date = CURDATE() AND COALESCE(ba.attendance_status, '') NOT IN ('CHECKED_OUT', 'VERIFIED', 'COMPLETED'))
        OR (s.date > CURDATE() AND ba.booking_status IN ('CONFIRMED', 'CANCEL_REQUESTED'))
      )
    ORDER BY
      CASE
        WHEN s.date = CURDATE()
         AND (
           (s.end_time > s.time AND CURTIME() BETWEEN s.time AND s.end_time)
           OR (s.end_time <= s.time AND (CURTIME() >= s.time OR CURTIME() <= s.end_time))
         ) THEN 0
        WHEN s.date = CURDATE() THEN 1
        WHEN s.date > CURDATE() THEN 2
        ELSE 3
      END ASC,
      s.date ASC,
      s.time ASC
    LIMIT 1
";
if ($stmt = $conn->prepare($activeSql)) {
    $stmt->bind_param('i', $studentId);
    $stmt->execute();
    $res = $stmt->get_result();
    $activeSession = ($res ? $res->fetch_assoc() : null) ?: null;
    $stmt->close();
}

$studentSemester = null;
if (!empty($studentId) && ($stmtSem = $conn->prepare("SELECT semester FROM user_profiles WHERE user_id = ? LIMIT 1"))) {
    $stmtSem->bind_param('i', $studentId);
    $stmtSem->execute();
    $resSem = $stmtSem->get_result();
    if ($rowSem = $resSem->fetch_assoc()) {
        $studentSemester = $rowSem['semester'];
    }
    $stmtSem->close();
}

// Past / history rows
$historyRows = [];
$histSql = "
    SELECT ba.booking_id, ba.attendance_status,
           ba.checked_in_at, ba.checked_out_at,
           s.date, s.time, s.end_time,
           sub.subject_code, sub.subject_name
    FROM booking_attendance ba
    INNER JOIN subject_timeslots s ON s.slot_id = ba.slot_id
    INNER JOIN subject sub ON sub.subject_id = s.subject_id
    WHERE ba.student_id = ?
    ORDER BY s.date DESC, s.time DESC
    LIMIT 20
";
if ($stmt = $conn->prepare($histSql)) {
    $stmt->bind_param('i', $studentId);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $historyRows[] = $row;
    }
    $stmt->close();
}

?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PeerLearn | Attendance &amp; Learning Materials</title>
    <link
        href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;700&family=Manrope:wght@700;800&display=swap"
        rel="stylesheet">

    <link rel="stylesheet"
        href="../assets/css/student.css?v=<?= (int) (is_file(__DIR__ . '/../assets/css/student.css') ? filemtime(__DIR__ . '/../assets/css/student.css') : 0) ?>">
  <link rel="stylesheet" href="../assets/css/dark-mode.css">
    <style>
        td form[enctype="multipart/form-data"] {
            display: flex;
            flex-direction: column;
            gap: 6px;
            margin-top: 6px;
        }

        td form[enctype="multipart/form-data"] input[type="file"] {
            padding: 5px;
            font-size: 11px;
        }

        td a+form {
            margin-left: 6px;
        }
    </style>
</head>

<body>
    <aside class="side">
        <div class="brand">
            <img src="../assets/images/logo.jpeg" alt="PeerLearn">
        </div>

        <small>STUDENT NAVIGATION</small>

        <nav>
            <a href="dashboard.php"><i>▦</i>Dashboard</a>
            <a href="tutor-profile.php"><i>♙</i>Tutor Profile</a>
            <a href="schedule.php"><i>◷</i>Available Schedule</a>
            <a href="bookings.php"><i>▤</i>My Bookings</a>
            <a href="payment.php"><i>▯</i>My Payment</a>
            <a href="attendance.php" class="active"><i>▯</i>Attendance &amp; Learning Materials</a>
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


        <a class="logout" href="../login.php">⇥ Log out</a>
    </aside>

    <div class="wrap">
        <?php require_once __DIR__ . '/../includes/student_header.php'; ?>

        <main data-initial-tab="<?= !empty($forceMatTab) ? 'mat' : '' ?>">
            <div class="title">
                <div>
                    <small class="eyebrow">STUDENT LEARNING WORKSPACE</small>
                    <h1>Attendance &amp; Learning Materials</h1>
                    <p>Manage your tutoring session attendance and access learning materials.</p>
                </div>
                <!-- For the semester database key in automatically inside the attendance.php interface !-->
                <?php
                $semNum = $studentSemester ?? ($activeSession['student_semester'] ?? null);
                $semesterChip = ($semNum !== null && $semNum !== '')
                    ? 'Semester ' . (int) $semNum . ' · 2026/2027'
                    : 'Semester · Unassigned';
                ?>
                <span class="chip"><?= htmlspecialchars($semesterChip, ENT_QUOTES, 'UTF-8') ?></span>
            </div>

            <div class="tabs2">
                <button type="button" class="btn pill on" data-tab="att">
                    <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.1"
                        stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"
                        style="vertical-align:-2px;margin-right:6px;">
                        <circle cx="12" cy="12" r="9"></circle>
                        <path d="m9 12 2 2 4-4"></path>
                    </svg>
                    Session Attendance Management
                </button>
                <button type="button" class="btn pill" data-tab="mat">
                    <svg viewBox="0 0 24 24" width="16" height="16" fill="currentColor" aria-hidden="true"
                        style="vertical-align:-2px;margin-right:6px;">
                        <path
                            d="M6 3h11a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2zm0 2v12h11V5H6zm0 14h11v-1H6v1z">
                        </path>
                    </svg>
                    Learning Materials Repository
                </button>
            </div>

            <div id="att">
                <?php
                $bookingId = (int) ($activeSession['booking_id'] ?? 0);
                $attUpper = strtoupper((string) ($activeSession['attendance_status'] ?? ''));
                $isCheckedIn = in_array($attUpper, ['CHECKED_IN', 'CHECKED_OUT', 'VERIFIED', 'PRESENT'], true);
                $isCheckedOut = in_array($attUpper, ['CHECKED_OUT', 'VERIFIED', 'PRESENT'], true);
                $isVerified = in_array($attUpper, ['VERIFIED', 'PRESENT'], true);

                $attLabel = $isCheckedOut ? 'Checked Out' : ($isCheckedIn ? 'Checked In' : 'Not Checked In');
                $attClass = $isCheckedOut ? 'tag green' : ($isCheckedIn ? 'tag blue' : 'tag');

                $dateTs = !empty($activeSession['date']) ? strtotime((string) $activeSession['date']) : false;
                $dateText = $dateTs ? date('d M Y', $dateTs) : '-';
                $dayText = $dateTs ? date('l', $dateTs) : '-';

                $startTs = !empty($activeSession['time']) ? strtotime((string) $activeSession['time']) : false;
                $endTs = !empty($activeSession['end_time']) ? strtotime((string) $activeSession['end_time']) : false;
                $endTsAdj = $endTs;
                if ($startTs && $endTs && $endTsAdj <= $startTs) {
                    $endTsAdj += 86400; // 12:00 AM next day
                }
                $timeText = ($startTs && $endTs)
                    ? date('g:i A', $startTs) . ' - ' . date('g:i A', $endTs)
                    : ($startTs ? date('g:i A', $startTs) : '-');
                $durText = ($startTs && $endTs)
                    ? (int) round(($endTsAdj - $startTs) / 60) . ' minutes'
                    : '-';

                $nowTs = time();
                $sessionDate = (string) ($activeSession['date'] ?? '');
                $startDt = ($sessionDate && $startTs) ? strtotime($sessionDate . ' ' . date('H:i:s', $startTs)) : false;
                $endDt = ($sessionDate && $endTs) ? strtotime($sessionDate . ' ' . date('H:i:s', $endTs)) : false;

                if ($startDt && $endDt && $endDt <= $startDt) {
                    $endDt += 86400;
                }

                $sessionPhase = 'none';
                $phaseBanner = 'No active class right now.';
                if ($startDt && $endDt) {
                    if ($nowTs < $startDt) {
                        $sessionPhase = 'upcoming';
                        $phaseBanner = 'Upcoming class — check-in opens closer to start time.';
                    } elseif ($nowTs <= $endDt) {
                        $sessionPhase = 'live';
                        $phaseBanner = 'Class in progress — confirm your attendance.';
                    } else {
                        $sessionPhase = 'ended';
                        $phaseBanner = 'Scheduled class time has ended.';
                    }
                }

                $inDisabled = ($bookingId <= 0 || $isCheckedIn) ? 'disabled' : '';
                $outDisabled = ($bookingId <= 0 || !$isCheckedIn || $isCheckedOut) ? 'disabled' : '';
                ?>

                <section class="card session-phase-<?= htmlspecialchars($sessionPhase, ENT_QUOTES, 'UTF-8') ?>"
                    data-session-phase="<?= htmlspecialchars($sessionPhase, ENT_QUOTES, 'UTF-8') ?>">
                    <div class="card-h">
                        <div>
                            <h2>My Session</h2>
                        </div>
                        <span class="<?= $attClass ?>"
                            id="attStatus"><?= htmlspecialchars($attLabel, ENT_QUOTES, 'UTF-8') ?></span>
                    </div>

                    <div class="phase-banner phase-<?= htmlspecialchars($sessionPhase, ENT_QUOTES, 'UTF-8') ?>">
                        <?= htmlspecialchars($phaseBanner, ENT_QUOTES, 'UTF-8') ?>
                    </div>

                    <?php if (!$activeSession): ?>
                        <div class="box">
                            <small>NO ACTIVE SESSION</small><br>
                            <b>You have no confirmed upcoming session.</b><br>
                            <small>Book a tutoring slot from Available Schedule to check in.</small>
                        </div>
                    <?php else: ?>
                        <div class="box">
                            <small>SUBJECT NAME</small><br>
                            <b><?= htmlspecialchars((string) ($activeSession['subject_name'] ?? '-'), ENT_QUOTES, 'UTF-8') ?></b><br>
                            <small><?= htmlspecialchars((string) ($activeSession['subject_code'] ?? ''), ENT_QUOTES, 'UTF-8') ?></small>
                        </div>

                        <div class="grid c4">
                            <style>
                                #att .grid.c4 {
                                    display: grid;
                                    grid-template-columns: repeat(4, minmax(0, 1fr));
                                    gap: 12px;
                                    align-items: stretch;
                                }

                                #att .grid.c4>.box {
                                    height: 100%;
                                    box-sizing: border-box;
                                }

                                #att .phase-banner {
                                    margin: 0 0 12px;
                                    padding: 8px 12px;
                                    border-radius: 8px;
                                    font-size: 13px;
                                    font-weight: 500;
                                    border: 1px solid #d0d7de;
                                    background: #f6f8fa;
                                    color: #24292f;
                                }

                                #att .phase-upcoming {
                                    background: #eff6ff;
                                    border-color: #bfdbfe;
                                    color: #1d4ed8;
                                }

                                #att .phase-live {
                                    background: #ecfdf5;
                                    border-color: #a7f3d0;
                                    color: #047857;
                                }

                                #att .phase-ended {
                                    background: #f4f4f5;
                                    border-color: #d4d4d8;
                                    color: #52525b;
                                }

                                #att .card.session-phase-live {
                                    border-color: #10b981;
                                }

                                #att .card.session-phase-ended {
                                    opacity: 0.94;
                                }

                                .repo-tab-panel {
                                    display: flex;
                                    flex-direction: column;
                                    gap: 18px;
                                }

                                .repo-card {
                                    background: #fff;
                                    border: 1px solid #e2e8f0;
                                    border-radius: 16px;
                                    padding: 20px 22px;
                                }

                                .repo-card-head {
                                    display: flex;
                                    align-items: center;
                                    justify-content: space-between;
                                    gap: 12px;
                                    margin-bottom: 16px;
                                }

                                .repo-head-left {
                                    display: flex;
                                    align-items: center;
                                    gap: 12px;
                                }

                                .repo-icon-box {
                                    width: 38px;
                                    height: 38px;
                                    border-radius: 10px;
                                    background: #eff6ff;
                                    color: #1d4ed8;
                                    display: grid;
                                    place-items: center;
                                    font-weight: 700;
                                }

                                .repo-eyebrow {
                                    display: block;
                                    font-size: 11px;
                                    letter-spacing: 0.06em;
                                    color: #64748b;
                                    font-weight: 600;
                                }

                                .repo-title {
                                    margin: 2px 0 0;
                                    font-size: 18px;
                                    color: #0f172a;
                                }

                                .repo-format-pill,
                                .repo-count-pill {
                                    font-size: 12px;
                                    color: #475569;
                                    background: #f8fafc;
                                    border: 1px solid #e2e8f0;
                                    border-radius: 999px;
                                    padding: 5px 12px;
                                    white-space: nowrap;
                                }

                                .repo-grid-2 {
                                    display: grid;
                                    grid-template-columns: repeat(2, minmax(0, 1fr));
                                    gap: 14px;
                                    margin-bottom: 14px;
                                }

                                .repo-field {
                                    display: flex;
                                    flex-direction: column;
                                    gap: 6px;
                                    font-size: 13px;
                                    font-weight: 600;
                                    color: #334155;
                                }

                                .repo-field select {
                                    height: 42px;
                                    border: 1px solid #cbd5e1;
                                    border-radius: 10px;
                                    padding: 0 12px;
                                    background: #fff;
                                    color: #0f172a;
                                }

                                .repo-dropzone {
                                    border: 1.5px dashed #cbd5e1;
                                    border-radius: 14px;
                                    background: #f8fafc;
                                    padding: 26px 18px;
                                    text-align: center;
                                    transition: border-color .15s, background .15s;
                                }

                                .repo-dropzone.is-dragover {
                                    border-color: #1d4ed8;
                                    background: #eff6ff;
                                }

                                .repo-drop-icon {
                                    font-size: 22px;
                                    color: #1d4ed8;
                                    margin-bottom: 6px;
                                }

                                .repo-drop-title {
                                    font-weight: 700;
                                    color: #0f172a;
                                }

                                .repo-drop-sub {
                                    font-size: 13px;
                                    color: #64748b;
                                    margin-top: 4px;
                                }

                                .repo-drop-actions {
                                    margin-top: 14px;
                                    display: flex;
                                    justify-content: center;
                                    gap: 10px;
                                    flex-wrap: wrap;
                                }

                                .repo-btn-secondary {
                                    border: 1px solid #cbd5e1;
                                    background: #fff;
                                    color: #0f172a;
                                    border-radius: 10px;
                                    padding: 9px 16px;
                                    font-weight: 600;
                                    cursor: pointer;
                                }

                                .repo-btn-primary {
                                    border: 0;
                                    background: #1d4ed8;
                                    color: #fff;
                                    border-radius: 10px;
                                    padding: 9px 18px;
                                    font-weight: 600;
                                    cursor: pointer;
                                }

                                .repo-table-wrap {
                                    overflow-x: auto;
                                }

                                .repo-table {
                                    width: 100%;
                                    border-collapse: collapse;
                                    font-size: 14px;
                                }

                                .repo-table th {
                                    text-align: left;
                                    font-size: 11px;
                                    letter-spacing: 0.05em;
                                    color: #64748b;
                                    padding: 10px 12px;
                                    border-bottom: 1px solid #e2e8f0;
                                }

                                .repo-table td {
                                    padding: 13px 12px;
                                    border-bottom: 1px solid #f1f5f9;
                                    color: #334155;
                                    vertical-align: middle;
                                }

                                .repo-file-chip {
                                    display: inline-block;
                                    font-size: 11px;
                                    font-weight: 700;
                                    color: #1d4ed8;
                                    background: #dbeafe;
                                    border-radius: 6px;
                                    padding: 2px 6px;
                                    margin-right: 6px;
                                }

                                .repo-col-action {
                                    text-align: right;
                                    white-space: nowrap;
                                }

                                .repo-action-btn {
                                    display: inline-flex;
                                    align-items: center;
                                    gap: 4px;
                                    padding: 6px 11px;
                                    border-radius: 8px;
                                    border: 1px solid #cbd5e1;
                                    background: #fff;
                                    color: #0f172a;
                                    font-size: 12px;
                                    font-weight: 600;
                                    text-decoration: none;
                                    cursor: pointer;
                                }

                                .repo-action-btn.danger {
                                    color: #b91c1c;
                                    border-color: #fecaca;
                                    background: #fef2f2;
                                }

                                @media (max-width: 768px) {
                                    .repo-grid-2 {
                                        grid-template-columns: 1fr;
                                    }
                                }

                                .tabs2 .btn.pill {
                                    border-radius: 999px;
                                    border: 1px solid #cbd5e1;
                                    background: #ffffff !important;
                                    color: #0f172a !important;
                                    font-weight: 600;
                                    cursor: pointer;
                                }

                                .tabs2 .btn.pill.is-active,
                                .tabs2 .btn.pill.active {
                                    background: #1d4ed8 !important;
                                    border-color: #1d4ed8 !important;
                                    color: #ffffff !important;
                                }
                            </style>
                            <div class="box">
                                <small>ASSIGNED TUTOR</small><br>
                                <b><?= htmlspecialchars((string) ($activeSession['tutor_name'] ?? 'Assigned Tutor'), ENT_QUOTES, 'UTF-8') ?></b><br>
                                <small>Peer Tutor</small>
                            </div>

                            <div class="box">
                                <small>DATE</small><br>
                                <b><?= htmlspecialchars($dateText, ENT_QUOTES, 'UTF-8') ?></b><br>
                                <small><?= htmlspecialchars($dayText, ENT_QUOTES, 'UTF-8') ?></small>
                            </div>

                            <div class="box">
                                <small>TIME & DURATION</small><br>
                                <b><?= htmlspecialchars($timeText, ENT_QUOTES, 'UTF-8') ?></b><br>
                                <small><?= htmlspecialchars($durText, ENT_QUOTES, 'UTF-8') ?></small>
                            </div>

                            <div class="box">
                                <small>VENUE</small><br>
                                <b><?= htmlspecialchars((string) ($activeSession['venue'] ?? '-'), ENT_QUOTES, 'UTF-8') ?></b><br>
                                <small>In-person session</small>
                            </div>
                        </div>
                    <?php endif; ?>

                    <!-- This for the Student Check-In, Student Check-Out and Tutor Verification !-->
                    <?php
                    $st = strtoupper((string) ($activeSession['attendance_status'] ?? 'PENDING'));

                    $activeDateRaw = (string) ($activeSession['date'] ?? $activeSession['slot_date'] ?? $activeSession['session_date'] ?? '');
                    $activeStartRaw = (string) ($activeSession['time'] ?? $activeSession['start_time'] ?? '00:00:00');
                    $activeStartTs = $activeDateRaw !== '' ? strtotime(trim("$activeDateRaw $activeStartRaw")) : false;
                    $isPastDue = $activeStartTs && (time() > ($activeStartTs + 1800)); // 30-min grace
                    $isMissedSession = in_array($st, ['ABSENT', 'MISSED'], true) || ($st === 'PENDING' && $isPastDue);

                    if ($isMissedSession) {
                        $st = 'ABSENT';
                        $step1State = '';
                        $step2State = '';
                        $step3State = '';

                        $step1Sub = 'Session missed';
                        $step2Sub = 'Unavailable';
                        $step3Sub = 'Not verified';

                        $line1Done = false;
                        $line2Done = false;

                        $inDisabled = 'disabled';
                        $outDisabled = 'disabled';
                    } else {
                        $step1State = ($st === 'CHECKED_IN' || $st === 'CHECKED_OUT' || !empty($isCheckedIn)) ? 'done' : 'active';
                        $step2State = ($st === 'CHECKED_OUT' || !empty($isCheckedOut)) ? 'done' : (($st === 'CHECKED_IN') ? 'active' : 'upcoming');
                        $step3State = (!empty($isVerified)) ? 'done' : (($st === 'CHECKED_OUT') ? 'active' : 'upcoming');

                        $step1Sub = ($step1State === 'done') ? 'Completed' : 'Waiting for check-in';
                        $step2Sub = ($step2State === 'done') ? 'Completed' : (($step2State === 'active') ? 'Ready to check out' : 'Available after session');
                        $step3Sub = ($step3State === 'done') ? 'Verified' : (($step3State === 'active') ? 'Awaiting tutor verification' : 'Pending session completion');

                        $line1Done = ($step1State === 'done');
                        $line2Done = ($step2State === 'done');

                        $inDisabled = ($step1State === 'done') ? 'disabled' : '';
                        $outDisabled = ($step1State !== 'done' || $step2State === 'done') ? 'disabled' : '';
                    }
                    ?>

                    <div class="steps att-stepper" id="attSteps" data-status="<?= htmlspecialchars($st) ?>">
                        <div class="att-step <?= $step1State ?>" data-step="1">
                            <div class="att-step-circle"><?= $step1State === 'done' ? '✓' : '1' ?></div>
                            <div class="att-step-title">Student Check-In</div>
                            <div class="att-step-sub"><?= htmlspecialchars($step1Sub) ?></div>
                        </div>

                        <div class="att-step-line <?= $line1Done ? 'done' : '' ?>"></div>

                        <div class="att-step <?= $step2State ?>" data-step="2">
                            <div class="att-step-circle"><?= $step2State === 'done' ? '✓' : '2' ?></div>
                            <div class="att-step-title">Student Check-Out</div>
                            <div class="att-step-sub"><?= htmlspecialchars($step2Sub) ?></div>
                        </div>

                        <div class="att-step-line <?= $line2Done ? 'done' : '' ?>"></div>

                        <div class="att-step <?= $step3State ?>" data-step="3">
                            <div class="att-step-circle"><?= $step3State === 'done' ? '✓' : '3' ?></div>
                            <div class="att-step-title">Tutor Verification</div>
                            <div class="att-step-sub"><?= htmlspecialchars($step3Sub) ?></div>
                        </div>
                    </div>

                    <div class="actions">
                        <button type="button" class="btn" id="in" data-booking-id="<?= $bookingId ?>" <?= $inDisabled ?>>✓ Check In</button>
                        <button type="button" class="btn ghost" id="out" data-booking-id="<?= $bookingId ?>"
                            <?= $outDisabled ?>>
                            Check Out
                        </button>
                    </div>
                </section>

                <section class="card">
                    <div class="card-h">
                        <div>
                            <small class="eyebrow">PAST SESSIONS</small>
                            <h2>Attendance History</h2>
                        </div>
                        <span class="tag blue"><?= count($historyRows) ?>
                            <?= count($historyRows) === 1 ? 'session' : 'sessions' ?></span>
                    </div>

                    <div class="scroll">
                        <table id="">
                            <thead>
                                <tr>
                                    <th>Session date</th>
                                    <th>Subject</th>
                                    <th>Check-in time</th>
                                    <th>Check-out time</th>
                                    <th>Attendance status</th>
                                </tr>
                            </thead>

                            <tbody>
                                <?php if (empty($historyRows)): ?>
                                    <tr>
                                        <td colspan="5">No attendance history yet.</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($historyRows as $row): ?>
                                        <?php
                                        $statusUpper = strtoupper(trim((string) ($row['attendance_status'] ?? 'PENDING')));
                                        $badgeClass = 'tag';
                                        $badgeText = $statusUpper !== '' ? $statusUpper : 'PENDING';

                                        $dateRaw = (string) ($row['date'] ?? $row['slot_date'] ?? $row['session_date'] ?? '');
                                        $startRaw = (string) ($row['time'] ?? $row['start_time'] ?? '00:00:00');
                                        $sessionTs = $dateRaw !== '' ? strtotime(trim("$dateRaw $startRaw")) : false;
                                        $dateTs = $dateRaw !== '' ? strtotime($dateRaw) : false;
                                        $dateText = $dateTs !== false ? date('d M Y', $dateTs) : '-';
                                        $isPastDue = $sessionTs && (time() > ($sessionTs + 1800)); // 30-min grace after start

                                        if ($statusUpper === 'CHECKED_OUT' || $statusUpper === 'VERIFIED' || $statusUpper === 'PRESENT') {
                                            $badgeClass = 'tag green';
                                            $badgeText = 'Checked Out · Verified';
                                        } elseif ($statusUpper === 'CHECKED_IN') {
                                            $badgeClass = 'tag blue';
                                            $badgeText = 'Checked In';
                                        } elseif ($statusUpper === 'ABSENT' || $statusUpper === 'MISSED' || ($statusUpper === 'PENDING' && $isPastDue)) {
                                            $badgeClass = 'tag red';
                                            $badgeText = 'Absent / Missed';
                                        } else {
                                            $badgeClass = 'tag';
                                            $badgeText = 'PENDING';
                                        }
                                        $inRaw  = (string) ($row['checked_in_at'] ?? $row['check_in_at'] ?? '');
                                        $outRaw = (string) ($row['checked_out_at'] ?? $row['check_out_at'] ?? '');

                                        $checkInText = $inRaw !== ''
                                            ? date('g:i A', strtotime($inRaw))
                                            : ((in_array($statusUpper, ['CHECKED_IN', 'CHECKED_OUT', 'VERIFIED', 'PRESENT'], true) && !empty($row['time']))
                                                ? date('g:i A', strtotime((string) $row['time']))
                                                : '-');

                                        $checkOutText = $outRaw !== ''
                                            ? date('g:i A', strtotime($outRaw))
                                            : ((in_array($statusUpper, ['CHECKED_OUT', 'VERIFIED'], true) && !empty($row['end_time']))
                                                ? date('g:i A', strtotime((string) $row['end_time']))
                                                : '-');
                                        ?>
                                        <tr>
                                            <td><?= htmlspecialchars($dateText, ENT_QUOTES, 'UTF-8') ?></td>
                                            <td>
                                                <b><?= htmlspecialchars((string) ($row['subject_code'] ?? ''), ENT_QUOTES, 'UTF-8') ?></b><br>
                                                <small><?= htmlspecialchars((string) ($row['subject_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?></small>
                                            </td>
                                            <td><?= htmlspecialchars($checkInText, ENT_QUOTES, 'UTF-8') ?></td>
                                            <td><?= htmlspecialchars($checkOutText, ENT_QUOTES, 'UTF-8') ?></td>
                                            <td><span
                                                    class="<?= htmlspecialchars($badgeClass, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($badgeText, ENT_QUOTES, 'UTF-8') ?></span>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </section>
            </div>

            <div id="mat" class="repo-tab-panel" hidden>
                <?php if (!empty($uploadFlash)): ?>
                    <div class="notice <?= !empty($uploadFlash['ok']) ? 'ok' : 'bad' ?>">
                        <?= htmlspecialchars($uploadFlash['msg'], ENT_QUOTES, 'UTF-8') ?>
                    </div>
                <?php endif; ?>
                <!-- PART 2: UPLOAD LEARNING MATERIALS -->
                <section class="repo-card">
                    <div class="repo-card-head">
                        <div class="repo-head-left">
                            <span class="repo-icon-box" aria-hidden="true">
                                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor"
                                    stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M12 16V4"></path>
                                    <path d="m7 9 5-5 5 5"></path>
                                    <path d="M4 17v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2"></path>
                                </svg>
                            </span>
                            <div>
                                <small class="repo-eyebrow">PART 2 &middot; STUDENT UPLOADS</small>
                                <h2 class="repo-title">Upload Learning Materials</h2>
                            </div>
                        </div>
                        <span class="repo-format-pill">PDF, DOCX, PPTX, PNG</span>
                    </div>

                    <form id="studentUploadForm" class="repo-upload-form" method="post" action="attendance.php"
                        enctype="multipart/form-data">
                        <input type="hidden" name="student_action" value="upload_material">

                        <div class="repo-grid-2">
                            <label class="repo-field">
                                <span>Subject Module</span>
                                <select name="subject_code" id="uploadSubject">
                                    <?php if (empty($uploadSubjects)): ?>
                                        <option value="">No subjects available</option>
                                    <?php else: ?>
                                        <?php foreach ($uploadSubjects as $sub): ?>
                                            <?php
                                            $code = (string) ($sub['subject_code'] ?? '');
                                            $name = (string) ($sub['subject_name'] ?? '');
                                            $label = trim($code . ($name !== '' ? ' · ' . $name : ''));
                                            ?>
                                            <option value="<?= htmlspecialchars($code, ENT_QUOTES, 'UTF-8') ?>">
                                                <?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?>
                                            </option>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </select>
                            </label>

                            <label class="repo-field">
                                <span>Destination Folder</span>
                                <select name="folder_name" id="uploadFolder">
                                    <option value="My Study Notes">My Study Notes</option>
                                    <option value="Practice Questions">Practice Questions</option>
                                    <option value="Session Preparation">Session Preparation</option>
                                </select>
                            </label>
                        </div>

                        <div class="repo-dropzone" id="repoDropzone">
                            <input type="file" name="material_file" id="repoFileInput"
                                accept=".pdf,.doc,.docx,.ppt,.pptx,.png" hidden>
                            <div class="repo-drop-icon" aria-hidden="true">
                                <svg viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="currentColor"
                                    stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M12 16V4"></path>
                                    <path d="m7 9 5-5 5 5"></path>
                                    <path d="M4 17v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2"></path>
                                </svg>
                            </div>
                            <div class="repo-drop-title">Drop your learning file here</div>
                            <div class="repo-drop-sub" id="repoSelectedFile">Select a study file from your device to add
                                it to your repository</div>
                            <div class="repo-drop-actions">
                                <button type="button" class="repo-btn-secondary" id="repoBrowseBtn">Browse
                                    Files</button>
                                <button type="submit" class="repo-btn-primary" id="repoUploadBtn">Upload
                                    Material</button>
                            </div>
                        </div>
                    </form>
                </section>

                <!-- PERSONAL REPOSITORY -->
                <section class="repo-card">
                    <div class="repo-card-head">
                        <div class="repo-head-left">
                            <span class="repo-icon-box" aria-hidden="true">
                                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor"
                                    stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                                    <path d="M14 2v6h6"></path>
                                </svg>
                            </span>
                            <div>
                                <small class="repo-eyebrow">PERSONAL REPOSITORY</small>
                                <h2 class="repo-title">My Uploaded Materials</h2>
                            </div>
                        </div>
                        <span class="repo-count-pill" id="myUploadsCount"><?= count($myUploadedMaterials) ?>
                            <?= count($myUploadedMaterials) === 1 ? 'file' : 'files' ?></span>
                    </div>

                    <div class="repo-table-wrap">
                        <table class="repo-table" id="myUploadsTable">
                            <thead>
                                <tr>
                                    <th>FILE NAME</th>
                                    <th>SUBJECT</th>
                                    <th>UPLOAD DATE</th>
                                    <th class="repo-col-action">ACTION</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($myUploadedMaterials)): ?>
                                    <tr>
                                        <td colspan="4" style="text-align:center;color:#64748b;">No uploaded materials in
                                            database yet.</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($myUploadedMaterials as $m): ?>
                                        <?php
                                        $mid = (int) ($m['material_id'] ?? 0);
                                        $fileName = (string) ($m['file_name'] ?? $m['title'] ?? 'file');
                                        $ext = strtoupper((string) ($m['file_type'] ?: pathinfo($fileName, PATHINFO_EXTENSION) ?: 'FILE'));
                                        $extSlug = strtolower($ext);
                                        $subjCode = (string) ($m['subject_code'] ?? ($m['folder_name'] ?? 'GENERAL'));
                                        $subjName = (string) ($m['subject_name'] ?? ($m['folder_name'] ?? 'Student Upload'));
                                        $dateStr = !empty($m['created_at']) ? date('d M Y', strtotime((string) $m['created_at'])) : '-';
                                        $searchKey = strtolower($fileName . ' ' . $subjCode . ' ' . $subjName);
                                        ?>
                                        <tr data-material-id="<?= $mid ?>"
                                            data-search="<?= htmlspecialchars($searchKey, ENT_QUOTES, 'UTF-8') ?>">
                                            <td>
                                                <div class="repo-file-cell">
                                                    <div class="dash-file-icon repo-file-icon-sm is-<?= htmlspecialchars($extSlug, ENT_QUOTES, 'UTF-8') ?>"
                                                        aria-label="<?= htmlspecialchars($ext, ENT_QUOTES, 'UTF-8') ?> file">
                                                        <span class="dash-file-paper"></span>
                                                        <span class="dash-file-type">
                                                            <?= htmlspecialchars($ext, ENT_QUOTES, 'UTF-8') ?>
                                                        </span>
                                                    </div>
                                                    <strong class="repo-file-name">
                                                        <?= htmlspecialchars($fileName, ENT_QUOTES, 'UTF-8') ?>
                                                    </strong>
                                                </div>
                                            </td>
                                            <td><strong>
                                                    <?= htmlspecialchars($subjCode, ENT_QUOTES, 'UTF-8') ?>
                                                </strong><br><small>
                                                    <?= htmlspecialchars($subjName, ENT_QUOTES, 'UTF-8') ?>
                                                </small></td>
                                            <td>
                                                <?= htmlspecialchars($dateStr, ENT_QUOTES, 'UTF-8') ?>
                                            </td>
                                            <td class="repo-col-action">
                                                <a class="repo-action-btn" href="attendance.php?download_material=<?= $mid ?>"
                                                    target="_blank" rel="noopener">View / Download</a>
                                                <form method="post" action="attendance.php" style="display:inline;"
                                                    onsubmit="return confirm('Delete this file?');">
                                                    <input type="hidden" name="student_action" value="delete_material">
                                                    <input type="hidden" name="material_id" value="<?= $mid ?>">
                                                    <button type="submit" class="repo-action-btn danger">× Delete</button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </section>

                <!-- SHARED BY TUTOR -->
                <section class="repo-card">
                    <div class="repo-card-head">
                        <div class="repo-head-left">
                            <span class="repo-icon-box" aria-hidden="true">
                                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor"
                                    stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"></path>
                                    <path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"></path>
                                </svg>
                            </span>
                            <div>
                                <small class="repo-eyebrow">SHARED BY MUHAMMAD FARIS BIN HASBULLAH</small>
                                <h2 class="repo-title">Materials Shared by Tutor</h2>
                            </div>
                        </div>
                        <span class="repo-count-pill">
                            <?= count($tutorSharedMaterials) ?> official
                            <?= count($tutorSharedMaterials) === 1 ? 'file' : 'files' ?>
                        </span>
                    </div>

                    <div class="repo-table-wrap">
                        <table class="repo-table" id="tutorSharedTable">
                            <thead>
                                <tr>
                                    <th>MATERIAL TITLE &amp; FORMAT</th>
                                    <th>COURSE / SUBJECT</th>
                                    <th>SHARED DATE</th>
                                    <th>TUTOR REMARKS / TOPIC</th>
                                    <th class="repo-col-action">ACTION</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($tutorSharedMaterials)): ?>
                                    <tr>
                                        <td colspan="5" style="text-align:center;color:#64748b;">No tutor materials shared
                                            yet.</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($tutorSharedMaterials as $t): ?>
                                        <?php
                                        $tid = (int) ($t['material_id'] ?? 0);
                                        $title = (string) ($t['title'] ?? $t['file_name'] ?? 'Material');
                                        $ext = strtoupper((string) ($t['file_type'] ?: pathinfo((string) ($t['file_name'] ?? ''), PATHINFO_EXTENSION) ?: 'FILE'));
                                        $subjCode = (string) ($t['subject_code'] ?? 'GEN');
                                        $subjName = (string) ($t['subject_name'] ?? 'Tutor Repository');
                                        $dateStr = !empty($t['created_at']) ? date('d M Y', strtotime((string) $t['created_at'])) : '-';
                                        $remarks = (string) ($t['description'] ?: ($t['file_name'] ?? 'Shared learning resource'));
                                        $href = !empty($t['stored_path']) ? '../' . ltrim((string) $t['stored_path'], '/') : '#';
                                        $searchKey = strtolower($title . ' ' . $ext . ' ' . $subjCode . ' ' . $subjName . ' ' . $remarks);
                                        ?>
                                        <tr data-search="<?= htmlspecialchars($searchKey, ENT_QUOTES, 'UTF-8') ?>">
                                            <td>
                                                <div class="repo-shared-item">
                                                    <span class="repo-doc-badge" aria-hidden="true">
                                                        <svg viewBox="0 0 24 24" width="20" height="20" fill="none"
                                                            stroke="currentColor" stroke-width="2" stroke-linecap="round"
                                                            stroke-linejoin="round">
                                                            <path
                                                                d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z">
                                                            </path>
                                                            <polyline points="14 2 14 8 20 8"></polyline>
                                                            <line x1="8" y1="13" x2="16" y2="13"></line>
                                                            <line x1="8" y1="17" x2="13" y2="17"></line>
                                                        </svg>
                                                    </span>
                                                    <div>
                                                        <strong>
                                                            <?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?>
                                                        </strong><br>
                                                        <small>
                                                            <?= htmlspecialchars($ext, ENT_QUOTES, 'UTF-8') ?>
                                                        </small>
                                                    </div>
                                                </div>
                                            </td>
                                            <td><strong>
                                                    <?= htmlspecialchars($subjCode, ENT_QUOTES, 'UTF-8') ?>
                                                </strong><br><small>
                                                    <?= htmlspecialchars($subjName, ENT_QUOTES, 'UTF-8') ?>
                                                </small></td>
                                            <td>
                                                <?= htmlspecialchars($dateStr, ENT_QUOTES, 'UTF-8') ?>
                                            </td>
                                            <td>
                                                <?= htmlspecialchars($remarks, ENT_QUOTES, 'UTF-8') ?>
                                            </td>
                                            <td class="repo-col-action"><a class="repo-action-btn"
                                                    href="<?= htmlspecialchars($href, ENT_QUOTES, 'UTF-8') ?>" target="_blank"
                                                    rel="noopener">Download</a></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </section>
            </div>

            <footer>
                &copy; 2026 PeerLearn · Universiti Malaysia Pahang Al-Sultan Abdullah (UMPSA)
            </footer>
        </main>
    </div>

    <div class="toast" role="status"></div>

    <script src="../assets/js/student.js"></script>
    <script>
        (function() {
            document.querySelectorAll('.modal-backdrop, .backdrop').forEach((el) => {
                if (!el.classList.contains('is-open')) {
                    el.style.pointerEvents = 'none';
                }
            });

            // Dropzone & Browse Files
            const dropzone = document.getElementById('repoDropzone');
            const fileInput = document.getElementById('repoFileInput');
            const browseBtn = document.getElementById('repoBrowseBtn');
            const fileLabel = document.getElementById('repoSelectedFile');

            if (browseBtn && fileInput) {
                browseBtn.addEventListener('click', () => fileInput.click());
                fileInput.addEventListener('change', () => {
                    if (fileInput.files && fileInput.files[0] && fileLabel) {
                        fileLabel.textContent = 'Selected: ' + fileInput.files[0].name;
                    }
                });
            }

            if (dropzone && fileInput) {
                ['dragenter', 'dragover'].forEach((evt) => {
                    dropzone.addEventListener(evt, (e) => {
                        e.preventDefault();
                        dropzone.classList.add('is-dragover');
                    });
                });

                ['dragleave', 'drop'].forEach((evt) => {
                    dropzone.addEventListener(evt, (e) => {
                        e.preventDefault();
                        dropzone.classList.remove('is-dragover');
                    });
                });

                dropzone.addEventListener('drop', (e) => {
                    const files = e.dataTransfer && e.dataTransfer.files;
                    if (files && files.length) {
                        fileInput.files = files;
                        if (fileLabel) {
                            fileLabel.textContent = 'Selected: ' + files[0].name;
                        }
                    }
                });
            }

            // Delete row + update count pill (only if not using real form submit)
            const myUploadsTable = document.getElementById('myUploadsTable');
            const countPill = document.getElementById('myUploadsCount');

            function syncUploadCount() {
                if (!myUploadsTable || !countPill) return;
                const rows = myUploadsTable.querySelectorAll('tbody tr').length;
                countPill.textContent = rows + (rows === 1 ? ' file' : ' files');
            }

            if (myUploadsTable) {
                myUploadsTable.addEventListener('click', (e) => {
                    const btn = e.target.closest('[data-delete-row]');
                    if (!btn) return;
                    const tr = btn.closest('tr');
                    if (tr) tr.remove();
                    syncUploadCount();
                });
            }
        })();
    </script>
    <script src="../assets/js/darkmode.js"></script>

</body>

</html>
</body>

</html>