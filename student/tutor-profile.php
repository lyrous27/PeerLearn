<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/slot_functions.php';
require_once __DIR__ . '/../includes/avatar_helper.php';

// Ambil maklumat pelajar yang login (if seession student active)
$studentName = 'Student';
$studentMatric = '';
$studentInitials = 'ST';

if (isset($_SESSION['user_id'])) {
    $studentProfile = getMyProfile($conn, (int) $_SESSION['user_id']);
    if ($studentProfile) {
        $studentName = (string) ($studentProfile['full_name'] ?? ($studentProfile['contact_info'] ?? 'Student'));
        $studentMatric = (string) ($studentProfile['matric_no'] ?? '');
        $sParts = preg_split('/\s+/', trim($studentName)) ?: ['ST'];
        $studentInitials = strtoupper(
            substr($sParts[0], 0, 1) .
            (count($sParts) > 1 ? substr($sParts[count($sParts) - 1], 0, 1) : '')
        );
    }
}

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
                COALESCE(NULLIF(t.full_name, ''), up.full_name, up.contact_info) AS full_name,
                COALESCE(NULLIF(t.phone, ''), up.phone) AS phone,
                t.specialization, COALESCE(t.contact_info, up.contact_info) AS contact_info,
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
    <link rel="stylesheet" href="../assets/css/student.css">
</head>

