<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/slot_functions.php';
peerlearn_session_start();

ini_set('display_errors', '1');
error_reporting(E_ALL);

$startDate = $_GET['start_date'] ?? '2026-12-01';
$endDate   = $_GET['end_date']   ?? '2026-12-31';
$category  = $_GET['category']   ?? 'Complete performance report';

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate)) {
    $startDate = '2026-12-01';
}
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $endDate)) {
    $endDate   = '2026-12-31';
}

// 1. Booking status counts in date range
$statusCounts = ['PENDING' => 0, 'CONFIRMED' => 0, 'COMPLETED' => 0, 'CANCELLED' => 0];
$totalBookings = 0;

$sqlBookings = "
    SELECT UPPER(TRIM(ba.booking_status)) AS st, COUNT(*) AS cnt
    FROM booking_attendance ba
    INNER JOIN subject_timeslots s ON s.slot_id = ba.slot_id
    WHERE s.date BETWEEN ? AND ?
    GROUP BY UPPER(TRIM(ba.booking_status))
";
if ($stmt = $conn->prepare($sqlBookings)) {
    $stmt->bind_param('ss', $startDate, $endDate);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $st = $row['st'] ?? '';
        $cnt = (int) ($row['cnt'] ?? 0);
        if (isset($statusCounts[$st])) {
            $statusCounts[$st] = $cnt;
        }
        $totalBookings += $cnt;
    }
    $stmt->close();
}

$pendingCount   = $statusCounts['PENDING'];
$confirmedCount = $statusCounts['CONFIRMED'];
$completedCount = $statusCounts['COMPLETED'];
$cancelledCount = $statusCounts['CANCELLED'];

$pct = static fn(int $part, int $total): float => $total > 0 ? round(($part / $total) * 100, 1) : 0.0;
$completedRate  = $pct($completedCount, $totalBookings);
$cancelledRate  = $pct($cancelledCount, $totalBookings);

// 2. Total students (adjust role filter if user_profiles uses a different column)
$totalStudents = 0;
if ($res = $conn->query("SELECT COUNT(*) AS cnt FROM user_profiles WHERE UPPER(COALESCE(role, '')) = 'STUDENT'")) {
    $totalStudents = (int) (($res->fetch_assoc()['cnt'] ?? 0));
    $res->free();
}

// 3. Attendance check-in & verification analytics
$checkInsCount = 0;
$verifiedCount = 0;
$incompleteAttCount = 0;

$sqlAtt = "
    SELECT
        SUM(CASE WHEN ba.checked_in_at IS NOT NULL THEN 1 ELSE 0 END) AS check_ins,
        SUM(CASE WHEN UPPER(TRIM(ba.attendance_status)) IN ('VERIFIED', 'CHECKED_OUT', 'COMPLETED') THEN 1 ELSE 0 END) AS verified_cnt,
        SUM(CASE WHEN ba.checked_in_at IS NULL OR UPPER(TRIM(ba.attendance_status)) IN ('PENDING', 'FLAGGED', 'INCOMPLETE') THEN 1 ELSE 0 END) AS incomplete_cnt
    FROM booking_attendance ba
    INNER JOIN subject_timeslots s ON s.slot_id = ba.slot_id
    WHERE s.date BETWEEN ? AND ?
";
if ($stmt = $conn->prepare($sqlAtt)) {
    $stmt->bind_param('ss', $startDate, $endDate);
    $stmt->execute();
    if ($row = $stmt->get_result()->fetch_assoc()) {
        $checkInsCount      = (int) ($row['check_ins'] ?? 0);
        $verifiedCount      = (int) ($row['verified_cnt'] ?? 0);
        $incompleteAttCount = (int) ($row['incomplete_cnt'] ?? 0);
    }
    $stmt->close();
}

$verifyBase = max($completedCount, $verifiedCount);
$verificationRate = $pct($verifiedCount, $verifyBase);

// 4. Subject statistics (Module Performance)
$mod_stats = [];
$aggTotal = 0;
$aggDone  = 0;

