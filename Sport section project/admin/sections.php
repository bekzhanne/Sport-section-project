<?php
require __DIR__ . '/../includes/session.php';
require __DIR__ . '/../includes/db.php';

require_admin();

// Instructor and gym names come from the linked rows (the old text columns are only a fallback);
// member counts come from a pre-aggregated subquery, so the joins never multiply rows.
$stmt = db()->query(
    "SELECT s.id, s.name, s.capacity, s.is_active,
            s.instructor_id, COALESCE(i.name, s.instructor) AS instructor_name, i.is_active AS instructor_active,
            s.venue_id, COALESCE(v.name, s.location) AS venue_name, v.is_active AS venue_active,
            COALESCE(m.active_members, 0) AS active_members
     FROM sports_sections s
     LEFT JOIN instructors i ON i.id = s.instructor_id
     LEFT JOIN venues v ON v.id = s.venue_id
     LEFT JOIN (
         SELECT section_id, COUNT(*) AS active_members
         FROM section_memberships
         WHERE status = 'active'
         GROUP BY section_id
     ) m ON m.section_id = s.id
     ORDER BY s.name"
);
$sections = $stmt->fetchAll();

$messages = [
    'created'         => ['success', 'Section created.'],
    'updated'         => ['success', 'Section updated.'],
    'deleted'         => ['success', 'Section deleted.'],
    'invalid_request' => ['error', 'The request could not be completed. Please try again.'],
    'not_found'       => ['error', 'That section no longer exists.'],
];
$status = $_GET['status'] ?? '';
$notice = is_string($status) ? ($messages[$status] ?? null) : null;

$adminActive = 'sections';
$pageTitle = 'Manage sections · KBTU culturist';
require __DIR__ . '/../includes/header.php';
?>
        <main class="admin-section">
            <div class="container">
                <div class="catalog-heading">
                    <p class="eyebrow">Admin</p>
                    <h1 class="section-title">Sections</h1>
                </div>

                <?php require __DIR__ . '/_nav.php'; ?>

                <?php if ($notice): ?>
                    <div class="form-alert <?= e($notice[0]) ?>" role="status"><?= e($notice[1]) ?></div>
                <?php endif; ?>

                <div class="admin-card">
                    <div class="page-actions">
                        <h2>All sections</h2>
                        <a href="section_form.php" class="btn btn-navy">Add new section</a>
                    </div>

                    <?php if (!$sections): ?>
                        <div class="empty-state">No sections yet.</div>
                    <?php else: ?>
                        <div class="table-scroll">
                            <table class="admin-table">
                                <thead>
                                    <tr>
                                        <th>Name</th>
                                        <th>Instructor</th>
                                        <th>Gym</th>
                                        <th>Members</th>
                                        <th>Status</th>
                                        <th></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($sections as $section): ?>
                                        <tr>
                                            <td><?= e($section['name']) ?></td>
                                            <td>
                                                <?= e($section['instructor_name']) ?>
                                                <?php if ($section['instructor_id'] === null): ?><span class="form-optional">(not linked — edit to choose)</span><?php elseif (!$section['instructor_active']): ?><span class="form-optional">(inactive)</span><?php endif; ?>
                                            </td>
                                            <td>
                                                <?= e($section['venue_name']) ?>
                                                <?php if ($section['venue_id'] === null): ?><span class="form-optional">(not linked — edit to choose)</span><?php elseif (!$section['venue_active']): ?><span class="form-optional">(inactive)</span><?php endif; ?>
                                            </td>
                                            <td><?= (int) $section['active_members'] ?> / <?= (int) $section['capacity'] ?></td>
                                            <td><span class="status-pill <?= $section['is_active'] ? 'is-active' : 'is-inactive' ?>"><?= $section['is_active'] ? 'Active' : 'Inactive' ?></span></td>
                                            <td>
                                                <a class="text-link" href="sessions.php?section_id=<?= (int) $section['id'] ?>">Classes</a>
                                                &nbsp;·&nbsp;
                                                <a class="text-link" href="section_form.php?id=<?= (int) $section['id'] ?>">Edit</a>
                                                &nbsp;·&nbsp;
                                                <form action="section_delete.php" method="post" class="inline-delete" onsubmit="return confirm('Delete this section? This also removes its class sessions and bookings.');">
                                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                    <input type="hidden" name="id" value="<?= (int) $section['id'] ?>">
                                                    <button type="submit" class="link-button">Delete</button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </main>
<?php require __DIR__ . '/../includes/footer.php'; ?>
