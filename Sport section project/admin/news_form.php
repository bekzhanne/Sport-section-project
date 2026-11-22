<?php
require __DIR__ . '/../includes/session.php';
require __DIR__ . '/../includes/news.php';

require_admin();

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
$article = [
    'id'           => 0,
    'title'        => '',
    'slug'         => '',
    'body'         => '',
    'image_path'   => '',
    'is_published' => 0,
    'published_at' => null,
];

if ($id) {
    $stmt = db()->prepare('SELECT id, title, slug, body, image_path, is_published, published_at FROM news_articles WHERE id = ?');
    $stmt->execute([$id]);
    $found = $stmt->fetch();
    if (!$found) {
        redirect('news.php?status=not_found');
    }
    $article = $found;
}

$isEdit = $id > 0;
$errors = [];
// Image currently saved for this article (a built-in path or an uploaded file).
$storedImage = $article['image_path'] ?? null;

// A request bigger than PHP's post_max_size arrives with empty $_POST/$_FILES; say so instead of "session expired".
$tooLarge = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && !$_POST && !$_FILES && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0;
if ($tooLarge) {
    $errors['image_file'] = 'The image is too large. Maximum size is ' . (NEWS_UPLOAD_MAX_BYTES / 1024 / 1024) . ' MB.';
}

if (!$tooLarge && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $article['id'] = post_positive_int('id') ?? 0;
    $isEdit = $article['id'] > 0;
    if ($isEdit && $article['id'] !== $id) {
        $stmt = db()->prepare('SELECT image_path FROM news_articles WHERE id = ?');
        $stmt->execute([$article['id']]);
        $storedImage = $stmt->fetchColumn() ?: null;
    }
    $article['title'] = trim(post_string('title'));
    $article['body'] = trim(str_replace("\r\n", "\n", post_string('body')));
    $article['slug'] = trim(post_string('slug')) !== '' ? slugify(post_string('slug')) : slugify($article['title']);
    $article['image_path'] = post_string('image_path');
    $article['is_published'] = isset($_POST['is_published']) ? 1 : 0;

    if (!verify_csrf()) {
        $errors['form'] = 'Your session has expired. Please try again.';
    }
    if (mb_strlen($article['title']) < 3 || mb_strlen($article['title']) > 200) {
        $errors['title'] = 'Title must be between 3 and 200 characters.';
    }
    if ($article['slug'] === '' || strlen($article['slug']) > 120) {
        $errors['slug'] = 'Could not build a URL slug (latin letters, digits, dashes; up to 120 characters) — please set one manually.';
    }
    if (mb_strlen($article['body']) < 10 || mb_strlen($article['body']) > 20000) {
        $errors['body'] = 'Text must be between 10 and 20 000 characters.';
    }
    $keepsUpload = is_news_upload($storedImage) && $article['image_path'] === $storedImage;
    if ($article['image_path'] !== '' && !isset(NEWS_IMAGES[$article['image_path']]) && !$keepsUpload) {
        $errors['image_path'] = 'Choose one of the listed images.';
    }
    $upload = check_news_upload($_FILES['image_file'] ?? null);
    if (isset($upload['error'])) {
        $errors['image_file'] = $upload['error'];
    }

    // The file is moved into place only when everything else is valid, so failed forms leave no orphans.
    $newUpload = null;
    if (!$errors && isset($upload['ext'])) {
        $newUpload = store_news_upload($_FILES['image_file'], $upload['ext']);
        if ($newUpload === null) {
            $errors['image_file'] = 'The image could not be saved on the server. Please try again.';
        }
    }

    if (!$errors) {
        $image = $newUpload ?? ($article['image_path'] !== '' ? $article['image_path'] : null);
        // published_at is set the first time an article is published and kept afterwards,
        // so unpublishing and re-publishing does not move it to the top of the list.
        try {
            if ($isEdit) {
                $stmt = db()->prepare(
                    'UPDATE news_articles
                     SET title = ?, slug = ?, body = ?, image_path = ?, is_published = ?,
                         published_at = CASE WHEN ? = 1 AND published_at IS NULL THEN NOW() ELSE published_at END
                     WHERE id = ?'
                );
                $stmt->execute([
                    $article['title'], $article['slug'], $article['body'], $image,
                    $article['is_published'], $article['is_published'], $article['id'],
                ]);
                // The previous uploaded file is no longer referenced once the new choice is saved.
                if ($storedImage !== $image) {
                    delete_news_upload($storedImage);
                }
                // With a new upload, come back to the form so the success message shows under the image field.
                redirect($newUpload !== null ? 'news_form.php?id=' . $article['id'] . '&image=uploaded' : 'news.php?status=updated');
            }

            $stmt = db()->prepare(
                'INSERT INTO news_articles (author_id, title, slug, body, image_path, is_published, published_at)
                 VALUES (?, ?, ?, ?, ?, ?, CASE WHEN ? = 1 THEN NOW() ELSE NULL END)'
            );
            $stmt->execute([
                current_user()['id'], $article['title'], $article['slug'], $article['body'], $image,
                $article['is_published'], $article['is_published'],
            ]);
            redirect($newUpload !== null ? 'news_form.php?id=' . (int) db()->lastInsertId() . '&image=uploaded&saved=created' : 'news.php?status=created');
        } catch (PDOException $ex) {
            delete_news_upload($newUpload);
            if ($ex->getCode() !== '23000') {
                throw $ex;
            }
            $errors['slug'] = 'That URL slug is already used by another article.';
            if ($newUpload !== null) {
                $errors['image_file'] = 'Please choose the image file again.';
            }
        }
    }
}

