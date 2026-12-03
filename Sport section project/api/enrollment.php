<?php
// POST api/enrollment.php — join/leave a section, book/cancel a class (TEAM_PLAN.md §4 "JSON-контракт").
// Body: application/x-www-form-urlencoded — action, section_id, session_id (book_class/cancel_class only),
// csrf_token. Success: {"ok":true,"data":{...}}. Error: {"ok":false,"error":{"code":...,"message":...}}.
// user_id is never taken from the request: it always comes from the session.
require __DIR__ . '/../includes/json.php';
require __DIR__ . '/../includes/session.php';
require __DIR__ . '/../includes/db.php';
require __DIR__ . '/../includes/enrollment.php';

json_require_method('POST');

// refresh_current_user() never redirects: a JSON endpoint must answer JSON, not an HTML redirect
// (TEAM_PLAN.md §4, "require_login() с HTML-редиректом напрямую для API не использовать").
if (!is_logged_in() || !refresh_current_user()) {
    json_error(401, 'login_required', 'Please log in to continue.');
}

// Business failure codes map to the HTTP status from TEAM_PLAN.md §4; anything else is 400.
const ENROLLMENT_ERROR_STATUS = [
    'unavailable'          => 404,
    'session_unavailable'  => 409,
    'section_full'         => 409,
    'session_full'         => 409,
    'membership_required'  => 409,
];

function post_field(string $key): string
{
    $value = $_POST[$key] ?? '';

    return is_string($value) ? $value : '';
}

if (!verify_csrf()) {
    json_error(403, 'invalid_csrf', 'Your session has expired. Please reload the page and try again.');
}

$action = post_field('action');
$sectionId = post_positive_int('section_id');
$sessionId = post_positive_int('session_id');
$userId = (int) current_user()['id'];

if (!$sectionId) {
    json_error(400, 'invalid_parameter', "Parameter 'section_id' must be a positive integer.");
}

if (in_array($action, ['book_class', 'cancel_class'], true) && !$sessionId) {
    json_error(400, 'invalid_parameter', "Parameter 'session_id' must be a positive integer.");
}

try {
    $result = match ($action) {
        'join_section'  => enroll_join_section($userId, $sectionId),
        'leave_section' => enroll_leave_section($userId, $sectionId),
        'book_class'    => enroll_book_class($userId, $sectionId, $sessionId),
        'cancel_class'  => enroll_cancel_class($userId, $sectionId, $sessionId),
        default         => json_error(400, 'invalid_parameter', "Unknown action '$action'."),
    };
} catch (EnrollmentError $e) {
    json_error(ENROLLMENT_ERROR_STATUS[$e->errorCode] ?? 400, $e->errorCode, $e->getMessage());
}

json_ok([
    'section_id'         => $sectionId,
    'session_id'         => $result['session_id'] ?? null,
    'membership_status'  => $result['membership_status'] ?? null,
    'booking_status'     => $result['booking_status'] ?? null,
    'available_places'   => $result['available_places'] ?? null,
    'booking_id'         => $result['booking_id'] ?? null,
]);
