<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/slot_functions.php';
peerlearn_session_start();

$student_id = (int) current_user_id();
if ($student_id <= 0) {
    header('Location: ../login.php');
    exit;
}

$stmt = mysqli_prepare($conn, "SELECT role, contact_info FROM USER_PROFILES WHERE user_id = ? LIMIT 1");
if (!$stmt) {
    die('Unable to verify user profile.');
}
mysqli_stmt_bind_param($stmt, 'i', $student_id);
mysqli_stmt_execute($stmt);
$me = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

if (!$me || strtoupper((string) $me['role']) !== 'STUDENT') {
    header('Location: ../login.php');
    exit;
}

const MAX_SIZE = 5 * 1024 * 1024;
$allowed_ext = ['pdf', 'doc', 'docx', 'ppt', 'pptx', 'jpg', 'jpeg', 'png'];
$upload_dir = __DIR__ . '/../uploads/materials/';

function delete_material_file($path)
{
    $prefix = 'uploads/materials/';
    if ($path && strpos($path, $prefix) === 0 && strpos($path, '..') === false) {
        $full = __DIR__ . '/../' . $path;
        if (is_file($full)) {
            unlink($full);
        }
    }
}

$message = '';
$is_error = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $booking_id = (int) ($_POST['booking_id'] ?? 0);
    $action = $_POST['action'] ?? '';

    $sql = "SELECT b.booking_status, s.slot_id, s.material_file
            FROM BOOKING_ATTENDANCE b
            JOIN SUBJECT_TIMESLOTS s ON s.slot_id = b.slot_id
            WHERE b.booking_id = ? AND b.student_id = ?";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'ii', $booking_id, $student_id);
    mysqli_stmt_execute($stmt);
    $b = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

    if (!$b) {
        $message = 'Booking not found.';
        $is_error = true;

    } elseif ($action === 'delete') {
        if (empty($b['material_file'])) {
            $message = 'There is no material to delete.';
            $is_error = true;
        } else {
            $stmt1 = mysqli_prepare($conn, "UPDATE SUBJECT_TIMESLOTS SET material_file = NULL WHERE slot_id = ?");
            mysqli_stmt_bind_param($stmt1, 'i', $b['slot_id']);
            mysqli_stmt_execute($stmt1);
            delete_material_file($b['material_file']);
            $message = 'Material deleted.';
        }

    } elseif ($action === 'upload') {
        $f = $_FILES['material'] ?? null;
        if (!in_array(strtoupper($b['booking_status']), ['PENDING', 'CONFIRMED'], true)) {
            $message = 'Materials can only be uploaded for pending or confirmed bookings.';
            $is_error = true;
        } elseif (!$f || $f['error'] === UPLOAD_ERR_NO_FILE) {
            $message = 'Please choose a file to upload.';
            $is_error = true;
        } elseif ($f['error'] === UPLOAD_ERR_INI_SIZE || $f['error'] === UPLOAD_ERR_FORM_SIZE || $f['size'] > MAX_SIZE) {
            $message = 'The file is too large (maximum 5 MB).';
            $is_error = true;
        } elseif ($f['error'] !== UPLOAD_ERR_OK) {
            $message = 'Upload failed. Please try again.';
            $is_error = true;
        } else {
            $clean = preg_replace('/[^A-Za-z0-9._-]/', '_', basename($f['name']));
            $ext = strtolower(pathinfo($clean, PATHINFO_EXTENSION));
            if (!in_array($ext, $allowed_ext, true)) {
                $message = 'Unsupported file type. Allowed: ' . implode(', ', $allowed_ext) . '.';
                $is_error = true;
            } else {
                if (!is_dir($upload_dir)) {
                    mkdir($upload_dir, 0755, true);
                }
                $base = substr(str_replace('.', '_', pathinfo($clean, PATHINFO_FILENAME)), 0, 100);
                $name = bin2hex(random_bytes(6)) . '_' . $base . '.' . $ext;

                if (move_uploaded_file($f['tmp_name'], $upload_dir . $name)) {
                    $path = 'uploads/materials/' . $name;
                    $stmt1 = mysqli_prepare($conn, "UPDATE SUBJECT_TIMESLOTS SET material_file = ? WHERE slot_id = ?");
                    mysqli_stmt_bind_param($stmt1, 'si', $path, $b['slot_id']);
                    mysqli_stmt_execute($stmt1);
                    delete_material_file($b['material_file']);
                    $message = 'Material uploaded.';
                } else {
                    $message = 'Could not save the uploaded file.';
                    $is_error = true;
                }
            }
        }
    } else {
        $message = 'Invalid action.';
        $is_error = true;
    }
}

$sql = "SELECT b.booking_id, b.booking_status, sub.subject_name, t.contact_info AS tutor,
               s.`date`, s.`time`, s.material_file
        FROM BOOKING_ATTENDANCE b
        JOIN SUBJECT_TIMESLOTS s ON s.slot_id = b.slot_id
        JOIN SUBJECT sub         ON sub.subject_id = s.subject_id
        JOIN USER_PROFILES t     ON t.user_id = s.tutor_id
        WHERE b.student_id = ? AND b.booking_status IN ('PENDING', 'CONFIRMED', 'COMPLETED')
        ORDER BY s.`date` DESC, s.`time` DESC";
