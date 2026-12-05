
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PeerLearn | My Profile</title>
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

        <a class="logout" href="../login.html">⇥ Log out</a>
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
                    <small class="eyebrow">STUDENT ACCOUNT</small>
                    <h1>My Profile</h1>
                    <p>View and manage your personal and academic information.</p>
                </div>

                <span class="chip">✓ Student record verified</span>
            </div>

            <section class="card">
                <div class="card-h">
                    <div>
                        <small class="eyebrow">SECTION 1 · PROFILE INFORMATION</small>
                        <h2>Personal Details</h2>
                    </div>

                    <button type="button" class="btn ghost" id="edit">Edit Profile</button>
                </div>

                <div class="tutor">
                    <div class="photo small">
                        X<br>
                        <b>Ahmad Daniel</b>
                    </div>

                    <div class="grid c2">
                        <label class="">
                            Full Name
                            <input name="full_name" value="Ahmad Daniel" readonly data-edit>
                        </label>

                        <label class="">
                            Matric Number
                            <input name="matric" value="CB21045" readonly>
                        </label>

                        <label class="">
                            Institutional Email
                            <input name="email" value="student@example.com" readonly>
                        </label>

                        <label class="">
                            Faculty
                            <input name="faculty" value="Faculty of Computing" readonly>
                        </label>

                        <label class="full">
                            Current Semester
                            <input name="semester" value="Semester 0, 2026/2027" readonly>
                        </label>

                        <label class="full">
                            Course / Programme
                            <input name="programme" value="Bachelor of Computer Science (Software Engineering)" readonly>
                        </label>

                        <label class="full">
                            Contact Number
                            <input name="phone" value="012-000 0000" readonly data-edit>
                        </label>
                    </div>
                </div>
            </section>

            <section class="card">
                <div class="card-h">
                    <div>
                        <small class="eyebrow">SECTION 2 · ACADEMIC INFORMATION</small>
                        <h2>Enrolled Modules &amp; SPM Baseline</h2>
                    </div>

                    <span class="tag blue">Admissions verified</span>
                </div>

                <h3>Part A · Selected Subjects</h3>

                <div class="grid c3">
                    <div class="box">
                        <span class="tag blue">BUM1113</span>
                        <h3>Elementary Mathematics</h3>
                        <p>Strengthen essential mathematical concepts through guided practice.</p>
                        <hr>
                        <small>Assigned Tutor</small><br>
                        <b>Muhammad Faris Bin Hasbullah</b>
                    </div>

                    <div class="box">
                        <span class="tag blue">BUM1223</span>
                        <h3>Basic Mathematics</h3>
                        <p>Build confidence in core algebra, functions, and problem-solving techniques.</p>
                        <hr>
                        <small>Assigned Tutor</small><br>
                        <b>Muhammad Faris Bin Hasbullah</b>
                    </div>

                    <div class="box">
                        <span class="tag blue">BSP1123</span>
                        <h3>Physics</h3>
                        <p>Understand mechanics, forces, and foundational physics principles.</p>
                        <hr>
                        <small>Assigned Tutor</small><br>
                        <b>Muhammad Faris Bin Hasbullah</b>
                    </div>
                </div>

                <h3>Part B · SPM Results</h3>

                <div class="scroll">
                    <table id="">
                        <thead>
                            <tr>
                                <th>SPM subject</th>
                                <th>Grade</th>
                                <th>Qualification status</th>
                            </tr>
                        </thead>

                        <tbody>
                            <tr>
                                <td><b>Mathematics</b></td>
                                <td><span class="tag blue">A+</span></td>
                                <td><span class="tag green">✓ Verified</span></td>
                            </tr>

                            <tr>
                                <td><b>Additional Mathematics</b></td>
                                <td><span class="tag blue">A</span></td>
                                <td><span class="tag green">✓ Verified</span></td>
                            </tr>

                            <tr>
                                <td><b>Physics</b></td>
                                <td><span class="tag blue">A</span></td>
                                <td><span class="tag green">✓ Verified</span></td>
                            </tr>

                            <tr>
                                <td><b>English</b></td>
                                <td><span class="tag blue">A-</span></td>
                                <td><span class="tag green">✓ Verified</span></td>
                            </tr>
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
</body>
</html>
