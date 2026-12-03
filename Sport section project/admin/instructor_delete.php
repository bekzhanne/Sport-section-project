<?php
require __DIR__ . '/../includes/session.php';
require __DIR__ . '/../includes/admin_helpers.php';

require_admin();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST' || !verify_csrf()) {
    redirect('instructors.php?status=invalid_request');
}

$id = post_positive_int('id');
if (!$id) {
    redirect('instructors.php?status=invalid_request');
}

// An instructor that a section still uses is never deleted: the admin gets a clear message
// instead of a database error. The foreign key (ON DELETE RESTRICT) is the second line of defence.
$inUse = sections_using('instructor_id', $id);
if ($inUse > 0) {
    redirect('instructors.php?status=in_use&count=' . $inUse);
}

try {
    $stmt = db()->prepare('DELETE FROM instructors WHERE id = ?');
    $stmt->execute([$id]);
} catch (PDOException $ex) {
    if ($ex->getCode() !== '23000') {
        throw $ex;
    }
    redirect('instructors.php?status=in_use');
}

redirect('instructors.php?status=' . ($stmt->rowCount() > 0 ? 'deleted' : 'not_found'));
