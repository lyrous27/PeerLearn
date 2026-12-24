<?php
/* PeerLearn -- Member 2
 * book_slot.php  --  BOOKING CREATION
 *
 * Lists the slots a student is allowed to book and creates the booking
 * row. All SQL lives in includes/slot_functions.php (createBooking), and
 * the slot is locked inside a transaction so two students cannot take
 * the same slot.
 */
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/slot_functions.php';

$studentId = require_user();
$slots     = getAvailableSlots($conn, $studentId);
$error     = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $result = createBooking($conn, $studentId, (int) ($_POST['slot_id'] ?? 0));

    if ($result['ok']) {
        header('Location: book_slot.php?booked=' . (int) $result['booking_id']);
        exit;
    }

    $error = $result['error'];
}

$bookedId = isset($_GET['booked']) ? (int) $_GET['booked'] : 0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Book a Session -- PeerLearn</title>
  <style>
    body  { font-family: system-ui, sans-serif; margin: 40px; color: #222; }
    table { border-collapse: collapse; width: 100%; margin-top: 16px; }
    th, td { border: 1px solid #d6d6d6; padding: 8px 10px; text-align: left; }
    th    { background: #f4f4f4; }
    .msg  { padding: 10px 14px; border-radius: 6px; margin: 14px 0; }
    .ok   { background: #e6f6ea; border: 1px solid #b7e2c0; }
    .err  { background: #fdecec; border: 1px solid #f3bdbd; }
    button { cursor: pointer; }
  </style>
</head>
<body>

<h1>Book a Tutoring Session</h1>

<?php if ($bookedId > 0): ?>
  <div class="msg ok">
    Booking #<?= $bookedId ?> created. It is pending until the tutor confirms it.
  </div>
<?php endif; ?>

<?php if ($error !== ''): ?>
  <div class="msg err"><?= htmlspecialchars($error) ?></div>
<?php endif; ?>

<?php if (empty($slots)): ?>
  <p>There are no available slots right now. Please check again later.</p>
<?php else: ?>
<table>
  <tr>
    <th>Subject</th>
    <th>Tutor</th>
    <th>Date</th>
    <th>Start time</th>
    <th>Agenda</th>
    <th>Action</th>
  </tr>
  <?php foreach ($slots as $s): ?>
  <tr>
    <td>
      <?= htmlspecialchars($s['subject_code']) ?><br>
      <small><?= htmlspecialchars($s['subject_name']) ?></small>
    </td>
    <td><?= htmlspecialchars($s['tutor']) ?></td>
    <td><?= htmlspecialchars($s['date']) ?></td>
    <td><?= htmlspecialchars(substr($s['time'], 0, 5)) ?></td>
    <td><?= htmlspecialchars($s['agenda'] ?? '') ?></td>
    <td>
      <form method="post" action="book_slot.php"
            onsubmit="return confirm('Book this slot?');">
        <input type="hidden" name="slot_id" value="<?= (int) $s['slot_id'] ?>">
        <button type="submit">Book</button>
      </form>
    </td>
  </tr>
  <?php endforeach; ?>
</table>
<?php endif; ?>

<p><a href="index.php">&larr; Back to home</a></p>

</body>
</html>
