<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../config/db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit();
}

$profile = [];
if (!empty($_SESSION['user_id'])) {
    $studentUserId = (int) $_SESSION['user_id'];
    $profStmt = $conn->prepare("SELECT user_id, role, contact_info, full_name, matric_no, faculty, programme, semester, phone, profile_photo FROM user_profiles WHERE user_id = ? LIMIT 1");
    if ($profStmt) {
        $profStmt->bind_param("i", $studentUserId);
        $profStmt->execute();
        $profRes = $profStmt->get_result();
        if ($profRes && $profRow = $profRes->fetch_assoc()) {
            $profile = $profRow;
        }
        $profStmt->close();
    }
}

$availableSlots = [];
$slotSql = "SELECT s.*, sub.subject_code, sub.subject_name, sub.description, up.full_name AS tutor_name
            FROM subject_timeslots s
            LEFT JOIN subject sub ON sub.subject_id = s.subject_id
            LEFT JOIN user_profiles up ON up.user_id = s.tutor_id
            WHERE UPPER(s.`status`) = 'AVAILABLE'
            ORDER BY s.`date` ASC, s.`time` ASC";
$slotRes = $conn->query($slotSql);
if ($slotRes) {
    while ($slotRow = $slotRes->fetch_assoc()) {
        $availableSlots[] = $slotRow;
    }
    $slotRes->free();
}

$primaryTutorName = 'Muhammad Faris Bin Hasbullah';
foreach ($availableSlots as $slotRow) {
    if (!empty($slotRow['tutor_name'])) {
        $primaryTutorName = (string) $slotRow['tutor_name'];
        break;
    }
}

$slotSubjets = [];
foreach ($availableSlots as $slotRow) {
    $sid = (int) ($slotRow['subject_id'] ?? 0);
    if ($sid > 0 && !isset($slotSubjects[$sid])) {
        $slotSubjects[$sid] = [
            'subject_id'   => $sid,
            'subject_code' => (string) ($slotRow['subject_code'] ?? ''),
            'subject_name' => (string) ($slotRow['subject_name'] ?? ('Subject #' . $sid)),
            'description'  => (string) ($slotRow['description'] ?? ''),
        ];
    }
}

$allSubjects = [];
$subjSql = "SELECT subject_id, subject_code, subject_name, description
            FROM subject
            WHERE UPPER(COALESCE(`status`, 'ACTIVE')) = 'ACTIVE'
            ORDER BY subject_id ASC";
