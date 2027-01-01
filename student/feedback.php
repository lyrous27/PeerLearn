<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../config/db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit();
}

$studentUserId = (int) $_SESSION['user_id'];
$flashSuccess = '';
$flashError = '';

// 1. Handle feedback submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $bookingId = (int) ($_POST['booking_id'] ?? $_POST['session'] ?? 0);
    $rating = (int) ($_POST['rating'] ?? 0);
    $teaching = (int) ($_POST['teaching'] ?? 0);
    $materials = (int) ($_POST['materials'] ?? 0);
    $comment = trim((string) ($_POST['comment'] ?? ''));

    if ($bookingId <= 0 || $rating < 1 || $rating > 5) {
        $flashError = 'Please select a completed session and an overall rating (1–5).';
    } else {
        // Optional: append teaching/materials scores if you only have `comments` in feedback_report
        $metaParts = [];
        if ($teaching >= 1 && $teaching <= 5) {
            $metaParts[] = "Teaching: {$teaching}/5";
        }
        if ($materials >= 1 && $materials <= 5) {
            $metaParts[] = "Materials: {$materials}/5";
        }
        $storedComment = $comment;
        if (!empty($metaParts)) {
            $prefix = '[' . implode(' | ', $metaParts) . ']';
            $storedComment = $storedComment !== '' ? "{$prefix} {$storedComment}" : $prefix;
        }

        if (isset($conn) && $conn instanceof mysqli) {
            try {
                $stmt = $conn->prepare(
                    'INSERT INTO feedback_report (booking_id, rating, comments, timestamps) VALUES (?, ?, ?, NOW())'
                );
                $stmt->bind_param('iis', $bookingId, $rating, $storedComment);
                $stmt->execute();
                $stmt->close();
                header('Location: feedback.php?submitted=1');
                exit;
            } catch (mysqli_sql_exception $e) {
                $flashError = 'Could not save feedback: ' . $e->getMessage();
            }
        }
    }
}

if (isset($_GET['submitted'])) {
    $flashSuccess = 'Feedback submitted and saved.';
}

// 2. Load completed sessions for the dropdown (adjust table/column names if your bookings table differs)
$completedSessions = [];
$previousFeedback = [];
$headerTutorName = 'Tutor';

