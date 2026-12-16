<?php
session_start();
require_once __DIR__ . '/../config/db.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? 'add';

    if ($action == 'delete') {
        $id = (int)($_POST['subject_id'] ?? 0);
        if ($id > 0) {
            $delSlots = $conn->prepare("DELETE FROM subject_timeslots WHERE subject_id = ?");
            $delSlots->bind_param("i", $id);
            $delSlots->execute();
            $delSlots->close();

            $stmt = $conn->prepare("DELETE FROM subject WHERE subject_id = ?");
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $stmt->close();
        }
        header("Location: subjects.php");
        exit;
    }

    if ($action === 'edit') {
        $id     = (int)($_POST['subject_id'] ?? 0);
        $code   = trim($_POST['code'] ?? '');
        $name   = trim($_POST['name'] ?? '');
        $desc   = trim($_POST['desc'] ?? '');
        $status = ($_POST['status'] ?? 'Active') === 'Inactive' ? 'Inactive' : 'Active';

        if ($id > 0 && $code !== '' && $name !== '') {
            $stmt = $conn->prepare("UPDATE subject SET subject_code = ?, subject_name = ?, description = ?, status = ? WHERE subject_id = ?");
            $stmt->bind_param("ssssi", $code, $name, $desc, $status, $id);
            $stmt->execute();
            $stmt->close();
        }
        header("Location: subjects.php");
        exit;
    }

    if ($action === 'add') {
        $code   = trim($_POST['code'] ?? '');
        $name   = trim($_POST['name'] ?? '');
        $desc   = trim($_POST['desc'] ?? '');
        $status = ($_POST['status'] ?? 'Active') === 'Inactive' ? 'Inactive' : 'Active';

        if ($code !== '' && $name !== '') {
            $stmt = $conn->prepare("INSERT INTO subject (subject_code, subject_name, description, status) VALUES (?, ?, ?, ?)");
            $stmt->bind_param("ssss", $code, $name, $desc, $status);
            $stmt->execute();
            $stmt->close();
        }
        header("Location: subjects.php");
        exit;
    }
}

$subjects = [];
$activeCount = 0;
$inactiveCount = 0;

$result = $conn->query("SELECT subject_id, subject_code, subject_name, description, status FROM subject ORDER BY subject_id ASC");
if ($result) {
    $idx = 1;
    while ($row = $result->fetch_assoc()) {
        $st = ($row['status'] ?? 'Active') === 'Inactive' ? 'Inactive' : 'Active';
        if ($st === 'Inactive') {
            $inactiveCount++;
        } else {
            $activeCount++;
        }

        $subjects[] = [
            'id'     => $row['subject_id'],
            'no'     => str_pad((string)$idx++, 2, '0', STR_PAD_LEFT),
            'code'   => $row['subject_code'],
            'name'   => $row['subject_name'],
            'desc'   => $row['description'] ?? '',
            'status' => $st,
        ];
    }
    $result->free();
}

