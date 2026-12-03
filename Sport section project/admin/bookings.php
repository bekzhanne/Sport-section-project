<?php
require __DIR__ . '/../includes/session.php';
require __DIR__ . '/../includes/db.php';
require __DIR__ . '/../includes/pagination.php';

require_admin();

const ADMIN_BOOKINGS_PER_PAGE = 20;

// Separate page numbers for the two tables so paging one does not reset the other.
$membershipPage = max(1, (int) (filter_input(INPUT_GET, 'mpage', FILTER_VALIDATE_INT) ?: 1));
$bookingPage = max(1, (int) (filter_input(INPUT_GET, 'bpage', FILTER_VALIDATE_INT) ?: 1));

$membershipTotal = (int) db()->query("SELECT COUNT(*) FROM section_memberships WHERE status = 'active'")->fetchColumn();
$membershipTotalPages = total_pages($membershipTotal, ADMIN_BOOKINGS_PER_PAGE);
$membershipPage = min($membershipPage, max(1, $membershipTotalPages));
$membershipOffset = ($membershipPage - 1) * ADMIN_BOOKINGS_PER_PAGE;

$membershipsStmt = db()->prepare(
    "SELECT m.id, u.name AS user_name, u.email, s.name AS section_name, m.joined_at
     FROM section_memberships m
     INNER JOIN users u ON u.id = m.user_id
     INNER JOIN sports_sections s ON s.id = m.section_id
     WHERE m.status = 'active'
     ORDER BY m.joined_at DESC
     LIMIT " . ADMIN_BOOKINGS_PER_PAGE . " OFFSET $membershipOffset"
);
$membershipsStmt->execute();
$memberships = $membershipsStmt->fetchAll();

$bookingTotal = (int) db()->query('SELECT COUNT(*) FROM class_bookings')->fetchColumn();
$bookingTotalPages = total_pages($bookingTotal, ADMIN_BOOKINGS_PER_PAGE);
$bookingPage = min($bookingPage, max(1, $bookingTotalPages));
$bookingOffset = ($bookingPage - 1) * ADMIN_BOOKINGS_PER_PAGE;

$bookingsStmt = db()->prepare(
    "SELECT b.id, b.status, u.name AS user_name, u.email, s.name AS section_name, cs.starts_at
     FROM class_bookings b
     INNER JOIN users u ON u.id = b.user_id
     INNER JOIN class_sessions cs ON cs.id = b.session_id
     INNER JOIN sports_sections s ON s.id = cs.section_id
     ORDER BY cs.starts_at DESC
     LIMIT " . ADMIN_BOOKINGS_PER_PAGE . " OFFSET $bookingOffset"
);
$bookingsStmt->execute();
$bookings = $bookingsStmt->fetchAll();

// Q7: confirmed vs. cancelled bookings per week of the class date (TEAM_PLAN.md §6). This is the
// current state of bookings (SUM(CASE ...) over class_bookings.status), not a log of cancel events.
$weeklyStmt = db()->query(
    "SELECT YEARWEEK(cs.starts_at, 3) AS year_week,
            MIN(DATE(cs.starts_at)) AS week_start,
            SUM(CASE WHEN b.status = 'booked' THEN 1 ELSE 0 END) AS confirmed,
            SUM(CASE WHEN b.status = 'cancelled' THEN 1 ELSE 0 END) AS cancelled
     FROM class_bookings b
     INNER JOIN class_sessions cs ON cs.id = b.session_id
     GROUP BY YEARWEEK(cs.starts_at, 3)
     ORDER BY year_week DESC
     LIMIT 12"
);
$weeklyBookings = $weeklyStmt->fetchAll();

$messages = [
    'cancelled'        => ['success', 'Cancelled.'],
    'invalid_request'  => ['error', 'The request could not be completed. Please try again.'],
];
$notice = $messages[$_GET['status'] ?? ''] ?? null;

