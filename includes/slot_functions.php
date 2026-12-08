<?php
/* =====================================================================
 * PeerLearn -- Member 2 data layer
 * includes/slot_functions.php
 *
 * Matches database/schema_final.sql exactly:
 *   SUBJECT_TIMESLOTS (slot_id, tutor_id, subject_id, `date`, `time`,
 *                      status, agenda, material_file)
 *   USER_PROFILES     (user_id, role, contact_info, password_hash)
 *
 * Every SQL statement for the tutor-slot module lives here:
 *
 *   require_user()    -> any logged-in user (session guard)
 *   require_tutor()   -> logged-in user whose role is Tutor
 *   getSubjects()     -> dropdown options for the create form
 *   getMySlots()      -> this tutor's slots + booking counts
 *   getSlotSummary()  -> counters for the dashboard
 *   createSlot()      -> BR-04 24h rule + duplicate guard
 *   cancelSlot()      -> ownership check, only Available slots
 *   becomeTutor()     -> TUTOR SETUP: Student account -> role Tutor
 *   getAvailableSlots() -> BOOKING CREATION: slots a student may book
 *   createBooking()   -> BOOKING CREATION: transactional booking insert
 *
 * Returned shape of every write function:
 *     ['ok' => true]                         on success
 *     ['ok' => false, 'error' => 'message']  on failure
 * ===================================================================== */

/* ---------------------------------------------------------------------
 * Session helpers
 * ------------------------------------------------------------------- */

function peerlearn_session_start(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
}

/**
 * Member 1 owns login, so their session key names are the source of
 * truth. These fallbacks cover the usual spellings; if Member 1 used
 * something else, add it to the lists below and every page keeps working.
 */
function current_user_id(): int
{
    peerlearn_session_start();

    if (isset($_SESSION['user_id']))
        return (int) $_SESSION['user_id'];
    if (isset($_SESSION['id']))
        return (int) $_SESSION['id'];
    if (isset($_SESSION['tutor_id']))
        return (int) $_SESSION['tutor_id'];
    if (isset($_SESSION['user']['user_id']))
        return (int) $_SESSION['user']['user_id'];
    if (isset($_SESSION['user']['id']))
        return (int) $_SESSION['user']['id'];

    return 0;
}

function current_user_role(): string
{
    peerlearn_session_start();

    if (isset($_SESSION['role']))
        return strtoupper((string) $_SESSION['role']);
    if (isset($_SESSION['user_role']))
        return strtoupper((string) $_SESSION['user_role']);
    if (isset($_SESSION['user']['role']))
        return strtoupper((string) $_SESSION['user']['role']);

    return '';
}

/**
 * Call this at the top of every page inside tutor/.
 * Returns the logged-in tutor's user_id, or sends the visitor to login.
 */
function require_tutor(): int
{
    $userId = current_user_id();
    $role = current_user_role();

    if ($userId <= 0) {
        header('Location: ../login.php');
        exit;
    }

    if ($role !== 'TUTOR') {
        header('Location: ../index.php?error=not_a_tutor');
        exit;
    }

    return $userId;
}

/* ---------------------------------------------------------------------
 * Reads
 * ------------------------------------------------------------------- */

/** All subjects, for the "which subject do you teach?" dropdown. */
function getSubjects(mysqli $conn): array
{
    $sql = 'SELECT subject_id, subject_code, subject_name
               FROM SUBJECT
               ORDER BY subject_code';
    $result = mysqli_query($conn, $sql);

    return $result ? mysqli_fetch_all($result, MYSQLI_ASSOC) : [];
}

/**
 * One tutor's slots, soonest first, with how many students booked each.
 *
 * `date` and `time` are written with back-ticks because they are the
 * column names used in the SDD table.
 * GROUP BY lists every selected column so the query stays valid under
 * MySQL 8's ONLY_FULL_GROUP_BY (error 1055 otherwise).
 */
