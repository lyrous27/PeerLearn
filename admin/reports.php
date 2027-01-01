<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/slot_functions.php';
peerlearn_session_start();

ini_set('display_errors', '1');
error_reporting(E_ALL);

$startDate = $_GET['start_date'] ?? '2026-12-01';
$endDate = $_GET['end_date'] ?? '2026-12-31';
$category = $_GET['category'] ?? 'Complete performance report';

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate)) {
    $startDate = '2026-12-01';
}
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $endDate)) {
    $endDate = '2026-12-31';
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

$pendingCount = $statusCounts['PENDING'];
$confirmedCount = $statusCounts['CONFIRMED'];
$completedCount = $statusCounts['COMPLETED'];
$cancelledCount = $statusCounts['CANCELLED'];

$pct = static fn(int $part, int $total): float => $total > 0 ? round(($part / $total) * 100, 1) : 0.0;
$completedRate = $pct($completedCount, $totalBookings);
$cancelledRate = $pct($cancelledCount, $totalBookings);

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
        $checkInsCount = (int) ($row['check_ins'] ?? 0);
        $verifiedCount = (int) ($row['verified_cnt'] ?? 0);
        $incompleteAttCount = (int) ($row['incomplete_cnt'] ?? 0);
    }
    $stmt->close();
}

$verifyBase = max($completedCount, $verifiedCount);
$verificationRate = $pct($verifiedCount, $verifyBase);
// 3b. Payment overview analytics
$totalPayments = 0;
$totalRevenue = 0.0;
$paidPayments = 0;
$receiptsCount = 0;
$paymentMethods = [
    'FPX Online' => 0,
    'DuitNow QR' => 0,
    'Bank Transfer' => 0,
];

$sqlPay = "
    SELECT
        COUNT(*) AS total_payments,
        COALESCE(SUM(amount), 0) AS total_revenue,
        SUM(CASE WHEN UPPER(TRIM(status)) = 'PAID' THEN 1 ELSE 0 END) AS paid_cnt,
        SUM(CASE WHEN receipt_path IS NOT NULL AND TRIM(receipt_path) <> '' THEN 1 ELSE 0 END) AS receipt_cnt,
        SUM(CASE WHEN method = 'FPX Online' THEN 1 ELSE 0 END) AS fpx_cnt,
        SUM(CASE WHEN method = 'DuitNow QR' THEN 1 ELSE 0 END) AS duitnow_cnt,
        SUM(CASE WHEN method = 'Bank Transfer' THEN 1 ELSE 0 END) AS bank_cnt
    FROM payments
";
if ($resPay = $conn->query($sqlPay)) {
    if ($rowPay = $resPay->fetch_assoc()) {
        $totalPayments = (int)($rowPay['total_payments'] ?? 0);
        $totalRevenue = (float)($rowPay['total_revenue'] ?? 0);
        $paidPayments = (int)($rowPay['paid_cnt'] ?? 0);
        $receiptsCount = (int)($rowPay['receipt_cnt'] ?? 0);
        $paymentMethods['FPX Online'] = (int)($rowPay['fpx_cnt'] ?? 0);
        $paymentMethods['DuitNow QR'] = (int)($rowPay['duitnow_cnt'] ?? 0);
        $paymentMethods['Bank Transfer'] = (int)($rowPay['bank_cnt'] ?? 0);
    }
    $resPay->free();
}

