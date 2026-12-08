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
    <title>PeerLearn | Manage Bookings</title>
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

            <input type="search" id="tutorSearch" placeholder="Search booking ID, student name, matric, or subject...">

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
                    <small class="eyebrow">TUTOR BOOKING ADMINISTRATION</small>
                    <h1>Manage Bookings</h1>
                    <p>View and manage student booking requests and session reservations.</p>
                </div>
                <span class="tag green">● Muhammad Faris Bin Hasbullah · PT2024-001</span>
            </div>

            <div class="grid c4">
                <div class="card stat">
                    <i class="blue">▦</i>
                    <div>
                        <small>Total Bookings</small>
                        <strong id="statTotal">5</strong>
                        <small>All booking records</small>
                    </div>
                </div>

                <div class="card stat">
                    <i class="amber">◷</i>
                    <div>
                        <small>Pending Requests</small>
                        <strong id="statPending">02</strong>
                        <small>Awaiting tutor review</small>
                    </div>
                </div>

                <div class="card stat">
                    <i class="green">✓</i>
                    <div>
                        <small>Confirmed Bookings</small>
                        <strong id="statConfirmed">01</strong>
                        <small>Upcoming reservations</small>
                    </div>
                </div>

                <div class="card stat">
                    <i class="blue">✓</i>
                    <div>
                        <small>Completed Sessions</small>
                        <strong id="statCompleted">1</strong>
                        <small>Verified attendance</small>
                    </div>
                </div>
            </div>

            <section class="card">
                <div class="tabbar" id="bkTabs">
                    <button type="button" class="on" data-tab="All">All Bookings</button>
                    <button type="button" class="" data-tab="Pending">Pending</button>
                    <button type="button" class="" data-tab="Confirmed">Confirmed</button>
                    <button type="button" class="" data-tab="Completed">Completed</button>
                    <button type="button" class="" data-tab="Cancelled">Cancelled</button>
                    <button type="button" class="" data-tab="CancelReq">Cancellation Requests</button>
                </div>

                <div class="filters">
                    <label>Filter by Subject
                        <select id="bkSubject">
                            <option value="">All subjects</option>
                            <option value="BUM1113">BUM1113 · Elementary Mathematics</option>
                            <option value="BUM1223">BUM1223 · Basic Mathematics</option>
                            <option value="BSP1123">BSP1123 · Physics</option>
                        </select>
                    </label>

                    <label>Sort by
                        <select id="bkSort">
                            <option value="new">Newest first</option>
                            <option value="old">Oldest first</option>
                        </select>
                    </label>

                    <small id="bkCount" class="right-note">5 records</small>
                </div>
            </section>

            <div class="split" id="bkSplit">
                <section class="card">
                    <div class="card-h">
                        <div>
                            <small class="eyebrow">TUTOR BOOKING REGISTER</small>
                            <h2>Booking Register</h2>
                        </div>
                        <span class="tag blue" id="bkShown">Showing 5</span>
                    </div>

                    <div class="scroll">
                        <table id="bkTable">
                            <thead>
                                <tr>
                                    <th>Booking ID</th>
                                    <th>Student Name &amp; Matric</th>
                                    <th>Subject</th>
                                    <th>Session Date &amp; Time</th>
                                    <th>Proposed Rate</th>
                                    <th>Booking Status</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody id="bkTableBody"></tbody>
                        </table>
                    </div>
                    <div class="pager" id="bkPager"></div>
                </section>

                <aside class="card" id="bkPanel" hidden>
                    <div class="card-h">
                        <div>
                            <small class="eyebrow">SELECTED BOOKING DETAILS</small>
                            <h2 id="pCode"></h2>
                        </div>
                        <button type="button" class="x" id="pClose" aria-label="Close">×</button>
                    </div>

                    <div class="pstudent">
                        <span class="pav big" id="pIni"></span>
                        <div>
                            <small>Student</small><br>
                            <b id="pName"></b><br>
                            <small id="pSub2"></small>
                        </div>
                    </div>

                    <ul class="kv">
                        <li><span>Course / Subject</span><b id="pSubj"></b></li>
                        <li><span>Session Date &amp; Time</span><b id="pWhen"></b></li>
                        <li><span>Venue Specification</span><b id="pVenue"></b></li>
                        <li><span>Rate Basis</span><b id="pRate"></b></li>
                        <li><span>Duration</span><b id="pDur"></b></li>
                    </ul>

                    <div class="total">
                        <span>Total Billable Amount</span>
                        <b id="pTotal"></b>
                    </div>

                    <small class="eyebrow">WORKFLOW STAGE</small>
                    <b id="pStage"></b>
                    <div class="stage"><i></i><i></i><i></i></div>
                    <div class="stage-l">
                        <small>Request submitted</small>
                        <small>Tutor review</small>
                        <small>Session completion</small>
                    </div>

                    <div class="intake">
                        <b>Student Intake Notes</b><br>
                        <span id="pNotes"></span>
                    </div>

                    <div id="pForm">
                        <input type="hidden" id="pId" value="">
                        <button type="button" class="btn wide" id="pAccept">✓ Confirm Booking</button>
                        <button type="button" class="btn danger wide" id="pDecline">Reject Booking</button>
                        <button type="button" class="btn ghost wide" id="pResched">📅 Reschedule Request</button>
                        <button type="button" class="btn ghost wide" id="pClose2">Close Panel</button>
                    </div>
                </aside>
            </div>

            <section class="card">
                <div class="card-h">
                    <div>
                        <small class="eyebrow">TUTOR APPROVAL QUEUE</small>
                        <h2>Cancellation Requests</h2>
                    </div>
                    <span class="tag blue" id="cancelReqCount">1 pending</span>
                </div>

                <div class="scroll">
                    <table>
                        <thead>
                            <tr>
                                <th>Student Name &amp; Matric</th>
                                <th>Subject</th>
                                <th>Session Date</th>
                                <th>Request Date</th>
                                <th>Decision</th>
                                <th>Approval Action</th>
                            </tr>
                        </thead>
                        <tbody id="cancelReqBody"></tbody>
                    </table>
                </div>
            </section>

            <section class="card guide">
                <i class="ico blue">📖</i>
                <div>
                    <b>Academic Booking &amp; Cancellation Policy</b><br>
                    <small>Booking confirmations, rejections, rescheduling, and cancellation approvals must follow UMPSA
                        PeerLearn academic support and attendance regulations.</small>
                </div>
                <small>Actions are recorded under Muhammad Faris Bin Hasbullah · PT2024-001</small>
            </section>

            <div class="modal" id="reschedModal" hidden>
                <form class="dialog" id="reschedForm">
                    <div class="dh">
                        <h2>Reschedule booking</h2>
                        <button type="button" class="x" id="rClose">×</button>
                    </div>
                    <div class="db">
                        <p>Move this booking to another of your available slots for the same subject. The old slot is
                            released automatically.</p>
                        <input type="hidden" id="rId" value="">
                        <label>New slot
                            <select id="rSlot" required>
                                <option value="">Choose an available slot</option>
                            </select>
                        </label>
                        <p id="rNone" class="err" hidden>You have no available slot for this subject. Add one in Manage
                            Schedule first.</p>
                    </div>
                    <div class="df">
                        <button type="button" class="btn ghost" id="rCancel">Cancel</button>
                        <button type="submit" class="btn" id="rGo">Move booking</button>
                    </div>
                </form>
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
            let bookings = [
                {
                    id: 1,
                    code: 'BK-2026-001',
                    grp: 'Pending',
                    label: 'Pending',
                    color: 'amber',
                    st: 'PENDING',
                    name: 'Siti Sarah',
                    ini: 'SS',
                    matric: 'CA22018',
                    faculty: 'Faculty of Computing',
                    subject_id: 1,
                    scode: 'BUM1113',
                    sname: 'Elementary Mathematics',
                    date: '10 Dec 2026',
                    time: '10:00 AM – 11:30 AM',
                    ts: 1796868000,
                    venue: 'UMPSA Library Discussion Room 1',
                    rate: 18.00,
                    min: 90,
                    total: 27.00,
                    notes: 'Need help with quadratic equations and algebraic fractions before quiz.',
                    req: '07 Dec 2026'
                },
                {
                    id: 2,
                    code: 'BK-2026-002',
                    grp: 'Pending',
                    label: 'Pending',
                    color: 'amber',
                    st: 'PENDING',
                    name: 'Ahmad Daniel',
                    ini: 'AD',
                    matric: 'CB21045',
                    faculty: 'Faculty of Mechanical Engineering',
                    subject_id: 3,
                    scode: 'BSP1123',
                    sname: 'Physics',
                    date: '11 Dec 2026',
                    time: '2:00 PM – 3:00 PM',
                    ts: 1796968800,
                    venue: 'UMPSA Library Discussion Room 2',
                    rate: 18.00,
                    min: 60,
                    total: 18.00,
                    notes: 'Focusing on projectile motion and Newton second law tutorial questions.',
                    req: '07 Dec 2026'
                },
                {
                    id: 3,
                    code: 'BK-2026-003',
                    grp: 'Confirmed',
                    label: 'Confirmed',
                    color: 'green',
                    st: 'CONFIRMED',
                    name: 'Nurul Aina Binti Ahmad',
                    ini: 'NA',
                    matric: 'CA22042',
                    faculty: 'Faculty of Computing',
                    subject_id: 2,
                    scode: 'BUM1223',
                    sname: 'Basic Mathematics',
                    date: '12 Dec 2026',
                    time: '4:00 PM – 5:00 PM',
                    ts: 1797062400,
                    venue: 'UMPSA Library Discussion Room 1',
                    rate: 18.00,
                    min: 60,
                    total: 18.00,
                    notes: 'Revision for limits, continuity, and basic differentiation rules.',
                    req: '06 Dec 2026'
                },
                {
                    id: 4,
                    code: 'BK-2026-004',
                    grp: 'CancelReq',
                    label: 'Cancel Requested',
                    color: 'amber',
                    st: 'CANCEL_REQUESTED',
                    name: 'Nur Izzati',
                    ini: 'NI',
                    matric: 'CB21087',
                    faculty: 'Faculty of Industrial Sciences & Technology',
                    subject_id: 1,
                    scode: 'BUM1113',
                    sname: 'Elementary Mathematics',
                    date: '13 Dec 2026',
                    time: '10:00 AM – 11:00 AM',
                    ts: 1797127200,
                    venue: 'UMPSA Library Discussion Room 3',
                    rate: 18.00,
                    min: 60,
                    total: 18.00,
                    notes: 'Schedule clash with faculty lab replacement session.',
                    req: '08 Dec 2026'
                },
                {
                    id: 5,
                    code: 'BK-2026-005',
                    grp: 'Completed',
                    label: 'Completed',
                    color: 'blue',
                    st: 'COMPLETED',
                    name: 'Daniel Lee',
                    ini: 'DL',
                    matric: 'CB22064',
                    faculty: 'Faculty of Electrical & Electronics Engineering',
                    subject_id: 3,
                    scode: 'BSP1123',
                    sname: 'Physics',
                    date: '05 Dec 2026',
                    time: '2:00 PM – 3:30 PM',
                    ts: 1796450400,
                    venue: 'UMPSA Library Discussion Room 1',
                    rate: 18.00,
                    min: 90,
                    total: 27.00,
                    notes: 'Completed wave superposition and standing wave exercises.',
                    req: '01 Dec 2026'
                }
            ];

            const freeSlots = [
                { slot_id: 101, subject_id: 1, label: 'BUM1113 · 14 Dec 2026 · 10:00 AM – 11:30 AM · UMPSA Library Discussion Room 1', date: '14 Dec 2026', time: '10:00 AM – 11:30 AM', venue: 'UMPSA Library Discussion Room 1' },
                { slot_id: 102, subject_id: 2, label: 'BUM1223 · 15 Dec 2026 · 2:00 PM – 3:00 PM · UMPSA Library Discussion Room 2', date: '15 Dec 2026', time: '2:00 PM – 3:00 PM', venue: 'UMPSA Library Discussion Room 2' },
                { slot_id: 103, subject_id: 3, label: 'BSP1123 · 16 Dec 2026 · 4:00 PM – 5:00 PM · UMPSA Library Discussion Room 1', date: '16 Dec 2026', time: '4:00 PM – 5:00 PM', venue: 'UMPSA Library Discussion Room 1' }
            ];

            let currentTab = 'All';
            let selectedId = null;

            const tbody = document.getElementById('bkTableBody');
            const cancelReqBody = document.getElementById('cancelReqBody');
            const bkSubject = document.getElementById('bkSubject');
            const bkSort = document.getElementById('bkSort');
            const bkCount = document.getElementById('bkCount');
            const bkShown = document.getElementById('bkShown');
            const searchInput = document.getElementById('tutorSearch');

            const bkPanel = document.getElementById('bkPanel');
            const pId = document.getElementById('pId');
            const pAccept = document.getElementById('pAccept');
            const pDecline = document.getElementById('pDecline');
            const pResched = document.getElementById('pResched');

            const reschedModal = document.getElementById('reschedModal');
            const reschedForm = document.getElementById('reschedForm');
            const rId = document.getElementById('rId');
            const rSlot = document.getElementById('rSlot');
            const rNone = document.getElementById('rNone');
            const rGo = document.getElementById('rGo');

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

            function renderStats() {
                const total = bookings.length;
                const pending = bookings.filter((b) => b.grp === 'Pending').length;
                const confirmed = bookings.filter((b) => b.grp === 'Confirmed').length;
                const completed = bookings.filter((b) => b.grp === 'Completed').length;

                document.getElementById('statTotal').textContent = String(total);
                document.getElementById('statPending').textContent = String(pending).padStart(2, '0');
                document.getElementById('statConfirmed').textContent = String(confirmed).padStart(2, '0');
                document.getElementById('statCompleted').textContent = String(completed);
            }

            function openPanel(id) {
                const item = bookings.find((b) => b.id === id);
                if (!item || !bkPanel) return;
                selectedId = item.id;
                bkPanel.hidden = false;
                if (pId) pId.value = item.id;

                document.getElementById('pCode').textContent = item.code;
                document.getElementById('pIni').textContent = item.ini;
                document.getElementById('pName').textContent = item.name;
                document.getElementById('pSub2').textContent = `${item.matric} · ${item.faculty}`;
                document.getElementById('pSubj').textContent = `${item.scode} · ${item.sname}`;
                document.getElementById('pWhen').textContent = `${item.date} (${item.time})`;
                document.getElementById('pVenue').textContent = item.venue;
                document.getElementById('pRate').textContent = `RM ${item.rate.toFixed(2)} / hour`;
                document.getElementById('pDur').textContent = `${item.min} minutes`;
                document.getElementById('pTotal').textContent = `RM ${item.total.toFixed(2)}`;
                document.getElementById('pStage').textContent = item.label;
                document.getElementById('pNotes').textContent = item.notes || 'No intake notes provided.';

                const isPending = item.st === 'PENDING';
                const canResched = item.st === 'PENDING' || item.st === 'CONFIRMED';
                if (pAccept) pAccept.style.display = isPending ? '' : 'none';
                if (pDecline) pDecline.style.display = isPending ? '' : 'none';
                if (pResched) pResched.style.display = canResched ? '' : 'none';
            }

            function renderTable() {
                if (!tbody) return;
                const subj = (bkSubject ? bkSubject.value : '').trim();
                const sort = bkSort ? bkSort.value : 'new';
                const q = (searchInput ? searchInput.value : '').trim().toLowerCase();

                let list = bookings.filter((b) => {
                    const okTab = currentTab === 'All' || b.grp === currentTab;
                    const okSubj = !subj || b.scode === subj;
                    const blob = `${b.code} ${b.name} ${b.matric} ${b.scode} ${b.sname}`.toLowerCase();
                    const okQ = !q || blob.includes(q);
                    return okTab && okSubj && okQ;
                });

                list.sort((a, b) => sort === 'old' ? a.ts - b.ts : b.ts - a.ts);

                if (bkCount) bkCount.textContent = `${list.length} records`;
                if (bkShown) bkShown.textContent = `Showing ${list.length}`;

                if (list.length === 0) {
                    tbody.innerHTML = '<tr><td colspan="7" class="empty">No bookings match these filters.</td></tr>';
                    return;
                }

                tbody.innerHTML = list.map((b) => `
                    <tr>
                        <td><b>${escapeHtml(b.code)}</b></td>
                        <td>
                            <div class="who">
                                <span class="pav">${escapeHtml(b.ini)}</span>
                                <div><b>${escapeHtml(b.name)}</b><br><small>${escapeHtml(b.matric)}</small></div>
                            </div>
                        </td>
                        <td><b>${escapeHtml(b.scode)}</b><br><small>${escapeHtml(b.sname)}</small></td>
                        <td>${escapeHtml(b.date)}<br><small>${escapeHtml(b.time)}</small></td>
                        <td>RM ${b.rate.toFixed(2)} / hr</td>
                        <td><span class="tag ${escapeHtml(b.color)}">● ${escapeHtml(b.label)}</span></td>
                        <td>
                            <div class="tbl-actions">
                                <button type="button" class="btn ghost sm view-bk-btn" data-id="${b.id}">View Details</button>
                                ${b.st === 'PENDING' ? `<button type="button" class="btn ok sm quick-confirm-btn" data-id="${b.id}">Confirm</button>` : ''}
                            </div>
                        </td>
                    </tr>
                `).join('');

                tbody.querySelectorAll('.view-bk-btn').forEach((btn) => {
                    btn.addEventListener('click', function () {
                        openPanel(Number(this.dataset.id));
                    });
                });

                tbody.querySelectorAll('.quick-confirm-btn').forEach((btn) => {
                    btn.addEventListener('click', function () {
                        confirmBooking(Number(this.dataset.id));
                    });
                });
            }

            function renderCancelRequests() {
                if (!cancelReqBody) return;
                const reqs = bookings.filter((b) => b.grp === 'CancelReq');
                const badge = document.getElementById('cancelReqCount');
                if (badge) badge.textContent = `${reqs.length} pending`;

                if (reqs.length === 0) {
                    cancelReqBody.innerHTML = '<tr><td colspan="6" class="empty">No cancellation requests.</td></tr>';
                    return;
                }

                cancelReqBody.innerHTML = reqs.map((b) => `
                    <tr>
                        <td><b>${escapeHtml(b.name)}</b><br><small>${escapeHtml(b.matric)}</small></td>
                        <td><b>${escapeHtml(b.scode)}</b><br><small>${escapeHtml(b.sname)}</small></td>
                        <td>${escapeHtml(b.date)}</td>
                        <td>${escapeHtml(b.req)}</td>
                        <td><span class="tag amber">Pending</span></td>
                        <td>
                            <div class="tbl-actions">
                                <button type="button" class="btn ok sm app-cancel-btn" data-id="${b.id}">Approve</button>
                                <button type="button" class="btn danger sm rej-cancel-btn" data-id="${b.id}">Reject</button>
                            </div>
                        </td>
                    </tr>
                `).join('');

                cancelReqBody.querySelectorAll('.app-cancel-btn').forEach((btn) => {
                    btn.addEventListener('click', function () {
                        if (!confirm('Approve this cancellation? The slot becomes available again.')) return;
                        const item = bookings.find((b) => b.id === Number(this.dataset.id));
                        if (!item) return;
                        item.grp = 'Cancelled';
                        item.label = 'Cancelled';
                        item.color = 'grey';
                        item.st = 'CANCELLED';
                        refreshAll();
                        showToast('Cancellation approved. The slot is available again.');
                    });
                });

                cancelReqBody.querySelectorAll('.rej-cancel-btn').forEach((btn) => {
                    btn.addEventListener('click', function () {
                        const item = bookings.find((b) => b.id === Number(this.dataset.id));
                        if (!item) return;
                        item.grp = 'Confirmed';
                        item.label = 'Confirmed';
                        item.color = 'green';
                        item.st = 'CONFIRMED';
                        refreshAll();
                        showToast('Cancellation request rejected. The booking stays confirmed.');
                    });
                });
            }

            function confirmBooking(id) {
                const item = bookings.find((b) => b.id === id);
                if (!item) return;
                item.grp = 'Confirmed';
                item.label = 'Confirmed';
                item.color = 'green';
                item.st = 'CONFIRMED';
                refreshAll();
                if (selectedId === id) openPanel(id);
                showToast('Booking confirmed.');
            }

            function declineBooking(id) {
                const item = bookings.find((b) => b.id === id);
                if (!item) return;
                if (!confirm('Reject this booking? The slot will be released.')) return;
                item.grp = 'Cancelled';
                item.label = 'Declined';
                item.color = 'grey';
                item.st = 'DECLINED';
                refreshAll();
                if (selectedId === id) openPanel(id);
                showToast('Booking rejected and the slot is available again.');
            }

            function refreshAll() {
                renderStats();
                renderTable();
                renderCancelRequests();
            }

            document.querySelectorAll('#bkTabs button').forEach((btn) => {
                btn.addEventListener('click', function () {
                    currentTab = this.dataset.tab || 'All';
                    document.querySelectorAll('#bkTabs button').forEach((b) => b.classList.toggle('on', b === this));
                    renderTable();
                });
            });

            bkSubject?.addEventListener('change', renderTable);
            bkSort?.addEventListener('change', renderTable);
            searchInput?.addEventListener('input', renderTable);

            document.getElementById('pClose')?.addEventListener('click', () => { if (bkPanel) bkPanel.hidden = true; });
            document.getElementById('pClose2')?.addEventListener('click', () => { if (bkPanel) bkPanel.hidden = true; });
            pAccept?.addEventListener('click', () => { if (selectedId) confirmBooking(selectedId); });
            pDecline?.addEventListener('click', () => { if (selectedId) declineBooking(selectedId); });

            pResched?.addEventListener('click', () => {
                const item = bookings.find((b) => b.id === selectedId);
                if (!item || !reschedModal || !rSlot) return;
                if (rId) rId.value = item.id;

                const matching = freeSlots.filter((s) => s.subject_id === item.subject_id);
                rSlot.innerHTML = '<option value="">Choose an available slot</option>' +
                    matching.map((s) => `<option value="${s.slot_id}">${escapeHtml(s.label)}</option>`).join('');

                if (rNone) rNone.hidden = matching.length > 0;
                if (rGo) rGo.disabled = matching.length === 0;
                reschedModal.hidden = false;
            });

            reschedForm?.addEventListener('submit', function (e) {
                e.preventDefault();
                const item = bookings.find((b) => b.id === Number(rId.value));
                const slot = freeSlots.find((s) => s.slot_id === Number(rSlot.value));
                if (!item || !slot) return;
                item.date = slot.date;
                item.time = slot.time;
                item.venue = slot.venue;
                reschedModal.hidden = true;
                refreshAll();
                openPanel(item.id);
                showToast('Booking moved to the new slot.');
            });

            [document.getElementById('rClose'), document.getElementById('rCancel')].forEach((b) => {
                b?.addEventListener('click', () => { if (reschedModal) reschedModal.hidden = true; });
            });

            refreshAll();
        })();
    </script>
</body>

</html>