function getMySlots(mysqli $conn, int $tutorId): array
{
    $sql = "SELECT sl.slot_id,
                   sl.`date`,
                   sl.`time`,
                   sl.status,
                   sl.agenda,
                   sl.material_file,
                   sub.subject_id,
                   sub.subject_code,
                   sub.subject_name,
                   COUNT(b.booking_id) AS bookings
            FROM SUBJECT_TIMESLOTS sl
            JOIN SUBJECT sub               ON sub.subject_id = sl.subject_id
            LEFT JOIN BOOKING_ATTENDANCE b ON b.slot_id      = sl.slot_id
            WHERE sl.tutor_id = ?
            GROUP BY sl.slot_id, sl.`date`, sl.`time`,
                     sl.status, sl.agenda, sl.material_file,
                     sub.subject_id, sub.subject_code, sub.subject_name
            ORDER BY sl.`date`, sl.`time`";

    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        return [];
    }

    mysqli_stmt_bind_param($stmt, 'i', $tutorId);
    mysqli_stmt_execute($stmt);

    return mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);
}

/** Counters for the top of the dashboard. */
function getSlotSummary(mysqli $conn, int $tutorId): array
{
    $sql = "SELECT
                COUNT(*)                   AS total,
                SUM(status = 'Available')  AS available,
                SUM(status = 'Booked')     AS booked,
                SUM(status = 'Completed')  AS completed,
                SUM(status = 'Cancelled')  AS cancelled
            FROM SUBJECT_TIMESLOTS
            WHERE tutor_id = ?";

    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        return ['total' => 0, 'available' => 0, 'booked' => 0, 'completed' => 0, 'cancelled' => 0];
    }

    mysqli_stmt_bind_param($stmt, 'i', $tutorId);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

    return [
        'total' => (int) ($row['total'] ?? 0),
        'available' => (int) ($row['available'] ?? 0),
        'booked' => (int) ($row['booked'] ?? 0),
        'completed' => (int) ($row['completed'] ?? 0),
        'cancelled' => (int) ($row['cancelled'] ?? 0),
    ];
}

/* ---------------------------------------------------------------------
 * Writes
 * ------------------------------------------------------------------- */

/**
 * Offer a new slot.
 *
 * Rules enforced here, not in the HTML:
 *   BR-04  the slot must start at least 24 hours from now
 *          a valid subject and a valid date/time
 *          no second slot at the same date + start time for this tutor
 *
 * The table stores a start time only (no duration column), so two
 * different start times on the same day are accepted.
 */
function createSlot(
    mysqli $conn,
    int $tutorId,
    int $subjectId,
    string $date,
    string $time,
    string $agenda
): array {
    $date = trim($date);
    $time = trim($time);

    /* --- 1. Shape of the input ------------------------------------- */
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        return ['ok' => false, 'error' => 'Please pick a valid date.'];
    }
    if (!preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $time)) {
        return ['ok' => false, 'error' => 'Please pick a valid time.'];
    }

    $time .= (strlen($time) === 5) ? ':00' : '';

    if ($subjectId <= 0) {
        return ['ok' => false, 'error' => 'Please choose a subject.'];
    }
    if (strlen($agenda) > 65535) {
        return ['ok' => false, 'error' => 'The agenda is too long.'];
    }

    /* --- 2. BR-04: at least 24 hours ahead ------------------------- */
    $start = DateTime::createFromFormat('Y-m-d H:i:s', $date . ' ' . $time);
    if ($start === false) {
        return ['ok' => false, 'error' => 'That date and time do not exist.'];
    }

    if ($start < new DateTime('+24 hours')) {
        return ['ok' => false, 'error' => 'A slot must be offered at least 24 hours in advance.'];
    }

    /* --- 3. No second slot at the same date + start time ----------- */
    $clashSql = "SELECT COUNT(*) AS clash
                 FROM SUBJECT_TIMESLOTS
                 WHERE tutor_id = ?
                   AND `date`   = ?
                   AND `time`   = ?
                   AND status  <> 'Cancelled'";

    $stmt = mysqli_prepare($conn, $clashSql);
    if (!$stmt) {
        return ['ok' => false, 'error' => 'Database error: ' . mysqli_error($conn)];
    }

    mysqli_stmt_bind_param($stmt, 'iss', $tutorId, $date, $time);
    mysqli_stmt_execute($stmt);
    $clash = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))['clash'] ?? 0);
    mysqli_stmt_close($stmt);

    if ($clash > 0) {
        return ['ok' => false, 'error' => 'You already have a slot at that date and time. Pick another time.'];
    }

    /* --- 4. Insert -------------------------------------------------- */
    $insertSql = "INSERT INTO SUBJECT_TIMESLOTS
                      (tutor_id, subject_id, `date`, `time`, status, agenda)
                  VALUES (?, ?, ?, ?, 'Available', ?)";

    $stmt = mysqli_prepare($conn, $insertSql);
    if (!$stmt) {
        return ['ok' => false, 'error' => 'Database error: ' . mysqli_error($conn)];
    }

    mysqli_stmt_bind_param($stmt, 'iisss', $tutorId, $subjectId, $date, $time, $agenda);

    if (!mysqli_stmt_execute($stmt)) {
        $errno = mysqli_stmt_errno($stmt);
        $err = mysqli_stmt_error($stmt);
        mysqli_stmt_close($stmt);

        if ($errno === 1452) {              // FK_ftimeslots_tutor / FK_ftimeslots_subject
            return ['ok' => false, 'error' => 'That subject no longer exists. Refresh and try again.'];
        }

        return ['ok' => false, 'error' => 'Could not save the slot: ' . $err];
    }

    $newId = mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);

    return ['ok' => true, 'slot_id' => $newId];
}

