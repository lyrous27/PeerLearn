<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../config/db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit();
}

$userId = (int) $_SESSION['user_id'];
$stmt = $conn->prepare("SELECT user_id, role, contact_info, full_name, matric_no, faculty, programme, semester, phone, profile_photo FROM user_profiles WHERE user_id = ? LIMIT 1");
$stmt->bind_param("i", $userId);
$stmt->execute();
$result = $stmt->get_result();
$profile = $result->fetch_assoc();
$stmt->close();

if (!$profile) {
    header("Location: ../login.php");
    exit();
}

$role = strtolower(trim($profile['role'] ?? ''));

if ($role !== 'student') {
    if ($role === 'tutor') {
        header("Location: ../tutor/dashboard.php");
        exit();
    }
    if ($role === 'admin') {
        header("Location: ../admin/dashboard.php");
        exit();
    }
    header("Location: ../login.php");
    exit();
}

$subjects = [];
$subjStmt = $conn->prepare("SELECT subject_id, subject_code, subject_name FROM subject WHERE UPPER(TRIM(status)) = 'ACTIVE' ORDER BY subject_name ASC");
if ($subjStmt) {
    $subjStmt->execute();
    $subjRes = $subjStmt->get_result();
    while ($row = $subjRes->fetch_assoc()) {
        $subjects[] = $row;
    }
    $subjStmt->close();
}

$sql = "SELECT ba.booking_id, ba.booking_status, ba.attendance_status,
               st.date AS session_date, st.time AS start_time,
               st.end_time, st.venue, s.subject_code, s.subject_name,
               u.full_name AS tutor_name,
               st.subject_id
        FROM booking_attendance ba
        INNER JOIN subject_timeslots st ON ba.slot_id = st.slot_id
        INNER JOIN subject s ON st.subject_id = s.subject_id
        LEFT JOIN user_profiles u ON st.tutor_id = u.user_id
        WHERE ba.student_id = ?
        ORDER BY ba.booking_id DESC";

$bookingStmt = $conn->prepare($sql);
$bookingStmt->bind_param("i", $userId);
$bookingStmt->execute();
$bookings = $bookingStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$bookingStmt->close();


$totalBookings = count($bookings);
$completedSessions = 0;
$completedThisMonth = 0;
$presentCount = 0;
$recordedAttendance = 0;
$upcomingSessions = [];

foreach ($bookings as $booking) {
    $status = strtoupper(trim($booking['booking_status']));
    $attendance = strtoupper(trim($booking['attendance_status']));
    $sessionStart = strtotime($booking['session_date'] . ' ' . $booking['start_time']);

    if ($status === 'COMPLETED') {
        $completedSessions++;

        if (substr($booking['session_date'], 0, 7) === date('Y-m')) {
            $completedThisMonth++;
        }

        if (in_array($attendance, ['PRESENT', 'ATTENDED', 'VERIFIED', 'ABSENT', 'NOT ATTENDED'], true)) {
            $recordedAttendance++;
            if (in_array($attendance, ['PRESENT', 'ATTENDED', 'VERIFIED'], true)) {
                $presentCount++;
            }
        }
    }

    if (
        $sessionStart !== false && $sessionStart >= time() &&
        in_array($status, ['PENDING', 'CONFIRMED', 'BOOKED'], true)
    ) {
        $upcomingSessions[] = $booking;
    }


}


usort($upcomingSessions, function ($a, $b) {
    return strcmp(
        $a['session_date'] . ' ' . $a['start_time'],
        $b['session_date'] . ' ' . $b['start_time']
    );
});

$upcomingCount = count($upcomingSessions);
$nextSession = 'No upcoming sessions';

if ($upcomingCount > 0) {
    $next = $upcomingSessions[0];
    $nextSession = 'Next session ' . date('d M Y', strtotime($next['session_date'])) .
        ', ' . date('h:i A', strtotime($next['start_time']));
}