$subjRes = $conn->query($subjSql);
if ($subjRes) {
    while ($subjRow = $subjRes->fetch_assoc()) {
        $allSubjects[] = $subjRow;
    }
    $subjRes->free();
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PeerLearn | Available Schedule</title>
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
            <a href="dashboard.php"><i>▦</i>Dashboard</a>
            <a href="tutor-profile.php"><i>♙</i>Tutor Profile</a>
            <a href="schedule.php" class="active"><i>◷</i>Available Schedule</a>
            <a href="bookings.php"><i>▤</i>My Bookings</a>
            <a href="attendance.php"><i>▯</i>Attendance &amp; Learning Materials</a>
            <a href="feedback.php"><i>✎</i>Feedback</a>
            <a href="profile.php"><i>☺</i>My Profile</a>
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
                    <small class="eyebrow">SCHEDULE &amp; BOOKING</small>
                    <h1>Available Schedule</h1>
                    <p>Select a subject, choose an available session, and submit your booking request.</p>
                </div>

                <span class="chip">● <span id="count"><?= count($availableSlots) ?></span> sessions available</span>
            </div>

            <section class="card">
                <div class="card-h">
                    <div>
                        <small class="eyebrow">ASSIGNED PEER TUTOR INFORMATION</small>
                        <h2><strong><?= htmlspecialchars($primaryTutorName) ?></strong></h2>
                    </div>

                    <span class="tag green">✓ Verified tutor</span>
                </div>
                <p>Bachelor of Applied Science (Honours), Year 3 · Centre for Mathematical Sciences</p>
            </section>

            <section class="card">
                <div class="card-h">
                    <div>
                        <small class="eyebrow">STEP 1</small>
                        <h2>Subject Selection</h2>
                    </div>
                </div>

                <div class="grid c3">
                    <?php if (empty($allSubjects)): ?>
                        <p>No subjects have available slots right now.</p>
                    <?php else: ?>
                        <?php $firstSubj = true; ?>
                        <?php foreach ($allSubjects as $subj): ?>
                            <?php
                            $radioVal = trim(($subj['subject_code'] ?? '') . '.' . ($subj['subject_name'] ?? ''));
                            $descText = (string) ($subj['description'] ?? '');
                            ?>
                            <label class="pick">
                                <input type="radio" name="subject" data-subject-id="<?= (int) $subj['subject_id'] ?>" value="<?= htmlspecialchars($radioVal) ?>" <?= $firstSubj ? 'checked' : '' ?>>
                                <span>
                                    <small><?= htmlspecialchars(($subj['subject_code'] ?? '') !== '' ? $subj['subject_code'] : 'SUBJECT') ?></small>
                                    <b><?= htmlspecialchars($subj['subject_name']) ?></b>
                                    <?php if ($descText !== ''): ?>
                                        <small class="subj-desc"><?= htmlspecialchars($descText) ?></small>
                                    <?php endif; ?>
                                </span>
                            </label>
                            <?php $firstSubj = false; ?>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </section>

            <section class="card">
                <div class="card-h">
                    <div>
                        <small class="eyebrow">STEP 2 · AVAILABLE SESSIONS</small>
                        <h2>Weekly Schedule Preview</h2>
                    </div>

                    <span class="tag blue">Semester <?= htmlspecialchars($profile['semester'] ?? '1') ?> &middot; 2026/2027</span>
                </div>

                <div class="week">
                    <div class="">
                        <small>Monday</small>
                        <b>4:00 – 6:00 PM</b>
                        <small>Available</small>
                    </div>

                    <div class="off">
                        <small>Tuesday</small>
                        <b>Not available</b>
                        <small>Unavailable</small>
                    </div>

                    <div class="">
                        <small>Wednesday</small>
                        <b>2:00 – 5:00 PM</b>
                        <small>Available</small>
                    </div>

                    <div class="">
                        <small>Thursday</small>
                        <b>4:00 – 6:00 PM</b>
                        <small>Available</small>
                    </div>

                    <div class="">
                        <small>Friday</small>
                        <b>10:00 AM – 12:00 PM</b>
                        <small>Available</small>
                    </div>

                    <div class="">
                        <small>Weekend</small>
                        <b>By arrangement</b>
                        <small>Available</small>
                    </div>
                </div>

                <div class="filters">
                    <label>
                        Date
                        <select data-f="date">
                            <option>All dates</option>
                            <option>19 Oct 2026</option>
                            <option>21 Oct 2026</option>
                            <option>22 Oct 2026</option>
                            <option>23 Oct 2026</option>
                        </select>
                    </label>

                    <label>
                        Day
                        <select data-f="day">
                            <option>All days</option>
                            <option>Monday</option>
                            <option>Wednesday</option>
                            <option>Thursday</option>
                            <option>Friday</option>
                        </select>
                    </label>

                    <label>
                        Session format
                        <select data-f="format">
                            <option>All formats</option>
                            <option>In person</option>
                            <option>Online</option>
                        </select>
                    </label>
                </div>

                <div class="scroll">
                    <table id="sessions">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Day</th>
                                <th>Time</th>
                                <th>Duration</th>
                                <th>Venue</th>
                                <th>Availability</th>
                                <th></th>
                            </tr>
                        </thead>

                        <tbody>
                            <tr data-date="19 Oct 2026" data-day="Monday" data-time="4:00 PM – 5:00 PM" data-min="60"
                                data-venue="UMPSA Library" data-format="In person">
                                <td><b>19 Oct 2026</b></td>
                                <td>Monday</td>
                                <td>4:00 PM – 5:00 PM</td>
                                <td>60 minutes</td>
                                <td>UMPSA Library</td>
                                <td><span class="tag green">Available</span></td>
                                <td><button type="button" class="btn ghost pickrow">Select</button></td>
                            </tr>

                            <tr data-date="21 Oct 2026" data-day="Wednesday" data-time="2:00 PM – 3:30 PM" data-min="90"
                                data-venue="UMPSA Library" data-format="In person">
                                <td><b>21 Oct 2026</b></td>
                                <td>Wednesday</td>
                                <td>2:00 PM – 3:30 PM</td>
                                <td>90 minutes</td>
                                <td>UMPSA Library</td>
                                <td><span class="tag green">Available</span></td>
                                <td><button type="button" class="btn ghost pickrow">Select</button></td>
                            </tr>

                            <tr data-date="22 Oct 2026" data-day="Thursday" data-time="4:00 PM – 5:00 PM" data-min="60"
                                data-venue="UMPSA Library" data-format="In person">
                                <td><b>22 Oct 2026</b></td>
                                <td>Thursday</td>
                                <td>4:00 PM – 5:00 PM</td>
                                <td>60 minutes</td>
                                <td>UMPSA Library</td>
                                <td><span class="tag green">Available</span></td>
                                <td><button type="button" class="btn ghost pickrow">Select</button></td>
                            </tr>

                            <tr data-date="23 Oct 2026" data-day="Friday" data-time="10:00 AM – 11:30 AM" data-min="90"
                                data-venue="Online" data-format="Online">
                                <td><b>23 Oct 2026</b></td>
                                <td>Friday</td>
                                <td>10:00 AM – 11:30 AM</td>
                                <td>90 minutes</td>
                                <td>Online</td>
                                <td><span class="tag green">Available</span></td>
                                <td><button type="button" class="btn ghost pickrow">Select</button></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <div class="grid c21">
                <section class="card">
                    <div class="card-h">
                        <div>
                            <small class="eyebrow">STEP 3</small>
                            <h2>Tutoring Rate &amp; Booking Details</h2>
                        </div>
                    </div>

                    <div class="box">
                        <small>Tutor's Preferred Hourly Rate</small><br>
                        <b>RM 25.00</b> per hour
                    </div>

                    <label>
                        Student's Proposed Budget (RM / hour)
                        <input type="number" id="budget" name="budget" value="25" min="0">
                    </label>

                    <label>
                        Learning Topic / Questions for Tutor (Optional)
                        <textarea name="topic"
                            placeholder="Example: I need help understanding algebraic functions..."></textarea>
                    </label>
                </section>

                <section class="card">
                    <div class="card-h">
                        <div>
                            <small class="eyebrow">STEP 4</small>
                            <h2>Review Booking Details</h2>
                        </div>
                    </div>

                    <ul class="list">
                        <li>
                            <small>Selected Subject</small>
                            <b id="sSub">-</b>
                        </li>

                        <li>
                            <small>Assigned Tutor</small>
                            <b id="sTut">Muhammad Faris Bin Hasbullah</b>
                        </li>

                        <li>
                            <small>Selected Date</small>
                            <b id="sDate">-</b>
                        </li>

                        <li>
                            <small>Selected Time</small>
                            <b id="sTime">-</b>
                        </li>

                        <li>
                            <small>Duration</small>
                            <b id="sDur">-</b>
                        </li>

                        <li>
                            <small>Session Venue</small>
                            <b id="sVen">-</b>
                        </li>

                        <li>
                            <small>Proposed Hourly Rate</small>
                            <b id="sRate">-</b>
                        </li>
                    </ul>

                    <div class="box total">
                        Proposed Total <b id="sTotal">RM 0.00</b>
                    </div>

                    <label class="check">
                        <input type="checkbox" id="agree">
                        I confirm that the booking details are correct and understand that this request remains pending
                        until the tutor confirms it.
                    </label>

                    <button type="button" class="btn wide" id="request" disabled>Request Booking</button>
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