// Shown after a save that included a new image (see the redirects above); ignored on a POST re-render.
$imageUploaded = !$errors && ($_GET['image'] ?? '') === 'uploaded' && $isEdit && is_news_upload($storedImage);
$savedNotice = $imageUploaded ? ((($_GET['saved'] ?? '') === 'created') ? 'Article created.' : 'Article updated.') : null;

$adminActive = 'news';
$pageScripts = ['static/scripts/news-image.js', 'static/scripts/news-editor.js'];
$pageTitle = ($isEdit ? 'Edit article' : 'Add article') . ' · KBTU culturist';
require __DIR__ . '/../includes/header.php';
?>
        <main class="admin-section">
            <div class="container">
                <a class="back-link" href="news.php">← All articles</a>

                <div class="admin-card">
                    <h2><?= $isEdit ? 'Edit article' : 'Add article' ?></h2>

                    <?php if (isset($errors['form'])): ?>
                        <div class="form-alert"><?= e($errors['form']) ?></div>
                    <?php elseif ($savedNotice): ?>
                        <div class="form-alert success" role="status"><?= e($savedNotice) ?> <a class="text-link" href="news.php">Back to all articles</a></div>
                    <?php endif; ?>

                    <form method="post" class="auth-form" enctype="multipart/form-data" novalidate>
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="id" value="<?= (int) $article['id'] ?>">

                        <div class="form-grid">
                            <label class="form-group span-2">
                                <span class="form-label">Title</span>
                                <input type="text" name="title" class="form-input<?= isset($errors['title']) ? ' is-invalid' : '' ?>" value="<?= e($article['title']) ?>" maxlength="200" required>
                                <?php if (isset($errors['title'])): ?><span class="form-error"><?= e($errors['title']) ?></span><?php endif; ?>
                            </label>

                            <label class="form-group">
                                <span class="form-label">URL slug <span class="form-optional">(auto-generated if left blank)</span></span>
                                <input type="text" name="slug" class="form-input<?= isset($errors['slug']) ? ' is-invalid' : '' ?>" value="<?= e($article['slug']) ?>" maxlength="120" placeholder="e.g. almaty-marathon-2026">
                                <?php if (isset($errors['slug'])): ?><span class="form-error"><?= e($errors['slug']) ?></span><?php endif; ?>
                            </label>

                            <label class="form-group">
                                <span class="form-label">Image <span class="form-optional">(optional)</span></span>
                                <select name="image_path" class="form-input<?= isset($errors['image_path']) ? ' is-invalid' : '' ?>">
                                    <option value="">No image</option>
                                    <?php if (is_news_upload($storedImage)): ?>
                                        <option value="<?= e($storedImage) ?>" <?= $article['image_path'] === $storedImage ? 'selected' : '' ?>>Current uploaded image</option>
                                    <?php endif; ?>
                                    <?php foreach (NEWS_IMAGES as $path => $label): ?>
                                        <option value="<?= e($path) ?>" <?= $article['image_path'] === $path ? 'selected' : '' ?>><?= e($label) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <?php if (isset($errors['image_path'])): ?><span class="form-error"><?= e($errors['image_path']) ?></span><?php endif; ?>
                            </label>

                            <div class="form-group span-2 news-image-field">
                                <?php if ($currentImage = news_image($storedImage)): ?>
                                    <figure class="news-image-preview">
                                        <img src="<?= e(url($currentImage)) ?>" alt="Current article image">
                                        <figcaption>Current image</figcaption>
                                    </figure>
                                <?php endif; ?>
                                <label class="news-image-upload">
                                    <span class="form-label">Upload a new image <span class="form-optional">(JPG, PNG, WebP or GIF, up to <?= NEWS_UPLOAD_MAX_BYTES / 1024 / 1024 ?> MB; replaces the choice above)</span></span>
                                    <input type="file" name="image_file" class="form-input<?= isset($errors['image_file']) ? ' is-invalid' : ($imageUploaded ? ' is-valid' : '') ?>" accept="image/jpeg,image/png,image/webp,image/gif" data-max-bytes="<?= NEWS_UPLOAD_MAX_BYTES ?>">
                                    <span class="news-image-status" aria-live="polite"><?php if (isset($errors['image_file'])): ?><span class="form-error"><?= e($errors['image_file']) ?></span><?php elseif ($imageUploaded): ?><span class="form-success">Image uploaded successfully.</span><?php endif; ?></span>
                                </label>
                            </div>

                            <?php // A div, not a <label>: the toolbar buttons inside would otherwise become the label's control. ?>
                            <div class="form-group span-2">
                                <label class="form-label" for="news-body">Text <span class="form-optional">(plain text; leave an empty line between paragraphs. Optional: start a line with "## " for a subtitle, "> " for a quote, "- " for a bulleted list, "1. " for a numbered list. Select text and press B / I (or Ctrl+B / Ctrl+I) for <strong>**bold**</strong> and <em>*italic*</em>)</span></label>
                                <div class="news-editor-toolbar" role="toolbar" aria-label="Text formatting" aria-controls="news-body">
                                    <button type="button" class="news-editor-btn" data-wrap="**" title="Bold (Ctrl+B)" aria-label="Bold"><strong>B</strong></button>
                                    <button type="button" class="news-editor-btn" data-wrap="*" title="Italic (Ctrl+I)" aria-label="Italic"><em>I</em></button>
                                </div>
                                <textarea id="news-body" name="body" class="form-input news-body-input<?= isset($errors['body']) ? ' is-invalid' : '' ?>" maxlength="20000" required><?= e($article['body']) ?></textarea>
                                <?php if (isset($errors['body'])): ?><span class="form-error"><?= e($errors['body']) ?></span><?php endif; ?>
                            </div>

                            <label class="form-checkbox span-2">
                                <input type="checkbox" name="is_published" value="1" <?= $article['is_published'] ? 'checked' : '' ?>>
                                Published (visible to visitors). Unchecked articles stay as drafts.
                            </label>
                        </div>

                        <button type="submit" class="btn btn-navy auth-submit"><?= $isEdit ? 'Save changes' : 'Create article' ?></button>
                    </form>
                </div>
            </div>
        </main>
<?php require __DIR__ . '/../includes/footer.php'; ?>
