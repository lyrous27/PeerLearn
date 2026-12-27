<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PeerLearn | My Payment</title>
    <link
        href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@600;700;800&display=swap"
        rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/student.css">
    <style>
        body.student-dashboard .wrap {
            width: calc(100% - 220px);
            overflow-x: clip;
        }

        body.student-dashboard main {
            max-width: 100%;
        }

        .pay-pending {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            flex-wrap: wrap;
            border-left: 4px solid #f59e0b !important;
            border-top-left-radius: 12px;
            border-bottom-left-radius: 12px;
        }

        .pay-pending>div:first-child {
            flex: 1 1 340px;
            min-width: 0;
        }

        .pay-pending-meta {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
            margin-bottom: 6px;
        }

        .pay-pending-right {
            display: flex;
            align-items: center;
            gap: 14px;
            flex-shrink: 0;
        }

        .pay-toolbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
            margin-bottom: 12px;
        }

        .pay-filters {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
            max-width: 100%;
        }

        .pay-search {
            width: 220px;
            max-width: 100%;
            margin-top: 0;
        }

        .pay-pill.on {
            background: #1668dc;
            color: #fff;
            border-color: #1668dc;
        }

        .pay-backdrop {
            position: fixed;
            inset: 0;
            background: rgba(20, 41, 75, 0.55);
            display: none;
            align-items: center;
            justify-content: center;
            padding: 16px;
            z-index: 999;
        }

        .pay-backdrop.open {
            display: flex;
        }

        /* payment box */
        .pay-modal {
            width: 100%;
            max-width: 600px;
            background: #fff;
            border: 1px solid #e1e7f0;
            border-radius: 12px;
            box-shadow: 0 20px 50px rgba(20, 41, 75, 0.22);
            overflow: hidden;
        }

        .pay-modal-h {
            padding: 16px 20px;
            border-bottom: 1px solid #e1e7f0;
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 12px;
        }

        /* payment method input box */
        #mMethod {
            width: 100%;
            min-height: 48px;
            padding: 12px 14px;
            font-size: 15px;
            margin-top: 6px;
            border-radius: 10px;
        }

        .pay-x {
            border: 0;
            background: #f1f5f9;
            font-size: 26px;
            font-weight: 700;
            color: #334155;
            line-height: 1;
            width: 36px;
            height: 36px;
            border-radius: 8px;
            display: grid;
            place-items: center;
            flex-shrink: 0;
            cursor: pointer;
        }

        .pay-x:hover {
            background: #e2e8f0;
            color: #0f172a;
        }

        .pay-modal-b {
            padding: 18px 20px;
            display: grid;
            gap: 12px;
        }

        .pay-box {
            background: #f5f8fd;
            border: 1px solid #e1e7f0;
            border-radius: 8px;
            padding: 12px 14px;
            display: grid;
            gap: 6px;
        }

        .pay-box>div {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
        }

        .pay-box span {
            color: #6b7a90;
        }

        .pay-step-row {
            background: #fffbeb;
            border: 1px solid #fde68a;
            border-radius: 8px;
            padding: 12px 14px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
        }

        .pay-step-row.done {
            background: #f0fdf4;
            border-color: #bbf7d0;
        }

        .pay-drop-locked {
            opacity: 0.55;
            cursor: not-allowed !important;
        }

        .pay-picked {
            color: #0b63d6;
            font-weight: 700;
            font-size: 12px;
            margin-top: 4px;
            display: block;
        }

        .pay-modal-f {
            padding: 12px 20px;
            border-top: 1px solid #e1e7f0;
            display: flex;
            justify-content: flex-end;
            gap: 8px;
        }

        @media (max-width: 700px) {
            body.student-dashboard .wrap {
                width: 100%;
            }
        }

        .pay-footer {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
            margin-top: 14px;
            padding-top: 14px;
            border-top: 1px solid #e6ecf5;
            font-size: 13px;
            color: #334155;
        }

        .pay-pagination {
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .pay-page-btn {
            min-width: 34px;
            height: 34px;
            padding: 0 10px;
            border: 1px solid #dbe3ef;
            background: #fff;
            color: #64748b;
            border-radius: 8px;
            font-weight: 600;
            cursor: pointer;
        }

        .pay-page-btn.active {
            background: #1668dc;
            border-color: #1668dc;
            color: #fff;
        }

        .pay-page-btn:disabled {
            opacity: 0.45;
            cursor: not-allowed;
        }

        .pay-toast {
            position: fixed;
            top: 20px;
            right: 24px;
            left: 244px;
            background: #fff;
            border: 1px solid #e1e7f0;
            border-left: 4px solid #16a34a;
            border-radius: 10px;
            padding: 14px 18px;
            box-shadow: 0 12px 30px rgba(20, 41, 75, 0.14);
            font-size: 14px;
            color: #0f172a;
            display: none;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            z-index: 10000;
        }

        .pay-toast.show {
            display: flex;
        }

        @media (max-width: 700px) {
            .pay-toast {
                left: 16px;
                right: 16px;
            }
        }

        .pay-pending-left {
            display: flex;
            align-items: center;
            gap: 14px;
            flex: 1 1 340px;
            min-width: 0;
        }

        .pay-pending-icon {
            width: 48px;
            height: 48px;
            border-radius: 12px;
            background: #eef4ff;
            color: #1668dc;
            display: grid;
            place-items: center;
            flex-shrink: 0;
        }

        .pay-section-title {
            margin: 18px 0 10px;
            font-size: 16px;
            font-weight: 700;
            color: #0f172a;
            line-height: 1.3;
        }

        .pay-pending {
            margin-top: 0 !important;
            border-left: 4px solid #f59e0b !important;
            border-radius: 12px;
            overflow: hidden;
        }
    </style>
</head>

<body class="student-dashboard">
    <aside class="side">
        <div class="brand"><img src="../assets/images/logo.jpeg" alt="PeerLearn"></div>
        <small>STUDENT NAVIGATION</small>
        <nav>
            <a href="dashboard.php"><i>▦</i>Student Dashboard</a>
            <a href="tutor-profile.php"><i>♙</i>Tutor Profile</a>
            <a href="schedule.php"><i>◷</i>Available Schedule</a>
            <a href="bookings.php"><i>▤</i>My Bookings</a>
            <a href="payment.php" class="active"><i>▯</i>My Payment</a>
            <a href="attendance.php"><i>▯</i>Attendance &amp; Learning Materials</a>
            <a href="feedback.php"><i>✎</i>Feedback</a>
            <a href="profile.php"><i>☺</i>My Profile</a>
        </nav>
        <div class="help-box"><span class="dash-help-icon">▤</span>
            <div><b>Need help?</b><br><small>Visit student support</small></div>
        </div>
        <a class="logout" href="../logout.php">⇥ &nbsp; Log out</a>
    </aside>

    <div class="wrap">
        <header class="top">
            <button type="button" class="menu" aria-label="Toggle navigation" aria-expanded="false">☰</button>
            <div class="me">
                <span class="av">AD</span>
                <div><b>Ahmad Daniel</b><br><small>Student · CB21045</small></div>
            </div>
        </header>

        <main>
            <div class="title dash-intro">
                <div>
                    <small class="eyebrow">STUDENT PORTAL / PAYMENT</small>
                    <h1>My Payment</h1>
                    <p>View your tutoring fee summary, pending payments, and payment history.</p>
                </div>
            </div>

            <div class="grid c2 dash-stats">
                <div class="card stat">
                    <i class="green" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                            stroke-linecap="round" stroke-linejoin="round" width="18" height="18">
                            <circle cx="12" cy="12" r="9" />
                            <polyline points="8.5 12.2 10.8 14.5 15.5 9.5" />
                        </svg>
                    </i>
                    <div>
                        <small>Total Paid</small>
                        <strong id="kpiTotalPaid">RM 108.00</strong>
                        <small id="kpiPaidCount">4 paid payments</small>
                    </div>
                </div>
                <div class="card stat">
                    <i class="amber" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                            stroke-linecap="round" stroke-linejoin="round" width="18" height="18">
                            <circle cx="12" cy="12" r="9" />
                            <polyline points="12 7 12 12 15.5 14" />
                        </svg>
                    </i>
                    <div>
                        <small>Pending Payment</small>
                        <strong id="kpiPendingAmt">RM 27.00</strong>
                        <small id="kpiPendingCount">1 awaiting payment</small>
                    </div>
                </div>
            </div>

            <h2 class="pay-section-title">Pending Payment</h2>
            <section class="card pay-pending" id="pendingPaymentBanner">
                <div class="pay-pending-left">
                    <div class="pay-pending-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"
                            stroke-linecap="round" stroke-linejoin="round" width="22" height="22">
                            <rect x="3" y="6" width="18" height="12" rx="2" />
                            <circle cx="12" cy="12" r="2.3" />
                            <path d="M6 9h.01M18 15h.01" />
                        </svg>
                    </div>
                    <div>
                        <div class="pay-pending-meta">
                            <span class="tag amber">● Awaiting payment</span>
                            <small class="eyebrow">BK-1048</small>
                        </div>
                        <h2>BUM1113 · Elementary Mathematics</h2>
                        <p>◷ &nbsp; 28 Oct 2026 · 14:00 – 15:30 &nbsp;&nbsp; ♙ &nbsp; Tutor: Muhammad Faris Bin
                            Hasbullah
                        </p>
                    </div>
                </div>
                <div class="pay-pending-right">
                    <div>
                        <small>Amount due</small>
                        <strong>RM 27.00</strong>
                    </div>
                    <button type="button" class="btn open-pay-modal" data-pay-id="PAY-2026-015" data-booking="BK-1048"
                        data-subject="BUM1113 · Elementary Mathematics" data-tutor="Muhammad Faris Bin Hasbullah"
                        data-amount="RM 27.00">Pay Now &nbsp; ›</button>
                </div>
            </section>

            <section class="card">
                <div class="pay-toolbar">
                    <div>
                        <h2>Payment History</h2>
                        <small id="paymentCountText">5 of 5 payment records</small>
                    </div>
                    <div class="pay-filters">
                        <input type="search" id="paySearch" class="pay-search"
                            placeholder="Search ID, ref, or subject...">
                        <button type="button" class="btn pill pay-pill on" data-filter="all">All</button>
                        <button type="button" class="btn pill pay-pill" data-filter="paid">Paid</button>
                        <button type="button" class="btn pill pay-pill" data-filter="pending">Pending</button>
                    </div>
                </div>

                <div class="scroll">
                    <table>
                        <thead>
                            <tr>
                                <th>Payment ID</th>
                                <th>Booking Ref</th>
                                <th>Subject</th>
                                <th>Session Date</th>
                                <th>Amount</th>
                                <th>Method</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody id="paymentTableBody">
                            <tr data-status="pending" data-pay-id="PAY-2026-015">
                                <td><b>PAY-2026-015</b></td>
                                <td>BK-1048</td>
                                <td>BUM1113 Elementary Mathematics</td>
                                <td>28 Oct 2026</td>
                                <td>RM 27.00</td>
                                <td class="col-method">—</td>
                                <td class="col-status"><span class="tag amber">● Pending</span></td>
                                <td class="col-action">
                                    <button type="button" class="btn ghost open-pay-modal" data-pay-id="PAY-2026-015"
                                        data-booking="BK-1048" data-subject="BUM1113 · Elementary Mathematics"
                                        data-tutor="Muhammad Faris Bin Hasbullah" data-amount="RM 27.00">View</button>
                                </td>
                            </tr>
                            <tr data-status="paid" data-pay-id="PAY-2026-014">
                                <td><b>PAY-2026-014</b></td>
                                <td>BK-1042</td>
                                <td>BUM1223 Basic Mathematics</td>
                                <td>21 Oct 2026</td>
                                <td>RM 27.00</td>
                                <td>FPX Online</td>
                                <td><span class="tag green">● Paid</span></td>
                                <td><button type="button" class="btn ghost open-receipt-modal"
                                        data-pay-id="PAY-2026-014" data-booking="BK-1042" data-method="FPX Online"
                                        data-amount="RM 27.00">Receipt</button></td>
                            </tr>
                            <tr data-status="paid" data-pay-id="PAY-2026-011">
                                <td><b>PAY-2026-011</b></td>
                                <td>BK-1035</td>
                                <td>BSP1123 Physics</td>
                                <td>14 Oct 2026</td>
                                <td>RM 27.00</td>
                                <td>DuitNow QR</td>
                                <td><span class="tag green">● Paid</span></td>
                                <td><button type="button" class="btn ghost open-receipt-modal"
                                        data-pay-id="PAY-2026-011" data-booking="BK-1035" data-method="DuitNow QR"
                                        data-amount="RM 27.00">Receipt</button></td>
                            </tr>
                            <tr data-status="paid" data-pay-id="PAY-2026-008">
                                <td><b>PAY-2026-008</b></td>
                                <td>BK-1029</td>
                                <td>BUM1113 Elementary Mathematics</td>
                                <td>07 Oct 2026</td>
                                <td>RM 27.00</td>
                                <td>FPX Online</td>
                                <td><span class="tag green">● Paid</span></td>
                                <td><button type="button" class="btn ghost open-receipt-modal"
                                        data-pay-id="PAY-2026-008" data-booking="BK-1029" data-method="FPX Online"
                                        data-amount="RM 27.00">Receipt</button></td>
                            </tr>
                            <tr data-status="paid" data-pay-id="PAY-2026-004">
                                <td><b>PAY-2026-004</b></td>
                                <td>BK-1018</td>
                                <td>BSP1123 Physics</td>
                                <td>30 Sep 2026</td>
                                <td>RM 27.00</td>
                                <td>FPX Online</td>
                                <td><span class="tag green">● Paid</span></td>
                                <td><button type="button" class="btn ghost open-receipt-modal"
                                        data-pay-id="PAY-2026-004" data-booking="BK-1018" data-method="FPX Online"
                                        data-amount="RM 27.00">Receipt</button></td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="pay-footer">
                    <span id="payShowingText">Showing 5 of 5 records</span>
                    <div class="pay-pagination" id="payPagination">
                        <button type="button" class="pay-page-btn" id="prevPageBtn"
                            aria-label="Previous page">&lsaquo;</button>
                        <button type="button" class="pay-page-btn active" data-page="1">1</button>
                        <button type="button" class="pay-page-btn" id="nextPageBtn"
                            aria-label="Next page">&rsaquo;</button>
                    </div>
                </div>
            </section>

            <footer>© 2026 PeerLearn | UMPSA. All Rights Reserved.</footer>
        </main>
    </div>

    <!-- Modal Upload Receipt -->
    <div id="payModal" class="pay-backdrop" aria-hidden="true">
        <div class="pay-modal" role="dialog" aria-modal="true" aria-labelledby="payModalTitle">
            <div class="pay-modal-h">
                <div>
                    <small class="eyebrow" id="payModalMeta">PAY-2026-015 · BK-1048</small>
                    <h2 id="payModalTitle">Submit Payment Receipt</h2>
                </div>
                <button type="button" class="pay-x" id="closePayModal" aria-label="Close">&times;</button>
            </div>
            <form id="payProofForm" class="pay-modal-b" onsubmit="return false;">
                <div class="pay-box">
                    <div><span>Subject</span><strong id="mSubject">—</strong></div>
                    <div><span>Assigned Tutor</span><strong id="mTutor">—</strong></div>
                    <div><span>Amount Due</span><strong id="mAmount">—</strong></div>
                </div>
                <label>Payment Method
                    <select id="mMethod" required>
                        <option value="FPX Online">FPX Online</option>
                        <option value="DuitNow QR">DuitNow QR</option>
                        <option value="Bank Transfer">Bank Transfer</option>
                    </select>
                </label>
                <div class="pay-step-row" id="downloadStepBox">
                    <div>
                        <b>Step 1: Download Payment Receipt / Slip</b><br>
                        <small id="downloadHint">Download the receipt first to unlock upload.</small>
                    </div>
                    <button type="button" class="btn ghost" id="downloadReceiptBtn">Download Receipt</button>
                </div>
                <label class="drop pay-drop-locked" id="uploadDropLabel" for="mReceiptFile">
                    <b>Step 2: Upload Receipt File</b><br>
                    <small>PDF, JPG, or PNG (max 5 MB)</small>
                    <span class="pay-picked" id="mReceiptFileName">Locked — download receipt first</span>
                    <input type="file" id="mReceiptFile" accept=".pdf,.jpg,.jpeg,.png" hidden required disabled>
                </label>
                <small>Receipt will be sent to your tutor for verification</small>
                <div class="pay-modal-f">
                    <button type="button" class="btn ghost" id="cancelPayModal">Cancel</button>
                    <button type="submit" class="btn" id="sendReceiptBtn" disabled>Pay &amp; Send Receipt</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Receipt Preview -->
    <div id="receiptModal" class="pay-backdrop" aria-hidden="true">
        <div class="pay-modal" role="dialog" aria-modal="true" aria-labelledby="receiptModalTitle">
            <div class="pay-modal-h">
                <div>
                    <small class="eyebrow" id="rMeta">PAY-2026-014 · BK-1042</small>
                    <h2 id="receiptModalTitle">Payment Receipt</h2>
                </div>
                <button type="button" class="pay-x" id="closeReceiptModal" aria-label="Close">&times;</button>
            </div>
            <div class="pay-modal-b">
                <div class="pay-box">
                    <div><span>Payment Method</span><strong id="rMethod">—</strong></div>
                    <div><span>Amount Paid</span><strong id="rAmount">—</strong></div>
                    <div><span>Status</span><strong>Verified / Paid</strong></div>
                </div>
                <small>Preview resit statik untuk fasa HTML sebelum sambung ke backend.</small>
                <div class="pay-modal-f">
                    <button type="button" class="btn" id="doneReceiptModal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <div id="payToast" class="pay-toast" role="status" aria-live="polite">
        <span id="payToastMsg">Payment successfully.</span>
        <button type="button" class="pay-x" id="closePayToast" aria-label="Dismiss"
            style="width:28px;height:28px;font-size:18px;">&times;</button>
    </div>

    <script>
        const menuButton = document.querySelector('.menu');
        const sidebar = document.querySelector('.side');
        menuButton?.addEventListener('click', () => {
            const open = sidebar.classList.toggle('open');
            menuButton.setAttribute('aria-expanded', String(open));
        });

        const payModal = document.getElementById('payModal');
        const receiptModal = document.getElementById('receiptModal');
        const payForm = document.getElementById('payProofForm');
        const fileInput = document.getElementById('mReceiptFile');
        const fileNameEl = document.getElementById('mReceiptFileName');
        const downloadBtn = document.getElementById('downloadReceiptBtn');
        const downloadStepBox = document.getElementById('downloadStepBox');
        const downloadHint = document.getElementById('downloadHint');
        const uploadDropLabel = document.getElementById('uploadDropLabel');
        const sendReceiptBtn = document.getElementById('sendReceiptBtn');
        const payToast = document.getElementById('payToast');
        const payToastMsg = document.getElementById('payToastMsg');

        let activePayId = '', activeBooking = '', activeAmount = '', activeSubject = '', activeTutor = '';
        let receiptDownloaded = false;
        let toastTimer = null;

        function showToast(message = 'Payment successfully.') {
            if (!payToast || !payToastMsg) return;
            payToastMsg.textContent = message;
            payToast.classList.add('show');
            clearTimeout(toastTimer);
            toastTimer = setTimeout(() => payToast.classList.remove('show'), 4000);
        }

        document.getElementById('closePayToast')?.addEventListener('click', () => {
            payToast?.classList.remove('show');
        });

        function setUploadUnlocked(unlocked) {
            receiptDownloaded = unlocked;
            if (fileInput) fileInput.disabled = !unlocked;
            if (sendReceiptBtn) sendReceiptBtn.disabled = !unlocked;
            if (uploadDropLabel) {
                uploadDropLabel.classList.toggle('pay-drop-locked', !unlocked);
                uploadDropLabel.style.cursor = unlocked ? 'pointer' : 'not-allowed';
            }
            if (downloadStepBox) downloadStepBox.classList.toggle('done', unlocked);
            if (downloadHint) {
                downloadHint.textContent = unlocked
                    ? 'Receipt downloaded. You can now upload your receipt file.'
                    : 'Download the receipt first to unlock upload.';
            }
            if (fileNameEl && !unlocked) {
                fileNameEl.textContent = 'Locked — download receipt first';
            }
        }

        function openModal(modal) {
            if (!modal) return;
            modal.classList.add('open');
            modal.setAttribute('aria-hidden', 'false');
        }

        function closeModals() {
            [payModal, receiptModal].forEach((m) => {
                if (!m) return;
                m.classList.remove('open');
                m.setAttribute('aria-hidden', 'true');
            });
        }

        document.addEventListener('click', (e) => {
            const openPay = e.target.closest('.open-pay-modal');
            if (openPay) {
                e.preventDefault();
                activePayId = openPay.dataset.payId || '';
                activeBooking = openPay.dataset.booking || '';
                activeAmount = openPay.dataset.amount || '';
                activeSubject = openPay.dataset.subject || '—';
                activeTutor = openPay.dataset.tutor || '—';

                document.getElementById('payModalMeta').textContent = `${activePayId} · ${activeBooking}`;
                document.getElementById('mSubject').textContent = activeSubject;
                document.getElementById('mTutor').textContent = activeTutor;
                document.getElementById('mAmount').textContent = activeAmount || '—';

                if (fileInput) fileInput.value = '';
                setUploadUnlocked(false);
                openModal(payModal);
                return;
            }

            const openRcpt = e.target.closest('.open-receipt-modal');
            if (openRcpt) {
                e.preventDefault();
                document.getElementById('rMeta').textContent = `${openRcpt.dataset.payId || ''} · ${openRcpt.dataset.booking || ''}`;
                document.getElementById('rMethod').textContent = openRcpt.dataset.method || '—';
                document.getElementById('rAmount').textContent = openRcpt.dataset.amount || '—';
                openModal(receiptModal);
            }
        });

        downloadBtn?.addEventListener('click', () => {
            const method = document.getElementById('mMethod')?.value || 'FPX Online';
            const content = [
                'PeerLearn | UMPSA - Payment Slip',
                `Payment ID : ${activePayId}`,
                `Booking Ref: ${activeBooking}`,
                `Subject    : ${activeSubject}`,
                `Tutor      : ${activeTutor}`,
                `Amount Due : ${activeAmount}`,
                `Method     : ${method}`
            ].join('\n');

            const blob = new Blob([content], { type: 'text/plain;charset=utf-8' });
            const url = URL.createObjectURL(blob);
            const link = document.createElement('a');
            link.href = url;
            link.download = `Receipt-${activePayId || 'payment'}.txt`;
            document.body.appendChild(link);
            link.click();
            link.remove();
            URL.revokeObjectURL(url);

            setUploadUnlocked(true);
            if (fileNameEl) fileNameEl.textContent = 'No file selected';
        });

        document.getElementById('closePayModal')?.addEventListener('click', closeModals);
        document.getElementById('cancelPayModal')?.addEventListener('click', closeModals);
        document.getElementById('closeReceiptModal')?.addEventListener('click', closeModals);
        document.getElementById('doneReceiptModal')?.addEventListener('click', closeModals);

        payModal?.addEventListener('click', (e) => { if (e.target === payModal) closeModals(); });
        receiptModal?.addEventListener('click', (e) => { if (e.target === receiptModal) closeModals(); });

        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') {
                closeModals();
                sidebar?.classList.remove('open');
            }
        });

        fileInput?.addEventListener('change', () => {
            fileNameEl.textContent = fileInput.files?.[0]?.name || 'No file selected';
        });

        payForm?.addEventListener('submit', (e) => {
            e.preventDefault();
            if (!receiptDownloaded) {
                showToast('Please download the receipt first before uploading.');
                return;
            }
            if (!fileInput?.files?.length) {
                showToast('Please select a receipt file to upload.');
                return;
            }

            const method = document.getElementById('mMethod').value;
            const row = document.querySelector(`#paymentTableBody tr[data-pay-id="${activePayId}"]`);
            if (row) {
                row.dataset.status = 'paid';
                row.querySelector('.col-method').textContent = method;
                row.querySelector('.col-status').innerHTML = '<span class="tag green">● Pending Verify</span>';
                row.querySelector('.col-action').innerHTML = `<button type="button" class="btn ghost open-receipt-modal" data-pay-id="${activePayId}" data-booking="${activeBooking}" data-method="${method}" data-amount="${activeAmount}">Receipt</button>`;
            }

            const banner = document.getElementById('pendingPaymentBanner');
            if (banner) banner.style.display = 'none';
            document.getElementById('kpiPendingAmt').textContent = 'RM 0.00';
            document.getElementById('kpiPendingCount').textContent = '0 awaiting payment';
            document.getElementById('kpiTotalPaid').textContent = 'RM 135.00';
            document.getElementById('kpiPaidCount').textContent = '5 paid payments';

            closeModals();
            applyFilters();
            showToast('Payment successfully.');
        });

        let currentFilter = 'all';
        let currentPage = 1;
        const pageSize = 5;
        const searchInput = document.getElementById('paySearch');
        const pills = document.querySelectorAll('.pay-pill');
        const showingText = document.getElementById('payShowingText');
        const paginationEl = document.getElementById('payPagination');

        function renderPagination(totalPages) {
            if (!paginationEl) return;
            const prevDisabled = currentPage <= 1 ? 'disabled' : '';
            const nextDisabled = currentPage >= totalPages ? 'disabled' : '';
            let buttons = `<button type="button" class="pay-page-btn" id="prevPageBtn" aria-label="Previous page" ${prevDisabled}>&lsaquo;</button>`;
            for (let p = 1; p <= totalPages; p++) {
                const active = p === currentPage ? 'active' : '';
                buttons += `<button type="button" class="pay-page-btn ${active}" data-page="${p}">${p}</button>`;
            }
            buttons += `<button type="button" class="pay-page-btn" id="nextPageBtn" aria-label="Next page" ${nextDisabled}>&rsaquo;</button>`;
            paginationEl.innerHTML = buttons;
        }

        function applyFilters() {
            const q = (searchInput?.value || '').trim().toLowerCase();
            const rows = Array.from(document.querySelectorAll('#paymentTableBody tr'));
            const matched = rows.filter((row) => {
                const matchStatus = currentFilter === 'all' || row.dataset.status === currentFilter;
                const matchQuery = !q || row.textContent.toLowerCase().includes(q);
                return matchStatus && matchQuery;
            });

            const total = matched.length;
            const totalPages = Math.max(1, Math.ceil(total / pageSize));
            if (currentPage > totalPages) currentPage = totalPages;

            const start = (currentPage - 1) * pageSize;
            const end = start + pageSize;

            rows.forEach((row) => { row.style.display = 'none'; });
            matched.slice(start, end).forEach((row) => { row.style.display = ''; });

            const countEl = document.getElementById('paymentCountText');
            if (countEl) countEl.textContent = `${total} of ${rows.length} payment records`;

            if (showingText) {
                const shownStart = total === 0 ? 0 : start + 1;
                const shownEnd = Math.min(end, total);
                showingText.textContent = total === 0
                    ? 'Showing 0 of 0 records'
                    : `Showing ${shownStart}–${shownEnd} of ${total} records`;
            }

            renderPagination(totalPages);
        }

        paginationEl?.addEventListener('click', (e) => {
            const btn = e.target.closest('.pay-page-btn');
            if (!btn || btn.disabled) return;
            if (btn.id === 'prevPageBtn') currentPage--;
            else if (btn.id === 'nextPageBtn') currentPage++;
            else if (btn.dataset.page) currentPage = Number(btn.dataset.page);
            applyFilters();
        });

        pills.forEach((pill) => {
            pill.addEventListener('click', () => {
                pills.forEach((p) => p.classList.remove('on'));
                pill.classList.add('on');
                currentFilter = pill.dataset.filter;
                currentPage = 1;
                applyFilters();
            });
        });

        searchInput?.addEventListener('input', () => {
            currentPage = 1;
            applyFilters();
        });

        applyFilters();
    </script>
</body>

</html>