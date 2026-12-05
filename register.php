<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>PeerLearn | Register </title>
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;700&family=Manrope:wght@700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/css/style.css">
</head>
<body>

<header>
  <div class="logo"><img src="assets/images/logo.jpeg" alt="PeerLearn"></div>
  <div>UMPSA Peer Tutoring Portal</div>
</header>

<main>
  <section class="card wide">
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
      <h1>CREATE YOUR PEERLEARN ACCOUNT</h1>
      <p class="sub">Campus Peer Tutor Booking System | UMPSA</p>
      <ol class="wizard"><li class="on">STEP 01<br><b>PERSONAL INFORMATION</b></li>

      <li>STEP 02<br>
      <b>ACADEMIC INFORMATION</b></li>

      <li>STEP 03<br>
      <b>DOCUMENT UPLOAD</b></li></ol>

<fieldset class="step"><div class="intro">
  <b>STEP 1: PERSONAL INFORMATION</b>
      <br>Enter your details exactly as shown in your student records.</div>
      <label class="f">Full Name<input type="text" name="full_name" placeholder="Enter your full name" required ></label>
      <div class="two"><label class="f">Matric Number<input type="text" name="matric" placeholder="e.g. CB21045" required ></label>
      <label class="f">Student Email<input type="email" name="email" placeholder="nomatric@student.umpsa.edu.my" required ></label>
      <label class="f">Password<input type="password" name="password" placeholder="Create a password" required id="pw1" minlength="8" pattern="(?=.*[A-Za-z])(?=.*[0-9]).{8,}" title="At least 8 characters with letters and numbers"></label>
      <label class="f">Confirm Password<input type="password" name="confirm_password" placeholder="Re-enter your password" required id="pw2"></label>
    </div><label class="show"><input type="checkbox" id="showpw"> Show password</label></fieldset>

<fieldset class="step" hidden><div class="intro">
  <b>STEP 2: ACADEMIC INFORMATION</b>
  <br>Tell us about your studies.</div>
  <label class="f">Faculty<select name="faculty" required>
    <option value="">Select faculty</option>
    <option>Faculty of Computing</option>
    <option>Other</option></select></label>

    <label class="f">Course / Programme<input type="text" name="programme" placeholder="e.g. Diploma of Computer Science" required ></label>
    <div class="two">
      <label class="f">Current Semester<input type="number" name="semester" placeholder="e.g. 1" required min="1" max="6"></label>
      <label class="f">Contact Number<input type="tel" name="phone" placeholder="e.g. 012-000 0000" required ></label></div></fieldset>

<fieldset class="step" hidden>
  <div class="intro">
    <b>STEP 3: DOCUMENT UPLOAD</b>
    <br>Insert files.</div>
    <label class="f">SPM Result Slip (PDF or image)<input type="file" name="spm_slip" placeholder="" required accept=".pdf,image/*"></label>
    <label class="f">Student ID Card (PDF or image)<input type="file" name="student_card" placeholder="" required accept=".pdf,image/*"></label></fieldset>
      <div class="wnav"><button type="button" id="back">← Return to Login</button><small id="stepno">STEP 1 OF 3</small>
      <button type="submit" class="btn" id="next">NEXT →</button></div>
      <p class="msg" role="status"></p>
    </form>
  </section>
</main>

<footer>© 2026 PeerLearn &nbsp;•&nbsp; Universiti Malaysia Pahang Al-Sultan Abdullah (UMPSA) </footer>
<button class="help" type="button" aria-label="Help" onclick="alert('This is a prototype. Do not enter a real password.')">?</button>

<script src="assets/js/register.js"></script>
</body>
</html>
