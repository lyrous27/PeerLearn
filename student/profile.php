<?php
session_start();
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

$spmRows = [];
$spmStmt = $conn->prepare("SELECT subject_name, grade, qualification_status FROM student_spm_result WHERE user_id = ? ORDER BY FIELD(subject_name, 'Mathematics', 'Additional Mathematics', 'Physics', 'English')");
$spmStmt->bind_param("i", $userId);
$spmStmt->execute();
$spmRows = $spmStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$spmStmt->close();

$subjects = [];
$subjStmt = $conn->prepare("
    SELECT s.subject_id, s.subject_code, s.subject_name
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

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fullName = trim($_POST['full_name'] ?? '');
    $matricNo = trim($_POST['matric'] ?? $_POST['matricNo'] ?? '');
    $contactInfo = trim($_POST['contact_info'] ?? $_POST['email'] ?? '');
    $faculty = trim($_POST['faculty'] ?? '');
    $semester = trim($_POST['semester'] ?? '');
    $programme = trim($_POST['programme'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $photoFilename = $profile['profile_photo'] ?? null;

    if (!empty($_FILES['profile_photo']['name']) && ($_FILES['profile_photo']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
        $tmpName = $_FILES['profile_photo']['tmp_name'];
        $fileSize = (int) ($_FILES['profile_photo']['size'] ?? 0);
        $ext = strtolower(pathinfo($_FILES['profile_photo']['name'], PATHINFO_EXTENSION));
        $allowedExt = ['jpg', 'jpeg', 'png', 'webp'];

        if (in_array($ext, $allowedExt, true) && $fileSize > 0 && $fileSize <= 2 * 1024 * 1024) {
            $uploadDir = __DIR__ . '/../uploads/avatars/';
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0777, true);
            }

            $newFileName = 'user_' . (int) $userId . '_' . time() . '.' . $ext;
            if (move_uploaded_file($tmpName, $uploadDir . $newFileName)) {
                if (!empty($photoFilename) && file_exists($uploadDir . $photoFilename)) {
                    @unlink($uploadDir . $photoFilename);
                }
                $photoFilename = $newFileName;
            }
        }
    }

    if ($contactInfo !== '') {
        $saveStmt = $conn->prepare("UPDATE user_profiles SET contact_info, full_name = ?, faculty = ?, programme = ?, semester = ?, phone = ?, profile_photo = ? WHERE user_id = ?");
        $saveStmt->bind_param("sssssssi", $contactInfo, $contactInfo, $fullName, $matricNo, $faculty, $programme, $semester, $phone, $photoFilename, $userId);
        $saveStmt->execute();
        $saveStmt->close();

        header("Location: profile.php?saved=1");
        exit();
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PeerLearn | My Profile</title>
    <link rel="stylesheet" href="../assets/css/student.css">
</head>

<body>
    <aside class="side">
        <div class="brand">
            <img src="../assets/images/logo.jpeg" alt="PeerLearn">
        </div>

        <small>STUDENT NAVIGATION</small>

        <nav>
            <a href="dashboard.html" class=""><i></i>Dashboard</a>
            <a href="tutor-profile.html" class=""><i></i>Tutor Profile</a>
            <a href="schedule.php" class=""><i></i>Available Schedule</a>
            <a href="bookings.html" class=""><i></i>My Bookings</a>
            <a href="attendance.html" class=""><i></i>Attendance &amp; Learning Materials</a>
            <a href="feedback.html" class=""><i></i>Feedback</a>
            <a href="profile.php" class="active"><i></i>My Profile</a>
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
                <span class="av"><?= htmlspecialchars(strtoupper(substr($profile['full_name'] ?? 'ST', 0, 2))) ?></span>
                <div>
                    <b><?= htmlspecialchars($profile['full_name'] ?? 'Student') ?></b><br>
                    <small><?= htmlspecialchars(ucfirst(strtolower($profile['role'] ?? 'Student'))) ?> &bull; <?= htmlspecialchars($profile['matric_no']) ?></small>
                </div>
            </div>
        </header>

        <main>
            <div class="title">
                <div>
                    <small class="eyebrow">STUDENT ACCOUNT</small>
                    <h1>My Profile</h1>
                    <p>View and manage your personal and academic information.</p>
                </div>

                <span class="chip">✓ Student record verified</span>
            </div>

            <section class="card">
                <div class="card-h">
                    <div>
                        <small class="eyebrow">SECTION 1 · PROFILE INFORMATION</small>
                        <h2>Personal Details</h2>
                    </div>

                    <button type="button" class="btn ghost" id="edit">Edit Profile</button>
                </div>

                <form method="post" enctype="multipart/form-data">
                    <div class="tutor">
                        <div class="photo small" style="padding: 8px; font-size: 12px; text-align: center;">
                            <?php if (!empty($profile['profile_photo'])): ?>
                                <img src="<?= htmlspecialchars('../uploads/avatars/' . rawurlencode(basename($profile['profile_photo']))) ?>"
                                    alt="Student ID Photo"
                                    style="width: 140px; height: 140px; object-fit: cover; border-radius: 8PX; display: block; margin: 0 auto 6px;">
                            <?php else: ?>
                                <span style="display: block; margin-bottom: 6px; font-size: 12px;">No Profile Photo</span>
                            <?php endif; ?>
                        </div>


                        <div class=" grid c2">
                            <label class="">
                                Full Name
                                <input name="full_name" value="<?= htmlspecialchars($profile['full_name'] ?? 'Ahmad Daniel') ?>" readonly data-edit>
                            </label>

                            <label class="">
                                Matric Number
                                <input name="matric" value="<?= htmlspecialchars($profile['matric_no'] ?? 'CB21045') ?>" readonly>
                            </label>

                            <label class="">
                                Institutional Email
                                <input name="email" value="<?= htmlspecialchars($profile['contact_info'] ?? 'student@example.com') ?>" readonly>
                            </label>

                            <label class="">
                                Faculty
                                <input name="faculty" value="<?= htmlspecialchars($profile['faculty'] ?? 'Faculty of Computing') ?>" readonly>
                            </label>

                            <label class="full">
                                Current Semester
                                <?php $rawSemester = trim((string) ($profile['semester'] ?? ''));
                                if ($rawSemester === '') {
                                    $displaySemester = 'Semester 1 2026/2027';
                                } else if (ctype_digit($rawSemester)) {
                                    $displaySemester = 'Semester ' . $rawSemester . ' 2026/2027';
                                } else {
                                    $displaySemester = $rawSemester;
                                }
                                ?>
                                <input name="semester" value="<?= htmlspecialchars($displaySemester) ?>" readonly>
                            </label>

                            <label class=" full">
                                Course / Programme
                                <input name="programme" value="<?= htmlspecialchars($profile['programme'] ?? 'Bachelor of Computer Science (Software Engineering)')  ?>" readonly>
                            </label>

                            <label class="full">
                                Contact Number
                                <input name="phone" value="<?= htmlspecialchars($profile['phone'] ?? '012-000 0000') ?> " readonly data-edit>
                            </label>
                        </div>
                    </div>
                </form>

                <section class="card">
                    <div class="card-h">
                        <div>
                            <small class="eyebrow">SECTION 2 · ACADEMIC INFORMATION</small>
                            <h2>Enrolled Modules &amp; SPM Baseline</h2>
                        </div>

                        <span class="tag blue">Admissions verified</span>
                    </div>

                    <h3>Part A · Selected Subjects</h3>

                    <div class="grid c3">
                        <?php
                        $description = [
                            'BUM1113' => 'Strengthen essential mathematical concepts through guided practice.',
                            'BUM1223' => 'Build confidence in core algebra, functions, and problem-solving techniques.',
                            'BSP1123' => 'Understand mechanics, forces, and foundational physics principles.',
                        ];
                        ?>
                        <?php if (!empty($subjects)): ?>
                            <?php foreach ($subjects as $subj) : ?>
                                <?php $code = $subj['subject_code']; ?>
                                <div class="box">
                                    <span class="tag blue"><?= htmlspecialchars($code) ?></span>
                                    <h3><?= htmlspecialchars($subj['subject_name']) ?></h3>
                                    <p><?= htmlspecialchars($description[$code] ?? 'Selected subject module') ?></p>
                                    <hr>
                                    <small>Assigned Tutor</small><br>
                                    <b>Muhammad Faris Bin Hasbullah</b>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>

                    <h3>Part B · SPM Results</h3>

                    <div class="scroll">
                        <table id="">
                            <thead>
                                <tr>
                                    <th>SPM subject</th>
                                    <th>Grade</th>
                                    <th>Qualification status</th>
                                </tr>
                            </thead>

                            <tbody>
                                <?php foreach ($spmRows as $spm): ?>
                                    <?php
                                    $status = $spm['qualification_status'] ?? 'Pending';
                                    $statusLower = strtolower(trim($status));

                                    if ($statusLower === 'verified') {
                                        $badgeStyle = 'background:#e6f4ea;color:#1e6f3b;';
                                        $label = '✓ Verified';
                                    } elseif (in_array($statusLower, ['cancel', 'cancelled', 'canceled', 'rejected'], true)) {
                                        $badgeStyle = 'background:#fce8e6;color:#b3261e;';
                                        $label = htmlspecialchars($status);
                                    } else {
                                        $badgeStyle = 'background:#fdf3d7;color:#c25900;';
                                        $label = htmlspecialchars($status);
                                    }
                                    ?>
                                    <tr>
                                        <td><strong><?= htmlspecialchars($spm['subject_name']) ?></strong></td>
                                        <td>
                                            <span style="display:inline-block;padding:3px 10px;border-radius:8px;background:#e8f1fc;color:#1d5fd6;font-weight:700;font-size:0.9rem;">
                                                <?= htmlspecialchars($spm['grade']) ?>
                                            </span>
                                        </td>
                                        <td>
                                            <span style="display:inline-block;padding:4px 12px;border-radius:8px;font-weight:600;font-size:0.9rem;<?= $badgeStyle ?>">
                                                <?= $label ?>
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

    <div class="toast" role="status"></div>

    <script src="../assets/js/student.js"></script>

</body>

</html>