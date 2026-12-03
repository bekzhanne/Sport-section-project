<?php
// Shared enrollment service (TEAM_PLAN.md §3 B1 / §4 "Сначала membership, затем бронь…").
// Every entry point that changes a membership or a booking — the HTML form in enroll.php,
// the JSON endpoint api/enrollment.php and the admin removal in admin/booking_cancel.php —
// calls into this file, so they share one locking order (section -> session -> membership/booking),
// one set of capacity rules and one rollback path.
require_once __DIR__ . '/db.php';

// $code is one of the outcome codes below; callers (HTML or JSON) decide how to show it.
// Success codes: joined, already_member, left, booking_confirmed, already_booked, booking_cancelled.
// Failure codes: unavailable, section_full, session_full, membership_required, session_unavailable, invalid_request.
final class EnrollmentError extends RuntimeException
{
    public readonly string $errorCode;

    public function __construct(string $errorCode, string $message)
    {
        parent::__construct($message);
        $this->errorCode = $errorCode;
    }
}

function enrollment_run(callable $body): array
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $result = $body($pdo);
        $pdo->commit();

        return $result;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

// Locks and returns the section row, or throws 'unavailable' if it doesn't exist / is inactive.
function enrollment_lock_section(PDO $pdo, int $sectionId): array
{
    $stmt = $pdo->prepare('SELECT id, capacity FROM sports_sections WHERE id = ? AND is_active = 1 FOR UPDATE');
    $stmt->execute([$sectionId]);
    $section = $stmt->fetch();
    if (!$section) {
        throw new EnrollmentError('unavailable', 'This section is no longer available.');
    }

    return $section;
}

function enrollment_active_members(PDO $pdo, int $sectionId): int
{
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM section_memberships WHERE section_id = ? AND status = 'active'");
    $stmt->execute([$sectionId]);

    return (int) $stmt->fetchColumn();
}

function enrollment_booked_count(PDO $pdo, int $sessionId): int
{
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM class_bookings WHERE session_id = ? AND status = 'booked'");
    $stmt->execute([$sessionId]);

    return (int) $stmt->fetchColumn();
}

// Cancels every future, still-booked class of $sectionId for $userId. Shared by a user leaving
// and an admin removing a membership, so both give up the same future bookings the same way.
function enrollment_cancel_future_bookings(PDO $pdo, int $userId, int $sectionId): void
{
    $stmt = $pdo->prepare(
        "UPDATE class_bookings b
         INNER JOIN class_sessions cs ON cs.id = b.session_id
         SET b.status = 'cancelled'
         WHERE b.user_id = ? AND cs.section_id = ? AND cs.starts_at > NOW() AND b.status = 'booked'"
    );
    $stmt->execute([$userId, $sectionId]);
}

// Core of "leave a section": cancels the active membership (if any) and its future bookings.
// Used directly by enroll_leave_section() and, via the membership's own user/section, by
// admin_cancel_membership(), so the two give up a place through the exact same transaction.
function enrollment_leave_core(PDO $pdo, int $userId, int $sectionId): array
{
    enrollment_lock_section($pdo, $sectionId);

    $membershipStmt = $pdo->prepare("SELECT id, status FROM section_memberships WHERE user_id = ? AND section_id = ? FOR UPDATE");
    $membershipStmt->execute([$userId, $sectionId]);
    $membership = $membershipStmt->fetch();

    $capacityStmt = $pdo->prepare('SELECT capacity FROM sports_sections WHERE id = ?');
    $capacityStmt->execute([$sectionId]);
    $capacity = (int) $capacityStmt->fetchColumn();

    // Already not an active member: idempotent, nothing left to cancel (TEAM_PLAN.md §4,
    // "Повтор leave/cancel возвращает актуальное отменённое состояние без ошибки").
    if (!$membership || $membership['status'] !== 'active') {
        return [
            'code'              => 'left',
            'membership_status' => 'cancelled',
            'available_places'  => $capacity - enrollment_active_members($pdo, $sectionId),
        ];
    }

    enrollment_cancel_future_bookings($pdo, $userId, $sectionId);
    $pdo->prepare("UPDATE section_memberships SET status = 'cancelled' WHERE id = ?")->execute([$membership['id']]);

    return [
        'code'              => 'left',
        'membership_status' => 'cancelled',
        'available_places'  => $capacity - enrollment_active_members($pdo, $sectionId),
    ];
}

