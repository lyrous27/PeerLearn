<?php
/* PeerLearn -- Member 2
 * tutor/setup.php  --  TUTOR SETUP
 *
 * The SDD has no separate tutor table, so "tutor setup" is the step that
 * turns a Student account into a Tutor account (USER_PROFILES.role).
 * After this, the tutor can offer slots in create_slot.php -- that is how
 * they show which subjects they teach.
 */
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/slot_functions.php';

$userId = require_user();
$profile = getMyProfile($conn, $userId);
$error = '';
$notice = '';

if ($profile === null) {
  header('Location: ../login.php');
  exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $result = becomeTutor($conn, $userId);

  if ($result['ok']) {
    header('Location: setup.php?became=1');
    exit;
  }

  $error = $result['error'];
}

if (isset($_GET['became'])) {
  $notice = 'Your account is now a tutor account.';
}

$role = strtoupper((string) $profile['role']);
$isTutor = ($role === 'TUTOR');
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="utf-8">
  <title>Tutor Setup -- PeerLearn</title>
  <style>
    body {
      font-family: system-ui, sans-serif;
      margin: 40px;
      max-width: 560px;
      color: #222;
    }

    table {
      border-collapse: collapse;
      margin-top: 14px;
    }

    th,
    td {
      border: 1px solid #d6d6d6;
      padding: 8px 12px;
      text-align: left;
    }

    th {
      background: #f4f4f4;
      width: 140px;
    }

    .msg {
      padding: 10px 14px;
      border-radius: 6px;
      margin: 14px 0;
    }

    .ok {
      background: #e6f6ea;
      border: 1px solid #b7e2c0;
    }

    .err {
      background: #fdecec;
      border: 1px solid #f3bdbd;
    }

    .hint {
      color: #666;
      font-size: 0.9em;
    }

    button {
      margin-top: 18px;
      padding: 9px 18px;
      cursor: pointer;
    }
  </style>
</head>

<body>

  <h1>Tutor Setup</h1>

  <?php if ($notice !== ''): ?>
    <p class="msg ok"><?= htmlspecialchars($notice) ?></p>
  <?php endif; ?>

  <?php if ($error !== ''): ?>
    <p class="msg err"><?= htmlspecialchars($error) ?></p>
  <?php endif; ?>

  <table>
    <tr>
      <th>Account</th>
      <td><?= htmlspecialchars($profile['contact_info']) ?></td>
    </tr>
    <tr>
      <th>Role</th>
      <td><?= htmlspecialchars($role) ?></td>
    </tr>
  </table>

  <?php if ($isTutor): ?>
    <p class="msg ok">This account is already set up as a tutor.</p>
    <p><a href="dashboard.php">Go to My Tutoring Slots &rarr;</a></p>
  <?php else: ?>
    <p class="hint">
      Registering as a tutor lets you offer tutoring slots. You then choose which
      subject each slot is for, so there is no separate subject list to fill in.
    </p>
    <form method="post" action="setup.php" onsubmit="return confirm('Register this account as a tutor?');">
      <button type="submit">Register as a tutor</button>
    </form>
  <?php endif; ?>

  <p><a href="../index.php">&larr; Back to home</a></p>

</body>

</html>