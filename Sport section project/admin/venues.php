<?php
require __DIR__ . '/../includes/session.php';
require __DIR__ . '/../includes/admin_helpers.php';
require __DIR__ . '/../includes/pagination.php';

require_admin();

const ADMIN_VENUES_PER_PAGE = 10;

$stateFilter = $_GET['state'] ?? '';
$stateFilter = in_array($stateFilter, ['active', 'inactive'], true) ? $stateFilter : '';
$where = match ($stateFilter) {
    'active'   => 'WHERE v.is_active = 1',
    'inactive' => 'WHERE v.is_active = 0',
    default    => '',
};

$total = (int) db()->query("SELECT COUNT(*) FROM venues v $where")->fetchColumn();
$totalPages = total_pages($total, ADMIN_VENUES_PER_PAGE);
$page = min(query_page(), max(1, $totalPages));
$offset = ($page - 1) * ADMIN_VENUES_PER_PAGE;

// Section count comes from a correlated subquery, so the list needs no GROUP BY.
$venues = db()->query(
    "SELECT v.id, v.name, v.address, v.is_active,
            (SELECT COUNT(*) FROM sports_sections s WHERE s.venue_id = v.id) AS section_count
     FROM venues v
     $where
     ORDER BY v.name
     LIMIT " . ADMIN_VENUES_PER_PAGE . " OFFSET $offset"
)->fetchAll();

$inUseCount = filter_input(INPUT_GET, 'count', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
$notice = admin_notice([
    'created'         => ['success', 'Gym added.'],
    'updated'         => ['success', 'Gym updated.'],
    'deleted'         => ['success', 'Gym deleted.'],
    'in_use'          => ['error', 'This gym is still used by ' . ($inUseCount ?: 'one or more') . ' section(s), so it cannot be deleted. Move those sections to another gym first, or deactivate this one instead.'],
    'invalid_request' => ['error', 'The request could not be completed. Please try again.'],
    'not_found'       => ['error', 'That gym no longer exists.'],
]);

$adminActive = 'venues';
$pageTitle = 'Manage gyms · KBTU culturist';
require __DIR__ . '/../includes/header.php';
?>
        <main class="admin-section">
            <div class="container">
                <div class="catalog-heading">
                    <p class="eyebrow">Admin</p>
                    <h1 class="section-title">Gyms</h1>
                </div>

                <?php require __DIR__ . '/_nav.php'; ?>

                <?php if ($notice): ?>
                    <div class="form-alert <?= e($notice[0]) ?>" role="status"><?= e($notice[1]) ?></div>
                <?php endif; ?>

                <div class="admin-card">
                    <div class="page-actions">
                        <h2>Gyms (<?= $total ?>)</h2>
                        <a href="venue_form.php" class="btn btn-navy">Add gym</a>
                    </div>

                    <nav class="admin-filter" aria-label="Filter by status">
                        <?php foreach (['' => 'All', 'active' => 'Active', 'inactive' => 'Inactive'] as $value => $label): ?>
                            <a href="venues.php<?= $value !== '' ? '?state=' . e($value) : '' ?>" class="<?= $stateFilter === $value ? 'is-active' : '' ?>"<?= $stateFilter === $value ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
                        <?php endforeach; ?>
                    </nav>

                    <?php if (!$venues): ?>
                        <div class="empty-state">No gyms here yet.</div>
                    <?php else: ?>
                        <div class="table-scroll">
                            <table class="admin-table">
                                <thead>
                                    <tr>
                                        <th>Name</th>
                                        <th>Address</th>
                                        <th>Sections</th>
                                        <th>Status</th>
                                        <th></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($venues as $venue): ?>
                                        <?php $sectionCount = (int) $venue['section_count']; ?>
                                        <tr>
                                            <td><?= e($venue['name']) ?></td>
                                            <td><?= e($venue['address'] !== '' ? $venue['address'] : '—') ?></td>
                                            <td><?= $sectionCount ?></td>
                                            <td><span class="status-pill <?= $venue['is_active'] ? 'is-active' : 'is-inactive' ?>"><?= $venue['is_active'] ? 'Active' : 'Inactive' ?></span></td>
                                            <td>
                                                <?php if ($venue['is_active']): ?>
                                                    <a class="text-link" href="<?= e(url('gyms.php#gym-' . (int) $venue['id'])) ?>" target="_blank" rel="noopener">View</a>
                                                    &nbsp;·&nbsp;
                                                <?php endif; ?>
                                                <a class="text-link" href="venue_form.php?id=<?= (int) $venue['id'] ?>">Edit</a>
                                                &nbsp;·&nbsp;
                                                <form action="venue_delete.php" method="post" class="inline-delete" onsubmit="return confirm(<?= e(json_encode($sectionCount > 0
                                                    ? 'This gym is used by ' . $sectionCount . ' section(s) and cannot be deleted while in use. Try anyway?'
                                                    : 'Delete this gym? This cannot be undone.')) ?>);">
                                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                    <input type="hidden" name="id" value="<?= (int) $venue['id'] ?>">
                                                    <button type="submit" class="link-button">Delete</button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <?= render_pagination($page, $totalPages, ['state' => $stateFilter], 'venues.php') ?>
                    <?php endif; ?>
                </div>
            </div>
        </main>
<?php require __DIR__ . '/../includes/footer.php'; ?>
