<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/slot_functions.php';
peerlearn_session_start();

$tutorId = (int) current_user_id();
if ($tutorId <= 0) {
    header('Location: ../login.php');
    exit;
}

$tutorName   = 'Tutor';
$tutorMatric = (string)$tutorId;
$avatarUrl   = null;

$profileCols = $conn->query("SHOW COLUMNS FROM user_profiles");
$availableCols = [];
if ($profileCols) {
    while ($col = $profileCols->fetch_assoc()) {
        $availableCols[] = $col['Field'];
    }
    $profileCols->close();
}

$selectCols = ['full_name'];
foreach (['avatar_url', 'profile_photo', 'photo', 'avatar', 'matric_no'] as $colName) {
    if (in_array($colName, $availableCols, true)) {
        $selectCols[] = $colName;
    }
}

$nameStmt = $conn->prepare('SELECT ' . implode(', ', $selectCols) . ' FROM user_profiles WHERE user_id = ? LIMIT 1');
if ($nameStmt) {
    $nameStmt->bind_param('i', $tutorId);
    $nameStmt->execute();
    $nameRes = $nameStmt->get_result();
    if ($nameRow = $nameRes->fetch_assoc()) {
        $tutorName = trim((string)($nameRow['full_name'] ?? 'Tutor')) ?: 'Tutor';
        if (!empty($nameRow['matric_no'])) {
            $tutorMatric = trim((string)$nameRow['matric_no']);
        }
        foreach (['avatar_url', 'profile_photo', 'photo', 'avatar'] as $photoCol) {
            if (!empty($nameRow[$photoCol])) {
                $avatarUrl = trim((string)$nameRow[$photoCol]);
                break;
            }
        }
    }
    $nameStmt->close();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['ajax_action'] ?? '') !== '') {
    header('Content-Type: application/json; charset=utf-8');

    $bookingId = (int) ($_POST['booking_id'] ?? 0);
    $action    = strtolower(trim((string) ($_POST['ajax_action'] ?? '')));

    if ($bookingId <= 0 || !in_array($action, ['confirm', 'reject', 'approve_cancel', 'reject_cancel'], true)) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Invalid booking or action']);
        exit;
    }

    $newStatus = $action === 'confirm' ? 'CONFIRMED' : 'CANCELLED';
    if ($action === 'approve_cancel') {
        $newStatus = 'CANCELLED';
    } elseif ($action === 'reject_cancel') {
        $newStatus = 'CONFIRMED';
    } else {
        $newStatus = $action === 'confirm' ? 'CONFIRMED' : 'CANCELLED';
    }

    $conn->begin_transaction();
    try {
        $stmt = $conn->prepare('UPDATE booking_attendance SET booking_status = ? WHERE booking_id = ?');
        if (!$stmt) {
            throw new RuntimeException('DB prepare failed');
        }
        $stmt->bind_param('si', $newStatus, $bookingId);
        if (!$stmt->execute()) {
            throw new RuntimeException('Booking update failed');
        }
        $stmt->close();

        if ($action === 'reject' || $action === 'approve_cancel') {
            $slotSql = '
                UPDATE subject_timeslots s
                INNER JOIN booking_attendance b ON b.slot_id = s.slot_id
                SET s.status = "Available", s.material_file = NULL
                WHERE b.booking_id = ?
            ';
            $slotStmt = $conn->prepare($slotSql);
            if ($slotStmt) {
                $slotStmt->bind_param('i', $bookingId);
                $slotStmt->execute();
                $slotStmt->close();
            }
        }

        $conn->commit();
        echo json_encode(['ok' => true, 'status' => $newStatus]);
    } catch (Throwable $e) {
        $conn->rollback();
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

$subjectOptions = [];
if (isset($conn) && $conn instanceof mysqli) {
    $subjRes = $conn->query("
        SELECT subject_code, subject_name
        FROM `subject`
        ORDER BY subject_code ASC
    ");
    if ($subjRes) {
        while ($sub = $subjRes->fetch_assoc()) {
            $code = trim((string)($sub['subject_code'] ?? ''));
            $name = trim((string)($sub['subject_name'] ?? ''));
            if ($code === '' && $name === '') {
                continue;
            }
            $label = ($code !== '' && $name !== '')
                ? ($code . ' · ' . $name)
                : ($code !== '' ? $code : $name);
            $val = $code !== '' ? $code : $label;
            $subjectOptions[] = ['value' => $val, 'label' => $label];
        }
        $subjRes->close();
    }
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
    <link rel="stylesheet" href="../assets/css/tutor-profile.css?v=<?= filemtime(__DIR__ . '/../assets/css/tutor-profile.css') ?>">
    <style>
        .stu-cell {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .stu-box {
            width: 38px;
            height: 38px;
            border-radius: 10px;
            background: #e6eefb;
            color: #1d4ed8;
            font-size: 13px;
            font-weight: 700;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }

        .stu-info {
            display: flex;
            flex-direction: column;
            line-height: 1.3;
        }

        .stu-info b {
            font-size: 14px;
            font-weight: 700;
            color: #1e293b;
        }

        .stu-info small {
            font-size: 12px;
            color: #64748b;
            margin-top: 2px;
        }

        #bkPanel .pstudent {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        #bkPanel .pav.big {
            width: 44px;
            height: 44px;
            border-radius: 12px;
            background: #e6eefb;
            color: #1d4ed8;
            font-size: 14px;
            font-weight: 700;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }

        #bkPanel .kv {
            list-style: none;
            padding: 0;
            margin: 12px 0;
        }

        #bkPanel .kv li {
            display: flex;
            justify-content: space-between;
            align-items: baseline;
            gap: 16px;
            padding: 8px 0;
            border-bottom: 1px solid #eef2f7;
        }

        #bkPanel .kv li span {
            color: #64748b;
            font-size: 13px;
        }

        #bkPanel .kv li b {
            color: #1e293b;
            font-size: 13px;
            font-weight: 600;
            text-align: right;
        }

        #bkPanel .total {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 12px 0;
            border-top: 1px solid #e2e8f0;
            border-bottom: 1px solid #e2e8f0;
            margin: 10px 0 14px;
        }

        #bkPanel .card-h {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 12px;
        }

        #bkPanel #pClose {
            background: transparent !important;
            border: none !important;
            box-shadow: none !important;
            padding: 4px 8px !important;
            margin: 0 !important;
            width: auto !important;
            height: auto !important;
            min-width: 0 !important;
            transform: none !important;
            color: #64748b;
            font-size: 22px;
            line-height: 1;
            cursor: pointer;
            border-radius: 8px;
        }

        #bkPanel #pClose:hover {
            background: #f1f5f9 !important;
            color: #0f172a;
        }

        #bkPager {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            margin-top: 14px;
            width: 100%;
        }

        #bkPager .page-btns,
        #bookingsPaginationButtons,
        #bookingsPageNumbers {
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }

        #bkPager .page-btn {
            min-width: 34px;
            height: 34px;
            padding: 0 10px;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            background: #ffffff;
            color: #0f172a;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
        }

        #bkPager .page-btn.active {
            background: #1d4ed8;
            border-color: #1d4ed8;
            color: #ffffff;
        }

        #bkPager .page-btn:disabled {
            opacity: 0.45;
            cursor: not-allowed;
        }

        #bkPager .page-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }

        #bkPager .page-arrow svg {
            display: block;
        }

        #bkPager .page-arrow {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            color: #0f172a;
            opacity: 1;
        }

        .stat-icon {
            width: 34px;
            height: 34px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border-radius: 10px;
            flex-shrink: 0;
        }

        .stat-icon svg {
            width: 19px;
            height: 19px;
        }

        .stat-icon.blue {
            background: #eaf2ff;
            color: #3974d6;
        }

        .stat-icon.amber {
            background: #fff5dc;
            color: #d9a52e;
        }

        .stat-icon.green {
            background: #e5f7ef;
            color: #39a77a;
        }

        /* Completed status pill (matches attendance.php) */
        .pill-done,
        .status-pill.is-completed,
        .bk-status--completed,
        #bkPanelStatus.pill-done {
            background: #dcfce7;
            color: #166534;
            border: 1px solid #bbf7d0;
        }

        /* Split layout when inspection panel is open */
        #bkSplit.is-open {
            display: grid;
            grid-template-columns: minmax(0, 1.35fr) minmax(320px, 420px);
            gap: 18px;
            align-items: start;
        }

        @media (max-width: 1024px) {
            #bkSplit.is-open {
                grid-template-columns: 1fr;
            }
        }

        #bkSplit>section.card {
            min-width: 0;
        }

        #bkSplit .scroll {
            width: 100%;
            max-width: 100%;
            overflow-x: scroll;
            overflow-y: hidden;
            -webkit-overflow-scrolling: touch;
        }

        #bkSplit #bkTable {
            min-width: 1120px;
            width: 100%;
            border-collapse: collapse;
        }

        #bkSplit .scroll {
            width: 100%;
            max-width: 100%;
            overflow-x: auto;
            overflow-y: hidden;
            -webkit-overflow-scrolling: touch;
        }

        #bkSplit #bkTable {
            min-width: 920px;
            width: 100%;
            border-collapse: collapse;
        }

        .page-btn,
        .page-btn.page-arrow {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 34px;
            height: 34px;
            border-radius: 8px;
            border: 1px solid #cbd5e1;
            background: #fff;
            color: #334155;
        }
    </style>
