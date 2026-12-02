<?php
// Helpers shared by the admin pages for instructors, gyms, sections, classes and reports.
require_once __DIR__ . '/db.php';

// Same rule as includes/news.php: latin letters and digits, everything else becomes "-".
if (!function_exists('slugify')) {
    function slugify(string $value): string
    {
        $slug = mb_strtolower(trim($value));
        $slug = preg_replace('/[^a-z0-9]+/', '-', $slug) ?? '';

        return trim($slug, '-');
    }
}

function length_between(string $value, int $min, int $max): bool
{
    $length = mb_strlen($value);

    return $length >= $min && $length <= $max;
}

// Message for ?status=... on list pages, or null. Ignores arrays and unknown keys.
function admin_notice(array $messages): ?array
{
    $status = $_GET['status'] ?? '';

    return is_string($status) ? ($messages[$status] ?? null) : null;
}

/**
 * Strict parser for <input type="datetime-local"> values ("2026-12-05T18:00", optionally with seconds).
 * DateTime::createFromFormat() alone silently turns "2026-02-30T18:00" into 2 March, so the value is
 * also checked for parser warnings and must format back to exactly the same string.
 */
function parse_datetime_local(string $value): ?DateTimeImmutable
{
    foreach (['Y-m-d\TH:i', 'Y-m-d\TH:i:s'] as $format) {
        $date = DateTimeImmutable::createFromFormat('!' . $format, $value);
        $errors = DateTimeImmutable::getLastErrors();
        $hasWarnings = is_array($errors) && ($errors['warning_count'] > 0 || $errors['error_count'] > 0);
        if ($date !== false && !$hasWarnings && $date->format($format) === $value) {
            return $date;
        }
    }

    return null;
}

// Same strict check for a plain date ("2026-12-05") from <input type="date">.
function parse_date_ymd(string $value): ?DateTimeImmutable
{
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    $errors = DateTimeImmutable::getLastErrors();
    $hasWarnings = is_array($errors) && ($errors['warning_count'] > 0 || $errors['error_count'] > 0);

    return ($date !== false && !$hasWarnings && $date->format('Y-m-d') === $value) ? $date : null;
}

// Number of sections that point to an instructor or a venue (used before deleting one).
function sections_using(string $column, int $id): int
{
    if (!in_array($column, ['instructor_id', 'venue_id'], true)) {
        throw new InvalidArgumentException('Unknown reference column.');
    }
    $stmt = db()->prepare("SELECT COUNT(*) FROM sports_sections WHERE $column = ?");
    $stmt->execute([$id]);

    return (int) $stmt->fetchColumn();
}
