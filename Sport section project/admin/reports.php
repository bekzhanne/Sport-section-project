<?php
require __DIR__ . '/../includes/session.php';
require __DIR__ . '/../includes/admin_helpers.php';
require __DIR__ . '/../includes/reports.php';

require_admin();

// Filters: a period (both dates inclusive) and two thresholds for the HAVING clauses of Q2 and Q5.
$defaultFrom = new DateTimeImmutable('today -30 days');
$defaultTo = new DateTimeImmutable('today +30 days');
$errors = [];

$fromInput = is_string($_GET['from'] ?? null) ? $_GET['from'] : $defaultFrom->format('Y-m-d');
$toInput = is_string($_GET['to'] ?? null) ? $_GET['to'] : $defaultTo->format('Y-m-d');
$from = parse_date_ymd($fromInput);
$to = parse_date_ymd($toInput);
if ($from === null) {
    $errors['from'] = 'Enter a real start date.';
}
if ($to === null) {
    $errors['to'] = 'Enter a real end date.';
}
if ($from && $to && $from > $to) {
    $errors['to'] = 'The end date must be on or after the start date.';
}
if ($errors) {
    // Invalid filters never reach SQL: the reports fall back to the default period.
    $from = $defaultFrom;
    $to = $defaultTo;
}

$readThreshold = static function (string $key, int $default) use (&$errors): int {
    $value = $_GET[$key] ?? null;
    if ($value === null || $value === '') {
        return $default;
    }
    $number = is_string($value) ? filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 10000]]) : false;
    if ($number === false) {
        $errors[$key] = 'Enter a whole number from 0 to 10 000.';

        return $default;
    }

    return $number;
};
$minBooked = $readThreshold('min_booked', 0);
$minPopular = $readThreshold('min_popular', 5);

// [from 00:00, day after "to" 00:00) — so the whole last day is included.
$periodStart = $from->format('Y-m-d 00:00:00');
$periodEnd = $to->modify('+1 day')->format('Y-m-d 00:00:00');

$occupancy = report_class_occupancy($periodStart, $periodEnd, $minBooked);
$instructorLoad = report_instructor_load($periodStart, $periodEnd);
$venueUsage = report_venue_usage($periodStart, $periodEnd);
$popular = report_popular_sections($periodStart, $periodEnd, $minPopular);

function percent(?string $value): string
{
    return $value === null ? '—' : rtrim(rtrim(number_format((float) $value, 1, '.', ''), '0'), '.') . '%';
}

