<?php
// News readers for the public pages (news.php, news-single.php, mp.php).
// Visitors only ever see published articles whose publication time has passed.
require_once __DIR__ . '/db.php';

const NEWS_PER_PAGE = 6;

// Built-in project images an editor can pick for an article (admin can also upload their own, see below).
const NEWS_IMAGES = [
    'static/img/news-1.jpg'         => 'Protein shake',
    'static/img/news-2.jpg'         => 'Marathon',
    'static/img/news-3.jpg'         => 'Supplements',
    'static/img/sport-sections.jpg' => 'Sport sections',
    'static/img/gyms.jpg'           => 'Gym',
    'static/img/hero-1.jpg'         => 'Training (1)',
    'static/img/hero-2.jpg'         => 'Training (2)',
    'static/img/hero-3.jpg'         => 'Training (3)',
    'static/img/hero-4.jpg'         => 'Training (4)',
];

function news_public_where(): string
{
    return 'n.is_published = 1 AND n.published_at IS NOT NULL AND n.published_at <= NOW()';
}

/** Returns ['items' => [...], 'total' => int] for one page of published news, newest first. */
function list_published_news(int $page, int $perPage = NEWS_PER_PAGE): array
{
    $total = (int) db()->query('SELECT COUNT(*) FROM news_articles n WHERE ' . news_public_where())->fetchColumn();

    $offset = (max(1, $page) - 1) * $perPage;
    $items = db()->query(
        'SELECT n.id, n.slug, n.title, n.body, n.image_path, n.published_at, u.name AS author_name
         FROM news_articles n
         JOIN users u ON u.id = n.author_id
         WHERE ' . news_public_where() . '
         ORDER BY n.published_at DESC, n.id DESC
         LIMIT ' . (int) $perPage . ' OFFSET ' . (int) $offset
    )->fetchAll();

    return ['items' => $items, 'total' => $total];
}

function latest_news(int $limit = 3): array
{
    return list_published_news(1, $limit)['items'];
}

function find_published_news(string $slug): ?array
{
    $stmt = db()->prepare(
        'SELECT n.*, u.name AS author_name
         FROM news_articles n
         JOIN users u ON u.id = n.author_id
         WHERE n.slug = ? AND ' . news_public_where()
    );
    $stmt->execute([$slug]);

    return $stmt->fetch() ?: null;
}

// Neighbouring published articles for "older / newer" links on the single page.
function news_neighbours(array $article): array
{
    $base = 'SELECT n.slug, n.title FROM news_articles n WHERE ' . news_public_where();
    $params = [$article['published_at'], $article['published_at'], $article['id']];

    $older = db()->prepare($base . ' AND (n.published_at < ? OR (n.published_at = ? AND n.id < ?)) ORDER BY n.published_at DESC, n.id DESC LIMIT 1');
    $older->execute($params);
    $newer = db()->prepare($base . ' AND (n.published_at > ? OR (n.published_at = ? AND n.id > ?)) ORDER BY n.published_at ASC, n.id ASC LIMIT 1');
    $newer->execute($params);

    return ['older' => $older->fetch() ?: null, 'newer' => $newer->fetch() ?: null];
}

function news_excerpt(string $body, int $length = 160): string
{
    $text = trim(preg_replace('/\s+/u', ' ', $body) ?? '');

    return mb_strlen($text) > $length ? rtrim(mb_substr($text, 0, $length - 1)) . '…' : $text;
}

// Splits the plain-text body into paragraphs on blank lines; callers escape each one with e().
function news_paragraphs(string $body): array
{
    $parts = preg_split('/\R\s*\R/u', $body) ?: [];

    return array_values(array_filter(array_map('trim', $parts), static fn (string $p): bool => $p !== ''));
}

/**
 * Turns the plain-text body into typed blocks for news-single.php. Paragraphs are split on blank
 * lines; a few line prefixes give the article layout its extra elements:
 *   "## Title"          -> subtitle
 *   "> text"            -> quote (every line of the paragraph starts with ">")
 *   "- item"            -> bulleted list (every line starts with "-")
 *   "1. item"           -> numbered list (every line starts with a number and "." or ")")
 * The first ordinary paragraph becomes the lead. Values stay raw text; the template escapes them.
 */
function news_blocks(string $body): array
{
    $blocks = [];
    $hasLead = false;

    foreach (news_paragraphs($body) as $paragraph) {
        $lines = array_map('trim', preg_split('/\R/u', $paragraph) ?: []);
        $every = static fn (string $pattern): bool => count(array_filter($lines, static fn (string $l): bool => preg_match($pattern, $l) === 1)) === count($lines);

        if (count($lines) === 1 && preg_match('/^##\s+(.+)$/u', $lines[0], $m)) {
            $blocks[] = ['type' => 'subtitle', 'text' => $m[1]];
        } elseif ($every('/^>\s?/u')) {
            $blocks[] = ['type' => 'quote', 'text' => implode("\n", preg_replace('/^>\s?/u', '', $lines))];
        } elseif ($every('/^[-*]\s+\S/u')) {
            $blocks[] = ['type' => 'list', 'items' => preg_replace('/^[-*]\s+/u', '', $lines)];
        } elseif ($every('/^\d+[.)]\s+\S/u')) {
            $blocks[] = ['type' => 'numbered', 'items' => preg_replace('/^\d+[.)]\s+/u', '', $lines)];
        } else {
            $blocks[] = ['type' => $hasLead ? 'paragraph' : 'lead', 'text' => $paragraph];
            $hasLead = true;
        }
    }

    return $blocks;
}

