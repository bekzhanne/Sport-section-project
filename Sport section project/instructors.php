<?php
require __DIR__ . '/includes/session.php';
require __DIR__ . '/includes/catalog.php';

// Active instructors with how many active sections they lead and how many members those have.
$instructors = db()->query(
    "SELECT i.id, i.slug, i.name, i.specialty, i.bio,
            COUNT(s.id) AS section_count,
            COALESCE(SUM(m.active_members), 0) AS member_count,
            GROUP_CONCAT(s.name ORDER BY s.name SEPARATOR ', ') AS section_names
     FROM instructors i
     LEFT JOIN sports_sections s ON s.instructor_id = i.id AND s.is_active = 1
     LEFT JOIN (
         SELECT section_id, COUNT(*) AS active_members
         FROM section_memberships
         WHERE status = 'active'
         GROUP BY section_id
     ) m ON m.section_id = s.id
     WHERE i.is_active = 1
     GROUP BY i.id, i.slug, i.name, i.specialty, i.bio
     ORDER BY i.name"
)->fetchAll();

$pageTitle = 'Instructors · KBTU culturist';
require __DIR__ . '/includes/header.php';
?>
        <main class="catalog-section">
            <div class="container">
                <div class="catalog-heading">
                    <p class="eyebrow">Guided plan for your progression</p>
                    <h1 class="section-title">Instructors</h1>
                    <p>Meet the coaches behind every KBTU culturist section and find the one who fits your goals.</p>
                </div>

                <?php if (!$instructors): ?>
                    <div class="empty-state">No instructors have been added yet.</div>
                <?php else: ?>
                    <div class="section-grid instructor-grid">
                        <?php foreach ($instructors as $instructor): ?>
                            <?php $profileUrl = url('instructor.php?slug=' . rawurlencode($instructor['slug'])); ?>
                            <article class="section-card instructor-card">
                                <div class="section-card-body">
                                    <div class="instructor-card-head">
                                        <span class="instructor-avatar" aria-hidden="true"><?= e(person_initials($instructor['name'])) ?></span>
                                        <div>
                                            <h2><a href="<?= e($profileUrl) ?>"><?= e($instructor['name']) ?></a></h2>
                                            <?php if ($instructor['specialty'] !== ''): ?><p class="section-card-label"><?= e($instructor['specialty']) ?></p><?php endif; ?>
                                        </div>
                                    </div>
                                    <p><?= e($instructor['bio'] !== '' ? $instructor['bio'] : 'Instructor at KBTU culturist.') ?></p>
                                    <dl class="section-card-meta">
                                        <div><dt>Sections</dt><dd><?= e($instructor['section_names'] ?? '—') ?></dd></div>
                                        <div><dt>Active members</dt><dd><?= (int) $instructor['member_count'] ?></dd></div>
                                    </dl>
                                </div>
                                <a class="btn btn-navy section-card-link" href="<?= e($profileUrl) ?>">View profile</a>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </main>
<?php require __DIR__ . '/includes/footer.php'; ?>
