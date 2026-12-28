<?php
require_once __DIR__ . '/config/db.php';

$message = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $email = trim($_POST['email'] ?? '');
  $password = $_POST['password'] ?? '';
  $confirm_password = $_POST['confirm_password'] ?? '';

  if ($email === '' || $password === '') {
    $message = "Please fill in all required fields.";
  } else if ($password !== $confirm_password) {
    $message = "Passwords do not match.";
  } else {
    $password_hash = password_hash($password, PASSWORD_DEFAULT);
    $role = 'STUDENT';
    $matric_for_file = trim($_POST['matric_no'] ?? $_POST['matric'] ?? 'student');

    $profilePhotoFilename = null;
    if (!empty($_FILES['student_card']['name']) && $_FILES['student_card']['error'] === UPLOAD_ERR_OK) {
      $allowedExt = ['jpg', 'jpeg', 'png', 'webp'];
      $ext = strtolower(pathinfo($_FILES['student_card']['name'], PATHINFO_EXTENSION));

      if (in_array($ext, $allowedExt, true) && $_FILES['student_card']['size'] <= 5 * 1024 * 1024) {
        $avatarDir = __DIR__ . '/uploads/avatars/';
        if (!is_dir($avatarDir)) {
          mkdir($avatarDir, 0775, true);
        }

        $safeBase = preg_replace('/[^A-Za-z0-9_-]/', '_', $matric_for_file !== '' ? $matric_for_file : 'student');
        $newFilename = 'id_' . $safeBase . '_' . time() . '.' . $ext;

        if (move_uploaded_file($_FILES['student_card']['tmp_name'], $avatarDir . $newFilename)) {
          $profilePhotoFilename = $newFilename;
        }
      }
    }

    $full_name = trim($_POST['full_name'] ?? '');
    $matric_no = trim($_POST['matric'] ?? $_POST['matric_no'] ?? '');
    $faculty = trim($_POST['faculty'] ?? '');
    $programme = trim($_POST['programme'] ?? '');
    $semester = trim($_POST['semester'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $sec_q1_raw = strtolower(trim($_POST['security_q1'] ?? ''));
    $sec_q2_raw = strtolower(trim($_POST['security_q2'] ?? ''));
    $sec_q3_raw = strtolower(trim($_POST['security_q3'] ?? ''));

    $security_q1 = $sec_q1_raw !== '' ? password_hash($sec_q1_raw, PASSWORD_DEFAULT) : null;
    $security_q2 = $sec_q2_raw !== '' ? password_hash($sec_q2_raw, PASSWORD_DEFAULT) : null;
    $security_q3 = $sec_q3_raw !== '' ? password_hash($sec_q3_raw, PASSWORD_DEFAULT) : null;

    $stmt = $conn->prepare("INSERT INTO user_profiles (role, contact_info, full_name, matric_no, faculty, programme, semester, phone, password_hash, security_q1, security_q2, security_q3, profile_photo) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    $stmt->bind_param("sssssssssssss", $role, $email, $full_name, $matric_no, $faculty, $programme, $semester, $phone, $password_hash, $security_q1, $security_q2, $security_q3, $profilePhotoFilename);

    if ($stmt->execute()) {
      $new_user_id = $conn->insert_id;

      $mainSubjects = ['Mathematics', 'Additional Mathematics', 'Physics', 'English'];
      $postedGrades = $_POST['spm_grades'] ?? [];

      $spmStmt = $conn->prepare("
                INSERT INTO student_spm_result (user_id, subject_name, grade, qualification_status)
                VALUES (?, ?, ?, 'Pending')
            ");

      foreach ($mainSubjects as $subject) {
        $grade = trim($postedGrades[$subject] ?? '');
        if ($grade !== '') {
          $spmStmt->bind_param("iss", $new_user_id, $subject, $grade);
          $spmStmt->execute();
        }
      }

      if (!empty($_POST['selected_subjects']) && is_array($_POST['selected_subjects'])) {
        $selStmt = $conn->prepare("INSERT INTO student_subjects (user_id, subject_id) VALUES (?, ?)");
        if ($selStmt) {
          foreach ($_POST['selected_subjects'] as $rawSubjId) {
            $subjId = (int) $rawSubjId;
            if ($subjId > 0) {
              $selStmt->bind_param("ii", $new_user_id, $subjId);
              $selStmt->execute();
            }
          }
          $selStmt->close();
        }
      }

      $message = "Registration successful! Your account has been registered.";
    } else {
      $message = "Error to register account:" . $stmt->error;
    }
    $stmt->close();
  }
}

$registerSubjects = [];
if (isset($conn)) {
  $subjQuery = $conn->query("SELECT subject_id, subject_code, subject_name FROM subject ORDER BY subject_code ASC");
  if ($subjQuery) {
    while ($row = $subjQuery->fetch_assoc()) {
      $registerSubjects[] = $row;
    }
  }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>PeerLearn | Register </title>
  <link
    href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;700&family=Manrope:wght@700;800&display=swap"
    rel="stylesheet">
  <link rel="stylesheet" href="assets/css/style.css">
  <link rel="stylesheet" href="assets/css/login-register-bg.css">
</head>

<body>

  <header>
    <div class=" logo"><img src="assets/images/logo.jpeg" alt="PeerLearn"></div>
    <div>UMPSA Peer Tutoring Portal</div>
  </header>

  <main class="login-register-page">
    <section class="card login-register-card">
      <div class="card-head">
        <div class="logo"><img src="assets/images/logo.jpeg" alt="PeerLearn"></div>
        <div>
          <h2>UMPSA Peer Tutoring Portal</h2>
          <p>Universiti Malaysia Pahang Al-Sultan Abdullah</p>
        </div>
      </div>

      <div class="tabs">
        <a class="tab" href="login.php">LOGIN</a>
        <a class="tab active" href="register.php">REGISTER</a>
      </div>

      <form id="register" method="post" enctype="multipart/form-data">
        <div class="eyebrow">STUDENT REGISTRATION</div>
        <?php if ($message !== ""): ?>
          <?php
          $isErrorMsg =
            stripos($message, 'error') !== false ||
            stripos($message, 'do not match') !== false ||
            stripos($message, 'please fill') !== false;
          ?>
          <div class="auth-alert <?= $isErrorMsg ? 'auth-alert--error' : '' ?>"
            role="<?= $isErrorMsg ? 'alert' : 'status' ?>">
            <?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?>
          </div>
        <?php endif; ?>
        <h1>CREATE YOUR PEERLEARN ACCOUNT</h1>
        <p class="sub">Campus Peer Tutor Booking System | UMPSA</p>
        <ol class="wizard">
          <li class="on">STEP 01<br><b>PERSONAL INFORMATION</b></li>

          <li>STEP 02<br>
            <b>ACADEMIC INFORMATION</b>
          </li>

          <li>STEP 03<br>
            <b>DOCUMENT UPLOAD</b>
          </li>
        </ol>

        <fieldset class="step">
          <div class="intro">
            <b>STEP 1: PERSONAL INFORMATION</b>
            <br>Enter your details exactly as shown in your student records.
          </div>
          <label class="f">Full Name<input type="text" name="full_name" placeholder="Enter your full name"
              required></label>
          <div class="two"><label class="f">Matric Number<input type="text" name="matric" placeholder="e.g. CB21045"
                required></label>
            <label class="f">Student Email<input type="email" name="email" placeholder="nomatric@student.umpsa.edu.my"
                required></label>
            <label class="f">Password<input type="password" name="password" placeholder="Create a password" required
                id="pw1" minlength="8" pattern="(?=.*[A-Za-z])(?=.*[0-9]).{8,}"
                title="At least 8 characters with letters and numbers"></label>
            <label class="f">Confirm Password<input type="password" name="confirm_password"
                placeholder="Re-enter your password" required id="pw2"></label>
          </div><label class="show"><input type="checkbox" id="showpw"> Show password</label>
        </fieldset>

        <fieldset class="step" hidden>
          <div class="intro">
            <b>STEP 2: ACADEMIC INFORMATION</b>
            <br>Tell us about your studies.
          </div>
          <label class="f">Faculty<select name="faculty" required>
              <option value="">Select faculty</option>
              <option>Faculty of Computing</option>
              <option>Other</option>
            </select></label>

          <label class="f">Course / Programme<input type="text" name="programme"
              placeholder="e.g. Diploma of Computer Science" required></label>
          <div class="f" style="margin-top:12px;">
            <span style="display:block; font-weight:600; margin-bottom:6px;">
              Selected Subjects
            </span>

            <div style="display:grid; grid-template-columns:repeat(2, minmax(0, 1fr)); gap:8px;">

              <?php if (!empty($registerSubjects)): ?>
                <?php foreach ($registerSubjects as $subj): ?>
                  <?php $sid = (int) $subj['subject_id']; ?>

                  <label
                    style="display:flex; align-items:center; gap:10px; padding:10px; border:1px solid #d1d5db; border-radius:8px; cursor:pointer; min-height:45px; box-sizing:border-box;">

                    <input type="checkbox" name="selected_subjects[]" value="<?= $sid ?>"
                      style="width:14px; height:14px; flex-shrink:0; margin:0;">

                    <span style="font-size:13px; font-weight:400;">
                      <strong>
                        <?= htmlspecialchars($subj['subject_code']) ?>
                      </strong>
                      <span style="font-weight:400;">
                        <?= htmlspecialchars($subj['subject_name']) ?>
                      </span>
                    </span>

                  </label>

                <?php endforeach; ?>
              <?php else: ?>
                <p>No subjects available right now.</p>
              <?php endif; ?>

            </div>
          </div>

          <div class="two">
            <label class="f">Mathematics (SPM Grade)
              <select name="spm_grades[Mathematics]" required>
                <option value="">Select grade</option>
                <option value="A+">A+</option>
                <option value="A">A</option>
                <option value="A-">A-</option>
                <option value="B+">B+</option>
                <option value="B">B</option>
                <option value="C+">C+</option>
                <option value="C">C</option>
                <option value="D">D</option>
                <option value="E">E</option>
                <option value="G">G</option>
              </select>
            </label>

            <label class="f">Additional Mathematics (SPM Grade)
              <select name="spm_grades[Additional Mathematics]" required>
                <option value="">Select grade</option>
                <option value="A+">A+</option>
                <option value="A">A</option>
                <option value="A-">A-</option>
                <option value="B+">B+</option>
                <option value="B">B</option>
                <option value="C+">C+</option>
                <option value="C">C</option>
                <option value="D">D</option>
                <option value="E">E</option>
                <option value="G">G</option>
              </select>
            </label>
          </div>

          <div class="two">
            <label class="f">Physics (SPM Grade)
              <select name="spm_grades[Physics]" required>
                <option value="">Select grade</option>
                <option value="A+">A+</option>
                <option value="A">A</option>
                <option value="A-">A-</option>
                <option value="B+">B+</option>
                <option value="B">B</option>
                <option value="C+">C+</option>
                <option value="C">C</option>
                <option value="D">D</option>
                <option value="E">E</option>
                <option value="G">G</option>
              </select>
            </label>

            <label class="f">English (SPM Grade)
              <select name="spm_grades[English]" required>
                <option value="">Select grade</option>
                <option value="A+">A+</option>
                <option value="A">A</option>
                <option value="A-">A-</option>
                <option value="B+">B+</option>
                <option value="B">B</option>
                <option value="C+">C+</option>
                <option value="C">C</option>
                <option value="D">D</option>
                <option value="E">E</option>
                <option value="G">G</option>
              </select>
            </label>
          </div>
          <div class="two">
            <label class="f">Current Semester<input type="number" name="semester" placeholder="e.g. 1" required min="1"
                max="6"></label>
            <label class="f">Contact Number<input type="tel" name="phone" placeholder="e.g. 012-000 0000"
                required></label>
          </div>
        </fieldset>

        <fieldset class="step" hidden>
          <div class="intro">
            <b>STEP 3: DOCUMENT UPLOAD</b>
            <br>Insert files.
          </div>
          <label class="f">Student ID Card (PDF or image)<input type="file" name="student_card" placeholder="" required
              accept=".pdf,image/*"></label>
          <div class="sec-questions" style="margin-top: 14px; display: grid; gap: 10px;">
            <label class="f">Security Question 1: What was your childhood nickname?
              <input type="text" name="security_q1" placeholder="Enter your answer" required>
            </label>
            <label class="f">Security Question 2: What high school did you attend?
              <input type="text" name="security_q2" placeholder="Enter your answer" required>
            </label>
            <label class="f">Security Question 3: In what city were you born?
              <input type="text" name="security_q3" placeholder="Enter your answer" required>
            </label>
          </div>
        </fieldset>
        <div class="wnav"><button type="button" id="back">← Return to Login</button><small id="stepno">STEP 1 OF
            3</small>
          <button type="submit" class="btn" id="next">NEXT →</button>
        </div>
        <p class="msg" role="status"></p>
      </form>
    </section>
  </main>

  <footer>© 2026 PeerLearn &nbsp;•&nbsp; Universiti Malaysia Pahang Al-Sultan Abdullah (UMPSA) </footer>

  <script src="assets/js/register.js"></script>
</body>

</html>