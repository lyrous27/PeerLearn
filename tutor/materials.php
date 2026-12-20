<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/slot_functions.php';
peerlearn_session_start();

$tutorId = (int) current_user_id();
if ($tutorId <= 0) {
    header('Location: ../login.php');
    exit;
}
if ($conn instanceof mysqli) {
    $roleStmt = $conn->prepare('SELECT role FROM user_profiles WHERE user_id = ? LIMIT 1');
    if ($roleStmt) {
        $roleStmt->bind_param('i', $tutorId);
        $roleStmt->execute();
        $roleRes = $roleStmt->get_result();
        $me = $roleRes ? $roleRes->fetch_assoc() : null;
        $roleStmt->close();

        if (!$me || strtoupper(trim((string) ($me['role'] ?? ''))) !== 'TUTOR') {
            header('Location: ../login.php');
            exit;
        }
    }
}

$flashNotice = '';
$flashError  = '';

$action     = '';
$uploadDir  = __DIR__ . '/../uploads/materials';
$allowedExt = ['pdf', 'docx', 'pptx', 'png'];
$maxBytes   = 10 * 1024 * 1024; // 10 MB

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['material_action'])) {
    $action     = (string) $_POST['material_action'];
    $materialId = (int) ($_POST['material_id'] ?? 0);
    $uploadDir  = __DIR__ . '/../uploads/materials';
    $allowedExt = ['pdf', 'docx', 'pptx', 'png'];
    $maxBytes   = 10 * 1024 * 1024; // 10 MB

    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0775, true);
    }

    if ($action === 'save_material' && $materialId > 0) {
        $title       = trim((string) ($_POST['title'] ?? ''));
        $subjectId   = (int) ($_POST['subject_id'] ?? $_POST['subject_code'] ?? 0);
        $description = trim((string) ($_POST['description'] ?? ''));
        $removeFile  = (($_POST['remove_file'] ?? '0') === '1');
        $tutorId     = (int) ($tutorId ?? ($_SESSION['tutor_id'] ?? $_SESSION['user_id'] ?? 0));

        if ($title === '' || $subjectId <= 0 || $tutorId <= 0) {
            header('Location: materials.php?error=missing_fields&selected=' . $materialId);
            exit;
        }

        if ($removeFile) {
            $stmt = $conn->prepare(
                'UPDATE learning_materials
             SET title = ?, subject_id = ?, description = ?,
                 file_name = NULL, file_type = NULL,
                 updated_at = NOW()
             WHERE material_id = ? AND tutor_id = ?'
            );
            if (!$stmt) {
                header('Location: materials.php?error=db_prepare&selected=' . $materialId);
                exit;
            }
            $stmt->bind_param('sisii', $title, $subjectId, $description, $materialId, $tutorId);
        } else {
            $stmt = $conn->prepare(
                'UPDATE learning_materials
             SET title = ?, subject_id = ?, description = ?, updated_at = NOW()
             WHERE material_id = ? AND tutor_id = ?'
            );
            if (!$stmt) {
                header('Location: materials.php?error=db_prepare&selected=' . $materialId);
                exit;
            }
            $stmt->bind_param('sisii', $title, $subjectId, $description, $materialId, $tutorId);
        }

        $hasReplacement = isset($_FILES['replacement_file'])
            && (int) ($_FILES['replacement_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;

        if ($hasReplacement) {
            $file = $_FILES['replacement_file'];
            if ((int) ($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
                header('Location: materials.php?error=upload_failed&selected=' . $materialId);
                exit;
            }

            $origName = basename((string) $file['name']);
            $ext      = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
            if (!in_array($ext, $allowedExt, true) || (int) $file['size'] > $maxBytes) {
                header('Location: materials.php?error=invalid_file&selected=' . $materialId);
                exit;
            }

            $storedName = 'mat_' . $materialId . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
            $destPath   = rtrim($uploadDir, '/\\') . DIRECTORY_SEPARATOR . $storedName;

            if (!move_uploaded_file($file['tmp_name'], $destPath)) {
                header('Location: materials.php?error=move_failed&selected=' . $materialId);
                exit;
            }

            $stmtFile = $conn->prepare(
                'UPDATE learning_materials
          SET file_name = ?, updated_at = NOW()
          WHERE material_id = ? AND tutor_id = ?'
            );
            if (!$stmtFile) {
                header('Location: materials.php?error=db_file_prepare&selected=' . $materialId);
                exit;
            }
            $stmtFile->bind_param('sii', $origName, $materialId, $tutorId);
            if (!$stmtFile->execute()) {
                $stmtFile->close();
                header('Location: materials.php?error=db_file_execute&selected=' . $materialId);
                exit;
            }
            $stmtFile->close();
        }

        if (!$stmt->execute()) {
            $stmt->close();
            header('Location: materials.php?error=db_execute&selected=' . $materialId);
            exit;
        }
        $stmt->close();

        header('Location: materials.php?saved=1&selected=' . $materialId);
        exit;
    }

    if ($action === 'remove_material_file' && $materialId > 0) {
        $oldPath = null;
        $sel = $conn->prepare('SELECT stored_path FROM learning_materials WHERE material_id = ? AND tutor_id = ?');
        $sel->bind_param('ii', $materialId, $tutorId);
        $sel->execute();
        $sel->bind_result($oldPath);
        $sel->fetch();
        $sel->close();

        if ($oldPath) {
            $baseReal = realpath($uploadDir);
            $oldReal  = realpath(__DIR__ . '/../' . ltrim((string) $oldPath, '/'));
            if ($baseReal && $oldReal && strpos($oldReal, $baseReal . DIRECTORY_SEPARATOR) === 0 && is_file($oldReal)) {
                @unlink($oldReal);
            }
        }

        $stmt = $conn->prepare(
            'UPDATE learning_materials
             SET file_name = NULL, stored_path = NULL, file_size_bytes = 0, file_type = NULL, updated_at = NOW()
             WHERE material_id = ? AND tutor_id = ?'
        );
        $stmt->bind_param('ii', $materialId, $tutorId);
        $stmt->execute();
        $stmt->close();

        header('Location: materials.php?removed=1&selected=' . $materialId);
        exit;
    }
}

if (isset($_GET['uploaded'])) {
    $flashNotice = 'Material uploaded.';
}
if (isset($_GET['saved'])) {
    $flashNotice = 'Material details updated.';
}
if (isset($_GET['replaced'])) {
    $flashNotice = 'Material file replaced.';
}
if (isset($_GET['removed'])) {
    $flashNotice = 'Material file removed.';
}
if (isset($_GET['error'])) {
    $flashError  = 'Action failed: ' . htmlspecialchars((string) $_GET['error'], ENT_QUOTES, 'UTF-8');
}

$subjects = [];
$subjectsLoadError = '';

if (isset($conn) && $conn instanceof mysqli) {
    try {
        $sql = "
            SELECT s.subject_id, s.subject_code, s.subject_name, COUNT(m.material_id) AS material_count
            FROM subject s
            LEFT JOIN learning_materials m ON m.subject_id = s.subject_id
            GROUP BY s.subject_id, s.subject_code, s.subject_name
            ORDER BY s.subject_id ASC
        ";
        $res = $conn->query($sql);
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $subjects[] = $row;
            }
            $res->free();
        }
    } catch (mysqli_sql_exception $e) {
        $subjectsLoadError = $e->getMessage();
    }
}

