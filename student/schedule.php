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

$slotsByDay = [];
foreach ($availableSlots as $slotRow) {
    $ts = strtotime((string) ($slotRow['date'] ?? ''));
    if (!$ts) {
        continue;
    }

    $dayName = date('l', $ts);
    $bucket = in_array($dayName, ['Saturday', 'Sunday'], true) ? 'Weekend' : $dayName;

    $startStr = !empty($slotRow['time']) ? date('g:i A', strtotime((string) $slotRow['time'])) : '';
    $endStr   = !empty($slotRow['end_time']) ? date('g:i A', strtotime((string) $slotRow['end_time'])) : '';
    $timeRange = ($startStr && $endStr) ? ($startStr . ' – ' . $endStr) : ($startStr ?: 'Scheduled');

    $slotsByDay[$bucket][] = [
        'subject_id' => (int) ($slotRow['subject_id'] ?? 0),
        'time_range' => $timeRange,
        'status'     => (string) ($slotRow['status'] ?? 'Available'),
    ];
}

$daysOrder = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Weekend'];
$weeklyPreview = [];

foreach ($daysOrder as $dayLabel) {
    $entries = $slotsByDay[$dayLabel] ?? [];
    $avail = array_values(array_filter(
        $entries,
        fn($entry) => strcasecmp((string) ($entry['status'] ?? ''), 'Available') === 0
    ));

    if (!empty($avail)) {
        $label = count($avail) > 1
            ? ($avail[0]['time_range'] . ' (+' . (count($avail) - 1) . ')')
            : $avail[0]['time_range'];

        $weeklyPreview[$dayLabel] = [
            'off'    => false,
            'label'  => $label,
            'status' => 'Available',
        ];
    } else {
        $weeklyPreview[$dayLabel] = [
            'off'    => true,
            'label'  => 'Not available',
            'status' => 'Unavailable',
        ];
    }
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
                    <?php foreach ($weeklyPreview as $dayLabel => $info): ?>
                        <div class="<?= $info['off'] ? 'off' : '' ?>">
                            <small><?= htmlspecialchars($dayLabel) ?></small>
                            <b><?= htmlspecialchars($info['label']) ?></b>
                            <small><?= htmlspecialchars($info['status']) ?></small>
                        </div>
                    <?php endforeach; ?>
                </div>

                <!-- the dropdown for date and and day automatically key in from database !-->
                <?php
                $filterDates = [];
                $filterDays  = [];
                $dayOrderMap = [
                    'Monday'    => 1,
                    'Tuesday'   => 2,
                    'Wednesday' => 3,
                    'Thursday'  => 4,
                    'Friday'    => 5,
                    'Saturday'  => 6,
                    'Sunday'    => 7,
                ];

                foreach ($availableSlots ?? [] as $slotItem) {
                    $rawD = (string)($slotItem['date'] ?? '');
                    $tsD  = $rawD !== '' ? strtotime($rawD) : false;
                    if ($tsD) {
                        $formattedD = date('d M Y', $tsD);
                        $filterDates[$tsD] = $formattedD;

                        $dayName = date('l', $tsD);
                        $filterDays[$dayName] = $dayOrderMap[$dayName] ?? 99;
                    }
                }
                ksort($filterDates);
                asort($filterDays);
                ?>

                <div class="filters">
                    <label>
                        Date
                        <select data-f="date">
                            <option value="">All dates</option>
                            <?php foreach ($filterDates as $formattedD): ?>
                                <option value="<?= htmlspecialchars($formattedD, ENT_QUOTES, 'UTF-8') ?>">
                                    <?= htmlspecialchars($formattedD, ENT_QUOTES, 'UTF-8') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label>

                    <label>
                        Day
                        <select data-f="day">
                            <option value="">All days</option>
                            <?php foreach (array_keys($filterDays) as $dayName): ?>
                                <option value="<?= htmlspecialchars($dayName, ENT_QUOTES, 'UTF-8') ?>">
                                    <?= htmlspecialchars($dayName, ENT_QUOTES, 'UTF-8') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label>

                    <label>
                        Session format
                        <select data-f="format">
                            <option value="">All formats</option>
                            <option value="In person">In person</option>
                            <option value="Online">Online</option>
                        </select>
                    </label>
                </div>

                <!-- for the outcome data of available and unvailable schedule !-->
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
                            <?php if (!empty($availableSlots)): ?>
                                <?php foreach ($availableSlots as $slot): ?>
                                    <?php
                                    $rawDate   = (string)($slot['date'] ?? '');
                                    $tsDate    = $rawDate !== '' ? strtotime($rawDate) : false;
                                    $dateLabel = $tsDate ? date('d M Y', $tsDate) : htmlspecialchars($rawDate, ENT_QUOTES, 'UTF-8');
                                    $dayLabel  = $tsDate ? date('l', $tsDate) : '';

                                    $startFmt  = !empty($slot['time']) ? date('g:i A', strtotime((string)$slot['time'])) : '';
                                    $endFmt    = !empty($slot['end_time']) ? date('g:i A', strtotime((string)$slot['end_time'])) : '';
                                    $timeLabel = ($startFmt && $endFmt) ? ($startFmt . ' – ' . $endFmt) : $startFmt;

                                    $durationMin = 0;
                                    if ($tsDate && !empty($slot['time']) && !empty($slot['end_time'])) {
                                        $tStart = strtotime($rawDate . ' ' . $slot['time']);
                                        $tEnd   = strtotime($rawDate . ' ' . $slot['end_time']);
                                        if ($tEnd > $tStart) {
                                            $durationMin = (int)round(($tEnd - $tStart) / 60);
                                        }
                                    }

                                    $venue    = trim((string)($slot['venue'] ?? ''));
                                    $format   = (stripos($venue, 'online') !== false) ? 'Online' : 'In person';
                                    $status   = trim((string)($slot['status'] ?? 'Available'));
                                    $tagClass = (strcasecmp($status, 'Available') === 0) ? 'green' : 'amber';
                                    ?>
                                    <tr data-slot-id="<?= (int)($slot['slot_id'] ?? 0) ?>"
                                        data-tutor-id="<?= (int)($slot['tutor_id'] ?? 0) ?>"
                                        data-subject-id="<?= (int)($slot['subject_id'] ?? 0) ?>"
                                        data-date="<?= htmlspecialchars($dateLabel, ENT_QUOTES, 'UTF-8') ?>"
                                        data-day="<?= htmlspecialchars($dayLabel, ENT_QUOTES, 'UTF-8') ?>"
                                        data-time="<?= htmlspecialchars($timeLabel, ENT_QUOTES, 'UTF-8') ?>"
                                        data-min="<?= $durationMin ?>"
                                        data-venue="<?= htmlspecialchars($venue, ENT_QUOTES, 'UTF-8') ?>"
                                        data-format="<?= htmlspecialchars($format, ENT_QUOTES, 'UTF-8') ?>">
                                        <td><b><?= htmlspecialchars($dateLabel, ENT_QUOTES, 'UTF-8') ?></b></td>
                                        <td><?= htmlspecialchars($dayLabel, ENT_QUOTES, 'UTF-8') ?></td>
                                        <td><?= htmlspecialchars($timeLabel, ENT_QUOTES, 'UTF-8') ?></td>
                                        <td><?= $durationMin > 0 ? $durationMin . ' minutes' : '-' ?></td>
                                        <td><?= htmlspecialchars($venue, ENT_QUOTES, 'UTF-8') ?></td>
                                        <td><span class="tag <?= $tagClass ?>"><?= htmlspecialchars($status, ENT_QUOTES, 'UTF-8') ?></span></td>
                                        <td><button type="button" class="btn ghost pickrow">Select</button></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="7">No available sessions found.</td>
                                </tr>
                            <?php endif; ?>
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
    <script>
        (() => {
            const slotsByDay = <?= json_encode($slotsByDay ?? [], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
            const weekBoxes = Array.from(document.querySelectorAll('.week > div'));
            const tableRows = Array.from(document.querySelectorAll('table tbody tr[data-subject-id]'));

            const dateSelect = document.querySelector('select[data-f="date"]');
            const daySelect = document.querySelector('select[data-f="day"]');
            const formatSelect = document.querySelector('select[data-f="format"]');

            function getSelectedSubjectId() {
                const checked = document.querySelector('input[name="subject"]:checked');
                if (!checked) return 0;
                return parseInt(checked.dataset.subjectId || '0', 10) || 0;
            }

            function getFilterValues() {
                const dateVal = (dateSelect && !dateSelect.value.toLowerCase().startsWith('all ')) ? dateSelect.value.trim() : '';
                const dayVal = (daySelect && !daySelect.value.toLowerCase().startsWith('all ')) ? daySelect.value.trim() : '';
                const formatVal = (formatSelect && !formatSelect.value.toLowerCase().startsWith('all ')) ? formatSelect.value.trim() : '';
                return {
                    dateVal,
                    dayVal,
                    formatVal
                };
            }

            function updateWeeklyPreview(subjectId) {
                weekBoxes.forEach((box) => {
                    const smalls = box.querySelectorAll('small');
                    const dayLabel = (smalls[0] ? smalls[0].textContent : '').trim();
                    const timeEl = box.querySelector('b');
                    const statusEl = smalls[1];
                    if (!dayLabel || !timeEl || !statusEl) return;

                    const dayEntries = (slotsByDay[dayLabel] || []).filter((entry) => {
                        return !subjectId || parseInt(entry.subject_id || 0, 10) === subjectId;
                    });

                    const avail = dayEntries.filter((e) => String(e.status || '').toLowerCase() === 'available');
                    if (avail.length > 0) {
                        box.classList.remove('off');
                        timeEl.textContent = avail.length > 1 ?
                            `${avail[0].time_range} (+${avail.length - 1})` :
                            avail[0].time_range;
                        statusEl.textContent = 'Available';
                    } else {
                        box.classList.add('off');
                        timeEl.textContent = 'Not available';
                        statusEl.textContent = 'Unavailable';
                    }
                });
            }

            function filterTable() {
                const subjectId = getSelectedSubjectId();
                const {
                    dateVal,
                    dayVal,
                    formatVal
                } = getFilterValues();

                tableRows.forEach((row) => {
                    const rowSubId = parseInt(row.dataset.subjectId || '0', 10) || 0;
                    const rowDate = (row.dataset.date || '').trim();
                    const rowDay = (row.dataset.day || '').trim();
                    const rowFormat = (row.dataset.format || '').trim();

                    const matchSubject = !subjectId || rowSubId === subjectId;
                    const matchDate = !dateVal || rowDate === dateVal;
                    const matchDay = !dayVal || rowDay.toLowerCase() === dayVal.toLowerCase();
                    const matchFormat = !formatVal || rowFormat.toLowerCase() === formatVal.toLowerCase();

                    row.style.display = (matchSubject && matchDate && matchDay && matchFormat) ? '' : 'none';
                });
            }

            function applyFilters() {
                const subjectId = getSelectedSubjectId();
                updateWeeklyPreview(subjectId);
                filterTable();
            }

            document.addEventListener('change', (e) => {
                if (
                    e.target.matches('input[name="subject"]') ||
                    e.target.matches('select[data-f="date"]') ||
                    e.target.matches('select[data-f="day"]') ||
                    e.target.matches('select[data-f="format"]')
                ) {
                    applyFilters();
                }
            });

            applyFilters();
        })();
    </script>
</body>

</html>