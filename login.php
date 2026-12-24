<?php
session_start();
require_once __DIR__ . '/config/db.php';

$error = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['user'] ?? '');
    $password = ($_POST['password'] ?? '');

    if ($email === '' || $password === '') {
        $error = "Please enter your email and password.";
    } else {
        $stmt = $conn->prepare("SELECT user_id, role, contact_info, password_hash FROM user_profiles WHERE contact_info = ? OR matric_no = ? LIMIT 1");
        $stmt->bind_param("ss", $email, $email);
        $stmt->execute();
        $result = $stmt->get_result();
        $user = $result->fetch_assoc();
        $stmt->close();

        if ($user && password_verify($password, $user['password_hash'])) {
            $_SESSION['user_id'] = $user['user_id'];
            $_SESSION['role'] = $user['role'];
            $_SESSION['contact_info'] = $user['contact_info'];

            $role = strtoupper(trim($user['role'] ?? 'STUDENT'));
            if ($role === 'ADMIN') {
                header("Location: admin/dashboard.php");
            } else if ($role === 'TUTOR') {
                header("Location: tutor/dashboard.php");
            } else {
                header("Location: student/dashboard.php");
            }
            exit();
        } else {
            $error = "Please try again. The email/matric number or password is incorrect.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PeerLearn | Login</title>
    <link
        href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;700&family=Manrope:wght@700;800&display=swap"
        rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="assets/css/login-register-bg.css">
    <style>
        .login-register-card {
            max-width: 760px;
        }

        #login .two.login-fields-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            align-items: start;
            gap: 0 16px;
        }

        #login .login-fields-grid .group {
            margin-bottom: 16px;
            min-width: 0;
        }

        #login .login-hint-spacer {
            visibility: hidden;
        }

        @media (max-width: 640px) {
            #login .two.login-fields-grid {
                grid-template-columns: 1fr;
            }

            #login .login-hint-spacer {
                display: none;
            }
        }
    </style>
</head>

<body>
    <header>
        <div class="logo">
            <img src="assets/images/logo.jpeg" alt="PeerLearn">
        </div>
        <div>UMPSA Peer Tutoring Portal</div>
    </header>

    <main class="login-register-page">
        <section class="card login-register-card">
            <div class="card-head">
                <div class="logo">
                    <img src="assets/images/logo.jpeg" alt="PeerLearn">
                </div>
                <div>
                    <h2>UMPSA Peer Tutoring Portal</h2>
                    <p>Universiti Malaysia Pahang Al-Sultan Abdullah</p>
                </div>
            </div>

            <div class="tabs">
                <a class="tab active" href="login.php">LOGIN</a>
                <a class="tab" href="register.php">REGISTER</a>
            </div>

            <form id="login" method="post">
                <div class="eyebrow">STUDENT PORTAL</div>
                <h1>Welcome back</h1>
                <p class="sub">Log in to continue your learning journey.</p>
                <?php if ($error !== ""): ?>
                    <div class="msg">
                        <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
                    </div>
                <?php endif; ?>

                <div class="two login-fields-grid">
                    <div class="group">
                        <label class="field" for="user">Student email or matric number</label>
                        <div class="input">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <rect x="3" y="5" width="18" height="14" rx="2" />
                                <path d="m3 7 9 6 9-6" />
                            </svg>
                            <input id="user" name="user" type="text" placeholder="e.g. nomatric@student.umpsa.edu.my"
                                required>
                        </div>
                        <p class="hint">Use your registered student email.</p>
                    </div>

                    <div class="group">
                        <label class="field" for="pass">Password</label>
                        <div class="input">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <rect x="5" y="11" width="14" height="10" rx="2" />
                                <path d="M8 11V7a4 4 0 0 1 8 0v4" />
                            </svg>
                            <input id="pass" name="password" type="password" placeholder="Enter your password" required>
                            <button type="button" class="eye" aria-label="Show or hide password">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12z" />
                                    <circle cx="12" cy="12" r="3" />
                                </svg>
                            </button>
                        </div>
                        <p class="hint login-hint-spacer" aria-hidden="true">&nbsp;</p>
                    </div>
                </div>

                <div class="row">
                    <label>
                        <input type="checkbox" name="remember" checked>
                        Remember me
                    </label>
                    <a href="#">Forgot password?</a>
                </div>

                <button type="submit" class="btn">LOG IN TO PEERLEARN &nbsp;→</button>

                <p class="msg" role="status"></p>

                <p class="switch">
                    Don't have an account? <a href="register.php">Register here</a>
                </p>
            </form>
        </section>
    </main>

    <footer>
        &copy; 2026 PeerLearn &nbsp;•&nbsp; Universiti Malaysia Pahang Al-Sultan Abdullah (UMPSA)
    </footer>

    <script src="assets/js/script.js"></script>
</body>

</html>