<?php
require __DIR__ . '/../includes/session.php';
require __DIR__ . '/../includes/db.php';
require __DIR__ . '/../includes/enrollment.php';

require_admin();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST' || !verify_csrf()) {
    redirect('bookings.php?status=invalid_request');
}

$id = post_positive_int('id');
$type = $_POST['type'] ?? '';

if (!$id || !in_array($type, ['membership', 'booking'], true)) {
    redirect('bookings.php?status=invalid_request');
}

try {
    if ($type === 'membership') {
        // Same transaction a self-service "leave" uses: the membership is cancelled and every
        // future booking of that user in that section goes with it (TEAM_PLAN.md §2, fix 1).
        enroll_admin_cancel_membership($id);
    } else {
        enroll_admin_cancel_booking($id);
    }
} catch (EnrollmentError) {
    redirect('bookings.php?status=invalid_request');
}

redirect('bookings.php?status=cancelled');
