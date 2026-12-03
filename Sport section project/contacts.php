<?php
require __DIR__ . '/includes/session.php';
require __DIR__ . '/includes/db.php';

// "Map" in the navigation: the campus address plus every gym's location. A map API is not
// required (TEAM_PLAN.md §2, item 7), so the address links out to a public map search instead.
const CAMPUS_ADDRESS = 'Tole bi 59, Almaty, Kazakhstan';

$venues = db()->query("SELECT id, name, address FROM venues WHERE is_active = 1 ORDER BY name")->fetchAll();
$mapUrl = 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode('Kazakh-British Technical University, ' . CAMPUS_ADDRESS);

$pageTitle = 'About & contacts · KBTU culturist';
require __DIR__ . '/includes/header.php';
?>
        <main class="catalog-section">
            <div class="container">
                <div class="catalog-heading">
                    <p class="eyebrow">Find us</p>
                    <h1 class="section-title">About &amp; contacts</h1>
                    <p>KBTU culturist is the athletic and sports community of Kazakh-British Technical University.</p>
                </div>

                <div class="contacts-grid">
                    <section class="section-detail" id="about">
                        <p class="eyebrow">About us</p>
                        <h2 class="contacts-title">Sport for every student</h2>
                        <p class="section-detail-description">Through internal tournaments, varsity team competitions, and active lifestyle initiatives, KBTU culturist brings together students, alumni, and faculty to build discipline, team spirit, and a healthy campus culture.</p>
                        <p class="section-detail-description">Pick a <a class="text-link" href="<?= e(url('sections.php')) ?>">sport section</a>, meet our <a class="text-link" href="<?= e(url('instructors.php')) ?>">instructors</a>, and follow the <a class="text-link" href="<?= e(url('news.php')) ?>">news</a> for events.</p>
                    </section>

                    <section class="section-detail" id="map">
                        <p class="eyebrow">Address</p>
                        <h2 class="contacts-title">KBTU Sports Hall</h2>
                        <address class="contacts-address">
                            <?= e(CAMPUS_ADDRESS) ?><br>
                            <a class="text-link" href="https://wa.me/77066868040" target="_blank" rel="noopener noreferrer">WhatsApp: +7 706 686 80 40</a><br>
                            <a class="text-link" href="https://www.instagram.com/kanattuly.br2/" target="_blank" rel="noopener noreferrer">Instagram</a>
                        </address>
                        <a class="btn btn-navy" href="<?= e($mapUrl) ?>" target="_blank" rel="noopener noreferrer">Open in maps</a>
                    </section>
                </div>

                <?php if ($venues): ?>
                    <section class="schedule-section">
                        <div class="schedule-heading">
                            <div>
                                <p class="eyebrow">On campus</p>
                                <h2>Gym locations</h2>
                            </div>
                        </div>
                        <div class="schedule-list">
                            <?php foreach ($venues as $venue): ?>
                                <article class="schedule-card">
                                    <div>
                                        <strong class="contacts-venue"><?= e($venue['name']) ?></strong>
                                        <p><?= e($venue['address'] !== '' ? $venue['address'] : CAMPUS_ADDRESS) ?></p>
                                    </div>
                                    <a class="btn btn-outline-navy" href="<?= e(url('gyms.php')) ?>#gym-<?= (int) $venue['id'] ?>">Details</a>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    </section>
                <?php endif; ?>
            </div>
        </main>
<?php require __DIR__ . '/includes/footer.php'; ?>
