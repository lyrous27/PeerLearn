<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/slot_functions.php';
require_once __DIR__ . '/../includes/avatar_helper.php';

// Kenal pasti tutor melalui ?tutor_id= atau ?user_id=, atau ambil tutor pertama yang ada
$reqTutorId = isset($_GET['tutor_id']) ? (int) $_GET['tutor_id'] : 0;
$reqUserId = isset($_GET['user_id']) ? (int) $_GET['user_id'] : 0;

$tutorData = null;

if ($reqTutorId > 0) {
    $stmt = mysqli_prepare(
        $conn,
        "SELECT t.tutor_id, t.user_id, t.tutor_code,
                COALESCE(NULLIF(t.full_name, ''), up.full_name, t.contact_info) AS full_name,
                COALESCE(NULLIF(t.phone, ''), up.phone) AS phone,
                t.specialization, t.contact_info,
                t.statement, t.academic_background, t.teaching_experience, t.hourly_rate,
                up.faculty, up.programme, up.semester, up.matric_no
         FROM tutor t
         LEFT JOIN user_profiles up ON up.user_id = t.user_id
         WHERE t.tutor_id = ?
         LIMIT 1"
    );
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 'i', $reqTutorId);
        mysqli_stmt_execute($stmt);
        $tutorData = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);
    }
} elseif ($reqUserId > 0) {
    $stmt = mysqli_prepare(
        $conn,
        "SELECT t.tutor_id, up.user_id, t.tutor_code,
                COALESCE(NULLIF(t.full_name, ''), up.full_name, t.contact_info) AS full_name,
                COALESCE(NULLIF(t.phone, ''), up.phone) AS phone,
                t.specialization, COALESCE(t.contact_info, up.contact_info) AS contact_info,
                t.statement, t.academic_background, t.teaching_experience, t.hourly_rate,
                up.faculty, up.programme, up.semester, up.matric_no
         FROM user_profiles up
         LEFT JOIN tutor t ON t.user_id = up.user_id
         WHERE up.user_id = ?
         LIMIT 1"
    );
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 'i', $reqUserId);
        mysqli_stmt_execute($stmt);
        $tutorData = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);
    }
} else {
    $resDefault = mysqli_query(
        $conn,
        "SELECT t.tutor_id, t.user_id, t.tutor_code,
                COALESCE(NULLIF(t.full_name, ''), up.full_name, t.contact_info) AS full_name,
                COALESCE(NULLIF(t.phone, ''), up.phone) AS phone,
                t.specialization, t.contact_info,
                t.statement, t.academic_background, t.teaching_experience, t.hourly_rate,
                up.faculty, up.programme, up.semester, up.matric_no
         FROM tutor t
         LEFT JOIN user_profiles up ON up.user_id = t.user_id
         ORDER BY t.tutor_id ASC
         LIMIT 1"
    );
    if ($resDefault) {
        $tutorData = mysqli_fetch_assoc($resDefault);
        mysqli_free_result($resDefault);
    }
}

$tutorRowId = (int) ($tutorData['tutor_id'] ?? 0);
$tutorUserId = (int) ($tutorData['user_id'] ?? 0);
$tutorName = (string) ($tutorData['full_name'] ?? 'Peer Tutor');
$nameWords = preg_split('/\s+/', trim($tutorName)) ?: [];
$tutorFirstName = $nameWords[0] ?? ($tutorName !== '' ? $tutorName : 'Peer Tutor');
$tutorFaculty = trim((string) ($tutorData['faculty'] ?? ''));
$tutorProgramme = trim((string) ($tutorData['programme'] ?? ''));
$tutorPhone = trim((string) ($tutorData['phone'] ?? ''));
$tutorSpec = trim((string) ($tutorData['specialization'] ?? ''));
$tutorCode = trim((string) ($tutorData['tutor_code'] ?? ($tutorData['matric_no'] ?? '')));
$tutorStatement = trim((string) ($tutorData['statement'] ?? ''));
$tutorAcademicBg = trim((string) ($tutorData['academic_background'] ?? ''));
$tutorTeachingExp = trim((string) ($tutorData['teaching_experience'] ?? ''));