$adminActive = 'reports';
$pageTitle = 'Reports · KBTU culturist';
require __DIR__ . '/../includes/header.php';
?>
        <main class="admin-section">
            <div class="container">
                <div class="catalog-heading">
                    <p class="eyebrow">Admin</p>
                    <h1 class="section-title">Reports</h1>
                </div>

                <?php require __DIR__ . '/_nav.php'; ?>

                <?php if ($errors): ?>
                    <div class="form-alert" role="alert">Some filters were not valid, so their default values are used. See the messages under the fields.</div>
                <?php endif; ?>

                <div class="admin-card">
                    <h2>Period and thresholds</h2>
                    <form method="get" class="form-grid">
                        <label class="form-group">
                            <span class="form-label">From</span>
                            <input type="date" name="from" class="form-input<?= isset($errors['from']) ? ' is-invalid' : '' ?>" value="<?= e($fromInput) ?>" required>
                            <?php if (isset($errors['from'])): ?><span class="form-error"><?= e($errors['from']) ?></span><?php endif; ?>
                        </label>

                        <label class="form-group">
                            <span class="form-label">To (inclusive)</span>
                            <input type="date" name="to" class="form-input<?= isset($errors['to']) ? ' is-invalid' : '' ?>" value="<?= e($toInput) ?>" required>
                            <?php if (isset($errors['to'])): ?><span class="form-error"><?= e($errors['to']) ?></span><?php endif; ?>
                        </label>

                        <label class="form-group">
                            <span class="form-label">Q2: minimum confirmed bookings</span>
                            <input type="number" name="min_booked" class="form-input<?= isset($errors['min_booked']) ? ' is-invalid' : '' ?>" value="<?= $minBooked ?>" min="0" max="10000" required>
                            <?php if (isset($errors['min_booked'])): ?><span class="form-error"><?= e($errors['min_booked']) ?></span><?php endif; ?>
                        </label>

                        <label class="form-group">
                            <span class="form-label">Q5: popularity threshold (confirmed bookings)</span>
                            <input type="number" name="min_popular" class="form-input<?= isset($errors['min_popular']) ? ' is-invalid' : '' ?>" value="<?= $minPopular ?>" min="0" max="10000" required>
                            <?php if (isset($errors['min_popular'])): ?><span class="form-error"><?= e($errors['min_popular']) ?></span><?php endif; ?>
                        </label>

                        <div class="form-group span-2">
                            <button type="submit" class="btn btn-navy">Show reports</button>
                            &nbsp;<a class="text-link" href="reports.php">Reset</a>
                        </div>
                    </form>
                    <p class="form-optional">Showing classes from <?= e($from->format('d.m.Y')) ?> to <?= e($to->format('d.m.Y')) ?>. Only active classes are counted in Q2–Q4; Q5 counts every booking in the period.</p>
                </div>

                <div class="admin-card">
                    <h2>Q2 · Class occupancy by section</h2>
                    <p class="form-optional">Sections + classes + bookings. SQL: JOIN, LEFT JOIN on a subquery, COUNT(DISTINCT), SUM(CASE …), GROUP BY, HAVING, date range.</p>
                    <?php if (!$occupancy): ?>
                        <div class="empty-state">No data for this period and threshold.</div>
                    <?php else: ?>
                        <div class="table-scroll">
                            <table class="admin-table">
                                <thead>
                                    <tr><th>Section</th><th>Classes</th><th>Places</th><th>Booked</th><th>Full classes</th><th>Fill rate</th></tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($occupancy as $row): ?>
                                        <tr>
                                            <td><a class="text-link" href="sessions.php?section_id=<?= (int) $row['id'] ?>"><?= e($row['name']) ?></a></td>
                                            <td><?= (int) $row['classes'] ?></td>
                                            <td><?= (int) $row['places'] ?></td>
                                            <td><?= (int) $row['booked'] ?></td>
                                            <td><?= (int) $row['full_classes'] ?></td>
                                            <td><?= e(percent($row['fill_pct'] === null ? null : (string) $row['fill_pct'])) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="admin-card">
                    <h2>Q3 · Instructor workload</h2>
                    <p class="form-optional">Instructors + sections + classes + bookings counted in a subquery. SQL: LEFT JOIN, COUNT, SUM, AVG, GROUP BY. Instructors without classes show zeros.</p>
                    <?php if (!$instructorLoad): ?>
                        <div class="empty-state">No instructors yet.</div>
                    <?php else: ?>
                        <div class="table-scroll">
                            <table class="admin-table">
                                <thead>
                                    <tr><th>Instructor</th><th>Sections</th><th>Classes</th><th>Booked</th><th>Average fill rate</th></tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($instructorLoad as $row): ?>
                                        <tr>
                                            <td><?= e($row['name']) ?><?= $row['is_active'] ? '' : ' <span class="form-optional">(inactive)</span>' ?></td>
                                            <td><?= (int) $row['sections'] ?></td>
                                            <td><?= (int) $row['classes'] ?></td>
                                            <td><?= (int) $row['booked'] ?></td>
                                            <td><?= e(percent($row['avg_fill_pct'] === null ? null : (string) $row['avg_fill_pct'])) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="admin-card">
                    <h2>Q4 · Gym usage</h2>
                    <p class="form-optional">Gyms + sections + classes + booking statistics from a subquery. SQL: LEFT JOIN, COUNT, SUM, MAX, GROUP BY. Gyms without classes show zeros.</p>
                    <?php if (!$venueUsage): ?>
                        <div class="empty-state">No gyms yet.</div>
                    <?php else: ?>
                        <div class="table-scroll">
                            <table class="admin-table">
                                <thead>
                                    <tr><th>Gym</th><th>Sections</th><th>Classes</th><th>Booked places</th><th>Latest class</th></tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($venueUsage as $row): ?>
                                        <tr>
                                            <td><?= e($row['name']) ?><?= $row['is_active'] ? '' : ' <span class="form-optional">(inactive)</span>' ?></td>
                                            <td><?= (int) $row['sections'] ?></td>
                                            <td><?= (int) $row['classes'] ?></td>
                                            <td><?= (int) $row['booked_places'] ?></td>
                                            <td><?= e($row['last_class'] ? date('d.m.Y H:i', strtotime($row['last_class'])) : '—') ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="admin-card">
                    <h2>Q5 · Popular sections</h2>
                    <p class="form-optional">Sections + instructors + classes + bookings. SQL: JOIN, COUNT(DISTINCT), SUM(CASE …), GROUP BY, HAVING (popularity threshold), date range, ORDER BY.</p>
                    <?php if (!$popular): ?>
                        <div class="empty-state">No section reaches the threshold in this period.</div>
                    <?php else: ?>
                        <div class="table-scroll">
                            <table class="admin-table">
                                <thead>
                                    <tr><th>Section</th><th>Instructor</th><th>Confirmed bookings</th><th>Cancelled</th><th>Members who booked</th></tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($popular as $row): ?>
                                        <tr>
                                            <td><?= e($row['name']) ?></td>
                                            <td><?= e($row['instructor']) ?></td>
                                            <td><?= (int) $row['confirmed'] ?></td>
                                            <td><?= (int) $row['cancelled'] ?></td>
                                            <td><?= (int) $row['members'] ?></td>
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
