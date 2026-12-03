<?php
require __DIR__ . '/../includes/session.php';
require __DIR__ . '/../includes/admin_helpers.php';

require_admin();

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
$instructor = [
    'id'        => 0,
    'name'      => '',
    'slug'      => '',
    'specialty' => '',
    'bio'       => '',
    'is_active' => 1,
];

if ($id) {
    $stmt = db()->prepare('SELECT id, name, slug, specialty, bio, is_active FROM instructors WHERE id = ?');
    $stmt->execute([$id]);
    $found = $stmt->fetch();
    if (!$found) {
        redirect('instructors.php?status=not_found');
    }
    $instructor = $found;
}

$isEdit = $id > 0;
$errors = [];

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $instructor['id'] = post_positive_int('id') ?? 0;
    $isEdit = $instructor['id'] > 0;
    $instructor['name'] = trim(post_string('name'));
    $instructor['specialty'] = trim(post_string('specialty'));
    $instructor['bio'] = trim(str_replace("\r\n", "\n", post_string('bio')));
    $instructor['slug'] = trim(post_string('slug')) !== '' ? slugify(post_string('slug')) : slugify($instructor['name']);
    $instructor['is_active'] = isset($_POST['is_active']) ? 1 : 0;

    if (!verify_csrf()) {
        $errors['form'] = 'Your session has expired. Please try again.';
    }
    if (!length_between($instructor['name'], 2, 120)) {
        $errors['name'] = 'Name must be between 2 and 120 characters.';
    }
    if (!length_between($instructor['specialty'], 0, 120)) {
        $errors['specialty'] = 'Specialty must be at most 120 characters.';
    }
    if (!length_between($instructor['bio'], 0, 2000)) {
        $errors['bio'] = 'Bio must be at most 2000 characters.';
    }
    if ($instructor['slug'] === '' || strlen($instructor['slug']) > 80) {
        $errors['slug'] = 'Could not build a URL slug (latin letters, digits, dashes; up to 80 characters) — please set one manually.';
    }

    if (!$errors) {
        $pdo = db();
        try {
            if ($isEdit) {
                $pdo->beginTransaction();
                $stmt = $pdo->prepare('UPDATE instructors SET name = ?, slug = ?, specialty = ?, bio = ?, is_active = ? WHERE id = ?');
                $stmt->execute([$instructor['name'], $instructor['slug'], $instructor['specialty'], $instructor['bio'], $instructor['is_active'], $instructor['id']]);
                // Keep the old text column of linked sections in step with the new name (it is still a fallback for readers).
                $pdo->prepare('UPDATE sports_sections SET instructor = ? WHERE instructor_id = ?')->execute([$instructor['name'], $instructor['id']]);
                $pdo->commit();
                redirect('instructors.php?status=updated');
            }

            $stmt = $pdo->prepare('INSERT INTO instructors (name, slug, specialty, bio, is_active) VALUES (?, ?, ?, ?, ?)');
            $stmt->execute([$instructor['name'], $instructor['slug'], $instructor['specialty'], $instructor['bio'], $instructor['is_active']]);
            redirect('instructors.php?status=created');
        } catch (PDOException $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($ex->getCode() !== '23000') {
                throw $ex;
            }
            $errors['slug'] = 'That URL slug is already used by another instructor.';
        }
    }
}

$adminActive = 'instructors';
$pageTitle = ($isEdit ? 'Edit instructor' : 'Add instructor') . ' · KBTU culturist';
require __DIR__ . '/../includes/header.php';
?>
        <main class="admin-section">
            <div class="container">
                <a class="back-link" href="instructors.php">← All instructors</a>

                <div class="admin-card">
                    <h2><?= $isEdit ? 'Edit instructor' : 'Add new instructor' ?></h2>

                    <?php if (isset($errors['form'])): ?>
                        <div class="form-alert" role="alert"><?= e($errors['form']) ?></div>
                    <?php endif; ?>

                    <form method="post" class="auth-form">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="id" value="<?= (int) $instructor['id'] ?>">

                        <div class="form-grid">
                            <label class="form-group">
                                <span class="form-label">Name</span>
                                <input type="text" name="name" class="form-input<?= isset($errors['name']) ? ' is-invalid' : '' ?>" value="<?= e($instructor['name']) ?>" minlength="2" maxlength="120" required>
                                <?php if (isset($errors['name'])): ?><span class="form-error"><?= e($errors['name']) ?></span><?php endif; ?>
                            </label>

                            <label class="form-group">
                                <span class="form-label">Specialty <span class="form-optional">(optional)</span></span>
                                <input type="text" name="specialty" class="form-input<?= isset($errors['specialty']) ? ' is-invalid' : '' ?>" value="<?= e($instructor['specialty']) ?>" maxlength="120" placeholder="e.g. Yoga & mobility">
                                <?php if (isset($errors['specialty'])): ?><span class="form-error"><?= e($errors['specialty']) ?></span><?php endif; ?>
                            </label>

                            <label class="form-group span-2">
                                <span class="form-label">URL slug <span class="form-optional">(auto-generated from the name if left blank)</span></span>
                                <input type="text" name="slug" class="form-input<?= isset($errors['slug']) ? ' is-invalid' : '' ?>" value="<?= e($instructor['slug']) ?>" maxlength="80" placeholder="e.g. amina-sadykova">
                                <?php if (isset($errors['slug'])): ?><span class="form-error"><?= e($errors['slug']) ?></span><?php endif; ?>
                            </label>

                            <label class="form-group span-2">
                                <span class="form-label">Bio <span class="form-optional">(optional)</span></span>
                                <textarea name="bio" class="form-input<?= isset($errors['bio']) ? ' is-invalid' : '' ?>" maxlength="2000"><?= e($instructor['bio']) ?></textarea>
                                <?php if (isset($errors['bio'])): ?><span class="form-error"><?= e($errors['bio']) ?></span><?php endif; ?>
                            </label>

                            <label class="form-checkbox span-2">
                                <input type="checkbox" name="is_active" value="1" <?= $instructor['is_active'] ? 'checked' : '' ?>>
                                Active (shown on the Instructors page and offered for new sections)
                            </label>
                        </div>

                        <p class="form-optional">An inactive instructor stays on the sections already assigned to them but can't be chosen for other sections.</p>

                        <button type="submit" class="btn btn-navy auth-submit"><?= $isEdit ? 'Save changes' : 'Add instructor' ?></button>
                    </form>
                </div>
            </div>
        </main>
<?php require __DIR__ . '/../includes/footer.php'; ?>
