<?php
require __DIR__ . '/../includes/session.php';
require __DIR__ . '/../includes/admin_helpers.php';

require_admin();

$isPost = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
$sectionId = filter_input(INPUT_GET, 'section_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$sectionId && $isPost) {
    $sectionId = post_positive_int('section_id');
}
if (!$sectionId) {
    redirect('sections.php?status=not_found');
}

$sectionStmt = db()->prepare('SELECT id, name, capacity FROM sports_sections WHERE id = ?');
$sectionStmt->execute([$sectionId]);
$section = $sectionStmt->fetch();
if (!$section) {
    redirect('sections.php?status=not_found');
}

$listUrl = 'sessions.php?section_id=' . $sectionId;
$errors = [];
// Values shown in the add / edit form. id 0 means "new class".
$form = ['id' => 0, 'starts_at' => '', 'capacity' => (string) $section['capacity'], 'is_active' => 1];

if ($isPost) {
    if (!verify_csrf()) {
        redirect($listUrl . '&status=invalid_request');
    }

    $form['id'] = post_positive_int('id') ?? 0;
    $form['starts_at'] = post_string('starts_at');
    $form['capacity'] = post_string('capacity');
    $form['is_active'] = isset($_POST['is_active']) ? 1 : 0;

    $startsAt = parse_datetime_local($form['starts_at']);
    $capacity = filter_var($form['capacity'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 500]]);

    if ($startsAt === null) {
        $errors['starts_at'] = 'Enter a real date and time. For example, 30 February does not exist.';
    } elseif ($startsAt <= new DateTimeImmutable()) {
        $errors['starts_at'] = 'A class can only be scheduled for a future date and time.';
    }
    if ($capacity === false) {
        $errors['capacity'] = 'Capacity must be a whole number from 1 to 500.';
    }

    if (!$errors) {
        // Seconds are dropped, so 18:00 and 18:00:30 count as the same time slot.
        $startsAtSql = $startsAt->format('Y-m-d H:i:00');
        $pdo = db();

        try {
            $pdo->beginTransaction();

            // Lock order matches enroll.php: the section first, then the class, then its bookings.
            $pdo->prepare('SELECT id FROM sports_sections WHERE id = ? FOR UPDATE')->execute([$sectionId]);

            // Two classes of one section at the same time are not allowed (the UNIQUE key also guards this).
            $duplicate = $pdo->prepare('SELECT COUNT(*) FROM class_sessions WHERE section_id = ? AND starts_at = ? AND id <> ?');
            $duplicate->execute([$sectionId, $startsAtSql, $form['id']]);

            if ((int) $duplicate->fetchColumn() > 0) {
                $errors['starts_at'] = 'This section already has a class at that time.';
            } elseif ($form['id'] === 0) {
                $stmt = $pdo->prepare('INSERT INTO class_sessions (section_id, starts_at, capacity, is_active) VALUES (?, ?, ?, ?)');
                $stmt->execute([$sectionId, $startsAtSql, $capacity, $form['is_active']]);
            } else {
                $classStmt = $pdo->prepare('SELECT id, starts_at FROM class_sessions WHERE id = ? AND section_id = ? FOR UPDATE');
                $classStmt->execute([$form['id'], $sectionId]);
                $class = $classStmt->fetch();

                if (!$class) {
                    $pdo->rollBack();
                    redirect($listUrl . '&status=not_found');
                }
                if (strtotime($class['starts_at']) <= time()) {
                    $pdo->rollBack();
                    redirect($listUrl . '&status=past_locked');
                }

                $bookedStmt = $pdo->prepare("SELECT COUNT(*) FROM class_bookings WHERE session_id = ? AND status = 'booked'");
                $bookedStmt->execute([$form['id']]);
                $booked = (int) $bookedStmt->fetchColumn();

                if ($capacity < $booked) {
                    $errors['capacity'] = "This class already has $booked bookings, so capacity can't be lower than $booked.";
                } else {
                    // Moving a class keeps its id, so every booking stays attached to it.
                    $stmt = $pdo->prepare('UPDATE class_sessions SET starts_at = ?, capacity = ?, is_active = ? WHERE id = ? AND section_id = ?');
                    $stmt->execute([$startsAtSql, $capacity, $form['is_active'], $form['id'], $sectionId]);
                }
            }

            if ($errors) {
                $pdo->rollBack();
            } else {
                $pdo->commit();
                redirect($listUrl . '&status=' . ($form['id'] === 0 ? 'added' : 'updated'));
            }
        } catch (PDOException $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($ex->getCode() !== '23000') {
                throw $ex;
            }
            $errors['starts_at'] = 'This section already has a class at that time.';
        }
    }
}

