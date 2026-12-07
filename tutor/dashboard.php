<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/slot_functions.php';

$tutorId = require_tutor();
$slots   = getMySlots($conn, $tutorId);
$summary = getSlotSummary($conn, $tutorId);

$fullName = 'Muhammad Faris Bin Hasbullah';
$matricNo = 'PT2024-001';

$stmt = $conn->prepare("SELECT full_name, matric_no FROM user_profiles WHERE user_id = ? LIMIT 1");
if ($stmt) {
    $stmt->bind_param("i", $tutorId);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($row = $res->fetch_assoc()) {
        if (!empty($row['full_name'])) {
            $fullName = $row['full_name'];
        }
        if (!empty($row['matric_no'])) {
            $matricNo = $row['matric_no'];
        }
    }
    $stmt->close();
}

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
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PeerLearn | Tutor Dashboard — My Tutoring Slots</title>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;700&family=Manrope:wght@700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/student.css">
</head>

<body>
    <aside class="side">
        <div class="brand">
            <img src="../assets/images/logo.jpeg" alt="PeerLearn">
        </div>

        <small>TUTOR NAVIGATION</small>

        <nav>
            <a href="dashboard.php" class="active"><i>▦</i>Dashboard</a>
            <a href="profile.php" class=""><i>☺</i>Manage Tutor Profile</a>
            <a href="schedule.php" class=""><i>◷</i>Manage Schedule</a>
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

            <input type="search" id="tutorSearch" placeholder="Search slots, subjects, dates, or status...">

            <div class="me">
                <span class="av"><?= htmlspecialchars($initials) ?></span>
                <div>
                    <b><?= htmlspecialchars($fullName) ?></b><br>
                    <small>Tutor · <?= htmlspecialchars($matricNo) ?></small>
                </div>
            </div>
        </header>

        <main>
            <div class="title">
                <div>
                    <small class="eyebrow">TUTOR PORTAL</small>
                    <h1>My Tutoring Slots</h1>
                    <p>Welcome back, <?= htmlspecialchars($fullName) ?> — manage your offered tutoring slots and session availability.</p>
                </div>

                <a class="btn" href="create_slot.php">+ Offer a new slot</a>
            </div>

            <?php if (isset($_GET['created'])): ?>
                <div class="card" style="background:#e6f6ea;border-color:#b7e2c0;color:#166534;">
                    Slot created successfully.
                </div>
            <?php elseif (isset($_GET['cancelled'])): ?>
                <div class="card" style="background:#e6f6ea;border-color:#b7e2c0;color:#166534;">
                    Slot cancelled successfully.
                </div>
            <?php elseif (isset($_GET['error'])): ?>
                <div class="card" style="background:#fdecec;border-color:#f3bdbd;color:#991b1b;">
                    <?= htmlspecialchars($_GET['error']) ?>
                </div>
            <?php endif; ?>

            <div class="grid c4">
                <div class="card stat">
                    <i class="blue">▤</i>
                    <div>
                        <small>Total</small>
                        <strong><?= (int) ($summary['total'] ?? 0) ?></strong>
                        <small>All offered slots</small>
                    </div>
                </div>

                <div class="card stat">
                    <i class="green">✓</i>
                    <div>
                        <small>Available</small>
                        <strong><?= (int) ($summary['available'] ?? 0) ?></strong>
                        <small>Open for student booking</small>
                    </div>
                </div>

                <div class="card stat">
                    <i class="amber">◷</i>
                    <div>
                        <small>Booked</small>
                        <strong><?= (int) ($summary['booked'] ?? 0) ?></strong>
                        <small>Reserved tutoring slots</small>
                    </div>
                </div>

                <div class="card stat">
                    <i class="blue">☺</i>
                    <div>
                        <small>Completed</small>
                        <strong><?= (int) ($summary['completed'] ?? 0) ?></strong>
                        <small>Finished sessions</small>
                    </div>
                </div>
            </div>

            <section class="card">
                <div class="card-h">
                    <div>
                        <small class="eyebrow">TUTORING SLOT REGISTER</small>
                        <h2>My Tutoring Slots</h2>
                    </div>

                    <a href="create_slot.php">+ OFFER A NEW SLOT ›</a>
                </div>

                <?php if (empty($slots)): ?>
                    <p>You have not offered any slots yet.</p>
                <?php else: ?>
                    <div class="scroll">
                        <table>
                            <thead>
                                <tr>
                                    <th>Subject</th>
                                    <th>Date</th>
                                    <th>Start time</th>
                                    <th>Status</th>
                                    <th>Bookings</th>
                                    <th>Agenda</th>
                                    <th>Action</th>
                                </tr>
                            </thead>

                            <tbody>
                                <?php foreach ($slots as $s): ?>
                                    <?php
                                    $statusVal = (string) ($s['status'] ?? '');
                                    $badgeClass = 'ghost';
                                    if ($statusVal === 'Available') {
                                        $badgeClass = 'green';
                                    } elseif ($statusVal === 'Booked') {
                                        $badgeClass = 'amber';
                                    }
                                    ?>
                                    <tr>
                                        <td>
                                            <b><?= htmlspecialchars($s['subject_code'] ?? '') ?></b><br>
                                            <small><?= htmlspecialchars($s['subject_name'] ?? '') ?></small>
                                        </td>
                                        <td><?= htmlspecialchars($s['date'] ?? '') ?></td>
                                        <td><?= htmlspecialchars(substr((string) ($s['time'] ?? ''), 0, 5)) ?></td>
                                        <td>
                                            <span class="tag <?= htmlspecialchars($badgeClass) ?>">
                                                <?= htmlspecialchars($statusVal) ?>
                                            </span>
                                        </td>
                                        <td><?= (int) ($s['bookings'] ?? 0) ?></td>
                                        <td><?= htmlspecialchars($s['agenda'] ?? '') ?></td>
                                        <td>
                                            <?php if ($statusVal === 'Available'): ?>
                                                <form method="post" action="cancel_slot.php"
                                                      onsubmit="return confirm('Cancel this slot?');">
                                                    <input type="hidden" name="slot_id" value="<?= (int) ($s['slot_id'] ?? 0) ?>">
                                                    <button type="submit" class="btn ghost">Cancel</button>
                                                </form>
                                            <?php else: ?>
                                                &mdash;
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>

            <footer>
                &copy; 2026 PeerLearn · Universiti Malaysia Pahang Al-Sultan Abdullah (UMPSA)
            </footer>
        </main>
    </div>

    <div class="toast" role="status"></div>

    <script src="../assets/js/tutor.js" defer></script>
</body>

</html>