// 4. Subject statistics (Module Performance)
$mod_stats = [];
$aggTotal = 0;
$aggDone = 0;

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
        $dn = (int) ($row['done'] ?? 0);
        $aggTotal += $tot;
        $aggDone += $dn;
        $mod_stats[] = [
            'code' => (string) ($row['code'] ?? ''),
            'name' => (string) ($row['name'] ?? ''),
            'total' => $tot,
            'done' => $dn,
            'rate' => $pct($dn, $tot),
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
    <link
        href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;700&family=Manrope:wght@700;800&display=swap"
        rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/admin.css">
    <link rel="stylesheet" href="../assets/css/dark-mode.css">
</head>

<body>
    <?php include '../includes/admin_sidebar.php'; ?>

    <div class="wrap">
        <?php include '../includes/admin_header.php'; ?>

        <main>
            <div class="title">
                <div>
                    <h1>Reports &amp; Analytics</h1>
                    <p>Monitor system activities and analyse PeerLearn performance.</p>
                </div>
                <div class="filters" style="margin:0;">
                    <form method="get" action="reports.php" class="filters" style="margin:0;">
                        <input type="date" name="start_date"
                            value="<?= htmlspecialchars($startDate, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="date" name="end_date"
                            value="<?= htmlspecialchars($endDate, ENT_QUOTES, 'UTF-8') ?>">
                        <button type="submit" class="btn">↻ Refresh Data</button>
                    </form>
                </div>
            </div>

            <div class="grid c4">
                <div class="card stat rep-stat-card">
                    <i class="blue" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="18"
                            height="18">
                            <rect x="3" y="4" width="18" height="18" rx="2" />
                            <line x1="16" y1="2" x2="16" y2="6" />
                            <line x1="8" y1="2" x2="8" y2="6" />
                            <line x1="3" y1="10" x2="21" y2="10" />
                            <circle cx="8" cy="14" r="1" fill="currentColor" stroke="none" />
                            <circle cx="12" cy="14" r="1" fill="currentColor" stroke="none" />
                            <circle cx="16" cy="14" r="1" fill="currentColor" stroke="none" />
                            <circle cx="8" cy="18" r="1" fill="currentColor" stroke="none" />
                            <circle cx="12" cy="18" r="1" fill="currentColor" stroke="none" />
                        </svg>
                    </i>
                    <div class="rep-stat-body">
                        <small>Total Bookings</small>
                        <strong><?= (int) $totalBookings ?></strong>
                        <div class="rep-stat-foot">
                            <small>Selected Reporting Period</small>
                            <span class="rep-mini-pill slate">W1–W4 volume</span>
                        </div>
                    </div>
                </div>

                <div class="card stat rep-stat-card">
                    <i class="green" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                            stroke-linecap="round" stroke-linejoin="round" width="18" height="18">
                            <circle cx="12" cy="12" r="9" />
                            <polyline points="8.5 12.2 10.8 14.5 15.5 9.5" />
                        </svg>
                    </i>
                    <div class="rep-stat-body">
                        <small>Completed Sessions</small>
                        <strong><?= (int) $completedCount ?></strong>
                        <div class="rep-stat-foot">
                            <small><?= htmlspecialchars((string) $completedRate, ENT_QUOTES, 'UTF-8') ?>%
                                Fulfilled</small>
                            <span class="rep-mini-pill green">
                                <?= $completedRate >= 50 ? 'Target achieved' : 'In progress' ?>
                            </span>
                        </div>
                    </div>
                </div>

                <div class="card stat rep-stat-card">
                    <i class="amber" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"
                            stroke-linecap="round" stroke-linejoin="round" width="18" height="18">
                            <line x1="18" y1="6" x2="6" y2="18" />
                            <line x1="6" y1="6" x2="18" y2="18" />
                        </svg>
                    </i>
                    <div class="rep-stat-body">
                        <small>Cancelled Bookings</small>
                        <strong><?= sprintf('%02d', (int) $cancelledCount) ?></strong>
                        <div class="rep-stat-foot">
                            <small><?= htmlspecialchars((string) $cancelledRate, ENT_QUOTES, 'UTF-8') ?>%
                                Attrition</small>
                            <span class="rep-mini-pill <?= $cancelledRate <= 15 ? 'slate' : 'amber' ?>">
                                <?= $cancelledRate <= 15 ? 'Within threshold' : 'Review needed' ?>
                            </span>
                        </div>
                    </div>
                </div>

                <div class="card stat rep-stat-card">
                    <i class="blue" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="18"
                            height="18">
                            <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2" />
                            <circle cx="9" cy="7" r="4" />
                            <path d="M22 21v-2a4 4 0 0 0-3-3.87" />
                            <path d="M16 3.13a4 4 0 0 1 0 7.75" />
                        </svg>
                    </i>
                    <div class="rep-stat-body">
                        <small>Total Students</small>
                        <strong><?= (int) $totalStudents ?></strong>
                        <div class="rep-stat-foot">
                            <small>Active Cohort</small>
                            <span class="rep-mini-pill green">Current intake</span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="grid c21">
                <section class="card rep-booking-card">
                    <div class="card-h rep-booking-head">
                        <div class="rep-sec-head">
                            <span class="rep-sec-ico" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                                    stroke-linecap="round" stroke-linejoin="round" width="18" height="18">
                                    <circle cx="12" cy="12" r="9" />
                                    <polyline points="6.5 13 9.5 13 11.2 9.5 13 15 14.8 12 17.5 12" />
                                </svg>
                            </span>
                            <div>
                                <small class="eyebrow">BOOKING ANALYTICS</small>
                                <h2>Status Distribution &amp; Trends</h2>
                            </div>
                        </div>
                        <span class="tag blue"><?= (int) $totalBookings ?> total bookings</span>
                    </div>

                    <div class="rep-booking-body">
                        <div class="seg-bar rep-seg-bar">
                            <div style="width:<?= $pct($pendingCount, $totalBookings) ?>%; background:#e5a50a;"></div>
                            <div style="width:<?= $pct($confirmedCount, $totalBookings) ?>%; background:#0b63d6;"></div>
                            <div style="width:<?= $pct($completedCount, $totalBookings) ?>%; background:#12845a;"></div>
                            <div style="width:<?= $pct($cancelledCount, $totalBookings) ?>%; background:#c53030;"></div>
                        </div>

                        <div class="grid c4">
                            <div class="box"><span class="tag amber">Pending</span>
                                <h2><?= sprintf('%02d', (int) $pendingCount) ?></h2>
                                <small><?= $pct($pendingCount, $totalBookings) ?>% of bookings</small>
                            </div>
                            <div class="box"><span class="tag blue">Confirmed</span>
                                <h2><?= sprintf('%02d', (int) $confirmedCount) ?></h2>
                                <small><?= $pct($confirmedCount, $totalBookings) ?>% of bookings</small>
                            </div>
                            <div class="box"><span class="tag green">Completed</span>
                                <h2><?= sprintf('%02d', (int) $completedCount) ?></h2>
                                <small><?= $pct($completedCount, $totalBookings) ?>% of bookings</small>
                            </div>
                            <div class="box"><span class="tag red">Cancelled</span>
                                <h2><?= sprintf('%02d', (int) $cancelledCount) ?></h2>
                                <small><?= $pct($cancelledCount, $totalBookings) ?>% of bookings</small>
                            </div>
                        </div>
                    </div>

                    <div class="rep-weekly-wrap">
                        <div class="rep-weekly-meta">
                            <strong>Weekly Volume</strong>
                            <small>Bookings recorded across W1 to W4</small>
                        </div>

                        <div class="rep-weekly-bars">
                            <?php for ($i = 0; $i < 4; $i++): ?>
                                <?php
                                $cnt = (int) ($weekCounts[$i] ?? 0);
                                $barHeight = $cnt > 0 ? max(18, (int) round(($cnt / $maxWeek) * 86)) : 0;
                                ?>
                                <div class="rep-weekly-col">
                                    <span class="rep-weekly-val"><?= $cnt ?></span>
                                    <div class="rep-weekly-track">
                                        <div class="rep-weekly-bar" style="height:<?= $barHeight ?>px;"></div>
                                    </div>
                                    <small class="rep-weekly-lbl">W<?= $i + 1 ?></small>
                                </div>
                            <?php endfor; ?>
                        </div>
                    </div>
                </section>

                <section class="card rep-booking-card">
                    <div class="card-h rep-booking-head">
                        <div class="rep-sec-head">
                            <span class="rep-sec-ico" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                                    stroke-linecap="round" stroke-linejoin="round" width="18" height="18">
                                    <rect x="2" y="5" width="20" height="14" rx="2" />
                                    <line x1="2" y1="10" x2="22" y2="10" />
                                </svg>
                            </span>
                            <div>
                                <small class="eyebrow">PAYMENT ANALYTICS</small>
                                <h2>Payment Overview</h2>
                            </div>
                        </div>
                    </div>

                    <div class="rep-att-section" style="display:flex;flex-direction:column;gap:18px;">
                        <div style="display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px 24px;">
                            <div>
                                <small style="display:block;color:#64748b;margin-bottom:4px;">Total Payments</small>
                                <h2 style="margin:0;font-size:28px;line-height:1.15;"><?= htmlspecialchars(sprintf('%02d', $totalPayments), ENT_QUOTES, 'UTF-8') ?></h2>
                            </div>
                            <div>
                                <small style="display:block;color:#64748b;margin-bottom:4px;">Total Revenue</small>
                                <h2 style="margin:0;font-size:28px;line-height:1.15;">RM<?= htmlspecialchars((fmod($totalRevenue, 1.0) === 0.0) ? (string)(int)$totalRevenue : number_format($totalRevenue, 2, '.', ''), ENT_QUOTES, 'UTF-8') ?></h2>
                            </div>
                            <div>
                                <small style="display:block;color:#64748b;margin-bottom:4px;">Paid</small>
                                <h2 style="margin:0;font-size:28px;line-height:1.15;color:#12845a;"><?= htmlspecialchars(sprintf('%02d', $paidPayments), ENT_QUOTES, 'UTF-8') ?></h2>
                            </div>
                            <div>
                                <small style="display:block;color:#64748b;margin-bottom:4px;">Receipts</small>
                                <h2 style="margin:0;font-size:28px;line-height:1.15;"><?= htmlspecialchars(sprintf('%02d', $receiptsCount), ENT_QUOTES, 'UTF-8') ?></h2>
                            </div>
                        </div>

                        <div style="border-top:1px solid #e2e8f0;padding-top:16px;display:flex;flex-direction:column;gap:12px;">
                            <div style="font-weight:600;font-size:15px;">Payment Methods</div>
                            <?php foreach ($paymentMethods as $methodName => $methodCnt): ?>
                                <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;">
                                    <span><?= htmlspecialchars($methodName, ENT_QUOTES, 'UTF-8') ?></span>
                                    <strong><?= htmlspecialchars(sprintf('%02d', (int)$methodCnt), ENT_QUOTES, 'UTF-8') ?></strong>
                                </div>
                            <?php endforeach; ?>
                        </div>

                        <div style="border-top:1px solid #e2e8f0;padding-top:14px;display:flex;align-items:center;gap:8px;color:#12845a;font-size:14px;font-weight:500;">
                            <span aria-hidden="true">&#10003;</span>
                            <span>
                                <?php if ($totalPayments > 0 && $paidPayments === $totalPayments): ?>
                                    All payments successful
                                <?php else: ?>
                                    <?= (int)$paidPayments ?> of <?= (int)$totalPayments ?> payments successful
                                <?php endif; ?>
                            </span>
                        </div>
                    </div>
                </section>
            </div>

            <div class="grid c21">
                <section class="card rep-booking-card rep-mod-card">
                    <div class="card-h rep-booking-head">
                        <div class="rep-sec-head">
                            <span class="rep-sec-ico" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                                    stroke-linecap="round" stroke-linejoin="round" width="18" height="18">
                                    <path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20" />
                                    <path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z" />
                                </svg>
                            </span>
                            <div>
                                <small class="eyebrow">MODULE PERFORMANCE</small>
                                <h2>Subject Statistics</h2>
                            </div>
                        </div>
                        <span class="tag blue">
                            <?= count($mod_stats) ?> modules
                        </span>
                    </div>

                    <div class="scroll rep-mod-scroll">
                        <table class="rep-mod-table">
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
                                    <?php $isPhysics = stripos((string) $m['name'], 'physics') !== false; ?>
                                    <tr>
                                        <td>
                                            <div class="rep-mod-cell">
                                                <span class="rep-mod-ico" aria-hidden="true">
                                                    <?php if ($isPhysics): ?>
                                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                                            stroke-width="2" stroke-linecap="round" stroke-linejoin="round"
                                                            width="15" height="15">
                                                            <circle cx="12" cy="12" r="9" />
                                                            <polyline points="6.5 13 9.5 13 11.2 9.5 13 15 14.8 12 17.5 12" />
                                                        </svg>
                                                    <?php else: ?>
                                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                                            stroke-width="2" stroke-linecap="round" stroke-linejoin="round"
                                                            width="15" height="15">
                                                            <path
                                                                d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" />
                                                            <polyline points="14 2 14 8 20 8" />
                                                            <line x1="8" y1="13" x2="16" y2="13" />
                                                            <line x1="8" y1="17" x2="13" y2="17" />
                                                        </svg>
                                                    <?php endif; ?>
                                                </span>
                                                <div>
                                                    <b>
                                                        <?= htmlspecialchars($m['name'], ENT_QUOTES, 'UTF-8') ?>
                                                    </b><br>
                                                    <small>
                                                        <?= htmlspecialchars($m['code'], ENT_QUOTES, 'UTF-8') ?>
                                                    </small>
                                                </div>
                                            </div>
                                        </td>
                                        <td>
                                            <?= (int) $m['total'] ?>
                                        </td>
                                        <td>
                                            <?= (int) $m['done'] ?>
                                        </td>
                                        <td>
                                            <div class="rep-rate-wrap">
                                                <div class="prog-track">
                                                    <div class="prog-fill" style="width:<?= (float) $m['rate'] ?>%;"></div>
                                                </div>
                                                <b>
                                                    <?= (float) $m['rate'] ?>%
                                                </b>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                <tr class="sel">
                                    <td><b>Aggregate Total</b></td>
                                    <td><b>
                                            <?= (int) $aggTotal ?>
                                        </b></td>
                                    <td><b>
                                            <?= (int) $aggDone ?>
                                        </b></td>
                                    <td><b>
                                            <?= htmlspecialchars((string) $aggRate, ENT_QUOTES, 'UTF-8') ?>%
                                        </b></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>

                <section class="card rep-booking-card rep-gen-card">
                    <div class="card-h rep-booking-head">
                        <div class="rep-sec-head">
                            <span class="rep-sec-ico" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                                    stroke-linecap="round" stroke-linejoin="round" width="18" height="18">
                                    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" />
                                    <polyline points="14 2 14 8 20 8" />
                                    <line x1="8" y1="13" x2="14" y2="13" />
                                    <line x1="8" y1="17" x2="12" y2="17" />
                                </svg>
                            </span>
                            <div>
                                <small class="eyebrow">REPORT CENTRE</small>
                                <h2>Generate Report</h2>
                            </div>
                        </div>
                    </div>

                    <div class="rep-gen-body">
                        <div class="grid c2">
                            <label>Start Date<input type="date" name="start_date" id="reportStartDate"
                                    value="<?= htmlspecialchars($startDate, ENT_QUOTES, 'UTF-8') ?>"></label>
                            <label>End Date<input type="date" name="end_date" id="reportEndDate"
                                    value="<?= htmlspecialchars($endDate, ENT_QUOTES, 'UTF-8') ?>"></label>
                        </div>

                        <label>
                            Report Category
                            <select name="category" id="reportCategory">
                                <option value="Complete performance report" <?= $category === 'Complete performance report' ? 'selected' : '' ?>>Complete performance report</option>
                                <option value="Payments & receipts audit" <?= $category === 'Payments & receipts audit' ? 'selected' : '' ?>>Payments & receipts audit</option>
                                <option value="Subject booking summary" <?= $category === 'Subject booking summary' ? 'selected' : '' ?>>Subject booking summary</option>
                            </select>
                        </label>

                        <div class="rep-gen-note">
                            <span class="rep-gen-note-ico" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                                    stroke-linecap="round" stroke-linejoin="round" width="16" height="16">
                                    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" />
                                    <polyline points="14 2 14 8 20 8" />
                                </svg>
                            </span>
                            <div>
                                <strong>Configure your report</strong>
                                <small>Choose a date range and category, then generate the report.</small>
                            </div>
                        </div>

                        <div class="grid c2 rep-gen-actions">
                            <button type="button" class="btn rep-btn-ico" onclick="generateReport()">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                                    stroke-linecap="round" stroke-linejoin="round" width="15" height="15"
                                    aria-hidden="true">
                                    <circle cx="12" cy="12" r="9" />
                                    <polyline points="6.5 13 9.5 13 11.2 9.5 13 15 14.8 12 17.5 12" />
                                </svg>
                                <span>Generate Report</span>
                            </button>
                            <button type="button" class="btn ghost rep-btn-ico" onclick="exportCSV()">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                                    stroke-linecap="round" stroke-linejoin="round" width="15" height="15"
                                    aria-hidden="true">
                                    <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4" />
                                    <polyline points="7 10 12 15 17 10" />
                                    <line x1="12" y1="15" x2="12" y2="3" />
                                </svg>
                                <span>Export (CSV)</span>
                            </button>
                        </div>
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
    <script>
        function printIsolatedHtml(title, bodyHtml, extraCss = '') {
            const oldFrame = document.getElementById('reportPrintFrame');
            if (oldFrame) oldFrame.remove();

            const iframe = document.createElement('iframe');
            iframe.id = 'reportPrintFrame';
            iframe.style.cssText = 'position:fixed;right:0;bottom:0;width:0;height:0;border:0;';
            iframe.setAttribute('aria-hidden', 'true');
            document.body.appendChild(iframe);

            const headLinks = Array.from(document.querySelectorAll('link[rel="stylesheet"]'))
                .map(el => el.outerHTML)
                .join('\n');

            const doc = iframe.contentWindow.document;
            doc.open();
            doc.write(`<!doctype html><html><head><meta charset="utf-8"><title>${title}</title>${headLinks}<style>
        @page { margin: 12mm; }
        body { background: #fff !important; margin: 0; padding: 12px; }
        .sidebar, .topbar, .rep-gen-card, footer { display: none !important; }
        ${extraCss}
    </style></head><body>${bodyHtml}</body></html>`);
            doc.close();

            const triggerPrint = () => {
                iframe.contentWindow.focus();
                setTimeout(() => {
                    iframe.contentWindow.print();
                    setTimeout(() => iframe.remove(), 1200);
                }, 250);
            };

            if (iframe.contentWindow.document.readyState === 'complete') {
                triggerPrint();
            } else {
                iframe.addEventListener('load', triggerPrint, {
                    once: true
                });
            }
        }

        function generateReport() {
            const category = document.getElementById('reportCategory')?.value || 'Complete performance report';
            const startDate = document.getElementById('reportStartDate')?.value || '';
            const endDate = document.getElementById('reportEndDate')?.value || '';

            const paymentCard = document.querySelector('.rep-att-section')?.closest('section.card');
            const subjectCard = document.querySelector('section.rep-mod-card');
            const mainEl = document.querySelector('main');

            if (category === 'Payments & receipts audit' && paymentCard) {
                const clone = paymentCard.cloneNode(true);
                clone.style.maxWidth = '760px';
                clone.style.margin = '0 auto';
                printIsolatedHtml('Payment Overview', clone.outerHTML);
                return;
            }

            if (category === 'Subject booking summary' && subjectCard) {
                const clone = subjectCard.cloneNode(true);
                clone.style.maxWidth = '980px';
                clone.style.margin = '0 auto';
                printIsolatedHtml('Subject Statistics', clone.outerHTML);
                return;
            }

            if (mainEl) {
                const clone = mainEl.cloneNode(true);
                clone.querySelectorAll('.rep-gen-card').forEach(el => el.remove());
                printIsolatedHtml(
                    `Reports & Analytics (${startDate} - ${endDate})`,
                    clone.outerHTML,
                    'main { width: 100%; max-width: none; padding: 0; }'
                );
                return;
            }

            window.print();
        }
    </script>
    <script>
        window.DB_USER_METRICS = {
            students: <?= (int) $totalStudents ?>
        };
    </script>

    <script src="../assets/js/admin.js"></script>
    <script src="../assets/js/darkmode.js"></script>


</body>

</html>