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

$weekly = [
    ['w' => 'W1', 'c' => 5],
    ['w' => 'W2', 'c' => 7],
    ['w' => 'W3', 'c' => 8],
    ['w' => 'W4', 'c' => 9],
    ['w' => 'W5', 'c' => 9],
    ['w' => 'W6', 'c' => 12],
];
$sessions = [
    ['id' => 'PL-2026-048', 'name' => 'Nurul Aina Binti Ahmad', 'matric' => 'CA22042', 'sub' => 'Elementary Mathematics', 'code' => 'BUM1113', 'date' => '10 Nov 2026', 'time' => '10:00 AM – 11:00 AM', 'status' => 'Pending', 'tag' => 'amber'],
    ['id' => 'PL-2026-047', 'name' => 'Ahmad Danial', 'matric' => 'CB21045', 'sub' => 'Physics', 'code' => 'BSP1123', 'date' => '8 Nov 2026', 'time' => '02:00 PM – 03:30 PM', 'status' => 'Confirmed', 'tag' => 'green'],
    ['id' => 'PL-2026-046', 'name' => 'Siti Sarah', 'matric' => 'CA22018', 'sub' => 'Basic Mathematics', 'code' => 'BUM1223', 'date' => '8 Nov 2026', 'time' => '04:00 PM – 05:00 PM', 'status' => 'Completed', 'tag' => 'blue'],
    ['id' => 'PL-2026-045', 'name' => 'Nur Izzati', 'matric' => 'CB21037', 'sub' => 'Elementary Mathematics', 'code' => 'BUM1113', 'date' => '7 Nov 2026', 'time' => '10:00 AM – 11:30 AM', 'status' => 'Cancelled', 'tag' => 'red'],
];
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PeerLearn | Admin Dashboard</title>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;700&family=Manrope:wght@700;800&display=swap" rel="stylesheet">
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
                <div style="display:flex; gap:8px; align-items:center;">
                    <span class="tag green">● All systems operational</span>
                    <button type="button" class="btn" onclick="window.print()">⬇ Export Report</button>
                </div>
            </div>

            <div class="grid c4">
                <div class="card stat">
                    <i class="blue">♙</i>
                    <div>
                        <small>Total Users</small>
                        <strong>130</strong>
                        <small>All registered accounts</small>
                    </div>
                </div>
                <div class="card stat">
                    <i class="green">☺</i>
                    <div>
                        <small>Total Students</small>
                        <strong>128</strong>
                        <small>98.5% active cohort</small>
                    </div>
                </div>
                <div class="card stat">
                    <i class="amber">✎</i>
                    <div>
                        <small>Peer Tutors</small>
                        <strong>01</strong>
                        <small>Single-Tutor System</small>
                    </div>
                </div>
                <div class="card stat">
                    <i class="blue">▤</i>
                    <div>
                        <small>Total Bookings</small>
                        <strong>48</strong>
                        <small>+12 sessions vs W5</small>
                    </div>
                </div>
            </div>

            <div class="grid c21">
                <section class="card">
                    <div class="card-h">
                        <div>
                            <small class="eyebrow">WEEKLY SESSION METRICS</small>
                            <h2>Booking Volume & Status</h2>
                        </div>
                        <span class="tag green">↗ 40.3% growth since W1</span>
                    </div>

                    <div class="bar-chart">
                        <?php foreach ($weekly as $item): ?>
                            <div class="bar-item">
                                <b><?= $item['c'] ?></b>
                                <div class="bar-fill" style="height: <?= ($item['c'] / 14) * 130 ?>px;"></div>
                                <small><?= $item['w'] ?></small>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <div style="display:flex; justify-content:space-between; flex-wrap:wrap; gap:8px;">
                        <span><span class="tag amber">Pending</span> <b>03</b></span>
                        <span><span class="tag green">Confirmed</span> <b>08</b></span>
                        <span><span class="tag blue">Completed</span> <b>32</b></span>
                        <span><span class="tag red">Cancelled</span> <b>05</b></span>
                    </div>
                </section>

                <section class="card">
                    <div class="card-h">
                        <div>
                            <small class="eyebrow">REAL-TIME LOG</small>
                            <h2>System Audit & Activity Feed</h2>
                        </div>
                        <span class="tag green">● LIVE</span>
                    </div>

                    <ul class="list">
                        <li>
                            <div>
                                <b>Tutoring session completed</b><br>
                                <small>PL-2026-046 · Siti Sarah</small>
                            </div>
                            <small>Just now</small>
                        </li>
                        <li>
                            <div>
                                <b>Peer tutor account approved</b><br>
                                <small>Muhammad Faris Bin Hasbullah</small>
                            </div>
                            <small>11:20 AM</small>
                        </li>
                        <li>
                            <div>
                                <b>New student account created</b><br>
                                <small>Nurul Aina Binti Ahmad</small>
                            </div>
                            <small>Yesterday</small>
                        </li>
                        <li>
                            <div>
                                <b>Booking cancelled by student</b><br>
                                <small>PL-2026-045 · Nur Izzati</small>
                            </div>
                            <small>Yesterday</small>
                        </li>
                    </ul>
                </section>
            </div>

            <section class="card">
                <div class="card-h">
                    <div>
                        <small class="eyebrow">LATEST SYSTEM RECORDS</small>
                        <h2>Recent Tutoring Sessions & User Activity</h2>
                    </div>
                    <input type="search" id="dashSearch" onkeyup="filterDash()" placeholder="Search student, matric, or session..." style="max-width:260px; margin:0;">
                </div>

                <div class="scroll">
                    <table id="dashTable">
                        <thead>
                            <tr>
                                <th>Session ID</th>
                                <th>Student Name</th>
                                <th>Matric</th>
                                <th>Subject / Code</th>
                                <th>Date & Time</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($sessions as $s): ?>
                                <tr>
                                    <td><b><?= $s['id'] ?></b></td>
                                    <td><b><?= $s['name'] ?></b></td>
                                    <td><?= $s['matric'] ?></td>
                                    <td><b><?= $s['sub'] ?></b><br><small><?= $s['code'] ?></small></td>
                                    <td><?= $s['date'] ?><br><small><?= $s['time'] ?></small></td>
                                    <td><span class="tag <?= $s['tag'] ?>"><?= $s['status'] ?></span></td>
                                    <td><button type="button" class="btn ghost" onclick="showToast('Inspecting <?= $s['id'] ?>')">Inspect</button></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </section>

            <footer>© 2026 PeerLearn · Universiti Malaysia Pahang Al-Sultan Abdullah (UMPSA)</footer>
        </main>
    </div>

    <div class="toast" id="toast" role="status"></div>
    <script>
        function filterDash() {
            const q = document.getElementById('dashSearch').value.toLowerCase();
            document.querySelectorAll('#dashTable tbody tr').forEach(r => {
                r.style.display = r.innerText.toLowerCase().includes(q) ? '' : 'none';
            });
        }

        function showToast(msg) {
            const t = document.getElementById('toast');
            t.textContent = msg;
            t.classList.add('on');
            setTimeout(() => t.classList.remove('on'), 2500);
        }
    </script>
    <script src="../assets/js/admin.js"></script>
</body>

</html>