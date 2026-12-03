<?php
require __DIR__ . '/includes/session.php';
require __DIR__ . '/includes/db.php';
require __DIR__ . '/includes/admin_helpers.php';
require __DIR__ . '/includes/pagination.php';

require_login();

const PROFILE_BOOKINGS_PER_PAGE = 10;

$stmt = db()->prepare('SELECT id, name, email, phone, birth_date, created_at FROM users WHERE id = ?');
$stmt->execute([current_user()['id']]);
$profile = $stmt->fetch();

// Account was deleted from the database while the session was still alive
if (!$profile) {
    unset($_SESSION['user']);
    redirect('login.php');
}

$membershipsStmt = db()->prepare(
    "SELECT s.id, s.name, s.instructor, s.location, m.joined_at
     FROM section_memberships m
     INNER JOIN sports_sections s ON s.id = m.section_id
     WHERE m.user_id = ? AND m.status = 'active' AND s.is_active = 1
     ORDER BY m.joined_at DESC"
);
$membershipsStmt->execute([$profile['id']]);
$memberships = $membershipsStmt->fetchAll();

// Q8: a member's booking history with section, time, gym, instructor and status (TEAM_PLAN.md §6).
// The optional period filters on the class date; invalid dates are ignored rather than rejected,
// since this is a read-only filter on the member's own page.
$fromInput = is_string($_GET['from'] ?? null) ? trim($_GET['from']) : '';
$toInput = is_string($_GET['to'] ?? null) ? trim($_GET['to']) : '';
$from = $fromInput !== '' ? parse_date_ymd($fromInput) : null;
$to = $toInput !== '' ? parse_date_ymd($toInput) : null;

$where = ['b.user_id = ?'];
$params = [$profile['id']];
if ($from) {
    $where[] = 'cs.starts_at >= ?';
    $params[] = $from->format('Y-m-d 00:00:00');
}
if ($to) {
    $where[] = 'cs.starts_at < ?';
    $params[] = $to->modify('+1 day')->format('Y-m-d 00:00:00');
}
$whereSql = ' WHERE ' . implode(' AND ', $where);

$countStmt = db()->prepare(
    "SELECT COUNT(*) FROM class_bookings b INNER JOIN class_sessions cs ON cs.id = b.session_id $whereSql"
);
$countStmt->execute($params);
$bookingsTotal = (int) $countStmt->fetchColumn();
$bookingsTotalPages = total_pages($bookingsTotal, PROFILE_BOOKINGS_PER_PAGE);
$bookingsPage = min(query_page(), max(1, $bookingsTotalPages));
$bookingsOffset = ($bookingsPage - 1) * PROFILE_BOOKINGS_PER_PAGE;

$bookingsStmt = db()->prepare(
    "SELECT b.id, b.status, cs.id AS session_id, cs.section_id, cs.starts_at,
            s.name AS section_name, COALESCE(v.name, s.location) AS location,
            COALESCE(i.name, s.instructor) AS instructor
     FROM class_bookings b
     INNER JOIN class_sessions cs ON cs.id = b.session_id
     INNER JOIN sports_sections s ON s.id = cs.section_id
     LEFT JOIN venues v ON v.id = s.venue_id
     LEFT JOIN instructors i ON i.id = s.instructor_id
     $whereSql
     ORDER BY cs.starts_at DESC
     LIMIT " . PROFILE_BOOKINGS_PER_PAGE . " OFFSET $bookingsOffset"
);
$bookingsStmt->execute($params);
$bookings = $bookingsStmt->fetchAll();

$messages = [
    'updated' => ['success', 'Your profile has been updated.'],
];
$notice = $messages[$_GET['status'] ?? ''] ?? null;