if (isset($conn) && $conn instanceof mysqli) {
    $sessionOptions = [];
    try {
        $sqlAtt = "
            SELECT
                ba.booking_id AS option_id,
                ba.booking_id,
                s.subject_id,
                s.subject_code,
                s.subject_name,
                COALESCE(up.full_name, 'Tutor') AS tutor_name
            FROM booking_attendance ba
            LEFT JOIN subject_timeslots st ON st.slot_id = ba.slot_id
            LEFT JOIN subject s ON s.subject_id = COALESCE(ba.subject_id, st.subject_id)
            LEFT JOIN tutor t ON t.tutor_id = COALESCE(ba.tutor_id, st.tutor_id)
            LEFT JOIN user_profiles up ON up.user_id = COALESCE(t.user_id, ba.tutor_id, st.tutor_id)
            WHERE ba.student_id = ?
            ORDER BY ba.booking_id DESC
        ";
        if ($stmt = $conn->prepare($sqlAtt)) {
            $stmt->bind_param('i', $studentUserId);
            if ($stmt->execute()) {
                $res = $stmt->get_result();
                while ($row = $res->fetch_assoc()) {
                    $sessionOptions[] = $row;
                }
            }
            $stmt->close();
        }
    } catch (mysqli_sql_exception $e) {
        // Fallback to student_subjects below if booking_attendance columns differ
    }
    if (empty($sessionOptions)) {
        try {
            $sqlSubj = "
                SELECT
                    ss.subject_id AS option_id,
                    0 AS booking_id,
                    s.subject_id,
                    s.subject_code,
                    s.subject_name,
                    COALESCE(up.full_name, 'Tutor') AS tutor_name
                FROM student_subjects ss
                INNER JOIN subject s ON s.subject_id = ss.subject_id
                LEFT JOIN tutor_subjects ts ON ts.subject_id = s.subject_id
                LEFT JOIN tutor t ON t.tutor_id = ts.tutor_id
                LEFT JOIN user_profiles up ON up.user_id = t.user_id
                WHERE ss.user_id = ?
                ORDER BY s.subject_name ASC
            ";
            if ($stmt = $conn->prepare($sqlSubj)) {
                $stmt->bind_param('i', $studentUserId);
                if ($stmt->execute()) {
                    $res = $stmt->get_result();
                    while ($row = $res->fetch_assoc()) {
                        $sessionOptions[] = $row;
                    }
                }
                $stmt->close();
            }
        } catch (mysqli_sql_exception $e) {
            // Keep page loading if student_subjects column name differs
        }
    }
    $completedSessions = $sessionOptions;

    try {
        $sqlPrev = "
    SELECT
        fr.feedback_id,
        fr.booking_id,
        fr.rating,
        fr.comments,
        fr.timestamps,
        COALESCE(DATE(ba.checked_in_at), DATE(ba.checked_out_at)) AS booking_date,
        s.subject_code,
        s.subject_name,
        COALESCE(up.full_name, 'Tutor') AS tutor_name
    FROM feedback_report fr
    LEFT JOIN booking_attendance ba ON ba.booking_id = fr.booking_id
    LEFT JOIN subject_timeslots st ON st.slot_id = ba.slot_id
    LEFT JOIN subject s ON s.subject_id = st.subject_id
    LEFT JOIN tutor t ON t.tutor_id = st.tutor_id
    LEFT JOIN user_profiles up ON up.user_id = t.user_id
    WHERE ba.student_id = ?
    ORDER BY COALESCE(ba.checked_in_at, ba.checked_out_at, fr.timestamps) DESC, fr.feedback_id DESC
";
        if ($stmt = $conn->prepare($sqlPrev)) {
            $stmt->bind_param('i', $studentUserId);
            if ($stmt->execute()) {
                $res = $stmt->get_result();
                while ($row = $res->fetch_assoc()) {
                    $previousFeedback[] = $row;
                }
            }
            $stmt->close();
        }
    } catch (mysqli_sql_exception $e) {
        $flashError = 'History query error: ' . $e->getMessage();
        // Fallback if bookings join fails: read feedback_report directly
        $res = $conn->query('SELECT feedback_id, booking_id, rating, comments, timestamps FROM feedback_report ORDER BY feedback_id DESC');
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $previousFeedback[] = $row;
            }
        }
    }
}

if (!empty($completedSessions[0]['tutor_name'])) {
    $headerTutorName = (string) $completedSessions[0]['tutor_name'];
}

