<?php
require_once __DIR__ . '/../config/db.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$conn->set_charset("utf8mb4");

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = strtolower(trim($_POST['action'] ?? 'add'));
    $userId = (int) ($_POST['user_id'] ?? 0);
    $fullName = trim($_POST['name'] ?? '');
    $contactInfo = trim($_POST['email'] ?? '');
    $roleInput = strtoupper(trim($_POST['role'] ?? 'STUDENT'));
    $phone = trim($_POST['phone'] ?? '');
    $newStatus = (isset($_POST['edit_status']) && $_POST['edit_status'] === 'Active') ? 'Active' : 'Inactive';

    $matricNo = trim($_POST['matic_no'] ?? '');
    $faculty = trim($_POST['faculty'] ?? '');
    $programme = trim($_POST['programme'] ?? '');
    $semesterRaw = trim($_POST['semester'] ?? '');
    $semester = ($semesterRaw !== '') ? (int)$semesterRaw : null;

    $tutorCode = trim($_POST['tutor_code'] ?? '');
    $specialization = trim($_POST['specialization'] ?? '');

    $staffId = trim($_POST['tutor_code'] ?? '');
    $department = trim($_POST['department'] ?? '');

    if ($roleInput === 'TUTOR') {
        $dbRole = 'TUTOR';
    } elseif ($roleInput === 'ADMIN') {
        $dbRole = 'ADMIN';
    } else {
        $dbRole = 'STUDENT';
    }

    if ($action === 'edit' && $userId > 0 && $fullName !== '' && $contactInfo !== '') {
        $stmt = $conn->prepare("UPDATE user_profiles SET role = ?, full_name = ?, contact_info = ?, status = ?  WHERE user_id = ?");
        if ($stmt) {
            $stmt->bind_param("ssssi", $dbRole, $fullName, $contactInfo, $newStatus, $userId);
            $stmt->execute();
            $stmt->close();
        }
    }

    if (isset($_POST['update_user_access'])) {
        $editUserId = (int) ($_POST['edit_user_id'] ?? 0);
        $editFullName = trim($_POST['edit_full_name'] ?? '');
        $editEmail = trim($_POST['edit_email'] ?? '');
        $editStatus = isset($_POST['edit_status']) ? 'Active' : 'Inactive';

        if ($editUserId > 0 && $editFullName !== '' && $editEmail !== '') {
            $editStmt = $conn->prepare("UPDATE user_profiles SET full_name = ?, contact_info = ?, status = ? WHERE user_id = ?");
            if ($editStmt) {
                $editStmt->bind_param("sssi", $editFullName, $editEmail, $editStatus, $editUserId);
                $editStmt->execute();
                $editStmt->close();
            }
        }
        header("Location: users.php");
        exit();
    }

    if ($action === 'add' && $fullName !== '' && $contactInfo !== '') {
        $rawPassword = $_POST['password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';

        if ($rawPassword === '' || $rawPassword != $confirmPassword) {
            header("Location: users.php?error=password_mismatch");
            exit();
        }

        $defaultHash = password_hash($rawPassword, PASSWORD_DEFAULT);
        $matricVal = ($dbRole === 'STUDENT' && $matricNo !== '') ? $matricNo : null;
        $facultyVal = ($dbRole === 'STUDENT' && $faculty !== '') ? $faculty : null;
        $programmeVal = ($dbRole === 'STUDENT' && $programme !== '') ? $programme : null;
        $semesterVal = ($dbRole === 'STUDENT') ? $semester : null;
        $phoneVal = ($phone !== '') ? $phone : null;

        $stmt = $conn->prepare("INSERT INTO user_profiles (role, contact_info, full_name, matric_no, faculty, programme, semester, phone, status, password_hash) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("ssssssisss", $dbRole, $contactInfo, $fullName, $matricVal, $facultyVal, $programmeVal, $semesterVal, $phoneVal, $newStatus, $defaultHash);

        try {
            if ($stmt->execute()) {
                $newUserId = (int)$conn->insert_id;

                if ($dbRole === 'ADMIN') {
                    $deptVal = ($department !== '') ? $department : 'SYSTEM ADMINISTRATOR';
                    $adminStmt = $conn->prepare("INSERT INTO admin (user_id, staff_id, full_name, contact_info, department, phone, password_hash) VALUES (?, ?, ?, ?, ?, ?, ?)");
                    if ($adminStmt) {
                        $adminStmt->bind_param("issssss", $newUserId, $staffId, $fullName, $contactInfo, $deptVal, $phoneVal, $defaultHash);
                        $adminStmt->execute();
                        $adminStmt->close();
                    }
                } else if ($dbRole === 'TUTOR') {
                    $specVal = ($specialization !== '') ? $specialization : null;
                    $tutorStmt = $conn->prepare("INSERT INTO tutor (user_id, tutor_code, full_name, contact_info, specialization, phone, password_hash) VALUES (?, ?, ?, ?, ?, ?, ?)");
                    if ($tutorStmt) {
                        $tutorStmt->bind_param("issssss", $newUserId, $tutorCode, $fullName, $contactInfo, $specVal, $phoneVal, $defaultHash);
                        $tutorStmt->execute();
                        $tutorStmt->close();
                    }
                }
            }
            $stmt->close();
        } catch (mysqli_sql_exception $e) {
            $stmt->close();
            if ((int)$e->getCode() === 1062) {
                $_SESSION['add_user_error'] = "The email \"" . $contactInfo . "\" is already in use. Please use a different email.";
                $_SESSION['reopen_add_modal'] = true;
            } else {
                throw $e;
            }
        }
        header("Location: users.php");
        exit;
    }
}
$users = [];
$studentCount = 0;
$tutorCount = 0;
$adminCount = 0;
$totalUsers = 0;

$sql = "SELECT up.user_id, up.role, up.status, up.contact_info, up.full_name, up.matric_no, up.faculty, up.programme, t.tutor_code, a.staff_id
        FROM user_profiles up
        LEFT JOIN tutor t ON t.user_id = up.user_id
        LEFT JOIN admin a ON a.user_id = up.user_id
        ORDER BY user_id ASC";
$result = $conn->query($sql);
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $row['user_id'] = (int)($row['user_id'] ?? 0);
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
$studentPercent = $totalUsers > 0 ? round(($studentCount / $totalUsers) * 100, 1) : 0;
$tutorPercent = $totalUsers > 0 ? round(($tutorCount / $totalUsers) * 100, 1) : 0;
$addUserError = $_SESSION['add_user_error'] ?? '';
$reopenAddModal = !empty($_SESSION['reopen_add_modal']);
unset($_SESSION['add_user_error'], $_SESSION['reopen_add_modal']);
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

            <?php if (!empty($errorMsg)): ?>
                <div style="padding: 12px 16px; margin-bottom:16px; border-radius: 8px; background: #fef2f2; color: #b91c1c; border: 1px solid #fecaca;">
                    <?php echo htmlspecialchars($errorMsg, ENT_QUOTES, 'UTF-8'); ?>
                </div>
            <?php endif; ?>

            <div class="grid c4">
                <div class="card stat">
                    <i class="blue">♙</i>
                    <div><small>Total Users</small>
                        <strong><?php echo (int)$totalUsers; ?></strong>
                        <small>System directory</small>
                    </div>
                </div>
                <div class="card stat">
                    <i class="green">☺</i>
                    <div><small>Total Students</small>
                        <strong><?php echo (int)$studentCount; ?></strong>
                        <small><?php echo htmlspecialchars((string)$studentPercent, ENT_QUOTES, 'UTF-8'); ?>% of users</small>
                    </div>
                </div>
                <div class="card stat">
                    <i class="amber">✎</i>
                    <div><small>Total Peer Tutors</small>
                        <strong><?php echo (int)$tutorCount; ?></strong>
                        <small><?php echo htmlspecialchars((string)$tutorPercent, ENT_QUOTES, 'UTF-8'); ?>% of users</small>
                    </div>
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
                    <span class="tag blue"><?= (int)$totalUsers ?> registered users</span>
                </div>

                <div class="filters">
                    <input type="search" id="uSearch" onkeyup="filterUsers()" placeholder="Search account directory by name, email, or user ID...">
                    <label>
                        Role
                        <select id="uRole" onchange="filterUsers()">
                            <option value="">All roles</option>
                            <option value="ADMIN">Administrator</option>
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
                                $uid = (int)($u['user_id'] ?? 0);
                                $matric = trim((string)($su['matric_no'] ?? ''));
                                $tutorCode = trim((string)($su['tutor_code'] ?? ''));
                                $staffId = trim((string)($su['staff_id'] ?? ''));
                                $roleUpper = strtoupper(trim($su['role'] ?? ''));

                                if (($roleUpper === 'TUTOR' || $roleUpper === 'PEER TUTOR') && $tutorCode !== '') {
                                    $userCode = $tutorCode;
                                } elseif ($roleUpper === 'ADMIN' && $staffId !== '') {
                                    $userCode = $staffId;
                                } elseif ($roleUpper === 'STUDENT' && $matric !== '') {
                                    $userCode = $matric;
                                } elseif ($uid > 0) {
                                    $prefix = ($roleUpper === 'TUTOR' || $roleUpper === 'PEER TUTOR') ? 'PT-'
                                        : (($roleUpper === 'ADMIN') ? 'ADM-' : 'USR-');
                                    $userCode = $prefix . str_pad((string)$uid, 3, '0', STR_PAD_LEFT);
                                } else {
                                    $userCode = 'USR-000';
                                }

                                $subLine = $u['programme'] ?: ($u['faculty'] ?: 'PeerLearn Member');
                                ?>
                                <tr
                                    data-id="<?= (int) ($u['user_id'] ?? 0) ?>"
                                    data-role=" <?= htmlspecialchars($rowRole, ENT_QUOTES) ?>"
                                    data-status="<?= htmlspecialchars($rowStatus, ENT_QUOTES) ?>">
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
                <button type="button" class="btn ghost" onclick="closeAddModal()">✕</button>
            </div>
            <form method="post">
                <input type="hidden" name="action" id="userFormAction" value="add">
                <label>Full Name
                    <input type="text" name="name" placeholder="e.g. Ahmad Daniel" required>
                </label>
                <input type="hidden" name="user_id" id="userFormId" value="">
                <label>Institutional Email
                    <input type="email" name="email" placeholder="student@student.umpsa.edu.my" required>
                </label>
                <?php if (!empty($addUserError)): ?>
                    <div style="color: #dc2626; font-size:0.875rem; margin-top: -6px; margin-bottom: 10px">
                        <?php echo htmlspecialchars($addUserError, ENT_QUOTES, 'UTF-8'); ?>
                    </div>
                <?php endif; ?>

                <label>Password
                    <input type="password" name="password" id="userPassword" placeholder="Enter password" required>
                </label>
                <label>Confirm password
                    <input type="password" name="confirm_password" id="userConfirmPassword" placeholder="Re-enter password" required>
                </label>
                <label>Role
                    <select name="role" id="userRoleSelect" onchange="toggleRoleFields()" required>
                        <option value="TUTOR">Tutor</option>
                        <option value="ADMIN">Administrator</option>
                    </select>
                </label>

                <! -- for tutor data to be put inside the add user --!>
                    <div id="roleFieldsTutor" class="role-section" style="display:none;">
                        <label>Tutor ID Number
                            <input type="text" name="tutor_code" id="tutorCode" placeholder="e.g. TUTOR-002">
                        </label>
                        <label>Specialization
                            <input type="text" name="specialization" id="tutorSpecialization" placeholder="e.g. Data Structures & Web Developing">
                        </label>
                        <label>Phone Number
                            <input type="text" name="phone" id="tutorPhone" placeholder="e.g. 012-3456789">
                        </label>
                    </div>

                    <! -- for admin data to be put inside the add user --!>
                        <div id="roleFieldsAdmin" class="role-section" style="display:none">
                            <label>Admin ID Number
                                <input type="text" name="staff_id" id="adminStaffId" placeholder="e.g. ADM-002">
                            </label>
                            <label>Department
                                <input type="text" name="department" id="adminDepartment" placeholder="e.g. Academic Operations">
                            </label>
                            <label>Phone Number
                                <input type="text" name="phone" id="adminPhone" placeholder="e.g. 012-3456789">
                            </label>
                        </div>

                        <div class="actions">
                            <button type="button" class="btn ghost" onclick="closeAddModal()">Cancel</button>
                            <button type="sumbit" class="btn">Save User</button>
                        </div>

            </form>
        </div>
    </div>

    <div id="editUserModal" class="modal modal-backdrop" style="display:none;">
        <div class="modal-card">
            <h3>Edit User</h3>
            <form method="POST" action="users.php" id="editUserForm">
                <input type="hidden" name="update_user_access" value="1">
                <input type="hidden" name="edit_user_id" id="editUserId" value="">

                <label>Full Name
                    <input type="text" id="editFullName" name="edit_full_name" required>
                </label>

                <label>Institutional Email
                    <input type="email" id="editEmail" name="edit_email" required>
                </label>

                <div style="margin-top: 10px;">
                    <label style="display:block; margin-bottom:6px;">Account Access</label>
                    <div style="display:flex; align-items:center; gap:10px;">
                        <label class="access-toggle">
                            <input type="checkbox" id="editStatusToggle" name="edit_status" value="Active" checked>
                            <span class="toggle-slider"></span>
                        </label>
                        <span id="editStatusText" style="font-weight:600; color:#16a34a;">Active</span>
                    </div>
                    <small style="display:block; color:#64748b; margin-top:6px;">Inactive users cannot access the portal.</small>
                </div>

                <div class="actions">
                    <button type="button" class="btn ghost" onclick="closeEditModal()">Cancel</button>
                    <button type="submit" form="editUserForm" class="btn">Save User</button>
                </div>
            </form>
        </div>
    </div>

    <style>
        #editUserModal.modal-backdrop {
            position: fixed;
            inset: 0;
            z-index: 9999;
            background: rgba(15, 23, 42, 0.40);
            backdrop-filter: none;
            align-items: center;
            justify-content: center;
            overflow-y: auto;
            padding: 20px;
        }

        #editUserModal .modal-card {
            max-height: 90vh;
            overflow-y: auto;
            margin: auto;
        }

        #userModal {
            position: fixed;
            inset: 0;
            z-index: 9998;
            background: rgba(15, 23, 42, 0.22);
            backdrop-filter: none;
            display: none;
            align-items: center;
            justify-content: center;
            overflow-y: auto;
            padding: 20px;
        }

        #userModal.open {
            display: flex;
        }

        #userModal .modal-card {
            max-height: 90vh;
            overflow-y: auto;
            margin: auto;
        }

        .access-toggle {
            position: relative;
            display: inline-block;
            width: 46px;
            height: 26px;
            flex-shrink: 0;
        }

        .access-toggle input {
            opacity: 0;
            width: 0;
            height: 0;
        }

        .toggle-slider {
            position: absolute;
            cursor: pointer;
            inset: 0;
            background-color: #cbd5e1;
            border-radius: 999px;
            transition: background-color 0.2s ease;
        }

        .toggle-slider::before {
            content: "";
            position: absolute;
            height: 20px;
            width: 20px;
            left: 3px;
            top: 3px;
            background-color: #ffffff;
            border-radius: 50%;
            transition: transform 0.2s ease;
            box-shadow: 0 1px 3px rgba(15, 23, 42, 0.25);
        }

        .access-toggle input:checked+.toggle-slider {
            background-color: #16a34a;
        }

        .access-toggle input:checked+.toggle-slider::before {
            transform: translateX(20px);
        }
    </style>

    <script>
        function normalizeRole(val) {
            const clean = (val || "").toString().trim().toUpperCase().replace(/[\s_-]+/g, " ");
            if (clean === "PEER TUTOR" || clean === "TUTOR") return "TUTOR";
            if (clean === "STUDENT") return "STUDENT";
            if (clean === "ADMIN" || clean === "ADMINISTRATOR") return "ADMIN";
            return clean;
        }

        function filterUsers() {
            const q = (document.getElementById('uSearch')?.value || '').trim().toLowerCase();

            const rawRole = (document.getElementById('uRole')?.value || '').trim();
            const r = rawRole.toLowerCase() === 'all roles' ? '' : normalizeRole(rawRole);

            const rawStat = (document.getElementById('uStatus')?.value || '').trim().toLowerCase();
            const s = (!rawStat || rawStat === 'all statuses') ? '' : rawStat;

            document.querySelectorAll('#usersTable tbody tr').forEach(row => {
                const okText = !q || row.innerText.toLowerCase().includes(q);
                const okRole = !r || normalizeRole(row.dataset.role) === r;
                const rowStat = (row.dataset.status || '').trim().toLowerCase();
                const okStat = !s || rowStat === s;

                row.style.display = (okText && okRole && okStat) ? '' : 'none';
            });
        }

        document.getElementById('uSearch')?.addEventListener('input', filterUsers);
        document.getElementById('uRole')?.addEventListener('change', filterUsers);
        document.getElementById('uStatus')?.addEventListener('change', filterUsers);

        function closeEditModal() {
            const modal = document.getElementById("editUserModal");
            if (!modal) {
                return;
            }
            modal.classList.remove("open");
            modal.style.display = "none";
        }


        function setSectionActive(sectionEl, active) {
            if (!sectionEl) return;
            sectionEl.style.display = active ? "block" : "none";
            sectionEl.querySelectorAll("input, select, textarea").forEach((el) => {
                el.disabled = !active;
            });
        }

        function toggleRoleFields() {
            const roleSelect = document.getElementById("userRoleSelect");
            const role = (roleSelect ? roleSelect.value : "TUTOR").toUpperCase();

            const tutorBox = document.getElementById("roleFieldsTutor");
            const adminBox = document.getElementById("roleFieldsAdmin");

            const isTutor = role === "TUTOR";
            const isAdmin = role === "ADMIN";

            setSectionActive(tutorBox, isTutor);
            setSectionActive(adminBox, isAdmin);

            const tutorInput = document.getElementById("tutorCode");
            const staffInput = document.getElementById("adminStaffId");

            if (tutorInput) tutorInput.required = isTutor;
            if (staffInput) staffInput.required = isAdmin;

        }

        document.addEventListener("DOMContentLoaded", toggleRoleFields);

        document.querySelector("#userModal from")?.addEventListener("submit", function(e) {
            const action = document.getElementById("userFormAction")?.value || "add";
            const pass = document.getElementById("userPassword")?.value || "";
            confirmPass = document.getElementById("userConfirmPassword")?.value || "";

            if (action === "add" && pass !== confirmPass) {
                e.preventDefault();
                alert("Passwords do not match. Please enter the same password in both fields.");
                const confirmInput = document.getElementById("userConfirmPassword");
                if (confirmInput) {
                    confirmInput.value = "";
                    confirmInput.focus();
                }
                document.getElementById("userConfirmPassword")?.value || "";
            }
        });

        const statusToggle = document.getElementById('editStatusToggle');
        const statusText = document.getElementById('editStatusText');

        function syncAccessLabel() {
            if (!statusToggle || !statusText) return;
            const isActive = statusToggle.checked;
            statusText.textContent = isActive ? "Active (Can login)" : "Inactive (Login blocked)";
            statusText.style.color = isActive ? "#16a34a" : "#dc2626";
        }

        function closeAddModal() {
            const modal = document.getElementById("userModal");
            if (!modal) return;
            modal.classList.remove("open");
            modal.style.display = "none";
        }

        function closeEditModal() {
            const modal = document.getElementById("editUserModal");
            if (!modal) return;
            modal.classList.remove("open");
            modal.style.display = "none";
        }

        <?php if ($reopenAddModal): ?>
            document.addEventListener("DOMContentLoaded", function() {
                const modal = document.getElementById("userModal");
                if (modal) {
                    modal.classList.add("open");
                    modal.style.display = "flex";
                }
                if (typeof toggleRoleFields === "function") {
                    toggleRoleFields();
                }
            });
        <?php endif; ?>

        statusToggle?.addEventListener('change', syncAccessLabel);

        document.addEventListener("click", function(e) {
            const btn = e.target.closest("button");
            if (!btn || btn.textContent.trim() !== "Edit") return;
            const tr = btn.closest("tr");
            if (!tr) return;
            const rowStatus = (tr.dataset.status || "Active").trim().toLowerCase();
            if (statusToggle) {
                statusToggle.checked = rowStatus !== "inactive";
            }
            syncAccessLabel();
        });
    </script>
    <script>
        window.DB_USER_MATRICS = {
            users: <?php echo (int)$totalUsers; ?>,
            students: <?php echo (int)$studentCount; ?>,
            tutors: <?php echo (int)$tutorCount; ?>,
            admins: <?php echo (int)$adminCount; ?>
        };
    </script>
    <script src="../assets/js/admin.js?v=4"></script>
</body>

</html>