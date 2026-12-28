<?php
session_start();
require_once __DIR__ . '/config/db.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['fp_action'])) {
    header('Content-Type: application/json; charset=utf-8');
    $fpAction = (string) $_POST['fp_action'];

    $normalize = static function (string $v): string {
        $clean = preg_replace('/\s+/', ' ', trim($v));
        return function_exists('mb_strtolower') ? mb_strtolower($clean, 'UTF-8') : strtolower($clean);
    };

    if ($fpAction === 'verify_questions') {
        $identifier = trim((string) ($_POST['identifier'] ?? ''));
        $a1 = $normalize((string) ($_POST['a1'] ?? ''));
        $a2 = $normalize((string) ($_POST['a2'] ?? ''));
        $a3 = $normalize((string) ($_POST['a3'] ?? ''));

        if ($identifier === '' || $a1 === '' || $a2 === '' || $a3 === '') {
            echo json_encode(['ok' => false, 'message' => 'Please enter your email/matric number and all 3 security answers.']);
            exit;
        }

        $stmt = $conn->prepare(
            "SELECT user_id, security_q1, security_q2, security_q3
             FROM user_profiles
             WHERE contact_info = ? OR matric_no = ?
             LIMIT 1"
        );
        $stmt->bind_param('ss', $identifier, $identifier);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$user || empty($user['security_q1']) || empty($user['security_q2']) || empty($user['security_q3'])) {
            echo json_encode(['ok' => false, 'message' => 'Account not found or security questions are not set.']);
            exit;
        }
        if (
            !password_verify($a1, (string) $user['security_q1']) ||
            !password_verify($a2, (string) $user['security_q2']) ||
            !password_verify($a3, (string) $user['security_q3'])
        ) {
            echo json_encode(['ok' => false, 'message' => 'One or more security answers do not match.']);
            exit;
        }

        $token = bin2hex(random_bytes(32));
        $_SESSION['fp_reset'] = [
            'user_id' => (int) $user['user_id'],
            'token' => $token,
            'expires' => time() + 600,
        ];

        echo json_encode(['ok' => true, 'reset_token' => $token]);
        exit;
    }

    if ($fpAction === 'reset_password') {
        $token = (string) ($_POST['reset_token'] ?? '');
        $newPass = (string) ($_POST['new_password'] ?? '');
        $confirm = (string) ($_POST['confirm_password'] ?? '');
        $fp = $_SESSION['fp_reset'] ?? null;

        if (!$fp || !hash_equals((string) $fp['token'], $token) || time() > (int) $fp['expires']) {
            echo json_encode(['ok' => false, 'message' => 'Reset session expired. Verify your security answers again.']);
            exit;
        }
        if (strlen($newPass) < 8) {
            echo json_encode(['ok' => false, 'message' => 'Password must be at least 8 characters.']);
            exit;
        }
        if ($newPass !== $confirm) {
            echo json_encode(['ok' => false, 'message' => 'Passwords do not match.']);
            exit;
        }

        $hash = password_hash($newPass, PASSWORD_DEFAULT);
        $uid = (int) $fp['user_id'];

        $stmt = $conn->prepare("UPDATE user_profiles SET password_hash = ? WHERE user_id = ?");
        $stmt->bind_param('si', $hash, $uid);
        $ok = $stmt->execute();
        $stmt->close();

        unset($_SESSION['fp_reset']);
        echo json_encode(['ok' => $ok, 'message' => $ok ? '' : 'Failed to update password.']);
        exit;
    }

    echo json_encode(['ok' => false, 'message' => 'Invalid action.']);
    exit;
}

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

        .fp-link-btn {
            background: none;
            border: 0;
            padding: 0;
            color: #0b63ce;
            font-weight: 600;
            cursor: pointer;
        }

        .fp-backdrop {
            position: fixed;
            inset: 0;
            display: none;
            align-items: center;
            justify-content: center;
            padding: 16px;
            background: rgba(15, 23, 42, 0.55);
            backdrop-filter: blur(4px);
            z-index: 9999;
        }

        .fp-backdrop.is-open {
            display: flex;
        }

        /* Lines 201–210: .fp-modal */
        .fp-modal {
            width: 100%;
            max-width: 720px;
            max-height: 90vh;
            overflow-y: auto;
            background: #fff;
            border-radius: 20px;
            padding: 32px 36px;
            box-shadow: 0 24px 60px rgba(15, 23, 42, 0.25);
        }

        /* Lines 212–218: .fp-head */
        .fp-head {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 20px;
        }

        /* Lines 220–225: .fp-eyebrow */
        .fp-eyebrow {
            font-size: 12px;
            font-weight: 700;
            letter-spacing: 0.06em;
            color: #0b63ce;
        }

        /* Lines 227–231: .fp-head h3 */
        .fp-head h3 {
            margin: 4px 0 0;
            font-size: 24px;
            color: #0f172a;
        }

        /* Lines 233–240: .fp-close */
        .fp-close {
            border: 0;
            background: #f1f5f9;
            width: 38px;
            height: 38px;
            border-radius: 10px;
            font-size: 22px;
            cursor: pointer;
        }

        /* Lines 242–247: .fp-field */
        .fp-field {
            display: flex;
            flex-direction: column;
            gap: 7px;
            margin-bottom: 16px;
        }

        /* Lines 249–253: .fp-field label */
        .fp-field label {
            font-size: 14px;
            font-weight: 600;
            color: #1e293b;
        }

        /* Lines 255–263: .fp-field input, .fp-field select */
        .fp-field input,
        .fp-field select {
            width: 100%;
            padding: 12px 14px;
            border: 1px solid #cbd5e1;
            border-radius: 10px;
            font-size: 15px;
            box-sizing: border-box;
        }

        /* Lines 265–274: .fp-btn */
        .fp-btn {
            width: 100%;
            padding: 14px 18px;
            border: 0;
            border-radius: 10px;
            background: #0b63ce;
            color: #fff;
            font-size: 15px;
            font-weight: 700;
            cursor: pointer;
        }

        .fp-alert {
            padding: 10px 12px;
            border-radius: 10px;
            margin-bottom: 12px;
            font-size: 13px;
        }

        .fp-alert.error {
            background: #fef2f2;
            color: #b91c1c;
            border: 1px solid #fecaca;
        }

        .fp-alert.success {
            background: #f0fdf4;
            color: #15803d;
            border: 1px solid #bbf7d0;
        }

        .auth-alert {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 12px 16px;
            margin: 12px 0 18px;
            background: #ffffff;
            border: 1px solid #e6ecf5;
            border-left: 4px solid #dc2626;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(15, 23, 42, 0.04);
            font-family: 'DM Sans', sans-serif;
            font-size: 13.5px;
            color: #1e293b;
            text-align: left;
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
                    <div class="auth-alert" role="alert">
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
                    <button type="button" class="fp-link-btn" id="openForgotModal">Forgot password?</button>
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
    <div class="fp-backdrop" id="forgotModal" aria-hidden="true">
        <div class="fp-modal" role="dialog" aria-modal="true" aria-labelledby="fpTitle">
            <div class="fp-head">
                <div>
                    <small class="fp-eyebrow">ACCOUNT RECOVERY</small>
                    <h3 id="fpTitle">Forgot Password</h3>
                </div>
                <button type="button" class="fp-close" id="closeForgotModal" aria-label="Close">×</button>
            </div>

            <div id="fpAlert" class="fp-alert" hidden></div>

            <form id="fpVerifyForm" method="post" action="login.php">
                <input type="hidden" name="fp_action" value="verify_questions">

                <div class="fp-field">
                    <label for="fpIdentifier">Student email or matric number</label>
                    <input type="text" id="fpIdentifier" name="identifier"
                        placeholder="e.g. nomatric@student.umpsa.edu.my" required>
                </div>

                <div class="fp-field">
                    <label for="fpA1">1) What was your childhood nickname?</label>
                    <input type="hidden" name="q1" value="childhood_nickname">
                    <input type="text" id="fpA1" name="a1" placeholder="e.g. Razif" required>
                </div>

                <div class="fp-field">
                    <label for="fpA2">2) What high school did you attend?</label>
                    <input type="hidden" name="q2" value="high_school">
                    <input type="text" id="fpA2" name="a2" placeholder="e.g. SMK Batu Putih" required>
                </div>

                <div class="fp-field">
                    <label for="fpA3">3) In what city were you born?</label>
                    <input type="hidden" name="q3" value="birth_city">
                    <input type="text" id="fpA3" name="a3" placeholder="e.g. Port Dickson" required>
                </div>

                <button type="submit" class="fp-btn">Verify Security Answers →</button>
            </form>

            <form id="fpResetForm" method="post" action="login.php" hidden>
                <input type="hidden" name="fp_action" value="reset_password">
                <input type="hidden" name="reset_token" id="fpResetToken">

                <div class="fp-field">
                    <label for="fpNewPass">New password</label>
                    <input type="password" id="fpNewPass" name="new_password" minlength="8" required>
                </div>

                <div class="fp-field">
                    <label for="fpConfirmPass">Confirm new password</label>
                    <input type="password" id="fpConfirmPass" name="confirm_password" minlength="8" required>
                </div>

                <button type="submit" class="fp-btn">Update Password</button>
            </form>
        </div>
    </div>

    <script src="assets/js/script.js"></script>
    <script>
        const fpModal = document.getElementById('forgotModal');
        const fpAlert = document.getElementById('fpAlert');
        const verifyForm = document.getElementById('fpVerifyForm');
        const resetForm = document.getElementById('fpResetForm');

        function setFpAlert(msg, type) {
            fpAlert.textContent = msg;
            fpAlert.className = 'fp-alert ' + type;
            fpAlert.hidden = false;
        }

        document.getElementById('openForgotModal')?.addEventListener('click', () => {
            fpAlert.hidden = true;
            verifyForm.hidden = false;
            resetForm.hidden = true;
            fpModal.classList.add('is-open');
            fpModal.setAttribute('aria-hidden', 'false');
        });

        function closeFpModal() {
            fpModal.classList.remove('is-open');
            fpModal.setAttribute('aria-hidden', 'true');
        }

        document.getElementById('closeForgotModal')?.addEventListener('click', closeFpModal);
        fpModal?.addEventListener('click', (e) => {
            if (e.target === fpModal) closeFpModal();
        });

        verifyForm?.addEventListener('submit', async (e) => {
            e.preventDefault();
            const res = await fetch(verifyForm.action, {
                method: 'POST',
                body: new FormData(verifyForm)
            });
            const data = await res.json();
            if (!data.ok) return setFpAlert(data.message || 'Answers did not match.', 'error');

            document.getElementById('fpResetToken').value = data.reset_token;
            verifyForm.hidden = true;
            resetForm.hidden = false;
            setFpAlert('Security questions verified. Set your new password.', 'success');
        });

        resetForm?.addEventListener('submit', async (e) => {
            e.preventDefault();
            const res = await fetch(resetForm.action, {
                method: 'POST',
                body: new FormData(resetForm)
            });
            const data = await res.json();
            if (!data.ok) return setFpAlert(data.message || 'Could not update password.', 'error');

            setFpAlert('Password updated. You can log in now.', 'success');
            setTimeout(closeFpModal, 1200);
        });
    </script>
</body>

</html>