$sqlMods = "
    SELECT
        sub.subject_code AS code,
        sub.subject_name AS name,
        COUNT(ba.booking_id) AS total,
        SUM(CASE WHEN UPPER(TRIM(ba.booking_status)) = 'COMPLETED' OR UPPER(TRIM(ba.attendance_status)) IN ('VERIFIED', 'CHECKED_OUT') THEN 1 ELSE 0 END) AS done
    FROM subject sub
    LEFT JOIN subject_timeslots s ON s.subject_id = sub.subject_id AND s.date BETWEEN ? AND ?
    LEFT JOIN booking_attendance ba ON ba.slot_id = s.slot_id
    GROUP BY sub.subject_id, sub.subject_code, sub.subject_name
    ORDER BY sub.subject_name ASC
";
if ($stmt = $conn->prepare($sqlMods)) {
    $stmt->bind_param('ss', $startDate, $endDate);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $tot = (int) ($row['total'] ?? 0);
        $dn  = (int) ($row['done'] ?? 0);
        $aggTotal += $tot;
        $aggDone  += $dn;
        $mod_stats[] = [
            'code'  => (string) ($row['code'] ?? ''),
            'name'  => (string) ($row['name'] ?? ''),
            'total' => $tot,
            'done'  => $dn,
            'rate'  => $pct($dn, $tot),
        ];
    }
    $stmt->close();
}
$aggRate = $pct($aggDone, $aggTotal);

// 5. Weekly booking bar heights (W1-W4)
$weekCounts = [0, 0, 0, 0];
$sqlWeeks = "
    SELECT LEAST(4, GREATEST(1, FLOOR((DAY(s.date) - 1) / 7) + 1)) AS wk, COUNT(*) AS cnt
    FROM booking_attendance ba
    INNER JOIN subject_timeslots s ON s.slot_id = ba.slot_id
    WHERE s.date BETWEEN ? AND ?
    GROUP BY wk
";
if ($stmt = $conn->prepare($sqlWeeks)) {
    $stmt->bind_param('ss', $startDate, $endDate);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $weekCounts[(int) $row['wk'] - 1] = (int) $row['cnt'];
    }
    $stmt->close();
}
$maxWeek = max(1, max($weekCounts));
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PeerLearn | Reports & Analytics</title>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;700&family=Manrope:wght@700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/admin.css">

</head>