/**
 * Cancel one of your own slots.
 *
 * The WHERE clause carries tutor_id, so a tampered ?id=123 in the URL
 * cannot cancel somebody else's slot even if the page is bypassed.
 */
function cancelSlot(mysqli $conn, int $tutorId, int $slotId): array
{
    if ($slotId <= 0) {
        return ['ok' => false, 'error' => 'Invalid slot.'];
    }

    $checkSql = "SELECT `date`, `time`, status
                 FROM SUBJECT_TIMESLOTS
                 WHERE slot_id = ? AND tutor_id = ?";

    $stmt = mysqli_prepare($conn, $checkSql);
    if (!$stmt) {
        return ['ok' => false, 'error' => 'Database error: ' . mysqli_error($conn)];
    }

    mysqli_stmt_bind_param($stmt, 'ii', $slotId, $tutorId);
    mysqli_stmt_execute($stmt);
    $slot = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    if (!$slot) {
        return ['ok' => false, 'error' => 'That slot does not exist, or it is not yours.'];
    }

    if ($slot['status'] === 'Cancelled') {
        return ['ok' => false, 'error' => 'That slot is already cancelled.'];
    }

    if ($slot['status'] !== 'Available') {
        return ['ok' => false, 'error' => 'Only slots nobody has booked can be cancelled. Ask your student first.'];
    }

    $start = DateTime::createFromFormat('Y-m-d H:i:s', $slot['date'] . ' ' . $slot['time']);
    if ($start !== false && $start < new DateTime()) {
        return ['ok' => false, 'error' => 'That slot has already started.'];
    }

    $updateSql = "UPDATE SUBJECT_TIMESLOTS
                  SET status = 'Cancelled'
                  WHERE slot_id = ? AND tutor_id = ? AND status = 'Available'";

    $stmt = mysqli_prepare($conn, $updateSql);
    if (!$stmt) {
        return ['ok' => false, 'error' => 'Database error: ' . mysqli_error($conn)];
    }

    mysqli_stmt_bind_param($stmt, 'ii', $slotId, $tutorId);
    mysqli_stmt_execute($stmt);
    $changed = mysqli_stmt_affected_rows($stmt);
    mysqli_stmt_close($stmt);

    if ($changed === 0) {
        return ['ok' => false, 'error' => 'The slot changed while you were cancelling it. Refresh and try again.'];
    }

    return ['ok' => true];
}

/* =====================================================================
 * TUTOR SETUP
 * ---------------------------------------------------------------------
 * The SDD has no separate TUTOR table, so "becoming a tutor" is simply
 * a change of `role` on the existing USER_PROFILES row (Student ->
 * Tutor). The subjects a tutor teaches are not stored either: a tutor
 * shows what they teach by offering a slot for that subject.
 * =================================================================== */

/** Any logged-in user; sends a guest to the login page. */
function require_user(): int
{
    $userId = current_user_id();

    if ($userId <= 0) {
        header('Location: login.php');
        exit;
    }

    return $userId;
}

/**
 * The logged-in account, for the setup page (role shown on screen).
 * Returns ['user_id' => .., 'role' => .., 'contact_info' => ..] or null.
 */
