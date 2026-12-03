<?php
require __DIR__ . '/includes/session.php';
require __DIR__ . '/includes/catalog.php';

$venues = db()->query('SELECT id, name, address, description FROM venues WHERE is_active = 1 ORDER BY name')->fetchAll();

// All active sections grouped by venue for the "what trains here" lists.
$sectionsByVenue = [];
$rows = db()->query(
    'SELECT s.id, s.name, s.venue_id, COALESCE(i.name, s.instructor) AS instructor
     FROM sports_sections s
     LEFT JOIN instructors i ON i.id = s.instructor_id
     WHERE s.is_active = 1 AND s.venue_id IS NOT NULL
     ORDER BY s.name'
)->fetchAll();
foreach ($rows as $row) {
    $sectionsByVenue[(int) $row['venue_id']][] = $row;
}

$pageTitle = 'Gyms · KBTU culturist';
require __DIR__ . '/includes/header.php';
?>
        <main class="catalog-section">
            <div class="container">
                <div class="catalog-heading">
                    <p class="eyebrow">For independent achievement</p>
                    <h1 class="section-title">Gyms</h1>
                    <p>Halls, studios, courts, and the pool where KBTU culturist sections train. <a class="text-link" href="<?= e(url('contacts.php')) ?>">How to get there</a></p>
                </div>

                <?php if (!$venues): ?>
                    <div class="empty-state">No gyms have been added yet.</div>
                <?php else: ?>
                    <div class="section-grid">
                        <?php foreach ($venues as $venue): ?>
                            <?php $venueSections = $sectionsByVenue[(int) $venue['id']] ?? []; ?>
                            <article class="section-card" id="gym-<?= (int) $venue['id'] ?>">
                                <div class="section-card-body">
                                    <p class="section-card-label"><?= e($venue['address'] !== '' ? $venue['address'] : 'KBTU campus') ?></p>
                                    <h2><?= e($venue['name']) ?></h2>
                                    <p><?= e($venue['description']) ?></p>
                                    <dl class="section-card-meta">
                                        <?php if (!$venueSections): ?>
                                            <div><dt>Sections</dt><dd>None yet</dd></div>
                                        <?php endif; ?>
                                        <?php foreach ($venueSections as $section): ?>
                                            <div>
                                                <dt><a class="text-link" href="<?= e(url('section.php?id=' . (int) $section['id'])) ?>"><?= e($section['name']) ?></a></dt>
                                                <dd><?= e($section['instructor']) ?></dd>
                                            </div>
                                        <?php endforeach; ?>
                                    </dl>
                                </div>
                                <?php if ($venueSections): ?>
                                    <a class="btn btn-navy section-card-link" href="<?= e(url('sections.php?venue_id=' . (int) $venue['id'])) ?>">Sections here</a>
                                <?php endif; ?>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </main>
<?php require __DIR__ . '/includes/footer.php'; ?>