$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, 'i', $student_id);
mysqli_stmt_execute($stmt);
$bookings = mysqli_stmt_get_result($stmt);
?>
<?php
function status_tag($s)
{
    $s = strtoupper((string) $s);
    $map = [
        'CONFIRMED' => 'green',
        'COMPLETED' => 'green',
        'PRESENT' => 'green',
        'PENDING' => 'amber',
        'ABSENT' => 'red',
        'CANCELLED' => 'red',
        'DECLINED' => 'red'
    ];
    return '<span class="tag ' . ($map[$s] ?? 'blue') . '">' . htmlspecialchars($s) . '</span>';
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

    <link rel="stylesheet"
        href="../assets/css/student.css?v=<?= (int) (is_file(__DIR__ . '/../assets/css/student.css') ? filemtime(__DIR__ . '/../assets/css/student.css') : 0) ?>">
<link rel="stylesheet" href="../assets/css/dark-mode.css">

    <style>
        .notice.ok {
            background: #e4f7ee;
            border-color: #b7e2c0;
        }

        .notice.bad {
            background: #fdeaea;
            border-color: #f3bdbd;
        }

        .muted {
            color: #6b7a90;
        }

        td form {
            margin: 0;
        }
    </style>
</head>

<body>
    <?php $page = basename($_SERVER['PHP_SELF']); ?>
    <aside class="side">
        <div class="brand">
            <img src="../assets/images/logo.jpeg" alt="PeerLearn" onerror="this.remove()">
        </div>

        <small>STUDENT NAVIGATION</small>

        <nav>
            <a href="dashboard.php"><i>▦</i>Dashboard</a>
            <a href="tutor-profile.php"><i>♙</i>Tutor Profile</a>
            <a href="schedule.php"><i>◷</i>Available Schedule</a>
            <a href="bookings.php"><i>▤</i>My Bookings</a>
            <a href="payment.php"><i>▯</i>My Payment</a>
            <a href="cancel_booking.php" class="<?= $page == 'cancel_booking.php' ? 'active' : '' ?>"><i>✕</i>Cancel
                Booking</a>
            <a href="materials.php" class="<?= $page == 'materials.php' ? 'active' : '' ?>"><i>▯</i>Learning
                Materials</a>
            <a href="session_feedback.php"
                class="<?= $page == 'session_feedback.php' ? 'active' : '' ?>"><i>✎</i>Session Feedback</a>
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
                    <small class="eyebrow">LEARNING MATERIALS</small>
                    <h1>Learning Materials</h1>
                    <p>Upload a file for a session so your tutor can prepare. One file per session; uploading again
                        replaces it.</p>
                </div>
            </div>

            <?php if ($message): ?>
                <div class="notice <?= $is_error ? 'bad' : 'ok' ?>">
                    <?= htmlspecialchars($message) ?>
                </div>
            <?php endif; ?>

            <section class="card">
                <div class="card-h">
                    <div>
                        <h2>My Sessions</h2>
                    </div>
                    <span class="tag blue">Allowed:
                        <?= htmlspecialchars(implode(', ', $allowed_ext)) ?> (max 5 MB)
                    </span>
                </div>
                <?php if (mysqli_num_rows($bookings) === 0): ?>
                    <p>You have no active bookings.</p>
                <?php else: ?>
                    <div class="scroll">
                        <table>
                            <thead>
                                <tr>
                                    <th>Subject</th>
                                    <th>Tutor</th>
                                    <th>Date</th>
                                    <th>Time</th>
                                    <th>Status</th>
                                    <th>Material</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php while ($r = mysqli_fetch_assoc($bookings)):
                                    $active = in_array(strtoupper($r['booking_status']), ['PENDING', 'CONFIRMED'], true); ?>
                                    <tr>
                                        <td>
                                            <?= htmlspecialchars($r['subject_name']) ?>
                                        </td>
                                        <td>
                                            <?= htmlspecialchars($r['tutor']) ?>
                                        </td>
                                        <td>
                                            <?= htmlspecialchars($r['date']) ?>
                                        </td>
                                        <td>
                                            <?= htmlspecialchars(substr($r['time'], 0, 5)) ?>
                                        </td>
                                        <td>
                                            <?= status_tag($r['booking_status']) ?>
                                        </td>
                                        <td>
                                            <?php if (!empty($r['material_file'])): ?>
                                                <a href="../<?= htmlspecialchars($r['material_file']) ?>" target="_blank">
                                                    <?= htmlspecialchars(substr(basename($r['material_file']), 13)) ?>
                                                </a>
                                                <form method="post" style="display:inline"
                                                    onsubmit="return confirm('Delete this material?');">
                                                    <input type="hidden" name="booking_id" value="<?= (int) $r['booking_id'] ?>">
                                                    <input type="hidden" name="action" value="delete">
                                                    <button class="btn ghost" type="submit">Delete</button>
                                                </form><br>
                                            <?php endif; ?>
                                            <?php if ($active): ?>
                                                <form method="post" enctype="multipart/form-data">
                                                    <input type="hidden" name="booking_id" value="<?= (int) $r['booking_id'] ?>">
                                                    <input type="hidden" name="action" value="upload">
                                                    <input type="file" name="material" required>
                                                    <button class="btn" type="submit">
                                                        <?= empty($r['material_file']) ? 'Upload' : 'Replace' ?>
                                                    </button>
                                                </form>
                                            <?php elseif (empty($r['material_file'])): ?>
                                                <span class="muted">-</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>
        </main>
    </div>
</body>
<script src="../assets/js/darkmode.js"></script>

</html>