$feedbackError = '';
$feedbackSuccess = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $bookingId = (int) ($_POST['booking_id'] ?? $_POST['session'] ?? 0);
    $rating = (float) ($_POST['rating'] ?? 0);
    $teaching = (int) ($_POST['teaching'] ?? 0);
    $materials = (int) ($_POST['materials'] ?? 0);
    $comments = trim((string) ($_POST['comments'] ?? ''));

    try {
        // Adjust column names to match feedback_report Structure in phpMyAdmin
        $sqlIns = "
            INSERT INTO feedback_report
                (booking_id, rating, comments, timestamps)
            VALUES
                (?, ?, ?, NOW())
        ";
        $stmt = $conn->prepare($sqlIns);
        $stmt->bind_param('ids', $bookingId, $rating, $comments);
        if (!$stmt->execute()) {
            $feedbackError = 'Insert failed: ' . $stmt->error;
        } else {
            $feedbackSuccess = 'Feedback submitted and saved.';
        }
        $stmt->close();
    } catch (mysqli_sql_exception $e) {
        $feedbackError = 'DB error: ' . $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PeerLearn | Feedback</title>
    <link
        href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;700&family=Manrope:wght@700;800&display=swap"
        rel="stylesheet">

    <link rel="stylesheet"
        href="../assets/css/student.css?v=<?= (int) (is_file(__DIR__ . '/../assets/css/student.css') ? filemtime(__DIR__ . '/../assets/css/student.css') : 0) ?>">
<link rel="stylesheet" href="../assets/css/dark-mode.css">

    <style>
        .fb-modal-backdrop {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(15, 23, 42, 0.55);
            z-index: 9999;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }

        .fb-modal-backdrop.open {
            display: flex;
        }

        .fb-modal {
            width: 100%;
            max-width: 640px;
            background: #fff;
            border-radius: 14px;
            padding: 24px 28px;
            box-shadow: 0 20px 50px rgba(15, 23, 42, 0.25);
        }

        .fb-modal-head {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 16px;
            margin-bottom: 18px;
        }

        .fb-eyebrow {
            display: block;
            font-size: 11px;
            letter-spacing: 0.08em;
            color: #64748b;
            font-weight: 700;
        }

        .fb-modal-head h3 {
            margin: 4px 0 2px;
            font-size: 22px;
        }

        .fb-tutor {
            margin: 0;
            color: #64748b;
            font-size: 14px;
        }

        .fb-close {
            border: 0;
            background: transparent;
            font-size: 26px;
            line-height: 1;
            cursor: pointer;
            color: #64748b;
        }

        .fb-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 12px;
            margin-bottom: 12px;
        }

        .fb-box {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            padding: 12px 14px;
        }

        .fb-box small {
            display: block;
            font-size: 11px;
            color: #64748b;
            margin-bottom: 4px;
        }

        .fb-box strong {
            font-size: 15px;
            color: #0f172a;
        }

        .fb-full {
            margin-bottom: 16px;
        }

        .fb-comments h4 {
            margin: 0 0 6px;
            font-size: 14px;
            color: #334155;
        }

        .fb-comments p {
            margin: 0;
            color: #475569;
            font-size: 14px;
        }
    </style>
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
            <a href="schedule.php"><i>◷</i>Available Schedule</a>
            <a href="bookings.php"><i>▤</i>My Bookings</a>
            <a href="payment.php"><i>▯</i>My Payment</a>
            <a href="attendance.php"><i>▯</i>Attendance &amp; Learning Materials</a>
            <a href="feedback.php" class="active"><i>✎</i>Feedback</a>
            <a href="profile.php"><i>☺</i>My Profile</a>
        </nav>

          <button type="button" class="help-box dark-mode-toggle" id="darkModeToggle" aria-label="Toggle dark mode">
  <span class="dark-mode-icon" id="darkModeIcon">🌙</span>
  <span class="dark-mode-text">
    <span class="dark-mode-title" id="darkModeTitle">Dark Mode</span>
    <span class="dark-mode-sub" id="darkModeSub">Switch to dark theme</span>
  </span>
  <span class="dark-mode-switch">
    <span class="dark-mode-knob"></span>
  </span>
