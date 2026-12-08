<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/slot_functions.php';
peerlearn_session_start();

$tutorId = (int) current_user_id();
if ($tutorId <= 0) {
    header('Location: ../login.php');
    exit;
}
peerlearn_session_start();

$tutorId = (int) current_user_id();
if ($tutorId <= 0) {
    header('Location: ../login.php');
    exit;
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PeerLearn | Learning Materials</title>
    <link
        href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;700&family=Manrope:wght@700;800&display=swap"
        rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/student.css">
</head>

<body>
    <aside class="side">
        <div class="brand">
            <img src="../assets/images/logo.jpeg" alt="PeerLearn">
        </div>

        <small>TUTOR NAVIGATION</small>

        <nav>
            <a href="dashboard.php" class="active"><i>📊</i>Dashboard</a>
            <a href="profile.php" class=""><i>😄</i>Manage Tutor Profile</a>
            <a href="schedule.php" class=""><i>🕑</i>Manage Schedule</a>
            <a href="bookings.php" class=""><i>📑</i>Manage Bookings</a>
            <a href="attendance.php" class=""><i>✔️</i>Attendance Management</a>
            <a href="materials.php" class=""><i>📄</i>Learning Materials</a>
        </nav>

        <div class="help-box">
            <b>Need help?</b><br>
            Visit student support
        </div>

        <a class="logout" href="../login.html">⇥ Log out</a>
    </aside>

    <div class="wrap">
        <header class="top">
            <button class="menu" type="button" aria-label="Menu">☰</button>

            <input type="search" id="tutorSearch" placeholder="Search materials, subjects, or students...">

            <div class="me">
                <span class="av">MF</span>
                <div>
                    <b>Muhammad Faris Bin Hasbullah</b><br>
                    <small>Tutor · PT2024-001</small>
                </div>
            </div>
        </header>

        <main>
            <div class="title">
                <div>
                    <small class="eyebrow">TUTOR RESOURCE REPOSITORY</small>
                    <h1>Learning Materials</h1>
                    <p>Upload and manage learning materials for your tutoring sessions.</p>
                </div>

                <div class="quota">
                    <small>STORAGE QUOTA</small> <b id="quotaUsedText">48.6 MB / 500 MB</b>
                    <div class="bar"><i id="quotaBarFill" style="width:9.7%"></i></div>
                    <small id="quotaPctText">9.7% used</small>
                </div>
            </div>

            <div class="grid c4">
                <div class="card stat">
                    <i class="blue">▯</i>
                    <div>
                        <small>Total Active Revision Notes</small>
                        <strong id="statTotalMats">05</strong>
                        <small>Shared tutor repository</small>
                    </div>
                </div>

                <div class="card stat">
                    <i class="green">▤</i>
                    <div>
                        <small>Elementary Mathematics Files</small>
                        <strong>02</strong>
                        <small>BUM1113 learning resources</small>
                    </div>
                </div>

                <div class="card stat">
                    <i class="amber">▤</i>
                    <div>
                        <small>Basic Mathematics Files</small>
                        <strong>02</strong>
                        <small>BUM1223 learning resources</small>
                    </div>
                </div>

                <div class="card stat">
                    <i class="blue">▤</i>
                    <div>
                        <small>Physics Files</small>
                        <strong>01</strong>
                        <small>BSP1123 learning resources</small>
                    </div>
                </div>
            </div>

            <div class="tabbar wide-tabs" id="matTabs">
                <button type="button" class="on" data-tab="mine" id="tabMineBtn">TAB 1 · MATERIALS SHARED BY TUTOR
                    (5)</button>
                <button type="button" class="" data-tab="recv" id="tabRecvBtn">TAB 2 · MATERIALS RECEIVED FROM STUDENTS
                    (3)</button>
            </div>

            <div id="tabMine">
                <section class="card">
                    <div class="card-h">
                        <div>
                            <small class="eyebrow">SECTION A</small>
                            <h2>Upload Material</h2>
                        </div>
                        <span class="tag blue">PDF, DOCX, PPTX, PNG</span>
                    </div>

                    <form id="upForm">
                        <div class="upgrid">
                            <div>
                                <div class="two">
                                    <label>Material Title
                                        <input id="upTitle" maxlength="120" placeholder="Enter a clear resource title"
                                            required>
                                    </label>
                                    <label>Subject Course Code
                                        <select id="upSubject" required>
                                            <option value="1|BUM1113|Elementary Mathematics">BUM1113 · Elementary
                                                Mathematics</option>
                                            <option value="2|BUM1223|Basic Mathematics">BUM1223 · Basic Mathematics
                                            </option>
                                            <option value="3|BSP1123|Physics">BSP1123 · Physics</option>
                                        </select>
                                    </label>
                                </div>

                                <label>Description
                                    <textarea id="upDesc" maxlength="500"
                                        placeholder="Describe the topic, intended use, or preparation guidance..."></textarea>
                                </label>
                            </div>

                            <label class="dropzone" for="upFile" id="upDropzone">
                                <b>⇪ Drop a learning material here</b><br>
                                <small>Browse a supported document, presentation, or image (max 10 MB)</small><br>
                                <span class="btn ghost sm">Browse Files</span><br>
                                <small id="upName"></small>
                                <input type="file" id="upFile" accept=".pdf,.doc,.docx,.ppt,.pptx,.png,.jpg,.jpeg"
                                    hidden>
                            </label>
                        </div>

                        <div class="actions">
                            <button type="reset" class="btn ghost" id="upClear">Clear Form</button>
                            <button type="submit" class="btn" id="upBtn">⇪ Upload Material</button>
                        </div>
                    </form>
                </section>

                <div class="split">
                    <section class="card">
                        <div class="card-h">
                            <div>
                                <small class="eyebrow">SECTION B</small>
                                <h2>Uploaded Materials</h2>
                            </div>
                            <span class="tag blue" id="matCountBadge">5 files</span>
                        </div>

                        <div class="filters">
                            <input type="search" id="pageSearch" placeholder="Search material title or file...">
                            <select id="mSubject">
                                <option value="">All subjects</option>
                                <option value="BUM1113">BUM1113</option>
                                <option value="BUM1223">BUM1223</option>
                                <option value="BSP1123">BSP1123</option>
                            </select>
                            <select id="mSort">
                                <option value="new">Newest first</option>
                                <option value="old">Oldest first</option>
                            </select>
                        </div>

                        <div class="scroll">
                            <table id="matTable">
                                <thead>
                                    <tr>
                                        <th>Material Name</th>
                                        <th>Subject</th>
                                        <th>Type</th>
                                        <th>Upload Date</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody id="matTableBody"></tbody>
                            </table>
                        </div>
                        <div class="pager" id="matPager"></div>
                    </section>

                    <aside class="card" id="matPanel" hidden>
                        <div class="card-h">
                            <div>
                                <small class="eyebrow">SELECTED RESOURCE</small>
                                <h2>Edit Material</h2>
                            </div>
                            <button type="button" class="x" id="mClose" aria-label="Close">×</button>
                        </div>

                        <form id="mForm">
                            <input type="hidden" id="mId">
                            <label>Material Title
                                <input id="mTitle" maxlength="120" required>
                            </label>

                            <label>Course Code
                                <select id="mSubj">
                                    <option value="1|BUM1113|Elementary Mathematics">BUM1113 · Elementary Mathematics
                                    </option>
                                    <option value="2|BUM1223|Basic Mathematics">BUM1223 · Basic Mathematics</option>
                                    <option value="3|BSP1123|Physics">BSP1123 · Physics</option>
                                </select>
                            </label>

                            <label>Description
                                <textarea id="mDesc" maxlength="500"></textarea>
                            </label>

                            <div class="intake">
                                <small>Current File Record</small><br>
                                <b id="mFile"></b><br>
                                <small id="mMeta"></small>
                            </div>

                            <input type="file" id="mNew" accept=".pdf,.doc,.docx,.ppt,.pptx,.png,.jpg,.jpeg" hidden>
                            <div class="two">
                                <button type="button" class="btn ghost" id="mReplace">⇪ Replace File</button>
                                <button type="button" class="btn danger" id="mRemove">✕ Remove file</button>
                            </div>
                            <small id="mNewName"></small>

                            <div class="two" style="margin-top:10px">
                                <button type="button" class="btn ghost" id="mCancel">Cancel</button>
                                <button type="submit" class="btn">✓ Save Changes</button>
                            </div>
                        </form>
                    </aside>
                </div>
            </div>

            <div id="tabRecv" hidden>
                <section class="card">
                    <div class="card-h">
                        <div>
                            <small class="eyebrow">TWO-WAY PEER ACCESS</small>
                            <h2>Materials Received from Students</h2>
                        </div>
                        <span class="tag blue">3 files</span>
                    </div>

                    <div class="scroll">
                        <table id="recvTable">
                            <thead>
                                <tr>
                                    <th>Student</th>
                                    <th>Subject</th>
                                    <th>Session</th>
                                    <th>Booking</th>
                                    <th>Material</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td><b>Nurul Aina Binti Ahmad</b></td>
                                    <td><b>BUM1113</b><br><small>Elementary Mathematics</small></td>
                                    <td>07 Nov 2026<br><small>10:00 AM</small></td>
                                    <td><span class="tag green">Confirmed</span></td>
                                    <td><a href="#" class="preview-link">aina-linear-equations-notes.pdf</a></td>
                                </tr>
                                <tr>
                                    <td><b>Siti Sarah</b></td>
                                    <td><b>BUM1223</b><br><small>Basic Mathematics</small></td>
                                    <td>06 Nov 2026<br><small>02:00 PM</small></td>
                                    <td><span class="tag green">Confirmed</span></td>
                                    <td><a href="#" class="preview-link">sarah-chain-rule-attempt.png</a></td>
                                </tr>
                                <tr>
                                    <td><b>Nur Izzati</b></td>
                                    <td><b>BSP1123</b><br><small>Physics</small></td>
                                    <td>04 Nov 2026<br><small>04:00 PM</small></td>
                                    <td><span class="tag blue">Completed</span></td>
                                    <td><a href="#" class="preview-link">izzati-projectile-draft.docx</a></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>
            </div>

            <footer>
                &copy; 2026 PeerLearn · Universiti Malaysia Pahang Al-Sultan Abdullah (UMPSA)
            </footer>
        </main>
    </div>

    <div class="toast" role="status"></div>

    <script src="../assets/js/tutor.js" defer></script>
    <script>
        (function () {
            let materials = [
                {
                    id: 1,
                    title: 'Elementary Mathematics Revision Notes',
                    desc: 'Core revision notes covering algebraic expressions and equation-solving steps.',
                    subject_id: 1,
                    scode: 'BUM1113',
                    sname: 'Elementary Mathematics',
                    file: 'elementary-mathematics-revision.pdf',
                    type: 'PDF',
                    size: '5.2 MB',
                    sizeMb: 5.2,
                    date: '08 Nov 2026',
                    ts: 1794096000
                },
                {
                    id: 2,
                    title: 'Algebra Practice Set 03',
                    desc: 'Practice exercises on linear equations, inequalities, and factoring.',
                    subject_id: 1,
                    scode: 'BUM1113',
                    sname: 'Elementary Mathematics',
                    file: 'algebra-practice-set-03.pdf',
                    type: 'PDF',
                    size: '3.1 MB',
                    sizeMb: 3.1,
                    date: '07 Nov 2026',
                    ts: 1794009600
                },
                {
                    id: 3,
                    title: 'Limits & Continuity Summary Sheet',
                    desc: 'Key formulas and graphical intuition for limits and continuity.',
                    subject_id: 2,
                    scode: 'BUM1223',
                    sname: 'Basic Mathematics',
                    file: 'limits-continuity-summary.pdf',
                    type: 'PDF',
                    size: '2.9 MB',
                    sizeMb: 2.9,
                    date: '05 Nov 2026',
                    ts: 1793836800
                },
                {
                    id: 4,
                    title: 'Vectors & Dot Product Tutorial',
                    desc: '2D and 3D vector projections, angles, and geometric applications.',
                    subject_id: 2,
                    scode: 'BUM1223',
                    sname: 'Basic Mathematics',
                    file: 'vectors-dot-product.pptx',
                    type: 'PPTX',
                    size: '6.1 MB',
                    sizeMb: 6.1,
                    date: '03 Nov 2026',
                    ts: 1793664000
                },
                {
                    id: 5,
                    title: 'Kinematics & Motion Graphs Notes',
                    desc: 'Displacement-time, velocity-time, and projectile motion notes.',
                    subject_id: 3,
                    scode: 'BSP1123',
                    sname: 'Physics',
                    file: 'kinematics-motion-graphs.pdf',
                    type: 'PDF',
                    size: '4.0 MB',
                    sizeMb: 4.0,
                    date: '01 Nov 2026',
                    ts: 1793491200
                }
            ];

            let nextId = 6;
            const tbody = document.getElementById('matTableBody');
            const pageSearch = document.getElementById('pageSearch');
            const mSubject = document.getElementById('mSubject');
            const mSort = document.getElementById('mSort');
            const topSearch = document.getElementById('tutorSearch');

            const upForm = document.getElementById('upForm');
            const upFile = document.getElementById('upFile');
            const upName = document.getElementById('upName');
            const upDropzone = document.getElementById('upDropzone');

            const matPanel = document.getElementById('matPanel');
            const mForm = document.getElementById('mForm');
            const mId = document.getElementById('mId');
            const mTitle = document.getElementById('mTitle');
            const mSubj = document.getElementById('mSubj');
            const mDesc = document.getElementById('mDesc');
            const mFile = document.getElementById('mFile');
            const mMeta = document.getElementById('mMeta');
            const mNew = document.getElementById('mNew');
            const mNewName = document.getElementById('mNewName');

            function showToast(msg) {
                const toast = document.querySelector('.toast');
                if (!toast) return;
                toast.textContent = msg;
                toast.classList.add('show');
                setTimeout(() => toast.classList.remove('show'), 2200);
            }

            function escapeHtml(str) {
                return String(str)
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;');
            }

            function renderStatsAndQuota() {
                const total = materials.length;
                const usedMb = 27.3 + materials.reduce((acc, m) => acc + (Number(m.sizeMb) || 1.5), 0);
                const pct = Math.min(100, ((usedMb / 500) * 100)).toFixed(1);

                const statTotal = document.getElementById('statTotalMats');
                const matCountBadge = document.getElementById('matCountBadge');
                const tabMineBtn = document.getElementById('tabMineBtn');
                const quotaUsedText = document.getElementById('quotaUsedText');
                const quotaBarFill = document.getElementById('quotaBarFill');
                const quotaPctText = document.getElementById('quotaPctText');

                if (statTotal) statTotal.textContent = String(total).padStart(2, '0');
                if (matCountBadge) matCountBadge.textContent = `${total} files`;
                if (tabMineBtn) tabMineBtn.textContent = `TAB 1 · MATERIALS SHARED BY TUTOR (${total})`;
                if (quotaUsedText) quotaUsedText.textContent = `${usedMb.toFixed(1)} MB / 500 MB`;
                if (quotaBarFill) quotaBarFill.style.width = `${pct}%`;
                if (quotaPctText) quotaPctText.textContent = `${pct}% used`;
            }

            function openEditPanel(id) {
                const item = materials.find((m) => m.id === id);
                if (!item || !matPanel) return;
                matPanel.hidden = false;
                if (mId) mId.value = item.id;
                if (mTitle) mTitle.value = item.title;
                if (mSubj) mSubj.value = `${item.subject_id}|${item.scode}|${item.sname}`;
                if (mDesc) mDesc.value = item.desc;
                if (mFile) mFile.textContent = item.file;
                if (mMeta) mMeta.textContent = `${item.type} · ${item.size} · Uploaded ${item.date}`;
                if (mNewName) mNewName.textContent = '';
            }

            function renderTable() {
                if (!tbody) return;
                const q = ((pageSearch?.value || '') + ' ' + (topSearch?.value || '')).trim().toLowerCase();
                const subj = (mSubject?.value || '').trim();
                const sort = mSort?.value || 'new';

                let list = materials.filter((m) => {
                    const okSubj = !subj || m.scode === subj;
                    const blob = `${m.title} ${m.file} ${m.scode} ${m.sname}`.toLowerCase();
                    const okQ = !q || blob.includes(q);
                    return okSubj && okQ;
                });

                list.sort((a, b) => sort === 'old' ? a.ts - b.ts : b.ts - a.ts);

                if (list.length === 0) {
                    tbody.innerHTML = '<tr><td colspan="5" class="empty">No materials found.</td></tr>';
                    return;
                }

                tbody.innerHTML = list.map((m) => `
                    <tr>
                        <td>
                            <div class="who">
                                <span class="pav">▯</span>
                                <div><b>${escapeHtml(m.title)}</b><br><small>${escapeHtml(m.file)}</small></div>
                            </div>
                        </td>
                        <td><b>${escapeHtml(m.scode)}</b><br><small>${escapeHtml(m.sname)}</small></td>
                        <td><span class="tag grey">${escapeHtml(m.type)}</span></td>
                        <td>${escapeHtml(m.date)}</td>
                        <td>
                            <div class="tbl-actions">
                                <button type="button" class="btn ghost sm preview-mat-btn" data-file="${escapeHtml(m.file)}">Open</button>
                                <button type="button" class="btn ghost sm edit-mat-btn" data-id="${m.id}">Edit Material</button>
                            </div>
                        </td>
                    </tr>
                `).join('');

                tbody.querySelectorAll('.edit-mat-btn').forEach((btn) => {
                    btn.addEventListener('click', function () {
                        openEditPanel(Number(this.dataset.id));
                    });
                });

                tbody.querySelectorAll('.preview-mat-btn').forEach((btn) => {
                    btn.addEventListener('click', function () {
                        showToast('Previewing file: ' + (this.dataset.file || 'material'));
                    });
                });
            }

            document.querySelectorAll('#matTabs button').forEach((btn) => {
                btn.addEventListener('click', function () {
                    const tab = this.dataset.tab;
                    document.querySelectorAll('#matTabs button').forEach((b) => b.classList.toggle('on', b === this));
                    document.getElementById('tabMine').hidden = tab !== 'mine';
                    document.getElementById('tabRecv').hidden = tab !== 'recv';
                });
            });

            upFile?.addEventListener('change', function () {
                if (upName) {
                    upName.textContent = (this.files && this.files[0]) ? 'Selected: ' + this.files[0].name : '';
                }
            });

            upDropzone?.addEventListener('dragover', function (e) {
                e.preventDefault();
                this.style.borderColor = '#2563eb';
            });

            upDropzone?.addEventListener('dragleave', function () {
                this.style.borderColor = '';
            });

            upDropzone?.addEventListener('drop', function (e) {
                e.preventDefault();
                this.style.borderColor = '';
                if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files[0] && upFile) {
                    upFile.files = e.dataTransfer.files;
                    if (upName) upName.textContent = 'Selected: ' + e.dataTransfer.files[0].name;
                }
            });

            document.getElementById('upClear')?.addEventListener('click', () => {
                if (upName) upName.textContent = '';
            });

            upForm?.addEventListener('submit', function (e) {
                e.preventDefault();
                const title = document.getElementById('upTitle')?.value.trim() || '';
                const subjRaw = document.getElementById('upSubject')?.value || '1|BUM1113|Elementary Mathematics';
                const desc = document.getElementById('upDesc')?.value.trim() || '';
                const fileObj = upFile?.files?.[0] || null;
                const fileName = fileObj ? fileObj.name : (title.toLowerCase().replace(/[^a-z0-9]+/g, '-') || 'learning-material') + '.pdf';
                const ext = (fileName.split('.').pop() || 'PDF').toUpperCase();
                const sizeMb = fileObj ? Math.max(0.2, Number((fileObj.size / 1048576).toFixed(1))) : 2.0;

                const [sid, scode, sname] = subjRaw.split('|');
                materials.unshift({
                    id: nextId++,
                    title,
                    desc,
                    subject_id: Number(sid) || 1,
                    scode: scode || 'BUM1113',
                    sname: sname || 'Elementary Mathematics',
                    file: fileName,
                    type: ext,
                    size: `${sizeMb} MB`,
                    sizeMb,
                    date: '08 Dec 2026',
                    ts: Math.floor(Date.now() / 1000)
                });

                upForm.reset();
                if (upName) upName.textContent = '';
                renderStatsAndQuota();
                renderTable();
                showToast('Material uploaded.');
            });

            mForm?.addEventListener('submit', function (e) {
                e.preventDefault();
                const item = materials.find((m) => m.id === Number(mId.value));
                if (!item) return;
                const [sid, scode, sname] = (mSubj?.value || '1|BUM1113|Elementary Mathematics').split('|');
                item.title = mTitle?.value.trim() || item.title;
                item.subject_id = Number(sid) || item.subject_id;
                item.scode = scode || item.scode;
                item.sname = sname || item.sname;
                item.desc = mDesc?.value.trim() || '';
                if (mNew?.files?.[0]) {
                    item.file = mNew.files[0].name;
                    item.type = (item.file.split('.').pop() || item.type).toUpperCase();
                }
                renderTable();
                openEditPanel(item.id);
                showToast('Material updated.');
            });

            document.getElementById('mReplace')?.addEventListener('click', () => mNew?.click());
            mNew?.addEventListener('change', function () {
                if (mNewName && this.files?.[0]) {
                    mNewName.textContent = 'New file: ' + this.files[0].name;
                }
            });

            document.getElementById('mRemove')?.addEventListener('click', () => {
                const id = Number(mId?.value || 0);
                if (!id) return;
                if (!confirm('Remove this material?')) return;
                materials = materials.filter((m) => m.id !== id);
                if (matPanel) matPanel.hidden = true;
                renderStatsAndQuota();
                renderTable();
                showToast('Material removed.');
            });

            document.getElementById('mClose')?.addEventListener('click', () => { if (matPanel) matPanel.hidden = true; });
            document.getElementById('mCancel')?.addEventListener('click', () => { if (matPanel) matPanel.hidden = true; });

            pageSearch?.addEventListener('input', renderTable);
            topSearch?.addEventListener('input', renderTable);
            mSubject?.addEventListener('change', renderTable);
            mSort?.addEventListener('change', renderTable);

            document.querySelectorAll('#recvTable .preview-link').forEach((a) => {
                a.addEventListener('click', function (e) {
                    e.preventDefault();
                    showToast('Student material: ' + this.textContent);
                });
            });

            renderStatsAndQuota();
            renderTable();
        })();
    </script>
</body>

</html>