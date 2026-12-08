<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/slot_functions.php';
peerlearn_session_start();

$tutorId = (int) current_user_id();
if ($tutorId <= 0) {
    header('Location: ../login.php');
    exit;
}
peerlearn_session_start();

$tutorId = (int) current_user_id();
if ($tutorId <= 0) {
    header('Location: ../login.php');
    exit;
}

$checkStmt = $conn->prepare("SELECT role, full_name, matric_no FROM user_profiles WHERE user_id = ? LIMIT 1");
if (!$checkStmt) {
    die('Unable to verify user profile.');
}
$checkStmt->bind_param("i", $tutorId);
$checkStmt->execute();
$me = $checkStmt->get_result()->fetch_assoc();
$checkStmt->close();

if (!$me || strtoupper((string) ($me['role'] ?? '')) !== 'TUTOR') {
    header('Location: ../login.php');
    exit;
}

$fullName = !empty($me['full_name']) ? (string) $me['full_name'] : 'Muhammad Faris Bin Hasbullah';
$matricNo = !empty($me['matric_no']) ? (string) $me['matric_no'] : 'PT2024-001';

$initials = '';
foreach (preg_split('/\s+/', trim($fullName)) as $part) {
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

$message = '';
$error = '';

// Ambil semua subjek untuk menu dropdown
$subjects = [];
$subjRes = $conn->query("SELECT subject_id, subject_code, subject_name FROM subject ORDER BY subject_name ASC");
if ($subjRes) {
    while ($sRow = $subjRes->fetch_assoc()) {
        $subjects[] = $sRow;
    }
    $subjRes->free();
}

// Tambah slot baharu ke jadual subject_timeslots
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add_slot') {
    $subjectId = (int) ($_POST['subject_id'] ?? 0);
    $date = trim((string) ($_POST['date'] ?? ''));
    $time = trim((string) ($_POST['time'] ?? ''));
    $agenda = trim((string) ($_POST['agenda'] ?? ''));

    if ($subjectId <= 0 || $date === '' || $time === '') {
        $error = 'Please select a subject, date, and time.';
    } else {
        if (strlen($time) === 5) {
            $time .= ':00';
        }
        $status = 'Available';
        $agendaVal = ($agenda !== '') ? $agenda : null;

        $insStmt = $conn->prepare(
            "INSERT INTO subject_timeslots (tutor_id, subject_id, `date`, `time`, `status`, agenda)
             VALUES (?, ?, ?, ?, ?, ?)"
        );
        if (!$insStmt) {
            $error = 'Unable to prepare slot creation: ' . $conn->error;
        } else {
            $insStmt->bind_param("iissss", $tutorId, $subjectId, $date, $time, $status, $agendaVal);
            if ($insStmt->execute()) {
                $message = 'New tutoring slot added.';
            } else {
                $error = 'Failed to add slot: ' . $insStmt->error;
            }
            $insStmt->close();
        }
    }
}

// Padam slot jika masih Available
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_slot') {
    $slotId = (int) ($_POST['slot_id'] ?? 0);
    if ($slotId > 0) {
        $delStmt = $conn->prepare(
            "DELETE FROM subject_timeslots
             WHERE slot_id = ? AND tutor_id = ? AND UPPER(`status`) = 'AVAILABLE'"
        );
        if ($delStmt) {
            $delStmt->bind_param("ii", $slotId, $tutorId);
            if ($delStmt->execute() && $delStmt->affected_rows > 0) {
                $message = 'Available slot removed.';
            } else {
                $error = 'Only Available slots belonging to you can be deleted.';
            }
            $delStmt->close();
        }
    }
}

