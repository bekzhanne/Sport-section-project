<?php
// Included by every admin/*.php page. Expects $adminActive to be set to the current tab key.
// Tab owners (TEAM_PLAN.md §4): №3 maintains this file; №1 added Instructors / Gyms / Reports.
$adminActive = $adminActive ?? '';
$adminTabs = [
    'dashboard'   => ['index.php', 'Dashboard'],
    'sections'    => ['sections.php', 'Sections'],
    'instructors' => ['instructors.php', 'Instructors'],
    'venues'      => ['venues.php', 'Gyms'],
    'news'        => ['news.php', 'News'],
    'users'       => ['users.php', 'Users'],
    'bookings'    => ['bookings.php', 'Bookings'],
    'reports'     => ['reports.php', 'Reports'],
];
?>
<nav class="admin-nav" aria-label="Admin sections">
    <?php foreach ($adminTabs as $key => $tab): ?>
        <a href="<?= e(url('admin/' . $tab[0])) ?>" class="<?= $key === $adminActive ? 'is-active' : '' ?>"<?= $key === $adminActive ? ' aria-current="page"' : '' ?>><?= e($tab[1]) ?></a>
    <?php endforeach; ?>
</nav>