</button>



        <a class="logout" href="../login.php">⇥ Log out</a>
    </aside>

    <div class="wrap">
        <?php require_once __DIR__ . '/../includes/student_header.php'; ?>

        <main>
            <div class="title">
                <div>
                    <small class="eyebrow">STUDENT FEEDBACK</small>
                    <h1>Feedback</h1>
                    <p>Share your experience and help improve future tutoring sessions.</p>
                </div>

                <span class="chip">Tutor: <?= htmlspecialchars($headerTutorName, ENT_QUOTES, 'UTF-8') ?></span>
            </div>

            <section class="card">
                <?php if (!empty($feedbackError)): ?>
                    <div class="notice warn"><?= htmlspecialchars($feedbackError, ENT_QUOTES, 'UTF-8') ?></div>
                <?php elseif (!empty($feedbackSuccess)): ?>
                    <div class="notice blue"><?= htmlspecialchars($feedbackSuccess, ENT_QUOTES, 'UTF-8') ?></div>
                <?php endif; ?>
                <div class="card-h">
                    <div>
                        <small class="eyebrow">VERIFIED ATTENDED SESSIONS</small>
                        <h2>Submit Your Feedback</h2>
                    </div>

                    <span class="tag blue">Academic quality review</span>
                </div>

                <form id="fb" method="post">
                    <label>
                        Select Completed Session
                        <select name="session" id="sessionSelect" required>
                            <?php if (!empty($completedSessions)): ?>
                                <?php foreach ($completedSessions as $sess): ?>
                                    <?php
                                    $optVal = (int) (($sess['booking_id'] ?? 0) ?: ($sess['subject_id'] ?? 0));
                                    $label = trim(($sess['subject_name'] ?? 'Session') . ' - ' . ($sess['subject_code'] ?? ''));
                                    $tutor = htmlspecialchars((string) ($sess['tutor_name'] ?? 'Tutor'), ENT_QUOTES, 'UTF-8');
                                    ?>
                                    <option value="<?= $optVal ?>" data-tutor="<?= $tutor ?>">
                                        <?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <option value="">No completed sessions found</option>
                            <?php endif; ?>
                        </select>
                    </label>

                    <div class="box">
                        Tutor: <b id="tutorNameLabel"><?= htmlspecialchars($headerTutorName, ENT_QUOTES, 'UTF-8') ?></b>
                    </div>

                    <fieldset>
                        <legend>
                            1. Overall Rating
                            <b class="right" id="score">4.0 / 5.0</b>
                        </legend>

                        <small>How would you rate your overall tutoring experience?</small>

                        <div class="stars">
                            <button type="button" data-v="1" class="on" aria-label="1 stars">★</button>
                            <button type="button" data-v="2" class="on" aria-label="2 stars">★</button>
                            <button type="button" data-v="3" class="on" aria-label="3 stars">★</button>
                            <button type="button" data-v="4" class="on" aria-label="4 stars">★</button>
                            <button type="button" data-v="5" class="" aria-label="5 stars">★</button>

                            <input type="hidden" name="rating" id="rating" value="4">
                        </div>
                    </fieldset>

                    <fieldset>
                        <legend>2. Teaching Effectiveness</legend>

                        <small>How clearly did the tutor explain and guide the session?</small>

                        <div class="scale">
                            <label>
                                <input type="radio" name="teaching" value="1">
                                <span>1 · Needs Improvement</span>
                            </label>

                            <label>
                                <input type="radio" name="teaching" value="2">
                                <span>2 · Developing</span>
                            </label>

                            <label>
                                <input type="radio" name="teaching" value="3">
                                <span>3 · Satisfactory</span>
                            </label>

                            <label>
                                <input type="radio" name="teaching" value="4" checked>
                                <span>4 · Very Good</span>
                            </label>

                            <label>
                                <input type="radio" name="teaching" value="5">
                                <span>5 · Exceptional</span>
                            </label>
                        </div>
                    </fieldset>

                    <fieldset>
                        <legend>3. Session Materials &amp; Preparation</legend>

                        <small>How prepared and useful were the materials?</small>

                        <div class="scale">
                            <label>
                                <input type="radio" name="materials" value="1">
                                <span>1 · Insufficient</span>
                            </label>

                            <label>
                                <input type="radio" name="materials" value="2">
                                <span>2 · Basic</span>
                            </label>

                            <label>
                                <input type="radio" name="materials" value="3">
                                <span>3 · Adequate</span>
                            </label>

                            <label>
                                <input type="radio" name="materials" value="4" checked>
                                <span>4 · Very Thorough</span>
                            </label>

                            <label>
                                <input type="radio" name="materials" value="5">
                                <span>5 · Exceptional</span>
                            </label>
                        </div>
                    </fieldset>

                    <label>
                        Comments / Suggestions
                        <small class="right">
                            <span id="chars">0</span>/500 characters
                        </small>

                        <textarea id="comment" name="comment" maxlength="500"
                            placeholder="Share what worked well or suggest improvements..."></textarea>
                    </label>

                    <div class="notice blue">
                        <b>Academic Peer Tutor Accreditation Notice</b><br>
                        Feedback contributes to tutor quality monitoring and development.
                    </div>

                    <div class="actions">
                        <button type="reset" class="btn ghost">Clear Form</button>
                        <button type="submit" class="btn">Submit Feedback</button>
                    </div>
                </form>
            </section>

            <section class="card">
                <div class="card-h">
                    <div>
                        <small class="eyebrow">SUBMITTED REVIEWS</small>
                        <h2>My Previous Feedback</h2>
                    </div>
                </div>

                <div class="scroll">
                    <table id="">
                        <thead>
                            <tr>
                                <th>Subject</th>
                                <th>Session date</th>
                                <th>Overall rating</th>
                                <th>Feedback date</th>
                                <th></th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php if (!empty($previousFeedback)): ?>
                                <?php foreach ($previousFeedback as $fb): ?>
                                    <?php
                                    $subjLabel = trim(($fb['subject_code'] ?? '') . ' · ' . ($fb['subject_name'] ?? 'Session'), ' ·');
                                    $rawDate = $fb['booking_date'] ?? $fb['checked_in_at'] ?? $fb['checked_out_at'] ?? '';
                                    $sessDate = !empty($rawDate) ? date('d M Y', strtotime((string) $rawDate)) : '-';
                                    $fbDate = !empty($fb['timestamps']) ? date('d M Y', strtotime((string) $fb['timestamps'])) : '-';
                                    $ratingVal = number_format((float) ($fb['rating'] ?? 0), 1);
                                    $detailMsg = ($subjLabel ?: 'Session') . ' (' . ($fb['tutor_name'] ?? 'Tutor') . ') — ★ ' . $ratingVal . ' / 5.0: ' . (string) ($fb['comments'] ?? '');
                                    ?>
                                    <tr>
                                        <td><b><?= htmlspecialchars($subjLabel ?: 'Session', ENT_QUOTES, 'UTF-8') ?></b></td>
                                        <td><?= htmlspecialchars($sessDate, ENT_QUOTES, 'UTF-8') ?></td>
                                        <td>★ <?= htmlspecialchars($ratingVal, ENT_QUOTES, 'UTF-8') ?> / 5.0</td>
                                        <td><?= htmlspecialchars($fbDate, ENT_QUOTES, 'UTF-8') ?></td>
                                        <td>
                                            <?php
                                            $teachingNum = (int) ($fb['teaching'] ?? 0);
                                            $materialsNum = (int) ($fb['materials'] ?? 0);
                                            if ((!$teachingNum || !$materialsNum) && preg_match('/Teaching:\s*(\d)\/5\s*\|\s*Materials:\s*(\d)\/5/', (string) ($fb['comments'] ?? ''), $m)) {
                                                $teachingNum = $teachingNum ?: (int) $m[1];
                                                $materialsNum = $materialsNum ?: (int) $m[2];
                                            }
                                            $cleanComment = preg_replace('/^\[Teaching:\s*\d\/5\s*\|\s*Materials:\s*\d\/5\]\s*/', '', (string) ($fb['comments'] ?? ''));
                                            ?>
                                            <button type="button" class="btn ghost view-fb-btn"
                                                data-subject="<?= htmlspecialchars($subjLabel ?: 'Session', ENT_QUOTES, 'UTF-8') ?>"
                                                data-tutor="<?= htmlspecialchars((string) ($fb['tutor_name'] ?? 'Tutor'), ENT_QUOTES, 'UTF-8') ?>"
                                                data-session-date="<?= htmlspecialchars($sessDate, ENT_QUOTES, 'UTF-8') ?>"
                                                data-feedback-date="<?= htmlspecialchars($fbDate, ENT_QUOTES, 'UTF-8') ?>"
                                                data-rating="<?= htmlspecialchars(number_format((float) ($fb['rating'] ?? 0), 1), ENT_QUOTES, 'UTF-8') ?>"
                                                data-teaching="<?= $teachingNum ?>" data-materials="<?= $materialsNum ?>"
                                                data-comments="<?= htmlspecialchars($cleanComment, ENT_QUOTES, 'UTF-8') ?>">View
                                                Details</button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="5">No feedback submitted yet.</td>
                                </tr>
                            <?php endif; ?>

                            <div id="feedbackModal" class="fb-modal-backdrop" aria-hidden="true">
                                <div class="fb-modal" role="dialog" aria-modal="true" aria-labelledby="fbModalTitle">
                                    <div class="fb-modal-head">
                                        <div>
                                            <small class="fb-eyebrow">SUBMITTED FEEDBACK</small>
                                            <h3 id="fbModalTitle"></h3>
                                            <p id="fbModalTutor" class="fb-tutor"></p>
                                        </div>
                                        <button type="button" id="fbModalClose" class="fb-close"
                                            aria-label="Close">×</button>
                                    </div>

                                    <div class="fb-grid">
                                        <div class="fb-box">
                                            <small>SESSION DATE</small>
                                            <strong id="fbSessionDate">-</strong>
                                        </div>
                                        <div class="fb-box">
                                            <small>FEEDBACK DATE</small>
                                            <strong id="fbFeedbackDate">-</strong>
                                        </div>
                                        <div class="fb-box">
                                            <small>OVERALL RATING</small>
                                            <strong id="fbOverallRating">-</strong>
                                        </div>
                                        <div class="fb-box">
                                            <small>TEACHING EFFECTIVENESS</small>
                                            <strong id="fbTeaching">-</strong>
                                        </div>
                                    </div>

                                    <div class="fb-box fb-full">
                                        <small>MATERIALS & PREPARATION</small>
                                        <strong id="fbMaterials">-</strong>
                                    </div>

                                    <div class="fb-comments">
                                        <h4>Comments / Suggestions</h4>
                                        <p id="fbComments">-</p>
                                    </div>
                                </div>
                            </div>
                        </tbody>
                    </table>
                </div>
            </section>

            <footer>
                &copy; 2026 PeerLearn · Universiti Malaysia Pahang Al-Sultan Abdullah (UMPSA)
            </footer>
        </main>
    </div>

    <div class="toast" role="status"></div>

    <script src="../assets/js/student.js"></script>

    <script>
        (() => {
            const sessionSelect = document.getElementById('sessionSelect');
            const tutorLabel = document.getElementById('tutorNameLabel');
            const ratingInput = document.getElementById('rating');
            const scoreEl = document.getElementById('score');
            const starBtns = Array.from(document.querySelectorAll('.stars button[data-v]'));
            const commentEl = document.getElementById('comment');
            const charsEl = document.getElementById('chars');

            function syncTutor() {
                const opt = sessionSelect?.selectedOptions?.[0];
                if (tutorLabel && opt?.dataset?.tutor) {
                    tutorLabel.textContent = opt.dataset.tutor;
                }
            }

            starBtns.forEach((btn) => {
                btn.addEventListener('click', () => {
                    const val = Number(btn.dataset.v || 0);
                    if (ratingInput) ratingInput.value = String(val);
                    if (scoreEl) scoreEl.textContent = `${val.toFixed(1)} / 5.0`;
                    starBtns.forEach((b) => b.classList.toggle('on', Number(b.dataset.v) <= val));
                });
            });

            commentEl?.addEventListener('input', () => {
                if (charsEl) charsEl.textContent = String(commentEl.value.length);
            });

            sessionSelect?.addEventListener('change', syncTutor);
            syncTutor();

            document.addEventListener('click', (e) => {
                const btn = e.target.closest('.view-fb-btn');
                if (!btn) return;

                const modal = document.getElementById('feedbackModal');
                if (!modal) return;

                const ratingLabels = {
                    1: 'Needs Improvement',
                    2: 'Developing',
                    3: 'Satisfactory',
                    4: 'Very Good',
                    5: 'Exceptional'
                };

                const tVal = parseInt(btn.dataset.teaching || '0', 10);
                const mVal = parseInt(btn.dataset.materials || '0', 10);

                document.getElementById('fbModalTitle').textContent = btn.dataset.subject || 'Session';
                document.getElementById('fbModalTutor').textContent = 'Tutor: ' + (btn.dataset.tutor || 'Tutor');
                document.getElementById('fbSessionDate').textContent = btn.dataset.sessionDate || '-';
                document.getElementById('fbFeedbackDate').textContent = btn.dataset.feedbackDate || '-';
                document.getElementById('fbOverallRating').textContent = (btn.dataset.rating || '0.0') + ' / 5.0';
                document.getElementById('fbTeaching').textContent = ratingLabels[tVal] || (tVal ? tVal + ' / 5' : '-');
                document.getElementById('fbMaterials').textContent = ratingLabels[mVal] || (mVal ? mVal + ' / 5' : '-');
                document.getElementById('fbComments').textContent = btn.dataset.comments || 'No comments provided.';

                modal.classList.add('open');
                modal.setAttribute('aria-hidden', 'false');
            });

            const fbModal = document.getElementById('feedbackModal');
            const closeFbModal = () => {
                if (!fbModal) return;
                fbModal.classList.remove('open');
                fbModal.setAttribute('aria-hidden', 'true');
            };
            document.getElementById('fbModalClose')?.addEventListener('click', closeFbModal);
            fbModal?.addEventListener('click', (e) => {
                if (e.target === fbModal) closeFbModal();
            });
            document.addEventListener('keydown', (e) => {
                if (e.key === 'Escape') closeFbModal();
            });
        })();
    </script>
</body>
<script src="../assets/js/darkmode.js"></script>

</html>