<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PeerLearn | Attendance &amp; Learning Materials</title>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;700&family=Manrope:wght@700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/student.css">
</head>

<body>
    <aside class="side">
        <div class="brand">
            <img src="../assets/images/logo.jpeg" alt="PeerLearn">
        </div>

        <small>STUDENT NAVIGATION</small>
        <nav>
            <a href="dashboard.php" class="">
                <i></i>Dashboard
            </a>

            <a href="tutor-profile.php" class="">
                <i></i>Tutor Profile
            </a>

            <a href="schedule.php" class="">
                <i></i>Available Schedule
            </a>

            <a href="bookings.php" class="">
                <i></i>My Bookings
            </a>

            <a href="attendance.php" class="active">
                <i></i>Attendance &amp; Learning Materials
            </a>

            <a href="feedback.php" class="">
                <i></i>Feedback
            </a>

            <a href="profile.php" class="">
                <i></i>My Profile
            </a>
        </nav>

        <div class="help-box">
            <b>Need help?</b><br>
            Visit student support
        </div>

        <a class="logout" href="../login.php">⇥ Log out</a>
    </aside>

    <div class="wrap">
        <header class="top">
            <button class="menu" type="button" aria-label="Menu">☰</button>
            <input type="search" placeholder="Search tutors, subjects, or bookings...">

            <div class="me">
                <span class="av">AD</span>
                <div>
                    <b>Ahmad Daniel</b><br>
                    <small>Student · CB21045</small>
                </div>
            </div>
        </header>

        <main>
            <div class="title">
                <div>
                    <small class="eyebrow">STUDENT LEARNING WORKSPACE</small>
                    <h1>Attendance &amp; Learning Materials</h1>
                    <p>Manage your tutoring session attendance and access learning materials.</p>
                </div>
                <span class="chip">Semester 0 · 2026/2027</span>
            </div>

            <div class="tabs2">
                <button type="button" class="btn pill on" data-tab="att">
                    Session Attendance Management
                </button>
                <button type="button" class="btn pill" data-tab="mat">
                    Learning Materials Repository
                </button>
            </div>

            <div id="att">
                <section class="card">
                    <div class="card-h">
                        <div>
                            <small class="eyebrow">PART 1 · ACTIVE SESSION PANEL</small>
                            <h2>My Session</h2>
                        </div>
                        <span class="tag" id="attStatus">Not Checked In</span>
                    </div>

                    <div class="box">
                        <small>SUBJECT NAME</small><br>
                        <b>Elementary Mathematics</b><br>
                        <small>BUM1113</small>
                    </div>

                    <div class="grid c4">
                        <div class="box">
                            <small>ASSIGNED TUTOR</small><br>
                            <b>Muhammad Faris Bin Hasbullah</b><br>
                            <small>Peer Tutor</small>
                        </div>

                        <div class="box">
                            <small>DATE</small><br>
                            <b>29 Oct 2026</b><br>
                            <small>Thursday</small>
                        </div>

                        <div class="box">
                            <small>TIME &amp; DURATION</small><br>
                            <b>4:00 PM – 5:00 PM</b><br>
                            <small>60 minutes</small>
                        </div>

                        <div class="box">
                            <small>VENUE</small><br>
                            <b>UMPSA Library</b><br>
                            <small>In-person session</small>
                        </div>
                    </div>

                    <div class="steps" id="attSteps">
                        <span class="done">Student Check-In</span>
                        <span>Student Check-Out</span>
                        <span>Tutor Verification</span>
                    </div>

                    <div class="actions">
                        <button type="button" class="btn" id="in">✓ Check In</button>
                        <button type="button" class="btn ghost" id="out" disabled>
                            Check Out
                        </button>
                    </div>
                </section>

                <section class="card">
                    <div class="card-h">
                        <div>
                            <small class="eyebrow">PAST SESSIONS</small>
                            <h2>Attendance History</h2>
                        </div>
                        <span class="tag blue">3 sessions</span>
                    </div>

                    <div class="scroll">
                        <table id="">
                            <thead>
                                <tr>
                                    <th>Session date</th>
                                    <th>Subject</th>
                                    <th>Check-in time</th>
                                    <th>Check-out time</th>
                                    <th>Attendance status</th>
                                </tr>
                            </thead>

                            <tbody>
                                <tr>
                                    <td>22 Oct 2026</td>
                                    <td>
                                        <b>BUM1223</b><br>
                                        <small>Basic Mathematics</small>
                                    </td>
                                    <td>3:58 PM</td>
                                    <td>5:02 PM</td>
                                    <td>
                                        <span class="tag green">✓ Checked Out + Verified</span>
                                    </td>
                                </tr>

                                <tr>
                                    <td>21 Oct 2026</td>
                                    <td>
                                        <b>BSP1123</b><br>
                                        <small>Physics</small>
                                    </td>
                                    <td>—</td>
                                    <td>—</td>
                                    <td>
                                        <span class="tag red">✕ Absent / Missed</span>
                                    </td>
                                </tr>

                                <tr>
                                    <td>19 Oct 2026</td>
                                    <td>
                                        <b>BUM1113</b><br>
                                        <small>Elementary Mathematics</small>
                                    </td>
                                    <td>3:55 PM</td>
                                    <td>5:01 PM</td>
                                    <td>
                                        <span class="tag green">✓ Checked Out + Verified</span>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>
            </div>

            <div id="mat" hidden>
                <section class="card">
                    <div class="card-h">
                        <div>
                            <small class="eyebrow">PART 2</small>
                            <h2>Learning Materials Repository</h2>
                        </div>
                    </div>

                    <ul class="list">
                        <li>
                            <div>
                                <b>Algebra revision notes.pdf</b><br>
                                <small>BUM1113 · Elementary Mathematics</small>
                            </div>
                            <button type="button" class="btn ghost" data-msg="Sample file only. Downloads need the backend.">
                                Download
                            </button>
                        </li>

                        <li>
                            <div>
                                <b>Functions practice set.pdf</b><br>
                                <small>BUM1223 · Basic Mathematics</small>
                            </div>
                            <button type="button" class="btn ghost" data-msg="Sample file only. Downloads need the backend.">
                                Download
                            </button>
                        </li>

                        <li>
                            <div>
                                <b>Forces and motion slides.pptx</b><br>
                                <small>BSP1123 · Physics</small>
                            </div>
                            <button type="button" class="btn ghost" data-msg="Sample file only. Downloads need the backend.">
                                Download
                            </button>
                        </li>
                    </ul>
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
