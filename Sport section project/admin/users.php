<?php
require __DIR__ . '/../includes/session.php';
require __DIR__ . '/../includes/db.php';
require __DIR__ . '/../includes/pagination.php';

require_admin();

const ADMIN_USERS_PER_PAGE = 20;

// Q6: members without any upcoming confirmed booking (TEAM_PLAN.md §6). Scoped to users who hold
// at least one active membership — a user who never joined anything is not an interesting result.
$filter = $_GET['filter'] ?? '';
$filter = in_array($filter, ['no_upcoming_bookings'], true) ? $filter : '';

$q = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
$where = [];
$params = [];
if ($q !== '' && mb_strlen($q) <= 100) {
    $where[] = '(u.name LIKE ? OR u.email LIKE ?)';
    $like = '%' . addcslashes($q, '%_\\') . '%';
    array_push($params, $like, $like);
}
if ($filter === 'no_upcoming_bookings') {
    $where[] = "EXISTS (SELECT 1 FROM section_memberships m2 WHERE m2.user_id = u.id AND m2.status = 'active')";
    $where[] = "NOT EXISTS (
        SELECT 1 FROM class_bookings b
        INNER JOIN class_sessions cs ON cs.id = b.session_id
        WHERE b.user_id = u.id AND b.status = 'booked' AND cs.starts_at > NOW()
    )";
}
$whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';

$countStmt = db()->prepare("SELECT COUNT(*) FROM users u $whereSql");
$countStmt->execute($params);
$total = (int) $countStmt->fetchColumn();
$totalPages = total_pages($total, ADMIN_USERS_PER_PAGE);
$page = min(query_page(), max(1, $totalPages));
$offset = ($page - 1) * ADMIN_USERS_PER_PAGE;

$stmt = db()->prepare(
    "SELECT u.id, u.name, u.email, u.phone, u.is_admin, u.created_at,
            COUNT(DISTINCT CASE WHEN m.status = 'active' THEN m.id END) AS active_sections
     FROM users u
     LEFT JOIN section_memberships m ON m.user_id = u.id
     $whereSql
     GROUP BY u.id
     ORDER BY u.created_at DESC
     LIMIT " . ADMIN_USERS_PER_PAGE . " OFFSET $offset"
);
$stmt->execute($params);
$users = $stmt->fetchAll();

$adminActive = 'users';
$pageTitle = 'Users · KBTU culturist';
require __DIR__ . '/../includes/header.php';
?>
        <main class="admin-section">
            <div class="container">
                <div class="catalog-heading">
                    <p class="eyebrow">Admin</p>
                    <h1 class="section-title">Users</h1>
                </div>

                <?php require __DIR__ . '/_nav.php'; ?>

                <div class="admin-card">
                    <h2>All users (<?= $total ?>)</h2>

                    <form method="get" class="form-grid">
                        <label class="form-group">
                            <span class="form-label">Search name or email</span>
                            <input type="search" name="q" class="form-input" value="<?= e($q) ?>" maxlength="100">
                        </label>
                        <?php if ($filter !== ''): ?><input type="hidden" name="filter" value="<?= e($filter) ?>"><?php endif; ?>
                        <div class="form-group span-2">
                            <button type="submit" class="btn btn-outline-navy">Search</button>
                            &nbsp;<a class="text-link" href="users.php<?= $filter !== '' ? '?filter=' . e($filter) : '' ?>">Reset</a>
                        </div>
                    </form>

                    <nav class="admin-filter" aria-label="Filter by booking status">
                        <?php foreach (['' => 'All', 'no_upcoming_bookings' => 'Q6 · No upcoming bookings'] as $value => $label): ?>
                            <?php $navParams = array_filter(['filter' => $value, 'q' => $q]); ?>
                            <a href="users.php<?= $navParams ? '?' . http_build_query($navParams) : '' ?>" class="<?= $filter === $value ? 'is-active' : '' ?>"<?= $filter === $value ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
                        <?php endforeach; ?>
                    </nav>

                    <?php if (!$users): ?>
                        <div class="empty-state">No users match this filter.</div>
                    <?php else: ?>
                        <div class="table-scroll">
                            <table class="admin-table">
                                <thead>
                                    <tr>
                                        <th>Name</th>
                                        <th>Email</th>
                                        <th>Phone</th>
                                        <th>Active sections</th>
                                        <th>Joined</th>
                                        <th>Role</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($users as $u): ?>
                                        <tr>
                                            <td><?= e($u['name']) ?></td>
                                            <td><?= e($u['email']) ?></td>
                                            <td><?= e($u['phone'] ?: '—') ?></td>
                                            <td><?= (int) $u['active_sections'] ?></td>
                                            <td><?= e(date('d.m.Y', strtotime($u['created_at']))) ?></td>
                                            <td><?= $u['is_admin'] ? '<span class="status-pill is-admin">Admin</span>' : '—' ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <?= render_pagination($page, $totalPages, ['filter' => $filter, 'q' => $q], 'users.php') ?>
                    <?php endif; ?>
                </div>
            </div>
        </main>
<?php require __DIR__ . '/../includes/footer.php'; ?>