function getMyProfile(mysqli $conn, int $userId): ?array
{
    $sql = 'SELECT user_id, role, contact_info FROM USER_PROFILES WHERE user_id = ?';
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        return null;
    }

    mysqli_stmt_bind_param($stmt, 'i', $userId);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row ?: null;
}

/**
 * Turn a Student account into a Tutor account.
 *
 * Only 'Student' is allowed to change, so an Admin cannot accidentally
 * demote themselves, and an existing Tutor gets a clear message instead
 * of a silent no-op.
 */
function becomeTutor(mysqli $conn, int $userId): array
{
    if ($userId <= 0) {
        return ['ok' => false, 'error' => 'Please log in again.'];
    }

    $profile = getMyProfile($conn, $userId);
    if ($profile === null) {
        return ['ok' => false, 'error' => 'That account no longer exists.'];
    }

    if (strcasecmp($profile['role'], 'Tutor') === 0) {
        return ['ok' => false, 'error' => 'You are already registered as a tutor.'];
    }

    if (strcasecmp($profile['role'], 'Admin') === 0) {
        return ['ok' => false, 'error' => 'An admin account cannot become a tutor.'];
    }

    $sql = "UPDATE USER_PROFILES SET role = 'Tutor' WHERE user_id = ? AND role = 'Student'";
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        return ['ok' => false, 'error' => 'Database error: ' . mysqli_error($conn)];
    }

    mysqli_stmt_bind_param($stmt, 'i', $userId);
    mysqli_stmt_execute($stmt);
    $changed = mysqli_stmt_affected_rows($stmt);
    mysqli_stmt_close($stmt);

    if ($changed !== 1) {
        return ['ok' => false, 'error' => 'Your role could not be changed. Refresh and try again.'];
    }

    /* Keep the session in step so tutor pages open immediately. */
    peerlearn_session_start();
    if (isset($_SESSION['role'])) {
        $_SESSION['role'] = 'Tutor';
    }
    if (isset($_SESSION['user_role'])) {
        $_SESSION['user_role'] = 'Tutor';
    }
    if (isset($_SESSION['user']['role'])) {
        $_SESSION['user']['role'] = 'Tutor';
    }

    return ['ok' => true];
}

/* =====================================================================
 * BOOKING CREATION
 * ---------------------------------------------------------------------
 * A booking is one row in BOOKING_ATTENDANCE plus a change of the
 * slot's status from 'Available' to 'Booked'. Those two writes must
 * happen together, so they run inside one transaction.
 * =================================================================== */

/**
 * Slots this student is allowed to book right now:
 * still 'Available', still in the future, not their own, and not
 * already booked by them.
 */
function getAvailableSlots(mysqli $conn, int $studentId): array
{
    $sql = "SELECT sl.slot_id,
                   sl.`date`,
                   sl.`time`,
                   sl.agenda,
                   sub.subject_code,
                   sub.subject_name,
                   u.contact_info AS tutor
            FROM SUBJECT_TIMESLOTS sl
            JOIN SUBJECT sub       ON sub.subject_id = sl.subject_id
            JOIN USER_PROFILES u   ON u.user_id      = sl.tutor_id
            WHERE sl.status = 'Available'
              AND TIMESTAMP(sl.`date`, sl.`time`) > NOW()
              AND sl.tutor_id <> ?
              AND NOT EXISTS (
                    SELECT 1 FROM BOOKING_ATTENDANCE b
                    WHERE b.slot_id     = sl.slot_id
                      AND b.student_id  = ?
                      AND b.booking_status <> 'Cancelled'
                  )
            ORDER BY sl.`date`, sl.`time`";

    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        return [];
    }

    mysqli_stmt_bind_param($stmt, 'ii', $studentId, $studentId);
    mysqli_stmt_execute($stmt);

    return mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);
}

/**
 * Create the booking for this student on this slot.
 *
 * The slot row is locked with SELECT ... FOR UPDATE, so two students
 * clicking at the same second cannot both get the last seat.
 * New bookings start as Pending / Pending / Unpaid -- Member 3's module
 * is what confirms attendance and payment later.
 */
