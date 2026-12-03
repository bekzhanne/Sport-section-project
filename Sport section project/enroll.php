<?php
require __DIR__ . '/includes/session.php';
require __DIR__ . '/includes/db.php';
require __DIR__ . '/includes/enrollment.php';

require_login();

function enrollment_redirect(int $sectionId, string $status): void
{
    if ($sectionId > 0) {
        redirect('section.php?id=' . $sectionId . '&status=' . rawurlencode($status));
    }

    redirect('sections.php?status=' . rawurlencode($status));
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    redirect('sections.php');
}

$sectionId = post_positive_int('section_id');
if (!$sectionId) {
    enrollment_redirect(0, 'invalid_request');
}

if (!verify_csrf()) {
    enrollment_redirect((int) $sectionId, 'session_expired');
}

$action = $_POST['action'] ?? '';
$sessionId = post_positive_int('session_id');
$userId = (int) current_user()['id'];

try {
    $result = match (true) {
        $action === 'join_section' => enroll_join_section($userId, (int) $sectionId),
        $action === 'leave_section' => enroll_leave_section($userId, (int) $sectionId),
        $action === 'book_class' && $sessionId => enroll_book_class($userId, (int) $sectionId, (int) $sessionId),
        $action === 'cancel_class' && $sessionId => enroll_cancel_class($userId, (int) $sectionId, (int) $sessionId),
        default => throw new EnrollmentError('invalid_request', 'The request could not be completed. Please try again.'),
    };
} catch (EnrollmentError $e) {
    enrollment_redirect((int) $sectionId, $e->errorCode);
}

if ($result['code'] === 'booking_confirmed') {
    $_SESSION['booking_confirmation'] = [
        'booking_id' => $result['booking_id'],
        'section_id' => (int) $sectionId,
        'starts_at'  => $result['starts_at'],
    ];
}

enrollment_redirect((int) $sectionId, $result['code']);
