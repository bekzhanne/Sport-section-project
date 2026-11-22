<?php
// Section catalog reader shared by sections.php, api/sections.php, instructor/gym pages.
// Contract: TEAM_PLAN.md §4 "Контракт чтения каталога".
require_once __DIR__ . '/db.php';

const CATALOG_DEFAULT_PER_PAGE = 8;
const CATALOG_MAX_PER_PAGE = 50;

// Sort keys map to fixed SQL fragments — the request string itself never reaches the SQL.
const CATALOG_SORTS = [
    'name_asc'       => 's.name ASC, s.id ASC',
    'name_desc'      => 's.name DESC, s.id DESC',
    'available_desc' => 'available_places DESC, s.name ASC, s.id ASC',
];

final class CatalogFilterError extends InvalidArgumentException
{
}

/**
 * Validates raw request input ($_GET) into catalog filters.
 * Empty strings mean "not set". Throws CatalogFilterError for wrong types or out-of-range values.
 */
function parse_catalog_filters(array $input): array
{
    $readString = static function (string $key) use ($input): string {
        $value = $input[$key] ?? '';
        if (!is_string($value)) {
            throw new CatalogFilterError("Parameter '$key' must be a single value.");
        }

        return trim($value);
    };
    $readId = static function (string $key, int $max = PHP_INT_MAX) use ($readString): ?int {
        $value = $readString($key);
        if ($value === '') {
            return null;
        }
        $validated = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => $max]]);
        if ($validated === false) {
            throw new CatalogFilterError($max === PHP_INT_MAX
                ? "Parameter '$key' must be a positive integer."
                : "Parameter '$key' must be an integer between 1 and $max.");
        }

        return $validated;
    };

    $q = $readString('q');
    if (mb_strlen($q) > 100) {
        throw new CatalogFilterError('Search text must be at most 100 characters.');
    }

    $sort = $readString('sort') ?: 'name_asc';
    if (!isset(CATALOG_SORTS[$sort])) {
        throw new CatalogFilterError('Unknown sort order.');
    }

    $available = $readString('available');
    if (!in_array($available, ['', '0', '1'], true)) {
        throw new CatalogFilterError("Parameter 'available' must be 0 or 1.");
    }

    return [
        'q'             => $q,
        'instructor_id' => $readId('instructor_id'),
        'venue_id'      => $readId('venue_id'),
        'available'     => $available === '1',
        'sort'          => $sort,
        'page'          => $readId('page') ?? 1,
        'per_page'      => $readId('per_page', CATALOG_MAX_PER_PAGE) ?? CATALOG_DEFAULT_PER_PAGE,
    ];
}

function catalog_default_filters(): array
{
    return parse_catalog_filters([]);
}

// Shared FROM/JOIN part. Membership counts come from a pre-aggregated subquery so that joining
// instructors/venues never multiplies rows and the outer query needs no GROUP BY.
function catalog_from_sql(): string
{
    return "FROM sports_sections s
            LEFT JOIN instructors i ON i.id = s.instructor_id
            LEFT JOIN venues v ON v.id = s.venue_id
            LEFT JOIN (
                SELECT section_id,
                       COUNT(*) AS active_members,
                       MAX(user_id = ?) AS has_membership
                FROM section_memberships
                WHERE status = 'active'
                GROUP BY section_id
            ) m ON m.section_id = s.id";
}

function catalog_select_sql(): string
{
    return "SELECT s.id, s.slug, s.name, s.description, s.capacity,
                   s.instructor_id, COALESCE(i.name, s.instructor) AS instructor, i.slug AS instructor_slug,
                   s.venue_id, COALESCE(v.name, s.location) AS location,
                   COALESCE(m.active_members, 0) AS active_members,
                   GREATEST(CAST(s.capacity AS SIGNED) - COALESCE(m.active_members, 0), 0) AS available_places,
                   COALESCE(m.has_membership, 0) AS has_membership ";
}

