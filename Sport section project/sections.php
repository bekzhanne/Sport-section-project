<?php
require __DIR__ . '/includes/session.php';
require __DIR__ . '/includes/catalog.php';
require __DIR__ . '/includes/pagination.php';

$userId = (int) (current_user()['id'] ?? 0);

// The page is fully server-rendered (works without JS); catalog.js then takes over the same form
// and refreshes the results through api/sections.php without reloading.
$filterError = null;
try {
    $filters = parse_catalog_filters($_GET);
} catch (CatalogFilterError $e) {
    $filterError = 'Some filters were invalid and have been reset.';
    $filters = catalog_default_filters();
}

$result = list_sections($filters, $userId);
$sections = $result['items'];
$totalPages = total_pages($result['total'], $result['per_page']);
$instructorOptions = catalog_instructor_options();
$venueOptions = catalog_venue_options();
$hasFilters = $filters['q'] !== '' || $filters['instructor_id'] || $filters['venue_id'] || $filters['available'];
$sortLabels = ['name_asc' => 'Name (A–Z)', 'name_desc' => 'Name (Z–A)', 'available_desc' => 'Most places available'];

$filterQuery = [
    'q'             => $filters['q'],
    'instructor_id' => $filters['instructor_id'],
    'venue_id'      => $filters['venue_id'],
    'available'     => $filters['available'] ? '1' : null,
    'sort'          => $filters['sort'] !== 'name_asc' ? $filters['sort'] : null,
];

$messages = [
    'joined' => ['success', 'You have joined the section. Choose a class from its schedule.'],
    'left' => ['success', 'You have left the section. Future class bookings were cancelled.'],
    'section_full' => ['error', 'This section is full.'],
    'already_member' => ['error', 'You are already a member of this section.'],
    'session_expired' => ['error', 'Your session has expired. Please try again.'],
    'invalid_request' => ['error', 'The request could not be completed. Please try again.'],
    'unavailable' => ['error', 'That section is no longer available.'],
];
$notice = $messages[$_GET['status'] ?? ''] ?? null;
if (!$notice && $filterError) {
    $notice = ['error', $filterError];
}

$pageTitle = 'Sport sections · KBTU culturist';
$pageScripts = ['static/scripts/catalog.js'];
require __DIR__ . '/includes/header.php';
?>
        <main class="catalog-section">
            <div class="container">
                <div class="catalog-heading">
                    <p class="eyebrow">Find your activity</p>
                    <h1 class="section-title">Sport sections</h1>
                    <p>Explore the available sections, check the details, and join the activities that fit your goals.</p>
                </div>

                <?php if ($notice): ?>
                    <div class="form-alert <?= e($notice[0]) ?>" role="status"><?= e($notice[1]) ?></div>
                <?php endif; ?>

                <form method="get" action="<?= e(url('sections.php')) ?>" class="catalog-filters" id="catalog-form" data-api="<?= e(url('api/sections.php')) ?>" role="search">
                    <label class="catalog-filter catalog-filter-search">
                        <span class="form-label">Search</span>
                        <input type="search" name="q" class="form-input" placeholder="Name, instructor, or location" value="<?= e($filters['q']) ?>" maxlength="100" autocomplete="off">
                    </label>
                    <label class="catalog-filter">
                        <span class="form-label">Instructor</span>
                        <select name="instructor_id" class="form-input">
                            <option value="">All instructors</option>
                            <?php foreach ($instructorOptions as $option): ?>
                                <option value="<?= (int) $option['id'] ?>" <?= (int) $option['id'] === $filters['instructor_id'] ? 'selected' : '' ?>><?= e($option['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label class="catalog-filter">
                        <span class="form-label">Gym</span>
                        <select name="venue_id" class="form-input">
                            <option value="">All gyms</option>
                            <?php foreach ($venueOptions as $option): ?>
                                <option value="<?= (int) $option['id'] ?>" <?= (int) $option['id'] === $filters['venue_id'] ? 'selected' : '' ?>><?= e($option['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label class="catalog-filter">
                        <span class="form-label">Sort by</span>
                        <select name="sort" class="form-input">
                            <?php foreach ($sortLabels as $value => $label): ?>
                                <option value="<?= e($value) ?>" <?= $filters['sort'] === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <div class="catalog-filter-actions">
                        <label class="search-checkbox">
                            <input type="checkbox" name="available" value="1" <?= $filters['available'] ? 'checked' : '' ?>>
                            Available only
                        </label>
                        <button type="submit" class="btn btn-navy">Search</button>
                        <a class="text-link catalog-clear" href="<?= e(url('sections.php')) ?>" <?= $hasFilters ? '' : 'hidden' ?>>Clear</a>
                    </div>
                </form>

                <p class="catalog-summary" id="catalog-summary" aria-live="polite">
                    <?= $result['total'] ?> <?= $result['total'] === 1 ? 'section' : 'sections' ?> found<?= $totalPages > 1 ? ' · page ' . $result['page'] . ' of ' . $totalPages : '' ?>
                </p>

                <div class="catalog-results" id="catalog-results" aria-busy="false">
                    <?php if (!$sections): ?>
                        <div class="empty-state"><?= $hasFilters || $result['page'] > 1 ? 'No sections match your search.' : 'There are no active sport sections yet.' ?></div>
                    <?php else: ?>
                        <div class="section-grid">
                            <?php foreach ($sections as $section): ?>
                                <article class="section-card">
                                    <div class="section-card-body">
                                        <p class="section-card-label">KBTU Sports</p>
                                        <h2><?= e($section['name']) ?></h2>
                                        <p><?= e($section['description']) ?></p>
                                        <dl class="section-card-meta">
                                            <div>
                                                <dt>Instructor</dt>
                                                <dd>
                                                    <?php if ($section['instructor_slug'] !== null): ?>
                                                        <a class="text-link" href="<?= e(url('instructor.php?slug=' . rawurlencode($section['instructor_slug']))) ?>"><?= e($section['instructor']) ?></a>
                                                    <?php else: ?>
                                                        <?= e($section['instructor']) ?>
                                                    <?php endif; ?>
                                                </dd>
                                            </div>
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
                </div>

                <div id="catalog-pagination">
                    <?= render_pagination($result['page'], $totalPages, $filterQuery, url('sections.php')) ?>
                </div>
            </div>
        </main>
<?php require __DIR__ . '/includes/footer.php'; ?>
