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

$metricCapacityTotal = 0;
$metricCapacityAvail = 0;
$metricEngagement    = 0;
$metricConstraints   = 0;

$tutorFilterId = (int) ($_SESSION['tutor_id'] ?? $_SESSION['user_id'] ?? 0);
$metricSql = "SELECT `status` FROM `subject_timeslots`";
if ($tutorFilterId > 0) {
    $metricSql .= " WHERE `tutor_id` = " . $tutorFilterId;
}

$metricRes = $conn->query($metricSql);
if ($metricRes) {
    while ($mRow = $metricRes->fetch_assoc()) {
        $metricCapacityTotal++;
        $st = strtoupper(trim((string) ($mRow['status'] ?? '')));
        if ($st === 'AVAILABLE') {
            $metricCapacityAvail++;
        } elseif (in_array($st, ['BOOKED', 'CONFIRMED', 'RESERVED'], true)) {
            $metricEngagement++;
        } elseif (in_array($st, ['UNAVAILABLE', 'BLOCKED', 'BLACKOUT', 'CLOSED'], true)) {
            $metricConstraints++;
        }
    }
    $metricRes->free();
}
$avatarUrl = $avatarUrl ?? null;

$rawTutorName = trim((string) ($tutorName ?? ($fullName ?? ($tutorRow['full_name'] ?? ($user['full_name'] ?? 'MUHAMMAD FARIS BIN HASBULLAH')))));
$nameParts    = preg_split('/\s+/', $rawTutorName) ?: ['Muhammad', 'Faris'];
$tutorName    = strtoupper($rawTutorName);

$initials     = $initials ?? strtoupper(
    substr($nameParts[0] ?? 'M', 0, 1) .
        substr($nameParts[1] ?? ($nameParts[0] ?? 'F'), 0, 1)
);

$dbTutorId    = trim((string) ($tutorId ?? ($tutorRow['tutor_id'] ?? ($user['tutor_id'] ?? '2'))));
$tutorMatric  = $tutorMatric ?? ($dbTutorId !== '' ? 'ID#' . $dbTutorId : ($matricNo ?? 'ID#2'));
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
    <style>
        .grid.c3 {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 16px;
            width: 100%;
            align-items: stretch;
        }

        .grid.c3>.card {
            height: 100%;
            margin: 0;
            box-sizing: border-box;
            min-width: 0;
        }
    </style>
</head>

<script>
    (function() {
        let draggedSlotId = null;

        document.addEventListener('dragstart', function(e) {
            const item = e.target.closest('[data-slot-id]');
            if (!item) return;
            draggedSlotId = item.getAttribute('data-slot-id');
            e.dataTransfer.effectAllowed = 'move';
            e.dataTransfer.setData('text/plain', draggedSlotId);
            item.classList.add('dragging');
        });

        document.addEventListener('dragend', function(e) {
            const item = e.target.closest('[data-slot-id]');
            if (item) item.classList.remove('dragging');
            document.querySelectorAll('.drag-over').forEach(el => el.classList.remove('drag-over'));
            draggedSlotId = null;
        });

        document.addEventListener('dragover', function(e) {
            const target = e.target.closest('[data-day-date], [data-slot-id]');
            if (!target || !draggedSlotId) return;
            e.preventDefault();
            target.classList.add('drag-over');
        });

        document.addEventListener('dragleave', function(e) {
            const target = e.target.closest('[data-day-date], [data-slot-id]');
            if (target) target.classList.remove('drag-over');
        });

        document.addEventListener('drop', function(e) {
            const dropZone = e.target.closest('[data-day-date]');
            const slotId = draggedSlotId || e.dataTransfer.getData('text/plain');
            document.querySelectorAll('.drag-over').forEach(el => el.classList.remove('drag-over'));
            if (!dropZone || !slotId) return;
            e.preventDefault();

            const newDate = dropZone.getAttribute('data-day-date');
            const draggedEl = document.querySelector('[data-slot-id="' + slotId + '"]');
            if (draggedEl) {
                dropZone.appendChild(draggedEl);
            }
        });
    })();
