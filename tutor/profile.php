<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/slot_functions.php';
require_once __DIR__ . '/../includes/avatar_helper.php';

$tutorId = require_tutor();

$message = '';
$isError = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'autosave_section3') {
    header('Content-Type: application/json; charset=utf-8');

    $hourlyRate = isset($_POST['hourly_rate']) ? (float) $_POST['hourly_rate'] : 18.00;
    $sessionDuration = trim((string) ($_POST['session_duration'] ?? '60–90 minutes'));
    $venue = trim((string) ($_POST['venue'] ?? 'Library Discussion Room'));
    $availability = trim((string) ($_POST['availability_mode'] ?? 'In person & online'));

    $stmt = mysqli_prepare(
        $conn,
        "UPDATE tutor
         SET hourly_rate = ?, session_duration = ?, venue = ?, availability = ?
         WHERE user_id = ?"
    );

    if (!$stmt) {
        echo json_encode(['ok' => false, 'error' => mysqli_error($conn)]);
        exit;
    }

    $uid = (int) $tutorId;
    mysqli_stmt_bind_param($stmt, 'dsssi', $hourlyRate, $sessionDuration, $venue, $availability, $uid);

    if (!mysqli_stmt_execute($stmt)) {
        echo json_encode(['ok' => false, 'error' => mysqli_stmt_error($stmt)]);
        exit;
    }

    echo json_encode(['ok' => true, 'affected_rows' => mysqli_stmt_affected_rows($stmt)]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'autosave_subjects') {
    header('Content-Type: application/json; charset=utf-8');

    $userIdParam = (int) $tutorId;
    $resolvedTutorId = 0;

    $stmtFindTutor = mysqli_prepare($conn, "SELECT tutor_id FROM tutor WHERE user_id = ? LIMIT 1");
    if ($stmtFindTutor) {
        mysqli_stmt_bind_param($stmtFindTutor, 'i', $userIdParam);
        mysqli_stmt_execute($stmtFindTutor);
        $resTutor = mysqli_stmt_get_result($stmtFindTutor);
        if ($resTutor && ($rowTutor = mysqli_fetch_assoc($resTutor))) {
            $resolvedTutorId = (int) $rowTutor['tutor_id'];
        }
        mysqli_stmt_close($stmtFindTutor);
    }

    if ($resolvedTutorId <= 0) {
        $resolvedTutorId = $userIdParam;
    }

    $rawSubjects = $_POST['subject_ids'] ?? [];
    if (!is_array($rawSubjects)) {
        $rawSubjects = [];
    }
    $selectedIds = array_values(array_unique(array_filter(array_map('intval', $rawSubjects), fn($v) => $v > 0)));

    $stmtDel = mysqli_prepare($conn, "DELETE FROM tutor_subjects WHERE tutor_id = ?");
    if (!$stmtDel) {
        echo json_encode(['ok' => false, 'error' => mysqli_error($conn)]);
        exit;
    }
    mysqli_stmt_bind_param($stmtDel, 'i', $resolvedTutorId);
    mysqli_stmt_execute($stmtDel);
    mysqli_stmt_close($stmtDel);

    if (!empty($selectedIds)) {
        $stmtIns = mysqli_prepare($conn, "INSERT IGNORE INTO tutor_subjects (tutor_id, subject_id) VALUES (?, ?)");
        if (!$stmtIns) {
            echo json_encode(['ok' => false, 'error' => mysqli_error($conn)]);
            exit;
        }
        foreach ($selectedIds as $sid) {
            mysqli_stmt_bind_param($stmtIns, 'ii', $resolvedTutorId, $sid);
            mysqli_stmt_execute($stmtIns);
        }
        mysqli_stmt_close($stmtIns);
    }

    echo json_encode(['ok' => true, 'count' => count($selectedIds)]);
    exit;
}

$activeSubjectIds = [];
$userIdLoad = (int) $tutorId;
$resolvedTutorIdLoad = 0;

$stmtFindTutorLoad = mysqli_prepare($conn, "SELECT tutor_id FROM tutor WHERE user_id = ? LIMIT 1");
if ($stmtFindTutorLoad) {
    mysqli_stmt_bind_param($stmtFindTutorLoad, 'i', $userIdLoad);
    mysqli_stmt_execute($stmtFindTutorLoad);
    $resTutorLoad = mysqli_stmt_get_result($stmtFindTutorLoad);
    if ($resTutorLoad && ($rowTutorLoad = mysqli_fetch_assoc($resTutorLoad))) {
        $resolvedTutorIdLoad = (int) $rowTutorLoad['tutor_id'];
    }
    mysqli_stmt_close($stmtFindTutorLoad);
}

if ($resolvedTutorIdLoad <= 0) {
    $resolvedTutorIdLoad = $userIdLoad;
}

$stmtSubLoad = mysqli_prepare($conn, "SELECT subject_id FROM tutor_subjects WHERE tutor_id = ?");
if ($stmtSubLoad) {
    mysqli_stmt_bind_param($stmtSubLoad, 'i', $resolvedTutorIdLoad);
    mysqli_stmt_execute($stmtSubLoad);
    $resSub = mysqli_stmt_get_result($stmtSubLoad);
    while ($resSub && ($rowSub = mysqli_fetch_assoc($resSub))) {
        $activeSubjectIds[] = (int) $rowSub['subject_id'];
    }
    mysqli_stmt_close($stmtSubLoad);
}

$galleryUploadDirRel = 'uploads/gallery';
$galleryUploadDirAbs = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'gallery';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'upload_gallery') {
    header('Content-Type: application/json; charset=utf-8');

    $userIdParam = (int) $tutorId;
    $resolvedTutorId = 0;
    $stmtFindTutor = mysqli_prepare($conn, "SELECT tutor_id FROM tutor WHERE user_id = ? LIMIT 1");
    if ($stmtFindTutor) {
        mysqli_stmt_bind_param($stmtFindTutor, 'i', $userIdParam);
        mysqli_stmt_execute($stmtFindTutor);
        $resTutor = mysqli_stmt_get_result($stmtFindTutor);
        if ($resTutor && ($rowTutor = mysqli_fetch_assoc($resTutor))) {
            $resolvedTutorId = (int) $rowTutor['tutor_id'];
        }
        mysqli_stmt_close($stmtFindTutor);
    }
    if ($resolvedTutorId <= 0) {
        $resolvedTutorId = $userIdParam;
    }

    $caption = trim((string) ($_POST['caption'] ?? ''));
    if (!isset($_FILES['gallery_image']) || ($_FILES['gallery_image']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        echo json_encode(['ok' => false, 'error' => 'Please choose an image file first.']);
        exit;
    }

    $tmpPath = $_FILES['gallery_image']['tmp_name'];
    $origName = (string) ($_FILES['gallery_image']['name'] ?? 'image');
    $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
    $allowedExts = ['png', 'jpg', 'jpeg', 'webp'];
    if (!in_array($ext, $allowedExts, true)) {
        echo json_encode(['ok' => false, 'error' => 'Only PNG, JPG, JPEG, and WebP images are allowed.']);
        exit;
    }

    if (!is_dir($galleryUploadDirAbs)) {
        mkdir($galleryUploadDirAbs, 0775, true);
    }

    $safeFileName = 'gal_' . $resolvedTutorId . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    $destAbs = $galleryUploadDirAbs . DIRECTORY_SEPARATOR . $safeFileName;
    $destRel = '../' . $galleryUploadDirRel . '/' . $safeFileName;

    if (!move_uploaded_file($tmpPath, $destAbs)) {
        echo json_encode(['ok' => false, 'error' => 'Failed to save uploaded image file.']);
        exit;
    }

    $stmtGalIns = mysqli_prepare($conn, "INSERT INTO tutor_gallery (tutor_id, caption, image_path) VALUES (?, ?, ?)");
    if (!$stmtGalIns) {
        echo json_encode(['ok' => false, 'error' => mysqli_error($conn)]);
        exit;
    }
    mysqli_stmt_bind_param($stmtGalIns, 'iss', $resolvedTutorId, $caption, $destRel);
    if (!mysqli_stmt_execute($stmtGalIns)) {
        echo json_encode(['ok' => false, 'error' => mysqli_stmt_error($stmtGalIns)]);
        mysqli_stmt_close($stmtGalIns);
        exit;
    }
    $newId = mysqli_insert_id($conn);
    mysqli_stmt_close($stmtGalIns);

    echo json_encode([
        'ok' => true,
        'item' => [
            'gallery_id' => (int) $newId,
            'caption' => $caption !== '' ? $caption : $origName,
            'image_path' => $destRel,
            'file_label' => $origName
        ]
    ]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_gallery') {
    header('Content-Type: application/json; charset=utf-8');

    $galleryId = (int) ($_POST['gallery_id'] ?? 0);
    $userIdParam = (int) $tutorId;
    $resolvedTutorId = 0;
    $stmtFindTutor = mysqli_prepare($conn, "SELECT tutor_id FROM tutor WHERE user_id = ? LIMIT 1");
    if ($stmtFindTutor) {
        mysqli_stmt_bind_param($stmtFindTutor, 'i', $userIdParam);
        mysqli_stmt_execute($stmtFindTutor);
        $resTutor = mysqli_stmt_get_result($stmtFindTutor);
        if ($resTutor && ($rowTutor = mysqli_fetch_assoc($resTutor))) {
            $resolvedTutorId = (int) $rowTutor['tutor_id'];
        }
        mysqli_stmt_close($stmtFindTutor);
    }
    if ($resolvedTutorId <= 0) {
        $resolvedTutorId = $userIdParam;
    }

    if ($galleryId <= 0) {
        echo json_encode(['ok' => false, 'error' => 'Invalid gallery ID.']);
        exit;
    }

    $imgPathToRemove = '';
    $stmtSel = mysqli_prepare($conn, "SELECT image_path FROM tutor_gallery WHERE gallery_id = ? AND tutor_id = ? LIMIT 1");
    if ($stmtSel) {
        mysqli_stmt_bind_param($stmtSel, 'ii', $galleryId, $resolvedTutorId);
        mysqli_stmt_execute($stmtSel);
        $resSel = mysqli_stmt_get_result($stmtSel);
        if ($resSel && ($rowSel = mysqli_fetch_assoc($resSel))) {
            $imgPathToRemove = (string) ($rowSel['image_path'] ?? '');
        }
        mysqli_stmt_close($stmtSel);
    }

    $stmtDelGal = mysqli_prepare($conn, "DELETE FROM tutor_gallery WHERE gallery_id = ? AND tutor_id = ?");
    if (!$stmtDelGal) {
        echo json_encode(['ok' => false, 'error' => mysqli_error($conn)]);
        exit;
    }
    mysqli_stmt_bind_param($stmtDelGal, 'ii', $galleryId, $resolvedTutorId);
    mysqli_stmt_execute($stmtDelGal);
    $deleted = mysqli_stmt_affected_rows($stmtDelGal) > 0;
    mysqli_stmt_close($stmtDelGal);

    if ($deleted && $imgPathToRemove !== '') {
        $baseName = basename($imgPathToRemove);
        $candidateFile = $galleryUploadDirAbs . DIRECTORY_SEPARATOR . $baseName;
        if (is_file($candidateFile)) {
            @unlink($candidateFile);
        }
    }

    echo json_encode(['ok' => $deleted]);
    exit;
}

$galleryItems = [];
$stmtGalLoad = mysqli_prepare($conn, "SELECT gallery_id, caption, image_path FROM tutor_gallery WHERE tutor_id = ? ORDER BY gallery_id DESC");
if ($stmtGalLoad) {
    mysqli_stmt_bind_param($stmtGalLoad, 'i', $resolvedTutorIdLoad);
    mysqli_stmt_execute($stmtGalLoad);
    $resGal = mysqli_stmt_get_result($stmtGalLoad);
    while ($resGal && ($rowGal = mysqli_fetch_assoc($resGal))) {
        $galleryItems[] = $rowGal;
    }
    mysqli_stmt_close($stmtGalLoad);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_profile') {
    $fullName = trim((string) ($_POST['full_name'] ?? ''));
    $faculty = trim((string) ($_POST['faculty'] ?? ''));
    $programme = trim((string) ($_POST['programme'] ?? ''));
    $phone = trim((string) ($_POST['phone'] ?? ''));
    $statement = trim((string) ($_POST['statement'] ?? ''));
    $academicBg = trim((string) ($_POST['academic_background'] ?? ''));
    $teachingExp = trim((string) ($_POST['teaching_experience'] ?? ''));

    if ($fullName === '') {
        $message = 'Full name is required.';
        $isError = true;
    } else {
        $stmtUpd = mysqli_prepare(
            $conn,
            "UPDATE user_profiles
             SET full_name = ?, faculty = ?, programme = ?, phone = ?
             WHERE user_id = ?"
        );

        if ($stmtUpd) {
            mysqli_stmt_bind_param($stmtUpd, 'ssssi', $fullName, $faculty, $programme, $phone, $tutorId);
            if (!mysqli_stmt_execute($stmtUpd)) {
                $message = 'Failed to update profile: ' . mysqli_stmt_error($stmtUpd);
                $isError = true;
            }
            mysqli_stmt_close($stmtUpd);
        } else {
            $message = 'Database error: ' . mysqli_error($conn);
            $isError = true;
        }

        // Kemas kini juga jadual tutor jika rekod wujud untuk user_id ini
        $stmtTutorUpd = mysqli_prepare(
            $conn,
            "UPDATE tutor
             SET full_name = ?, phone = ?, statement = ?, academic_background = ?, teaching_experience = ?
             WHERE user_id = ?"
        );
        if ($stmtTutorUpd) {
            mysqli_stmt_bind_param($stmtTutorUpd, 'sssssi', $fullName, $phone, $statement, $academicBg, $teachingExp, $tutorId);
            if (!mysqli_stmt_execute($stmtTutorUpd)) {
                $message = 'Failed to update tutor table: ' . mysqli_stmt_error($stmtTutorUpd);
                $isError = true;
            }
            mysqli_stmt_close($stmtTutorUpd);
        }
    }

    if (!$isError) {
        $hourlyRate = isset($_POST['hourly_rate']) ? (float) $_POST['hourly_rate'] : 18.00;
        $sessionDuration = trim((string) ($_POST['session_duration'] ?? '60–90 minutes'));
        $venue = trim((string) ($_POST['venue'] ?? 'Library Discussion Room'));
        $availability = trim((string) ($_POST['availability_mode'] ?? 'In person & online'));

        $stmtTutorInfo = mysqli_prepare(
            $conn,
            "UPDATE tutor
         SET hourly_rate = ?, session_duration = ?, venue = ?, availability = ?
         WHERE user_id = ?"
        );
        if ($stmtTutorInfo) {
            mysqli_stmt_bind_param($stmtTutorInfo, 'dsssi', $hourlyRate, $sessionDuration, $venue, $availability, $tutorId);
            if (!mysqli_stmt_execute($stmtTutorInfo)) {
                $message = 'Failed to update tutoring settings: ' . mysqli_stmt_error($stmtTutorInfo);
                $isError = true;
            }
            mysqli_stmt_close($stmtTutorInfo);
        }
    }

    if (!$isError && isset($_FILES['photo']) && ($_FILES['photo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        $uploadResult = peerlearn_save_tutor_avatar($tutorId, $_FILES['photo'], '../uploads/avatars/');
        if ($uploadResult['ok']) {
            $message = ($message !== '' ? $message . ' ' : '') . 'Photo uploaded successfully.';
        } else {
            $message = 'Photo upload failed: ' . $uploadResult['error'];
            $isError = true;
        }
    } elseif (!$isError && $message === '') {
        $message = 'Tutor profile updated successfully.';
    }
}

$profile = getMyProfile($conn, $tutorId) ?? [];
$stmtFull = mysqli_prepare(
    $conn,
    "SELECT up.user_id, up.role, up.contact_info, up.full_name, up.matric_no,
            up.faculty, up.programme, up.semester, up.phone,
            t.tutor_id, t.tutor_code, t.specialization,
            t.statement, t.academic_background, t.teaching_experience,
            t.hourly_rate, t.session_duration, t.venue, t.availability
     FROM user_profiles up
     LEFT JOIN tutor t ON t.user_id = up.user_id
     WHERE up.user_id = ?
     LIMIT 1"
);
if ($stmtFull) {
    mysqli_stmt_bind_param($stmtFull, 'i', $tutorId);
    mysqli_stmt_execute($stmtFull);
    $fullRow = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtFull));
    if ($fullRow) {
        $profile = array_merge($profile, $fullRow);
    }
    mysqli_stmt_close($stmtFull);
}

$tutorName = (string) ($profile['full_name'] ?? ($profile['contact_info'] ?? 'Tutor'));
$tutorMatric = (string) ($profile['tutor_code'] ?? ($profile['matric_no'] ?? ('ID #' . $tutorId)));
$facultyVal = (string) ($profile['faculty'] ?? '');
$programmeVal = (string) ($profile['programme'] ?? '');
$phoneVal = (string) ($profile['phone'] ?? '');
$statementVal = (string) ($profile['statement'] ?? '');
$academicBgVal = (string) ($profile['academic_background'] ?? '');
$teachingExpVal = (string) ($profile['teaching_experience'] ?? '');

$nameParts = preg_split('/\s+/', trim($tutorName)) ?: ['TU'];
$initials = strtoupper(
    substr($nameParts[0], 0, 1) .
    (count($nameParts) > 1 ? substr($nameParts[count($nameParts) - 1], 0, 1) : '')
);

$avatarUrl = peerlearn_get_avatar_url($tutorId, '../uploads/avatars/');
$subjectsList = getSubjects($conn);
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PeerLearn | Manage Tutor Profile</title>
    <link
        href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;700&family=Manrope:wght@700;800&display=swap"
        rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/student.css">
    <link rel="stylesheet" href="../assets/css/tutor-profile.css">
    <link rel="stylesheet" href="../assets/css/dark-mode.css">
    <style>
        .sec1-edit-btn {
            background: #ffffff;
            color: #0f172a;
            border: 1px solid #dbe4f0;
            border-radius: 10px;
            padding: 8px 18px;
            font-family: inherit;
            font-size: 13px;
            font-weight: 700;
            line-height: 1.2;
            cursor: pointer;
            box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
            transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease;
        }

        .sec1-edit-btn:hover {
            background: #f8fafc;
            border-color: #cbd5e1;
        }

        .sec1-edit-btn[aria-pressed="true"] {
            background: #f8fafc;
            border-color: #93c5fd;
            color: #1d4ed8;
        }

        [data-edit]:not([readonly]) {
            background-color: #ffffff;
            border-color: #3b82f6;
            box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.12);
        }

        #profileForm .subj-slider-wrap {
            display: flex !important;
            align-items: center !important;
            gap: 10px !important;
            width: 100%;
            overflow: hidden;
        }

        #profileForm #subjectsGrid.subj-3-grid {
            display: flex !important;
            flex-direction: row !important;
            flex-wrap: nowrap !important;
            align-items: stretch !important;
            gap: 14px !important;
            overflow-x: auto !important;
            scroll-snap-type: x mandatory;
            scroll-behavior: smooth;
            scrollbar-width: none;
            flex: 1 1 0% !important;
            min-width: 0 !important;
            padding: 4px 2px;
        }

        #profileForm #subjectsGrid.subj-3-grid::-webkit-scrollbar {
            display: none;
        }

        #profileForm #subjectsGrid .subj-box-card {
            flex: 0 0 calc((100% - 28px) / 3) !important;
            width: calc((100% - 28px) / 3) !important;
            min-width: calc((100% - 28px) / 3) !important;
            max-width: calc((100% - 28px) / 3) !important;
        }

        #profileForm #subjectsGrid .subj-bottom-tags {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
        }

        #profileForm .subj-arrow {
            width: 34px;
            height: 34px;
            border-radius: 50%;
            border: 1px solid #cbd5e1;
            background: #ffffff;
            color: #0f172a;
            font-size: 18px;
            line-height: 1;
            cursor: pointer;
            flex: 0 0 34px;
            display: grid;
            place-items: center;
        }

        #profileForm #subjectsGrid.subj-3-grid {
            display: grid !important;
            grid-auto-flow: column !important;
            grid-auto-columns: calc((100% - 28px) / 3) !important;
            grid-template-columns: none !important;
            overflow-x: auto !important;
            overflow-y: hidden !important;
            gap: 14px !important;
            scroll-snap-type: x mandatory;
            scroll-behavior: smooth;
            scrollbar-width: none;
            width: 100% !important;
            min-width: 0 !important;
            max-width: 100% !important;
        }

        #profileForm #subjectsGrid.subj-3-grid>.subj-box-card {
            width: 100% !important;
            min-width: 0 !important;
            max-width: 100% !important;
            scroll-snap-align: start;
        }

        #profileForm .subj-arrow {
            width: 40px !important;
            height: 40px !important;
            border-radius: 12px !important;
            border: 1px solid #cbd5e1 !important;
            background: #ffffff !important;
            color: #0f172a !important;
            font-size: 18px !important;
            font-weight: 600 !important;
            line-height: 1 !important;
            cursor: pointer !important;
            flex: 0 0 40px !important;
            display: grid !important;
            place-items: center !important;
            box-shadow: 0 1px 3px rgba(15, 23, 42, 0.08) !important;
        }

        #profileForm .subj-arrow:hover {
            background: #f8fafc !important;
            border-color: #94a3b8 !important;
        }

        .gallery-slider-wrap.has-arrows {
            display: grid;
            grid-template-columns: auto minmax(0, 1fr) auto;
            align-items: center;
            gap: 12px;
            width: 100%;
            min-width: 0;
        }

        .gallery-slider-wrap.has-arrows>#galleryCardsGrid.gallery-track {
            display: grid !important;
            grid-auto-flow: column !important;
            grid-auto-columns: calc((100% - 28px) / 3) !important;
            grid-template-columns: none !important;
            gap: 14px !important;
            overflow-x: auto !important;
            overflow-y: hidden !important;
            scroll-snap-type: x mandatory;
            scroll-behavior: smooth;
            scrollbar-width: none;
            min-width: 0;
        }

        .gallery-slider-wrap.has-arrows>#galleryCardsGrid.gallery-track::-webkit-scrollbar {
            display: none;
        }

        .gallery-slider-wrap.has-arrows>#galleryCardsGrid.gallery-track>.gal-item-card {
            min-width: 0;
            scroll-snap-align: start;
        }

        .gallery-arrow {
            width: 36px;
            height: 40px;
            border-radius: 14px;
            border: 1px solid rgba(148, 163, 184, 0.25);
            background: #fcfdfe;
            color: #334155;
            font-size: 16px;
            font-weight: 500;
            line-height: 1;
            cursor: pointer;
            display: grid;
            place-items: center;
            padding: 0;
            box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
            transition: background-color 0.16s ease, border-color 0.16s ease, color 0.16s ease;
        }

        .gallery-arrow:hover,
        .gallery-arrow:focus-visible {
            background: #f1f5f9;
            border-color: rgba(148, 163, 184, 0.45);
            color: #0f172a;
            outline: none;
        }

        /* This is for the icon inside the profile information */
        .sec-box-icon {
            width: 36px;
            height: 36px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: #eaf2ff;
            color: #3974d6;
            border-radius: 10px;
            flex-shrink: 0;
        }

        .sec-box-icon svg {
            width: 21px;
            height: 21px;
        }

        /* This is for the icon inside tutoring information & operational settings*/
        .sec-box-icon {
            width: 36px;
            height: 36px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: #eaf2ff;
            color: #3974d6;
            border-radius: 10px;
            flex-shrink: 0;
        }

        .sec-box-icon svg {
            width: 21px;
            height: 21px;
        }

        /* This is for the icon inside teaching gallery management*/
        .sec-box-icon svg {
            width: 21px;
            height: 21px;
            display: block;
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
            <a href="profile.php" class="active"><i>☺</i>Manage Tutor Profile</a>
            <a href="schedule.php"><i>◷</i>Manage Schedule</a>
            <a href="bookings.php"><i>▤</i>Manage Bookings</a>
            <a href="attendance.php"><i>✓</i>Attendance Management</a>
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
                            <?= htmlspecialchars(preg_replace('/^ID\s*#?\s*/i', 'ID # ', trim((string) $tutorMatric)), ENT_QUOTES, 'UTF-8') ?>
                            • Peer Tutor Active
                        </small>
                    </div>
                </div>
            </div>
        </header>

        <main class="prof-page">
            <div class="prof-top-head">
                <div>
                    <small class="eyebrow">TUTOR ACCOUNT MANAGEMENT</small>
                    <h1>Manage Tutor Profile</h1>
                    <p>Update and configure your public profile, subject offerings, tutoring rates, and teaching
                        gallery.</p>
                </div>

                <span class="prof-active-pill">
                    <span class="prof-active-dot"></span>
                    Peer Tutor Active
                </span>
            </div>

            <?php if ($message !== ''): ?>
                <div class="card"
                    style="padding:12px 16px;margin-bottom:14px;border-left:4px solid <?= $isError ? '#dc2626' : '#16a34a' ?>;">
                    <?= htmlspecialchars($message) ?>
                </div>
            <?php endif; ?>

            <form id="profileForm" method="post" enctype="multipart/form-data" class="prof-page">
                <input type="hidden" name="action" value="save_profile">

                <!-- SECTION 1 -->
                <section class="card" id="section1Card">
                    <div class="sec-hdr">
                        <div class="sec-hdr-left">
                            <span class="sec-box-icon">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"
                                    stroke-linecap="round" stroke-linejoin="round">

                                    <circle cx="10" cy="7" r="4" />
                                    <path d="M3 21v-2a7 7 0 0 1 14 0v2" />

                                    <circle cx="19" cy="17" r="4" fill="#3974D6" stroke="none" />
                                    <path d="m17.5 18.5 3-3" stroke="white" stroke-width="1.8" />
                                    <path d="m17 19 0.5-1.5 3  -3" stroke="white" />
                                </svg>
                            </span>
                            <div>
                                <small class="eyebrow">SECTION 1</small>
                                <h2>Profile Information</h2>
                            </div>
                        </div>

                        <button type="button" class="sec1-edit-btn" id="edit" aria-pressed="false">Edit Profile</button>
                    </div>

                    <div class="sec1-layout">
                        <div class="left-avatar-col">
                            <div class="big-avatar-frame" id="bigAvatarFrame">
                                <?php if ($avatarUrl !== null): ?>
                                    <img src="<?= htmlspecialchars($avatarUrl) ?>" alt="<?= htmlspecialchars($tutorName) ?>"
                                        style="width:100%;height:100%;object-fit:cover;border-radius:inherit;">
                                <?php else: ?>
                                    <div class="big-avatar-glyph">
                                        <?= htmlspecialchars($initials) ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                            <label class="btn-upload-photo" for="photoIn">↑ Upload Photo</label>
                            <input type="file" id="photoIn" name="photo"
                                accept="image/png,image/jpeg,image/jpg,.png,.jpg,.jpeg" hidden>
                            <div class="photo-hint-txt">PNG or JPG · Maximum 5 MB</div>
                            <span class="tutor-id-tag">ID:
                                <?= htmlspecialchars($tutorMatric) ?>
                            </span>
                        </div>

                        <div class="right-fields-col">
                            <div class="two-col-row">
                                <label class="field-lbl">
                                    Full Name
                                    <input type="text" name="full_name" value="<?= htmlspecialchars($tutorName) ?>"
                                        readonly data-edit required>
                                </label>
                                <label class="field-lbl">
                                    Faculty
                                    <input type="text" name="faculty" value="<?= htmlspecialchars($facultyVal) ?>"
                                        readonly data-edit>
                                </label>
                            </div>

                            <div class="two-col-row">
                                <label class="field-lbl">
                                    Course / Programme
                                    <input type="text" name="programme" value="<?= htmlspecialchars($programmeVal) ?>"
                                        readonly data-edit>
                                </label>
                                <label class="field-lbl">
                                    Phone Number
                                    <input type="text" name="phone" value="<?= htmlspecialchars($phoneVal) ?>" readonly
                                        data-edit>
                                </label>
                            </div>

                            <label class="field-lbl">
                                About Me / Tutor Statement
                                <textarea name="statement" readonly
                                    data-edit><?= htmlspecialchars($statementVal, ENT_QUOTES, 'UTF-8') ?></textarea>
                            </label>

                            <label class="field-lbl">
                                Academic Background
                                <textarea name="academic_background" readonly
                                    data-edit><?= htmlspecialchars($academicBgVal, ENT_QUOTES, 'UTF-8') ?></textarea>
                            </label>

                            <label class="field-lbl">
                                Relevant Teaching Experience
                                <textarea name="teaching_experience" readonly data-edit><?= htmlspecialchars($teachingExpVal, ENT_QUOTES, 'UTF-8') ?>
                                </textarea>
                            </label>
                        </div>
                    </div>
                </section>

                <!-- SECTION 2 -->
                <section class="card">
                    <div class="sec-hdr">
                        <div class="sec-hdr-left">
                            <span class="sec-box-ico">📄</span>
                            <div>
                                <small class="eyebrow">SECTION 2</small>
                                <h2>Subjects Offered &amp; Specialisations</h2>
                            </div>
                        </div>
                        <span class="sec-pill" id="subjTotalBadge">
                            <?= count($subjectsList) ?> active offerings
                        </span>
                    </div>

                    <div class="subj-slider-wrap">
                        <button type="button" class="subj-arrow subj-prev" id="subjPrevBtn"
                            aria-label="Previous subjects">
                            < </button>
                                <div class="subj-3-grid" id="subjectsGrid">
                                    <?php if (empty($subjectsList)): ?>
                                        <p>No subjects found in database.</p>
                                    <?php else: ?>
                                        <?php foreach ($subjectsList as $sub): ?>
                                            <?php $isSubActive = true; ?>
                                            <div class="subj-box-card<?= $isSubActive ? 'is-active' : '' ?>" style="border: 1px solid 
                                <?= $isSubActive ? '#93c5fd' : '#d8dee9' ?>;
                                        border-radius: 12px; 
                                        padding:16px; 
                                        background: <?= $isSubActive ? '#f8fbff' : '#ffffff' ?>; 
                                        display: flex; 
                                        flex-direction: column; 
                                        justify-content: 
                                        space-between; 
                                        gap:10px;">
                                                <div>
                                                    <div class="subj-top-line">
                                                        <span class="subj-mini-ico">📄</span>
                                                        <span class="active-chk-lbl">Active offering</span>
                                                    </div>
                                                    <span class="subj-code-txt">
                                                        <?= htmlspecialchars($sub['subject_code']) ?>
                                                    </span>
                                                    <h3 class="subj-title-txt">
                                                        <?= htmlspecialchars($sub['subject_name']) ?>
                                                    </h3>
                                                    <p class="subj-desc-txt">Peer tutoring support for
                                                        <?= htmlspecialchars($sub['subject_name']) ?>.
                                                    </p>
                                                </div>
                                                <div class="subj-bottom-tags">
                                                    <span class="subj-mini-pill">Course module</span>
                                                    <span class="subj-mini-pill">Peer tutoring</span>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </div>
                                <button type="button" class="subj-arrow subj-next" id="subjNextBtn"
                                    aria-label="Next subjects">></button>
                    </div>
                </section>

                <!-- SECTION 3 -->
                <section class="card">
                    <div class="sec-hdr">
                        <div class="sec-hdr-left">
                            <span class="sec-box-icon">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"
                                    stroke-linecap="round" stroke-linejoin="round">

                                    <!-- Calendar -->
                                    <rect x="2.5" y="5" width="15" height="15" rx="2" />
                                    <path d="M6 3v4M14 3v4M2.5 9h15" />

                                    <!-- Calendar dates -->
                                    <path d="M6 12h1M10 12h1M6 16h1M10 16h1" />

                                    <!-- Clock badge -->
                                    <circle cx="17" cy="17" r="5" fill="#3974D6" stroke="none" />
                                    <path d="M17 14.5v2.5l1.5 1" stroke="white" />

                                </svg>
                            </span>
                            <div>
                                <small class="eyebrow">SECTION 3</small>
                                <h2>Tutoring Information &amp; Operational Settings</h2>
                            </div>
                        </div>
                    </div>

                    <div class="op-4-grid">
                        <label class="field-lbl">
                            Preferred Hourly Rate
                            <div class="rate-affix-box">
                                <span>RM</span>
                                <input type="number" name="hourly_rate" min="0" max="500" step="0.50"
                                    value="<?= htmlspecialchars((string) ($profile['hourly_rate'] ?? '18.00')) ?>">
                                <span>/ hour</span>
                            </div>
                        </label>

                        <label class="field-lbl">
                            Tutoring Duration
                            <?php $curDuration = (string) ($profile['session_duration'] ?? '60=90 minutes'); ?>
                            <select name="session_duration">
                                <option value="30–45 minutes" <?php if ($curDuration === '30-45 minutes')
                                    echo 'selected'; ?>>30-45 minutes</option>
                                <option value="45–60 minutes" <?php if ($curDuration === '45–60 minutes')
                                    echo 'selected'; ?>>45-60 minutes</option>
                                <option value="60–90 minutes" <?php if ($curDuration === '60–90 minutes')
                                    echo 'selected'; ?>>60-90 minutes</option>
                                <option value="90–120 minutes" <?php if ($curDuration === '90–120 minutes')
                                    echo 'selected'; ?>90-120 minutes</option>
                            </select>
                        </label>

                        <label class="field-lbl">
                            Designated Venue
                            <input type="text" name="venue"
                                value="<?= htmlspecialchars((string) ($profile['venue'] ?? 'Library Discussion Room')) ?>">
                        </label>

                        <label class="field-lbl">
                            Availability Mode
                            <?php $curAvailability = (string) ($profile['availability'] ?? 'In person & online'); ?>
                            <select name="availability_mode">
                                <option value="In person" <?php if ($curAvailability === 'In person')
                                    echo 'selected'; ?>>
                                    In person</option>
                                <option value="Online" <?php if ($curAvailability === 'Online')
                                    echo 'selected'; ?>>Online
                                </option>
                                <option value="In person & online" <?php if ($curAvailability === 'In person & online')
                                    echo 'selected'; ?>>In person &amp; online</option>
                            </select>
                        </label>
                    </div>
                </section>
            </form>

            <!-- SECTION 4 -->
            <section class="card">
                <div class="sec-hdr">
                    <div class="sec-hdr-left">
                        <span class="sec-box-icon">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"
                                stroke-linecap="round" stroke-linejoin="round">

                                <!-- Whiteboard -->
                                <rect x="9" y="3" width="13" height="9" rx="1.2" />
                                <path d="M12 6h7M12 8.5h5" />
                                <path d="M15.5 12v2M11 14h9" />

                                <!-- Teacher -->
                                <circle cx="5" cy="7" r="2" />
                                <path d="M2 14v-1.5a3 3 0 0 1 5.5-1.7" />
                                <path d="M6.5 10.5 10 8.5" />

                                <!-- Students -->
                                <circle cx="5" cy="18" r="1.5" />
                                <circle cx="12" cy="18" r="1.5" />
                                <circle cx="19" cy="18" r="1.5" />
                                <path d="M2.5 22v-.5a2.5 2.5 0 0 1 5 0v.5" />
                                <path d="M9.5 22v-.5a2.5 2.5 0 0 1 5 0v.5" />
                                <path d="M16.5 22v-.5a2.5 2.5 0 0 1 5 0v.5" />

                            </svg>
                        </span>
                        <div>
                            <small class="eyebrow">SECTION 4</small>
                            <h2>Teaching Gallery Management</h2>
                        </div>
                    </div>
                    <span class="sec-pill" id="galCountBadge"><?= count($galleryItems) ?> gallery items</span>
                </div>

                <form class="gal-upload-strip" id="galleryForm">
                    <span class="sec-box-ico">↑</span>
                    <div>
                        <b>Upload a new teaching image</b>
                        <small>Add a caption before publishing it to your public tutor gallery.</small>
                    </div>

                    <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
                        <input type="text" class="gal-caption-in" id="galCaptionInput"
                            placeholder="Image caption, e.g. Peer study session" style="flex:1;min-width:220px;">
                        <input type="file" id="galFileInput" accept="image/png,image/jpeg,image/webp" hidden>
                        <button type="button" class="btn ghost sm" id="browseGalBtn">Browse Image</button>
                    </div>

                    <button type="submit" class="btn-add-gal-soft" id="addGalBtn">↑ Add to Gallery</button>
                </form>

                <?php $hasGalSlider = is_array($galleryItems) && count($galleryItems) > 3; ?>
                <div class="gallery-slider-wrap <?= $hasGalSlider ? 'has-arrows' : 'is-static' ?>">
                    <?php if ($hasGalSlider): ?>
                        <button type="button" class="gallery-arrow gallery-prev" id="galPrevBtn"
                            aria-label="Previous gallery items">
                            < </button>
                            <?php endif; ?>

                            <div class="gal-3-grid gallery-track" id="galleryCardsGrid">
                                <?php foreach ($galleryItems as $gal): ?>
                                    <?php
                                    $gid = (int) ($gal['gallery_id'] ?? 0);
                                    $cap = (string) ($gal['caption'] ?? '');
                                    if ($cap === '') {
                                        $cap = 'Teaching gallery image';
                                    }
                                    $path = (string) ($gal['image_path'] ?? '');
                                    $fileLabel = basename($path);
                                    ?>
                                    <div class="gal-item-card" data-gallery-id="<?= $gid ?>">
                                        <div class="gal-preview-box">
                                            <?php if ($path !== ''): ?>
                                                <img src="<?= htmlspecialchars($path, ENT_QUOTES, 'UTF-8') ?>"
                                                    alt="<?= htmlspecialchars($cap, ENT_QUOTES, 'UTF-8') ?>"
                                                    style="width:100%;max-height:140px;object-fit:cover;border-radius:8px;">
                                            <?php endif; ?>
                                        </div>
                                        <div class="gal-cap-bar">
                                            <span><?= htmlspecialchars($cap, ENT_QUOTES, 'UTF-8') ?></span>
                                            <button type="button" class="gal-del-x" aria-label="Remove image"
                                                data-gallery-id="<?= $gid ?>">X</button>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>

                            <?php if ($hasGalSlider): ?>
                                <button type="button" class="gallery-arrow gallery-next" id="galNextBtn"
                                    aria-label="Next gallery items">></button>
                            <?php endif; ?>
                </div>
            </section>

            <footer>
                &copy; 2026 PeerLearn · Universiti Malaysia Pahang Al-Sultan Abdullah (UMPSA)
            </footer>
        </main>
    </div>

    <div class="toast" role="status"></div>

    <script>
        document.addEventListener("DOMContentLoaded", function () {
            const grid = document.getElementById("subjectsGrid");
            const prev = document.getElementById("subjPrevBtn");
            const next = document.getElementById("subjNextBtn");
            if (grid && prev && next) {
                const step = () => grid.clientWidth + 14;
                prev.addEventListener("click", () => {
                    grid.scrollBy({
                        left: -step(),
                        behavior: "smooth"
                    });
                });
                next.addEventListener("click", () => {
                    grid.scrollBy({
                        left: step(),
                        behavior: "smooth"
                    });
                });
            }

            const editBtn = document.getElementById("edit");
            const section1 = document.getElementById("section1Card");
            const form = document.getElementById("profileForm");
            if (!editBtn || !section1 || !form) return;

            const editableFields = Array.from(section1.querySelectorAll("[data-edit]"));
            let isEditing = false;

            function setEditMode(editing) {
                isEditing = editing;
                editBtn.textContent = editing ? "Done" : "Edit Profile";
                editBtn.setAttribute("aria-pressed", editing ? "true" : "false");

                editableFields.forEach(function (el) {
                    el.readOnly = !editing;
                });

                if (editing && editableFields.length > 0) {
                    editableFields[0].focus();
                }
            }

            editBtn.addEventListener("click", function () {
                if (!isEditing) {
                    setEditMode(true);
                } else {
                    setEditMode(false);
                    if (typeof form.requestSubmit === "function") {
                        form.requestSubmit();
                    } else {
                        form.submit();
                    }
                }
            });
        });

        const galGrid = document.getElementById("galleryCardsGrid");
        const galPrev = document.getElementById("galPrevBtn");
        const galNext = document.getElementById("galNextBtn");
        if (galGrid && galPrev && galNext) {
            const galStep = () => galGrid.clientWidth + 14;
            galPrev.addEventListener("click", () => {
                galGrid.scrollBy({
                    left: -galStep(),
                    behavior: "smooth"
                });
            });
            galNext.addEventListener("click", () => {
                galGrid.scrollBy({
                    left: galStep(),
                    behavior: "smooth"
                });
            });
        }
    </script>

    <script src="../assets/js/tutor_profile.js" defer></script>
    <script src="../assets/js/darkmode.js"></script>
</body>

</html>