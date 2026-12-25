<?php
session_start();
require_once __DIR__ . '/../config/db.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? 'add';

    if ($action == 'delete') {
        $id = (int) ($_POST['subject_id'] ?? 0);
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
        $id = (int) ($_POST['subject_id'] ?? 0);
        $code = trim($_POST['code'] ?? '');
        $name = trim($_POST['name'] ?? '');
        $desc = trim($_POST['desc'] ?? '');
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
        $code = trim($_POST['code'] ?? '');
        $name = trim($_POST['name'] ?? '');
        $desc = trim($_POST['desc'] ?? '');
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
            'id' => $row['subject_id'],
            'no' => str_pad((string) $idx++, 2, '0', STR_PAD_LEFT),
            'code' => $row['subject_code'],
            'name' => $row['subject_name'],
            'desc' => $row['description'] ?? '',
            'status' => $st,
        ];
    }
    $result->free();
}

$totalSubjects = count($subjects);

$totalFmt = str_pad((string) $totalSubjects, 2, '0', STR_PAD_LEFT);
$activeFmt = str_pad((string) $activeCount, 2, '0', STR_PAD_LEFT);
$inactiveFmt = str_pad((string) $inactiveCount, 2, '0', STR_PAD_LEFT);

$activePct = $totalSubjects > 0
    ? number_format(($activeCount * 100) / $totalSubjects, 1)
    : '0.0';

$activePillText = $totalSubjects > 0
    ? (($activeCount === $totalSubjects) ? '100% available' : $activePct . '% available')
    : '0% available';

