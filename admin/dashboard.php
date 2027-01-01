<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../config/db.php';

if (empty($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit();
}

function adminDashEscape($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function adminDashInitials(string $name): string
{
    $parts = preg_split('/\s+/', trim($name), -1, PREG_SPLIT_NO_EMPTY);
    if (!$parts) {
        return 'ST';
    }
    $first = $parts[0];
    $last = count($parts) > 1 ? $parts[count($parts) - 1] : '';
    if (function_exists('mb_substr')) {
        return mb_strtoupper(mb_substr($first, 0, 1) . mb_substr($last, 0, 1), 'UTF-8');
    }
    return strtoupper(substr($first, 0, 1) . substr($last, 0, 1));
}

function adminDashStatusLabel($status): string
{
    $status = trim((string) $status);
    return $status === '' ? 'Unknown' : ucwords(strtolower(str_replace('_', ' ', $status)));
}

function adminDashStatusTag($status): string
{
    switch (strtoupper(trim((string) $status))) {
        case 'CONFIRMED':
            return 'green';
        case 'COMPLETED':
            return 'blue';
        case 'CANCELLED':
        case 'REJECTED':
        case 'DECLINED':
            return 'red';
        default:
            return 'amber';
    }
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {

    $userId = (int) $_SESSION['user_id'];
    $stmt = $conn->prepare("
        SELECT role, full_name, status
        FROM user_profiles
        WHERE user_id = ?
        LIMIT 1
    ");
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $profile = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    $role = strtolower(trim((string) ($profile['role'] ?? '')));
    if ($role !== 'admin') {
        if ($role === 'tutor') {
            header('Location: ../tutor/dashboard.php');
        } elseif ($role === 'student') {
            header('Location: ../student/dashboard.php');
        } else {
            header('Location: ../login.php');
        }
        exit();
    }
    if (strtoupper(trim((string) ($profile['status'] ?? ''))) !== 'ACTIVE') {
        http_response_code(403);
        exit('Your administrator account is not active.');
    }
    $dashboardAdminName = trim((string) ($profile['full_name'] ?? '')) ?: 'Administrator';


    $userSql = <<<'SQL'
SELECT COUNT(*) AS total_users,
       SUM(CASE WHEN UPPER(TRIM(role)) = 'STUDENT' THEN 1 ELSE 0 END) AS total_students,
       SUM(CASE WHEN UPPER(TRIM(role)) = 'STUDENT'
                 AND UPPER(TRIM(status)) = 'ACTIVE' THEN 1 ELSE 0 END) AS active_students,
       SUM(CASE WHEN UPPER(TRIM(role)) = 'TUTOR' THEN 1 ELSE 0 END) AS total_tutors,
       SUM(CASE WHEN UPPER(TRIM(role)) = 'TUTOR'
                 AND UPPER(TRIM(status)) = 'ACTIVE' THEN 1 ELSE 0 END) AS active_tutors
FROM user_profiles
SQL;
    $userStats = $conn->query($userSql)->fetch_assoc();
    $dbUsers = (int) ($userStats['total_users'] ?? 0);
    $dbStudents = (int) ($userStats['total_students'] ?? 0);
    $activeStudents = (int) ($userStats['active_students'] ?? 0);
    $dbTutors = (int) ($userStats['total_tutors'] ?? 0);
    $activeTutors = (int) ($userStats['active_tutors'] ?? 0);
    $activeRate = $dbStudents > 0
        ? number_format($activeStudents * 100 / $dbStudents, 1) . '% active'
        : 'No registered students';


    $statusCounts = ['PENDING' => 0, 'CONFIRMED' => 0, 'COMPLETED' => 0, 'CANCELLED' => 0];
    $statusSql = <<<'SQL'
SELECT UPPER(TRIM(booking_status)) AS booking_state, COUNT(*) AS total
FROM booking_attendance
GROUP BY UPPER(TRIM(booking_status))
SQL;
    $statusResult = $conn->query($statusSql);
    $dbBookings = 0;
    while ($row = $statusResult->fetch_assoc()) {
        $state = $row['booking_state'] ?: 'UNKNOWN';
        $statusCounts[$state] = ($statusCounts[$state] ?? 0) + (int) $row['total'];
        $dbBookings += (int) $row['total'];
    }
    $statusResult->free();


    $todayRow = $conn->query('SELECT CURRENT_DATE() AS today')->fetch_assoc();
    $today = new DateTimeImmutable($todayRow['today']);
    $currentMonday = $today->modify('monday this week');
    $firstMonday = $currentMonday->modify('-5 weeks');
    $lastSunday = $currentMonday->modify('+6 days');
    $rangeStart = $firstMonday->format('Y-m-d');
    $rangeEnd = $lastSunday->format('Y-m-d');

    $weekly = [];
    for ($i = 0; $i < 6; $i++) {
        $start = $firstMonday->modify('+' . $i . ' weeks');
        $end = $start->modify('+6 days');
        $weekly[] = [
            'w' => 'W' . ($i + 1),
            'c' => 0,
            'start' => $start->format('Y-m-d'),
            'end' => $end->format('Y-m-d'),
            'label' => $start->format('d M') . ' – ' . $end->format('d M'),
        ];
    }

    $weeklySql = <<<'SQL'
SELECT st.date AS session_date, COUNT(*) AS total
FROM booking_attendance ba
INNER JOIN subject_timeslots st ON st.slot_id = ba.slot_id
WHERE st.date BETWEEN ? AND ?
GROUP BY st.date
SQL;
    $stmt = $conn->prepare($weeklySql);
    $stmt->bind_param('ss', $rangeStart, $rangeEnd);
    $stmt->execute();
    $weeklyResult = $stmt->get_result();
    while ($row = $weeklyResult->fetch_assoc()) {
        foreach ($weekly as &$week) {
            if ($row['session_date'] >= $week['start'] && $row['session_date'] <= $week['end']) {
                $week['c'] += (int) $row['total'];
                break;
            }
        }
        unset($week);
    }
    $stmt->close();

    $periodTotal = array_sum(array_column($weekly, 'c'));
    $maxWeek = max(1, max(array_column($weekly, 'c')));
    $weekChange = $weekly[5]['c'] - $weekly[4]['c'];
    $weekChangeText = sprintf('%+d', $weekChange) . ' vs W5';
    $weekChangeTag = $weekChange > 0 ? 'green' : ($weekChange < 0 ? 'red' : '');
    if ($weekly[0]['c'] > 0) {
        $growth = ($weekly[5]['c'] - $weekly[0]['c']) / $weekly[0]['c'] * 100;
        $growthText = sprintf('%+.1f%%', $growth) . ' vs W1';
        $growthTag = $growth > 0 ? 'green' : ($growth < 0 ? 'red' : '');
    } else {
        $growthText = $weekly[5]['c'] . ' in W6';
        $growthTag = '';
    }


    $sessionsSql = <<<'SQL'
SELECT u.full_name AS student_name, u.matric_no,
       t.full_name AS tutor_name,
       s.subject_name, s.subject_code,
       st.date AS session_date, st.time AS start_time, st.end_time, st.venue,
       ba.booking_status, ba.attendance_status, ba.payment_status
FROM booking_attendance ba
INNER JOIN user_profiles u ON u.user_id = ba.student_id
INNER JOIN subject_timeslots st ON st.slot_id = ba.slot_id
INNER JOIN subject s ON s.subject_id = st.subject_id
LEFT JOIN user_profiles t ON t.user_id = st.tutor_id
ORDER BY st.date DESC, st.time DESC, u.full_name ASC, s.subject_code ASC
LIMIT 50
SQL;
    $sessions = $conn->query($sessionsSql)->fetch_all(MYSQLI_ASSOC);
    foreach ($sessions as &$session) {
        $session['student_name'] = trim((string) ($session['student_name'] ?? '')) ?: 'Student';
        $session['date_label'] = date('d M Y', strtotime($session['session_date']));
        $session['time_label'] = date('g:i A', strtotime($session['start_time']));
        if (!empty($session['end_time'])) {
            $session['time_label'] .= ' – ' . date('g:i A', strtotime($session['end_time']));
        }
    }
    unset($session);


    $activitySql = <<<'SQL'
SELECT event_type, event_title, detail_name, detail_subject, event_at
FROM (
    SELECT 'feedback' AS event_type,
           'Feedback submitted' AS event_title,
           COALESCE(NULLIF(u.full_name, ''), 'Student') AS detail_name,
           s.subject_name AS detail_subject,
           f.timestamps AS event_at
    FROM feedback_report f
    INNER JOIN booking_attendance ba ON ba.booking_id = f.booking_id
    INNER JOIN user_profiles u ON u.user_id = ba.student_id
    INNER JOIN subject_timeslots st ON st.slot_id = ba.slot_id
    INNER JOIN subject s ON s.subject_id = st.subject_id

    UNION ALL

    SELECT 'material', 'Learning material recorded',
           lm.title, s.subject_name, lm.created_at
    FROM learning_materials lm
    INNER JOIN subject s ON s.subject_id = lm.subject_id

    UNION ALL

    SELECT 'checkin', 'Attendance check-in recorded',
           COALESCE(NULLIF(u.full_name, ''), 'Student'), s.subject_name, ba.checked_in_at
    FROM booking_attendance ba
    INNER JOIN user_profiles u ON u.user_id = ba.student_id
    INNER JOIN subject_timeslots st ON st.slot_id = ba.slot_id
    INNER JOIN subject s ON s.subject_id = st.subject_id
    WHERE ba.checked_in_at IS NOT NULL

    UNION ALL

    SELECT 'checkout', 'Attendance check-out recorded',
           COALESCE(NULLIF(u.full_name, ''), 'Student'), s.subject_name, ba.checked_out_at
    FROM booking_attendance ba
    INNER JOIN user_profiles u ON u.user_id = ba.student_id
    INNER JOIN subject_timeslots st ON st.slot_id = ba.slot_id
    INNER JOIN subject s ON s.subject_id = st.subject_id
    WHERE ba.checked_out_at IS NOT NULL

    UNION ALL

    SELECT 'tutor', 'Tutor record created',
           full_name, 'Tutor account', created_at
    FROM tutor
) AS recent_activity
WHERE event_at IS NOT NULL AND event_at <= CURRENT_TIMESTAMP
ORDER BY event_at DESC
LIMIT 4
SQL;
    $activities = $conn->query($activitySql)->fetch_all(MYSQLI_ASSOC);

} catch (Throwable $e) {
    error_log('PeerLearn admin dashboard: ' . $e->getMessage());
    http_response_code(500);
    exit('Unable to load the admin dashboard. Please check the database connection and schema.');
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PeerLearn | Admin Dashboard</title>
    <link
        href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;700&family=Manrope:wght@700;800&display=swap"
        rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/admin.css">
    <link rel="stylesheet" href="../assets/css/dark-mode.css">
</head>

<body class="admin-dashboard">
    <?php include __DIR__ . '/../includes/admin_sidebar.php'; ?>

    <div class="wrap">
        <?php include __DIR__ . '/../includes/admin_header.php'; ?>

        <main>
            <div class="title">
                <div>
                    <h1>Admin Dashboard</h1>
                    <p>Welcome back, <?= adminDashEscape($dashboardAdminName) ?>! Overview of peer tutoring performance
                        and activity.</p>
                </div>
                <div class="title-actions">
                    <button type="button" class="btn" onclick="window.print()">⬆ Export Report</button>
                </div>
            </div>

            <div class="grid c4">
                <div class="card stat">
                    <i class="blue" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="18"
                            height="18">
                            <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2" />
                            <circle cx="9" cy="7" r="4" />
                            <path d="M22 21v-2a4 4 0 0 0-3-3.87" />
                            <path d="M16 3.13a4 4 0 0 1 0 7.75" />
                        </svg>
                    </i>
                    <div>
                        <small>Total Users</small>
                        <strong><?= $dbUsers ?></strong>
                        <small>All registered portal accounts</small>
                        <div class="stat-meta"><span class="stat-pill">System total</span></div>
                    </div>
                </div>
                <div class="card stat">
                    <i class="green" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="18"
                            height="18">
                            <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2" />
                            <circle cx="12" cy="7" r="4" />
                        </svg>
                    </i>
                    <div>
                        <small>Total Students</small>
                        <strong><?= $dbStudents ?></strong>
                        <small><?= $activeStudents ?> active students</small>
                        <div class="stat-meta"><span class="stat-pill green"><?= adminDashEscape($activeRate) ?></span>
                        </div>
                    </div>
                </div>
                <div class="card stat">
                    <i class="amber" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="18"
                            height="18">
                            <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2" />
                            <circle cx="12" cy="7" r="4" />
                        </svg>
                    </i>
                    <div>
                        <small>Peer Tutors</small>
                        <strong><?= str_pad((string) $dbTutors, 2, '0', STR_PAD_LEFT) ?></strong>
                        <small>Registered tutor accounts</small>
                        <div class="stat-meta"><span class="stat-pill"><?= $activeTutors ?> active</span></div>
                    </div>
                </div>
                <div class="card stat">
                    <i class="blue" aria-hidden>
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
                    <div>
                        <small>Total Bookings</small>
                        <strong><?= $dbBookings ?></strong>
                        <small>All recorded bookings</small>
                        <div class="stat-meta"><span
                                class="stat-pill <?= adminDashEscape($weekChangeTag) ?>"><?= adminDashEscape($weekChangeText) ?></span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="grid c21">
                <section class="card">
                    <div class="card-h chart-card-h">
                        <div class="chart-head-left">
                            <span class="chart-head-ico" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="20"
                                    height="20">
                                    <circle cx="12" cy="12" r="9" />
                                    <polyline points="5.5 13 9.5 13 11.5 9.5 13.5 15 15.5 12 18.5 12" />
                                </svg>
                            </span>
                            <div>
                                <small class="eyebrow">WEEKLY SESSION METRICS</small>
                                <h2>Booking Volume &amp; Status</h2>
                                <small>
                                    <?= adminDashEscape($firstMonday->format('d M Y') . ' – ' . $lastSunday->format('d M Y')) ?>
                                    · By scheduled date
                                </small>
                            </div>
                        </div>
                        <span class="tag">Last 6 weeks</span>
                    </div>

                    <div class="chart-summary">
                        <div>
                            <small>Total for this period</small>
                            <strong>
                                <?= $periodTotal ?> bookings
                            </strong>
                        </div>
                        <span class="tag <?= adminDashEscape($growthTag) ?>">
                            <?= adminDashEscape($growthText) ?>
                        </span>
                    </div>

                    <div class="bar-chart">
                        <?php foreach ($weekly as $item): ?>
                            <div class="bar-item" title="<?= adminDashEscape($item['label']) ?>">
                                <b>
                                    <?= $item['c'] ?>
                                </b>
                                <div class="bar-fill" style="height: <?= (int) round($item['c'] / $maxWeek * 135) ?>px;">
                                </div>
                                <small>
                                    <?= adminDashEscape($item['w']) ?>
                                </small>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <small class="status-heading">All recorded booking statuses</small>
                    <div class="status-strip">
                        <?php foreach ($statusCounts as $state => $count): ?>
                            <div class="status-cell">
                                <span class="tag <?= adminDashEscape(adminDashStatusTag($state)) ?>">●
                                    <?= adminDashEscape(adminDashStatusLabel($state)) ?>
                                </span>
                                <b>
                                    <?= str_pad((string) $count, 2, '0', STR_PAD_LEFT) ?>
                                </b>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </section>

                <section class="card">
                    <div class="card-h">
                        <div class="audit-head-left">
                            <span class="audit-head-ico" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="20"
                                    height="20">
                                    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" />
                                    <polyline points="14 2 14 8 20 8" />
                                    <line x1="8" y1="13" x2="16" y2="13" />
                                    <line x1="8" y1="17" x2="13" y2="17" />
                                </svg>
                            </span>
                            <div>
                                <small class="eyebrow">RECENT DATABASE ACTIVITY</small>
                                <h2>System Audit &amp; Activity Feed</h2>
                            </div>
                        </div>
                        <span class="tag green">Updated on load</span>
                    </div>

                    <ul class="audit-list">
                        <?php if (!$activities): ?>
                            <li class="audit-item"><small>No timestamped activity recorded yet.</small></li>
                        <?php endif; ?>
                        <?php foreach ($activities as $activity): ?>
                            <?php
                            $type = $activity['event_type'] ?? '';
                            $isAttendance = in_array($type, ['checkin', 'checkout'], true);
                            $isTutor = ($type === 'tutor');
                            $icoClass = $isAttendance ? ' ok' : ($isTutor ? ' tutor' : ' doc');
                            ?>
                            <li class="audit-item">
                                <div class="audit-left">
                                    <span class="audit-ico<?= $icoClass ?>" aria-hidden="true">
                                        <?php if ($isAttendance): ?>
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"
                                                width="18" height="18">
                                                <polyline points="20 6 9 17 4 12" />
                                            </svg>
                                        <?php elseif ($isTutor): ?>
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                                                width="18" height="18">
                                                <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2" />
                                                <circle cx="9" cy="7" r="4" />
                                                <path d="M22 21v-2a4 4 0 0 0-3-3.87" />
                                                <path d="M16 3.13a4 4 0 0 1 0 7.75" />
                                            </svg>
                                        <?php else: ?>
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                                                width="18" height="18">
                                                <rect x="4" y="4" width="16" height="16" rx="2" />
                                                <line x1="8" y1="9" x2="16" y2="9" />
                                                <line x1="8" y1="13" x2="16" y2="13" />
                                                <line x1="8" y1="17" x2="13" y2="17" />
                                            </svg>
                                        <?php endif; ?>
                                    </span>
                                    <div>
                                        <b>
                                            <?= adminDashEscape($activity['event_title']) ?>
                                        </b><br>
                                        <small>
                                            <?= adminDashEscape($activity['detail_name']) ?> ·
                                            <?= adminDashEscape($activity['detail_subject']) ?>
                                        </small>
                                    </div>
                                </div>
                                <span class="audit-time">
                                    <?= adminDashEscape(date('d M Y, g:i A', strtotime($activity['event_at']))) ?>
                                </span>
                            </li>
                        <?php endforeach; ?>
                    </ul>

                    <div class="audit-footer">
                        <a href="reports.php">View Reports &amp; Analytics ›</a>
                    </div>
                </section>
            </div>

            <section class="card">
                <div class="card-h">
                    <div>
                        <small class="eyebrow">LATEST SYSTEM RECORDS</small>
                        <h2>Recent Tutoring Sessions</h2>
                        <small>Ordered by scheduled date · latest 50 bookings</small>
                    </div>
                </div>

                <div class="scroll">
                    <table class="dash-table">
                        <thead>
                            <tr>
                                <th>Student Name</th>
                                <th>Matric</th>
                                <th>Peer Tutor</th>
                                <th>Subject / Code</th>
                                <th>Date &amp; Time</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($sessions as $s): ?>
                                <tr class="dash-row" data-student="<?= adminDashEscape($s['student_name']) ?>"
                                    data-matric="<?= adminDashEscape($s['matric_no'] ?: '—') ?>"
                                    data-tutor="<?= adminDashEscape($s['tutor_name'] ?: '—') ?>"
                                    data-subject="<?= adminDashEscape($s['subject_name'] . ' (' . $s['subject_code'] . ')') ?>"
                                    data-schedule="<?= adminDashEscape($s['date_label'] . ' · ' . $s['time_label']) ?>"
                                    data-venue="<?= adminDashEscape($s['venue'] ?: '—') ?>"
                                    data-status="<?= adminDashEscape(adminDashStatusLabel($s['booking_status'])) ?>"
                                    data-attendance="<?= adminDashEscape(adminDashStatusLabel($s['attendance_status'])) ?>"
                                    data-payment="<?= adminDashEscape(adminDashStatusLabel($s['payment_status'])) ?>">
                                    <td>
                                        <div class="stu-cell">
                                            <span class="stu-av">
                                                <?= adminDashEscape(adminDashInitials($s['student_name'])) ?>
                                            </span>
                                            <b>
                                                <?= adminDashEscape($s['student_name']) ?>
                                            </b>
                                        </div>
                                    </td>
                                    <td>
                                        <?= adminDashEscape($s['matric_no'] ?: '—') ?>
                                    </td>
                                    <td>
                                        <?= adminDashEscape($s['tutor_name'] ?: '—') ?>
                                    </td>
                                    <td><b>
                                            <?= adminDashEscape($s['subject_name']) ?>
                                        </b><br><small>
                                            <?= adminDashEscape($s['subject_code']) ?>
                                        </small>
                                    </td>
                                    <td>
                                        <?= adminDashEscape($s['date_label']) ?><br><small>
                                            <?= adminDashEscape($s['time_label']) ?>
                                        </small>
                                    </td>
                                    <td><span class="tag <?= adminDashEscape(adminDashStatusTag($s['booking_status'])) ?>">●
                                            <?= adminDashEscape(adminDashStatusLabel($s['booking_status'])) ?>
                                        </span></td>
                                    <td><button type="button" class="btn ghost dash-inspect-button">Inspect</button></td>
                                </tr>
                            <?php endforeach; ?>
                            <tr class="dash-empty-row" <?= $sessions ? ' hidden' : '' ?>>
                                <td colspan="7">No tutoring sessions found.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="pager-bar">
                    <span class="dash-pager-info">Showing
                        <?= $sessions ? '1–' . min(4, count($sessions)) : '0' ?>
                        of
                        <?= count($sessions) ?> records
                    </span>
                    <div class="pager-btns dash-pager-buttons"></div>
                </div>
            </section>

            <footer>© 2026 PeerLearn · All Rights Reserved.</footer>
        </main>
    </div>

    <dialog class="modal-card dashboard-inspect" aria-label="Tutoring session details">
        <div class="card-h">
            <h2>Tutoring Session Details</h2>
            <button type="button" class="btn ghost dash-close-inspect" aria-label="Close details">✕</button>
        </div>
        <ul class="list dash-inspect-details"></ul>
        <form method="dialog" class="actions">
            <button class="btn" type="submit">Close</button>
        </form>
    </dialog>

    <script>
        (function () {
            const root = document.querySelector('.admin-dashboard');
            const rows = Array.from(root.querySelectorAll('.dash-table tbody .dash-row'));
            const emptyRow = root.querySelector('.dash-empty-row');
            const infoEl = root.querySelector('.dash-pager-info');
            const btnsEl = root.querySelector('.dash-pager-buttons');
            const search = root.querySelector('.top input[type="search"]');
            const perPage = 4;
            let filtered = rows.slice();

            function renderPage(page) {
                const totalPages = Math.max(1, Math.ceil(filtered.length / perPage));
                const currentPage = Math.min(Math.max(1, page), totalPages);
                const start = (currentPage - 1) * perPage;
                const end = Math.min(start + perPage, filtered.length);
                const visibleRows = new Set(filtered.slice(start, end));
                rows.forEach(row => { row.hidden = !visibleRows.has(row); });
                emptyRow.hidden = filtered.length > 0;
                infoEl.textContent = filtered.length
                    ? 'Showing ' + (start + 1) + '–' + end + ' of ' + filtered.length + ' records'
                    : 'Showing 0 of 0 records';

                btnsEl.replaceChildren();

                function pageButton(label, target, disabled, active) {
                    const button = document.createElement('button');
                    button.type = 'button';
                    button.className = 'pager-btn' + (active ? ' on' : '');
                    button.textContent = label;
                    button.disabled = disabled;
                    if (active) button.setAttribute('aria-current', 'page');
                    button.addEventListener('click', () => renderPage(target));
                    btnsEl.appendChild(button);
                }

                pageButton('‹', currentPage - 1, currentPage === 1, false);
                for (let i = 1; i <= totalPages; i++) {
                    pageButton(String(i), i, false, i === currentPage);
                }
                pageButton('›', currentPage + 1, currentPage === totalPages, false);
            }

            if (search) {
                search.addEventListener('input', function () {
                    const query = this.value.trim().toLowerCase();
                    filtered = rows.filter(row => Object.values(row.dataset)
                        .some(value => value.toLowerCase().includes(query)));
                    renderPage(1);
                });
            }

            const dialog = root.querySelector('.dashboard-inspect');
            const details = dialog.querySelector('.dash-inspect-details');
            const fields = [
                ['Student Name', 'student'], ['Matric No.', 'matric'],
                ['Peer Tutor', 'tutor'], ['Subject', 'subject'],
                ['Date & Time', 'schedule'], ['Venue', 'venue'],
                ['Booking Status', 'status'], ['Attendance Status', 'attendance'],
                ['Payment Status', 'payment']
            ];
            root.querySelectorAll('.dash-inspect-button').forEach(button => {
                button.addEventListener('click', () => {
                    const values = button.closest('.dash-row').dataset;
                    details.replaceChildren();
                    fields.forEach(([label, key]) => {
                        const li = document.createElement('li');
                        const small = document.createElement('small');
                        const b = document.createElement('b');
                        small.textContent = label;
                        b.textContent = values[key] || '—';
                        li.append(small, b);
                        details.appendChild(li);
                    });
                    dialog.showModal();
                });
            });
            dialog.querySelector('.dash-close-inspect').addEventListener('click', () => dialog.close());

            const menu = root.querySelector('.top .menu');
            const sidebar = root.querySelector('.side');
            if (menu && sidebar && !menu.hasAttribute('onclick') && !menu.onclick) {
                menu.addEventListener('click', () => sidebar.classList.toggle('open'));
            }

            renderPage(1);
        })();
    </script>
    <script src="../assets/js/darkmode.js"></script>

</body>

</html>