</script>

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
        <header class="top" style="display:flex; align-items:center; justify-content:space_between; gap:16px; width:100%">
            <div style="display:flex; align-items:center; gap:12px; flex:1; min-width:0;">
                <button class="menu" type="button" aria-label="Menu">☰</button>
                <input type="search" id="tutorSearch" placeholder="Search subjects, dates, or status...">
            </div>
            <div style="display:flex; align-items:center; gap:14px; flex-shrink:0;">
                <div class="top-right-tools" style="display:flex; align-items:center;">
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
                            <small>ID:
                                <?= htmlspecialchars($tutorMatric) ?> · Peer Tutor Active
                            </small>
                        </div>
                    </div>
        </header>

        <main>
            <div style="margin-bottom: 16px;">
                <small class="eyebrow">TUTOR PORTAL</small>
                <h1 style="margin: 2px 0 4px;">Manage Schedule</h1>

                <div style="display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap; width:100%;">
                    <p style="margin:0;">Create new tutoring slots and manage your scheduled teaching sessions.</p>

                    <?php
                    $rawName = trim((string) ($fullName ?? ($tutorRow['full_name'] ?? ($user['full_name'] ?? 'Tutor'))));
                    $nameParts = preg_split('/\s+/', $rawName) ?: ['Tutor'];
                    $shortName = ucwords(strtolower(implode(' ', array_slice($nameParts, 0, 2))));

                    $dbTutorId = trim((string) ($tutorId ?? ($tutorRow['tutor_id'] ?? ($user['tutor_id'] ?? '2'))));
                    $formattedTutorId = $dbTutorId !== '' ? 'ID#' . $dbTutorId : '';
                    ?>
                    <div style="display:inline-flex; align-items:center; gap:5px; padding:3px 9px; border-radius:999px; background:#ecfdf5; border:1px solid #a7f3d0; font-size:11px; line-height:1.15; color:#166534; white-space:nowrap; flex-shrink:0; margin-left:auto;">
                        <span aria-hidden="true" style="width:6px; height:6px; border-radius:999px; background:#16a34a; display:inline-block; flex-shrink:0;"></span>
                        <span><?= htmlspecialchars($shortName !== '' ? $shortName : 'Tutor') ?></span>
                        <?php if ($formattedTutorId !== ''): ?>
                            <span style="color:#4ade80;">·</span>
                            <span style="font-weight:600; color:#14532d;"><?= htmlspecialchars($formattedTutorId) ?></span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="grid c3" style="margin: 16px 0 20px;">
                <div class="card" style="display:flex; align-items:flex-start; gap:14px;">
                    <div aria-hidden="true" style="width:44px; height:44px; border-radius:12px; background:#eff6ff; color:#2563eb; display:flex; align-items:center; justify-content:center; font-size:20px; flex-shrink:0;">📅</div>
                    <div>
                        <small class="eyebrow">METRIC 01 · CAPACITY</small>
                        <h2 style="margin: 4px 0; font-size:28px; line-height:1.1;"><?= str_pad((string) $metricCapacityTotal, 2, '0', STR_PAD_LEFT) ?></h2>
                        <small>Total Slots · <?= (int) $metricCapacityAvail ?> available</small>
                    </div>
                </div>

                <div class="card" style="display:flex; align-items:flex-start; gap:14px;">
                    <div aria-hidden="true" style="width:44px; height:44px; border-radius:12px; background:#ecfdf5; color:#059669; display:flex; align-items:center; justify-content:center; font-size:20px; flex-shrink:0;">✅</div>
                    <div>
                        <small class="eyebrow">METRIC 02 · ENGAGEMENT</small>
                        <h2 style="margin: 4px 0; font-size:28px; line-height:1.1;"><?= str_pad((string) $metricEngagement, 2, '0', STR_PAD_LEFT) ?></h2>
                        <small>Upcoming Sessions · Confirmed bookings</small>
                    </div>
                </div>

                <div class="card" style="display:flex; align-items:flex-start; gap:14px;">
                    <div aria-hidden="true" style="width:44px; height:44px; border-radius:12px; background:#fffbeb; color:#d97706; display:flex; align-items:center; justify-content:center; font-size:20px; flex-shrink:0;">⏱️</div>
                    <div>
                        <small class="eyebrow">METRIC 03 · CONSTRAINTS</small>
                        <h2 style="margin: 4px 0; font-size:28px; line-height:1.1;"><?= str_pad((string) $metricConstraints, 2, '0', STR_PAD_LEFT) ?></h2>
                        <small>Unavailable Slots · Blackout periods</small>
                    </div>
                </div>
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
            <aside class="card" style="width:100%; box-sizing:border-box; margin:0 0 20px 0;">
                <div class="card-h" style="display:flex !important; flex-direction:row !important; align-items:center !important; justify-content:flex-start !important; gap:12px !important;">
                    <span aria-hidden="true" style="width:38px; height:38px; border-radius:10px; background:#eff6ff; color:#2563eb; display:inline-flex; align-items:center; justify-content:center; font-size:18px; flex-shrink:0; margin:0 !important;">
                        📅
                    </span>
                    <div style="display:flex; flex-direction:column; align-items:flex-start; text-align:left; margin:0 !important; margin-left:0 !important;">
                        <small class="eyebrow" style="display:block; text-align:left; margin:0 !important;">CREATE A TUTORING SLOT</small>
                        <h2 style="margin:2px 0 0 0 !important; text-align:left;">Add New Schedule</h2>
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
            <div style="width:100%;">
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