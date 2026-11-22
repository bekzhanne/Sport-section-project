<?php
require __DIR__ . '/includes/session.php';
require __DIR__ . '/includes/catalog.php';

$slug = $_GET['slug'] ?? '';
$instructor = null;
if (is_string($slug) && preg_match('/^[a-z0-9-]{1,80}$/', $slug)) {
    $stmt = db()->prepare('SELECT id, slug, name, specialty, bio FROM instructors WHERE slug = ? AND is_active = 1');
    $stmt->execute([$slug]);
    $instructor = $stmt->fetch() ?: null;
}

$sections = [];
$upcoming = [];
if ($instructor) {
    $userId = (int) (current_user()['id'] ?? 0);
    $sections = list_sections(['instructor_id' => (int) $instructor['id'], 'per_page' => CATALOG_MAX_PER_PAGE], $userId)['items'];

    // Next classes across all of this instructor's active sections, with places left.
    $upcomingStmt = db()->prepare(
        "SELECT cs.id, cs.starts_at, cs.capacity, s.id AS section_id, s.name AS section_name,
                COALESCE(v.name, s.location) AS location,
                cs.capacity - COALESCE(b.booked, 0) AS places_left
         FROM class_sessions cs
         JOIN sports_sections s ON s.id = cs.section_id
         LEFT JOIN venues v ON v.id = s.venue_id
         LEFT JOIN (
             SELECT session_id, COUNT(*) AS booked FROM class_bookings WHERE status = 'booked' GROUP BY session_id
         ) b ON b.session_id = cs.id
         WHERE s.instructor_id = ? AND s.is_active = 1 AND cs.is_active = 1 AND cs.starts_at > NOW()
         ORDER BY cs.starts_at
         LIMIT 6"
    );
    $upcomingStmt->execute([$instructor['id']]);
    $upcoming = $upcomingStmt->fetchAll();
} else {
    http_response_code(404);
}

$pageTitle = ($instructor ? $instructor['name'] : 'Instructor not found') . ' · KBTU culturist';
require __DIR__ . '/includes/header.php';
?>
        <main class="catalog-section">
            <div class="container">
                <a class="back-link" href="<?= e(url('instructors.php')) ?>">← All instructors</a>

                <?php if (!$instructor): ?>
                    <section class="section-detail not-found">
                        <p class="eyebrow">Error 404</p>
                        <h1>Instructor not found</h1>
                        <p class="section-detail-description">This instructor profile does not exist or is no longer active.</p>
                        <a class="btn btn-navy" href="<?= e(url('instructors.php')) ?>">See all instructors</a>
                    </section>
                <?php else: ?>
                    <section class="section-detail instructor-profile">
                        <span class="instructor-avatar is-large" aria-hidden="true"><?= e(person_initials($instructor['name'])) ?></span>
                        <div class="section-detail-main">
                            <p class="eyebrow"><?= e($instructor['specialty'] !== '' ? $instructor['specialty'] : 'Instructor') ?></p>
                            <h1><?= e($instructor['name']) ?></h1>
                            <p class="section-detail-description"><?= e($instructor['bio'] !== '' ? $instructor['bio'] : 'Instructor at KBTU culturist.') ?></p>
                            <dl class="section-card-meta detail-meta">
                                <div><dt>Sections</dt><dd><?= count($sections) ?></dd></div>
                                <div><dt>Active members</dt><dd><?= array_sum(array_column($sections, 'active_members')) ?></dd></div>
                                <div><dt>Upcoming classes</dt><dd><?= count($upcoming) ?><?= count($upcoming) === 6 ? '+' : '' ?></dd></div>
                            </dl>
                            <?php if ($sections): ?>
                                <a class="btn btn-navy" href="<?= e(url('sections.php?instructor_id=' . (int) $instructor['id'])) ?>">Find in the catalog</a>
                            <?php endif; ?>
                        </div>
                    </section>

                    <section class="schedule-section">
                        <div class="schedule-heading">
                            <div>
                                <p class="eyebrow">Coached by <?= e($instructor['name']) ?></p>
                                <h2>Sections</h2>
                            </div>
                        </div>
                        <?php if (!$sections): ?>
                            <div class="empty-state">This instructor has no active sections right now.</div>
                        <?php else: ?>
                            <div class="section-grid">
                                <?php foreach ($sections as $section): ?>
                                    <article class="section-card">
                                        <div class="section-card-body">
                                            <p class="section-card-label">KBTU Sports</p>
                                            <h3 class="section-card-title"><?= e($section['name']) ?></h3>
                                            <p><?= e($section['description']) ?></p>
                                            <dl class="section-card-meta">
                                                <div><dt>Location</dt><dd><?= e($section['location']) ?></dd></div>
                                                <div><dt>Places</dt><dd><?= $section['available_places'] ?> available</dd></div>
                                            </dl>
                                        </div>
                                        <a class="btn btn-navy section-card-link" href="<?= e(url('section.php?id=' . $section['id'])) ?>">
                                            <?= $section['has_membership'] ? 'View schedule' : 'View details' ?>
                                        </a>
                                    </article>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </section>

                    <section class="schedule-section">
                        <div class="schedule-heading">
                            <div>
                                <p class="eyebrow">Upcoming activities</p>
                                <h2>Next classes</h2>
                            </div>
                        </div>
                        <?php if (!$upcoming): ?>
                            <div class="empty-state">No upcoming classes are scheduled yet.</div>
                        <?php else: ?>
                            <div class="schedule-list">
                                <?php foreach ($upcoming as $class): ?>
                                    <?php $placesLeft = max(0, (int) $class['places_left']); ?>
                                    <article class="schedule-card">
                                        <div>
                                            <time datetime="<?= e(date(DATE_ATOM, strtotime($class['starts_at']))) ?>"><?= e(date('D, d M Y · H:i', strtotime($class['starts_at']))) ?></time>
                                            <p><?= e($class['section_name']) ?> · <?= e($class['location']) ?> · <?= $placesLeft ?> <?= $placesLeft === 1 ? 'place' : 'places' ?> left</p>
                                        </div>
                                        <a class="btn btn-outline-navy" href="<?= e(url('section.php?id=' . (int) $class['section_id'])) ?>">Book on section page</a>
                                    </article>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </section>
                <?php endif; ?>
            </div>
        </main>
<?php require __DIR__ . '/includes/footer.php'; ?>
