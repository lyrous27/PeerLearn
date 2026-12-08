<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/slot_functions.php';
peerlearn_session_start();

$tutorId = (int) current_user_id();
if ($tutorId <= 0) {
    header('Location: ../login.php');
    exit;
}

$checkStmt = $conn->prepare("SELECT role FROM USER_PROFILES WHERE user_id = ? LIMIT 1");
if (!$checkStmt) {
    die('Unable to verify user profile.');
}
$checkStmt->bind_param("i", $tutorId);
$checkStmt->execute();
$roleRow = $checkStmt->get_result()->fetch_assoc();
$checkStmt->close();

if (!$roleRow || strtoupper((string) $roleRow['role']) !== 'TUTOR') {
    header('Location: ../login.php');
    exit;
}

$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fullName = trim((string) ($_POST['full_name'] ?? ''));
    $contactInfo = trim((string) ($_POST['contact_info'] ?? ''));
    $phone = trim((string) ($_POST['phone'] ?? ''));
    $faculty = trim((string) ($_POST['faculty'] ?? ''));
    $programme = trim((string) ($_POST['programme'] ?? ''));
    $semester = trim((string) ($_POST['semester'] ?? ''));

    if ($fullName === '' || $contactInfo === '') {
        $error = 'Full name and contact info are required.';
    } else {
        $updateStmt = $conn->prepare(
            "UPDATE USER_PROFILES
             SET full_name = ?, contact_info = ?, phone = ?, faculty = ?, programme = ?, semester = ?
             WHERE user_id = ?"
        );
        if (!$updateStmt) {
            $error = 'Unable to update tutor profile.';
        } else {
            $updateStmt->bind_param(
                "ssssssi",
                $fullName,
                $contactInfo,
                $phone,
                $faculty,
                $programme,
                $semester,
                $tutorId
            );
            if ($updateStmt->execute()) {
                $message = 'Tutor profile updated successfully.';
            } else {
                $error = 'Failed to save changes.';
            }
            $updateStmt->close();
        }
    }
}

$profile = [
    'full_name' => 'Muhammad Faris Bin Hasbullah',
    'matric_no' => 'PT2024-001',
    'role' => 'TUTOR',
    'contact_info' => '',
    'phone' => '',
    'faculty' => '',
    'programme' => '',
    'semester' => '',
    'profile_photo' => '',
];