// Core of "cancel a booking": used directly by enroll_cancel_class() and, via the booking's own
// user/session, by admin_cancel_booking().
function enrollment_cancel_booking_core(PDO $pdo, int $userId, int $sessionId): array
{
    $classStmt = $pdo->prepare('SELECT id, capacity FROM class_sessions WHERE id = ? FOR UPDATE');
    $classStmt->execute([$sessionId]);
    $class = $classStmt->fetch();
    if (!$class) {
        throw new EnrollmentError('unavailable', 'This class no longer exists.');
    }

    $bookingStmt = $pdo->prepare('SELECT id, status FROM class_bookings WHERE user_id = ? AND session_id = ? FOR UPDATE');
    $bookingStmt->execute([$userId, $sessionId]);
    $booking = $bookingStmt->fetch();

    if (!$booking || $booking['status'] !== 'booked') {
        return [
            'code'            => 'booking_cancelled',
            'booking_status'  => 'cancelled',
            'booking_id'      => $booking['id'] ?? null,
            'available_places' => (int) $class['capacity'] - enrollment_booked_count($pdo, $sessionId),
        ];
    }

    $pdo->prepare("UPDATE class_bookings SET status = 'cancelled' WHERE id = ?")->execute([$booking['id']]);

    return [
        'code'              => 'booking_cancelled',
        'booking_status'    => 'cancelled',
        'booking_id'        => (int) $booking['id'],
        'available_places'  => (int) $class['capacity'] - enrollment_booked_count($pdo, $sessionId),
    ];
}

/** Join a section: capacity checked under the section's own row lock. */
function enroll_join_section(int $userId, int $sectionId): array
{
    return enrollment_run(function (PDO $pdo) use ($userId, $sectionId): array {
        $section = enrollment_lock_section($pdo, $sectionId);

        $membershipStmt = $pdo->prepare('SELECT id, status FROM section_memberships WHERE user_id = ? AND section_id = ? FOR UPDATE');
        $membershipStmt->execute([$userId, $sectionId]);
        $membership = $membershipStmt->fetch();

        if ($membership && $membership['status'] === 'active') {
            return [
                'code'              => 'already_member',
                'section_id'        => $sectionId,
                'membership_status' => 'active',
                'available_places'  => (int) $section['capacity'] - enrollment_active_members($pdo, $sectionId),
            ];
        }

        if (enrollment_active_members($pdo, $sectionId) >= (int) $section['capacity']) {
            throw new EnrollmentError('section_full', 'This section is full.');
        }

        if ($membership) {
            $pdo->prepare("UPDATE section_memberships SET status = 'active', joined_at = CURRENT_TIMESTAMP WHERE id = ?")
                ->execute([$membership['id']]);
        } else {
            $pdo->prepare('INSERT INTO section_memberships (user_id, section_id) VALUES (?, ?)')
                ->execute([$userId, $sectionId]);
        }

        return [
            'code'              => 'joined',
            'section_id'        => $sectionId,
            'membership_status' => 'active',
            'available_places'  => (int) $section['capacity'] - enrollment_active_members($pdo, $sectionId),
        ];
    });
}

/** Leave a section: cancels the membership and every future booking of that section in one transaction. */
function enroll_leave_section(int $userId, int $sectionId): array
{
    return enrollment_run(fn (PDO $pdo): array => ['section_id' => $sectionId] + enrollment_leave_core($pdo, $userId, $sectionId));
}

