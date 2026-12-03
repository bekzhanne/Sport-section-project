<?php
require __DIR__ . '/../includes/session.php';
require __DIR__ . '/../includes/admin_helpers.php';

require_admin();

// Options for the instructor / gym dropdowns: every active row, plus the one already saved on this
// section even if it was deactivated later (so editing a section never silently drops its link).
function reference_options(string $table, int $keepId): array
{
    if (!in_array($table, ['instructors', 'venues'], true)) {
        throw new InvalidArgumentException('Unknown reference table.');
    }
    $stmt = db()->prepare("SELECT id, name, is_active FROM $table WHERE is_active = 1 OR id = ? ORDER BY name");
    $stmt->execute([$keepId]);
    $options = [];
    foreach ($stmt->fetchAll() as $row) {
        $options[(int) $row['id']] = $row;
    }

    return $options;
}

function load_section(int $id): ?array
{
    $stmt = db()->prepare(
        'SELECT id, name, slug, description, instructor, instructor_id, location, venue_id, capacity, is_active
         FROM sports_sections WHERE id = ?'
    );
    $stmt->execute([$id]);

    return $stmt->fetch() ?: null;
}

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
$section = [
    'id'            => 0,
    'name'          => '',
    'slug'          => '',
    'description'   => '',
    'instructor'    => '',
    'instructor_id' => null,
    'location'      => '',
    'venue_id'      => null,
    'capacity'      => 20,
    'is_active'     => 1,
];

if ($id) {
    $section = load_section($id) ?? redirect('sections.php?status=not_found');
}

$isEdit = $id > 0;
$errors = [];

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $postedId = post_positive_int('id') ?? 0;
    $isEdit = $postedId > 0;
    if ($isEdit && $postedId !== (int) $section['id']) {
        $section = load_section($postedId) ?? redirect('sections.php?status=not_found');
    }
}