/**
 * Escapes one piece of article text and turns the inline markers into HTML:
 *   ***text*** -> <strong><em>text</em></strong>,  **text** -> <strong>,  *text* -> <em>.
 * The text is escaped with e() FIRST, so the only tags in the result are the ones added here;
 * markers must hug the words ("** x **" stays literal). Line breaks become <br>.
 */
function news_inline(string $text): string
{
    $html = e($text);
    $html = preg_replace('/\*\*\*(?=\S)(.+?)(?<=\S)\*\*\*/us', '<strong><em>$1</em></strong>', $html) ?? $html;
    $html = preg_replace('/\*\*(?=\S)(.+?)(?<=\S)\*\*/us', '<strong>$1</strong>', $html) ?? $html;
    $html = preg_replace('/(?<![*\w])\*(?=[^\s*])(.+?)(?<=[^\s*])\*(?![*\w])/us', '<em>$1</em>', $html) ?? $html;

    return nl2br($html);
}

// Only built-in images or files uploaded through the admin form are rendered, whatever is stored in the column.
function news_image(?string $path): ?string
{
    if ($path === null || $path === '') {
        return null;
    }
    if (isset(NEWS_IMAGES[$path])) {
        return $path;
    }

    return is_news_upload($path) && is_file(news_upload_file($path)) ? $path : null;
}

/* ------------------------------------------------------------------ */
/* Image uploads (admin/news_form.php)                                 */
/* ------------------------------------------------------------------ */
// Uploaded files get a random name and an extension taken from the detected image type, never
// from the visitor's file name, so nothing but a real JPEG/PNG/WebP/GIF ever lands in the folder.

const NEWS_UPLOAD_DIR = 'static/uploads/news';
const NEWS_UPLOAD_MAX_BYTES = 5 * 1024 * 1024;
const NEWS_UPLOAD_TYPES = [
    IMAGETYPE_JPEG => 'jpg',
    IMAGETYPE_PNG  => 'png',
    IMAGETYPE_WEBP => 'webp',
    IMAGETYPE_GIF  => 'gif',
];

// True for paths this code itself generated, e.g. static/uploads/news/3f9c…e1.jpg.
function is_news_upload(?string $path): bool
{
    return $path !== null && preg_match('#^static/uploads/news/[a-f0-9]{32}\.(jpg|png|webp|gif)$#', $path) === 1;
}

function news_upload_file(string $path): string
{
    return dirname(__DIR__) . '/' . $path;
}

/** Checks one $_FILES entry. Returns null when no file was chosen, ['error' => msg] or ['ext' => 'jpg']. */
function check_news_upload(?array $file): ?array
{
    if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    $limitMb = NEWS_UPLOAD_MAX_BYTES / 1024 / 1024;
    $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
        return ['error' => "The image is too large. Maximum size is {$limitMb} MB."];
    }
    if ($error !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'] ?? '')) {
        return ['error' => 'The image could not be uploaded. Please try again.'];
    }
    if ((int) $file['size'] > NEWS_UPLOAD_MAX_BYTES) {
        return ['error' => "The image is too large. Maximum size is {$limitMb} MB."];
    }

    $info = @getimagesize($file['tmp_name']);
    if (!$info || !isset(NEWS_UPLOAD_TYPES[$info[2]])) {
        return ['error' => 'Upload a JPG, PNG, WebP or GIF image.'];
    }
    if ($info[0] > 8000 || $info[1] > 8000) {
        return ['error' => 'The image is too big (max 8000 × 8000 pixels).'];
    }

    return ['ext' => NEWS_UPLOAD_TYPES[$info[2]]];
}

// Moves a checked upload into static/uploads/news/ and returns its path relative to the app root.
function store_news_upload(array $file, string $ext): ?string
{
    $dir = news_upload_file(NEWS_UPLOAD_DIR);
    if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
        return null;
    }

    $path = NEWS_UPLOAD_DIR . '/' . bin2hex(random_bytes(16)) . '.' . $ext;

    return move_uploaded_file($file['tmp_name'], news_upload_file($path)) ? $path : null;
}

// Removes an uploaded file; built-in images and anything else are never touched.
function delete_news_upload(?string $path): void
{
    if (is_news_upload($path) && is_file(news_upload_file($path))) {
        unlink(news_upload_file($path));
    }
}

function news_date(?string $datetime): string
{
    return $datetime ? date('d.m.Y', strtotime($datetime)) : '';
}

// "25 April 2026" — the long date shown next to the "News" marker.
function news_date_long(?string $datetime): string
{
    return $datetime ? date('j F Y', strtotime($datetime)) : '';
}

// admin/section_form.php declares its own slugify(); the guard keeps both usable.
if (!function_exists('slugify')) {
    function slugify(string $value): string
    {
        $slug = mb_strtolower(trim($value));
        $slug = preg_replace('/[^a-z0-9]+/', '-', $slug) ?? '';

        return trim($slug, '-');
    }
}