$activePillClass = $activeCount > 0 ? 'green' : 'amber';
$inactivePillText = $inactiveCount > 0 ? $inactiveCount . ' archived' : 'No archived modules';
$inactivePillClass = $inactiveCount > 0 ? 'amber' : 'muted';

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PeerLearn | Subject Management</title>
    <link
        href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;700&family=Manrope:wght@700;800&display=swap"
        rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/admin.css">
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

        .subj-dir-card {
            padding: 0;
            overflow: hidden;
        }

        .subj-dir-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding: 20px 24px;
            border-bottom: 1px solid #e2e8f0;
        }

        .subj-dir-title {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .subj-dir-icon {
            width: 40px;
            height: 40px;
            border-radius: 10px;
            background: #eef4ff;
            color: #2563eb;
            border: 1px solid #dbeafe;
            display: grid;
            place-items: center;
            flex-shrink: 0;
        }

        .subj-tutor-pill {
            font-size: 0.78rem;
            color: #475569;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            padding: 6px 12px;
            border-radius: 999px;
            white-space: nowrap;
        }

        .subj-toolbar {
            display: flex !important;
            align-items: center !important;
            justify-content: space-between !important;
            gap: 14px !important;
            padding: 16px 24px !important;
            border-bottom: 0 !important;
            flex-wrap: nowrap !important;
        }

        .subj-search-wrap {
            position: relative;
            flex: 1 1 auto !important;
            max-width: 480px !important;
            min-width: 240px !important;
            display: flex;
            align-items: center;
        }

        .subj-search-wrap svg {
            position: absolute;
            left: 12px;
            color: #94a3b8;
            pointer-events: none;
        }

        .subj-search-wrap input {
            width: 100%;
            padding: 9px 12px 9px 36px;
            border: 1px solid #cbd5e1;
            border-radius: 10px;
            font-size: 0.9rem;
        }

        .pills.subj-pills-rail {
            flex: 0 0 auto !important;
            width: auto !important;
            display: inline-flex !important;
            align-items: center !important;
            gap: 4px !important;
            background: #eff6ff !important;
            border: 1px solid #bfdbfe !important;
            padding: 4px !important;
            border-radius: 12px !important;
        }

        .subj-pills-rail .btn.pill {
            white-space: nowrap !important;
            flex: 0 0 auto !important;
            background: transparent !important;
            color: #1d4ed8 !important;
            border: 1 !important;
            border-radius: 9px;
            padding: 6px 12px;
            font-size: 0.78rem;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }

        .pill-cnt {
            font-size: 0.72rem;
            padding: 1px 6px;
            border-radius: 999px;
            background: #dbeafe !important;
            color: #1d4ed8 !important;
            font-variant-numeric: tabular-nums;
        }

        .subj-pills-rail .btn.pill.on {
            background: #1d63dc !important;
            color: #ffffff !important;
            box-shadow: 0 2px 6px rgba(29, 99, 220, 0.25) !important;
        }

        .subj-pills-rail .btn.pill.on .pill-cnt {
            background: rgba(255, 255, 255, 0.22) !important;
            color: #ffffff !important;
        }

        .subj-notice-ico {
            display: none !important;
        }

        .notice.subj-notice-bar {
            display: flex;
            align-items: center;
            gap: 10px;
            margin: 0 !important;
            padding: 14px 24px !important;
            background: #eff6ff !important;
            border-top: 1px solid #bfdbfe !important;
            border-bottom: 1px solid #bfdbfe !important;
            border-left: 0 !important;
            border-right: 0 !important;
            border-radius: 0 !important;
            font-size: 0.86rem;
            color: #1e3a8a !important;
        }

        .notice.subj-notice-bar b {
            color: #1d4ed8 !important;
        }

        .subj-table {
            width: 100%;
            border-collapse: collapse;
        }

        .subj-table thead th {
            background: #f8fafc;
            color: #64748b;
            font-size: 0.74rem;
            letter-spacing: 0.04em;
            padding: 12px 18px;
            border-bottom: 1px solid #e2e8f0;
            text-align: left;
        }

        .subj-table tbody td {
            padding: 16px 18px;
            border-bottom: 1px solid #eef2f6;
            vertical-align: middle;
        }

        .subj-name-cell {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .subj-row-ico {
            width: 34px;
            height: 34px;
            border-radius: 9px;
            background: #eef4ff;
            color: #2563eb;
            display: grid;
            place-items: center;
            flex-shrink: 0;
        }

        .subj-desc-cell {
            max-width: 360px;
            color: #475569;
            font-size: 0.88rem;
            line-height: 1.5;
        }

        .subj-actions-cell {
            white-space: nowrap;
        }

        .subj-dot-tag {
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }

        .subj-dot-tag .dot {
            width: 6px;
            height: 6px;
            border-radius: 999px;
            background: currentColor;
        }

        .subj-pager-bar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding: 14px 24px;
            border-top: 1px solid #e2e8f0;
            background: #ffffff;
        }

        .subj-pager-info {
            font-size: 0.84rem;
            color: #64748b;
        }

        .subj-pager-btns {
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }

        .subj-page-nums {
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }

        .subj-page-btn {
            min-width: 34px;
            height: 34px;
            padding: 0 10px;
            border-radius: 8px;
            border: 1px solid #cbd5e1;
            background: #ffffff;
            color: #334155;
            font-weight: 600;
            cursor: pointer;
        }

        .subj-page-btn.active {
            background: #1d63dc;
            border-color: #1d63dc;
            color: #ffffff;
        }

        .subj-page-btn:disabled {
            opacity: 0.45;
            cursor: not-allowed;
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
                    <h1>Subject Management</h1>
                    <p>Manage foundational and core tutoring subjects available in the PeerLearn portal.</p>
                </div>
                <div style="display:flex; gap:8px; align-items:center;">
                    <span class="tag green">&bull; <?= $totalSubjects ?> modules available</span>
                    <button type="button" class="btn"
                        onclick="document.getElementById('subModal').classList.add('open')">+ Add New Subject</button>
                </div>
            </div>

            <div class="subj-stats-grid">
                <div class="subj-stat-card">
                    <div class="subj-icon blue" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                            stroke-linecap="round" stroke-linejoin="round" width="18" height="18">
                            <path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20" />
                            <path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z" />
                        </svg>
                    </div>
                    <div class="subj-stat-body">
                        <small class="subj-label">Total Subjects</small>
                        <strong class="subj-value">
                            <?= htmlspecialchars($totalFmt, ENT_QUOTES, 'UTF-8') ?>
                        </strong>
                        <div class="subj-foot">
                            <span class="subj-sub">Approved Foundation Modules</span>
                            <span class="subj-pill blue">Core catalogue</span>
                        </div>
                    </div>
                </div>

                <div class="subj-stat-card">
                    <div class="subj-icon green" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                            stroke-linecap="round" stroke-linejoin="round" width="18" height="18">
                            <circle cx="12" cy="12" r="9" />
                            <polyline points="8.5 12.2 10.8 14.5 15.5 9.5" />
                        </svg>
                    </div>
                    <div class="subj-stat-body">
                        <small class="subj-label">Active Subjects</small>
                        <strong class="subj-value">
                            <?= htmlspecialchars($activeFmt, ENT_QUOTES, 'UTF-8') ?>
                        </strong>
                        <div class="subj-foot">
                            <span class="subj-sub">Open for Bookings</span>
                            <span class="subj-pill <?= htmlspecialchars($activePillClass, ENT_QUOTES, 'UTF-8') ?>">
                                <?= htmlspecialchars($activePillText, ENT_QUOTES, 'UTF-8') ?>
                            </span>
                        </div>
                    </div>
                </div>

                <div class="subj-stat-card">
                    <div class="subj-icon amber" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                            stroke-linecap="round" stroke-linejoin="round" width="18" height="18">
                            <circle cx="12" cy="12" r="9" />
                            <polyline points="12 7 12 12 15.5 14" />
                        </svg>
                    </div>
                    <div class="subj-stat-body">
                        <small class="subj-label">Inactive Subjects</small>
                        <strong class="subj-value">
                            <?= htmlspecialchars($inactiveFmt, ENT_QUOTES, 'UTF-8') ?>
                        </strong>
                        <div class="subj-foot">
                            <span class="subj-sub">Archived / Suspended</span>
                            <span class="subj-pill <?= htmlspecialchars($inactivePillClass, ENT_QUOTES, 'UTF-8') ?>">
                                <?= htmlspecialchars($inactivePillText, ENT_QUOTES, 'UTF-8') ?>
                            </span>
                        </div>
                    </div>
                </div>
            </div>
            <section class="card subj-dir-card">
                <div class="card-h subj-dir-head">
                    <div class="subj-dir-title">
                        <div class="subj-dir-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                                stroke-linecap="round" stroke-linejoin="round" width="18" height="18">
                                <path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20" />
                                <path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z" />
                            </svg>
                        </div>
                        <div>
                            <small class="eyebrow">APPROVED COURSE DIRECTORY</small>
                            <h2 style="margin:0;">Subject List</h2>
                        </div>
                    </div>
                    <span class="subj-tutor-pill">Single tutor ·
                        <?= (int) $totalSubjects ?> modules
                    </span>
                </div>

                <div class="filters subj-toolbar">
                    <div class="subj-search-wrap">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                            stroke-linecap="round" stroke-linejoin="round" width="16" height="16" aria-hidden="true">
                            <circle cx="11" cy="11" r="8" />
                            <line x1="21" y1="21" x2="16.65" y2="16.65" />
                        </svg>
                        <input type="search" id="subSearch" onkeyup="filterSubs()"
                            placeholder="Search by subject code, name, or description...">
                    </div>

                    <div class="pills subj-pills-rail">
                        <button type="button" class="btn pill on" onclick="setTab(this, '')">
                            ALL <span class="pill-cnt">
                                <?= str_pad((string) $totalSubjects, 2, '0', STR_PAD_LEFT) ?>
                            </span>
                        </button>
                        <button type="button" class="btn pill" onclick="setTab(this, 'Active')">
                            ACTIVE <span class="pill-cnt">
                                <?= str_pad((string) $activeCount, 2, '0', STR_PAD_LEFT) ?>
                            </span>
                        </button>
                        <button type="button" class="btn pill" onclick="setTab(this, 'Inactive')">
                            INACTIVE <span class="pill-cnt">
                                <?= str_pad((string) $inactiveCount, 2, '0', STR_PAD_LEFT) ?>
                            </span>
                        </button>
                    </div>
                </div>

                <div class="notice blue subj-notice-bar">
                    <span class="subj-notice-ico" aria-hidden="true"></span>
                    <div>
                        <b>Single-Tutor Academic Model:</b> All approved subjects are assigned to <b>Muhammad Faris Bin
                            Hasbullah (PT-2024-001)</b>.
                    </div>
                </div>

                <div class="scroll">
                    <table id="subsTable" class="subj-table">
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

                        <!-- managing the view, edit and delete button to make it function ! -->
                        <tbody>
                            <?php foreach ($subjects as $s): ?>
                                <?php $stClass = $s['status'] === 'Inactive' ? 'amber' : 'green'; ?>
                                <tr data-status="<?= htmlspecialchars($s['status'], ENT_QUOTES, 'UTF-8') ?>">
                                    <td>
                                        <?= htmlspecialchars($s['no'], ENT_QUOTES, 'UTF-8') ?>
                                    </td>
                                    <td><span class="tag blue">
                                            <?= htmlspecialchars($s['code'], ENT_QUOTES, 'UTF-8') ?>
                                        </span></td>
                                    <td>
                                        <div class="subj-name-cell">
                                            <span class="subj-row-ico" aria-hidden="true">
                                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                                                    stroke-linecap="round" stroke-linejoin="round" width="15" height="15">
                                                    <path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20" />
                                                    <path
                                                        d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z" />
                                                </svg>
                                            </span>
                                            <div>
                                                <b>
                                                    <?= htmlspecialchars($s['name'], ENT_QUOTES, 'UTF-8') ?>
                                                </b><br>
                                                <small>Foundation module</small>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="subj-desc-cell">
                                        <?= htmlspecialchars($s['desc'], ENT_QUOTES, 'UTF-8') ?>
                                    </td>
                                    <td>
                                        <span class="tag <?= $stClass ?> subj-dot-tag">
                                            <i class="dot" aria-hidden="true"></i>
                                            <?= htmlspecialchars($s['status'], ENT_QUOTES, 'UTF-8') ?>
                                        </span>
                                    </td>
                                    <td class="subj-actions-cell">
                                        <button type="button" class="btn ghost">View</button>
                                        <button type="button" class="btn" data-id="<?= (int) $s['id'] ?>"
                                            data-code="<?= htmlspecialchars($s['code'], ENT_QUOTES, 'UTF-8') ?>"
                                            data-name="<?= htmlspecialchars($s['name'], ENT_QUOTES, 'UTF-8') ?>"
                                            data-desc="<?= htmlspecialchars($s['desc'], ENT_QUOTES, 'UTF-8') ?>"
                                            data-status="<?= htmlspecialchars($s['status'], ENT_QUOTES, 'UTF-8') ?>">Edit</button>
                                        <form method="post" style="display:inline;"
                                            onsubmit="return confirm('Delete <?= htmlspecialchars($s['code'], ENT_QUOTES, 'UTF-8') ?>?');">
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="subject_id"
                                                value="<?= (int) ($s['id'] ?? $s['subject_id'] ?? 0) ?>">
                                            <button type="submit" class="btn danger">Delete</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div class="subj-pager-bar">
                    <span id="subjPagerInfo" class="subj-pager-info">
                        Showing 1 to
                        <?= (int) $totalSubjects ?> of
                        <?= (int) $totalSubjects ?> subjects
                    </span>
                    <div class="subj-pager-btns" aria-label="Pagination">
                        <button type="button" id="subjPrevBtn" class="subj-page-btn" onclick="changeSubPage(-1)"
                            aria-label="Previous page">&lsaquo;</button>
                        <div id="subjPageNums" class="subj-page-nums"></div>
                        <button type="button" id="subjNextBtn" class="subj-page-btn" onclick="changeSubPage(1)"
                            aria-label="Next page">&rsaquo;</button>
                    </div>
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

                <label>Subject Code<input type="text" name="code" id="subCode" placeholder="e.g. BCS1023"
                        required></label>
                <label>Subject Name<input type="text" name="name" id="subName" placeholder="e.g. Programming Techniques"
                        required></label>
                <label>Description<textarea name="desc" id="subDesc"
                        placeholder="Syllabus overview..."></textarea></label>
                <div class="actions">
                    <button type="button" class="btn ghost" onclick="closeSubModal()">Cancel</button>
                    <button type="submit" class="btn">Save Subject</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        const SUB_PER_PAGE = 6;
        let curTab = '';
        let curPage = 1;

        function setSubModalTitle(text) {
            const h2 = document.getElementById('subModalTitle');
            if (!h2) return;
            const span = h2.querySelector('span');
            if (span) {
                span.textContent = text;
            } else {
                h2.textContent = text;
            }
        }

        function setTab(btn, st) {
            document.querySelectorAll('.pill').forEach(b => b.classList.remove('on'));
            btn.classList.add('on');
            curTab = st;
            curPage = 1;
            filterSubs();
        }

        function changeSubPage(delta) {
            curPage = Math.max(1, curPage + delta);
            filterSubs();
        }

        function goToSubPage(p) {
            curPage = p;
            filterSubs();
        }

        function filterSubs() {
            const q = (document.getElementById('subSearch')?.value || '').toLowerCase().trim();
            const rows = Array.from(document.querySelectorAll('#subsTable tbody tr'));
            const matched = rows.filter(r => {
                const okText = !q || r.innerText.toLowerCase().includes(q);
                const okTab = !curTab || r.dataset.status === curTab;
                return okText && okTab;
            });

            const total = matched.length;
            const totalPages = Math.max(1, Math.ceil(total / SUB_PER_PAGE));
            if (curPage > totalPages) curPage = totalPages;

            const startIdx = (curPage - 1) * SUB_PER_PAGE;
            const endIdx = Math.min(startIdx + SUB_PER_PAGE, total);

            rows.forEach(r => { r.style.display = 'none'; });
            matched.slice(startIdx, endIdx).forEach(r => { r.style.display = ''; });

            const info = document.getElementById('subjPagerInfo');
            if (info) {
                info.textContent = total === 0
                    ? 'Showing 0 subjects'
                    : `Showing ${startIdx + 1} to ${endIdx} of ${total} subjects`;
            }

            const prevBtn = document.getElementById('subjPrevBtn');
            const nextBtn = document.getElementById('subjNextBtn');
            if (prevBtn) prevBtn.disabled = curPage <= 1 || total === 0;
            if (nextBtn) nextBtn.disabled = curPage >= totalPages || total === 0;

            const nums = document.getElementById('subjPageNums');
            if (nums) {
                nums.innerHTML = '';
                for (let i = 1; i <= totalPages; i++) {
                    const b = document.createElement('button');
                    b.type = 'button';
                    b.className = 'subj-page-btn' + (i === curPage ? ' active' : '');
                    b.textContent = String(i);
                    b.onclick = () => goToSubPage(i);
                    nums.appendChild(b);
                }
            }
        }

        function openAddSubModal() {
            const modal = document.getElementById('subModal');
            if (!modal) return;
            setSubModalTitle('Add New Subject');
            document.getElementById('subAction').value = 'add';
            document.getElementById('subId').value = '';
            document.getElementById('subCode').value = '';
            document.getElementById('subName').value = '';
            document.getElementById('subDesc').value = '';
            modal.style.display = 'flex';
            modal.classList.add('open');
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
                    const code = cells[1].innerText.trim();
                    const name = cells[2].querySelector("b")?.innerText.trim() || cells[2].innerText.trim();
                    const desc = cells[3].innerText.trim();
                    openViewModal(
                        `Subject Details (${code})`,
                        [
                            ["Subject Code", code],
                            ["Subject Name", name],
                            ["Assigned Tutor", "Muhammad Faris Bin Hasbullah (PT-2024-001)"],
                            ["Status", tr.dataset.status || cells[4].innerText.trim()],
                            ["Syllabus Overview", desc],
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

                const code = editBtn.dataset.code || cells[1].innerText.trim();
                setSubModalTitle(`Edit Subject (${code})`);

                const codeEl = modal.querySelector('input[name="code"]');
                const nameEl = modal.querySelector('input[name="name"]');
                const descEl = modal.querySelector('textarea[name="desc"]');

                if (codeEl) codeEl.value = code;
                if (nameEl) nameEl.value = editBtn.dataset.name || (cells[2].querySelector("b")?.innerText.trim() || "");
                if (descEl) descEl.value = editBtn.dataset.desc || cells[3].innerText.trim();

                modal.style.display = "flex";
                modal.classList.add("open");
            }
        });

        document.addEventListener("DOMContentLoaded", () => {
            curPage = 1;
            filterSubs();
        });
    </script>
    <script src="../assets/js/admin.js"></script>
</body>

</html>