function catalog_normalize_row(array $row): array
{
    return [
        'id'               => (int) $row['id'],
        'slug'             => $row['slug'],
        'name'             => $row['name'],
        'description'      => $row['description'],
        'instructor_id'    => $row['instructor_id'] !== null ? (int) $row['instructor_id'] : null,
        'instructor'       => $row['instructor'],
        'instructor_slug'  => $row['instructor_slug'],
        'venue_id'         => $row['venue_id'] !== null ? (int) $row['venue_id'] : null,
        'location'         => $row['location'],
        'capacity'         => (int) $row['capacity'],
        'active_members'   => (int) $row['active_members'],
        'available_places' => (int) $row['available_places'],
        'has_membership'   => (int) $row['has_membership'] === 1,
    ];
}

/**
 * Q1: active sections with instructor, venue, member count, and free places.
 * Returns ['items' => [...], 'page' => int, 'per_page' => int, 'total' => int].
 */
function list_sections(array $filters, int $userId = 0): array
{
    $filters += catalog_default_filters();
    $where = ['s.is_active = 1'];
    $params = [];

    if ($filters['q'] !== '') {
        $like = '%' . addcslashes($filters['q'], '%_\\') . '%';
        $where[] = '(s.name LIKE ? OR s.description LIKE ? OR COALESCE(i.name, s.instructor) LIKE ? OR COALESCE(v.name, s.location) LIKE ?)';
        array_push($params, $like, $like, $like, $like);
    }
    if ($filters['instructor_id'] !== null) {
        $where[] = 's.instructor_id = ?';
        $params[] = $filters['instructor_id'];
    }
    if ($filters['venue_id'] !== null) {
        $where[] = 's.venue_id = ?';
        $params[] = $filters['venue_id'];
    }
    if ($filters['available']) {
        // Applied in SQL before COUNT and LIMIT, so totals and pages stay correct.
        $where[] = 'CAST(s.capacity AS SIGNED) - COALESCE(m.active_members, 0) > 0';
    }

    $whereSql = ' WHERE ' . implode(' AND ', $where);
    $from = catalog_from_sql();

    $countStmt = db()->prepare('SELECT COUNT(*) ' . $from . $whereSql);
    $countStmt->execute(array_merge([$userId], $params));
    $total = (int) $countStmt->fetchColumn();

    $perPage = (int) $filters['per_page'];
    $page = (int) $filters['page'];
    $offset = ($page - 1) * $perPage;

    $sql = catalog_select_sql() . $from . $whereSql
        . ' ORDER BY ' . CATALOG_SORTS[$filters['sort']]
        . ' LIMIT ' . $perPage . ' OFFSET ' . $offset;
    $stmt = db()->prepare($sql);
    $stmt->execute(array_merge([$userId], $params));

    return [
        'items'    => array_map('catalog_normalize_row', $stmt->fetchAll()),
        'page'     => $page,
        'per_page' => $perPage,
        'total'    => $total,
    ];
}

function find_section(int $id, int $userId = 0): ?array
{
    $stmt = db()->prepare(catalog_select_sql() . catalog_from_sql() . ' WHERE s.id = ? AND s.is_active = 1');
    $stmt->execute([$userId, $id]);
    $row = $stmt->fetch();

    return $row ? catalog_normalize_row($row) : null;
}

// Options for the catalog filter dropdowns: only references that have at least one active section.
function catalog_instructor_options(): array
{
    return db()->query(
        'SELECT i.id, i.name FROM instructors i
         WHERE EXISTS (SELECT 1 FROM sports_sections s WHERE s.instructor_id = i.id AND s.is_active = 1)
         ORDER BY i.name'
    )->fetchAll();
}

function catalog_venue_options(): array
{
    return db()->query(
        'SELECT v.id, v.name FROM venues v
         WHERE EXISTS (SELECT 1 FROM sports_sections s WHERE s.venue_id = v.id AND s.is_active = 1)
         ORDER BY v.name'
    )->fetchAll();
}

// "Alex Morgan" → "AM" for the instructor avatar placeholder (there are no instructor photos).
function person_initials(string $name): string
{
    $parts = preg_split('/\s+/u', trim($name)) ?: [];
    $letters = array_map(static fn (string $part): string => mb_strtoupper(mb_substr($part, 0, 1)), array_slice($parts, 0, 2));

    return implode('', $letters);
}