// Saved links of the section being edited (0 for a new section or a section still on free text).
$storedInstructorId = (int) ($section['instructor_id'] ?? 0);
$storedVenueId = (int) ($section['venue_id'] ?? 0);
$instructorOptions = reference_options('instructors', $storedInstructorId);
$venueOptions = reference_options('venues', $storedVenueId);

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $section['name'] = trim(post_string('name'));
    $section['description'] = trim(post_string('description'));
    $section['slug'] = trim(post_string('slug')) !== '' ? slugify(post_string('slug')) : slugify($section['name']);
    $section['is_active'] = isset($_POST['is_active']) ? 1 : 0;
    $section['instructor_id'] = post_positive_int('instructor_id');
    $section['venue_id'] = post_positive_int('venue_id');
    $capacity = filter_var($_POST['capacity'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 500]]);
    $section['capacity'] = $capacity !== false ? $capacity : (is_string($_POST['capacity'] ?? null) ? $_POST['capacity'] : '');

    if (!verify_csrf()) {
        $errors['form'] = 'Your session has expired. Please try again.';
    }
    if (!length_between($section['name'], 1, 120)) {
        $errors['name'] = 'Name must be between 1 and 120 characters.';
    }
    if (!length_between($section['description'], 1, 2000)) {
        $errors['description'] = 'Description must be between 1 and 2000 characters.';
    }
    if ($section['instructor_id'] === null || !isset($instructorOptions[$section['instructor_id']])) {
        $errors['instructor_id'] = 'Choose an instructor from the list.';
    }
    if ($section['venue_id'] === null || !isset($venueOptions[$section['venue_id']])) {
        $errors['venue_id'] = 'Choose a gym from the list.';
    }
    if ($capacity === false) {
        $errors['capacity'] = 'Capacity must be a whole number from 1 to 500.';
    }
    if ($section['slug'] === '' || strlen($section['slug']) > 80) {
        $errors['slug'] = 'Could not build a URL slug (latin letters, digits, dashes; up to 80 characters) — please set one manually.';
    }

    if (!$errors) {
        // The old text columns get the chosen names too: other pages still read them as a fallback.
        $instructorName = $instructorOptions[$section['instructor_id']]['name'];
        $venueName = $venueOptions[$section['venue_id']]['name'];
        $values = [
            $section['name'], $section['slug'], $section['description'],
            $instructorName, $section['instructor_id'], $venueName, $section['venue_id'],
            $capacity, $section['is_active'],
        ];
        $pdo = db();

        try {
            $pdo->beginTransaction();

            if ($isEdit) {
                // Lock the section row first (same order as enroll.php), so nobody can join while we
                // compare the new capacity with the number of active members.
                $lock = $pdo->prepare('SELECT id FROM sports_sections WHERE id = ? FOR UPDATE');
                $lock->execute([$section['id']]);
                if (!$lock->fetch()) {
                    $pdo->rollBack();
                    redirect('sections.php?status=not_found');
                }

                $members = $pdo->prepare("SELECT COUNT(*) FROM section_memberships WHERE section_id = ? AND status = 'active'");
                $members->execute([$section['id']]);
                $activeMembers = (int) $members->fetchColumn();

                if ($capacity < $activeMembers) {
                    $pdo->rollBack();
                    $errors['capacity'] = "This section already has $activeMembers active members, so capacity can't be lower than $activeMembers.";
                } else {
                    $stmt = $pdo->prepare(
                        'UPDATE sports_sections
                         SET name = ?, slug = ?, description = ?, instructor = ?, instructor_id = ?, location = ?, venue_id = ?, capacity = ?, is_active = ?
                         WHERE id = ?'
                    );
                    $stmt->execute([...$values, $section['id']]);
                    $pdo->commit();
                    redirect('sections.php?status=updated');
                }
            } else {
                $stmt = $pdo->prepare(
                    'INSERT INTO sports_sections (name, slug, description, instructor, instructor_id, location, venue_id, capacity, is_active)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
                );
                $stmt->execute($values);
                $pdo->commit();
                redirect('sections.php?status=created');
            }
        } catch (PDOException $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($ex->getCode() !== '23000') {
                throw $ex;
            }
            $errors['slug'] = 'That URL slug is already used by another section.';
        }
    }
}

// Shown next to the capacity field when editing.
$activeMembersNow = 0;
if ($isEdit) {
    $stmt = db()->prepare("SELECT COUNT(*) FROM section_memberships WHERE section_id = ? AND status = 'active'");
    $stmt->execute([$section['id']]);
    $activeMembersNow = (int) $stmt->fetchColumn();
}

