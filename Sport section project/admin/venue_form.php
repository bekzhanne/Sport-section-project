<?php
require __DIR__ . '/../includes/session.php';
require __DIR__ . '/../includes/admin_helpers.php';

require_admin();

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
$venue = [
    'id'          => 0,
    'name'        => '',
    'address'     => '',
    'description' => '',
    'is_active'   => 1,
];

if ($id) {
    $stmt = db()->prepare('SELECT id, name, address, description, is_active FROM venues WHERE id = ?');
    $stmt->execute([$id]);
    $found = $stmt->fetch();
    if (!$found) {
        redirect('venues.php?status=not_found');
    }
    $venue = $found;
}

$isEdit = $id > 0;
$errors = [];

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $venue['id'] = post_positive_int('id') ?? 0;
    $isEdit = $venue['id'] > 0;
    $venue['name'] = trim(post_string('name'));
    $venue['address'] = trim(post_string('address'));
    $venue['description'] = trim(str_replace("\r\n", "\n", post_string('description')));
    $venue['is_active'] = isset($_POST['is_active']) ? 1 : 0;

    if (!verify_csrf()) {
        $errors['form'] = 'Your session has expired. Please try again.';
    }
    if (!length_between($venue['name'], 2, 160)) {
        $errors['name'] = 'Name must be between 2 and 160 characters.';
    }
    if (!length_between($venue['address'], 0, 255)) {
        $errors['address'] = 'Address must be at most 255 characters.';
    }
    if (!length_between($venue['description'], 0, 2000)) {
        $errors['description'] = 'Description must be at most 2000 characters.';
    }

    if (!$errors) {
        $pdo = db();
        try {
            if ($isEdit) {
                $pdo->beginTransaction();
                $stmt = $pdo->prepare('UPDATE venues SET name = ?, address = ?, description = ?, is_active = ? WHERE id = ?');
                $stmt->execute([$venue['name'], $venue['address'], $venue['description'], $venue['is_active'], $venue['id']]);
                // Keep the old text column of linked sections in step with the new name (it is still a fallback for readers).
                $pdo->prepare('UPDATE sports_sections SET location = ? WHERE venue_id = ?')->execute([$venue['name'], $venue['id']]);
                $pdo->commit();
                redirect('venues.php?status=updated');
            }

            $stmt = $pdo->prepare('INSERT INTO venues (name, address, description, is_active) VALUES (?, ?, ?, ?)');
            $stmt->execute([$venue['name'], $venue['address'], $venue['description'], $venue['is_active']]);
            redirect('venues.php?status=created');
        } catch (PDOException $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($ex->getCode() !== '23000') {
                throw $ex;
            }
            $errors['name'] = 'Another gym already has this name.';
        }
    }
}

$adminActive = 'venues';
$pageTitle = ($isEdit ? 'Edit gym' : 'Add gym') . ' · KBTU culturist';
require __DIR__ . '/../includes/header.php';
?>
        <main class="admin-section">
            <div class="container">
                <a class="back-link" href="venues.php">← All gyms</a>

                <div class="admin-card">
                    <h2><?= $isEdit ? 'Edit gym' : 'Add new gym' ?></h2>

                    <?php if (isset($errors['form'])): ?>
                        <div class="form-alert" role="alert"><?= e($errors['form']) ?></div>
                    <?php endif; ?>

                    <form method="post" class="auth-form">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="id" value="<?= (int) $venue['id'] ?>">

                        <div class="form-grid">
                            <label class="form-group">
                                <span class="form-label">Name</span>
                                <input type="text" name="name" class="form-input<?= isset($errors['name']) ? ' is-invalid' : '' ?>" value="<?= e($venue['name']) ?>" minlength="2" maxlength="160" required placeholder="e.g. KBTU Sports Hall · Gym 1">
                                <?php if (isset($errors['name'])): ?><span class="form-error"><?= e($errors['name']) ?></span><?php endif; ?>
                            </label>

                            <label class="form-group">
                                <span class="form-label">Address <span class="form-optional">(optional)</span></span>
                                <input type="text" name="address" class="form-input<?= isset($errors['address']) ? ' is-invalid' : '' ?>" value="<?= e($venue['address']) ?>" maxlength="255" placeholder="e.g. Tole bi 59, Almaty">
                                <?php if (isset($errors['address'])): ?><span class="form-error"><?= e($errors['address']) ?></span><?php endif; ?>
                            </label>

                            <label class="form-group span-2">
                                <span class="form-label">Description <span class="form-optional">(optional)</span></span>
                                <textarea name="description" class="form-input<?= isset($errors['description']) ? ' is-invalid' : '' ?>" maxlength="2000"><?= e($venue['description']) ?></textarea>
                                <?php if (isset($errors['description'])): ?><span class="form-error"><?= e($errors['description']) ?></span><?php endif; ?>
                            </label>

                            <label class="form-checkbox span-2">
                                <input type="checkbox" name="is_active" value="1" <?= $venue['is_active'] ? 'checked' : '' ?>>
                                Active (shown on the Gyms page and offered for new sections)
                            </label>
                        </div>

                        <p class="form-optional">An inactive gym stays on the sections already using it but can't be chosen for other sections.</p>

                        <button type="submit" class="btn btn-navy auth-submit"><?= $isEdit ? 'Save changes' : 'Add gym' ?></button>
                    </form>
                </div>
            </div>
        </main>
<?php require __DIR__ . '/../includes/footer.php'; ?>
