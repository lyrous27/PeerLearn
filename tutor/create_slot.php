<?php
/* PeerLearn -- Member 2
 * tutor/create_slot.php  --  offer a new slot
 *
 * The form is plain HTML; every rule (24 hours ahead, no duplicate
 * date + time) is checked inside createSlot() on the server.
 */
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/slot_functions.php';

$tutorId = require_tutor();
$subjects = getSubjects($conn);
$error = '';

$old = [
  'subject_id' => '',
  'date' => date('Y-m-d', strtotime('+1 day')),
  'time' => '10:00',
  'agenda' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $old = [
    'subject_id' => $_POST['subject_id'] ?? '',
    'date' => $_POST['date'] ?? '',
    'time' => $_POST['time'] ?? '',
    'agenda' => trim($_POST['agenda'] ?? ''),
  ];

  $result = createSlot(
    $conn,
    $tutorId,
    (int) $old['subject_id'],
    (string) $old['date'],
    (string) $old['time'],
    (string) $old['agenda']
  );

  if ($result['ok']) {
    header('Location: dashboard.php?created=1');
    exit;
  }

  $error = $result['error'];
}

$minDate = date('Y-m-d', strtotime('+1 day'));
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">

  <title>Offer a Slot -- PeerLearn</title>
  <style>
    body {
      font-family: system-ui, sans-serif;
      margin: 40px;
      max-width: 560px;
      color: #222;
    }

    label {
      display: block;
      margin-top: 14px;
      font-weight: 600;
    }

    input,
    select,
    textarea {
      width: 100%;
      padding: 8px;
      box-sizing: border-box;
      margin-top: 4px;
    }

    .err {
      background: #fdecec;
      border: 1px solid #f3bdbd;
      padding: 10px 14px;
      border-radius: 6px;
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

  <h1>Offer a New Slot</h1>
  <p><a href="dashboard.php">&larr; Back to my slots</a></p>

  <?php if ($error !== ''): ?>
    <p class="err"><?= htmlspecialchars($error) ?></p>
  <?php endif; ?>

  <form method="post" action="create_slot.php">
    <label for="subject_id">Subject</label>
    <select id="subject_id" name="subject_id" required>
      <option value="">-- choose a subject --</option>
      <?php foreach ($subjects as $sub): ?>
        <option value="<?= (int) $sub['subject_id'] ?>" <?= ((string) $old['subject_id'] === (string) $sub['subject_id']) ? 'selected' : '' ?>>
          <?= htmlspecialchars($sub['subject_code'] . ' - ' . $sub['subject_name']) ?>
        </option>
      <?php endforeach; ?>
    </select>

    <label for="date">Date</label>
    <input type="date" id="date" name="date" required min="<?= htmlspecialchars($minDate) ?>"
      value="<?= htmlspecialchars((string) $old['date']) ?>">
    <small class="hint">Must be at least 24 hours from now.</small>

    <label for="time">Start time</label>
    <input type="time" id="time" name="time" required value="<?= htmlspecialchars((string) $old['time']) ?>">

    <label for="agenda">What will you cover?</label>
    <textarea id="agenda" name="agenda" rows="4"><?= htmlspecialchars((string) $old['agenda']) ?></textarea>

    <button type="submit">Create slot</button>
  </form>

</body>

</html>