$adminActive = 'bookings';
$pageTitle = 'Bookings · KBTU culturist';
require __DIR__ . '/../includes/header.php';
?>
        <main class="admin-section">
            <div class="container">
                <div class="catalog-heading">
                    <p class="eyebrow">Admin</p>
                    <h1 class="section-title">Bookings</h1>
                </div>

                <?php require __DIR__ . '/_nav.php'; ?>

                <?php if ($notice): ?>
                    <div class="form-alert <?= e($notice[0]) ?>" role="status"><?= e($notice[1]) ?></div>
                <?php endif; ?>

                <div class="admin-card">
                    <h2>Q7 · Bookings by week of class date</h2>
                    <p class="form-optional">Bookings + classes + sections. SQL: JOIN, SUM(CASE …), GROUP BY week. Shows the current confirmed/cancelled state, most recent weeks first.</p>
                    <?php if (!$weeklyBookings): ?>
                        <div class="empty-state">No bookings yet.</div>
                    <?php else: ?>
                        <div class="table-scroll">
                            <table class="admin-table">
                                <thead>
                                    <tr><th>Week of</th><th>Confirmed</th><th>Cancelled</th><th>Total</th></tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($weeklyBookings as $week): ?>
                                        <tr>
                                            <td><?= e(date('d.m.Y', strtotime($week['week_start']))) ?></td>
                                            <td><?= (int) $week['confirmed'] ?></td>
                                            <td><?= (int) $week['cancelled'] ?></td>
                                            <td><?= (int) $week['confirmed'] + (int) $week['cancelled'] ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="admin-card">
                    <h2>Section memberships (<?= $membershipTotal ?>)</h2>
                    <?php if (!$memberships): ?>
                        <div class="empty-state">No active memberships.</div>
                    <?php else: ?>
                        <div class="table-scroll">
                            <table class="admin-table">
                                <thead>
                                    <tr>
                                        <th>User</th>
                                        <th>Section</th>
                                        <th>Joined</th>
                                        <th></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($memberships as $m): ?>
                                        <tr>
                                            <td><?= e($m['user_name']) ?> <span class="form-optional">(<?= e($m['email']) ?>)</span></td>
                                            <td><?= e($m['section_name']) ?></td>
                                            <td><?= e(date('d.m.Y', strtotime($m['joined_at']))) ?></td>
                                            <td>
                                                <form action="booking_cancel.php" method="post" class="inline-delete">
                                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                    <input type="hidden" name="type" value="membership">
                                                    <input type="hidden" name="id" value="<?= (int) $m['id'] ?>">
                                                    <button type="submit" class="link-button">Remove</button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <?= render_pagination($membershipPage, $membershipTotalPages, ['bpage' => $bookingPage > 1 ? $bookingPage : null], 'bookings.php', '', 'mpage') ?>
                    <?php endif; ?>
                </div>

                <div class="admin-card">
                    <h2>Class bookings (<?= $bookingTotal ?>)</h2>
                    <?php if (!$bookings): ?>
                        <div class="empty-state">No class bookings yet.</div>
                    <?php else: ?>
                        <div class="table-scroll">
                            <table class="admin-table">
                                <thead>
                                    <tr>
                                        <th>User</th>
                                        <th>Section</th>
                                        <th>Class time</th>
                                        <th>Status</th>
                                        <th></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($bookings as $b): ?>
                                        <tr>
                                            <td><?= e($b['user_name']) ?> <span class="form-optional">(<?= e($b['email']) ?>)</span></td>
                                            <td><?= e($b['section_name']) ?></td>
                                            <td><?= e(date('D, d M Y · H:i', strtotime($b['starts_at']))) ?></td>
                                            <td><span class="status-pill <?= $b['status'] === 'booked' ? 'is-booked' : 'is-cancelled' ?>"><?= $b['status'] === 'booked' ? 'Confirmed' : 'Cancelled' ?></span></td>
                                            <td>
                                                <?php if ($b['status'] === 'booked'): ?>
                                                    <form action="booking_cancel.php" method="post" class="inline-delete">
                                                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                        <input type="hidden" name="type" value="booking">
                                                        <input type="hidden" name="id" value="<?= (int) $b['id'] ?>">
                                                        <button type="submit" class="link-button">Cancel</button>
                                                    </form>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <?= render_pagination($bookingPage, $bookingTotalPages, ['mpage' => $membershipPage > 1 ? $membershipPage : null], 'bookings.php', '', 'bpage') ?>
                    <?php endif; ?>
                </div>
            </div>
        </main>
<?php require __DIR__ . '/../includes/footer.php'; ?>