$totalMaterialsCount = 0;
if (isset($conn) && $conn instanceof mysqli) {
    try {
        $resTotal = $conn->query("SELECT COUNT(*) AS total_mats FROM learning_materials");
        if ($resTotal) {
            $rowTotal = $resTotal->fetch_assoc();
            $totalMaterialsCount = (int) ($rowTotal['total_mats'] ?? 0);
            $resTotal->free();
        }
    } catch (mysqli_sql_exception $e) {
        $totalMaterialsCount = 0;
    }
}

if ($action === 'upload_material') {
    $title = trim((string) ($_POST['title'] ?? ''));
    $subjectId = (int) ($_POST['subject_id'] ?? $_POST['subject_code'] ?? 0);
    $description = trim((string) ($_POST['description'] ?? ''));

    if ($title === '' || $subjectId <= 0) {
        header('Location: materials.php?error=missing_upload_fields');
        exit;
    }
    if (!isset($_FILES['material_file']) || (int) ($_FILES['material_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        header('Location: materials.php?error=upload_failed');
        exit;
    }

    $file = $_FILES['material_file'];
    $ext = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, $allowedExt, true) || (int) $file['size'] > $maxBytes) {
        header('Location: materials.php?error=invalid_file');
        exit;
    }

    $quotaLimitBytes = 500 * 1024 * 1024;
    $usedBytes = 0;

    if (isset($conn) && $conn instanceof mysqli) {
        $sumStmt = $conn->prepare('SELECT COALESCE(SUM(file_size_bytes), 0) FROM learning_materials WHERE tutor_id = ?');
        if ($sumStmt) {
            $sumStmt->bind_param('i', $tutorId);
            $sumStmt->execute();
            $sumStmt->bind_result($usedBytes);
            $sumStmt->fetch();
            $sumStmt->close();
        }
    }

    if (((int) $usedBytes + (int) $file['size']) > $quotaLimitBytes) {
        header('Location: materials.php?error=quota_exceeded');
        exit;
    }

    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0775, true);
    }

    $storedName = 'mat_' . $tutorId . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    $destRel = 'uploads/materials/' . $storedName;
    $destAbs = $uploadDir . DIRECTORY_SEPARATOR . $storedName;

    if (!move_uploaded_file((string) $file['tmp_name'], $destAbs)) {
        header('Location: materials.php?error=move_failed');
        exit;
    }

    $origName = basename((string) $file['name']);
    $size = (int) $file['size'];
    $fileType = strtoupper($ext);
    $sourceType = 'TUTOR_UPLOAD';

    $stmt = $conn->prepare(
        'INSERT INTO learning_materials
        (tutor_id, subject_id, source_type, title, description, file_name, stored_path, file_size_bytes, file_type, created_at, updated_at)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())'
    );
    $stmt->bind_param('iisssssis', $tutorId, $subjectId, $sourceType, $title, $description, $origName, $destRel, $size, $fileType);

    if (!$stmt->execute()) {
        error_log('upload_material insert failed: ' . $stmt->error);
        $stmt->close();
        header('Location: materials.php?error=db_insert_failed');
        exit;
    }
    $stmt->close();

    header('Location: materials.php?uploaded=1');
    exit;
}

$materials = [];
$materialsError = '';

if (isset($conn) && $conn instanceof mysqli) {
    try {
        $sql = '
            SELECT
                m.material_id,
                m.tutor_id,
                m.subject_id,
                m.title,
                m.description,
                m.file_name,
                m.stored_path,
                m.file_type,
                m.file_size_bytes,
                m.created_at,
                m.updated_at,
                s.subject_code,
                s.subject_name
            FROM learning_materials m
            LEFT JOIN subject s ON m.subject_id = s.subject_id
            WHERE m.tutor_id = ?
            ORDER BY m.created_at DESC, m.material_id DESC
        ';
        $stmt = $conn->prepare($sql);
        $stmt->bind_param('i', $tutorId);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $materials[] = $row;
        }
        $stmt->close();
    } catch (mysqli_sql_exception $e) {
        $materialsError = $e->getMessage();
    }
}

$totalBytes = 0;
foreach ($materials as $mat) {
    $totalBytes += (int) ($mat['file_size_bytes'] ?? 0);
}

$quotaLimitMb = 500;
$quotaLimitBytes = $quotaLimitMb * 1024 * 1024;
$usedMb = $totalBytes / (1024 * 1024);
$usedPct = min(100, ($usedMb / $quotaLimitMb) * 100);

$receivedMaterials = [];
$receivedError = '';