$totalSubjects = count($subjects);

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PeerLearn | Subject Management</title>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;700&family=Manrope:wght@700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/admin.css">

    // for the making the edit part center
    <style>
        .modal.open,
        #subModal.open {
            position: fixed !important;
            inset: 0 !important;
            display: flex !important;
            align-items: center !important;
            justify-content: center !important;
            z-index: 9999 !important;
        }

        .modal .modal-card,
        #subModal .modal-card {
            margin: 0 auto !important;
            max-width: 520px !important;
            width: calc(100% - 32px) !important;
        }
    </style>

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
                    <span class="tag green">&bull; <?= $totalSubjects ?> modules available</span>
                    <button type="button" class="btn" onclick="document.getElementById('subModal').classList.add('open')">+ Add New Subject</button>
                </div>
            </div>

            <div class="grid c3">
                <div class="card stat">
                    <i class="blue">▤</i>
                    <div><small>Total Subjects</small><strong><?= str_pad((string)$totalSubjects, 2, '0', STR_PAD_LEFT) ?></strong><small>Approved Foundation Modules</small></div>
                </div>
                <div class="card stat">
                    <i class="green">✓</i>
                    <div><small>Active Subjects</small><strong><?= str_pad((string)$activeCount, 2, '0', STR_PAD_LEFT) ?></strong><small>100% open for bookings</small></div>
                </div>
                <div class="card stat">
                    <i class="amber">◷</i>
                    <div><small>Inactive Subjects</small><strong><?= str_pad((string)$inactiveCount, 2, '0', STR_PAD_LEFT) ?></strong><small>No archived modules</small></div>
                </div>
            </div>

            <section class="card">
                <div class="card-h">
                    <div>
                        <small class="eyebrow">APPROVED COURSE DIRECTORY</small>
                        <h2>Subject List</h2>
                    </div>
                    <div class="pills">
                        <button type="button" class="btn pill on" onclick="setTab(this, '')">ALL (<?= str_pad((string)$totalSubjects, 2, '0', STR_PAD_LEFT) ?>)</button>
                        <button type="button" class="btn pill" onclick="setTab(this, 'Active')">ACTIVE (<?= str_pad((string)$activeCount, 2, '0', STR_PAD_LEFT) ?>)</button>
                        <button type="button" class="btn pill" onclick="setTab(this, 'Inactive')">INACTIVE (<?= str_pad((string)$inactiveCount, 2, '0', STR_PAD_LEFT) ?>)</button>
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

                        <!--  managing the view, edit and delete button to make it function !-->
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
                                        <button type="button" class="btn"
                                            data-id="<?= (int)$s['id'] ?>"
                                            data-code="<?= htmlspecialchars($s['code'], ENT_QUOTES, 'UTF-8') ?>"
                                            data-name="<?= htmlspecialchars($s['name'], ENT_QUOTES, 'UTF-8') ?>"
                                            data-desc="<?= htmlspecialchars($s['desc'], ENT_QUOTES, 'UTF-8') ?>"
                                            data-status="<?= htmlspecialchars($s['status'], ENT_QUOTES, 'UTF-8') ?>">Edit</button>
                                        <form method="post" style="display:inline;" onsubmit="return confirm('Delete <?= htmlspecialchars($s['code'], ENT_QUOTES) ?>?');">
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="subject_id" value="<?= (int)($s['id'] ?? $s['subject_id'] ?? 0) ?>">
                                            <button type="submit" class="btn danger">Delete</button>
                                        </form>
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
                <h2 id="subModalTitle">Add New Subject</h2>
                <button type="button" class="btn ghost" onclick="closeSubModal()">✕</button>
            </div>
            <form method="post" id="subForm">
                <input type="hidden" name="action" id="subAction" value="add">
                <input type="hidden" name="subject_id" id="subId" value="">

                <label>Subject Code<input type="text" name="code" id="subCode" placeholder="e.g. BCS1023" required></label>
                <label>Subject Name<input type="text" name="name" id="subName" placeholder="e.g. Programming Techniques" required></label>
                <label>Description<textarea name="desc" id="subDesc" placeholder="Syllabus overview..."></textarea></label>
                <div class="actions">
                    <button type="button" class="btn ghost" onclick="closeSubModal()">Cancel</button>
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

        function openAddSubModal() {
            document.getElementById('subModalTitle').textContent = 'Add New Subject';
            document.getElementById('subAction').value = 'add';
            document.getElementById('subId').value = '';
            document.getElementById('subCode').value = '';
            document.getElementById('subName').value = '';
            document.getElementById('subDesc').value = '';
            document.getElementById('subModal').classList.add('open');
        }

        function closeSubModal() {
            const modal = document.getElementById('subModal');
            if (!modal) return;
            modal.classList.remove('open');
            modal.style.display = 'none';
        }

        document.addEventListener("click", (e) => {
            const viewBtn = e.target.closest("#subsTable tbody tr td button.btn.ghost");
            const editBtn = e.target.closest("#subsTable tbody tr td button.btn:not(.ghost):not(.danger)");

            if (viewBtn) {
                const tr = viewBtn.closest("tr");
                const cells = tr ? tr.querySelectorAll("td") : [];
                if (typeof openViewModal === "function" && cells.length >= 5) {
                    openViewModal(
                        `Subject Details (${cells[1].innerText.trim()})`,
                        [
                            ["Subject Code", cells[1].innerText.trim()],
                            ["Subject Name", cells[2].querySelector("b")?.innerText.trim() || cells[2].innerText.trim()],
                            ["Assigned Tutor", "Muhammad Faris Bin Hasbullah (PT-2024-001)"],
                            ["Status", tr.dataset.status || cells[4].innerText.trim()],
                            ["Syllabus Overview", cells[3].innerText.trim()],
                        ]
                    );
                }
                return;
            }

            if (editBtn) {
                const tr = editBtn.closest("tr");
                const cells = tr ? tr.querySelectorAll("td") : [];
                const modal = document.getElementById("subModal");
                if (!modal || !tr || cells.length < 4) return;

                const actionInput = document.getElementById("subAction");
                const idInput = document.getElementById("subId");
                const rowId = editBtn.dataset.id || tr.querySelector('input[name="subject_id"]')?.value || "";

                if (actionInput) actionInput.value = "edit";
                if (idInput) idInput.value = rowId;

                const h2 = modal.querySelector("h2");
                if (h2) h2.textContent = `Edit Subject (${cells[1].innerText.trim()})`;

                const codeEl = modal.querySelector('input[name="code"]');
                const nameEl = modal.querySelector('input[name="name"]');
                const descEl = modal.querySelector('textarea[name="desc"]');

                if (codeEl) codeEl.value = editBtn.dataset.code || cells[1].innerText.trim();
                if (nameEl) nameEl.value = editBtn.dataset.name || (cells[2].querySelector("b")?.innerText.trim() || "");
                if (descEl) descEl.value = editBtn.dataset.desc || cells[3].innerText.trim();

                modal.style.display = "flex";
                modal.classList.add("open");
            }
        });
    </script>
    <script src="../assets/js/admin.js"></script>
</body>

</html>