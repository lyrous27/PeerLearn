<?php
$users = [
    ['id' => 'PT-2024-001', 'name' => 'Muhammad Faris Bin Hasbullah', 'dept' => 'UMPSA PeerLearn Instructor', 'email' => 'faris.hasbullah@umpsa.edu.my', 'role' => 'PEER TUTOR', 'rtag' => 'amber', 'status' => 'Active', 'stag' => 'green'],
    ['id' => 'ST-2026-0049', 'name' => 'Nurul Aina Binti Ahmad', 'dept' => 'UMPSA Foundation Intake', 'email' => 'nurul.aina26@student.umpsa.edu.my', 'role' => 'STUDENT', 'rtag' => 'blue', 'status' => 'Active', 'stag' => 'green'],
    ['id' => 'ST-2026-0045', 'name' => 'Ahmad Danial Bin Razak', 'dept' => 'UMPSA Foundation Intake', 'email' => 'ahmad.danial45@student.umpsa.edu.my', 'role' => 'STUDENT', 'rtag' => 'blue', 'status' => 'Active', 'stag' => 'green'],
    ['id' => 'ST-2026-0082', 'name' => 'Siti Sarah Binti Hamid', 'dept' => 'UMPSA Foundation Intake', 'email' => 'siti.sarah82@student.umpsa.edu.my', 'role' => 'STUDENT', 'rtag' => 'blue', 'status' => 'Active', 'stag' => 'green'],
    ['id' => 'ST-2026-0071', 'name' => 'Nur Izzati Binti Ismail', 'dept' => 'UMPSA Foundation Intake', 'email' => 'nur.izzati71@student.umpsa.edu.my', 'role' => 'STUDENT', 'rtag' => 'blue', 'status' => 'Inactive', 'stag' => 'red'],
];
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
                    <div><small>Total Users</small><strong>133</strong><small>System directory</small></div>
                </div>
                <div class="card stat">
                    <i class="green">☺</i>
                    <div><small>Total Students</small><strong>128</strong><small>96.2% of users</small></div>
                </div>
                <div class="card stat">
                    <i class="amber">✎</i>
                    <div><small>Total Peer Tutors</small><strong>01</strong><small>PT-2024-001</small></div>
                </div>
                <div class="card stat">
                    <i class="blue">✓</i>
                    <div><small>Administrators</small><strong>04</strong><small>Access verified</small></div>
                </div>
            </div>

            <section class="card">
                <div class="card-h">
                    <div>
                        <small class="eyebrow">ACCOUNT DIRECTORY</small>
                        <h2>User Accounts</h2>
                    </div>
                    <span class="tag blue">133 registered users</span>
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
                            <tr data-role="<?= $u['role'] ?>" data-status="<?= $u['status'] ?>">
                                <td><b><?= $u['id'] ?></b></td>
                                <td><b><?= $u['name'] ?></b><br><small><?= $u['dept'] ?></small></td>
                                <td><?= $u['email'] ?></td>
                                <td><span class="tag <?= $u['rtag'] ?>"><?= $u['role'] ?></span></td>
                                <td><span class="tag <?= $u['stag'] ?>"><?= $u['status'] ?></span></td>
                                <td>
                                    <button type="button" class="btn ghost">View</button>
                                    <button type="button" class="btn">Edit</button>
                                </td>
                            </tr>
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
                <label>Full Name<input type="text" name="name" placeholder="e.g. Ahmad Daniel" required></label>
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