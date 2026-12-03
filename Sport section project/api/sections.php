<?php
// GET api/sections.php — public catalog search used by static/scripts/catalog.js.
// Query: q, instructor_id, venue_id, available (0|1), sort (name_asc|name_desc|available_desc), page, per_page (≤ 50).
// 200 {"ok":true,"data":{"items":[...],"pagination":{page,per_page,total,total_pages}}}
// 400 invalid_parameter for wrong types / unknown sort; 405 for non-GET; 500 server_error.
require __DIR__ . '/../includes/json.php';
require __DIR__ . '/../includes/session.php';
require __DIR__ . '/../includes/catalog.php';
require __DIR__ . '/../includes/pagination.php';

json_require_method('GET');

try {
    $filters = parse_catalog_filters($_GET);
} catch (CatalogFilterError $e) {
    json_error(400, 'invalid_parameter', $e->getMessage());
}

// Session is read only to mark the visitor's own memberships; it is never taken from the query.
$userId = (int) (current_user()['id'] ?? 0);
session_write_close();

$result = list_sections($filters, $userId);

json_ok([
    'items' => array_map(static fn (array $section): array => $section + [
        'url'            => url('section.php?id=' . $section['id']),
        'instructor_url' => $section['instructor_slug'] !== null ? url('instructor.php?slug=' . rawurlencode($section['instructor_slug'])) : null,
    ], $result['items']),
    'pagination' => [
        'page'        => $result['page'],
        'per_page'    => $result['per_page'],
        'total'       => $result['total'],
        'total_pages' => total_pages($result['total'], $result['per_page']),
    ],
]);
