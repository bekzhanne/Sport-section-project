<?php
require __DIR__ . '/../includes/session.php';
require __DIR__ . '/../includes/admin_helpers.php';
require __DIR__ . '/../includes/pagination.php';

require_admin();

const ADMIN_INSTRUCTORS_PER_PAGE = 10;

$stateFilter = $_GET['state'] ?? '';
$stateFilter = in_array($stateFilter, ['active', 'inactive'], true) ? $stateFilter : '';
$where = match ($stateFilter) {
    'active'   => 'WHERE i.is_active = 1',
    'inactive' => 'WHERE i.is_active = 0',
    default    => '',
};

$total = (int) db()->query("SELECT COUNT(*) FROM instructors i $where")->fetchColumn();
$totalPages = total_pages($total, ADMIN_INSTRUCTORS_PER_PAGE);
$page = min(query_page(), max(1, $totalPages));
$offset = ($page - 1) * ADMIN_INSTRUCTORS_PER_PAGE;

// Section count comes from a correlated subquery, so the list needs no GROUP BY.
$instructors = db()->query(
    "SELECT i.id, i.slug, i.name, i.specialty, i.is_active,
            (SELECT COUNT(*) FROM sports_sections s WHERE s.instructor_id = i.id) AS section_count
     FROM instructors i
     $where
     ORDER BY i.name
     LIMIT " . ADMIN_INSTRUCTORS_PER_PAGE . " OFFSET $offset"
)->fetchAll();

$inUseCount = filter_input(INPUT_GET, 'count', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
$notice = admin_notice([
    'created'         => ['success', 'Instructor added.'],
    'updated'         => ['success', 'Instructor updated.'],
    'deleted'         => ['success', 'Instructor deleted.'],
    'in_use'          => ['error', 'This instructor still leads ' . ($inUseCount ?: 'one or more') . ' section(s), so it cannot be deleted. Assign another instructor to those sections first, or deactivate this one instead.'],
    'invalid_request' => ['error', 'The request could not be completed. Please try again.'],
    'not_found'       => ['error', 'That instructor no longer exists.'],
]);

$adminActive = 'instructors';
$pageTitle = 'Manage instructors · KBTU culturist';
require __DIR__ . '/../includes/header.php';
?>
        <main class="admin-section">
            <div class="container">
                <div class="catalog-heading">
                    <p class="eyebrow">Admin</p>
                    <h1 class="section-title">Instructors</h1>
                </div>

                <?php require __DIR__ . '/_nav.php'; ?>

                <?php if ($notice): ?>
                    <div class="form-alert <?= e($notice[0]) ?>" role="status"><?= e($notice[1]) ?></div>
                <?php endif; ?>

                <div class="admin-card">
                    <div class="page-actions">
                        <h2>Instructors (<?= $total ?>)</h2>
                        <a href="instructor_form.php" class="btn btn-navy">Add instructor</a>
                    </div>

                    <nav class="admin-filter" aria-label="Filter by status">
                        <?php foreach (['' => 'All', 'active' => 'Active', 'inactive' => 'Inactive'] as $value => $label): ?>
                            <a href="instructors.php<?= $value !== '' ? '?state=' . e($value) : '' ?>" class="<?= $stateFilter === $value ? 'is-active' : '' ?>"<?= $stateFilter === $value ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
                        <?php endforeach; ?>
                    </nav>

                    <?php if (!$instructors): ?>
                        <div class="empty-state">No instructors here yet.</div>
                    <?php else: ?>
                        <div class="table-scroll">
                            <table class="admin-table">
                                <thead>
                                    <tr>
                                        <th>Name</th>
                                        <th>Specialty</th>
                                        <th>Sections</th>
                                        <th>Status</th>
                                        <th></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($instructors as $instructor): ?>
                                        <?php $sectionCount = (int) $instructor['section_count']; ?>
                                        <tr>
                                            <td><?= e($instructor['name']) ?></td>
                                            <td><?= e($instructor['specialty'] !== '' ? $instructor['specialty'] : '—') ?></td>
                                            <td><?= $sectionCount ?></td>
                                            <td><span class="status-pill <?= $instructor['is_active'] ? 'is-active' : 'is-inactive' ?>"><?= $instructor['is_active'] ? 'Active' : 'Inactive' ?></span></td>
                                            <td>
                                                <?php if ($instructor['is_active']): ?>
                                                    <a class="text-link" href="<?= e(url('instructor.php?slug=' . rawurlencode($instructor['slug']))) ?>" target="_blank" rel="noopener">View</a>
                                                    &nbsp;·&nbsp;
                                                <?php endif; ?>
                                                <a class="text-link" href="instructor_form.php?id=<?= (int) $instructor['id'] ?>">Edit</a>
                                                &nbsp;·&nbsp;
                                                <form action="instructor_delete.php" method="post" class="inline-delete" onsubmit="return confirm(<?= e(json_encode($sectionCount > 0
                                                    ? 'This instructor leads ' . $sectionCount . ' section(s) and cannot be deleted while assigned. Try anyway?'
                                                    : 'Delete this instructor? This cannot be undone.')) ?>);">
                                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                    <input type="hidden" name="id" value="<?= (int) $instructor['id'] ?>">
                                                    <button type="submit" class="link-button">Delete</button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <?= render_pagination($page, $totalPages, ['state' => $stateFilter], 'instructors.php') ?>
                    <?php endif; ?>
                </div>
            </div>
        </main>
<?php require __DIR__ . '/../includes/footer.php'; ?>
