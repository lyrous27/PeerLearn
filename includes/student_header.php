<?php

/* shared header tuk student pages, ganti matric_no, profile, name yg diambil dari user_profiles */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../config/db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit();
}

$headerUserId = (int) $_SESSION['user_id'];
$headerUser = [
    'full_name' => 'Student',
    'role' => 'Student',
    'matric_no' => '',
    'profile_photo' => null,
];

$headerStmt = $conn->prepare("
    SELECT full_name, role, matric_no, profile_photo
    FROM user_profiles
    WHERE user_id = ?
    LIMIT 1
");
if ($headerStmt) {
    $headerStmt->bind_param("i", $headerUserId);
    $headerStmt->execute();
    $fetchedHeader = $headerStmt->get_result()->fetch_assoc();
    if ($fetchedHeader) {
        $headerUser = array_merge($headerUser, $fetchedHeader);
    }
    $headerStmt->close();
}

$headerName = trim((string) ($headerUser['full_name'] ?? 'Student'));
if ($headerName === '') {
    $headerName = 'Student';
}
$headerRole = ucfirst(strtolower(trim((string) ($headerUser['role'] ?? 'Student'))));
$headerMatric = trim((string) ($headerUser['matric_no'] ?? ''));

$nameParts = preg_split('/\s+/', $headerName);
$headerInitials = strtoupper(
    substr($nameParts[0] ?? 'S', 0, 1) .
        (isset($nameParts[1]) ? substr($nameParts[1], 0, 1) : substr($nameParts[0] ?? 'T', 1, 1))
);

$headerAvatarUrl = !empty($headerUser['profile_photo'])
    ? '../uploads/avatars/' . rawurlencode(basename((string) $headerUser['profile_photo']))
    : null;
?>
<header class="top">
    <button class="menu" type="button" aria-label="Menu">☰</button>

    <?php if (empty($hideHeaderSearch)): ?>
        <input type="search" placeholder="Search tutors, subjects, or bookings...">
    <?php endif; ?>

    <div class="me">
        <?php if ($headerAvatarUrl !== null): ?>
            <img id="headerAvatarImg" class="av" src="<?= htmlspecialchars($headerAvatarUrl) ?>"
                alt="<?= htmlspecialchars($headerName) ?>" style="object-fit: cover;">
            <span id="headerAvatarFallback" class="av"
                style="display: none;"><?= htmlspecialchars($headerInitials) ?></span>
        <?php else: ?>
            <img id="headerAvatarImg" class="av" src="" alt="<?= htmlspecialchars($headerName) ?>"
                style="object-fit: cover; display: none;">
            <span id="headerAvatarFallback" class="av"><?= htmlspecialchars($headerInitials) ?></span>
        <?php endif; ?>
        <div>
            <b><?= htmlspecialchars($headerName) ?></b><br>
            <small><?= htmlspecialchars($headerRole) ?><?= $headerMatric !== '' ? ' &bull; ' . htmlspecialchars($headerMatric) : '' ?></small>
        </div>
    </div>
</header>