$subtitleParts = ['Peer Tutor'];
if ($tutorFaculty !== '') {
    $subtitleParts[] = $tutorFaculty;
} elseif ($tutorSpec !== '') {
    $subtitleParts[] = $tutorSpec;
}
if ($tutorCode !== '') {
    $subtitleParts[] = 'ID: ' . $tutorCode;
}
$tutorSubtitle = implode(' · ', $subtitleParts);

$tutorAvatarUrl = $tutorUserId > 0 ? peerlearn_get_avatar_url($tutorUserId, '../uploads/avatars/') : null;
$subjectsList = getSubjects($conn);

$galleryRows = [];
if ($tutorRowId > 0 && isset($conn) && $conn instanceof mysqli) {
    $galStmt = $conn->prepare(
        "SELECT gallery_id, tutor_id, caption, image_path
         FROM tutor_gallery
         WHERE tutor_id = ?
         ORDER BY gallery_id ASC"
    );
    if ($galStmt) {
        $galStmt->bind_param("i", $tutorRowId);
        $galStmt->execute();
        $galRes = $galStmt->get_result();
        while ($galRow = $galRes->fetch_assoc()) {
            $galleryRows[] = $galRow;
        }
        $galStmt->close();
    }
}

$weeklySchedule = [
    'Monday' => ['label' => 'Monday', 'slots' => [], 'count' => 0],
    'Tuesday' => ['label' => 'Tuesday', 'slots' => [], 'count' => 0],
    'Wednesday' => ['label' => 'Wednesday', 'slots' => [], 'count' => 0],
    'Thursday' => ['label' => 'Thursday', 'slots' => [], 'count' => 0],
    'Friday' => ['label' => 'Friday', 'slots' => [], 'count' => 0],
    'Weekend' => ['label' => 'Weekend', 'slots' => [], 'count' => 0],
];

if (isset($conn) && $conn instanceof mysqli) {
    $slotRes = $conn->query(
        "SELECT date, time, end_time, status
         FROM subject_timeslots
         WHERE LOWER(TRIM(COALESCE(status, ''))) = 'available'
         ORDER BY date ASC, time ASC"
    );

    if ($slotRes) {
        while ($row = $slotRes->fetch_assoc()) {
            $tsDate = strtotime((string) ($row['date'] ?? ''));
            if ($tsDate === false) {
                continue;
            }

            $dayName = date('l', $tsDate);
            $bucket = in_array($dayName, ['Saturday', 'Sunday'], true) ? 'Weekend' : $dayName;

            $startTs = !empty($row['time']) ? strtotime((string) $row['time']) : false;
            $endTs = !empty($row['end_time']) ? strtotime((string) $row['end_time']) : false;

            if ($startTs !== false && isset($weeklySchedule[$bucket])) {
                $weeklySchedule[$bucket]['slots'][] = [
                    'start' => $startTs,
                    'end' => $endTs !== false ? $endTs : $startTs,
                ];
                $weeklySchedule[$bucket]['count']++;
            }
        }
        $slotRes->free();
    }
}

$hasGallerySlider = count($galleryRows) > 3;

