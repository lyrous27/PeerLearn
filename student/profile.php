<?php
session_start();
require_once __DIR__ . '/../config/db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit();
}

$userId = (int) $_SESSION['user_id'];
$message = '';
$isError = false;

$stmt = $conn->prepare("
    SELECT user_id, role, contact_info, full_name, matric_no, faculty, programme, semester, phone, profile_photo
    FROM user_profiles
    WHERE user_id = ?
    LIMIT 1
");
$stmt->bind_param("i", $userId);
$stmt->execute();
$profile = $stmt->get_result()->fetch_assoc() ?: [];
$stmt->close();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fullName = trim((string) ($_POST['full_name'] ?? ($profile['full_name'] ?? '')));
    $matricNo = trim((string) ($_POST['matric'] ?? ($profile['matric_no'] ?? '')));
    $contactInfo = trim((string) ($_POST['email'] ?? ($profile['contact_info'] ?? '')));
    $faculty = trim((string) ($_POST['faculty'] ?? ($profile['faculty'] ?? '')));
    $semesterRaw = trim((string) ($_POST['semester'] ?? ($profile['semester'] ?? '')));
    $programme = trim((string) ($_POST['programme'] ?? ($profile['programme'] ?? '')));
    $phone = trim((string) ($_POST['phone'] ?? ($profile['phone'] ?? '')));
    $photoFilename = $profile['profile_photo'] ?? null;

    if (preg_match('/^Semester\s+(\d+)/i', $semesterRaw, $m)) {
        $semester = $m[1];
    } else {
        $semester = $semesterRaw;
    }

    if ($fullName === '') {
        $message = 'Full name is required.';
        $isError = true;
    } elseif ($contactInfo === '') {
        $message = 'Institutional email is required.';
        $isError = true;
    } else {
        if (!empty($_FILES['profile_photo']['name']) && ($_FILES['profile_photo']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            $tmpName = $_FILES['profile_photo']['tmp_name'];
            $fileSize = (int) ($_FILES['profile_photo']['size'] ?? 0);
            $ext = strtolower(pathinfo($_FILES['profile_photo']['name'], PATHINFO_EXTENSION));
            $allowedExt = ['jpg', 'jpeg', 'png', 'webp'];

            if (!in_array($ext, $allowedExt, true)) {
                $message = 'Photo upload failed: only JPG, PNG, or WEBP allowed.';
                $isError = true;
            } elseif ($fileSize <= 0 || $fileSize > 2 * 1024 * 1024) {
                $message = 'Photo upload failed: maximum size is 2 MB.';
                $isError = true;
            } else {
                $uploadDir = __DIR__ . '/../uploads/avatars/';
                if (!is_dir($uploadDir)) {
                    mkdir($uploadDir, 0755, true);
                }

                $newFileName = 'user_' . $userId . '_' . time() . '.' . $ext;
                if (move_uploaded_file($tmpName, $uploadDir . $newFileName)) {
                    if (!empty($photoFilename) && file_exists($uploadDir . $photoFilename)) {
                        @unlink($uploadDir . $photoFilename);
                    }
                    $photoFilename = $newFileName;
                } else {
                    $message = 'Photo upload failed: unable to save file.';
                    $isError = true;
                }
            }
        }

        if (!$isError) {
            $saveStmt = $conn->prepare("
                UPDATE user_profiles
                SET contact_info = ?, full_name = ?, matric_no = ?, faculty = ?, programme = ?, semester = ?, phone = ?, profile_photo = ?
                WHERE user_id = ?
            ");
            if ($saveStmt) {
                $saveStmt->bind_param(
                    "ssssssssi",
                    $contactInfo,
                    $fullName,
                    $matricNo,
                    $faculty,
                    $programme,
                    $semester,
                    $phone,
                    $photoFilename,
                    $userId
                );
                if ($saveStmt->execute()) {
                    $saveStmt->close();
                    header("Location: profile.php?saved=1");
                    exit();
                } else {
                    $message = 'Failed to update profile: ' . $saveStmt->error;
                    $isError = true;
                }
                $saveStmt->close();
            } else {
                $message = 'Database error: ' . $conn->error;
                $isError = true;
            }
        }
    }
}

$stmt = $conn->prepare("
    SELECT user_id, role, contact_info, full_name, matric_no, faculty, programme, semester, phone, profile_photo
    FROM user_profiles
    WHERE user_id = ?
    LIMIT 1
");
$stmt->bind_param("i", $userId);
$stmt->execute();
$profile = $stmt->get_result()->fetch_assoc() ?: $profile;
$stmt->close();

$spmRows = [];
$spmStmt = $conn->prepare("
    SELECT subject_name, grade
    FROM student_spm_result
    WHERE user_id = ?
    ORDER BY FIELD(subject_name, 'Mathematics', 'Additional Mathematics', 'Physics', 'English')
");
if ($spmStmt) {
    $spmStmt->bind_param("i", $userId);
    $spmStmt->execute();
    $spmRows = $spmStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $spmStmt->close();
}

$subjects = [];
$subjStmt = $conn->prepare("
        SELECT
            s.subject_id,
            s.subject_code,
            s.subject_name,
            (
                SELECT COALESCE(up.full_name, t.full_name)
                FROM tutor_subjects ts
                LEFT JOIN tutor t ON ts.tutor_id = t.tutor_id
                LEFT JOIN user_profiles up ON t.user_id = up.user_id
                WHERE ts.subject_id = s.subject_id
                LIMIT 1
            ) AS tutor_name
        FROM student_subjects ss
        INNER JOIN subject s ON ss.subject_id = s.subject_id
        WHERE ss.user_id = ?
        ORDER BY s.subject_code ASC
    ");
if ($subjStmt) {
    $subjStmt->bind_param("i", $userId);
    $subjStmt->execute();
    $subjRes = $subjStmt->get_result();
    while ($row = $subjRes->fetch_assoc()) {
        $subjects[] = $row;
    }
    $subjStmt->close();
}

$studentName = (string) ($profile['full_name'] ?? 'Student');
$studentMatric = (string) ($profile['matric_no'] ?? '');
$studentEmail = (string) ($profile['contact_info'] ?? '');
$studentFaculty = (string) ($profile['faculty'] ?? '');
$studentProgramme = (string) ($profile['programme'] ?? '');
$studentPhone = trim((string) ($profile['phone'] ?? ''));

$rawSemester = trim((string) ($profile['semester'] ?? ''));
if ($rawSemester === '') {
    $displaySemester = 'Semester 1 2026/2027';
} elseif (ctype_digit($rawSemester)) {
    $displaySemester = 'Semester ' . $rawSemester . ' 2026/2027';
} else {
    $displaySemester = $rawSemester;
}

$avatarUrl = !empty($profile['profile_photo'])
    ? '../uploads/avatars/' . rawurlencode(basename($profile['profile_photo']))
    : null;
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PeerLearn | My Profile</title>
    <link
        href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;700&family=Manrope:wght@700;800&display=swap"
        rel="stylesheet">
     

    <link rel="stylesheet"
        href="../assets/css/student.css?v=<?= (int) (is_file(__DIR__ . '/../assets/css/student.css') ? filemtime(__DIR__ . '/../assets/css/student.css') : 0) ?>">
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

        [data-edit]:not([readonly]):not([disabled]) {
            background-color: #ffffff;
            border-color: #3b82f6;
            box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.12);
        }

        .upload-photo-btn {
            display: inline-block;
            padding: 7px 14px;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            background: #ffffff;
            color: #0f172a;
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
            transition: border-color 0.15s ease, box-shadow 0.15s ease, background-color 0.15s ease;
        }

        .upload-photo-btn:hover,
        .upload-photo-btn.is-active {
            background: #f8fafc;
            border-color: #3b82f6;
            box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.12);
        }

        .toast {
            position: fixed;
            left: 24px;
            bottom: 24px;
            background: #1e293b;
            color: #ffffff;
            padding: 12px 18px;
            border-radius: 10px;
            font-size: 14px;
            font-weight: 500;
            box-shadow: 0 8px 24px rgba(15, 23, 42, 0.22);
            opacity: 0;
            transform: translateY(10px);
            pointer-events: none;
            transition: opacity 0.2s ease, transform 0.2s ease;
            z-index: 9999;
        }

        .toast.on,
        .toast.show {
            opacity: 1;
            transform: translateY(0);
        }

        .top {
            width: 100%;
            box-sizing: border-box;
            display: flex;
            align-items: center;
            justify-content: flex-end;
        }

        .me {
            margin-left: auto !important;
            flex-shrink: 0;
        }

        /* Selected Subjects horizontal slider (matches Subjects Offered) */
        .card .subj-slider-wrap {
            display: flex;
            align-items: center;
            gap: 12px;
            width: 100%;
            min-width: 0;
            margin-top: 8px;
        }

        .card .subj-slider-track {
            display: flex;
            flex-direction: row;
            flex-wrap: nowrap;
            gap: 16px;
            overflow-x: auto;
            scroll-behavior: smooth;
            scroll-snap-type: x mandatory;
            scrollbar-width: none;
            flex: 1 1 0;
            min-width: 0;
            padding: 4px 2px;
        }

        .card .subj-slider-track::-webkit-scrollbar {
            display: none;
        }

        .card .subj-slide-card.box {
            flex: 0 0 calc((100% - 32px) / 3);
            width: calc((100% - 32px) / 3);
            min-width: 260px;
            max-width: none;
            scroll-snap-align: start;
            box-sizing: border-box;
        }

        .card button.subj-nav-btn {
            flex: 0 0 40px;
            width: 40px;
            height: 40px;
            min-width: 40px;
            padding: 0;
            border-radius: 10px;
            border: 1px solid #cbd5e1;
            background: #fff;
            color: #0f172a;
            font-size: 22px;
            line-height: 1;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
        }

        .subj-nav-btn:hover:not(:disabled) {
            background: #f8fafc;
            border-color: #94a3b8;
        }

        .subj-nav-btn:disabled {
            opacity: 0.35;
            cursor: default;
        }

        @media (max-width: 900px) {
            .subj-slide-card {
                flex: 0 0 calc((100% - 16px) / 2);
            }
        }

        @media (max-width: 640px) {
            .subj-slide-card {
                flex: 0 0 100%;
            }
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
            <a href="attendance.php"><i>▯</i>Attendance &amp; Learning Materials</a>
            <a href="feedback.php"><i>✎</i>Feedback</a>
            <a href="profile.php" class="active"><i>☺</i>My Profile</a>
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
        <?php $hideHeaderSearch = true; ?>
        <?php require_once __DIR__ . '/../includes/student_header.php'; ?>

        <main>
            <div class="title">
                <div>
                    <small class="eyebrow">STUDENT ACCOUNT</small>
                    <h1>My Profile</h1>
                    <p>View and manage your personal and academic information.</p>
                </div>

                <span class="chip">✓ Student record verified</span>
            </div>

            <?php if ($message !== ''): ?>
                <div class="card"
                    style="padding:12px 16px;margin-bottom:14px;border-left:4px solid <?= $isError ? '#dc2626' : '#16a34a' ?>;">
                    <?= htmlspecialchars($message) ?>
                </div>
            <?php endif; ?>

            <section class="card" id="section1Card">
                <div class="card-h">
                    <div>
                        <small class="eyebrow">SECTION 1 · PROFILE INFORMATION</small>
                        <h2>Personal Details</h2>
                    </div>

                    <button type="button" class="sec1-edit-btn" id="edit" aria-pressed="false">Edit Profile</button>
                </div>

                <form id="profileForm" method="post" enctype="multipart/form-data">
                    <div class="tutor">
                        <div class="photo small"
                            style="padding: 12px; font-size: 12px; text-align: center; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 10px;">
                            <?php if ($avatarUrl !== null): ?>
                                <img id="studentPhotoPreview" src="<?= htmlspecialchars($avatarUrl) ?>"
                                    alt="Student ID Photo"
                                    style="width: 140px; height: 140px; object-fit: cover; border-radius: 8px; display: block; margin: 0 auto;">
                            <?php else: ?>
                                <img id="studentPhotoPreview" src="" alt="Student ID Photo"
                                    style="width: 140px; height: 140px; object-fit: cover; border-radius: 8px; display: none; margin: 0 auto;">
                                <span id="noPhotoLabel" style="display: block; font-size: 12px; color: #64748b;">No Profile
                                    Photo</span>
                            <?php endif; ?>

                            <label for="profilePhotoInput" id="uploadPhotoBtn" class="upload-photo-btn">
                                ↑ Upload Photo
                            </label>
                            <input type="file" id="profilePhotoInput" name="profile_photo"
                                accept="image/jpeg,image/png,image/webp" hidden>
                            <small id="photoFileName"
                                style="font-size: 11px; color: #64748b; word-break: break-all;"></small>
                        </div>

                        <div class="grid c2">
                            <label>
                                Full Name
                                <input type="text" name="full_name" value="<?= htmlspecialchars($studentName) ?>"
                                    readonly data-edit required>
                            </label>

                            <label>
                                Matric Number
                                <input type="text" name="matric" value="<?= htmlspecialchars($studentMatric) ?>"
                                    readonly>
                            </label>

                            <label>
                                Institutional Email
                                <input type="text" name="email" value="<?= htmlspecialchars($studentEmail) ?>" readonly>
                            </label>

                            <label>
                                Faculty
                                <input type="text" name="faculty" value="<?= htmlspecialchars($studentFaculty) ?>"
                                    readonly>
                            </label>

                            <label class="full">
                                Current Semester
                                <input type="text" name="semester" value="<?= htmlspecialchars($displaySemester) ?>"
                                    readonly>
                            </label>

                            <label class="full">
                                Course / Programme
                                <input type="text" name="programme" value="<?= htmlspecialchars($studentProgramme) ?>"
                                    readonly>
                            </label>

                            <label class="full">
                                Contact Number
                                <input type="text" name="phone" value="<?= htmlspecialchars($studentPhone) ?>" readonly
                                    data-edit>
                            </label>
                        </div>
                    </div>
                </form>
            </section>

            <section class="card">
                <div class="card-h">
                    <div>
                        <small class="eyebrow">SECTION 2 · ACADEMIC INFORMATION</small>
                        <h2>Enrolled Modules &amp; SPM Baseline</h2>
                    </div>

                    <span class="tag blue">Admissions verified</span>
                </div>

                <h3>Part A · Selected Subjects</h3>

                <div class="subj-slider-wrap">
                    <button type="button" class="subj-nav-btn" id="subjPrevBtn"
                        aria-label="Previous subjects">‹</button>

                    <div class="subj-slider-track" id="subjSliderTrack">
                        <?php
                        $description = [
                            'BUM1113' => 'Strengthen essential mathematical concepts through guided practice.',
                            'BUM1223' => 'Build confidence in core algebra, functions, and problem-solving techniques.',
                            'BSP1123' => 'Understand mechanics, forces, and foundational physics principles.',
                        ];
                        ?>
                        <?php if (!empty($subjects)): ?>
                            <?php foreach ($subjects as $subj): ?>
                                <?php $code = $subj['subject_code']; ?>
                                <div class="box subj-slide-card">
                                    <span class="tag blue">
                                        <?= htmlspecialchars($code) ?>
                                    </span>
                                    <h3>
                                        <?= htmlspecialchars($subj['subject_name']) ?>
                                    </h3>
                                    <p>
                                        <?= htmlspecialchars($description[$code] ?? 'Selected subject module') ?>
                                    </p>
                                    <hr>
                                    <small>Assigned Tutor</small><br>
                                    <b><?= htmlspecialchars($subj['tutor_name'] ?: 'Not assigned yet') ?></b>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>

                    <button type="button" class="subj-nav-btn" id="subjNextBtn" aria-label="Next subjects">›</button>
                </div>

                <h3>Part B · SPM Results</h3>

                <div class="scroll">
                    <table>
                        <thead>
                            <tr>
                                <th>SPM subject</th>
                                <th>Grade</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php foreach ($spmRows as $spm): ?>
                                <tr>
                                    <td><strong>
                                            <?= htmlspecialchars($spm['subject_name']) ?>
                                        </strong></td>
                                    <td>
                                        <span
                                            style="display:inline-block;padding:3px 10px;border-radius:8px;background:#e8f1fc;color:#1d5fd6;font-weight:700;font-size:0.9rem;">
                                            <?= htmlspecialchars($spm['grade']) ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </section>

            <footer>
                &copy; 2026 PeerLearn · Universiti Malaysia Pahang Al-Sultan Abdullah (UMPSA)
            </footer>
        </main>
    </div>

    <div class="toast" role="status" data-saved="<?= isset($_GET['saved']) && $_GET['saved'] === '1' ? '1' : '0' ?>">
    </div>

    <script src="../assets/js/student.js?v=2" defer></script>
    <script>
        const subjTrack = document.getElementById("subjSliderTrack");
        const subjPrev = document.getElementById("subjPrevBtn");
        const subjNext = document.getElementById("subjNextBtn");

        if (subjTrack && subjPrev && subjNext) {
            const updateSubjNav = () => {
                const maxScroll = subjTrack.scrollWidth - subjTrack.clientWidth;
                subjPrev.disabled = subjTrack.scrollLeft <= 2;
                subjNext.disabled = subjTrack.scrollLeft >= maxScroll - 2;
            };

            const getStep = () => {
                const card = subjTrack.querySelector(".subj-slide-card");
                return card ? card.getBoundingClientRect().width + 16 : 320;
            };

            subjPrev.addEventListener("click", () => {
                subjTrack.scrollBy({
                    left: -getStep(),
                    behavior: "smooth"
                });
            });

            subjNext.addEventListener("click", () => {
                subjTrack.scrollBy({
                    left: getStep(),
                    behavior: "smooth"
                });
            });

            subjTrack.addEventListener("scroll", updateSubjNav, {
                passive: true
            });
            window.addEventListener("resize", updateSubjNav);
            updateSubjNav();
        }
    </script>
</body>
<script src="../assets/js/darkmode.js"></script>

</html>