/** Book a class: requires an active section membership, checked under its own row lock. */
function enroll_book_class(int $userId, int $sectionId, int $sessionId): array
{
    return enrollment_run(function (PDO $pdo) use ($userId, $sectionId, $sessionId): array {
        enrollment_lock_section($pdo, $sectionId);

        $classStmt = $pdo->prepare(
            'SELECT id, starts_at, capacity
             FROM class_sessions
             WHERE id = ? AND section_id = ? AND is_active = 1 AND starts_at > NOW()
             FOR UPDATE'
        );
        $classStmt->execute([$sessionId, $sectionId]);
        $class = $classStmt->fetch();
        if (!$class) {
            throw new EnrollmentError('session_unavailable', 'This class is no longer available for booking.');
        }

        $membershipStmt = $pdo->prepare("SELECT id FROM section_memberships WHERE user_id = ? AND section_id = ? AND status = 'active' FOR UPDATE");
        $membershipStmt->execute([$userId, $sectionId]);
        if (!$membershipStmt->fetch()) {
            throw new EnrollmentError('membership_required', 'Join this section before booking a class.');
        }

        $bookingStmt = $pdo->prepare('SELECT id, status FROM class_bookings WHERE user_id = ? AND session_id = ? FOR UPDATE');
        $bookingStmt->execute([$userId, $sessionId]);
        $booking = $bookingStmt->fetch();

        if ($booking && $booking['status'] === 'booked') {
            return [
                'code'              => 'already_booked',
                'section_id'        => $sectionId,
                'session_id'        => $sessionId,
                'booking_status'    => 'booked',
                'booking_id'        => (int) $booking['id'],
                'available_places'  => (int) $class['capacity'] - enrollment_booked_count($pdo, $sessionId),
                'starts_at'         => $class['starts_at'],
            ];
        }

        if (enrollment_booked_count($pdo, $sessionId) >= (int) $class['capacity']) {
            throw new EnrollmentError('session_full', 'This class is full.');
        }

        if ($booking) {
            $pdo->prepare("UPDATE class_bookings SET status = 'booked', booked_at = CURRENT_TIMESTAMP WHERE id = ?")
                ->execute([$booking['id']]);
            $bookingId = (int) $booking['id'];
        } else {
            $pdo->prepare('INSERT INTO class_bookings (user_id, session_id) VALUES (?, ?)')->execute([$userId, $sessionId]);
            $bookingId = (int) $pdo->lastInsertId();
        }

        return [
            'code'              => 'booking_confirmed',
            'section_id'        => $sectionId,
            'session_id'        => $sessionId,
            'booking_status'    => 'booked',
            'booking_id'        => $bookingId,
            'available_places'  => (int) $class['capacity'] - enrollment_booked_count($pdo, $sessionId),
            'starts_at'         => $class['starts_at'],
        ];
    });
}

/** Cancel a class booking. */
function enroll_cancel_class(int $userId, int $sectionId, int $sessionId): array
{
    return enrollment_run(function (PDO $pdo) use ($userId, $sectionId, $sessionId): array {
        enrollment_lock_section($pdo, $sectionId);

        return ['section_id' => $sectionId, 'session_id' => $sessionId] + enrollment_cancel_booking_core($pdo, $userId, $sessionId);
    });
}

/**
 * Admin removal of a membership (admin/booking_cancel.php, type=membership). Uses the same
 * core as a self-service leave, so an admin-removed member also loses their future bookings
 * in one transaction instead of only having the membership row marked cancelled.
 */
function enroll_admin_cancel_membership(int $membershipId): array
{
    return enrollment_run(function (PDO $pdo) use ($membershipId): array {
        $stmt = $pdo->prepare('SELECT user_id, section_id FROM section_memberships WHERE id = ? FOR UPDATE');
        $stmt->execute([$membershipId]);
        $membership = $stmt->fetch();
        if (!$membership) {
            throw new EnrollmentError('unavailable', 'That membership no longer exists.');
        }

        return ['membership_id' => $membershipId]
            + enrollment_leave_core($pdo, (int) $membership['user_id'], (int) $membership['section_id']);
    });
}

/** Admin removal of a single class booking (admin/booking_cancel.php, type=booking). */
function enroll_admin_cancel_booking(int $bookingId): array
{
    return enrollment_run(function (PDO $pdo) use ($bookingId): array {
        $stmt = $pdo->prepare('SELECT user_id, session_id FROM class_bookings WHERE id = ? FOR UPDATE');
        $stmt->execute([$bookingId]);
        $booking = $stmt->fetch();
        if (!$booking) {
            throw new EnrollmentError('unavailable', 'That booking no longer exists.');
        }

        return enrollment_cancel_booking_core($pdo, (int) $booking['user_id'], (int) $booking['session_id']);
    });
}