$attendanceText = $recordedAttendance > 0
    ? round(($presentCount / $recordedAttendance) * 100) . '% attendance rate'
    : 'No recorded attendance yet';

if (empty($_SESSION['dashboard_prep_token'])) {
    $_SESSION['dashboard_prep_token'] = bin2hex(random_bytes(32));
}
$prepMessage = (string) ($_SESSION['dashboard_prep_flash'] ?? '');
unset($_SESSION['dashboard_prep_flash']);
$prepError = '';
$prepMemo = '';
$prepTitle = '';
$prepSubject = 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_prep'])) {
    $prepSubject = (int) ($_POST['prep_subject_id'] ?? 0);
    $prepMemo = trim((string) ($_POST['memo'] ?? ''));
    $prepTitle = trim((string) ($_POST['material_title'] ?? ''));
    $file = $_FILES['material_file'] ?? null;
    $hasFile = $file && (int) $file['error'] !== UPLOAD_ERR_NO_FILE;
    $subjectIds = array_map('intval', array_column($subjects, 'subject_id'));

    if (!hash_equals($_SESSION['dashboard_prep_token'], (string) ($_POST['prep_token'] ?? ''))) {
        $prepError = 'Please refresh the page and try again.';
    } elseif (!in_array($prepSubject, $subjectIds, true)) {
        $prepError = 'Please select a subject.';
    } elseif (strlen($prepTitle) > 240) {
        $prepError = 'Please enter a shorter material title.';
    } elseif (!$hasFile && $prepMemo === '') {
        $prepError = 'Please attach a file or enter a memo.';
    } elseif (strlen($prepMemo) > 8000) {
        $prepError = 'Please keep your memo under 8,000 bytes.';
    } elseif (
        $hasFile && ((int) $file['error'] !== UPLOAD_ERR_OK
            || (int) $file['size'] <= 0 || (int) $file['size'] > 5 * 1024 * 1024
            || !is_uploaded_file($file['tmp_name']))
    ) {
        $prepError = 'Upload failed. Choose a file up to 5 MB.';
    } else {
        $allowedTypes = [
            'pdf' => ['application/pdf'],
            'doc' => ['application/msword', 'application/x-ole-storage', 'application/CDFV2'],
            'ppt' => ['application/vnd.ms-powerpoint', 'application/x-ole-storage', 'application/CDFV2'],
            'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
            'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/zip'],
            'png' => ['image/png'],
            'jpg' => ['image/jpeg'],
            'jpeg' => ['image/jpeg'],
            'txt' => ['text/plain']
        ];
        $originalName = $hasFile ? basename(str_replace('\\', '/', (string) $file['name'])) : '';
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

        if ($hasFile && !class_exists('finfo')) {
            $prepError = 'File uploads need the PHP fileinfo extension.';
        } elseif (
            $hasFile && (!isset($allowedTypes[$ext]) ||
                !in_array((new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']), $allowedTypes[$ext], true))
        ) {
            $prepError = 'Unsupported file type. Use PDF, Word, PowerPoint, JPG, PNG or TXT.';
        } else {
            $relativeDir = 'uploads/materials/student_' . $userId;
            $absoluteDir = dirname(__DIR__) . '/' . $relativeDir;
            $savedFiles = [];
            $transactionStarted = false;

            try {
                if (!is_dir($absoluteDir) && !mkdir($absoluteDir, 0775, true) && !is_dir($absoluteDir)) {
                    throw new RuntimeException('Could not create material folder.');
                }

                if (!$conn->begin_transaction()) {
                    throw new RuntimeException('Could not start save.');
                }
                $transactionStarted = true;
                $insert = $conn->prepare(
                    "INSERT INTO learning_materials
                     (tutor_id, student_id, subject_id, source_type, title, description,
                      file_name, stored_path, file_type, file_size_bytes)
                     VALUES (NULL, ?, ?, 'STUDENT_UPLOAD', ?, ?, ?, ?, ?, ?)"
                );
                $description = 'Session Preparation';

                if ($hasFile) {
                    $fileName = substr(preg_replace('/[^A-Za-z0-9_-]/', '_', pathinfo($originalName, PATHINFO_FILENAME)), 0, 120) . '.' . $ext;
                    $title = $prepTitle !== '' ? $prepTitle : pathinfo($fileName, PATHINFO_FILENAME);
                    $storedPath = $relativeDir . '/' . bin2hex(random_bytes(12)) . '.' . $ext;
                    $absolutePath = dirname(__DIR__) . '/' . $storedPath;
                    if (!move_uploaded_file($file['tmp_name'], $absolutePath)) {
                        throw new RuntimeException('Could not save attachment.');
                    }
                    $savedFiles[] = $absolutePath;
                    $fileType = strtoupper($ext);
                    $size = (int) filesize($absolutePath);
                    $insert->bind_param(
                        'iisssssi',
                        $userId,
                        $prepSubject,
                        $title,
                        $description,
                        $fileName,
                        $storedPath,
                        $fileType,
                        $size
                    );
                    if (!$insert->execute()) {
                        throw new RuntimeException('Could not record attachment.');
                    }
                }

                if ($prepMemo !== '') {
                    $title = $prepTitle !== '' ? $prepTitle . ($hasFile ? ' - memo' : '') : 'Study memo';
                    $fileName = 'study_memo_' . date('Ymd_His') . '.txt';
                    $storedPath = $relativeDir . '/' . bin2hex(random_bytes(12)) . '.txt';
                    $absolutePath = dirname(__DIR__) . '/' . $storedPath;
                    $savedFiles[] = $absolutePath;
                    if (file_put_contents($absolutePath, $prepMemo, LOCK_EX) === false) {
                        throw new RuntimeException('Could not save memo.');
                    }
                    $fileType = 'TXT';
                    $size = strlen($prepMemo);
                    $insert->bind_param(
                        'iisssssi',
                        $userId,
                        $prepSubject,
                        $title,
                        $description,
                        $fileName,
                        $storedPath,
                        $fileType,
                        $size
                    );
                    if (!$insert->execute()) {
                        throw new RuntimeException('Could not record memo.');
                    }
                }

                $insert->close();
                if (!$conn->commit()) {
                    throw new RuntimeException('Could not complete save.');
                }
                $_SESSION['dashboard_prep_flash'] = 'Material added to your Learning Materials.';
                header('Location: dashboard.php#study-prep');
                exit;
            } catch (Throwable $e) {
                if ($transactionStarted) {
                    $conn->rollback();
                }
                foreach ($savedFiles as $savedFile) {
                    if (is_file($savedFile)) {
                        unlink($savedFile);
                    }
                }
                error_log('PeerLearn Study Prep: ' . $e->getMessage());
                $prepError = 'Unable to save your study material. Please try again.';
            }
        }
    }
}

$materialSql = "
    SELECT lm.material_id, lm.title, lm.description, lm.file_name,
           lm.stored_path, lm.file_type, lm.source_type,
           s.subject_code, s.subject_name
    FROM learning_materials lm
    JOIN subject s ON s.subject_id = lm.subject_id
    WHERE lm.student_id = ?
       OR (lm.student_id IS NULL
           AND (lm.source_type = 'TUTOR_UPLOAD' OR lm.tutor_id IS NOT NULL)
           AND EXISTS (
               SELECT 1 FROM student_subjects ss
               WHERE ss.user_id = ? AND ss.subject_id = lm.subject_id
           ))
    ORDER BY lm.created_at DESC, lm.material_id DESC
";
$materialStmt = $conn->prepare($materialSql);
$materialStmt->bind_param('ii', $userId, $userId);
$materialStmt->execute();
$materials = $materialStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$materialStmt->close();

function dashEscape($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function dashInitials($name): string
{
    $words = preg_split('/\s+/', trim((string) $name), -1, PREG_SPLIT_NO_EMPTY);
    if (!$words)
        return 'ST';
    return strtoupper(substr($words[0], 0, 1) .
        (count($words) > 1 ? substr($words[1], 0, 1) : substr($words[0], 1, 1)));
}

function dashTime($session): string
{
    $time = date('h:i A', strtotime($session['start_time']));
    if (!empty($session['end_time'])) {
        $time .= ' – ' . date('h:i A', strtotime($session['end_time']));
    }
    return $time;
}

function dashStatus($status): string
{
    return ucwords(strtolower(str_replace('_', ' ', trim((string) $status))));
}

function dashBookingLink($bookingId): string
{
    return 'bookings.php?booking_id=' . (int) $bookingId . '#printDetailsCard';
}

function dashMaterialExists($storedPath): bool
{
    $root = realpath(dirname(__DIR__) . '/uploads/materials');
    if (!$root)
        return false;
    $path = realpath(dirname(__DIR__) . '/' . ltrim((string) $storedPath, '/\\'));
    return $path !== false && is_file($path) &&
        strpos(strtolower($path), strtolower($root . DIRECTORY_SEPARATOR)) === 0;
}


$availableMaterials = array_values(array_filter($materials, function ($material) {
    return dashMaterialExists($material['stored_path']);
}));
$materialCount = count($availableMaterials);
$dashboardMaterials = array_slice($availableMaterials, 0, 3);

$dashboardName = trim((string) ($profile['full_name'] ?? '')) ?: 'Student';
$firstName = preg_split('/\s+/', $dashboardName)[0];
$next = $upcomingSessions[0] ?? null;
if ($prepSubject === 0 && $next) {
    $prepSubject = (int) $next['subject_id'];
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PeerLearn | Student Dashboard</title>
    <link
        href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@600;700;800&display=swap"
        rel="stylesheet">

    <link rel="stylesheet"
        href="../assets/css/student.css?v=<?= (int) (is_file(__DIR__ . '/../assets/css/student.css') ? filemtime(__DIR__ . '/../assets/css/student.css') : 0) ?>">
        <link rel="stylesheet" href="../assets/css/dark-mode.css">

</head>

<body class="student-dashboard">
    <aside class="side">
        <div class="brand"><img src="../assets/images/logo.jpeg" alt="PeerLearn"></div>
        <small>STUDENT NAVIGATION</small>
        <nav>
            <a href="dashboard.php" class="active"><i>▦</i>Student Dashboard</a>
            <a href="tutor-profile.php"><i>♙</i>Tutor Profile</a>
            <a href="schedule.php"><i>◷</i>Available Schedule</a>
            <a href="bookings.php"><i>▤</i>My Bookings</a>
            <a href="payment.php"><i>▯</i>My Payment</a>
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
        <?php
        $hideHeaderSearch = true;
        require_once __DIR__ . '/../includes/student_header.php';
        ?>

        <main>
            <div class="title dash-intro">
                <div>
                    <small class="eyebrow">STUDENT PORTAL / DASHBOARD</small>
                    <h1>Your next chapter starts here.</h1>
                    <p>Welcome back, <?= dashEscape($firstName) ?>. A little progress, every day.</p>
                </div>
                <div class="dash-term">
                    <span class="dash-term-icon"></span>
                    <div>
                        <small class="dash-term-label">ACADEMIC TERM</small>
                        <b>Semester <?= dashEscape(($profile['semester'] ?? '') ?: '—') ?>, 2026/2027</b>
                        <small>Universiti Malaysia Pahang Al-Sultan Abdullah</small>
                    </div>
                </div>
            </div>

            <div class="grid c3 dash-stats">
                <div class="card stat">
                    <i class="blue" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="18"
                            height="18">
                            <rect x="3" y="4" width="18" height="18" rx="2" />
                            <line x1="16" y1="2" x2="16" y2="6" />
                            <line x1="8" y1="2" x2="8" y2="6" />
                            <line x1="3" y1="10" x2="21" y2="10" />
                            <circle cx="8" cy="14" r="1" fill="currentColor" stroke="none" />
                            <circle cx="12" cy="14" r="1" fill="currentColor" stroke="none" />
                            <circle cx="16" cy="14" r="1" fill="currentColor" stroke="none" />
                            <circle cx="8" cy="18" r="1" fill="currentColor" stroke="none" />
                            <circle cx="12" cy="18" r="1" fill="currentColor" stroke="none" />
                        </svg>
                    </i>
                    <div><small>Total
                            bookings</small><strong><?= $totalBookings ?></strong><small><?= $completedThisMonth ?>
                            completed this month</small></div>
                </div>
                <div class="card stat">
                    <i class="amber" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                            stroke-linecap="round" stroke-linejoin="round" width="18" height="18">
                            <circle cx="12" cy="12" r="9" />
                            <polyline points="12 7 12 12 15.5 14" />
                        </svg>
                    </i>
                    <div><small>Upcoming
                            sessions</small><strong><?= $upcomingCount ?></strong><small><?= $upcomingCount ? 'Your next step is already planned' : 'No upcoming sessions yet' ?></small>
                    </div>
                </div>
                <div class="card stat">
                    <i class="green" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                            stroke-linecap="round" stroke-linejoin="round" width="18" height="18">
                            <circle cx="12" cy="12" r="9" />
                            <polyline points="8.5 12.2 10.8 14.5 15.5 9.5" />
                        </svg>
                    </i>
                    <div><small>Completed
                            sessions</small><strong><?= $completedSessions ?></strong><small><?= dashEscape($attendanceText) ?></small>
                    </div>
                </div>
            </div>

            <!-- Next upcoming session -->
            <section class="card dash-next">
                <?php if ($next): ?>
                    <div>
                        <small class="eyebrow">● UP NEXT ·
                            <?= dashEscape(strtoupper(date('d M Y', strtotime($next['session_date'])))) ?></small>
                        <h2>A clearer understanding of <?= dashEscape($next['subject_name']) ?>.</h2>
                        <p>Get ready for your next session with <?= dashEscape($next['tutor_name'] ?: 'your tutor') ?>.</p>
                        <div class="dash-next-meta">
                            <small>◷ &nbsp; <?= dashEscape(dashTime($next)) ?></small>
                            <small>♧ &nbsp; <?= dashEscape($next['venue'] ?: 'Venue to be confirmed') ?></small>
                        </div>
                    </div>
                    <div class="dash-next-actions">
                        <span class="tag <?= strtoupper($next['booking_status']) === 'PENDING' ? 'amber' : 'green' ?>">●
                            <?= dashEscape(dashStatus($next['booking_status'])) ?></span>
                        <a class="btn" href="<?= dashEscape(dashBookingLink($next['booking_id'])) ?>">View my booking &nbsp;
                            ›</a>
                    </div>
                <?php else: ?>
                    <div><small class="eyebrow">● UP NEXT</small>
                        <h2>Your next session is waiting to be planned.</h2>
                        <p>Explore the available schedule to find a tutoring session.</p>
                    </div>
                    <div class="dash-next-actions"><a class="btn" href="schedule.php">Explore schedule &nbsp; ›</a></div>
                <?php endif; ?>
            </section>

            <div class="dash-material-grid">
                <section class="card dash-materials">
                    <div class="dash-card-head">
                        <div>
                            <h2>My Learning Materials</h2><span class="dash-count"><?= $materialCount ?>
                                resources</span>
                        </div>
                        <span class="dash-card-icon" aria-hidden="true">▣</span>
                    </div>
                    <div class="dash-card-body">
                        <small class="eyebrow">A LITTLE PREPARATION GOES A LONG WAY</small>
                        <p>Your revision packs and practice guides, all in one place.</p>
                        <div class="dash-material-list">
                            <?php if (!$dashboardMaterials): ?>
                                <p class="dash-empty">No learning materials available yet.</p>
                            <?php endif; ?>
                            <?php foreach ($dashboardMaterials as $material):
                                $ext = strtolower(pathinfo($material['file_name'], PATHINFO_EXTENSION));
                                $type = strtoupper($material['file_type'] ?: $ext ?: 'FILE');
                                $fileAvailable = dashMaterialExists($material['stored_path']);
                                $previewable = in_array($ext, ['pdf', 'png', 'jpg', 'jpeg'], true);
                                $link = 'attendance.php?download_material=' . (int) $material['material_id'];
                                ?>
                                <article class="dash-material">
                                    <div class="dash-file-icon" aria-label="<?= dashEscape($type) ?> file">
                                        <span class="dash-file-paper"></span><span
                                            class="dash-file-type"><?= dashEscape($type) ?></span>
                                    </div>
                                    <div class="dash-material-info">
                                        <b><?= dashEscape($material['title']) ?></b>
                                        <small><?= dashEscape($material['subject_code'] . ' · ' . $material['subject_name']) ?></small>
                                        <small><?= dashEscape($material['description'] ?: ($material['source_type'] === 'STUDENT_UPLOAD' ? 'Your study material' : 'Tutor resource')) ?></small>
                                    </div>
                                    <div class="dash-file-actions">
                                        <?php if ($fileAvailable): ?>
                                            <?php if ($previewable): ?><a class="btn ghost dash-preview"
                                                    href="<?= dashEscape($link) ?>" target="_blank"
                                                    rel="noopener">Preview</a><?php endif; ?>
                                            <a class="dash-download" href="<?= dashEscape($link . '&dl=1') ?>">⇩ &nbsp;
                                                Download</a>
                                        <?php else: ?><small>File unavailable</small><?php endif; ?>
                                    </div>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <div class="dash-card-foot">
                        <small><span class="dash-check">✓</span> Resources for your selected subjects.</small>
                        <a href="attendance.php#mat">VIEW REPOSITORY &nbsp; ›</a>
                    </div>
                </section>

                <section class="card dash-prepare" id="study-prep">
                    <div class="dash-card-head">
                        <h2>Prepare for Your Session</h2>
                        <span class="dash-count">Draft</span>
                    </div>
                    <div class="dash-card-body">
                        <p>Bring your questions. Share a resource. Make the most of your time together.</p>
                        <?php if ($prepMessage !== ''): ?>
                            <p class="dash-message green" role="status"><?= dashEscape($prepMessage) ?></p><?php endif; ?>
                        <?php if ($prepError !== ''): ?>
                            <p class="dash-message red" role="alert"><?= dashEscape($prepError) ?></p><?php endif; ?>
                        <form method="post" enctype="multipart/form-data" class="dash-prep-form">
                            <input type="hidden" name="prep_token"
                                value="<?= dashEscape($_SESSION['dashboard_prep_token']) ?>">
                            <label>Material title
                                <input type="text" name="material_title" maxlength="120"
                                    placeholder="Enter a material title" value="<?= dashEscape($prepTitle) ?>">
                            </label>
                            <label>Subject
                                <select name="prep_subject_id" required>
                                    <option value="">Choose a subject</option>
                                    <?php foreach ($subjects as $subj): ?>
                                        <option value="<?= (int) $subj['subject_id'] ?>" <?= $prepSubject === (int) $subj['subject_id'] ? 'selected' : '' ?>>
                                            <?= dashEscape($subj['subject_code'] . ' · ' . $subj['subject_name']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                            <label class="dash-upload" for="dashMaterialFile">
                                <span class="dash-upload-symbol">⇧</span>
                                <b id="dashFileLabel">Choose a revision pack</b>
                                <small>Upload PDF, notes or images (max 5 MB)</small>
                                <span class="dash-browse">Browse files</span>
                                <input type="file" name="material_file" id="dashMaterialFile"
                                    accept=".pdf,.doc,.docx,.ppt,.pptx,.png,.jpg,.jpeg,.txt">
                            </label>
                            <details class="dash-memo" <?= $prepMemo !== '' ? 'open' : '' ?>>
                                <summary>Add a quick memo (optional)</summary>
                                <label>Study memo
                                    <textarea name="memo" maxlength="4000"
                                        placeholder="Type questions or reminders..."><?= dashEscape($prepMemo) ?></textarea>
                                </label>
                            </details>
                            <div class="dash-upload-actions">
                                <small>Saved resources can be viewed by your tutor.</small>
                                <button class="btn" type="submit" name="save_prep" value="1">⇧ &nbsp; Add
                                    material</button>
                            </div>
                        </form>
                    </div>
                </section>
            </div>


            <section class="card dash-upcoming">
                <div class="dash-card-head">
                    <div>
                        <h2>Upcoming Sessions</h2><span class="dash-count"><?= $upcomingCount ?> scheduled</span>
                    </div>
                    <a href="bookings.php">VIEW ALL BOOKINGS &nbsp; ›</a>
                </div>
                <div class="scroll">
                    <table>
                        <thead>
                            <tr>
                                <th>Peer tutor</th>
                                <th>Subject</th>
                                <th>Date &amp; time</th>
                                <th>Venue</th>
                                <th>Status</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!$upcomingSessions): ?>
                                <tr>
                                    <td colspan="6" class="dash-empty">No upcoming sessions. <a href="schedule.php">Find an
                                            available session</a>.</td>
                                </tr>
                            <?php endif; ?>
                            <?php foreach ($upcomingSessions as $session): ?>
                                <tr>
                                    <td>
                                        <div class="dash-tutor-cell"><span
                                                class="dash-tutor-icon"><?= dashEscape(dashInitials($session['tutor_name'])) ?></span><b><?= dashEscape($session['tutor_name'] ?: 'Tutor') ?></b>
                                        </div>
                                    </td>
                                    <td><?= dashEscape($session['subject_code'] . ' ' . $session['subject_name']) ?></td>
                                    <td><?= dashEscape(date('d M Y', strtotime($session['session_date']))) ?><br><small><?= dashEscape(dashTime($session)) ?></small>
                                    </td>
                                    <td><?= dashEscape($session['venue'] ?: '—') ?></td>
                                    <td><span
                                            class="tag <?= strtoupper($session['booking_status']) === 'PENDING' ? 'amber' : 'green' ?>">●
                                            <?= dashEscape(dashStatus($session['booking_status'])) ?></span></td>
                                    <td><a class="btn ghost"
                                            href="<?= dashEscape(dashBookingLink($session['booking_id'])) ?>">View
                                            details</a></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </section>

            <footer>© 2026 PeerLearn | UMPSA. All Rights Reserved.</footer>
        </main>
    </div>
    <script>
        const menuButton = document.querySelector('.menu');
        const sidebar = document.querySelector('.side');
        menuButton.addEventListener('click', function () {
            const open = sidebar.classList.toggle('open');
            menuButton.setAttribute('aria-expanded', String(open));
        });
        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                sidebar.classList.remove('open');
                menuButton.setAttribute('aria-expanded', 'false');
            }
        });
        const fileInput = document.getElementById('dashMaterialFile');
        const fileLabel = document.getElementById('dashFileLabel');
        fileInput.addEventListener('change', function () {
            fileLabel.textContent = this.files.length ? this.files[0].name : 'Choose a revision pack';
        });
    </script>
</body>
<script src="../assets/js/darkmode.js"></script>


</html>