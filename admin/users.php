<?php
require_once __DIR__ . '/../config/db.php';
$conn->set_charset("utf8mb4");

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action      = strtolower(trim($_POST['action'] ?? 'add'));
    $userId      = (int) ($_POST['user_id'] ?? 0);
    $fullName    = trim($_POST['name'] ?? '');
    $contactInfo = trim($_POST['email'] ?? '');
    $roleInput   = strtoupper(trim($_POST['role'] ?? 'STUDENT'));

    if ($roleInput === 'PEER TUTOR' || $roleInput === 'TUTOR') {
        $dbRole = 'TUTOR';
    } elseif ($roleInput === 'ADMIN') {
        $dbRole = 'ADMIN';
    } else {
        $dbRole = 'STUDENT';
    }

    if ($action === 'edit' && $userId > 0 && $fullName !== '' && $contactInfo !== '') {
        $stmt = $conn->prepare("UPDATE user_profiles SET role = ?, full_name = ?, contact_info = ? WHERE user_id = ?");
        $stmt->bind_param("sssi", $dbRole, $fullName, $contactInfo, $userId);
        $stmt->execute();
        $stmt->close();
    } elseif ($fullName !== '' && $contactInfo !== '') {
        $defaultHash = password_hash("PeerLearn123", PASSWORD_DEFAULT);
        $action = $_POST['action'] ?? 'add';
        $fullName = trim($_POST['name'] ?? '');
        $contactInfo = trim($_POST['email'] ?? '');
        $roleInput = strtoupper(trim($_POST['role'] ?? 'STUDENT'));

        $dbRole = ($roleInput === 'PEER TUTOR' || $roleInput === 'TUTOR') ? 'TUTOR' : (($roleInput === 'ADMIN') ? 'ADMIN' : 'STUDENT');

        if ($action === 'add' && $fullName !== '' && $contactInfo !== '') {
            $defaultHash = password_hash("PeerLearn123!", PASSWORD_DEFAULT);
            $stmt = $conn->prepare("INSERT INTO user_profiles (role, contact_info, full_name, password_hash) VALUES (?, ?, ?, ?)");
            $stmt->bind_param("ssss", $dbRole, $contactInfo, $fullName, $defaultHash);
            $stmt->execute();
            $stmt->close();
        }
    }
    header("Location: users.php");
    exit;
}


$users = [];
$studentCount = 0;
$tutorCount = 0;
$adminCount = 0;

$sql = "SELECT user_id, role, contact_info, full_name, matric_no, faculty, programme
        FROM user_profiles
        ORDER BY user_id ASC";
$result = $conn->query($sql);

if ($result) {
    while ($row = $result->fetch_assoc()) {
        $rawRole = strtoupper(trim($row['role'] ?? 'STUDENT'));
        if ($rawRole === 'TUTOR' || $rawRole === 'PEER TUTOR') {
            $displayRole = 'PEER TUTOR';
            $rtag = 'amber';
            $tutorCount++;
        } elseif ($rawRole === 'ADMIN') {
            $displayRole = 'ADMIN';
            $rtag = 'purple';
            $adminCount++;
        } else {
            $displayRole = 'STUDENT';
            $rtag = 'blue';
            $studentCount++;
        }

        $row['displayRole'] = $displayRole;
        $row['rtag'] = $rtag;
        $users[] = $row;
    }
}
$totalUsers = count($users);
$studentPct = $totalUsers > 0 ? round(($studentCount / $totalUsers) * 100, 1) : 0;
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PeerLearn | User Management</title>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;700&family=Manrope:wght@700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/admin.css">
</head>