// Opening the edit form: ?edit=<class id>. Only upcoming classes can be changed.
$editId = filter_input(INPUT_GET, 'edit', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
if (!$isPost && $editId) {
    $editStmt = db()->prepare('SELECT id, starts_at, capacity, is_active FROM class_sessions WHERE id = ? AND section_id = ?');
    $editStmt->execute([$editId, $sectionId]);
    $editClass = $editStmt->fetch();
    if (!$editClass) {
        redirect($listUrl . '&status=not_found');
    }
    if (strtotime($editClass['starts_at']) <= time()) {
        redirect($listUrl . '&status=past_locked');
    }
    $form = [
        'id'        => (int) $editClass['id'],
        'starts_at' => date('Y-m-d\TH:i', strtotime($editClass['starts_at'])),
        'capacity'  => (string) $editClass['capacity'],
        'is_active' => (int) $editClass['is_active'],
    ];
}
$isEditing = $form['id'] > 0;

// Booked places per class come from a pre-aggregated subquery, so the list needs no GROUP BY.
$sessionsStmt = db()->prepare(
    "SELECT cs.id, cs.starts_at, cs.capacity, cs.is_active, COALESCE(b.booked_count, 0) AS booked_count
     FROM class_sessions cs
     LEFT JOIN (
         SELECT session_id, COUNT(*) AS booked_count
         FROM class_bookings
         WHERE status = 'booked'
         GROUP BY session_id
     ) b ON b.session_id = cs.id
     WHERE cs.section_id = ?
     ORDER BY cs.starts_at DESC"
);
$sessionsStmt->execute([$sectionId]);
$sessions = $sessionsStmt->fetchAll();

$notice = admin_notice([
    'added'           => ['success', 'Class added.'],
    'updated'         => ['success', 'Class updated. Its bookings were kept.'],
    'deleted'         => ['success', 'Class deleted.'],
    'past_locked'     => ['error', 'Past classes cannot be changed.'],
    'not_found'       => ['error', 'That class no longer exists.'],
    'invalid_request' => ['error', 'The request could not be completed. Please try again.'],
]);

$adminActive = 'sections';
$pageTitle = 'Classes · ' . $section['name'] . ' · KBTU culturist';
require __DIR__ . '/../includes/header.php';
?>
        <main class="admin-section">
            <div class="container">
                <a class="back-link" href="sections.php">← All sections</a>

                <div class="catalog-heading">
                    <p class="eyebrow">Admin</p>
                    <h1 class="section-title"><?= e($section['name']) ?> — classes</h1>
                </div>

                <?php require __DIR__ . '/_nav.php'; ?>

                <?php if ($notice): ?>
                    <div class="form-alert <?= e($notice[0]) ?>" role="status"><?= e($notice[1]) ?></div>
                <?php endif; ?>

                <div class="admin-card">
                    <h2>Scheduled classes</h2>
                    <?php if (!$sessions): ?>
                        <div class="empty-state">No class sessions yet.</div>
                    <?php else: ?>
                        <div class="table-scroll">
                            <table class="admin-table">
                                <thead>
                                    <tr>
                                        <th>Date &amp; time</th>
                                        <th>Booked</th>
                                        <th>Status</th>
                                        <th></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($sessions as $class): ?>
                                        <?php $isUpcoming = strtotime($class['starts_at']) > time(); ?>
                                        <tr>
                                            <td><?= e(date('D, d M Y · H:i', strtotime($class['starts_at']))) ?></td>
                                            <td><?= (int) $class['booked_count'] ?> / <?= (int) $class['capacity'] ?></td>
                                            <td>
                                                <span class="status-pill <?= $isUpcoming && $class['is_active'] ? 'is-active' : 'is-inactive' ?>">
                                                    <?= !$isUpcoming ? 'Past' : ($class['is_active'] ? 'Upcoming' : 'Hidden') ?>
                                                </span>
                                            </td>
                                            <td>
                                                <?php if ($isUpcoming): ?>
                                                    <a class="text-link" href="<?= e($listUrl . '&edit=' . (int) $class['id']) ?>#class-form">Edit</a>
                                                    &nbsp;·&nbsp;
                                                <?php endif; ?>
                                                <form action="session_delete.php" method="post" class="inline-delete" onsubmit="return confirm('Delete this class? Its bookings will be deleted too.');">
                                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                    <input type="hidden" name="id" value="<?= (int) $class['id'] ?>">
                                                    <input type="hidden" name="section_id" value="<?= (int) $sectionId ?>">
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

                <div class="admin-card" id="class-form">
                    <h2><?= $isEditing ? 'Edit class' : 'Add a class' ?></h2>
                    <?php if ($isEditing): ?>
                        <p class="form-optional">Changing the time moves the class; members who booked it keep their places.</p>
                    <?php endif; ?>

                    <form method="post" action="<?= e($listUrl) ?>" class="form-grid">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="section_id" value="<?= (int) $sectionId ?>">
                        <input type="hidden" name="id" value="<?= (int) $form['id'] ?>">

                        <label class="form-group">
                            <span class="form-label">Date &amp; time</span>
                            <input type="datetime-local" name="starts_at" class="form-input<?= isset($errors['starts_at']) ? ' is-invalid' : '' ?>" value="<?= e($form['starts_at']) ?>" min="<?= e(date('Y-m-d\TH:i')) ?>" required>
                            <?php if (isset($errors['starts_at'])): ?><span class="form-error"><?= e($errors['starts_at']) ?></span><?php endif; ?>
                        </label>

                        <label class="form-group">
                            <span class="form-label">Capacity (places)</span>
                            <input type="number" name="capacity" class="form-input<?= isset($errors['capacity']) ? ' is-invalid' : '' ?>" value="<?= e($form['capacity']) ?>" min="1" max="500" required>
                            <?php if (isset($errors['capacity'])): ?><span class="form-error"><?= e($errors['capacity']) ?></span><?php endif; ?>
                        </label>

                        <label class="form-checkbox span-2">
                            <input type="checkbox" name="is_active" value="1" <?= $form['is_active'] ? 'checked' : '' ?>>
                            Active (members can see and book it)
                        </label>

                        <div class="form-group span-2">
                            <button type="submit" class="btn btn-navy"><?= $isEditing ? 'Save changes' : 'Add class' ?></button>
                            <?php if ($isEditing): ?>
                                &nbsp;<a class="text-link" href="<?= e($listUrl) ?>">Cancel</a>
                            <?php endif; ?>
                        </div>
                    </form>
                </div>
            </div>
        </main>
<?php require __DIR__ . '/../includes/footer.php'; ?>
