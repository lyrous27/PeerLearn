<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/slot_functions.php';
require_once __DIR__ . '/../includes/avatar_helper.php';

$tutorId = require_tutor();

$message = '';
$isError = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_profile') {
    $fullName = trim((string) ($_POST['full_name'] ?? ''));
    $faculty = trim((string) ($_POST['faculty'] ?? ''));
    $programme = trim((string) ($_POST['programme'] ?? ''));
    $phone = trim((string) ($_POST['phone'] ?? ''));

    if ($fullName === '') {
        $message = 'Full name is required.';
        $isError = true;
    } else {
        $stmtUpd = mysqli_prepare(
            $conn,
            "UPDATE user_profiles
             SET full_name = ?, faculty = ?, programme = ?, phone = ?
             WHERE user_id = ?"
        );

        if ($stmtUpd) {
            mysqli_stmt_bind_param($stmtUpd, 'ssssi', $fullName, $faculty, $programme, $phone, $tutorId);
            if (!mysqli_stmt_execute($stmtUpd)) {
                $message = 'Failed to update profile: ' . mysqli_stmt_error($stmtUpd);
                $isError = true;
            }
            mysqli_stmt_close($stmtUpd);
        } else {
            $message = 'Database error: ' . mysqli_error($conn);
            $isError = true;
        }

        // Kemas kini juga jadual tutor jika rekod wujud untuk user_id ini
        if (!$isError) {
            $stmtTutorUpd = mysqli_prepare(
                $conn,
                "UPDATE tutor
                 SET full_name = ?, phone = ?
                 WHERE user_id = ?"
            );
            if ($stmtTutorUpd) {
                mysqli_stmt_bind_param($stmtTutorUpd, 'ssi', $fullName, $phone, $tutorId);
                if (!mysqli_stmt_execute($stmtTutorUpd)) {
                    $message = 'Failed to update tutor table: ' . mysqli_stmt_error($stmtTutorUpd);
                    $isError = true;
                }
                mysqli_stmt_close($stmtTutorUpd);
            }
        }
    }

    if (!$isError && isset($_FILES['photo']) && ($_FILES['photo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        $uploadResult = peerlearn_save_tutor_avatar($tutorId, $_FILES['photo'], '../uploads/avatars/');
        if ($uploadResult['ok']) {
            $message = ($message !== '' ? $message . ' ' : '') . 'Photo uploaded successfully.';
        } else {
            $message = 'Photo upload failed: ' . $uploadResult['error'];
            $isError = true;
        }
    } elseif (!$isError && $message === '') {
        $message = 'Tutor profile updated successfully.';
    }
}

$profile = getMyProfile($conn, $tutorId) ?? [];
$stmtFull = mysqli_prepare(
    $conn,
    "SELECT up.user_id, up.role, up.contact_info, up.full_name, up.matric_no,
            up.faculty, up.programme, up.semester, up.phone,
            t.tutor_id, t.tutor_code, t.specialization
     FROM user_profiles up
     LEFT JOIN tutor t ON t.user_id = up.user_id
     WHERE up.user_id = ?
     LIMIT 1"
);
if ($stmtFull) {
    mysqli_stmt_bind_param($stmtFull, 'i', $tutorId);
    mysqli_stmt_execute($stmtFull);
    $fullRow = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtFull));
    if ($fullRow) {
        $profile = array_merge($profile, $fullRow);
    }
    mysqli_stmt_close($stmtFull);
}

$tutorName = (string) ($profile['full_name'] ?? ($profile['contact_info'] ?? 'Tutor'));
$tutorMatric = (string) ($profile['tutor_code'] ?? ($profile['matric_no'] ?? ('ID #' . $tutorId)));
$facultyVal = (string) ($profile['faculty'] ?? '');
$programmeVal = (string) ($profile['programme'] ?? '');
$phoneVal = (string) ($profile['phone'] ?? '');

$nameParts = preg_split('/\s+/', trim($tutorName)) ?: ['TU'];
$initials = strtoupper(
    substr($nameParts[0], 0, 1) .
    (count($nameParts) > 1 ? substr($nameParts[count($nameParts) - 1], 0, 1) : '')
);