$profile = [];
if (!empty($_SESSION['user_id'])) {
    $studentUserId = (int) $_SESSION['user_id'];
    $profStmt = $conn->prepare("SELECT user_id, role, contact_info, full_name, matric_no, faculty, programme, semester, phone, profile_photo FROM user_profiles WHERE user_id = ? LIMIT 1");
    if ($profStmt) {
        $profStmt->bind_param("i", $studentUserId);
        $profStmt->execute();
        $profRes = $profStmt->get_result();
        if ($profRes && $profRow = $profRes->fetch_assoc()) {
            $profile = $profRow;
        }
        $profStmt->close();
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Meet Your Peer Tutor |
        <?= htmlspecialchars($tutorName) ?>
    </title>
    <link
        href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;700&family=Manrope:wght@700;800&display=swap"
        rel="stylesheet">

    <link rel="stylesheet"
        href="../assets/css/student.css?v=<?= (int) (is_file(__DIR__ . '/../assets/css/student.css') ? filemtime(__DIR__ . '/../assets/css/student.css') : 0) ?>">
        <link rel="stylesheet" href="../assets/css/dark-mode.css">
    <style>
        .gallery-slider-wrap.has-arrows {
            display: flex;
            align-items: center;
            gap: 12px;
            width: 100%;
        }

        .gallery-slider-wrap.has-arrows .gallery-track {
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
            flex: 1 1 0%;
            min-width: 0;
        }

        .gallery-slider-wrap.has-arrows .gallery-track::-webkit-scrollbar {
            display: none;
        }

        .gallery-slider-wrap.has-arrows .gallery-track>.card {
            scroll-snap-align: start;
            min-width: 0;
        }

        .gallery-arrow {
            width: 38px;
            height: 38px;
            border-radius: 10px;
            border: 1px solid #d1d5db;
            background: #f8fafc;
            color: #334155;
            font-size: 18px;
            font-weight: 500;
            line-height: 1;
            cursor: pointer;
            flex: 0 0 38px;
            display: grid;
            place-items: center;
            transition: background-color 0.15s ease, border-color 0.15s ease;
        }

        .gallery-arrow:hover {
            background: #eef2f7;
            border-color: #94a3b8;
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
            flex: 0 0 36px;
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

        .gallery-slider-wrap.has-arrows {
            display: grid;
            grid-template-columns: auto minmax(0, 1fr) auto;
            align-items: center;
            gap: 12px;
            width: 100%;
            min-width: 0;
        }

        .gallery-slider-wrap.has-arrows>.gallery-track {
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

        .gallery-slider-wrap.has-arrows>.gallery-track::-webkit-scrollbar {
            display: none;
        }

        .gallery-slider-wrap.has-arrows>.gallery-track>.card {
            min-width: 0;
            scroll-snap-align: start;
        }

        .grid.c2 {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 16px;
            align-items: stretch;
        }

        .grid.c2>.box {
            height: 100%;
            display: flex;
            flex-direction: column;
            justify-content: flex-start;
        }

        .materials-carousel-wrap {
            position: relative;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .materials-track {
            display: grid;
            grid-auto-flow: column;
            grid-auto-columns: calc((100% - 32px) / 3);
            gap: 16px;
            overflow-x: auto;
            scroll-behavior: smooth;
            scrollbar-width: none;
            width: 100%;
            padding: 4px 2px;
        }

        .materials-track::-webkit-scrollbar {
            display: none;
        }

        .material-card {
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            background: #fff;
            border: 1px solid #e5e9f0;
            border-radius: 14px;
            padding: 18px 20px;
            min-height: 170px;
            box-sizing: border-box;
        }

        .material-card h3 {
            margin: 10px 0 6px;
            font-size: 16px;
        }

        .material-card p {
            margin: 0 0 12px;
            color: #64748b;
            font-size: 13px;
            line-height: 1.45;
        }

        .material-card-footer hr {
            border: 0;
            border-top: 1px solid #eef2f6;
            margin: 0 0 10px;
        }

        .carousel-arrow {
            flex: 0 0 36px;
            height: 36px;
            border-radius: 10px;
            /* use 0 for sharp corners */
            border: 1px solid #dce3ec;
            background: #fff;
            color: #1e293b;
            font-size: 20px;
            line-height: 1;
            cursor: pointer;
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
            <a href="tutor-profile.php" class="active"><i>♙</i>Tutor Profile</a>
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



        <a class="logout" href="../login.php">⇥ Log out</a>
    </aside>

    <div class="wrap">
        <?php require_once __DIR__ . '/../includes/student_header.php'; ?>

        <main>
            <div class="title">
                <div>
                    <small class="eyebrow">PEER TUTOR DIRECTORY</small>
                    <h1>Meet Your Peer Tutor</h1>
                    <p>Get to know your tutor before arranging your next learning session.</p>
                </div>

                <span class="chip">● Available for tutoring</span>
            </div>

            <section class="card tutor">
                <div class="photo"
                    style="position:relative;overflow:hidden;padding:0;min-height:220px;display:flex;align-items:center;justify-content:center;">
                    <?php if ($tutorAvatarUrl !== null): ?>
                        <img src="<?= htmlspecialchars($tutorAvatarUrl) ?>" alt="<?= htmlspecialchars($tutorName) ?>"
                            style="width:100%;height:100%;object-fit:cover;display:block;">
                        <span
                            style="position:absolute;bottom:10px;left:50%;transform:translateX(-50%);background:rgba(15,23,42,0.72);color:#fff;font-size:12px;font-weight:600;padding:4px 10px;border-radius:999px;white-space:nowrap;">
                            ✓ Verified tutor
                        </span>
                    <?php else: ?>
                        <div style="padding:18px;text-align:center;">
                            <span style="font-size:36px;">♙</span><br>
                            <span style="font-size:13px;font-weight:600;">✓ Verified tutor</span>
                        </div>
                    <?php endif; ?>
                </div>

                <div>
                    <small class="eyebrow">TUTOR PROFILE INFORMATION</small>
                    <h2 class="big">
                        <?= htmlspecialchars($tutorName) ?>
                    </h2>
                    <small>
                        <?= htmlspecialchars($tutorSubtitle) ?>
                    </small>
                    <hr>

                    <div class="grid c2">
                        <div class="box"
                            style="height:100%;display:flex;flex-direction:column;justify-content:flex-start;">
                            <b>Academic Background</b><br>
                            <?= htmlspecialchars($tutorAcademicBg !== '' ? $tutorAcademicBg : ($tutorProgramme !== '' ? $tutorProgramme : 'Undergraduate Programme'), ENT_QUOTES, 'UTF-8') ?><br>
                            <small>
                                <?= htmlspecialchars($tutorFaculty !== '' ? $tutorFaculty : 'Universiti Malaysia Pahang Al-Sultan Abdullah', ENT_QUOTES, 'UTF-8') ?>
                            </small>
                        </div>

                        <div class="box"
                            style="height:100%;display:flex;flex-direction:column;justify-content:flex-start;">
                            <b>Contact & Teaching Focus</b><br>
                            <?= htmlspecialchars($tutorSpec !== '' ? $tutorSpec : 'Peer tutoring & coursework guidance', ENT_QUOTES, 'UTF-8') ?><br>
                            <small>
                                <?php if ($tutorPhone !== ''): ?>
                                    Phone: <?= htmlspecialchars($tutorPhone, ENT_QUOTES, 'UTF-8') ?>
                                <?php elseif ($tutorTeachingExp !== ''): ?>
                                    <?= htmlspecialchars($tutorTeachingExp, ENT_QUOTES, 'UTF-8') ?>
                                <?php else: ?>
                                    120+ hours of small group and one-to-one guidance
                                <?php endif; ?>
                            </small>
                        </div>

                        <div class="about-block" style="grid-column: 1 / -1; flex-basis: 100%; margin-top: 12px;">
                            <h3 style="margin: 0 0 6px;">About Me</h3>
                            <p style="margin: 0; line-height: 1.55;">
                                <?= htmlspecialchars($tutorStatement !== '' ? $tutorStatement : 'I enjoy helping students turn challenging concepts into clear, manageable steps. My sessions are friendly and practical, with examples tailored to each student\'s pace and learning goals.', ENT_QUOTES, 'UTF-8') ?>
                            </p>
                        </div>
                    </div>
            </section>

            <?php $hasSubjSlider = is_array($subjectsList) && count($subjectsList) > 3; ?>
            <h2>Subjects Offered</h2>
            <div class="materials-carousel-wrap <?= $hasSubjSlider ? 'has-arrows' : 'is-static' ?>">
                <?php if ($hasSubjSlider): ?>
                    <button type="button" class="carousel-arrow carousel-prev" id="subjPrevBtn"
                        aria-label="Previous subjects">‹</button>
                <?php endif; ?>

                <div class="materials-track" id="subjectsGrid">
                    <?php if (empty($subjectsList)): ?>
                        <div class="material-card">
                            <p>No subjects listed at the moment.</p>
                        </div>
                    <?php else: ?>
                        <?php foreach ($subjectsList as $sub): ?>
                            <div class="material-card">
                                <div class="material-card-top">
                                    <span
                                        class="tag blue"><?= htmlspecialchars($sub['subject_code'], ENT_QUOTES, 'UTF-8') ?></span>
                                    <h3><?= htmlspecialchars($sub['subject_name'], ENT_QUOTES, 'UTF-8') ?></h3>
                                </div>
                                <p>Guided peer tutoring and problem-solving support for
                                    <?= htmlspecialchars($sub['subject_name'], ENT_QUOTES, 'UTF-8') ?>.</p>
                                <div class="material-card-footer">
                                    <hr>
                                    <small>✓ Course module</small>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <?php if ($hasSubjSlider): ?>
                    <button type="button" class="carousel-arrow carousel-next" id="subjNextBtn"
                        aria-label="Next subjects">›</button>
                <?php endif; ?>
            </div>

            <h2>Tutoring Information &amp; Arrangement</h2>

            <div class="grid c3">
                <div class="card stat">
                    <i class="blue">▤</i>
                    <div>
                        <?php
                        $rawRate = $tutorData['hourly_rate'] ?? null;
                        $rateText = ($rawRate !== null && $rawRate !== '' && is_numeric($rawRate))
                            ? rtrim(rtrim(number_format((float) $rawRate, 2, '.', ''), '0'), '.')
                            : '18';
                        ?>
                        <small>Preferred Hourly Rate</small>
                        <strong>RM <?= htmlspecialchars($rateText, ENT_QUOTES, 'UTF-8') ?> / hour</strong>
                        <small>Affordable peer learning support</small>
                    </div>
                </div>
            </div>

            <section class="card">
                <div class="card-h">
                    <div>
                        <small class="eyebrow">AVAILABLE SCHEDULE</small>
                        <h2>Weekly Timetable Preview</h2>
                    </div>

                    <span class="tag blue">Semester <?= htmlspecialchars($profile['semester'] ?? '1') ?> &middot;
                        2026/2027</span>
                </div>

                <div class="week">
                    <?php foreach ($weeklySchedule as $bucket => $info): ?>
                        <?php
                        $slots = $info['slots'];
                        $total = (int) ($info['count'] ?? 0);
                        $hasSlots = $total > 0;

                        if ($hasSlots) {
                            $minStart = min(array_column($slots, 'start'));
                            $maxEnd = max(array_column($slots, 'end'));

                            if ($bucket === 'Weekend') {
                                $timeLabel = 'By arrangement';
                            } else {
                                $startFmt = date('g:i A', $minStart);
                                $endFmt = date('g:i A', $maxEnd);
                                $timeLabel = ($endFmt !== $startFmt) ? ($startFmt . ' – ' . $endFmt) : $startFmt;
                            }
                            $stateLabel = 'Available · ' . $total . ($total === 1 ? ' session' : ' sessions');
                            $cardClass = '';
                        } else {
                            $timeLabel = 'Not available';
                            $stateLabel = 'Unavailable';
                            $cardClass = ' class="off"';
                        }
                        ?>
                        <div<?= $cardClass ?>>
                            <small><?= htmlspecialchars($info['label'], ENT_QUOTES, 'UTF-8') ?></small>
                            <b><?= htmlspecialchars($timeLabel, ENT_QUOTES, 'UTF-8') ?></b>
                            <small><?= htmlspecialchars($stateLabel, ENT_QUOTES, 'UTF-8') ?></small>
                    </div>
                <?php endforeach; ?>
    </div>
    </section>

    <h2>Teaching Gallery</h2>

    <div class="gallery-slider-wrap <?= $hasGallerySlider ? 'has-arrows' : 'is-static' ?>">
        <?php if ($hasGallerySlider): ?>
            <button type="button" class="gallery-arrow gallery-prev" id="galleryPrevBtn"
                aria-label="Previous gallery items">
                < </button>
                <?php endif; ?>

                <div class="grid c3 gallery-track" id="galleryGrid">
                    <?php if (!empty($galleryRows)): ?>
                        <?php foreach ($galleryRows as $item): ?>
                            <?php
                            $rawPath = trim((string) ($item['image_path'] ?? ''));
                            $imgSrc = htmlspecialchars($rawPath, ENT_QUOTES, 'UTF-8');
                            $caption = htmlspecialchars((string) ($item['caption'] ?? 'Teaching gallery'), ENT_QUOTES, 'UTF-8');
                            ?>
                            <figure class="card">
                                <div class="pic">
                                    <?php if ($rawPath !== ''): ?>
                                        <img src="<?= $imgSrc ?>" alt="<?= $caption ?>" onerror="this.remove();">
                                    <?php endif; ?>
                                </div>
                                <figcaption><?= $caption ?></figcaption>
                            </figure>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <p class="muted">No gallery items uploaded yet.</p>
                    <?php endif; ?>
                </div>

                <?php if ($hasGallerySlider): ?>
                    <button type="button" class="gallery-arrow gallery-next" id="galleryNextBtn"
                        aria-label="Next gallery items">></button>
                <?php endif; ?>
    </div>
    <section class="card">
        <div class="card-h">
            <div>
                <small class="eyebrow">START LEARNING TOGETHER</small>
                <h2>Ready to Arrange a Session?</h2>
            </div>

            <a class="btn" href="schedule.php<?= $tutorRowId > 0 ? '?tutor_id=' . $tutorRowId : '' ?>">View
                Available Sessions ›</a>
        </div>

        <p>Review
            <?= htmlspecialchars($tutorFirstName) ?>'s weekly availability and find a time that works for you.
        </p>
    </section>

    <footer>
        &copy; 2026 PeerLearn · Universiti Malaysia Pahang Al-Sultan Abdullah (UMPSA)
    </footer>
    </main>
    </div>

    <div class="toast" role="status"></div>

    <script src="../assets/js/student.js"></script>
    <script>
        const galleryGrid = document.getElementById("galleryGrid");
        const galleryPrev = document.getElementById("galleryPrevBtn");
        const galleryNext = document.getElementById("galleryNextBtn");
        if (galleryGrid && galleryPrev && galleryNext) {
            const galleryStep = () => galleryGrid.clientWidth + 14;
            galleryPrev.addEventListener("click", () => {
                galleryGrid.scrollBy({
                    left: -galleryStep(),
                    behavior: "smooth"
                });
            });
            galleryNext.addEventListener("click", () => {
                galleryGrid.scrollBy({
                    left: galleryStep(),
                    behavior: "smooth"
                });
            });
        }

        const subjGrid = document.getElementById("subjectsGrid");
        const subjPrev = document.getElementById("subjPrevBtn");
        const subjNext = document.getElementById("subjNextBtn");
        if (subjGrid && subjPrev && subjNext) {
            const subjStep = () => subjGrid.clientWidth + 14;
            subjPrev.addEventListener("click", () => {
                subjGrid.scrollBy({
                    left: -subjStep(),
                    behavior: "smooth"
                });
            });
            subjNext.addEventListener("click", () => {
                subjGrid.scrollBy({
                    left: subjStep(),
                    behavior: "smooth"
                });
            });
        }
    </script>
</body>
<script src="../assets/js/darkmode.js"></script>

</html>