</head>

<body>
    <aside class="side">
        <div class="brand">
            <img src="../assets/images/logo.jpeg" alt="PeerLearn">
        </div>

        <small>TUTOR NAVIGATION</small>

        <nav>
            <a href="dashboard.php"><i>▦</i>Dashboard</a>
            <a href="profile.php"><i>☺</i>Manage Tutor Profile</a>
            <a href="schedule.php"><i>◷</i>Manage Schedule</a>
            <a href="bookings.php" class="active"><i>▤</i>Manage Bookings</a>
            <a href="attendance.php"><i>✓</i>Attendance Management</a>
            <a href="materials.php"><i>📄</i>Learning Materials</a>
        </nav>

        <div class="help-box">
            <b>Need help?</b><br>
            Visit tutor support
        </div>

        <a class="logout" href="../logout.php">⇥ Log out</a>
    </aside>

    <div class="wrap">
        <header class="top">
            <button class="menu" type="button" aria-label="Menu">☰</button>
            <div class="top-right-tools" style="display:flex; align-items:center;">
                <button type="button" class="notif-bell" id="notifBell" aria-label="Notifications">
                    🔔
                    <span class="notif-count">3</span>
                </button>

                <?php
                require_once __DIR__ . '/../includes/avatar_helper.php';
                $avatarUrl = peerlearn_get_avatar_url($tutorId, '../uploads/avatars/');
                ?>

                <div class="me">
                    <?php if ($avatarUrl !== null): ?>
                        <img class="av" src="<?= htmlspecialchars($avatarUrl) ?>" alt="<?= htmlspecialchars($tutorName) ?>"
                            style="object-fit:cover;">
                    <?php else: ?>
                        <span class="av">
                            <?= htmlspecialchars($initials) ?>
                        </span>
                    <?php endif; ?>
                    <div>
                        <b>
                            <?= htmlspecialchars($tutorName) ?>
                        </b><br>
                        <small>
                            <?php
                            $rawId = trim((string)($tutorMatric ?? ''));
                            $cleanId = preg_replace('/^ID\s*#?\s*/i', '', $rawId);
                            $idText = $cleanId !== '' ? 'ID # ' . $cleanId : 'ID # 2';
                            ?>
                            <?= htmlspecialchars($idText, ENT_QUOTES, 'UTF-8') ?> • Peer Tutor Active
                        </small>
                    </div>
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
                <?php
                $rawName = $tutorName;
                $nameParts = preg_split('/\s+/', $rawName) ?: ['Tutor'];
                $shortName = ucwords(strtolower(implode(' ', array_slice($nameParts, 0, 2))));

                $dbTutorId = trim((string) ($tutorId ?? ($tutorRow['tutor_id'] ?? ($user['tutor_id'] ?? '2'))));
                $formattedTutorId = $dbTutorId !== '' ? 'ID#' . $dbTutorId : '';
                ?>
                <span class="tag green">&bull; <?= htmlspecialchars($shortName !== '' ? $shortName : 'Tutor', ENT_QUOTES, 'UTF-8') ?><?php if ($formattedTutorId !== ''): ?> &nbsp; <?= htmlspecialchars($formattedTutorId, ENT_QUOTES, 'UTF-8') ?><?php endif; ?></span>
            </div>

            <div class="grid c4">
                <div class="card stat">
                    <span class="stat-icon blue">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"
                            stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <rect x="3" y="5" width="18" height="16" rx="2" />
                            <path d="M7 3v4M17 3v4M3 10h18" />
                            <path d="M8 14h2M8 17h2M14 14h2" />
                            <circle cx="18" cy="18" r="4" fill="#EAF2FF" />
                            <path d="M18 16v2l1.5 1" />
                        </svg>
                    </span>
                    <div>
                        <small>Total Bookings</small>
                        <strong id="statTotal">05</strong>
                        <small>All booking records</small>
                    </div>
                </div>

                <div class="card stat">
                    <span class="stat-icon amber">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"
                            stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M20 7v5h-5" />
                            <path d="M20 12a8 8 0 1 1-2.3-5.7L20 9" />
                            <path d="M12 7v5l3 2" />
                        </svg>
                    </span>
                    <div>
                        <small>Pending Requests</small>
                        <strong id="statPending">02</strong>
                        <small>Awaiting tutor review</small>
                    </div>
                </div>

                <div class="card stat">
                    <span class="stat-icon green">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"
                            stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <rect x="4" y="3" width="15" height="18" rx="2" />
                            <path d="M8 8h7M8 12h4" />
                            <path d="m12 17 2 2 5-5" />
                        </svg>
                    </span>
                    <div>
                        <small>Confirmed Bookings</small>
                        <strong id="statConfirmed">01</strong>
                        <small>Upcoming reservations</small>
                    </div>
                </div>

                <div class="card stat">
                    <span class="stat-icon blue">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"
                            stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <rect x="4" y="4" width="16" height="18" rx="2" />
                            <rect x="9" y="2" width="6" height="4" rx="1" />
                            <path d="m8 11 1.5 1.5L12 10M14 12h3" />
                            <path d="m8 16 1.5 1.5L12 15" />
                            <path d="M14 17h3" />
                        </svg>
                    </span>
                    <div>
                        <small>Completed Sessions</small>
                        <strong id="statCompleted">01</strong>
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
                            <?php foreach ($subjectOptions as $opt): ?>
                                <option value="<?= htmlspecialchars($opt['value'], ENT_QUOTES, 'UTF-8') ?>">
                                    <?= htmlspecialchars($opt['label'], ENT_QUOTES, 'UTF-8') ?>
                                </option>
                            <?php endforeach; ?>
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

            <?php
            $bookingsDb = [];
            $sql = "
    SELECT
        ba.booking_id,
        ba.student_id,
        ba.slot_id,
        ba.booking_status,
        ba.attendance_status,
        ba.payment_status,
        st.date AS session_date,
        st.time AS start_time,
        st.end_time,
        st.venue,
        st.agenda,
        sub.subject_id,
        sub.subject_code,
        sub.subject_name,
        up.full_name AS student_name,
        up.matric_no AS student_matric,
        t.hourly_rate
    FROM booking_attendance ba
    INNER JOIN subject_timeslots st ON st.slot_id = ba.slot_id
    LEFT JOIN subject sub ON sub.subject_id = st.subject_id
    LEFT JOIN user_profiles up ON up.user_id = ba.student_id
    LEFT JOIN tutor t ON t.user_id = st.tutor_id
    WHERE st.tutor_id = ?
    ORDER BY ba.booking_id DESC
