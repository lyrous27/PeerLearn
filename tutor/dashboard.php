<?php
/* PeerLearn -- Member 2
 * tutor/dashboard.php  --  "My tutoring slots"
 *
 * This file only renders. All SQL is in includes/slot_functions.php,
 * so the interface owner can restyle the HTML freely.
 */
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/slot_functions.php';

$tutorId = require_tutor();
$slots   = getMySlots($conn, $tutorId);
$summary = getSlotSummary($conn, $tutorId);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <title>My Tutoring Slots -- PeerLearn</title>
  <style>
    body  { font-family: system-ui, sans-serif; margin: 40px; color: #222; }
    table { border-collapse: collapse; width: 100%; margin-top: 16px; }
    th, td { border: 1px solid #d6d6d6; padding: 8px 10px; text-align: left; }
    th    { background: #f4f4f4; }
    .stats span { display: inline-block; margin-right: 18px; }
    .msg  { padding: 10px 14px; border-radius: 6px; margin: 14px 0; }
    .ok   { background: #e6f6ea; border: 1px solid #b7e2c0; }
    .err  { background: #fdecec; border: 1px solid #f3bdbd; }
    .Available { color: #087f23; font-weight: 600; }
    .Booked    { color: #b26a00; font-weight: 600; }
    .Completed, .Cancelled { color: #777; }
    button { cursor: pointer; }
  </style>
</head>
<body>

<h1>My Tutoring Slots</h1>

<?php if (isset($_GET['created'])): ?>
  <div class="msg ok">Slot created.</div>
<?php elseif (isset($_GET['cancelled'])): ?>
  <div class="msg ok">Slot cancelled.</div>
<?php elseif (isset($_GET['error'])): ?>
  <div class="msg err"><?= htmlspecialchars($_GET['error']) ?></div>
<?php endif; ?>

<p class="stats">
  <span>Total: <strong><?= $summary['total'] ?></strong></span>
  <span>Available: <strong><?= $summary['available'] ?></strong></span>
  <span>Booked: <strong><?= $summary['booked'] ?></strong></span>
  <span>Completed: <strong><?= $summary['completed'] ?></strong></span>
</p>

<p><a href="create_slot.php">+ Offer a new slot</a></p>

<?php if (empty($slots)): ?>
  <p>You have not offered any slots yet.</p>
<?php else: ?>
<table>
  <tr>
    <th>Subject</th>
    <th>Date</th>
    <th>Start time</th>
    <th>Status</th>
    <th>Bookings</th>
    <th>Agenda</th>
    <th>Action</th>
  </tr>
  <?php foreach ($slots as $s): ?>
  <tr>
    <td><?= htmlspecialchars($s['subject_code']) ?><br><small><?= htmlspecialchars($s['subject_name']) ?></small></td>
    <td><?= htmlspecialchars($s['date']) ?></td>
    <td><?= htmlspecialchars(substr($s['time'], 0, 5)) ?></td>
    <td class="<?= htmlspecialchars($s['status']) ?>"><?= htmlspecialchars($s['status']) ?></td>
    <td><?= (int) $s['bookings'] ?></td>
    <td><?= htmlspecialchars($s['agenda'] ?? '') ?></td>
    <td>
      <?php if ($s['status'] === 'Available'): ?>
        <form method="post" action="cancel_slot.php"
              onsubmit="return confirm('Cancel this slot?');">
          <input type="hidden" name="slot_id" value="<?= (int) $s['slot_id'] ?>">
          <button type="submit">Cancel</button>
        </form>
      <?php else: ?>
        &mdash;
      <?php endif; ?>
    </td>
  </tr>
  <?php endforeach; ?>
</table>
<?php endif; ?>

</body>
</html>
