<?php
session_start();
require_once __DIR__ . '/../config/db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit();
}

$userId = (int) $_SESSION['user_id'];
$stmt = $conn->prepare("SELECT user_id, role, contact_info, full_name, matric_no, faculty, programme, semester, phone, profile_photo FROM user_profiles WHERE user_id = ? LIMIT 1");
$stmt->bind_param("i", $userId);
$stmt->execute();
$result = $stmt->get_result();
$profile = $result->fetch_assoc();
$stmt->close();

$role = strtolower(trim($profile['role'] ?? ($_SESSION['role'] ?? '')));

if ($role !== 'student') {
    if ($role === 'tutor') {
        header("Location: ../tutor/dashboard.php");
        exit();
    }
    if ($role === 'admin') {
        header("Location: ../admin/dashboard.php");
        exit();
    }
    header("Location: ../login.php");
    exit();
}

$subjects = [];
$subjStmt = $conn->prepare("SELECT subject_id, subject_code, subject_name FROM subject WHERE status = 'Active' ORDER BY subject_name ASC");
if ($subjStmt) {
    $subjStmt->execute();
    $subjRes = $subjStmt->get_result();
    while ($row = $subjRes->fetch_assoc()) {
        $subjects[] = $row;
    }
    $subjStmt->close();
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PeerLearn | Welcome back, Ahmad</title>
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

        <small>STUDENT NAVIGATION</small>

        <nav>
            <a href="dashboard.php" class="active"><i>▦</i>Dashboard</a>
            <a href="tutor-profile.php" class=""><i>♙</i>Tutor Profile</a>
            <a href="schedule.php" class=""><i>◷</i>Available Schedule</a>
            <a href="bookings.php" class=""><i>▤</i>My Bookings</a>
            <a href="attendance.php" class=""><i>▯</i>Attendance &amp; Learning Materials</a>
            <a href="feedback.php" class=""><i>✎</i>Feedback</a>
            <a href="profile.php" class=""><i>☺</i>My Profile</a>
        </nav>

        <div class="help-box">
            <b>Need help?</b><br>
            Visit student support
        </div>

        <a class="logout" href="../login.php">⇥ Log out</a>
    </aside>

    <div class="wrap">
        <?php require_once __DIR__ . '/../includes/student_header.php'; ?>

        <main>
            <div class="title">
                <div>
                    <small class="eyebrow">STUDENT PORTAL</small>
                    <h1>Welcome back, <?= htmlspecialchars(explode(' ', trim($profile['full_name'] ?? 'Student'))[0]) ?></h1>
                    <p>Continue your learning journey and make today count.</p>
                </div>

                <span class="chip">Semester <?= htmlspecialchars($profile['semester'] ?? '1') ?>, 2026/2027</span>
            </div>

            <div class="grid c3">
                <div class="card stat">
                    <i class="blue">▤</i>
                    <div>
                        <small>Total bookings</small>
                        <strong>14</strong>
                        <small>+4 completed this month</small>
                    </div>
                </div>

                <div class="card stat">
                    <i class="amber">◷</i>
                    <div>
                        <small>Upcoming sessions</small>
                        <strong>3</strong>
                        <small>Next session tomorrow, 10:00 AM</small>
                    </div>
                </div>

                <div class="card stat">
                    <i class="green">✓</i>
                    <div>
                        <small>Completed sessions</small>
                        <strong>11</strong>
                        <small>100% attendance rate</small>
                    </div>
                </div>
            </div>

            <section class="card">
                <div class="card-h">
                    <div>
                        <small class="eyebrow">SEARCH &amp; DISCOVERY</small>
                        <h2>Find Your Preferred Session</h2>
                    </div>
                </div>

                <input type="search" placeholder="Search by subject or available time...">

                <div class="filters">
                    <label>
                        Subject area
                        <select name="subject_id">
                            <option value="">All Subjects</option>
                            <?php foreach ($subjects as $subj): ?>
                                <option value="<?= (int) $subj['subject_id'] ?>">
                                    <?= htmlspecialchars($subj['subject_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label>

                    <label>
                        Availability
                        <select>
                            <option>Any Availability</option>
                            <option>Morning</option>
                            <option>Afternoon</option>
                        </select>
                    </label>

                    <label>
                        Faculty department
                        <select>
                            <option>Faculty of Computing</option>
                        </select>
                    </label>

                    <a class="btn" href="schedule.php">Explore now</a>
                </div>
            </section>

            <section class="card">
                <div class="card-h">
                    <div>
                        <small class="eyebrow"></small>
                        <h2>Upcoming Sessions</h2>
                    </div>

                    <a href="bookings.php">VIEW ALL BOOKINGS ›</a>
                </div>

                <div class="scroll">
                    <table id="">
                        <thead>
                            <tr>
                                <th>Tutor name</th>
                                <th>Subject</th>
                                <th>Date</th>
                                <th>Time</th>
                                <th>Venue / mode</th>
                                <th>Booking status</th>
                                <th></th>
                            </tr>
                        </thead>

                        <tbody>
                            <tr>
                                <td><b>Muhammad Faris Bin Hasbullah</b></td>
                                <td>BSP1123 Physics</td>
                                <td>24 Oct 2026</td>
                                <td>10:00 AM – 11:30 AM</td>
                                <td>Library Discussion Room 3</td>
                                <td><span class="tag green">Confirmed</span></td>
                                <td>
                                    <a class="btn ghost" href="bookings.php">View details</a>
                                </td>
                            </tr>

                            <tr>
                                <td><b>Muhammad Faris Bin Hasbullah</b></td>
                                <td>BUM1113 Elementary Mathematics</td>
                                <td>26 Oct 2026</td>
                                <td>02:00 PM – 03:30 PM</td>
                                <td>Library Discussion Room 1</td>
                                <td><span class="tag green">Confirmed</span></td>
                                <td>
                                    <a class="btn ghost" href="bookings.php">View details</a>
                                </td>
                            </tr>

                            <tr>
                                <td><b>Muhammad Faris Bin Hasbullah</b></td>
                                <td>BUM1223 Basic Mathematics</td>
                                <td>29 Oct 2026</td>
                                <td>04:00 PM – 05:00 PM</td>
                                <td>Library Discussion Room 2</td>
                                <td><span class="tag amber">Pending</span></td>
                                <td>
                                    <a class="btn ghost" href="bookings.php">View details</a>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <div class="grid c21">
                <section class="card">
                    <div class="card-h">
                        <div>
                            <small class="eyebrow"></small>
                            <h2>Recent Activities</h2>
                        </div>
                    </div>

                    <ul class="list">
                        <li>
                            <div>
                                <b>Session Completed: Elementary Mathematics (BUM1113)</b><br>
                                <small>Completed 90-minute mentoring session.</small>
                            </div>
                            <small>20 Oct 2026</small>
                        </li>

                        <li>
                            <div>
                                <b>Booking Approved</b><br>
                                <small>Physics session confirmed by Tutor Muhammad Faris.</small>
                            </div>
                            <small>22 Oct 2026</small>
                        </li>

                        <li>
                            <div>
                                <b>Feedback Submitted</b><br>
                                <small>Rated 5.0 for Physics session.</small>
                            </div>
                            <small>18 Oct 2026</small>
                        </li>

                        <li>
                            <div>
                                <b>Booking Request Sent</b><br>
                                <small>Basic Mathematics session requested.</small>
                            </div>
                            <small>15 Oct 2026</small>
                        </li>
                    </ul>
                </section>

                <section class="card">
                    <div class="card-h">
                        <div>
                            <small class="eyebrow"></small>
                            <h2>Study Notes &amp; Prep</h2>
                        </div>
                    </div>

                    <label class="drop">
                        Attach consultation questions<br>
                        <small>Upload PDF, notes, or a code snippet</small>
                        <input type="file">
                    </label>

                    <label>
                        Quick student memo
                        <textarea id="memo" placeholder="Type quick questions or topic reminders here..."></textarea>
                    </label>

                    <button type="button" class="btn" id="saveMemo">Save memo</button>
                </section>
            </div>

            <footer>
                &copy; 2026 PeerLearn · Universiti Malaysia Pahang Al-Sultan Abdullah (UMPSA)
            </footer>
        </main>
    </div>

    <div class="toast" role="status"></div>

    <script src="../assets/js/student.js"></script>
</body>

</html>