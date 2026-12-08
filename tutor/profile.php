<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/slot_functions.php';
peerlearn_session_start();

$tutorId = (int) current_user_id();
if ($tutorId <= 0) {
    header('Location: ../login.php');
    exit;
}
peerlearn_session_start();

$tutorId = (int) current_user_id();
if ($tutorId <= 0) {
    header('Location: ../login.php');
    exit;
}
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
</head>

<body>
    <aside class="side">
        <div class="brand">
            <img src="../assets/images/logo.jpeg" alt="PeerLearn">
        </div>

        <small>TUTOR NAVIGATION</small>

        <nav>
            <a href="dashboard.php" class="active"><i>📊</i>Dashboard</a>
            <a href="profile.php" class=""><i>😄</i>Manage Tutor Profile</a>
            <a href="schedule.php" class=""><i>🕑</i>Manage Schedule</a>
            <a href="bookings.php" class=""><i>📑</i>Manage Bookings</a>
            <a href="attendance.php" class=""><i>✔️</i>Attendance Management</a>
            <a href="materials.php" class=""><i>📄</i>Learning Materials</a>
        </nav>

        <div class="help-box">
            <b>Need help?</b><br>
            Visit student support
        </div>

        <a class="logout" href="../login.html">⇥ Log out</a>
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
                    <span class="av">MF</span>
                    <div>
                        <b>Muhammad Faris Bin Hasbullah</b><br>
                        <small>ID: PT2024-001 · UMPSA Peer Tutor Active</small>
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
                    UMPSA Peer Tutor Active
                </span>
            </div>

            <form id="profileForm" class="prof-page">
                <!-- SECTION 1 -->
                <section class="card">
                    <div class="sec-hdr">
                        <div class="sec-hdr-left">
                            <span class="sec-box-ico">☺</span>
                            <div>
                                <small class="eyebrow">SECTION 1</small>
                                <h2>Profile Information</h2>
                            </div>
                        </div>
                        <span class="sec-pill">Public tutor profile</span>
                    </div>

                    <div class="sec1-layout">
                        <div class="left-avatar-col">
                            <div class="big-avatar-frame" id="bigAvatarFrame">
                                <div class="big-avatar-glyph">☺</div>
                            </div>
                            <label class="btn-upload-photo" for="photoIn">↑ Upload Photo</label>
                            <input type="file" id="photoIn" name="photo" accept="image/png,image/jpeg" hidden>
                            <div class="photo-hint-txt">PNG or JPG · Maximum 5 MB</div>
                            <span class="tutor-id-tag">ID: PT2024-001</span>
                        </div>

                        <div class="right-fields-col">
                            <div class="two-col-row">
                                <label class="field-lbl">
                                    Full Name
                                    <input type="text" name="full_name" value="Muhammad Faris Bin Hasbullah" required>
                                </label>
                                <label class="field-lbl">
                                    Faculty
                                    <input type="text" name="faculty" value="Centre for Mathematical Sciences">
                                </label>
                            </div>

                            <label class="field-lbl standing-half">
                                Faculty &amp; Academic Standing
                                <input type="text" name="academic_standing"
                                    value="Bachelor of Applied Science (Honours), Year 3">
                            </label>

                            <label class="field-lbl">
                                About Me / Tutor Statement
                                <textarea
                                    name="statement">I help students turn challenging concepts into clear, manageable steps through friendly, practical tutoring sessions.</textarea>
                            </label>

                            <label class="field-lbl">
                                Academic Background
                                <textarea
                                    name="academic_background">Bachelor of Applied Science (Honours), Universiti Malaysia Pahang Al-Sultan Abdullah</textarea>
                            </label>

                            <label class="field-lbl">
                                Relevant Teaching Experience
                                <textarea
                                    name="teaching_experience">2 years of peer tutoring experience with more than 120 hours of small-group and one-to-one guidance.</textarea>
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
                        <span class="sec-pill" id="subjCountBadge">3 active offerings</span>
                    </div>

                    <div class="subj-3-grid" id="subjectsGrid">
                        <div class="subj-box-card is-active">
                            <div>
                                <div class="subj-top-line">
                                    <span class="subj-mini-ico">📄</span>
                                    <label class="active-chk-lbl">
                                        <input type="checkbox" name="subjects[]" value="1" checked>
                                        Active offering
                                    </label>
                                </div>
                                <span class="subj-code-txt">BUM1113</span>
                                <h3 class="subj-title-txt">Elementary Mathematics</h3>
                                <p class="subj-desc-txt">Strengthen essential mathematical concepts through guided
                                    practice.</p>
                            </div>
                            <div class="subj-bottom-tags">
                                <span class="subj-mini-pill">Foundation level</span>
                                <span class="subj-mini-pill">In person &amp; online</span>
                            </div>
                        </div>

                        <div class="subj-box-card is-active">
                            <div>
                                <div class="subj-top-line">
                                    <span class="subj-mini-ico">📄</span>
                                    <label class="active-chk-lbl">
                                        <input type="checkbox" name="subjects[]" value="2" checked>
                                        Active offering
                                    </label>
                                </div>
                                <span class="subj-code-txt">BUM1223</span>
                                <h3 class="subj-title-txt">Basic Mathematics</h3>
                                <p class="subj-desc-txt">Build confidence in core algebra, functions, and
                                    problem-solving techniques.</p>
                            </div>
                            <div class="subj-bottom-tags">
                                <span class="subj-mini-pill">Foundation level</span>
                                <span class="subj-mini-pill">In person &amp; online</span>
                            </div>
                        </div>

                        <div class="subj-box-card is-active">
                            <div>
                                <div class="subj-top-line">
                                    <span class="subj-mini-ico">∿</span>
                                    <label class="active-chk-lbl">
                                        <input type="checkbox" name="subjects[]" value="3" checked>
                                        Active offering
                                    </label>
                                </div>
                                <span class="subj-code-txt">BSP1123</span>
                                <h3 class="subj-title-txt">Physics</h3>
                                <p class="subj-desc-txt">Understand mechanics, forces, and foundational physics
                                    principles.</p>
                            </div>
                            <div class="subj-bottom-tags">
                                <span class="subj-mini-pill">Foundation level</span>
                                <span class="subj-mini-pill">In person &amp; online</span>
                            </div>
                        </div>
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
                            <input type="text" name="venue" value="UMPSA Library">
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

                    <div class="preview-subhead">
                        <small>CURRENT WEEKLY AVAILABLE TIMETABLE SLOTS PREVIEW</small>
                        <b>Published Availability</b>
                    </div>

                    <div class="days-6-grid">
                        <div class="day-slot-card">
                            <b>Monday</b>
                            <span>4:00 – 6:00 PM</span>
                            <small class="day-avail-txt">Available</small>
                        </div>

                        <div class="day-slot-card">
                            <b>Tuesday</b>
                            <span>Not available</span>
                            <small class="day-unavail-txt">Unavailable</small>
                        </div>

                        <div class="day-slot-card">
                            <b>Wednesday</b>
                            <span>2:00 – 5:00 PM</span>
                            <small class="day-avail-txt">Available</small>
                        </div>

                        <div class="day-slot-card">
                            <b>Thursday</b>
                            <span>4:00 – 6:00 PM</span>
                            <small class="day-avail-txt">Available</small>
                        </div>

                        <div class="day-slot-card">
                            <b>Friday</b>
                            <span>10:00 AM – 12:00 PM</span>
                            <small class="day-avail-txt">Available</small>
                        </div>

                        <div class="day-slot-card">
                            <b>Weekend</b>
                            <span>By arrangement</span>
                            <small class="day-avail-txt">Available</small>
                        </div>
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
                            <span>UMPSA Library workshop</span>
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

            <!-- Bottom Save Bar -->
            <section class="card prof-bottom-bar">
                <button type="button" class="btn ghost" id="discardChangesBtn">Cancel / Discard Changes</button>
                <button type="submit" class="btn" form="profileForm">✓ Save Changes</button>
            </section>

            <footer>
                &copy; 2026 PeerLearn · UMPSA. All Rights Reserved.
            </footer>
        </main>
    </div>

    <div class="toast" role="status"></div>

    <script src="../assets/js/tutor.js" defer></script>
    <script src="../assets/js/tutor-profile.js" defer></script>
</body>

</html>