if (isset($conn) && $conn instanceof mysqli) {
    try {
        $sqlRecv = "
    SELECT
        lm.material_id,
        lm.title,
        lm.file_name,
        lm.file_type,
        lm.stored_path,
        lm.description,
        lm.created_at,
        lm.subject_id,
        s.subject_code,
        s.subject_name,
        up.full_name AS student_name
    FROM learning_materials lm
    LEFT JOIN subject s ON s.subject_id = lm.subject_id
    LEFT JOIN user_profiles up ON up.user_id = lm.student_id
    WHERE lm.source_type = 'STUDENT_UPLOAD'
      AND (lm.tutor_id = ? OR lm.tutor_id IS NULL)
    ORDER BY lm.created_at DESC, lm.material_id DESC";

        $stmtRecv = $conn->prepare($sqlRecv);
        $stmtRecv->bind_param('i', $tutorId);
        $stmtRecv->execute();
        $resRecv = $stmtRecv->get_result();
        while ($row = $resRecv->fetch_assoc()) {
            $receivedMaterials[] = $row;
        }
        $stmtRecv->close();
    } catch (mysqli_sql_exception $e) {
        $receivedError = $e->getMessage();
    }
}

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PeerLearn | Learning Materials</title>
    <link
        href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;700&family=Manrope:wght@700;800&display=swap"
        rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/student.css">

    <style>
        .repo-split {
            display: grid;
            grid-template-columns: minmax(0, 1fr) 360px;
            gap: 20px;
            align-items: start;
        }

        .edit-drawer {
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 18px;
        }

        .edit-drawer-head {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 14px;
        }

        .edit-drawer form {
            display: flex;
            flex-direction: column;
            gap: 12px;
        }

        .edit-drawer label {
            display: flex;
            flex-direction: column;
            gap: 6px;
            font-size: 13px;
            font-weight: 500;
        }

        .current-file-card {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            padding: 10px 12px;
            display: flex;
            flex-direction: column;
            gap: 2px;
        }

        .edit-actions-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 8px;
            margin-top: 4px;
        }

        .btn-primary {
            background: #2563eb;
            border-color: #2563eb;
            color: #fff;
        }

        .btn-primary:hover {
            background: #1d4ed8;
            border-color: #1d4ed8;
        }

        .btn-danger-outline {
            border-color: #fca5a5;
            color: #dc2626;
            background: #fff;
        }

        tr.is-editing {
            background: #eff6ff;
        }

        @media (max-width: 1024px) {
            .repo-split {
                grid-template-columns: 1fr;
            }
        }

        .subject-slider-wrap {
            position: relative;
            display: flex;
            align-items: center;
            gap: 8px;
            margin: 12px 0 18px;
        }

        .subject-track {
            display: flex;
            gap: 12px;
            overflow-x: auto;
            scroll-behavior: smooth;
            scrollbar-width: none;
            padding: 4px 2px;
            flex: 1;
        }

        .subject-track::-webkit-scrollbar {
            display: none;
        }

        .subject-slide-card {
            min-width: 220px;
            flex: 0 0 auto;
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 14px;
            cursor: pointer;
            transition: border-color 0.15s ease, transform 0.15s ease;
        }

        .subject-slide-card.is-active {
            border-color: #2563eb;
            box-shadow: 0 0 0 2px rgba(37, 99, 235, 0.12);
        }

        .slider-error-banner {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            background: #fef2f2;
            color: #991b1b;
            border: 1px solid #fecaca;
            border-radius: 10px;
            padding: 10px 14px;
            margin-bottom: 12px;
            transform: translateY(-8px);
            opacity: 0;
            transition: transform 0.2s ease, opacity 0.2s ease;
        }

        .slider-error-banner.is-visible {
            transform: translateY(0);
            opacity: 1;
        }

        .subject-track .subject-slide-card {
            flex: 0 0 calc((100% - 36px) / 4);
            min-width: 210px;
        }

        #upForm .upgrid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 14px 16px;
        }

        #upForm .field-full {
            grid-column: 1 / -1;
        }

        #upForm textarea#upDesc {
            width: 100%;
            min-height: 110px;
            resize: vertical;
            box-sizing: border-box;
        }

        #upForm .upgrid {
            display: grid;
            grid-template-columns: minmax(0, 1.15fr) minmax(0, 0.85fr);
            gap: 14px 18px;
            align-items: stretch;
        }

        #upForm .upgrid>div:first-child {
            display: flex;
            flex-direction: column;
            gap: 12px;
        }

        #upForm .upgrid>label.dropzone,
        #upForm .upgrid>div:last-child .dropzone {
            height: 100%;
            min-height: 240px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            box-sizing: border-box;
        }

        #upForm .actions {
            grid-column: 1 / -1;
            display: flex;
            justify-content: flex-end;
            gap: 10px;
        }

        #upForm .upgrid {
            display: grid;
            grid-template-columns: minmax(0, 1.15fr) minmax(0, 0.85fr);
            gap: 16px 24px;
            align-items: stretch;
        }

        #upForm .up-left {
            display: flex;
            flex-direction: column;
            gap: 14px;
        }

        #upForm .dropzone {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            text-align: center;
            gap: 8px;
            height: 100%;
            min-height: 240px;
            padding: 28px 20px;
            border: 1.5px dashed #cbd5e1;
            border-radius: 12px;
            background: #f8fafc;
            cursor: pointer;
            box-sizing: border-box;
        }

        #upForm .dz-icon {
            font-size: 18px;
            line-height: 1;
            color: #475569;
        }

        #upForm .actions {
            grid-column: 1 / -1;
            display: flex;
            justify-content: flex-end;
            gap: 10px;
            margin-top: 4px;
        }

        .modal-backdrop[hidden] {
            display: none;
        }

        .modal-backdrop {
            position: fixed;
            inset: 0;
            background: rgba(15, 23, 42, 0.45);
            display: flex;
            align-items: center;
            justify-content: center;
            z-index: 999;
            padding: 16px;
        }

        .modal-backdrop>#matPanel.card {
            width: 100%;
            max-width: 620px;
            max-height: 90vh;
            overflow-y: auto;
            margin: 0;
        }

        /*-- this is for close button inside the upload material in the edit material changing the X button*/
        .icon-close {
            background: transparent;
            border: none;
            padding: 6px;
            border-radius: 8px;
            color: #475569;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            line-height: 1;
        }

        .icon-close:hover {
            background: rgba(15, 23, 42, 0.06);
            color: #0f172a;
        }

        .icon-close:focus-visible {
            outline: 2px solid #2563eb;
            outline-offset: 2px;
        }

        /* Edit material modal 2x2 action buttons */
        .mat-actions-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 12px;
            margin-top: 14px;
        }

        .mat-btn {
            width: 100%;
            min-height: 46px;
            padding: 10px 14px;
            border-radius: 10px;
            font-size: 14px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            cursor: pointer;
            transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease;
        }

        .mat-btn--outline {
            background: #ffffff;
            color: #334155;
            border: 1px solid #cbd5e1;
        }

        .mat-btn--outline:hover {
            background: #f8fafc;
            border-color: #94a3b8;
            color: #0f172a;
        }

        .mat-btn--primary {
            background: #1d4ed8;
            color: #ffffff;
            border: 1px solid #1d4ed8;
        }

        .mat-btn--primary:hover {
            background: #1e40af;
            border-color: #1e40af;
        }

        .mat-btn:focus-visible {
            outline: 2px solid #2563eb;
            outline-offset: 2px;
        }

        @media (max-width: 520px) {
            .mat-actions-grid {
                grid-template-columns: 1fr;
            }
        }

        /* The design for the storage quota */
        .quota.quota-card {
            background: #ffffff;
            border: 1px solid #e5e7eb;
            border-radius: 14px;
            padding: 16px 20px;
            box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
            min-width: 280px;
        }

        .quota-head {
            display: flex;
            align-items: baseline;
            justify-content: space-between;
            gap: 16px;
            margin-bottom: 10px;
        }

        .quota-label {
            font-size: 11px;
            font-weight: 600;
            letter-spacing: 0.05em;
            color: #6b7280;
            text-transform: uppercase;
        }

        .quota-value {
            font-size: 15px;
            font-weight: 700;
            color: #111827;
            white-space: nowrap;
        }

        .quota-track {
            width: 100%;
            height: 7px;
            background: #e5e7eb;
            border-radius: 999px;
            overflow: hidden;
            display: block;
        }

        .quota-fill {
            display: block;
            height: 100%;
            background: #1d4ed8;
            border-radius: 999px;
            transition: width 0.25s ease;
        }

        .quota-pct {
            display: block;
            text-align: right;
            margin-top: 8px;
            font-size: 12px;
            color: #6b7280;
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
            <a href="attendance.php"><i>✓</i>Attendance Management</a>
            <a href="materials.php" class="active"><i>📄</i>Learning Materials</a>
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

            <input type="search" id="tutorSearch" placeholder="Search materials, subjects, or students...">

            <div class="me">
                <span class="av">MF</span>
                <div>
                    <b>Muhammad Faris Bin Hasbullah</b><br>
                    <small>Tutor · PT2024-001</small>
                </div>
            </div>
        </header>

        <main>
            <div class="title">
                <div>
                    <small class="eyebrow">TUTOR RESOURCE REPOSITORY</small>
                    <h1>Learning Materials</h1>
                    <p>Upload and manage learning materials for your tutoring sessions.</p>
                </div>

                <div class="quota quota-card" data-used-bytes="<?= (int) $totalBytes ?>" data-quota-mb="<?= (int) $quotaLimitMb ?>">
                    <div class="quota-head">
                        <small class="quota-label">STORAGE QUOTA</small>
                        <b id="quotaUsedText" class="quota-value"><?= number_format($usedMb, 2) ?> MB / <?= (int) $quotaLimitMb ?> MB</b>
                    </div>
                    <div class="bar quota-track">
                        <i id="quotaBarFill" class="quota-fill" style="width:<?= number_format($usedPct, 1) ?>%"></i>
                    </div>
                    <small id="quotaPctText" class="quota-pct"><?= number_format($usedPct, 1) ?>% used</small>
                </div>
            </div>

            <div class="slider-error-banner" id="subjectErrorBanner" hidden role="alert">
                <span id="subjectErrorText">Unable to load subject stats.</span>
                <button type="button" class="btn ghost" id="dismissSubjectError">✕</button>
            </div>

            <div class="subject-slider-wrap">
                <button type="button" class="btn ghost" id="subjPrevBtn" aria-label="Previous">‹</button>

                <div class="subject-track" id="subjectTrack">
                    <div class="card stat subject-slide-card" data-subject-id="all">
                        <i class="blue">📄</i>
                        <div>
                            <small>Total Active Revision Notes</small>
                            <strong id="statTotalMats"><?= str_pad((string) $totalMaterialsCount, 2, '0', STR_PAD_LEFT) ?></strong>
                            <small>Shared tutor repository</small>
                        </div>
                    </div>

                    <?php if (!empty($subjects)): ?>
                        <?php
                        $colors = ['green', 'amber', 'blue'];
                        foreach ($subjects as $i => $subj):
                            $color = $colors[$i % count($colors)];
                            $count = (int) ($subj['material_count'] ?? 0);
                        ?>
                            <div class="card stat subject-slide-card" data-subject-id="<?= (int) $subj['subject_id'] ?>">
                                <i class="<?= $color ?>">📄</i>
                                <div>
                                    <small><?= htmlspecialchars((string) $subj['subject_name'], ENT_QUOTES, 'UTF-8') ?> Files</small>
                                    <strong><?= str_pad((string) $count, 2, '0', STR_PAD_LEFT) ?></strong>
                                    <small><?= htmlspecialchars((string) $subj['subject_code'], ENT_QUOTES, 'UTF-8') ?> learning resources</small>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div class="card stat subject-slide-card" data-subject-id="0">
                            <i class="amber">!</i>
                            <div>
                                <small><?= !empty($subjectsLoadError) ? 'Subjects Query Error' : 'No DB Subjects' ?></small>
                                <strong>00</strong>
                                <small><?= htmlspecialchars(!empty($subjectsLoadError) ? 'Check subjects table name' : 'Add subjects in DB', ENT_QUOTES, 'UTF-8') ?></small>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>

                <button type="button" class="btn ghost" id="subjNextBtn" aria-label="Next">›</button>
            </div>

            <div class="tabbar wide-tabs" id="matTabs">
                <button type="button" class="on" data-tab="mine" id="tabMineBtn">TAB 1 · MATERIALS SHARED BY TUTOR
                    (5)</button>
                <button type="button" class="" data-tab="recv" id="tabRecvBtn">TAB 2 · MATERIALS RECEIVED FROM STUDENTS
                    (3)</button>
            </div>

            <div id="tabMine">
                <section class="card">
                    <div class="card-h">
                        <div>
                            <small class="eyebrow">SECTION A</small>
                            <h2>Upload Material</h2>
                        </div>
                        <span class="tag blue">PDF, DOCX, PPTX, PNG</span>
                    </div>

                    <form id="upForm" method="post" enctype="multipart/form-data">
                        <input type="hidden" name="material_action" value="upload_material">
                        <div class="upgrid">
                            <div class="up-left">
                                <label>Material Title
                                    <input id="upTitle" name="title" maxlength="120" placeholder="Enter a clear resource title" required>
                                </label>

                                <label>Subject Course Code
                                    <select id="upSubject" name="subject_id" required>
                                        <?php if (!empty($subjects)): ?>
                                            <?php foreach ($subjects as $subj): ?>
                                                <?php
                                                $sid  = (int) ($subj['subject_id'] ?? 0);
                                                $code = htmlspecialchars((string) ($subj['subject_code'] ?? ''), ENT_QUOTES, 'UTF-8');
                                                $name = htmlspecialchars((string) ($subj['subject_name'] ?? ''), ENT_QUOTES, 'UTF-8');
                                                ?>
                                                <option value="<?= $sid ?>"><?= $code ?> · <?= $name ?></option>
                                            <?php endforeach; ?>
                                        <?php else: ?>
                                            <option value="">No subjects available</option>
                                        <?php endif; ?>
                                    </select>
                                </label>

                                <label class="field-full">Description
                                    <textarea id="upDesc" name="description" rows="4" maxlength="500" placeholder="Describe the topic, intended use, or preparation guidance..."></textarea>
                                </label>
                            </div>

                            <label class="dropzone" for="upFile" id="upDropzone">
                                <span class="dz-icon" aria-hidden="true"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#1d4ed8" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="M12 16V4"></path>
                                        <path d="m7 9 5-5 5 5"></path>
                                        <path d="M4 17v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2"></path>
                                    </svg></span>
                                <b>Choose a revision pack</b>
                                <small>A sample PDF for your next tutoring session (max 10 MB)</small>
                                <span class="btn ghost sm">Browse Files</span>
                                <small id="upName"></small>
                                <input type="file" id="upFile" name="material_file" accept=".pdf,.doc,.docx,.ppt,.pptx,.png,.jpg,.jpeg" hidden>
                            </label>

                            <div class="actions">
                                <button type="reset" class="btn ghost" id="upClear">Clear Form</button>
                                <button type="submit" class="btn" id="upBtn"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <path d="M12 16V4"></path>
                                        <path d="m7 9 5-5 5 5"></path>
                                        <path d="M4 17v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2"></path>
                                    </svg> Upload Material</button>
                            </div>
                        </div>
                    </form>
                </section>

                <div class="split">
                    <section class="card">
                        <div class="card-h">
                            <div>
                                <small class="eyebrow">SECTION B</small>
                                <h2>Uploaded Materials</h2>
                            </div>
                            <span class="tag blue" id="matCountBadge"><?= count($materials) ?> files</span>
                        </div>

                        <div class="filters">
                            <input type="search" id="matSearch" placeholder="Search material title or file...">
                            <select id="matSubjectFilter">
                                <option value="">All subjects</option>
                                <?php foreach ($subjects as $subj): ?>
                                    <?php
                                    $sid  = (int) ($subj['subject_id'] ?? 0);
                                    $code = htmlspecialchars((string) ($subj['subject_code'] ?? ''), ENT_QUOTES, 'UTF-8');
                                    $name = htmlspecialchars((string) ($subj['subject_name'] ?? ''), ENT_QUOTES, 'UTF-8');
                                    ?>
                                    <option value="<?= $sid ?>"><?= $code ?> · <?= $name ?></option>
                                <?php endforeach; ?>
                            </select>
                            <select id="matSort">
                                <option value="newest">Newest first</option>
                                <option value="oldest">Oldest first</option>
                                <option value="title">Title (A–Z)</option>
                            </select>
                        </div>

                        <table id="matTable">
                            <thead>
                                <tr>
                                    <th>Material Name</th>
                                    <th>Subject</th>
                                    <th>Type</th>
                                    <th>Upload Date</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody id="matTableBody">
                                <?php if (!empty($materials)): ?>
                                    <?php foreach ($materials as $mat): ?>
                                        <?php
                                        $mid        = (int) ($mat['material_id'] ?? 0);
                                        $title      = htmlspecialchars((string) ($mat['title'] ?? ''), ENT_QUOTES, 'UTF-8');
                                        $fileName   = htmlspecialchars((string) ($mat['file_name'] ?? ''), ENT_QUOTES, 'UTF-8');
                                        $storedPath = htmlspecialchars((string) ($mat['stored_path'] ?? ''), ENT_QUOTES, 'UTF-8');
                                        $subjId     = (int) ($mat['subject_id'] ?? 0);
                                        $subjCode   = htmlspecialchars((string) ($mat['subject_code'] ?? ''), ENT_QUOTES, 'UTF-8');
                                        $subjName   = htmlspecialchars((string) ($mat['subject_name'] ?? ''), ENT_QUOTES, 'UTF-8');
                                        $fileType   = strtoupper(trim((string) ($mat['file_type'] ?? '')));
                                        if ($fileType === '' && $fileName !== '') {
                                            $fileType = strtoupper(pathinfo((string) $mat['file_name'], PATHINFO_EXTENSION));
                                        }
                                        $createdRaw = (string) ($mat['created_at'] ?? '');
                                        $ts         = $createdRaw !== '' ? strtotime($createdRaw) : false;
                                        $dateLabel  = $ts ? date('d M Y', $ts) : '-';
                                        $openHref   = $storedPath !== '' ? '../' . ltrim($storedPath, '/') : '#';
                                        ?>
                                        <tr
                                            data-material-id="<?= $mid ?>"
                                            data-subject-id="<?= $subjId ?>"
                                            data-title="<?= $title ?>"
                                            data-file="<?= $fileName ?>"
                                            data-search="<?= strtolower($title . ' ' . $fileName . ' ' . $subjCode . ' ' . $subjName) ?>"
                                            data-order="<?= $mid ?>"
                                            data-ts="<?= $ts ?: 0 ?>">
                                            <td>
                                                <div class="mat-title"><?= $title ?></div>
                                                <small class="mat-file"><?= $fileName ?></small>
                                            </td>
                                            <td>
                                                <div class="subj-code"><?= $subjCode ?></div>
                                                <small class="subj-name"><?= $subjName ?></small>
                                            </td>
                                            <td><span class="tag"><?= htmlspecialchars($fileType ?: 'FILE', ENT_QUOTES, 'UTF-8') ?></span></td>
                                            <td><?= htmlspecialchars($dateLabel, ENT_QUOTES, 'UTF-8') ?></td>
                                            <td class="row-actions">
                                                <?php if ($storedPath !== ''): ?>
                                                    <a class="btn ghost sm" href="<?= $openHref ?>" target="_blank" rel="noopener">Open</a>
                                                <?php endif; ?>
                                                <button type="button" class="btn ghost sm edit-mat-btn" data-id="<?= $mid ?>" data-subject-id="<?= (int) $subjId ?>"
                                                    data-title="<?= $title ?>"
                                                    data-file-name="<?= $fileName ?>"
                                                    data-file-type="<?= htmlspecialchars($fileType ?: 'FILE', ENT_QUOTES, 'UTF-8') ?>"
                                                    data-file-size="<?= (int) ($mat['file_size_bytes'] ?? 0) ?>"
                                                    data-uploaded-at="<?= htmlspecialchars($dateLabel, ENT_QUOTES, 'UTF-8') ?>"
                                                    data-description="<?= htmlspecialchars((string) ($mat['description'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">Edit Material
                                                </button>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="5">
                                            <?= $materialsError !== '' ? 'Unable to load materials.' : 'No uploaded materials yet.' ?>
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                </div>
                <div class="pager" id="matPager"></div>
                </section>

                <div id="editMaterialModal" class="modal-backdrop" hidden>
                    <aside class="card" id="matPanel" hidden>
                        <div class="card-h">
                            <div>
                                <small class="eyebrow">SELECTED RESOURCE</small>
                                <h2>Edit Material</h2>
                            </div>
                            <button type="button" id="mClose" class="icon-close" aria-label="Close">
                                <svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true">
                                    <path d="M18 6L6 18M6 6l12 12" stroke="currentColor" stroke-width="2" stroke-linecap="round" />
                                </svg>
                            </button>
                        </div>

                        <form id="mForm" method="post" action="materials.php" enctype="multipart/form-data">
                            <input type="hidden" name="material_action" id="editMaterialAction" value="save_material">
                            <input type="hidden" name="material_id" id="mId" value="">
                            <input type="hidden" name="remove_file" id="mRemoveFlag" value="0">


                            <label>Material Title
                                <input type="text" name="title" id="mTitle" maxlength="120" required>
                            </label>

                            <label>Course Code
                                <select name="subject_id" id="mSubj" required>
                                    <option value="">Select subject</option>
                                    <?php foreach ($subjects as $subj): ?>
                                        <option value="<?= (int) $subj['subject_id'] ?>">
                                            <?= htmlspecialchars($subj['subject_code'] . ' · ' . $subj['subject_name'], ENT_QUOTES, 'UTF-8') ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </label>

                            <label>Description
                                <textarea id="mDesc" name="description" rows="4" maxlength="500" placeholder="Describe the topic, intended use, or preparation guidance..."></textarea>
                            </label>

                            <div class="intake">
                                <small>Current File Record</small><br>
                                <b id="mFile"></b><br>
                                <small id="mMeta"></small>
                            </div>

                            <input type="file" id="mNew" name="replacement_file" accept=".pdf,.doc,.docx,.ppt,.pptx,.png,.jpg,.jpeg" hidden>
                            <!-- fixing the logo for replace file, remove file, cancel and save changes !-->
                            <div class="mat-actions-grid">
                                <button type="button" class="mat-btn mat-btn--outline" id="mReplace">
                                    <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                        <path d="M12 16V4m0 0-4 4m4-4 4 4M4 17v2a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-2" stroke-linecap="round" stroke-linejoin="round" />
                                    </svg>
                                    <span>Replace File</span>
                                </button>

                                <button type="button" class="mat-btn mat-btn--outline" id="mRemove">
                                    <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                        <path d="M18 6 6 18M6 6l12 12" stroke-linecap="round" />
                                    </svg>
                                    <span>Remove File</span>
                                </button>

                                <button type="button" class="mat-btn mat-btn--outline" id="mCancel">
                                    <span>Cancel</span>
                                </button>

                                <button type="submit" class="mat-btn mat-btn--primary">
                                    <svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                        <circle cx="12" cy="12" r="9" />
                                        <path d="m8.5 12.2 2.3 2.3 4.8-5" stroke-linecap="round" stroke-linejoin="round" />
                                    </svg>
                                    <span>Save Changes</span>
                                </button>
                            </div>
                        </form>
                    </aside>
                </div>
                <script>
                    (() => {
                        const track = document.getElementById('subjectTrack');
                        const prev = document.getElementById('subjPrevBtn');
                        const next = document.getElementById('subjNextBtn');
                        const banner = document.getElementById('subjectErrorBanner');
                        const errTxt = document.getElementById('subjectErrorText');

                        if (!track) return;

                        const showError = (msg) => {
                            if (!banner || !errTxt) return;
                            errTxt.textContent = msg;
                            banner.hidden = false;
                            requestAnimationFrame(() => banner.classList.add('is-visible'));
                        };

                        const hideError = () => {
                            if (!banner) return;
                            banner.classList.remove('is-visible');
                            setTimeout(() => {
                                banner.hidden = true;
                            }, 200);
                        };

                        const step = () => Math.max(240, Math.round(track.clientWidth * 0.8));

                        prev?.addEventListener('click', (e) => {
                            e.preventDefault();
                            track.scrollBy({
                                left: -step(),
                                behavior: 'smooth'
                            });
                        });

                        next?.addEventListener('click', (e) => {
                            e.preventDefault();
                            track.scrollBy({
                                left: step(),
                                behavior: 'smooth'
                            });
                        });

                        document.getElementById('dismissSubjectError')?.addEventListener('click', hideError);

                        track.addEventListener('click', (e) => {
                            const card = e.target.closest('.subject-slide-card');
                            if (!card) return;

                            const id = card.dataset.subjectId;
                            if (!id || id === '0') {
                                showError('Invalid subject selected.');
                                return;
                            }

                            track.querySelectorAll('.subject-slide-card').forEach((c) => c.classList.remove('is-active'));
                            card.classList.add('is-active');
                            hideError();

                            const filterSelect = document.getElementById('mSubject');
                            if (filterSelect && id !== 'all') {
                                filterSelect.value = id;
                                filterSelect.dispatchEvent(new Event('change', {
                                    bubbles: true
                                }));
                            }
                            const editModal = document.getElementById('editMaterialModal');
                            const matTableBody = document.getElementById('matTableBody');
                            const editActionInput = document.getElementById('editMaterialAction');

                            function openEditModal(btn) {
                                if (!editModal || !btn) return;

                                document.getElementById('mId').value = btn.dataset.id || '';
                                document.getElementById('mTitle').value = btn.dataset.title || '';
                                document.getElementById('mSubj').value = btn.dataset.subjectId || '';
                                document.getElementById('mDesc').value = btn.dataset.description || '';

                                if (editActionInput) {
                                    editActionInput.value = 'save_material';
                                }

                                const fileNameEl = document.getElementById('mFileName');
                                const fileMetaEl = document.getElementById('mFileMeta');
                                if (fileNameEl) fileNameEl.textContent = btn.dataset.fileName || '';
                                if (fileMetaEl) {
                                    const kb = (Number(btn.dataset.fileSize || 0) / 1024).toFixed(1);
                                    fileMetaEl.textContent =
                                        `${btn.dataset.fileType || 'FILE'} · ${kb} KB · Uploaded ${btn.dataset.uploadedAt || ''}`;
                                }

                                editModal.hidden = false;
                                const panel = document.getElementById('matPanel');
                                if (panel) panel.hidden = false;
                            }

                            function closeEditModal() {
                                const panel = document.getElementById('matPanel');
                                if (panel) panel.hidden = true;
                                if (editModal) editModal.hidden = true;
                            }

                            matTableBody?.addEventListener('click', (e) => {
                                const btn = e.target.closest('.edit-mat-btn');
                                if (btn) openEditModal(btn);
                            });

                            document.getElementById('eClose')?.addEventListener('click', closeEditModal);
                            document.getElementById('mCancel')?.addEventListener('click', closeEditModal);

                            editModal?.addEventListener('click', (e) => {
                                if (e.target === editModal) closeEditModal();
                            });

                            //to close the popup of edit material//
                            document.addEventListener('click', (e) => {
                                if (e.target.closest('#eClose, #mCancel')) {
                                    e.preventDefault();
                                    closeEditModal();
                                }
                            });

                            document.addEventListener('keydown', (e) => {
                                if (e.key === 'Escape' && editModal && !editModal.hidden) {
                                    closeEditModal();
                                }
                            });
                        });
                    })();
                </script>
            </div>

            <div id="tabRecv" hidden>
                <section class="card">
                    <div class="card-h">
                        <div>
                            <small class="eyebrow">TWO-WAY PEER ACCESS</small>
                            <h2>Materials Received from Students</h2>
                        </div>
                        <span class="tag blue" id="recvCountBadge"><?= count($receivedMaterials) ?> <?= count($receivedMaterials) === 1 ? 'file' : 'files' ?></span>
                    </div>

                    <div class="filters">
                        <input type="search" id="recvSearch" placeholder="Search material title, student, or file...">
                        <select id="recvSubjectFilter">
                            <option value="">All subjects</option>
                            <?php foreach ($subjects as $subj): ?>
                                <?php
                                $sid = (int) ($subj['subject_id'] ?? 0);
                                $scode = htmlspecialchars((string) ($subj['subject_code'] ?? ''), ENT_QUOTES, 'UTF-8');
                                $sname = htmlspecialchars((string) ($subj['subject_name'] ?? ''), ENT_QUOTES, 'UTF-8');
                                ?>
                                <option value="<?= $sid ?>"><?= $scode ?> · <?= $sname ?></option>
                            <?php endforeach; ?>
                        </select>
                        <select id="recvSort">
                            <option value="newest">Newest first</option>
                            <option value="oldest">Oldest first</option>
                            <option value="title">Title (A–Z)</option>
                        </select>
                    </div>

                    <div class="scroll">
                        <table id="recvTable">
                            <thead>
                                <tr>
                                    <th>Material Name</th>
                                    <th>Subject</th>
                                    <th>Type</th>
                                    <th>Upload Date</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody id="recvTableBody">
                                <?php if (!empty($receivedMaterials)): ?>
                                    <?php foreach ($receivedMaterials as $rm): ?>
                                        <?php
                                        $rmid = (int) ($rm['material_id'] ?? 0);
                                        $rTitleRaw = (string) ($rm['title'] ?: $rm['file_name'] ?: 'Untitled');
                                        $rFileRaw = (string) ($rm['file_name'] ?? '');
                                        $rStudentRaw = (string) ($rm['student_name'] ?? 'Student');
                                        $rSubjId = (int) ($rm['subject_id'] ?? 0);
                                        $rSubjCodeRaw = (string) ($rm['subject_code'] ?? '');
                                        $rSubjNameRaw = (string) ($rm['subject_name'] ?? '');
                                        $rType = strtoupper(trim((string) ($rm['file_type'] ?? '')));
                                        if ($rType === '' && $rFileRaw !== '') {
                                            $rType = strtoupper(pathinfo($rFileRaw, PATHINFO_EXTENSION));
                                        }
                                        $rTs = !empty($rm['created_at']) ? strtotime((string) $rm['created_at']) : 0;
                                        $rDate = $rTs ? date('d M Y', $rTs) : '-';
                                        $rStored = ltrim((string) ($rm['stored_path'] ?? ''), '/');
                                        $rHref = $rStored !== '' ? '../' . $rStored : '#';
                                        $rSearch = strtolower($rTitleRaw . ' ' . $rFileRaw . ' ' . $rStudentRaw . ' ' . $rSubjCodeRaw . ' ' . $rSubjNameRaw);
                                        ?>
                                        <tr
                                            data-subject-id="<?= $rSubjId ?>"
                                            data-title="<?= htmlspecialchars(strtolower($rTitleRaw), ENT_QUOTES, 'UTF-8') ?>"
                                            data-search="<?= htmlspecialchars($rSearch, ENT_QUOTES, 'UTF-8') ?>"
                                            data-order="<?= $rmid ?>">
                                            <td>
                                                <div class="mat-title"><?= htmlspecialchars($rTitleRaw, ENT_QUOTES, 'UTF-8') ?></div>
                                                <small class="mat-file"><?= htmlspecialchars($rStudentRaw, ENT_QUOTES, 'UTF-8') ?><?= $rFileRaw !== '' ? ' · ' . htmlspecialchars($rFileRaw, ENT_QUOTES, 'UTF-8') : '' ?></small>
                                            </td>
                                            <td>
                                                <div class="subj-code"><?= htmlspecialchars($rSubjCodeRaw ?: '-', ENT_QUOTES, 'UTF-8') ?></div>
                                                <small class="subj-name"><?= htmlspecialchars($rSubjNameRaw, ENT_QUOTES, 'UTF-8') ?></small>
                                            </td>
                                            <td><span class="tag"><?= htmlspecialchars($rType ?: 'FILE', ENT_QUOTES, 'UTF-8') ?></span></td>
                                            <td><?= htmlspecialchars($rDate, ENT_QUOTES, 'UTF-8') ?></td>
                                            <td class="row-actions">
                                                <?php if ($rStored !== ''): ?>
                                                    <a class="btn ghost sm" href="<?= htmlspecialchars($rHref, ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener">Open</a>
                                                <?php else: ?>
                                                    <span class="muted">No file</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="5"><?= htmlspecialchars($receivedError ?: 'No materials received from students yet.', ENT_QUOTES, 'UTF-8') ?></td>
                                    </tr>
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

    <script src="../assets/js/tutor.js" defer></script>
    <script>
        let nextId = 6;
        const tbody = document.getElementById('matTableBody');
        const pageSearch = document.getElementById('pageSearch');
        const mSubject = document.getElementById('mSubject');
        const mSort = document.getElementById('mSort');
        const topSearch = document.getElementById('tutorSearch');

        const upForm = document.getElementById('upForm');
        const upFile = document.getElementById('upFile');
        const upName = document.getElementById('upName');
        const upDropzone = document.getElementById('upDropzone');

        const matPanel = document.getElementById('matPanel');
        const mForm = document.getElementById('mForm');
        const mId = document.getElementById('mId');
        const mTitle = document.getElementById('mTitle');
        const mSubj = document.getElementById('mSubj');
        const mDesc = document.getElementById('mDesc');
        const mFile = document.getElementById('mFile');
        const mMeta = document.getElementById('mMeta');
        const mNew = document.getElementById('mNew');
        const mNewName = document.getElementById('mNewName');

        function showToast(msg) {
            const toast = document.querySelector('.toast');
            if (!toast) return;
            toast.textContent = msg;
            toast.classList.add('show');
            setTimeout(() => toast.classList.remove('show'), 2200);
        }

        function escapeHtml(str) {
            return String(str)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;');
        }

        function renderStatsAndQuota() {
            const rows = tbody ? Array.from(tbody.querySelectorAll('tr[data-material-id]')) : [];
            const total = rows.length;
            const usedMb = 0;
            const pct = Math.min(100, (usedMb / 500) * 100).toFixed(1);

            function openEditPanel(id) {
                const row = tbody?.querySelector(`tr[data-material-id="${Number(id)}"]`);
                if (!row || !matPanel) return;
                matPanel.hidden = false;
                if (mId) mId.value = row.dataset.materialId || '';
                if (mTitle) mTitle.value = row.querySelector('.mat-title')?.textContent?.trim() || '';
                if (mDesc) mDesc.value = '';
                if (mFile) mFile.textContent = row.querySelector('.mat-file')?.textContent?.trim() || '';
                if (mMeta) mMeta.textContent = '';
                if (mNewName) mNewName.textContent = '';
            }

            function renderTable() {
                if (!tbody) return;
                const rows = Array.from(tbody.querySelectorAll('tr[data-material-id]'));
                const q = ((pageSearch?.value || '') + ' ' + (topSearch?.value || '')).trim().toLowerCase();
                const subj = (mSubject?.value || '').trim().toLowerCase();
                const sort = mSort?.value || 'new';

                const visible = rows.filter((tr) => {
                    const hay = `${tr.dataset.title || ''} ${tr.dataset.file || ''} ${tr.dataset.subjectId || ''} ${tr.textContent || ''}`.toLowerCase();
                    return (!subj || hay.includes(subj)) && (!q || hay.includes(q));
                });

                visible.sort((a, b) => {
                    const tsA = Number(a.dataset.ts || 0);
                    const tsB = Number(b.dataset.ts || 0);
                    return sort === 'old' ? tsA - tsB : tsB - tsA;
                });

                rows.forEach((tr) => {
                    tr.hidden = true;
                });
                visible.forEach((tr) => {
                    tr.hidden = false;
                    tbody.appendChild(tr);
                });
            }

            tbody.querySelectorAll('.edit-mat-btn').forEach((btn) => {
                btn.addEventListener('click', function() {
                    openEditPanel(Number(this.dataset.id));
                });
            });

            tbody.querySelectorAll('.preview-mat-btn').forEach((btn) => {
                btn.addEventListener('click', function() {
                    showToast('Previewing file: ' + (this.dataset.file || 'material'));
                });
            });
        }

        document.querySelectorAll('#matTabs button').forEach((btn) => {
            btn.addEventListener('click', function() {
                const tab = this.dataset.tab;
                document.querySelectorAll('#matTabs button').forEach((b) => b.classList.toggle('on', b === this));
                document.getElementById('tabMine').hidden = tab !== 'mine';
                document.getElementById('tabRecv').hidden = tab !== 'recv';
            });
        });

        upFile?.addEventListener('change', function() {
            if (upName) {
                upName.textContent = (this.files && this.files[0]) ? 'Selected: ' + this.files[0].name : '';
            }
        });

        upDropzone?.addEventListener('dragover', function(e) {
            e.preventDefault();
            this.style.borderColor = '#2563eb';
        });

        upDropzone?.addEventListener('dragleave', function() {
            this.style.borderColor = '';
        });

        upDropzone?.addEventListener('drop', function(e) {
            e.preventDefault();
            this.style.borderColor = '';
            if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files[0] && upFile) {
                upFile.files = e.dataTransfer.files;
                if (upName) upName.textContent = 'Selected: ' + e.dataTransfer.files[0].name;
            }
        });

        document.getElementById('upClear')?.addEventListener('click', () => {
            if (upName) upName.textContent = '';
        });

        /* upForm?.addEventListener('submit', function(e) {
            e.preventDefault();
            const title = document.getElementById('upTitle')?.value.trim() || '';
            const subjRaw = document.getElementById('upSubject')?.value || '1|BUM1113|Elementary Mathematics';
            const desc = document.getElementById('upDesc')?.value.trim() || '';
            const fileObj = upFile?.files?.[0] || null;
            const fileName = fileObj ? fileObj.name : (title.toLowerCase().replace(/[^a-z0-9]+/g, '-') || 'learning-material') + '.pdf';
            const ext = (fileName.split('.').pop() || 'PDF').toUpperCase();
            const sizeMb = fileObj ? Math.max(0.2, Number((fileObj.size / 1048576).toFixed(1))) : 2.0;

            const [sid, scode, sname] = subjRaw.split('|');
            materials.unshift({
                id: nextId++,
                title,
                desc,
                subject_id: Number(sid) || 1,
                scode: scode || 'BUM1113',
                sname: sname || 'Elementary Mathematics',
                file: fileName,
                type: ext,
                size: `${sizeMb} MB`,
                sizeMb,
                date: '08 Dec 2026',
                ts: Math.floor(Date.now() / 1000)
            });

            upForm.reset();
            if (upName) upName.textContent = '';
            renderStatsAndQuota();
            renderTable();
            showToast('Material uploaded.');
        });*/
    </script>
    <script>
        (function() {
            const editModal = document.getElementById('editMaterialModal');
            const matPanel = document.getElementById('matPanel');
            const form = matPanel ? matPanel.querySelector('form') : document.getElementById('mForm');
            const fileInput = document.getElementById('mNew');
            const newNameEl = document.getElementById('mNewName');
            const fileNameEl = document.getElementById('mFile') || document.getElementById('mFileName');
            const metaEl = document.getElementById('mMeta') || document.getElementById('mFileMeta');
            const actionInput = document.getElementById('editMaterialAction');

            let removeFlag = document.getElementById('mRemoveFlag');
            if (form && !removeFlag) {
                removeFlag = document.createElement('input');
                removeFlag.type = 'hidden';
                removeFlag.name = 'remove_file';
                removeFlag.id = 'mRemoveFlag';
                removeFlag.value = '0';
                form.appendChild(removeFlag);
            }

            function openEditModalFromBtn(btn) {
                if (!btn) return;
                const d = btn.dataset;

                const mId = document.getElementById('mId');
                const mTitle = document.getElementById('mTitle');
                const mSubj = document.getElementById('mSubj');
                const mDesc = document.getElementById('mDesc');

                if (mId) mId.value = d.id || '';
                if (mTitle) mTitle.value = d.title || '';
                if (mSubj && d.subjectId) mSubj.value = d.subjectId;
                if (mDesc) mDesc.value = d.description || '';
                if (actionInput) actionInput.value = 'save_material';
                if (removeFlag) removeFlag.value = '0';
                if (fileInput) fileInput.value = '';
                if (newNameEl) newNameEl.textContent = '';

                if (fileNameEl) fileNameEl.textContent = d.fileName || '';
                if (metaEl) {
                    const kb = (Number(d.fileSize || 0) / 1024).toFixed(1);
                    metaEl.textContent = `${d.fileType || 'FILE'} · ${kb} KB · Uploaded ${d.uploadedAt || ''}`;
                }

                if (matPanel) {
                    matPanel.hidden = false;
                    matPanel.style.display = '';
                    matPanel.style.pointerEvents = '';
                }
                if (editModal) {
                    editModal.hidden = false;
                    editModal.style.display = '';
                    editModal.style.pointerEvents = '';
                }
            }

            function closeModal() {
                [matPanel, editModal].forEach((el) => {
                    if (!el) return;
                    el.hidden = true;
                    el.style.display = 'none';
                    el.style.pointerEvents = 'none';
                });
                document.body.style.overflow = '';
                document.body.style.pointerEvents = '';
            }

            function notify(msg) {
                if (typeof window.showToast === 'function') {
                    window.showToast(msg);
                }
            }

            window.openEditModal = openEditModalFromBtn;
            window.closeEditModal = closeModal;

            // Open Edit Material from table rows
            document.addEventListener('click', (e) => {
                const editBtn = e.target.closest('.edit-mat-btn');
                if (!editBtn) return;
                e.preventDefault();
                openEditModalFromBtn(editBtn);
            });

            // Replace File -> opens native file picker
            document.addEventListener('click', (e) => {
                const replaceBtn = e.target.closest('#mReplace');
                if (!replaceBtn) return;
                e.preventDefault();
                e.stopImmediatePropagation();
                if (fileInput) {
                    fileInput.value = '';
                    fileInput.click();
                }
            }, true);

            fileInput?.addEventListener('change', () => {
                const file = fileInput.files && fileInput.files[0];
                if (!file) return;
                if (removeFlag) removeFlag.value = '0';
                if (newNameEl) newNameEl.textContent = `Selected: ${file.name}`;
                if (fileNameEl) fileNameEl.textContent = file.name;
                if (metaEl) {
                    const kb = (file.size / 1024).toFixed(1);
                    metaEl.textContent = `NEW FILE · ${kb} KB (pending save)`;
                }
                notify(`Selected "${file.name}" to replace.`);
            });

            // Remove File -> clears selected file & marks file for removal
            document.addEventListener('click', (e) => {
                const removeBtn = e.target.closest('#mRemove');
                if (!removeBtn) return;
                e.preventDefault();
                e.stopImmediatePropagation();

                if (!confirm('Remove this material file?')) return;

                if (fileInput) fileInput.value = '';
                if (removeFlag) removeFlag.value = '1';
                if (newNameEl) newNameEl.textContent = '';
                if (fileNameEl) fileNameEl.textContent = 'No file attached';
                if (metaEl) metaEl.textContent = 'Will be removed when you click Save Changes.';
                notify('File marked for removal.');
            }, true);

            // Cancel / X -> resets pending file state & closes without saving
            document.addEventListener('click', (e) => {
                const cancelBtn = e.target.closest('#mCancel, #mClose');
                if (!cancelBtn) return;
                e.preventDefault();
                e.stopImmediatePropagation();

                if (fileInput) fileInput.value = '';
                if (removeFlag) removeFlag.value = '0';
                if (newNameEl) newNameEl.textContent = '';
                closeModal();
            }, true);

            document.addEventListener('keydown', (e) => {
                if (e.key === 'Escape' && ((editModal && !editModal.hidden) || (matPanel && !matPanel.hidden))) {
                    closeModal();
                }
            });
        })();
    </script>
    <script>
        (() => {
            const searchInput = document.getElementById('matSearch');
            const subjectSelect = document.getElementById('matSubjectFilter');
            const sortSelect = document.getElementById('matSort');
            const tbody = document.getElementById('matTableBody');
            const badge = document.getElementById('matCountBadge');
            if (!tbody) return;

            const rows = Array.from(tbody.querySelectorAll('tr[data-order]'));

            function applyFilters() {
                const q = (searchInput?.value || '').trim().toLowerCase();
                const subj = (subjectSelect?.value || '').trim();
                const sortBy = sortSelect?.value || 'newest';

                const visible = rows.filter((row) => {
                    const matchesSearch = !q || (row.dataset.search || '').includes(q);
                    const matchesSubject = !subj || (row.dataset.subjectId || '') === subj;
                    const show = matchesSearch && matchesSubject;
                    row.style.display = show ? '' : 'none';
                    return show;
                });

                visible.sort((a, b) => {
                    if (sortBy === 'title') {
                        return (a.dataset.title || '').localeCompare(b.dataset.title || '');
                    }
                    const orderA = Number(a.dataset.order || 0);
                    const orderB = Number(b.dataset.order || 0);
                    return sortBy === 'oldest' ? orderA - orderB : orderB - orderA;
                });

                visible.forEach((row) => tbody.appendChild(row));
                rows.filter((r) => r.style.display === 'none').forEach((row) => tbody.appendChild(row));

                if (badge) {
                    badge.textContent = `${visible.length} ${visible.length === 1 ? 'file' : 'files'}`;
                }
            }

            searchInput?.addEventListener('input', applyFilters);
            subjectSelect?.addEventListener('change', applyFilters);
            sortSelect?.addEventListener('change', applyFilters);
        })();
    </script>
    <script>
        (() => {
            const searchInput = document.getElementById('recvSearch');
            const subjectSelect = document.getElementById('recvSubjectFilter');
            const sortSelect = document.getElementById('recvSort');
            const tbody = document.getElementById('recvTableBody');
            const badge = document.getElementById('recvCountBadge');
            if (!tbody) return;

            const rows = Array.from(tbody.querySelectorAll('tr[data-order]'));
            const emptyRow = tbody.querySelector('tr:not([data-order])');

            function applyRecvFilters() {
                const q = (searchInput?.value || '').trim().toLowerCase();
                const subj = (subjectSelect?.value || '').trim();
                const sortBy = sortSelect?.value || 'newest';

                const visible = rows.filter((row) => {
                    const okSearch = !q || (row.dataset.search || '').includes(q);
                    const okSubj = !subj || (row.dataset.subjectId || '') === subj;
                    const show = okSearch && okSubj;
                    row.style.display = show ? '' : 'none';
                    return show;
                });

                visible.sort((a, b) => {
                    if (sortBy === 'title') {
                        return (a.dataset.title || '').localeCompare(b.dataset.title || '');
                    }
                    const aOrd = Number(a.dataset.order || 0);
                    const bOrd = Number(b.dataset.order || 0);
                    return sortBy === 'oldest' ? aOrd - bOrd : bOrd - aOrd;
                });

                visible.forEach((r) => tbody.appendChild(r));
                rows.filter((r) => r.style.display === 'none').forEach((r) => tbody.appendChild(r));

                if (emptyRow) {
                    emptyRow.style.display = visible.length === 0 && rows.length > 0 ? '' : 'none';
                }

                if (badge) {
                    badge.textContent = `${visible.length} ${visible.length === 1 ? 'file' : 'files'}`;
                }
            }

            searchInput?.addEventListener('input', applyRecvFilters);
            subjectSelect?.addEventListener('change', applyRecvFilters);
            sortSelect?.addEventListener('change', applyRecvFilters);
        })();
    </script>

</body>

</html>