";
            $stmt = $conn->prepare($sql);
            if ($stmt) {
                $stmt->bind_param("i", $tutorId);
                $stmt->execute();
                $res = $stmt->get_result();
                while ($row = $res->fetch_assoc()) {
                    $bookingsDb[] = $row;
                }
                $stmt->close();
            }
            ?>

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
                    <div class="pager" id="bkPager">
                        <?php
                        $bkPerPage = 5;
                        $bkSource = isset($bookings) && is_array($bookings) ? $bookings : [];
                        $bkTotal = count($bkSource);
                        $bkTotalPages = max(1, (int) ceil($bkTotal / $bkPerPage));
                        $bkCurrentPage = 1;
                        ?>
                        <span id="bookingsPageIndicator">Page <?= $bkCurrentPage ?> of <?= $bkTotalPages ?></span>
                        <div class="page-btns" id="bookingsPaginationButtons">
                            <button type="button" class="page-btn page-arrow" id="bookingsPrevBtn" aria-label="Previous page" <?= $bkCurrentPage <= 1 ? 'disabled' : '' ?>>
                                <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M15 18l-6-6 6-6" />
                                </svg>
                            </button>
                            <span id="bookingsPageNumbers">
                                <?php for ($p = 1; $p <= $bkTotalPages; $p++): ?>
                                    <button type="button" class="page-btn<?= $p === $bkCurrentPage ? ' active' : '' ?>" data-page="<?= $p ?>"><?= $p ?></button>
                                <?php endfor; ?>
                            </span>
                            <button type="button" class="page-btn page-arrow" id="bookingsNextBtn" aria-label="Next page" <?= $bkCurrentPage >= $bkTotalPages ? 'disabled' : '' ?>>
                                <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M9 18l6-6-6-6" />
                                </svg>
                            </button>
                        </div>
                    </div>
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
                <small>Actions are recorded under <?= htmlspecialchars((string)($tutorName ?? 'Tutor'), ENT_QUOTES, 'UTF-8') ?> &bull; <?= htmlspecialchars((string)(!empty($tutorCode) ? $tutorCode : ('T-' . ($tutorId ?? 0))), ENT_QUOTES, 'UTF-8') ?></small>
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
        const pad2 = (n) => String(Math.max(0, Number(n) || 0)).padStart(2, '0');
        let bookings = <?= json_encode(array_map(function ($b) {
                            $id          = (int) ($b['booking_id'] ?? 0);
                            $name        = trim((string) ($b['student_name'] ?? 'Student'));
                            $parts       = preg_split('/\s+/', $name) ?: ['S'];
                            $ini         = strtoupper(substr($parts[0], 0, 1) . (isset($parts[1]) ? substr($parts[1], 0, 1) : ''));
                            $rawStatus = strtoupper(trim((string) ($b['booking_status'] ?? 'PENDING')));
                            $attStatus = strtoupper(trim((string) ($b['attendance_status'] ?? '')));

                            if ($attStatus === 'VERIFIED') {
                                $rawStatus = 'COMPLETED';
                            }

                            $statusMap = [
                                'PENDING'          => ['Pending', 'Pending', 'amber'],
                                'CONFIRMED'        => ['Confirmed', 'Confirmed', 'blue'],
                                'COMPLETED'        => ['Completed', 'Completed', 'green'],
                                'CANCELLED'        => ['Cancelled', 'Cancelled', 'red'],
                                'CANCEL_REQUESTED' => ['Cancel Requested', 'Cancel Requested', 'amber'],
                            ];
                            [$grp, $label, $color] = $statusMap[$rawStatus] ?? ['Pending', ucfirst(strtolower($rawStatus)), 'amber'];

                            $dateStr  = !empty($b['session_date']) ? date('d M Y', strtotime($b['session_date'])) : '-';
                            $startStr = !empty($b['start_time']) ? date('g:i A', strtotime($b['start_time'])) : '';
                            $endStr   = !empty($b['end_time']) ? date('g:i A', strtotime($b['end_time'])) : '';
                            $timeStr  = ($startStr && $endStr) ? ($startStr . ' - ' . $endStr) : $startStr;
                            $ts       = !empty($b['session_date']) ? strtotime($b['session_date'] . ' ' . ($b['start_time'] ?? '00:00:00')) : 0;

                            $rate = (float) ($b['hourly_rate'] ?? 0);
                            $startTs = !empty($b['start_time']) ? strtotime((string) $b['start_time']) : false;
                            $endTs   = !empty($b['end_time'])   ? strtotime((string) $b['end_time'])   : false;
                            if ($startTs && $endTs) {
                                if ($endTs <= $startTs) {
                                    $endTs += 86400; // wrap 12:00 AM / overnight to next day
                                }
                                $min = max(30, (int) round(($endTs - $startTs) / 60));
                            } else {
                                $min = 60;
                            }
                            $total = round($rate * ($min / 60), 2);

                            return [
                                'id'         => $id,
                                'code'       => 'BK-' . date('Y') . '-' . str_pad((string) $id, 3, '0', STR_PAD_LEFT),
                                'grp'        => $grp,
                                'label'      => $label,
                                'color'      => $color,
                                'st'         => $rawStatus,
                                'name'       => $name,
                                'ini'        => $ini,
                                'matric'     => trim((string) ($b['student_matric'] ?? '-')),
                                'faculty'    => '',
                                'subject_id' => (int) ($b['subject_id'] ?? 0),
                                'scode'      => (string) ($b['subject_code'] ?? ''),
                                'sname'      => (string) ($b['subject_name'] ?? ''),
                                'date'       => $dateStr,
                                'time'       => $timeStr,
                                'ts'         => $ts,
                                'venue'      => (string) ($b['venue'] ?? '-'),
                                'rate'       => $rate,
                                'min'        => $min,
                                'total'      => $total,
                                'notes'      => (string) ($b['agenda'] ?? ''),
                                'req'        => $dateStr,
                            ];
                        }, $bookingsDb), JSON_UNESCAPED_UNICODE) ?>;

        const freeSlots = [{
                slot_id: 101,
                subject_id: 1,
                label: 'BUM1113 · 14 Dec 2026 · 10:00 AM – 11:30 AM · UMPSA Library Discussion Room 1',
                date: '14 Dec 2026',
                time: '10:00 AM – 11:30 AM',
                venue: 'UMPSA Library Discussion Room 1'
            },
            {
                slot_id: 102,
                subject_id: 2,
                label: 'BUM1223 · 15 Dec 2026 · 2:00 PM – 3:00 PM · UMPSA Library Discussion Room 2',
                date: '15 Dec 2026',
                time: '2:00 PM – 3:00 PM',
                venue: 'UMPSA Library Discussion Room 2'
            },
            {
                slot_id: 103,
                subject_id: 3,
                label: 'BSP1123 · 16 Dec 2026 · 4:00 PM – 5:00 PM · UMPSA Library Discussion Room 1',
                date: '16 Dec 2026',
                time: '4:00 PM – 5:00 PM',
                venue: 'UMPSA Library Discussion Room 1'
            }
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

            document.getElementById('statTotal').textContent = String(total).padStart(2, '0');
            document.getElementById('statPending').textContent = String(pending).padStart(2, '0');
            document.getElementById('statConfirmed').textContent = String(confirmed).padStart(2, '0');
            document.getElementById('statCompleted').textContent = String(completed).padStart(2, '0');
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
                        <div class="stu-cell">
                            <span class="stu-box">${escapeHtml(b.ini)}</span>
                            <div class="stu-info">
                                <b>${escapeHtml(b.name)}</b>
                                <small>${escapeHtml(b.matric)}</small>
                            </div>
                        </div>
                    </td>
                        <td><b>${escapeHtml(b.scode)}</b><br><small>${escapeHtml(b.sname)}</small></td>
                        <td>${escapeHtml(b.date)}<br><small>${escapeHtml(b.time)}</small></td>
                        
                        <td style="white-space: nowrap;">
                            <b>RM ${b.total.toFixed(2)}</b><br>
                            <small>${b.min} min · RM ${b.rate.toFixed(2)}/hr</small>
                        </td>
                        <td><span class="tag ${escapeHtml(b.color)}">● ${escapeHtml(b.label)}</span></td>
                        <td>
                            <div class="tbl-actions">
                                <button type="button" class="btn ghost sm view-bk-btn" data-id="${b.id}">View Details</button>
                               ${b.st === 'PENDING'
                                    ? `<button type="button" class="btn ok sm quick-confirm-btn" data-id="${b.id}">Confirm</button>`
                                    : (b.st === 'CONFIRMED' ? `<span class="status-active"> • Active</span>` : '')}
                            </div>
                        </td>
                    </tr>
                `).join('');

            tbody.querySelectorAll('.view-bk-btn').forEach((btn) => {
                btn.addEventListener('click', function() {
                    openPanel(Number(this.dataset.id));
                });
            });

            tbody.querySelectorAll('.quick-confirm-btn').forEach((btn) => {
                btn.addEventListener('click', function() {
                    confirmBooking(Number(this.dataset.id));
                });
            });
        }

        function renderCancelRequests() {
            if (!cancelReqBody) return;
            const reqs = bookings.filter((b) => b.grp === 'CancelReq' || String(b.st || '').toUpperCase() === 'CANCEL_REQUESTED');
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
                btn.addEventListener('click', async function() {
                    if (!confirm('Approve this cancellation? The slot becomes available again.')) return;
                    const id = Number(this.dataset.id);
                    const item = bookings.find((b) => b.id === id);
                    if (!item) return;

                    const body = new URLSearchParams({
                        ajax_action: 'approve_cancel',
                        booking_id: String(id)
                    });
                    const res = await fetch('bookings.php', {
                        method: 'POST',
                        body
                    });
                    const data = await res.json().catch(() => ({}));
                    if (!res.ok || !data.ok) {
                        showToast(data.error || 'Failed to approve cancellation.');
                        return;
                    }

                    item.grp = 'Cancelled';
                    item.label = 'Cancelled';
                    item.color = 'grey';
                    item.st = 'CANCELLED';
                    refreshAll();
                    showToast('Cancellation approved. The slot is available again.');
                });
            });

            cancelReqBody.querySelectorAll('.rej-cancel-btn').forEach((btn) => {
                btn.addEventListener('click', async function() {
                    const id = Number(this.dataset.id);
                    const item = bookings.find((b) => b.id === id);
                    if (!item) return;

                    const body = new URLSearchParams({
                        ajax_action: 'reject_cancel',
                        booking_id: String(id)
                    });
                    const res = await fetch('bookings.php', {
                        method: 'POST',
                        body
                    });
                    const data = await res.json().catch(() => ({}));
                    if (!res.ok || !data.ok) {
                        showToast(data.error || 'Failed to reject cancellation.');
                        return;
                    }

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
            btn.addEventListener('click', function() {
                currentTab = this.dataset.tab || 'All';
                document.querySelectorAll('#bkTabs button').forEach((b) => b.classList.toggle('on', b === this));
                renderTable();
            });
        });

        bkSubject?.addEventListener('change', renderTable);
        bkSort?.addEventListener('change', renderTable);
        searchInput?.addEventListener('input', renderTable);

        document.getElementById('pClose')?.addEventListener('click', () => {
            if (bkPanel) bkPanel.hidden = true;
        });
        document.getElementById('pClose2')?.addEventListener('click', () => {
            if (bkPanel) bkPanel.hidden = true;
        });
        pAccept?.addEventListener('click', () => {
            if (selectedId) confirmBooking(selectedId);
        });
        pDecline?.addEventListener('click', () => {
            if (selectedId) declineBooking(selectedId);
        });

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

        reschedForm?.addEventListener('submit', function(e) {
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
            b?.addEventListener('click', () => {
                if (reschedModal) reschedModal.hidden = true;
            });
        });

        refreshAll();

        (function() {
            const PER_PAGE = 5;
            let page = 1;

            function getRows() {
                if (Array.isArray(window.filteredBookings)) return window.filteredBookings;
                if (Array.isArray(window.bookings)) return window.bookings;
                return [];
            }

            function renderSlice() {
                const tbody = document.getElementById('bkTableBody');
                const indicator = document.getElementById('bookingsPageIndicator');
                const nums = document.getElementById('bookingsPageNumbers');
                const prevBtn = document.getElementById('bookingsPrevBtn');
                const nextBtn = document.getElementById('bookingsNextBtn');
                if (!tbody) return;

                const list = getRows();
                const totalPages = Math.max(1, Math.ceil(list.length / PER_PAGE));
                if (page > totalPages) page = totalPages;
                if (page < 1) page = 1;

                if (typeof renderTable === 'function') {
                    if (typeof currentPage !== 'undefined') currentPage = page;
                    window.currentPage = page;
                    renderTable();
                }

                const trs = Array.from(tbody.querySelectorAll('tr'));
                const start = (page - 1) * PER_PAGE;
                const end = start + PER_PAGE;
                if (trs.length > PER_PAGE) {
                    trs.forEach((tr, i) => {
                        tr.style.display = i >= start && i < end ? '' : 'none';
                    });
                }

                if (indicator) indicator.textContent = `Page ${page} of ${totalPages}`;
                if (prevBtn) prevBtn.disabled = page <= 1;
                if (nextBtn) nextBtn.disabled = page >= totalPages;

                if (nums) {
                    nums.innerHTML = '';
                    for (let p = 1; p <= totalPages; p++) {
                        const btn = document.createElement('button');
                        btn.type = 'button';
                        btn.className = `page-btn${p === page ? ' active' : ''}`;
                        btn.textContent = String(p);
                        btn.addEventListener('click', () => {
                            page = p;
                            renderSlice();
                        });
                        nums.appendChild(btn);
                    }
                }
            }

            document.getElementById('bookingsPrevBtn')?.addEventListener('click', () => {
                if (page > 1) {
                    page -= 1;
                    renderSlice();
                }
            });
            document.getElementById('bookingsNextBtn')?.addEventListener('click', () => {
                const totalPages = Math.max(1, Math.ceil(getRows().length / PER_PAGE));
                if (page < totalPages) {
                    page += 1;
                    renderSlice();
                }
            });

            document.addEventListener('DOMContentLoaded', renderSlice);
        })();
    </script>
</body>

</html>