<body>
    <aside class="side">
        <div class="brand">
            <img src="../assets/images/logo.jpeg" alt="PeerLearn">
            <b>Peer<span>Learn</span></b>
        </div>

        <small>STUDENT NAVIGATION</small>

        <nav>
            <a href="dashboard.php"><i>▦</i>Dashboard</a>
            <a href="tutor-profile.php" class="active"><i>♙</i>Tutor Profile</a>
            <a href="schedule.php"><i>◷</i>Available Schedule</a>
            <a href="bookings.php"><i>▤</i>My Bookings</a>
            <a href="attendance.php"><i>▯</i>Attendance &amp; Learning Materials</a>
            <a href="feedback.php"><i>✎</i>Feedback</a>
            <a href="profile.php"><i>☺</i>My Profile</a>
        </nav>

        <div class="help-box">
            <b>Need help?</b><br>
            Visit student support
        </div>

        <a class="logout" href="../login.php">⇥ Log out</a>
    </aside>

    <div class="wrap">
        <header class="top">
            <button class="menu" type="button" aria-label="Menu">☰</button>
            <input type="search" placeholder="Search tutors, subjects, or bookings...">

            <div class="me">
                <span class="av">
                    <?= htmlspecialchars($studentInitials) ?>
                </span>
                <div>
                    <b>
                        <?= htmlspecialchars($studentName) ?>
                    </b><br>
                    <small>Student
                        <?= $studentMatric !== '' ? ' · ' . htmlspecialchars($studentMatric) : '' ?>
                    </small>
                </div>
            </div>
        </header>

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
                    <span class="tag amber right">★ 4.9 tutor rating</span>
                    <h2 class="big">
                        <?= htmlspecialchars($tutorName) ?>
                    </h2>
                    <small>
                        <?= htmlspecialchars($tutorSubtitle) ?>
                    </small>
                    <hr>

                    <div class="grid c2">
                        <div class="box">
                            <b>Academic Background</b><br>
                            <?= htmlspecialchars($tutorProgramme !== '' ? $tutorProgramme : 'Undergraduate Programme') ?><br>
                            <small>
                                <?= htmlspecialchars($tutorFaculty !== '' ? $tutorFaculty : 'Universiti Malaysia Pahang Al-Sultan Abdullah') ?>
                            </small>
                        </div>

                        <div class="box">
                            <b>Contact &amp; Teaching Focus</b><br>
                            <?= htmlspecialchars($tutorSpec !== '' ? $tutorSpec : 'Peer tutoring & coursework guidance') ?><br>
                            <small>
                                <?= $tutorPhone !== '' ? 'Phone: ' . htmlspecialchars($tutorPhone) : '120+ hours of small group and one-to-one guidance' ?>
                            </small>
                        </div>
                    </div>

                    <h3>About Me</h3>
                    <p>I enjoy helping students turn challenging concepts into clear, manageable steps. My sessions are
                        friendly and practical, with examples tailored to each student's pace and learning goals.</p>
                </div>
            </section>

            <h2>Subjects Offered</h2>

            <div class="grid c3">
                <?php if (empty($subjectsList)): ?>
                    <div class="card">
                        <p>No subjects listed at the moment.</p>
                    </div>
                <?php else: ?>
                    <?php foreach ($subjectsList as $sub): ?>
                        <div class="card">
                            <span class="tag blue">
                                <?= htmlspecialchars($sub['subject_code']) ?>
                            </span>
                            <h3>
                                <?= htmlspecialchars($sub['subject_name']) ?>
                            </h3>
                            <p>Guided peer tutoring and problem-solving support for
                                <?= htmlspecialchars($sub['subject_name']) ?>.
                            </p>
                            <hr>
                            <small>✓ Course module</small>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>

            <h2>Tutoring Information &amp; Arrangement</h2>

            <div class="grid c3">
                <div class="card stat">
                    <i class="blue">▤</i>
                    <div>
                        <small>Preferred Hourly Rate</small>
                        <strong>RM 18 / hour</strong>
                        <small>Affordable peer learning support</small>
                    </div>
                </div>

                <div class="card stat">
                    <i class="amber">◷</i>
                    <div>
                        <small>Tutoring Duration</small>
                        <strong>60–90 minutes</strong>
                        <small>Flexible to suit your learning needs</small>
                    </div>
                </div>

                <div class="card stat">
                    <i class="green">♙</i>
                    <div>
                        <small>Tutoring Venue</small>
                        <strong>Library Discussion Room</strong>
                        <small>In person &amp; online</small>
                    </div>
                </div>
            </div>

            <section class="card">
                <div class="card-h">
                    <div>
                        <small class="eyebrow">AVAILABLE SCHEDULE</small>
                        <h2>Weekly Timetable Preview</h2>
                    </div>

                    <span class="tag blue">Semester 0 · 2026/2027</span>
                </div>

                <div class="week">
                    <div>
                        <small>Monday</small>
                        <b>4:00 – 6:00 PM</b>
                        <small>Available</small>
                    </div>

                    <div class="off">
                        <small>Tuesday</small>
                        <b>Not available</b>
                        <small>Unavailable</small>
                    </div>

                    <div>
                        <small>Wednesday</small>
                        <b>2:00 – 5:00 PM</b>
                        <small>Available</small>
                    </div>

                    <div>
                        <small>Thursday</small>
                        <b>4:00 – 6:00 PM</b>
                        <small>Available</small>
                    </div>

                    <div>
                        <small>Friday</small>
                        <b>10:00 AM – 12:00 PM</b>
                        <small>Available</small>
                    </div>

                    <div>
                        <small>Weekend</small>
                        <b>By arrangement</b>
                        <small>Available</small>
                    </div>
                </div>
            </section>

            <h2>Teaching Gallery</h2>

            <div class="grid c3">
                <figure class="card">
                    <div class="pic">
                        <img src="../assets/images/gallery1.jpg" alt="" onerror="this.remove()">
                    </div>
                    <figcaption>Collaborative learning session</figcaption>
                </figure>

                <figure class="card">
                    <div class="pic">
                        <img src="../assets/images/gallery2.jpg" alt="" onerror="this.remove()">
                    </div>
                    <figcaption>Physics problem-solving workshop</figcaption>
                </figure>

                <figure class="card">
                    <div class="pic">
                        <img src="../assets/images/gallery3.jpg" alt="" onerror="this.remove()">
                    </div>
                    <figcaption>Guided mathematics practice</figcaption>
                </figure>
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
</body>

</html>