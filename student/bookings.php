
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PeerLearn | My Bookings</title>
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
                    <small class="eyebrow">BOOKING MANAGEMENT</small>
                    <h1>My Bookings</h1>
                    <p>
                        Review your tutoring requests, session details, and current
                        booking status.
                    </p>
                </div>

                <span class="chip">Semester 0 · 2026/2027</span>
            </div>

            <section class="card">
                <div class="card-h">
                    <div>
                        <small class="eyebrow">STUDENT INFORMATION</small>
                        <h2>Ahmad Daniel</h2>
                    </div>
                </div>

                <p>
                    CB21045 · Universiti Malaysia Pahang Al-Sultan Abdullah · Semester 0, 2026/2027
                </p>
            </section>

            <div class="grid c4">
                <div class="card stat">
                    <i class="blue">▤</i>
                    <div>
                        <small>Total Bookings</small>
                        <strong>6</strong>
                        <small>All booking records</small>
                    </div>
                </div>

                <div class="card stat">
                    <i class="amber">◷</i>
                    <div>
                        <small>Pending Bookings</small>
                        <strong>1</strong>
                        <small>Awaiting tutor review</small>
                    </div>
                </div>

                <div class="card stat">
                    <i class="blue">✓</i>
                    <div>
                        <small>Confirmed Bookings</small>
                        <strong>2</strong>
                        <small>Ready for your session</small>
                    </div>
                </div>

                <div class="card stat">
                    <i class="green">✓</i>
                    <div>
                        <small>Completed Bookings</small>
                        <strong>2</strong>
                        <small>Sessions completed</small>
                    </div>
                </div>
            </div>

            <section class="card">
                <div class="card-h">
                    <div>
                        <small class="eyebrow">BOOKING STATUS FILTERS</small>
                        <h2>Filter booking records</h2>
                    </div>

                    <div class="pills">
                        <button type="button" class="btn pill on" data-s="All">All</button>
                        <button type="button" class="btn pill" data-s="Pending">Pending</button>
                        <button type="button" class="btn pill" data-s="Confirmed">Confirmed</button>
                        <button type="button" class="btn pill" data-s="Completed">Completed</button>
                        <button type="button" class="btn pill" data-s="Cancelled">Cancelled</button>
                    </div>
                </div>

                <div class="filters">
                    <input type="search" id="bSearch" placeholder="Search by booking ID, subject code or subject...">

                    <label>
                        Subject
                        <select id="bSub">
                            <option>All subjects</option>
                            <option>BUM1113</option>
                            <option>BUM1223</option>
                            <option>BSP1123</option>
                        </select>
                    </label>
                </div>
            </section>

            <div class="grid c21">
                <section class="card">
                    <div class="card-h">
                        <div>
                            <small class="eyebrow">BOOKING SEARCH AND FILTER</small>
                            <h2>Booking Records Table</h2>
                        </div>
                    </div>

                    <div class="scroll">
                        <table id="bookings">
                            <thead>
                                <tr>
                                    <th>Booking ID</th>
                                    <th>Subject</th>
                                    <th>Session date</th>
                                    <th>Time / duration</th>
                                    <th>Status</th>
                                    <th></th>
                                </tr>
                            </thead>

                            <tbody>
                                <tr
                                    data-id="PL-2026-014"
                                    data-course="BSP1123 · Physics"
                                    data-code="BSP1123"
                                    data-date="24 Oct 2026 · Saturday"
                                    data-time="10:00 AM – 11:30 AM · 90 minutes"
                                    data-status="Confirmed"
                                >
                                    <td><b>PL-2026-014</b></td>
                                    <td><b>BSP1123</b><br><small>Physics</small></td>
                                    <td>24 Oct 2026<br><small>Saturday</small></td>
                                    <td>10:00 AM – 11:30 AM<br><small>90 minutes</small></td>
                                    <td><span class="tag green">Confirmed</span></td>
                                    <td>
                                        <button type="button" class="btn ghost view">View details</button>
                                    </td>
                                </tr>

                                <tr
                                    data-id="PL-2026-013"
                                    data-course="BUM1113 · Elementary Mathematics"
                                    data-code="BUM1113"
                                    data-date="23 Oct 2026 · Friday"
                                    data-time="10:00 AM – 11:30 AM · 90 minutes"
                                    data-status="Pending"
                                >
                                    <td><b>PL-2026-013</b></td>
                                    <td><b>BUM1113</b><br><small>Elementary Mathematics</small></td>
                                    <td>23 Oct 2026<br><small>Friday</small></td>
                                    <td>10:00 AM – 11:30 AM<br><small>90 minutes</small></td>
                                    <td><span class="tag amber">Pending</span></td>
                                    <td>
                                        <button type="button" class="btn ghost view">View details</button>
                                    </td>
                                </tr>

                                <tr
                                    data-id="PL-2026-012"
                                    data-course="BUM1223 · Basic Mathematics"
                                    data-code="BUM1223"
                                    data-date="22 Oct 2026 · Thursday"
                                    data-time="4:00 PM – 5:00 PM · 60 minutes"
                                    data-status="Confirmed"
                                >
                                    <td><b>PL-2026-012</b></td>
                                    <td><b>BUM1223</b><br><small>Basic Mathematics</small></td>
                                    <td>22 Oct 2026<br><small>Thursday</small></td>
                                    <td>4:00 PM – 5:00 PM<br><small>60 minutes</small></td>
                                    <td><span class="tag green">Confirmed</span></td>
                                    <td>
                                        <button type="button" class="btn ghost view">View details</button>
                                    </td>
                                </tr>

                                <tr
                                    data-id="PL-2026-011"
                                    data-course="BUM1113 · Elementary Mathematics"
                                    data-code="BUM1113"
                                    data-date="21 Oct 2026 · Wednesday"
                                    data-time="2:00 PM – 3:30 PM · 90 minutes"
                                    data-status="Completed"
                                >
                                    <td><b>PL-2026-011</b></td>
                                    <td><b>BUM1113</b><br><small>Elementary Mathematics</small></td>
                                    <td>21 Oct 2026<br><small>Wednesday</small></td>
                                    <td>2:00 PM – 3:30 PM<br><small>90 minutes</small></td>
                                    <td><span class="tag blue">Completed</span></td>
                                    <td>
                                        <button type="button" class="btn ghost view">View details</button>
                                    </td>
                                </tr>

                                <tr
                                    data-id="PL-2026-010"
                                    data-course="BSP1123 · Physics"
                                    data-code="BSP1123"
                                    data-date="19 Oct 2026 · Monday"
                                    data-time="4:00 PM – 5:00 PM · 60 minutes"
                                    data-status="Completed"
                                >
                                    <td><b>PL-2026-010</b></td>
                                    <td><b>BSP1123</b><br><small>Physics</small></td>
                                    <td>19 Oct 2026<br><small>Monday</small></td>
                                    <td>4:00 PM – 5:00 PM<br><small>60 minutes</small></td>
                                    <td><span class="tag blue">Completed</span></td>
                                    <td>
                                        <button type="button" class="btn ghost view">View details</button>
                                    </td>
                                </tr>

                                <tr
                                    data-id="PL-2026-009"
                                    data-course="BUM1223 · Basic Mathematics"
                                    data-code="BUM1223"
                                    data-date="15 Oct 2026 · Thursday"
                                    data-time="4:00 PM – 5:00 PM · 60 minutes"
                                    data-status="Cancelled"
                                >
                                    <td><b>PL-2026-009</b></td>
                                    <td><b>BUM1223</b><br><small>Basic Mathematics</small></td>
                                    <td>15 Oct 2026<br><small>Thursday</small></td>
                                    <td>4:00 PM – 5:00 PM<br><small>60 minutes</small></td>
                                    <td><span class="tag red">Cancelled</span></td>
                                    <td>
                                        <button type="button" class="btn ghost view">View details</button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>

                <section class="card">
                    <div class="card-h">
                        <div>
                            <small class="eyebrow">SELECTED RECORD</small>
                            <h2>Booking Details Panel</h2>
                        </div>

                        <span class="tag" id="dStatus"></span>
                    </div>

                    <div class="box">
                        <small>Assigned Peer Tutor</small><br>
                        <b>Muhammad Faris Bin Hasbullah</b>
                    </div>

                    <ul class="list">
                        <li>
                            <small>Booking ID</small>
                            <b id="dId"></b>
                        </li>
                        <li>
                            <small>Course / Subject</small>
                            <b id="dCourse"></b>
                        </li>
                        <li>
                            <small>Session Date</small>
                            <b id="dDate"></b>
                        </li>
                        <li>
                            <small>Session Time &amp; Duration</small>
                            <b id="dTime"></b>
                        </li>
                        <li>
                            <small>Confirmed Venue</small>
                            <b id="dVen">UMPSA Library</b>
                        </li>
                        <li>
                            <small>Tutor Rate</small>
                            <b id="dRate">RM 25.00 / hour</b>
                        </li>
                    </ul>

                    <div class="steps" id="life">
                        <span>Request submitted</span>
                        <span>Tutor review</span>
                        <span>Booking confirmed</span>
                        <span>Session completed</span>
                    </div>
 
                    <div class="notice">
                        <b>Cancellation Policy Notice</b><br>
                        Cancellation requests must be submitted at least 2 days before the session and are subject to tutor approval.
                    </div>

                    <button type="button" class="btn danger wide" id="cancel">
                        ✕ Request Cancellation
                    </button>

                    <div class="grid c2">
                        <button
                            type="button"
                            class="btn ghost"
                        >
                            Download Slip
                        </button>

                        <button type="button" class="btn ghost" onclick="window.print()">
                            Print Details
                        </button>
                    </div>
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