// Senarai semua slot milik tutor
$slots = [];
$listStmt = $conn->prepare(
    "SELECT s.slot_id, s.`date`, s.`time`, s.`status`, s.agenda, s.material_file,
            sub.subject_code, sub.subject_name
     FROM subject_timeslots s
     LEFT JOIN subject sub ON sub.subject_id = s.subject_id
     WHERE s.tutor_id = ?
     ORDER BY s.`date` ASC, s.`time` ASC"
);
if ($listStmt) {
    $listStmt->bind_param("i", $tutorId);
    $listStmt->execute();
    $res = $listStmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $slots[] = $row;
    }
    $listStmt->close();
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PeerLearn | Manage Schedule</title>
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
            <a href="dashboard.php" class=""><i>▦</i>Dashboard</a>
            <a href="profile.php" class=""><i>☺</i>Manage Tutor Profile</a>
            <a href="schedule.php" class="active"><i>◷</i>Manage Schedule</a>
            <a href="bookings.php" class=""><i>▤</i>Manage Bookings</a>
            <a href="attendance.php" class=""><i>✓</i>Attendance Management</a>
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

            <input type="search" id="tutorSearch" placeholder="Search subjects, dates, or status...">

            <div class="me">
                <span class="av">
                    <?= htmlspecialchars($initials) ?>
                </span>
                <div>
                    <b>
                        <?= htmlspecialchars($fullName) ?>
                    </b><br>
                    <small>Tutor ·
                        <?= htmlspecialchars($matricNo) ?>
                    </small>
                </div>
            </div>
        </header>

        <main>
            <div class="title">
                <div>
                    <small class="eyebrow">TUTOR PORTAL</small>
                    <h1>Manage Schedule</h1>
                    <p>Create new tutoring slots and manage your scheduled teaching sessions.</p>
                </div>

                <span class="chip blue">
                    <?= count($slots) ?> Slots
                </span>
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
                            <small class="eyebrow">SCHEDULED SLOTS</small>
                            <h2>My Tutoring Schedule</h2>
                        </div>
                    </div>

                    <?php if (empty($slots)): ?>
                        <p>No tutoring slots scheduled yet. Use the form on the right to offer a slot.</p>
                    <?php else: ?>
                        <div class="scroll">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Subject</th>
                                        <th>Date</th>
                                        <th>Time</th>
                                        <th>Agenda</th>
                                        <th>Status</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($slots as $slot): ?>
                                        <?php
                                        $st = (string) ($slot['status'] ?? 'Available');
                                        $stUpper = strtoupper($st);
                                        $badge = 'ghost';
                                        if ($stUpper === 'AVAILABLE') {
                                            $badge = 'green';
                                        } elseif ($stUpper === 'BOOKED') {
                                            $badge = 'amber';
                                        } elseif ($stUpper === 'COMPLETED') {
                                            $badge = 'blue';
                                        }
                                        $subjLabel = trim(($slot['subject_code'] ?? '') . ' ' . ($slot['subject_name'] ?? ''));
                                        ?>
                                        <tr>
                                            <td><b>
                                                    <?= htmlspecialchars($subjLabel !== '' ? $subjLabel : 'Subject #' . (int) $slot['slot_id']) ?>
                                                </b></td>
                                            <td>
                                                <?= htmlspecialchars((string) ($slot['date'] ?? '')) ?>
                                            </td>
                                            <td>
                                                <?= htmlspecialchars(substr((string) ($slot['time'] ?? ''), 0, 5)) ?>
                                            </td>
                                            <td>
                                                <?= htmlspecialchars((string) (($slot['agenda'] ?? '') !== '' ? $slot['agenda'] : '-')) ?>
                                            </td>
                                            <td>
                                                <span class="tag <?= htmlspecialchars($badge) ?>">
                                                    <?= htmlspecialchars($st) ?>
                                                </span>
                                            </td>
                                            <td>
                                                <?php if ($stUpper === 'AVAILABLE'): ?>
                                                    <form method="post" action="schedule.php" style="display:inline;"
                                                        onsubmit="return confirm('Delete this available slot?');">
                                                        <input type="hidden" name="action" value="delete_slot">
                                                        <input type="hidden" name="slot_id" value="<?= (int) $slot['slot_id'] ?>">
                                                        <button type="submit" class="btn danger">Delete</button>
                                                    </form>
                                                <?php else: ?>
                                                    <small>Locked</small>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </section>

                <aside class="card">
                    <div class="card-h">
                        <div>
                            <small class="eyebrow">NEW SLOT</small>
                            <h2>Offer a New Slot</h2>
                        </div>
                    </div>

                    <form method="post" action="schedule.php">
                        <input type="hidden" name="action" value="add_slot">

                        <label>
                            Subject
                            <select name="subject_id" required>
                                <option value="">-- Select Subject --</option>
                                <?php foreach ($subjects as $subj): ?>
                                    <option value="<?= (int) $subj['subject_id'] ?>">
                                        <?= htmlspecialchars(trim(($subj['subject_code'] ?? '') . ' - ' . ($subj['subject_name'] ?? ''))) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </label>

                        <label>
                            Date
                            <input type="date" name="date" required>
                        </label>

                        <label>
                            Time
                            <input type="time" name="time" required>
                        </label>

                        <label>
                            Agenda (Optional)
                            <input type="text" name="agenda" placeholder="e.g. Algebra & Equations Revision">
                        </label>

                        <div class="actions">
                            <button type="submit" class="btn wide">+ Add Slot</button>
                        </div>
                    </form>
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