$pageTitle = 'My profile · KBTU culturist';
$pageScripts = ['static/scripts/booking.js'];
require __DIR__ . '/includes/header.php';
?>
        <main class="profile-section">
            <div class="container">
                <?php if ($notice): ?>
                    <div class="form-alert <?= e($notice[0]) ?>" role="status"><?= e($notice[1]) ?></div>
                <?php endif; ?>

                <div class="auth-card profile-card">
                <div class="profile-avatar"><img src="static/img/profile-icon.svg" alt=""></div>
                <h1 class="auth-title"><?= e($profile['name']) ?></h1>
                <p class="auth-subtitle"><?= e($profile['email']) ?></p>

                <dl class="profile-details">
                    <dt>Member since</dt>
                    <dd><?= e(date('d.m.Y', strtotime($profile['created_at']))) ?></dd>
                </dl>
                <?php if ($profile['phone']): ?>
                    <dl class="profile-details">
                        <dt>Phone</dt>
                        <dd><?= e($profile['phone']) ?></dd>
                    </dl>
                <?php endif; ?>
                <?php if ($profile['birth_date']): ?>
                    <dl class="profile-details">
                        <dt>Date of birth</dt>
                        <dd><?= e(date('d.m.Y', strtotime($profile['birth_date']))) ?></dd>
                    </dl>
                <?php endif; ?>
                <a href="profile_edit.php" class="btn btn-outline-navy auth-submit">Edit profile</a>
                </div>

                <section class="profile-list">
                    <div class="schedule-heading">
                        <div>
                            <p class="eyebrow">Your activities</p>
                            <h2>My sections</h2>
                        </div>
                        <a class="text-link" href="sections.php">Explore sections</a>
                    </div>
                    <?php if (!$memberships): ?>
                        <div class="empty-state">You have not joined any sections yet.</div>
                    <?php else: ?>
                        <div class="profile-records">
                            <?php foreach ($memberships as $membership): ?>
                                <a class="profile-record" href="section.php?id=<?= (int) $membership['id'] ?>">
                                    <span>
                                        <strong><?= e($membership['name']) ?></strong>
                                        <small><?= e($membership['instructor']) ?> · <?= e($membership['location']) ?></small>
                                    </span>
                                    <span class="text-link">View schedule</span>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </section>

                <section class="profile-list" id="bookings">
                    <div class="schedule-heading">
                        <div>
                            <p class="eyebrow">Reservations</p>
                            <h2>My bookings (<?= $bookingsTotal ?>)</h2>
                        </div>
                    </div>

                    <form method="get" class="form-grid profile-filter">
                        <label class="form-group">
                            <span class="form-label">From</span>
                            <input type="date" name="from" class="form-input" value="<?= e($fromInput) ?>">
                        </label>
                        <label class="form-group">
                            <span class="form-label">To</span>
                            <input type="date" name="to" class="form-input" value="<?= e($toInput) ?>">
                        </label>
                        <div class="form-group span-2">
                            <button type="submit" class="btn btn-outline-navy">Filter</button>
                            &nbsp;<a class="text-link" href="profile.php#bookings">Reset</a>
                        </div>
                    </form>

                    <?php if (!$bookings): ?>
                        <div class="empty-state">Your class bookings will appear here.</div>
                    <?php else: ?>
                        <div class="profile-records">
                            <?php foreach ($bookings as $booking): ?>
                                <?php $isUpcoming = strtotime($booking['starts_at']) > time(); ?>
                                <article class="profile-record" data-booking-id="<?= (int) $booking['id'] ?>">
                                    <span>
                                        <strong>#<?= (int) $booking['id'] ?> · <?= e($booking['section_name']) ?></strong>
                                        <small><?= e(date('D, d M Y · H:i', strtotime($booking['starts_at']))) ?> · <?= e($booking['location']) ?> · <?= e($booking['instructor']) ?></small>
                                    </span>
                                    <span class="booking-record-actions">
                                        <span class="booking-status <?= $booking['status'] === 'booked' ? 'is-booked' : 'is-cancelled' ?>">
                                            <?= $booking['status'] === 'booked' ? 'Confirmed' : 'Cancelled' ?>
                                        </span>
                                        <?php if ($booking['status'] === 'booked' && $isUpcoming): ?>
                                            <form action="enroll.php" method="post" class="js-enroll-form" data-kind="profile-booking">
                                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                <input type="hidden" name="action" value="cancel_class">
                                                <input type="hidden" name="section_id" value="<?= (int) $booking['section_id'] ?>">
                                                <input type="hidden" name="session_id" value="<?= (int) $booking['session_id'] ?>">
                                                <button type="submit" class="text-link">Cancel</button>
                                            </form>
                                        <?php endif; ?>
                                    </span>
                                </article>
                            <?php endforeach; ?>
                        </div>
                        <?= render_pagination($bookingsPage, $bookingsTotalPages, ['from' => $fromInput, 'to' => $toInput], 'profile.php') ?>
                    <?php endif; ?>
                </section>

                <form action="logout.php" method="post" class="profile-logout">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <button type="submit" class="btn btn-outline-navy">Log out</button>
                </form>
            </div>
        </main>
<?php require __DIR__ . '/includes/footer.php'; ?>
