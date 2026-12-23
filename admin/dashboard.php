<?php
session_start();
require_once __DIR__ . '/../config/db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit();
}

$userId = (int) $_SESSION['user_id'];
$stmt = $conn->prepare("SELECT role FROM user_profiles WHERE user_id = ?");
$stmt->bind_param("i", $userId);
$stmt->execute();
$profile = $stmt->get_result()->fetch_assoc();
$stmt->close();

$role = strtolower(trim($profile['role'] ?? ($_SESSION['role'] ?? '')));

if ($role !== 'admin') {
    if ($role === 'tutor') {
        header("Location: ../tutor/dashboard.php");
        exit();
    }
    if ($role === 'student') {
        header("Location: ../student/dashboard.php");
        exit();
    }
    header("Location: ../login.php");
    exit();
}

function admin_count(mysqli $conn, string $sql): int
{
    try {
        $res = @mysqli_query($conn, $sql);
        if (!$res) {
            return 0;
        }
        $row = mysqli_fetch_row($res);
        mysqli_free_result($res);
        return isset($row[0]) ? (int) $row[0] : 0;
    } catch (mysqli_sql_exception $e) {
        return 0;
    }
}

$dbUsers = admin_count($conn, "SELECT COUNT(*) FROM user_profiles");
$dbStudents = admin_count($conn, "SELECT COUNT(*) FROM user_profiles WHERE LOWER(TRIM(COALESCE(role, ''))) = 'student'");
$dbTutors = admin_count($conn, "SELECT COUNT(*) FROM user_profiles WHERE LOWER(TRIM(COALESCE(role, ''))) = 'tutor'");
$dbAdmins = admin_count($conn, "SELECT COUNT(*) FROM user_profiles WHERE LOWER(TRIM(COALESCE(role, ''))) = 'admin'");
if ($dbAdmins === 0) {
    $dbAdmins = admin_count($conn, "SELECT COUNT(*) FROM admin");
}
if ($dbTutors === 0) {
    $dbTutors = admin_count($conn, "SELECT COUNT(*) FROM tutor");
}
$dbBookings = admin_count($conn, "SELECT COUNT(*) FROM booking_attendance");

$weekly = [
    ['w' => 'W1', 'c' => 5],
    ['w' => 'W2', 'c' => 7],
    ['w' => 'W3', 'c' => 6],
    ['w' => 'W4', 'c' => 9],
    ['w' => 'W5', 'c' => 8],
    ['w' => 'W6', 'c' => 13],
];

$sessions = [
    ['id' => 'PL-2026-048', 'name' => 'Nurul Aina Binti Ahmad', 'matric' => 'CA22042', 'sub' => 'Elementary Mathematics', 'code' => 'BUM1113', 'date' => '10 Nov 2026', 'time' => '10:00 AM – 11:30 AM', 'status' => 'Pending', 'tag' => 'amber'],
    ['id' => 'PL-2026-047', 'name' => 'Ahmad Danial', 'matric' => 'CB21045', 'sub' => 'Physics', 'code' => 'BSP1123', 'date' => '9 Nov 2026', 'time' => '2:00 PM – 3:30 PM', 'status' => 'Confirmed', 'tag' => 'green'],
    ['id' => 'PL-2026-046', 'name' => 'Siti Sarah', 'matric' => 'CA22018', 'sub' => 'Basic Mathematics', 'code' => 'BUM1223', 'date' => '8 Nov 2026', 'time' => '4:00 PM – 5:00 PM', 'status' => 'Completed', 'tag' => 'blue'],
    ['id' => 'PL-2026-045', 'name' => 'Nur Izzati', 'matric' => 'CB21087', 'sub' => 'Elementary Mathematics', 'code' => 'BUM1113', 'date' => '7 Nov 2026', 'time' => '10:00 AM – 11:30 AM', 'status' => 'Cancelled', 'tag' => 'red'],
    ['id' => 'PL-2026-044', 'name' => 'Farah Nadia', 'matric' => 'CB22081', 'sub' => 'Basic Mathematics', 'code' => 'BUM1223', 'date' => '6 Nov 2026', 'time' => '1:00 PM – 2:30 PM', 'status' => 'Completed', 'tag' => 'blue'],
    ['id' => 'PL-2026-043', 'name' => 'Adam Firdaus', 'matric' => 'CB23206', 'sub' => 'Physics', 'code' => 'BSP1123', 'date' => '5 Nov 2026', 'time' => '3:00 PM – 4:30 PM', 'status' => 'Confirmed', 'tag' => 'green'],
];