$adminActive = 'sections';
$pageTitle = ($isEdit ? 'Edit section' : 'Add section') . ' · KBTU culturist';
require __DIR__ . '/../includes/header.php';
?>
        <main class="admin-section">
            <div class="container">
                <a class="back-link" href="sections.php">← All sections</a>

                <div class="admin-card">
                    <h2><?= $isEdit ? 'Edit section' : 'Add new section' ?></h2>

                    <?php if (isset($errors['form'])): ?>
                        <div class="form-alert" role="alert"><?= e($errors['form']) ?></div>
                    <?php endif; ?>

                    <form method="post" class="auth-form">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="id" value="<?= (int) $section['id'] ?>">

                        <div class="form-grid">
                            <label class="form-group span-2">
                                <span class="form-label">Name</span>
                                <input type="text" name="name" class="form-input<?= isset($errors['name']) ? ' is-invalid' : '' ?>" value="<?= e($section['name']) ?>" maxlength="120" required>
                                <?php if (isset($errors['name'])): ?><span class="form-error"><?= e($errors['name']) ?></span><?php endif; ?>
                            </label>

                            <label class="form-group">
                                <span class="form-label">Instructor</span>
                                <select name="instructor_id" class="form-input<?= isset($errors['instructor_id']) ? ' is-invalid' : '' ?>" required>
                                    <option value="">Choose an instructor…</option>
                                    <?php foreach ($instructorOptions as $optionId => $option): ?>
                                        <option value="<?= $optionId ?>" <?= (int) $section['instructor_id'] === $optionId ? 'selected' : '' ?>><?= e($option['name']) ?><?= $option['is_active'] ? '' : ' (inactive)' ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <?php if (isset($errors['instructor_id'])): ?><span class="form-error"><?= e($errors['instructor_id']) ?></span><?php endif; ?>
                                <?php if ($isEdit && !$storedInstructorId && $section['instructor'] !== ''): ?>
                                    <span class="form-optional">Currently saved as text: “<?= e($section['instructor']) ?>”. Choose the matching instructor.</span>
                                <?php endif; ?>
                            </label>

                            <label class="form-group">
                                <span class="form-label">Gym</span>
                                <select name="venue_id" class="form-input<?= isset($errors['venue_id']) ? ' is-invalid' : '' ?>" required>
                                    <option value="">Choose a gym…</option>
                                    <?php foreach ($venueOptions as $optionId => $option): ?>
                                        <option value="<?= $optionId ?>" <?= (int) $section['venue_id'] === $optionId ? 'selected' : '' ?>><?= e($option['name']) ?><?= $option['is_active'] ? '' : ' (inactive)' ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <?php if (isset($errors['venue_id'])): ?><span class="form-error"><?= e($errors['venue_id']) ?></span><?php endif; ?>
                                <?php if ($isEdit && !$storedVenueId && $section['location'] !== ''): ?>
                                    <span class="form-optional">Currently saved as text: “<?= e($section['location']) ?>”. Choose the matching gym.</span>
                                <?php endif; ?>
                            </label>

                            <label class="form-group">
                                <span class="form-label">Capacity (members)</span>
                                <input type="number" name="capacity" class="form-input<?= isset($errors['capacity']) ? ' is-invalid' : '' ?>" value="<?= e((string) $section['capacity']) ?>" min="<?= max(1, $activeMembersNow) ?>" max="500" required>
                                <?php if (isset($errors['capacity'])): ?><span class="form-error"><?= e($errors['capacity']) ?></span><?php endif; ?>
                                <?php if ($isEdit): ?>
                                    <span class="form-optional">Active members now: <?= $activeMembersNow ?>.</span>
                                <?php endif; ?>
                            </label>

                            <label class="form-group">
                                <span class="form-label">URL slug <span class="form-optional">(auto-generated if left blank)</span></span>
                                <input type="text" name="slug" class="form-input<?= isset($errors['slug']) ? ' is-invalid' : '' ?>" value="<?= e($section['slug']) ?>" maxlength="80" placeholder="e.g. strength-training">
                                <?php if (isset($errors['slug'])): ?><span class="form-error"><?= e($errors['slug']) ?></span><?php endif; ?>
                            </label>

                            <label class="form-group span-2">
                                <span class="form-label">Description</span>
                                <textarea name="description" class="form-input<?= isset($errors['description']) ? ' is-invalid' : '' ?>" maxlength="2000" required><?= e($section['description']) ?></textarea>
                                <?php if (isset($errors['description'])): ?><span class="form-error"><?= e($errors['description']) ?></span><?php endif; ?>
                            </label>

                            <label class="form-checkbox span-2">
                                <input type="checkbox" name="is_active" value="1" <?= $section['is_active'] ? 'checked' : '' ?>>
                                Active (visible to members)
                            </label>
                        </div>

                        <p class="form-optional">Need a new instructor or gym? Add it under <a class="text-link" href="instructors.php">Instructors</a> or <a class="text-link" href="venues.php">Gyms</a> first.</p>

                        <button type="submit" class="btn btn-navy auth-submit"><?= $isEdit ? 'Save changes' : 'Create section' ?></button>
                    </form>
                </div>
            </div>
        </main>
<?php require __DIR__ . '/../includes/footer.php'; ?>