$stmt = $conn->prepare(
    "SELECT full_name, matric_no, role, contact_info, phone, faculty, programme, semester, profile_photo
     FROM USER_PROFILES
     WHERE user_id = ? LIMIT 1"
);
if ($stmt) {
    $stmt->bind_param("i", $tutorId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    if ($row) {
        foreach ($profile as $k => $v) {
            if (array_key_exists($k, $row) && $row[$k] !== null) {
                $profile[$k] = $row[$k];
            }
        }
    }
    $stmt->close();
}

$displayName = $profile['full_name'] !== '' ? $profile['full_name'] : 'Muhammad Faris Bin Hasbullah';
$displayMatric = $profile['matric_no'] !== '' ? $profile['matric_no'] : 'PT2024-001';

$initials = '';
foreach (preg_split('/\s+/', trim($displayName)) as $part) {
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
</head>

<body>
    <aside class="side">
        <div class="brand">
            <img src="../assets/images/logo.jpeg" alt="PeerLearn">
        </div>

        <small>TUTOR NAVIGATION</small>

        <nav>
            <a href="dashboard.php" class="active"><i>📊</i>Dashboard</a>
            <a href="profile.php" class=""><i>😄</i>Manage Tutor Profile</a>
            <a href="schedule.php" class=""><i>🕑</i>Manage Schedule</a>
            <a href="bookings.php" class=""><i>📑</i>Manage Bookings</a>
            <a href="attendance.php" class=""><i>✔️</i>Attendance Management</a>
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

            <input type="search" id="tutorSearch" placeholder="Search profile details...">

            <div class="me">
                <span class="av"><?= htmlspecialchars($initials) ?></span>
                <div>
                    <b><?= htmlspecialchars($displayName) ?></b><br>
                    <small>Tutor · <?= htmlspecialchars($displayMatric) ?></small>
                </div>
            </div>
        </header>

        <main>
            <div class="title">
                <div>
                    <small class="eyebrow">TUTOR PORTAL</small>
                    <h1>Manage Tutor Profile</h1>
                    <p>View and update your tutor contact information and academic profile.</p>
                </div>

                <span class="chip blue"><?= htmlspecialchars(strtoupper((string) $profile['role'])) ?></span>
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

            <div class="grid c21">
                <section class="card">
                    <div class="card-h">
                        <div>
                            <small class="eyebrow">PROFILE INFORMATION</small>
                            <h2>Edit Tutor Details</h2>
                        </div>
                    </div>

                    <form method="post" action="profile.php">
                        <div class="grid c2">
                            <label>
                                Full Name
                                <input type="text" name="full_name"
                                    value="<?= htmlspecialchars((string) $profile['full_name']) ?>" required>
                            </label>

                            <label>
                                Matric No.
                                <input type="text" value="<?= htmlspecialchars((string) $profile['matric_no']) ?>"
                                    readonly>
                            </label>

                            <label>
                                Contact Info (Email / Handle)
                                <input type="text" name="contact_info"
                                    value="<?= htmlspecialchars((string) $profile['contact_info']) ?>" required>
                            </label>

                            <label>
                                Phone Number
                                <input type="text" name="phone"
                                    value="<?= htmlspecialchars((string) $profile['phone']) ?>">
                            </label>

                            <label>
                                Faculty
                                <input type="text" name="faculty"
                                    value="<?= htmlspecialchars((string) $profile['faculty']) ?>">
                            </label>

                            <label>
                                Programme
                                <input type="text" name="programme"
                                    value="<?= htmlspecialchars((string) $profile['programme']) ?>">
                            </label>

                            <label class="full">
                                Semester
                                <input type="text" name="semester"
                                    value="<?= htmlspecialchars((string) $profile['semester']) ?>">
                            </label>
                        </div>

                        <div class="actions">
                            <button type="submit" class="btn">Save Profile</button>
                        </div>
                    </form>
                </section>

                <aside class="card">
                    <div class="card-h">
                        <div>
                            <small class="eyebrow">ACCOUNT SUMMARY</small>
                            <h2>Tutor Card</h2>
                        </div>
                    </div>

                    <div class="photo small" style="margin-bottom:12px;">
                        <?php if (!empty($profile['profile_photo'])): ?>
                            <img src="../<?= htmlspecialchars((string) $profile['profile_photo']) ?>" alt="Tutor Photo"
                                style="width:88px;height:88px;border-radius:50%;object-fit:cover;margin-bottom:8px;">
                        <?php else: ?>
                            <div class="av" style="width:64px;height:64px;font-size:22px;margin-bottom:8px;">
                                <?= htmlspecialchars($initials) ?>
                            </div>
                        <?php endif; ?>
                        <b><?= htmlspecialchars($displayName) ?></b>
                        <small><?= htmlspecialchars($displayMatric) ?></small>
                    </div>

                    <ul class="list">
                        <li>
                            <span>Role</span>
                            <b><?= htmlspecialchars(strtoupper((string) $profile['role'])) ?></b>
                        </li>
                        <li>
                            <span>Faculty</span>
                            <b><?= htmlspecialchars((string) ($profile['faculty'] !== '' ? $profile['faculty'] : '-')) ?></b>
                        </li>
                        <li>
                            <span>Programme</span>
                            <b><?= htmlspecialchars((string) ($profile['programme'] !== '' ? $profile['programme'] : '-')) ?></b>
                        </li>
                        <li>
                            <span>Semester</span>
                            <b><?= htmlspecialchars((string) ($profile['semester'] !== '' ? $profile['semester'] : '-')) ?></b>
                        </li>
                    </ul>
                </aside>
            </div>

            <footer>
                &copy; 2026 PeerLearn · Universiti Malaysia Pahang Al-Sultan Abdullah (UMPSA)
            </footer>
        </main>
    </div>

    <div class="toast" role="status"></div>

    <script src="../assets/js/tutor.js" defer></script>
</body>

</html>