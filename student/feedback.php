
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PeerLearn | Feedback</title>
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
                    <small class="eyebrow">STUDENT FEEDBACK</small>
                    <h1>Feedback</h1>
                    <p>Share your experience and help improve future tutoring sessions.</p>
                </div>

                <span class="chip">Tutor: Muhammad Faris Bin Hasbullah</span>
            </div>

            <section class="card">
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
                        <select name="session">
                            <option>Physics - BSP1123</option>
                            <option>Basic Mathematics - BUM1223</option>
                            <option>Elementary Mathematics - BUM1113</option>
                        </select>
                    </label>

                    <div class="box">
                        Tutor: <b>Muhammad Faris Bin Hasbullah</b>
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

                        <textarea id="comment" name="comment" maxlength="500" placeholder="Share what worked well or suggest improvements..."></textarea>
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
                            <tr>
                                <td><b>BSP1123 · Physics</b></td>
                                <td>24 Oct 2026</td>
                                <td>★ 5.0 / 5.0</td>
                                <td>26 Oct 2026</td>
                                <td>
                                    <button type="button" class="btn ghost" data-msg="BSP1123 · Physics: rated ★ 5.0 / 5.0">
                                        View Details
                                    </button>
                                </td>
                            </tr>

                            <tr>
                                <td><b>BUM1223 · Basic Mathematics</b></td>
                                <td>22 Oct 2026</td>
                                <td>★ 4.0 / 5.0</td>
                                <td>23 Oct 2026</td>
                                <td>
                                    <button type="button" class="btn ghost" data-msg="BUM1223 · Basic Mathematics: rated ★ 4.0 / 5.0">
                                        View Details
                                    </button>
                                </td>
                            </tr>

                            <tr>
                                <td><b>BUM1113 · Elementary Mathematics</b></td>
                                <td>19 Oct 2026</td>
                                <td>★ 4.0 / 5.0</td>
                                <td>20 Oct 2026</td>
                                <td>
                                    <button type="button" class="btn ghost" data-msg="BUM1113 · Elementary Mathematics: rated ★ 4.0 / 5.0">
                                        View Details
                                    </button>
                                </td>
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
