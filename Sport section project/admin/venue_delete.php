<?php
require __DIR__ . '/../includes/session.php';
require __DIR__ . '/../includes/admin_helpers.php';

require_admin();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST' || !verify_csrf()) {
    redirect('venues.php?status=invalid_request');
}

$id = post_positive_int('id');
if (!$id) {
    redirect('venues.php?status=invalid_request');
}

// A gym that a section still uses is never deleted: the admin gets a clear message
// instead of a database error. The foreign key (ON DELETE RESTRICT) is the second line of defence.
$inUse = sections_using('venue_id', $id);
if ($inUse > 0) {
    redirect('venues.php?status=in_use&count=' . $inUse);
}

try {
    $stmt = db()->prepare('DELETE FROM venues WHERE id = ?');
    $stmt->execute([$id]);
} catch (PDOException $ex) {
    if ($ex->getCode() !== '23000') {
        throw $ex;
    }
    redirect('venues.php?status=in_use');
}

redirect('venues.php?status=' . ($stmt->rowCount() > 0 ? 'deleted' : 'not_found'));
