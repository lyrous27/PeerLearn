<?php
/* PeerLearn -- Member 2
 * tutor/cancel_slot.php  --  POST-only cancel handler
 *
 * Never prints anything: it calls cancelSlot() and redirects back to the
 * dashboard with a message code in the query string.
 */
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/slot_functions.php';

$tutorId = require_tutor();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: dashboard.php');
    exit;
}

$slotId = (int) ($_POST['slot_id'] ?? 0);
$result = cancelSlot($conn, $tutorId, $slotId);

if ($result['ok']) {
    header('Location: dashboard.php?cancelled=1');
    exit;
}

header('Location: dashboard.php?error=' . urlencode($result['error']));
exit;