<body>
    <?php include '../includes/admin_sidebar.php'; ?>

    <div class=" wrap">
        <?php include '../includes/admin_header.php'; ?>

        <main>
            <div class="title">
                <div>
                    <small class="eyebrow">ADMIN PORTAL · PERFORMANCE INTELLIGENCE</small>
                    <h1>Reports & Analytics</h1>
                    <p>Monitor system activities and analyse PeerLearn performance.</p>
                </div>
                <div class="filters" style="margin:0;">
                    <form method="get" action="reports.php" class="filters" style="margin:0;">
                        <input type="date" name="start_date" value="<?= htmlspecialchars($startDate, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="date" name="end_date" value="<?= htmlspecialchars($endDate, ENT_QUOTES, 'UTF-8') ?>">
                        <button type="submit" class="btn">↻ Refresh Data</button>
                    </form>
                </div>
            </div>

            <div class="grid c4">
                <div class="card stat">
                    <i class="blue">▤</i>
                    <div><small>Total Bookings</small><strong><?= (int) $totalBookings ?></strong><small><?= htmlspecialchars($startDate, ENT_QUOTES, 'UTF-8') ?> to <?= htmlspecialchars($endDate, ENT_QUOTES, 'UTF-8') ?></small></div>
                </div>
                <div class="card stat">
                    <i class="green">✓</i>
                    <div><small>Completed Sessions</small><strong><?= (int) $completedCount ?></strong><small><?= htmlspecialchars((string) $completedRate, ENT_QUOTES, 'UTF-8') ?>% fulfilled</small></div>
                </div>
                <div class="card stat">
                    <i class="amber">✕</i>
                    <div><small>Cancelled Bookings</small><strong><?= sprintf('%02d', (int) $cancelledCount) ?></strong><small><?= htmlspecialchars((string) $cancelledRate, ENT_QUOTES, 'UTF-8') ?> drop rate</small></div>
                </div>
                <div class="card stat">
                    <i class="blue">☺</i>
                    <div><small>Total Students</small><strong><?= (int) $totalStudents ?></strong><small>Current intake</small></div>
                </div>
            </div>

            <div class="grid c21">
                <section class="card">
                    <div class="card-h">
                        <div>
                            <small class="eyebrow">BOOKING ANALYTICS</small>
                            <h2>Status Distribution & Trends</h2>
                        </div>
                        <span class="tag blue"><?= (int) $totalBookings ?> total bookings</span>
                    </div>

                    <div class="seg-bar">
                        <div style="width:<?= $pct($pendingCount, $totalBookings) ?>%; background:#e5a50a;"></div>
                        <div style="width:<?= $pct($confirmedCount, $totalBookings) ?>%; background:#0b63d6;"></div>
                        <div style="width:<?= $pct($completedCount, $totalBookings) ?>%; background:#12845a;"></div>
                        <div style="width:<?= $pct($cancelledCount, $totalBookings) ?>%; background:#c53030;"></div>
                    </div>

                    <div class="grid c4">
                        <div class="box"><span class="tag amber">Pending</span>
                            <h2><?= sprintf('%02d', (int) $pendingCount) ?></h2><small><?= $pct($pendingCount, $totalBookings) ?>%</small>
                        </div>
                        <div class="box"><span class="tag blue">Confirmed</span>
                            <h2><?= sprintf('%02d', (int) $confirmedCount) ?></h2><small><?= $pct($confirmedCount, $totalBookings) ?>%</small>
                        </div>
                        <div class="box"><span class="tag green">Completed</span>
                            <h2> <?= sprintf('%02d', (int) $completedCount) ?></h2><small><?= $pct($completedCount, $totalBookings) ?>%</small>
                        </div>
                        <div class="box"><span class="tag red">Cancelled</span>
                            <h2> <?= sprintf('%02d', (int) $cancelledCount) ?></h2><small><?= $pct($cancelledCount, $totalBookings) ?>%</small>
                        </div>
                    </div>

                    <div class="bar-chart" style="height:120px;">
                        <?php for ($i = 0; $i < 4; $i++): ?>
                            <?php $barHeight = (int) round(($weekCounts[$i] / $maxWeek) * 95); ?>
                            <div class="bar-item">
                                <div class="bar-fill" style="height:<?= $barHeight ?>px;"></div>
                                <small>W<?= $i + 1 ?></small>
                            </div>
                        <?php endfor; ?>
                    </div>
                </section>

                <section class="card">
                    <div class="card-h">
                        <div>
                            <small class="eyebrow">ATTENDANCE ANALYTICS</small>
                            <h2>Check-in & Verification</h2>
                        </div>
                    </div>

                    <div class="grid c3">
                        <div class="box"><small>Check-ins</small>
                            <h2><?= sprintf('%02d', (int) $checkInsCount) ?></h2>
                        </div>
                        <div class="box"><small>Completed</small>
                            <h2 style="color:#12845a;"><?= sprintf('%02d', (int) $verifiedCount) ?></h2>
                        </div>
                        <div class="box"><small>Incomplete</small>
                            <h2 style="color:#a56a00;"><?= sprintf('%02d', (int) $incompleteAttCount) ?></h2>
                        </div>
                    </div>

                    <div style="display:flex; justify-content:space-between; align-items:baseline; margin:12px 0 6px;">
                        <strong style="font-size:24px; color:#12845a;"><?= htmlspecialchars((string) $verificationRate, ENT_QUOTES, 'UTF-8') ?>%</strong>
                        <small>Verification Rate (<?= (int) $verifiedCount ?> of <?= (int) $verifyBase ?> verified)</small>
                    </div>
                    <div class="prog-track" style="width:100%; height:9px; margin-bottom:12px;">
                        <div class="prog-fill" style="width:<?= htmlspecialchars((string) $verificationRate, ENT_QUOTES, 'UTF-8') ?>%;"></div>
                    </div>

                    <ul class="list">
                        <li><small>• Two incomplete records require administrator review.</small></li>
                        <li><small>• Attendance check-in timestamp verifications are aligned.</small></li>
                        <li><small>• Single-tutor attendance is 100% compliant.</small></li>
                    </ul>
                </section>
            </div>

            <div class="grid c21">
                <section class="card">
                    <div class="card-h">
                        <div>
                            <small class="eyebrow">MODULE PERFORMANCE</small>
                            <h2>Subject Statistics</h2>
                        </div>
                        <span class="tag blue"><?= count($mod_stats) ?> modules</span>
                    </div>

                    <div class="scroll">
                        <table>
                            <thead>
                                <tr>
                                    <th>Subject Name</th>
                                    <th>Total Bookings</th>
                                    <th>Completed Sessions</th>
                                    <th>Completion Rate</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($mod_stats as $m): ?>
                                    <tr>
                                        <td><b><?= $m['name'] ?></b><br><small><?= $m['code'] ?></small></td>
                                        <td><?= $m['total'] ?></td>
                                        <td><?= $m['done'] ?></td>
                                        <td>
                                            <div class="prog-track">
                                                <div class="prog-fill" style="width:<?= $m['rate'] ?>%;"></div>
                                            </div>
                                            <b><?= $m['rate'] ?>%</b>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                <tr class="sel">
                                    <td><b>Aggregate Total</b></td>
                                    <td><b><?= (int) $aggTotal ?></b></td>
                                    <td><b><?= (int) $aggDone ?></b></td>
                                    <td><b><?= htmlspecialchars((string) $aggRate, ENT_QUOTES, 'UTF-8') ?>%</b></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>

                <section class="card">
                    <div class="card-h">
                        <div>
                            <small class="eyebrow">REPORT CENTRE</small>
                            <h2>Generate Report</h2>
                        </div>
                    </div>

                    <div class="grid c2">
                        <label>Start Date<input type="date" name="start_date" id="reportStartDate" value="<?= htmlspecialchars($startDate, ENT_QUOTES, 'UTF-8') ?>"></label>
                        <label>End Date<input type="date" name="end_date" id="reportEndDate" value="<?= htmlspecialchars($endDate, ENT_QUOTES, 'UTF-8') ?>"></label>
                    </div>

                    <label>
                        Report Category
                        <select name="category" id="reportCategory">
                            <option value="Complete performance report" <?= $category === 'Complete performance report' ? 'selected' : '' ?>>Complete performance report</option>
                            <option value="Attendance & Check-in audit" <?= $category === 'Attendance & Check-in audit' ? 'selected' : '' ?>>Attendance & Check-in audit</option>
                            <option value="Subject booking summary" <?= $category === 'Subject booking summary' ? 'selected' : '' ?>>Subject booking summary</option>
                        </select>
                    </label>

                    <div class="grid c2" style="margin-top:14px;">
                        <button type="button" class="btn" onclick="window.print()">Generate Report</button>
                        <button type="button" class="btn ghost" onclick="exportCSV()">⬇ Export (CSV)</button>
                    </div>
                </section>
            </div>

            <footer>© 2026 PeerLearn · Universiti Malaysia Pahang Al-Sultan Abdullah (UMPSA)</footer>
        </main>
    </div>

    <script>
        function exportCSV() {
            const rows = <?= json_encode(
                                array_merge(
                                    [['Subject Code', 'Subject Name', 'Total Bookings', 'Completed Sessions', 'Completion Rate (%)']],
                                    array_map(
                                        static fn(array $m): array => [$m['code'], $m['name'], $m['total'], $m['done'], $m['rate']],
                                        $mod_stats
                                    ),
                                    [['TOTAL', 'Aggregate Total', $aggTotal, $aggDone, $aggRate]]
                                ),
                                JSON_THROW_ON_ERROR
                            ) ?>;
            const csv = rows
                .map((r) => r.map((v) => `"${String(v ?? "").replace(/"/g, '""')}"`).join(","))
                .join("\n");
            const blob = new Blob(["\uFEFF" + csv], {
                type: "text/csv;charset=utf-8;"
            });
            const url = URL.createObjectURL(blob);
            const a = document.createElement("a");
            a.href = url;
            a.download = "PeerLearn_Admin_Report.csv";
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
            URL.revokeObjectURL(url);
        }
    </script>
    <script src="../assets/js/admin.js"></script>
</body>

</html>