function initials_from_name(string $name): string
{
    $parts = preg_split('/\s+/', trim($name)) ?: ['U'];
    $first = substr($parts[0], 0, 1);
    $last = count($parts) > 1 ? substr($parts[count($parts) - 1], 0, 1) : '';
    return strtoupper($first . $last);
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
</head>

<body>
    <?php include '../includes/admin_sidebar.php'; ?>

    <div class="wrap">
        <?php include '../includes/admin_header.php'; ?>

        <main>
            <div class="title">
                <div>
                    <small class="eyebrow">ADMIN PORTAL · SYSTEM OVERVIEW</small>
                    <h1>Admin Dashboard</h1>
                    <p>Welcome Back, Administrator! Overview of peer tutoring performance and activity.</p>
                </div>
                <div class="title-actions">
                    <span class="tag green">● All systems operational</span>
                    <button type="button" class="btn" onclick="window.print()">⬆ Export Report</button>
                </div>
            </div>

            <div class="grid c4">
                <div class="card stat">
                    <i class="blue">♙</i>
                    <div>
                        <small>Total Users</small>
                        <strong><?= $dbUsers ?></strong>
                        <small>All registered portal accounts</small>
                        <div class="stat-meta"><span class="stat-pill">System total</span></div>
                    </div>
                </div>
                <div class="card stat">
                    <i class="green">☺</i>
                    <div>
                        <small>Total Students</small>
                        <strong><?= $dbStudents ?></strong>
                        <small>Active Undergraduates</small>
                        <div class="stat-meta"><span class="stat-pill green">98.5% active</span></div>
                    </div>
                </div>
                <div class="card stat">
                    <i class="amber">✦</i>
                    <div>
                        <small>Peer Tutors</small>
                        <strong><?= str_pad((string) $dbTutors, 2, '0', STR_PAD_LEFT) ?></strong>
                        <small>Single-Tutor Scheme</small>
                        <div class="stat-meta"><span class="stat-pill">PT2024-001</span></div>
                    </div>
                </div>
                <div class="card stat">
                    <i class="blue">▤</i>
                    <div>
                        <small>Total Bookings</small>
                        <strong><?= $dbBookings ?></strong>
                        <small>Sem 1 Cumulative</small>
                        <div class="stat-meta"><span class="stat-pill green">+13 in W6</span></div>
                    </div>
                </div>
            </div>

            <div class="grid c21">
                <section class="card">
                    <div class="card-h">
                        <div>
                            <small class="eyebrow">WEEKLY SESSION METRICS</small>
                            <h2>Booking Volume &amp; Status</h2>
                        </div>
                        <span class="tag">Semester 1 · 2026/2027</span>
                    </div>

                    <div class="chart-summary">
                        <div>
                            <small>Total this semester</small>
                            <strong><?= $dbBookings ?> sessions</strong>
                        </div>
                        <span class="tag green">↗ 62.5% growth since W1</span>
                    </div>

                    <div class="bar-chart">
                        <?php foreach ($weekly as $item): ?>
                            <div class="bar-item">
                                <b><?= (int) $item['c'] ?></b>
                                <div class="bar-fill" style="height: <?= ((int) $item['c'] / 14) * 135 ?>px;"></div>
                                <small><?= htmlspecialchars($item['w']) ?></small>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <div class="status-strip">
                        <div class="status-cell">
                            <span class="tag amber">● Pending</span>
                            <b>03</b>
                        </div>
                        <div class="status-cell">
                            <span class="tag green">● Confirmed</span>
                            <b>08</b>
                        </div>
                        <div class="status-cell">
                            <span class="tag blue">● Completed</span>
                            <b>32</b>
                        </div>
                        <div class="status-cell">
                            <span class="tag red">● Cancelled</span>
                            <b>05</b>
                        </div>
                    </div>
                </section>

                <section class="card">
                    <div class="card-h">
                        <div>
                            <small class="eyebrow">REAL-TIME LOG</small>
                            <h2>System Audit &amp; Activity Feed</h2>
                        </div>
                        <span class="tag green">● Live</span>
                    </div>

                    <ul class="audit-list">
                        <li class="audit-item">
                            <div class="audit-left">
                                <span class="audit-ico ok">✓</span>
                                <div>
                                    <b>Tutoring session marked as completed</b><br>
                                    <small>PL-2026-046 · Siti Sarah · Basic Mathematics (BUM1223)</small>
                                </div>
                            </div>
                            <span class="audit-time">Today, 11:42 AM</span>
                        </li>
                        <li class="audit-item">
                            <div class="audit-left">
                                <span class="audit-ico">☺</span>
                                <div>
                                    <b>Peer tutor account approved</b><br>
                                    <small>Muhammad Faris Bin Hasbullah · PT2024-001</small>
                                </div>
                            </div>
                            <span class="audit-time">Today, 9:18 AM</span>
                        </li>
                        <li class="audit-item">
                            <div class="audit-left">
                                <span class="audit-ico">♙</span>
                                <div>
                                    <b>New student account created</b><br>
                                    <small>Nurul Aina Binti Ahmad · CA22042 · Active undergraduate</small>
                                </div>
                            </div>
                            <span class="audit-time">Yesterday, 4:05 PM</span>
                        </li>
                        <li class="audit-item">
                            <div class="audit-left">
                                <span class="audit-ico warn">✕</span>
                                <div>
                                    <b>Booking cancelled by student</b><br>
                                    <small>PL-2026-045 · Elementary Mathematics (BUM1113)</small>
                                </div>
                            </div>
                            <span class="audit-time">Yesterday, 2:34 PM</span>
                        </li>
                    </ul>

                    <div class="audit-footer">
                        <a href="reports.php">View Complete Audit Trail ›</a>
                    </div>
                </section>
            </div>

            <section class="card">
                <div class="card-h">
                    <div>
                        <small class="eyebrow">LATEST SYSTEM RECORDS</small>
                        <h2>Recent Tutoring Sessions &amp; User Activity</h2>
                    </div>
                </div>

                <div class="scroll">
                    <table id="dashTable">
                        <thead>
                            <tr>
                                <th>Session ID</th>
                                <th>Student Name</th>
                                <th>Matric</th>
                                <th>Subject / Code</th>
                                <th>Date &amp; Time</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($sessions as $s): ?>
                                <tr class="dash-row">
                                    <td><a
                                            href="bookings.php?id=<?= urlencode($s['id']) ?>"><?= htmlspecialchars($s['id']) ?></a>
                                    </td>
                                    <td>
                                        <div class="stu-cell">
                                            <span
                                                class="stu-av"><?= htmlspecialchars(initials_from_name($s['name'])) ?></span>
                                            <b><?= htmlspecialchars($s['name']) ?></b>
                                        </div>
                                    </td>
                                    <td><?= htmlspecialchars($s['matric']) ?></td>
                                    <td><b><?= htmlspecialchars($s['sub']) ?></b><br><small><?= htmlspecialchars($s['code']) ?></small>
                                    </td>
                                    <td><?= htmlspecialchars($s['date']) ?><br><small><?= htmlspecialchars($s['time']) ?></small>
                                    </td>
                                    <td><span class="tag <?= htmlspecialchars($s['tag']) ?>">●
                                            <?= htmlspecialchars($s['status']) ?></span></td>
                                    <td><button type="button" class="btn ghost"
                                            onclick="showToast('Inspecting <?= htmlspecialchars($s['id'], ENT_QUOTES) ?>')">Inspect</button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div class="pager-bar">
                    <span id="pagerInfo">Showing 1–4 of <?= count($sessions) ?> records</span>
                    <div class="pager-btns" id="pagerBtns"></div>
                </div>
            </section>

            <footer>© 2026 PeerLearn · All Rights Reserved.</footer>
        </main>
    </div>

    <div class="toast" id="toast" role="status"></div>
    <script>
        (function () {
            const rows = Array.from(document.querySelectorAll('#dashTable tbody tr.dash-row'));
            const perPage = 4;
            const totalPages = Math.max(1, Math.ceil(rows.length / perPage));
            let currentPage = 1;

            const infoEl = document.getElementById('pagerInfo');
            const btnsEl = document.getElementById('pagerBtns');

            function renderPage(page) {
                currentPage = Math.min(Math.max(1, page), totalPages);
                const start = (currentPage - 1) * perPage;
                const end = start + perPage;

                rows.forEach((row, idx) => {
                    row.style.display = (idx >= start && idx < end) ? '' : 'none';
                });

                const shownStart = rows.length ? start + 1 : 0;
                const shownEnd = Math.min(end, rows.length);
                if (infoEl) {
                    infoEl.textContent = `Showing ${shownStart}–${shownEnd} of ${rows.length} records`;
                }

                if (!btnsEl) return;
                btnsEl.innerHTML = '';

                const prev = document.createElement('button');
                prev.type = 'button';
                prev.className = 'pager-btn';
                prev.textContent = '‹';
                prev.disabled = currentPage === 1;
                prev.onclick = () => renderPage(currentPage - 1);
                btnsEl.appendChild(prev);

                for (let i = 1; i <= totalPages; i++) {
                    const b = document.createElement('button');
                    b.type = 'button';
                    b.className = 'pager-btn' + (i === currentPage ? ' on' : '');
                    b.textContent = String(i);
                    b.onclick = () => renderPage(i);
                    btnsEl.appendChild(b);
                }

                const next = document.createElement('button');
                next.type = 'button';
                next.className = 'pager-btn';
                next.textContent = '›';
                next.disabled = currentPage === totalPages;
                next.onclick = () => renderPage(currentPage + 1);
                btnsEl.appendChild(next);
            }

            renderPage(1);
        })();

        function showToast(msg) {
            const t = document.getElementById('toast');
            t.textContent = msg;
            t.classList.add('on');
            setTimeout(() => t.classList.remove('on'), 2500);
        }
    </script>
    <script>
        window.DB_USER_METRICS = {
            users: <?= (int) $dbUsers ?>,
            students: <?= (int) $dbStudents ?>,
            tutors: <?= (int) $dbTutors ?>,
            admins: <?= (int) $dbAdmins ?>,
            bookings: <?= (int) $dbBookings ?>
        };
    </script>
    <script src="../assets/js/admin.js"></script>
</body>

</html>