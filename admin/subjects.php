<?php
$subjects = [
    ['no' => '01', 'code' => 'BUM1113', 'name' => 'Elementary Mathematics', 'desc' => 'Foundational numeracy, algebraic expressions, equations, and essential problem-solving skills.', 'status' => 'Active'],
    ['no' => '02', 'code' => 'BUM1223', 'name' => 'Basic Mathematics', 'desc' => 'Core algebra, functions, calculus fundamentals, vectors, and guided mathematical applications.', 'status' => 'Active'],
    ['no' => '03', 'code' => 'BSP1123', 'name' => 'Physics', 'desc' => 'Foundational mechanics, forces, motion, waves, and practical physics problem-solving.', 'status' => 'Active'],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PeerLearn | Subject Management</title>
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
                    <small class="eyebrow">ADMIN PORTAL · ACADEMIC CATALOGUE</small>
                    <h1>Subject Management</h1>
                    <p>Manage foundational and core tutoring subjects available in the PeerLearn portal.</p>
                </div>
                <div style="display:flex; gap:8px; align-items:center;">
                    <span class="tag green">● 3 modules available</span>
                    <button type="button" class="btn" onclick="document.getElementById('subModal').classList.add('open')">+ Add New Subject</button>
                </div>
            </div>

            <div class="grid c3">
                <div class="card stat">
                    <i class="blue">▤</i>
                    <div><small>Total Subjects</small><strong>03</strong><small>Approved Foundation Modules</small></div>
                </div>
                <div class="card stat">
                    <i class="green">✓</i>
                    <div><small>Active Subjects</small><strong>03</strong><small>100% open for bookings</small></div>
                </div>
                <div class="card stat">
                    <i class="amber">◷</i>
                    <div><small>Inactive Subjects</small><strong>00</strong><small>No archived modules</small></div>
                </div>
            </div>

            <section class="card">
                <div class="card-h">
                    <div>
                        <small class="eyebrow">APPROVED COURSE DIRECTORY</small>
                        <h2>Subject List</h2>
                    </div>
                    <div class="pills">
                        <button type="button" class="btn pill on" onclick="setTab(this, '')">ALL (03)</button>
                        <button type="button" class="btn pill" onclick="setTab(this, 'Active')">ACTIVE (03)</button>
                        <button type="button" class="btn pill" onclick="setTab(this, 'Inactive')">INACTIVE (00)</button>
                    </div>
                </div>

                <div class="filters">
                    <input type="search" id="subSearch" onkeyup="filterSubs()" placeholder="Search by subject code, name, or description...">
                </div>

                <div class="notice blue">
                    <b>Single-Tutor Academic Model:</b> All approved subjects are assigned to <b>Muhammad Faris Bin Hasbullah (PT-2024-001)</b>.
                </div>

                <div class="scroll">
                    <table id="subsTable">
                        <thead>
                            <tr>
                                <th>No.</th>
                                <th>Code</th>
                                <th>Name</th>
                                <th>Description</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($subjects as $s): ?>
                            <tr data-status="<?= $s['status'] ?>">
                                <td><?= $s['no'] ?></td>
                                <td><span class="tag blue"><?= $s['code'] ?></span></td>
                                <td><b><?= $s['name'] ?></b><br><small>Foundation module</small></td>
                                <td style="max-width:340px;"><?= $s['desc'] ?></td>
                                <td><span class="tag green"><?= $s['status'] ?></span></td>
                                <td>
                                    <button type="button" class="btn ghost">View</button>
                                    <button type="button" class="btn">Edit</button>
                                    <button type="button" class="btn danger" onclick="confirm('Delete <?= $s['code'] ?>?')">Delete</button>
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

    <div class="modal" id="subModal">
        <div class="modal-card">
            <div class="card-h">
                <h2>Add New Subject</h2>
                <button type="button" class="btn ghost" onclick="document.getElementById('subModal').classList.remove('open')">✕</button>
            </div>
            <form method="post">
                <label>Subject Code<input type="text" name="code" placeholder="e.g. BCS1023" required></label>
                <label>Subject Name<input type="text" name="name" placeholder="e.g. Programming Techniques" required></label>
                <label>Description<textarea name="desc" placeholder="Syllabus overview..."></textarea></label>
                <div class="actions">
                    <button type="button" class="btn ghost" onclick="document.getElementById('subModal').classList.remove('open')">Cancel</button>
                    <button type="submit" class="btn">Save Subject</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        let curTab = '';
        function setTab(btn, st) {
            document.querySelectorAll('.pill').forEach(b => b.classList.remove('on'));
            btn.classList.add('on');
            curTab = st;
            filterSubs();
        }
        function filterSubs() {
            const q = document.getElementById('subSearch').value.toLowerCase();
            document.querySelectorAll('#subsTable tbody tr').forEach(r => {
                const okText = r.innerText.toLowerCase().includes(q);
                const okTab = !curTab || r.dataset.status === curTab;
                r.style.display = (okText && okTab) ? '' : 'none';
            });
        }
    </script>
        <script src="../assets/js/admin.js"></script>
</body>
</html>