$avatarUrl = peerlearn_get_avatar_url($tutorId, '../uploads/avatars/');
$subjectsList = getSubjects($conn);
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PeerLearn | Manage Tutor Profile</title>
    <link
        href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;700&family=Manrope:wght@700;800&display=swap"
        rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/student.css">
    <link rel="stylesheet" href="../assets/css/tutor-profile.css">
    <style>
        .sec1-edit-btn {
            background: #ffffff;
            color: #0f172a;
            border: 1px solid #dbe4f0;
            border-radius: 10px;
            padding: 8px 18px;
            font-family: inherit;
            font-size: 13px;
            font-weight: 700;
            line-height: 1.2;
            cursor: pointer;
            box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
            transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease;
        }

        .sec1-edit-btn:hover {
            background: #f8fafc;
            border-color: #cbd5e1;
        }

        .sec1-edit-btn[aria-pressed="true"] {
            background: #f8fafc;
            border-color: #93c5fd;
            color: #1d4ed8;
        }

        [data-edit]:not([readonly]) {
            background-color: #ffffff;
            border-color: #3b82f6;
            box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.12);
        }
    </style>
</head>

<body>
    <aside class="side">
        <div class="brand">
            <img src="../assets/images/logo.jpeg" alt="PeerLearn">
        </div>

        <small>TUTOR NAVIGATION</small>

        <nav>
            <a href="dashboard.php"><i>📊</i>Dashboard</a>
            <a href="profile.php" class="active"><i>😄</i>Manage Tutor Profile</a>
            <a href="schedule.php"><i>🕑</i>Manage Schedule</a>
            <a href="bookings.php"><i>📑</i>Manage Bookings</a>
            <a href="attendance.php"><i>✔️</i>Attendance Management</a>
            <a href="materials.php"><i>📄</i>Learning Materials</a>
        </nav>

        <div class="help-box">
            <b>Need help?</b><br>
            Visit student support
        </div>

        <a class="logout" href="../logout.php">⇥ Log out</a>
    </aside>

    <div class="wrap">
        <header class="top">
            <button class="menu" type="button" aria-label="Menu">☰</button>

            <input type="search" id="tutorSearch" placeholder="Search students, bookings, or tutoring sessions...">

            <div class="top-right-tools">
                <button type="button" class="notif-bell" id="notifBell" aria-label="Notifications">
                    🔔
                    <span class="notif-count">3</span>
                </button>

                <div class="me">
                    <?php if ($avatarUrl !== null): ?>
                        <img class="av" src="<?= htmlspecialchars($avatarUrl) ?>" alt="<?= htmlspecialchars($tutorName) ?>"
                            style="object-fit:cover;">
                    <?php else: ?>
                        <span class="av">
                            <?= htmlspecialchars($initials) ?>
                        </span>
                    <?php endif; ?>
                    <div>
                        <b>
                            <?= htmlspecialchars($tutorName) ?>
                        </b><br>
                        <small>ID:
                            <?= htmlspecialchars($tutorMatric) ?> · Peer Tutor Active
                        </small>
                    </div>
                </div>
            </div>
        </header>

        <main class="prof-page">
            <div class="prof-top-head">
                <div>
                    <small class="eyebrow">TUTOR ACCOUNT MANAGEMENT</small>
                    <h1>Manage Tutor Profile</h1>
                    <p>Update and configure your public profile, subject offerings, tutoring rates, and teaching
                        gallery.</p>
                </div>

                <span class="prof-active-pill">
                    <span class="prof-active-dot"></span>
                    Peer Tutor Active
                </span>
            </div>

            <?php if ($message !== ''): ?>
                <div class="card"
                    style="padding:12px 16px;margin-bottom:14px;border-left:4px solid <?= $isError ? '#dc2626' : '#16a34a' ?>;">
                    <?= htmlspecialchars($message) ?>
                </div>
            <?php endif; ?>

            <form id="profileForm" method="post" enctype="multipart/form-data" class="prof-page">
                <input type="hidden" name="action" value="save_profile">

                <!-- SECTION 1 -->
                <section class="card" id="section1Card">
                    <div class="sec-hdr">
                        <div class="sec-hdr-left">
                            <span class="sec-box-ico">☺</span>
                            <div>
                                <small class="eyebrow">SECTION 1</small>
                                <h2>Profile Information</h2>
                            </div>
                        </div>

                        <button type="button" class="sec1-edit-btn" id="edit" aria-pressed="false">Edit Profile</button>
                    </div>

                    <div class="sec1-layout">
                        <div class="left-avatar-col">
                            <div class="big-avatar-frame" id="bigAvatarFrame">
                                <?php if ($avatarUrl !== null): ?>
                                    <img src="<?= htmlspecialchars($avatarUrl) ?>" alt="<?= htmlspecialchars($tutorName) ?>"
                                        style="width:100%;height:100%;object-fit:cover;border-radius:inherit;">
                                <?php else: ?>
                                    <div class="big-avatar-glyph">
                                        <?= htmlspecialchars($initials) ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                            <label class="btn-upload-photo" for="photoIn">↑ Upload Photo</label>
                            <input type="file" id="photoIn" name="photo"
                                accept="image/png,image/jpeg,image/jpg,.png,.jpg,.jpeg" hidden>
                            <div class="photo-hint-txt">PNG or JPG · Maximum 5 MB</div>
                            <span class="tutor-id-tag">ID:
                                <?= htmlspecialchars($tutorMatric) ?>
                            </span>
                        </div>

                        <div class="right-fields-col">
                            <div class="two-col-row">
                                <label class="field-lbl">
                                    Full Name
                                    <input type="text" name="full_name" value="<?= htmlspecialchars($tutorName) ?>"
                                        readonly data-edit required>
                                </label>
                                <label class="field-lbl">
                                    Faculty
                                    <input type="text" name="faculty" value="<?= htmlspecialchars($facultyVal) ?>"
                                        readonly data-edit>
                                </label>
                            </div>

                            <div class="two-col-row">
                                <label class="field-lbl">
                                    Course / Programme
                                    <input type="text" name="programme" value="<?= htmlspecialchars($programmeVal) ?>"
                                        readonly data-edit>
                                </label>
                                <label class="field-lbl">
                                    Phone Number
                                    <input type="text" name="phone" value="<?= htmlspecialchars($phoneVal) ?>" readonly
                                        data-edit>
                                </label>
                            </div>

                            <label class="field-lbl">
                                About Me / Tutor Statement
                                <textarea name="statement" readonly
                                    data-edit>I help students turn challenging concepts into clear, manageable steps through friendly, practical tutoring sessions.</textarea>
                            </label>

                            <label class="field-lbl">
                                Academic Background
                                <textarea name="academic_background" readonly
                                    data-edit><?= htmlspecialchars($programmeVal !== '' ? $programmeVal : 'Undergraduate Programme') ?></textarea>
                            </label>

                            <label class="field-lbl">
                                Relevant Teaching Experience
                                <textarea name="teaching_experience" readonly
                                    data-edit>Peer tutoring experience supporting students in core coursework and problem-solving sessions.</textarea>
                            </label>
                        </div>
                    </div>
                </section>

                <!-- SECTION 2 -->
                <section class="card">
                    <div class="sec-hdr">
                        <div class="sec-hdr-left">
                            <span class="sec-box-ico">📄</span>
                            <div>
                                <small class="eyebrow">SECTION 2</small>
                                <h2>Subjects Offered &amp; Specialisations</h2>
                            </div>
                        </div>
                        <span class="sec-pill" id="subjCountBadge">
                            <?= count($subjectsList) ?> subjects available
                        </span>
                    </div>

                    <div class="subj-3-grid" id="subjectsGrid">
                        <?php if (empty($subjectsList)): ?>
                            <p>No subjects found in database.</p>
                        <?php else: ?>
                            <?php foreach ($subjectsList as $sub): ?>
                                <div class="subj-box-card is-active">
                                    <div>
                                        <div class="subj-top-line">
                                            <span class="subj-mini-ico">📄</span>
                                            <label class="active-chk-lbl">
                                                <input type="checkbox" name="subjects[]" value="<?= (int) $sub['subject_id'] ?>"
                                                    checked>
                                                Active offering
                                            </label>
                                        </div>
                                        <span class="subj-code-txt">
                                            <?= htmlspecialchars($sub['subject_code']) ?>
                                        </span>
                                        <h3 class="subj-title-txt">
                                            <?= htmlspecialchars($sub['subject_name']) ?>
                                        </h3>
                                        <p class="subj-desc-txt">Peer tutoring support for
                                            <?= htmlspecialchars($sub['subject_name']) ?>.
                                        </p>
                                    </div>
                                    <div class="subj-bottom-tags">
                                        <span class="subj-mini-pill">Course module</span>
                                        <span class="subj-mini-pill">Peer tutoring</span>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </section>

                <!-- SECTION 3 -->
                <section class="card">
                    <div class="sec-hdr">
                        <div class="sec-hdr-left">
                            <span class="sec-box-ico">📅</span>
                            <div>
                                <small class="eyebrow">SECTION 3</small>
                                <h2>Tutoring Information &amp; Operational Settings</h2>
                            </div>
                        </div>
                    </div>

                    <div class="op-4-grid">
                        <label class="field-lbl">
                            Preferred Hourly Rate
                            <div class="rate-affix-box">
                                <span>RM</span>
                                <input type="number" name="hourly_rate" min="0" max="500" step="0.50" value="18.00">
                                <span>/ hour</span>
                            </div>
                        </label>

                        <label class="field-lbl">
                            Tutoring Duration
                            <select name="session_duration">
                                <option>30–45 minutes</option>
                                <option>45–60 minutes</option>
                                <option selected>60–90 minutes</option>
                                <option>90–120 minutes</option>
                            </select>
                        </label>

                        <label class="field-lbl">
                            Designated Venue
                            <input type="text" name="venue" value="Library Discussion Room">
                        </label>

                        <label class="field-lbl">
                            Availability Mode
                            <select name="availability_mode">
                                <option>In person</option>
                                <option>Online</option>
                                <option selected>In person &amp; online</option>
                            </select>
                        </label>
                    </div>
                </section>
            </form>

            <!-- SECTION 4 -->
            <section class="card">
                <div class="sec-hdr">
                    <div class="sec-hdr-left">
                        <span class="sec-box-ico">✦</span>
                        <div>
                            <small class="eyebrow">SECTION 4</small>
                            <h2>Teaching Gallery Management</h2>
                        </div>
                    </div>
                    <span class="sec-pill" id="galCountBadge">3 gallery items</span>
                </div>

                <form class="gal-upload-strip" id="galleryForm">
                    <span class="sec-box-ico">↑</span>
                    <div>
                        <b>Upload a new teaching image</b>
                        <small>Add a caption before publishing it to your public tutor gallery.</small>
                    </div>

                    <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
                        <input type="text" class="gal-caption-in" id="galCaptionInput"
                            placeholder="Image caption, e.g. Peer study session" style="flex:1;min-width:220px;">
                        <input type="file" id="galFileInput" accept="image/png,image/jpeg,image/webp" hidden>
                        <button type="button" class="btn ghost sm" id="browseGalBtn">Browse Image</button>
                    </div>

                    <button type="submit" class="btn-add-gal-soft" id="addGalBtn">↑ Add to Gallery</button>
                </form>

                <div class="gal-3-grid" id="galleryCardsGrid">
                    <div class="gal-item-card">
                        <div class="gal-preview-box">
                            <span>✦</span>
                            <span>peer-study-session.jpg</span>
                        </div>
                        <div class="gal-cap-bar">
                            <span>Peer study session</span>
                            <button type="button" class="gal-del-x" aria-label="Remove image">✕</button>
                        </div>
                    </div>

                    <div class="gal-item-card">
                        <div class="gal-preview-box">
                            <span>✦</span>
                            <span>library-workshop.jpg</span>
                        </div>
                        <div class="gal-cap-bar">
                            <span>Library workshop</span>
                            <button type="button" class="gal-del-x" aria-label="Remove image">✕</button>
                        </div>
                    </div>

                    <div class="gal-item-card">
                        <div class="gal-preview-box">
                            <span>✦</span>
                            <span>physics-problem-solving.jpg</span>
                        </div>
                        <div class="gal-cap-bar">
                            <span>Physics problem-solving class</span>
                            <button type="button" class="gal-del-x" aria-label="Remove image">✕</button>
                        </div>
                    </div>
                </div>
            </section>

            <footer>
                &copy; 2026 PeerLearn · Tutor Portal
            </footer>
        </main>
    </div>

    <div class="toast" role="status"></div>

    <script>
        document.addEventListener("DOMContentLoaded", function () {
            const editBtn = document.getElementById("edit");
            const section1 = document.getElementById("section1Card");
            const form = document.getElementById("profileForm");
            if (!editBtn || !section1 || !form) return;

            const editableFields = Array.from(section1.querySelectorAll("[data-edit]"));
            let isEditing = false;

            function setEditMode(editing) {
                isEditing = editing;
                editBtn.textContent = editing ? "Done" : "Edit Profile";
                editBtn.setAttribute("aria-pressed", editing ? "true" : "false");

                editableFields.forEach(function (el) {
                    el.readOnly = !editing;
                });

                if (editing && editableFields.length > 0) {
                    editableFields[0].focus();
                }
            }

            editBtn.addEventListener("click", function () {
                if (!isEditing) {
                    setEditMode(true);
                } else {
                    setEditMode(false);
                    if (typeof form.requestSubmit === "function") {
                        form.requestSubmit();
                    } else {
                        form.submit();
                    }
                }
            });
        });
    </script>

    <script src="../assets/js/tutor_profile.js" defer></script>
</body>

</html>