<?php
require __DIR__ . '/../includes/session.php';
require __DIR__ . '/../includes/news.php';

require_admin();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST' || !verify_csrf()) {
    redirect('news.php?status=invalid_request');
}

$id = post_positive_int('id');
if (!$id) {
    redirect('news.php?status=invalid_request');
}

$stmt = db()->prepare('SELECT image_path FROM news_articles WHERE id = ?');
$stmt->execute([$id]);
$image = $stmt->fetchColumn() ?: null;

$stmt = db()->prepare('DELETE FROM news_articles WHERE id = ?');
$stmt->execute([$id]);

if ($stmt->rowCount() > 0) {
    // Uploaded pictures belong to one article, so they go with it (built-in images are kept).
    delete_news_upload($image);
}

redirect('news.php?status=' . ($stmt->rowCount() > 0 ? 'deleted' : 'not_found'));
