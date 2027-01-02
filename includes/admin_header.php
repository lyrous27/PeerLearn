<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$adminId = (int)($_SESSION['user_id'] ?? $_SESSION['admin_id'] ?? 1);
$adminName = 'Administrator';

if (isset($conn) && $conn instanceof mysqli) {
    try {
        // Check if `users` exists without disturbing the active connection or page queries
        $tblCheck = $conn->query("SHOW TABLES LIKE 'users'");
        if ($tblCheck && $tblCheck->num_rows > 0) {
            $tblCheck->free();

            if (!empty($_SESSION['user_id']) || !empty($_SESSION['admin_id'])) {
                $lookupId = (int)($_SESSION['user_id'] ?? $_SESSION['admin_id']);
                if ($stmt = $conn->prepare("SELECT full_name FROM users WHERE user_id = ? LIMIT 1")) {
                    $stmt->bind_param('i', $lookupId);
                    $stmt->execute();
                    $res = $stmt->get_result();
                    if ($row = $res->fetch_assoc()) {
                        $adminId = $lookupId;
                        if (!empty($row['full_name'])) {
                            $adminName = $row['full_name'];
                        }
                    }
                    $stmt->close();
                }
            } elseif ($res = $conn->query("SELECT user_id, full_name FROM users WHERE role = 'ADMIN' ORDER BY user_id ASC LIMIT 1")) {
                if ($row = $res->fetch_assoc()) {
                    $adminId = (int)$row['user_id'];
                    if (!empty($row['full_name'])) {
                        $adminName = $row['full_name'];
                    }
                }
                $res->free();
            }
        } elseif ($tblCheck) {
            $tblCheck->free();
        }
    } catch (Throwable $e) {
    }
}

$adminCode = 'ADMIN-' . str_pad((string)max(1, $adminId), 2, '0', STR_PAD_LEFT);
?>
<header class="top">
    <button class="menu" type="button" aria-label="Menu" onclick="document.querySelector('.side').classList.toggle('open')">☰</button>
    <div class="top-right" style="position:relative;display:flex;align-items:center;gap:12px;margin-left:auto;flex-shrink:0;">
        <div class="me">
            <span class="av">AD</span>
            <div>
                <b>Administrator</b><br>
                <small><?= htmlspecialchars($adminCode, ENT_QUOTES, 'UTF-8') ?> · SYSTEM ACTIVE</small>
            </div>
        </div>
    </div>
</header>