function createBooking(mysqli $conn, int $studentId, int $slotId): array
{
    if ($studentId <= 0) {
        return ['ok' => false, 'error' => 'Please log in again.'];
    }
    if ($slotId <= 0) {
        return ['ok' => false, 'error' => 'Choose a slot first.'];
    }

    mysqli_begin_transaction($conn);

    try {
        /* --- 1. Lock the slot so nobody else can take it ------------ */
        $lockSql = "SELECT sl.slot_id,
                           sl.tutor_id,
                           sl.status,
                           TIMESTAMP(sl.`date`, sl.`time`) AS starts_at
                    FROM SUBJECT_TIMESLOTS sl
                    WHERE sl.slot_id = ?
                    FOR UPDATE";

        $stmt = mysqli_prepare($conn, $lockSql);
        if (!$stmt) {
            throw new RuntimeException(mysqli_error($conn));
        }

        mysqli_stmt_bind_param($stmt, 'i', $slotId);
        mysqli_stmt_execute($stmt);
        $slot = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);

        if (!$slot) {
            mysqli_rollback($conn);
            return ['ok' => false, 'error' => 'That slot no longer exists.'];
        }

        /* --- 2. Rules ---------------------------------------------- */
        if ((int) $slot['tutor_id'] === $studentId) {
            mysqli_rollback($conn);
            return ['ok' => false, 'error' => 'You cannot book your own slot.'];
        }

        if ($slot['status'] !== 'Available') {
            mysqli_rollback($conn);
            return ['ok' => false, 'error' => 'Sorry, that slot is no longer available.'];
        }

        if (strtotime((string) $slot['starts_at']) <= time()) {
            mysqli_rollback($conn);
            return ['ok' => false, 'error' => 'That slot has already started.'];
        }

        $dupSql = "SELECT COUNT(*) AS dup
                    FROM BOOKING_ATTENDANCE
                    WHERE slot_id = ? AND student_id = ? AND booking_status <> 'Cancelled'";
        $stmt = mysqli_prepare($conn, $dupSql);
        if (!$stmt) {
            throw new RuntimeException(mysqli_error($conn));
        }

        mysqli_stmt_bind_param($stmt, 'ii', $slotId, $studentId);
        mysqli_stmt_execute($stmt);
        $dup = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))['dup'] ?? 0);
        mysqli_stmt_close($stmt);

        if ($dup > 0) {
            mysqli_rollback($conn);
            return ['ok' => false, 'error' => 'You have already booked this slot.'];
        }

        /* --- 3. Insert the booking --------------------------------- */
        $insSql = "INSERT INTO BOOKING_ATTENDANCE
                       (student_id, slot_id, booking_status, attendance_status, payment_status)
                   VALUES (?, ?, 'Pending', 'Pending', 'Unpaid')";

        $stmt = mysqli_prepare($conn, $insSql);
        if (!$stmt) {
            throw new RuntimeException(mysqli_error($conn));
        }

        mysqli_stmt_bind_param($stmt, 'ii', $studentId, $slotId);
        if (!mysqli_stmt_execute($stmt)) {
            throw new RuntimeException(mysqli_stmt_error($stmt));
        }

        $bookingId = mysqli_insert_id($conn);
        mysqli_stmt_close($stmt);

        /* --- 4. Mark the slot as taken ----------------------------- */
        $updSql = "UPDATE SUBJECT_TIMESLOTS
                    SET status = 'Booked'
                    WHERE slot_id = ? AND status = 'Available'";
        $stmt = mysqli_prepare($conn, $updSql);
        if (!$stmt) {
            throw new RuntimeException(mysqli_error($conn));
        }

        mysqli_stmt_bind_param($stmt, 'i', $slotId);
        mysqli_stmt_execute($stmt);
        $changed = mysqli_stmt_affected_rows($stmt);
        mysqli_stmt_close($stmt);

        if ($changed !== 1) {
            mysqli_rollback($conn);
            return ['ok' => false, 'error' => 'Somebody else took that slot. Pick another one.'];
        }

        mysqli_commit($conn);

        return ['ok' => true, 'booking_id' => $bookingId];
    } catch (Throwable $e) {
        mysqli_rollback($conn);

        return ['ok' => false, 'error' => 'Could not save the booking: ' . $e->getMessage()];
    }
}