<body>
    <?php include '../includes/admin_sidebar.php'; ?>

    <div class="wrap">
        <?php include '../includes/admin_header.php'; ?>

        <main>
            <div class="title">
                <div>
                    <small class="eyebrow">ADMIN PORTAL · ACCOUNT ADMINISTRATION</small>
                    <h1>User Management</h1>
                    <p>Manage and maintain PeerLearn user accounts.</p>
                </div>
                <div style="display:flex; gap:8px; align-items:center;">
                    <span class="tag green">● Account services online</span>
                    <button type="button" class="btn ghost" onclick="window.print()">Export Users</button>
                    <button type="button" class="btn" onclick="document.getElementById('userModal').classList.add('open')">+ Add User</button>
                </div>
            </div>

            <div class="grid c4">
                <div class="card stat">
                    <i class="blue">♙</i>
                    <div><small>Total Users</small><strong><?= (int)$totalUsers ?></strong><small>System directory</small></div>
                </div>
                <div class="card stat">
                    <i class="green">☺</i>
                    <div><small>Total Students</small><strong><?= (int)$studentCount ?></strong><small>96.2% of users</small></div>
                </div>
                <div class="card stat">
                    <i class="amber">✎</i>
                    <div><small>Total Peer Tutors</small><strong><?= (int)$tutorCount ?></strong><small>PT-2024-001</small></div>
                </div>
                <div class="card stat">
                    <i class="blue">✓</i>
                    <div><small>Administrators</small><strong><?= (int)$adminCount ?></strong><small>Access verified</small></div>
                </div>
            </div>

            <section class="card">
                <div class="card-h">
                    <div>
                        <small class="eyebrow">ACCOUNT DIRECTORY</small>
                        <h2>User Accounts</h2>
                    </div>
                    <span class="tag blue"><?= (int)$totalUsers ?>registered users</span>
                </div>

                <div class="filters">
                    <input type="search" id="uSearch" onkeyup="filterUsers()" placeholder="Search account directory by name, email, or user ID...">
                    <label>
                        Role
                        <select id="uRole" onchange="filterUsers()">
                            <option value="">All roles</option>
                            <option value="PEER TUTOR">Peer Tutor</option>
                            <option value="STUDENT">Student</option>
                        </select>
                    </label>
                    <label>
                        Status
                        <select id="uStatus" onchange="filterUsers()">
                            <option value="">All statuses</option>
                            <option value="Active">Active</option>
                            <option value="Inactive">Inactive</option>
                        </select>
                    </label>
                </div>

                <div class="scroll">
                    <table id="usersTable">
                        <thead>
                            <tr>
                                <th>User ID</th>
                                <th>Full Name</th>
                                <th>Email Address</th>
                                <th>Role</th>
                                <th>Account Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($users as $u): ?>
                                <?php
                                $rowRole = $u['displayRole'] ?? 'STUDENT';
                                $rowTag = $u['rtag'] ?? 'blue';
                                $rowStatus = $u['status'] ?? 'Active';
                                $statusTag = strtolower($rowStatus) === 'inactive' ? 'red' : 'green';
                                $userCode = $u['matric_no'] ?: ('USR-' . ($u['user_id'] ?? ''));
                                $subLine = $u['programme'] ?: ($u['faculty'] ?: 'PeerLearn Member');
                                ?>
                                <tr
                                    data-id="<? (int) ($u['user_id'] ?? 0) ?>'
                                    data-role=" <?= htmlspecialchars($rowRole, ENT_QUOTES) ?>"
                                    data-status="<? htmlspecialchars($rowStatus, ENT_QUOTES) ?>">
                                    <td><b><?= htmlspecialchars($userCode, ENT_QUOTES) ?></b></td>

                                    <td><b><?= htmlspecialchars($u['full_name'] ?? '', ENT_QUOTES) ?></b><br>
                                        <small><?= htmlspecialchars($subLine, ENT_QUOTES) ?></small>
                                    </td>
                                    <td><?= htmlspecialchars($u['contact_info'] ?? '', ENT_QUOTES) ?></td>
                                    <td><span class="tag <?= htmlspecialchars($rowTag ?? '', ENT_QUOTES) ?>"><?= htmlspecialchars($rowRole, ENT_QUOTES) ?></span></td>
                                    <td><span class="tag <?= $statusTag ?>"><?= htmlspecialchars($rowStatus, ENT_QUOTES) ?></span></td>
                                    <td>
                                        <button type="button" class="btn ghost">View</button>
                                        <button type="button" class="btn">Edit</button>
                                    </td>
                                <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </section>

            <footer>© 2026 PeerLearn · Universiti Malaysia Pahang Al-Sultan Abdullah (UMPSA)</footer>
        </main>
    </div>

    <div class="modal" id="userModal">
        <div class="modal-card">
            <div class="card-h">
                <h2>Add New User Account</h2>
                <button type="button" class="btn ghost" onclick="document.getElementById('userModal').classList.remove('open')">✕</button>
            </div>
            <form method="post">
                <input type="hidden" name="action" id="userFormAction" value="add">
                <label>Full Name<input type="text" name="name" placeholder="e.g. Ahmad Daniel" required></label>
                <input type="hidden" name="user_id" id="userFormId" value="">
                <label>Institutional Email<input type="email" name="email" placeholder="student@student.umpsa.edu.my" required></label>
                <label>Role
                    <select name="role">
                        <option value="STUDENT">Student</option>
                        <option value="PEER TUTOR">Peer Tutor</option>
                        <option value="ADMIN">Administrator</option>
                    </select>
                </label>
                <div class="actions">
                    <button type="button" class="btn ghost" onclick="document.getElementById('userModal').classList.remove('open')">Cancel</button>
                    <button type="submit" class="btn">Save User</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function filterUsers() {
            const q = document.getElementById('uSearch').value.toLowerCase();
            const r = document.getElementById('uRole').value;
            const s = document.getElementById('uStatus').value;
            document.querySelectorAll('#usersTable tbody tr').forEach(row => {
                const okText = row.innerText.toLowerCase().includes(q);
                const okRole = !r || row.dataset.role === r;
                const okStat = !s || row.dataset.status === s;
                row.style.display = (okText && okRole && okStat) ? '' : 'none';
            });
        }
    </script>
    <script src="../assets/js/admin.js"></script>
</body>

</html>