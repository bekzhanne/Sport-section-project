<?php
// Admin reports Q2–Q5 (see docs/sql-queries.md). Each function takes a period [$from, $to)
// as 'Y-m-d H:i:s' strings and returns rows for a table on admin/reports.php.
//
// Bookings are always counted per class in a subquery first, so joining sections, classes and
// bookings never multiplies rows. Percentages use NULLIF so a zero capacity can't divide by zero.
// All queries work with ONLY_FULL_GROUP_BY: every selected column is grouped or aggregated.
require_once __DIR__ . '/db.php';

// Confirmed bookings per class, reused as a derived table by Q2–Q4.
const REPORT_BOOKED_PER_CLASS = "SELECT session_id, COUNT(*) AS booked_count
                                 FROM class_bookings
                                 WHERE status = 'booked'
                                 GROUP BY session_id";

/**
 * Q2 — class occupancy by section for the period: classes, places, confirmed bookings, full classes
 * and the fill rate. HAVING keeps only sections with at least $minBooked confirmed bookings.
 */
function report_class_occupancy(string $from, string $to, int $minBooked): array
{
    $stmt = db()->prepare(
        "SELECT s.id, s.name,
                COUNT(DISTINCT cs.id) AS classes,
                SUM(cs.capacity) AS places,
                SUM(COALESCE(b.booked_count, 0)) AS booked,
                SUM(CASE WHEN COALESCE(b.booked_count, 0) >= cs.capacity THEN 1 ELSE 0 END) AS full_classes,
                ROUND(100.0 * SUM(COALESCE(b.booked_count, 0)) / NULLIF(SUM(cs.capacity), 0), 1) AS fill_pct
         FROM sports_sections s
         JOIN class_sessions cs ON cs.section_id = s.id
         LEFT JOIN (" . REPORT_BOOKED_PER_CLASS . ") b ON b.session_id = cs.id
         WHERE cs.is_active = 1 AND cs.starts_at >= ? AND cs.starts_at < ?
         GROUP BY s.id, s.name
         HAVING SUM(COALESCE(b.booked_count, 0)) >= ?
         ORDER BY fill_pct DESC, s.name"
    );
    $stmt->bindValue(1, $from);
    $stmt->bindValue(2, $to);
    $stmt->bindValue(3, $minBooked, PDO::PARAM_INT);
    $stmt->execute();

    return $stmt->fetchAll();
}

/**
 * Q3 — instructor workload: sections, classes in the period, confirmed bookings and the average fill
 * rate of their classes. LEFT JOINs keep instructors with no sections or classes (shown with zeros).
 */
function report_instructor_load(string $from, string $to): array
{
    $stmt = db()->prepare(
        "SELECT i.id, i.name, i.is_active,
                COUNT(DISTINCT s.id) AS sections,
                COUNT(cs.id) AS classes,
                COALESCE(SUM(b.booked_count), 0) AS booked,
                ROUND(AVG(100.0 * COALESCE(b.booked_count, 0) / NULLIF(cs.capacity, 0)), 1) AS avg_fill_pct
         FROM instructors i
         LEFT JOIN sports_sections s ON s.instructor_id = i.id
         LEFT JOIN class_sessions cs ON cs.section_id = s.id
                                    AND cs.is_active = 1 AND cs.starts_at >= ? AND cs.starts_at < ?
         LEFT JOIN (" . REPORT_BOOKED_PER_CLASS . ") b ON b.session_id = cs.id
         GROUP BY i.id, i.name, i.is_active
         ORDER BY classes DESC, i.name"
    );
    $stmt->execute([$from, $to]);

    return $stmt->fetchAll();
}

/**
 * Q4 — gym usage: sections, classes in the period, booked places (SUM) and the latest class (MAX).
 * Gyms without classes stay in the list with zeros.
 */
function report_venue_usage(string $from, string $to): array
{
    $stmt = db()->prepare(
        "SELECT v.id, v.name, v.is_active,
                COUNT(DISTINCT s.id) AS sections,
                COUNT(cs.id) AS classes,
                COALESCE(SUM(b.booked_count), 0) AS booked_places,
                MAX(cs.starts_at) AS last_class
         FROM venues v
         LEFT JOIN sports_sections s ON s.venue_id = v.id
         LEFT JOIN class_sessions cs ON cs.section_id = s.id
                                    AND cs.is_active = 1 AND cs.starts_at >= ? AND cs.starts_at < ?
         LEFT JOIN (" . REPORT_BOOKED_PER_CLASS . ") b ON b.session_id = cs.id
         GROUP BY v.id, v.name, v.is_active
         ORDER BY booked_places DESC, v.name"
    );
    $stmt->execute([$from, $to]);

    return $stmt->fetchAll();
}

/**
 * Q5 — popular sections in the period: confirmed and cancelled bookings and distinct members who booked.
 * HAVING keeps sections with at least $minConfirmed confirmed bookings; the most booked come first.
 */
function report_popular_sections(string $from, string $to, int $minConfirmed): array
{
    $stmt = db()->prepare(
        "SELECT s.id, s.name, COALESCE(i.name, s.instructor) AS instructor,
                SUM(CASE WHEN b.status = 'booked' THEN 1 ELSE 0 END) AS confirmed,
                SUM(CASE WHEN b.status = 'cancelled' THEN 1 ELSE 0 END) AS cancelled,
                COUNT(DISTINCT CASE WHEN b.status = 'booked' THEN b.user_id END) AS members
         FROM sports_sections s
         LEFT JOIN instructors i ON i.id = s.instructor_id
         JOIN class_sessions cs ON cs.section_id = s.id
         JOIN class_bookings b ON b.session_id = cs.id
         WHERE cs.starts_at >= ? AND cs.starts_at < ?
         GROUP BY s.id, s.name, i.name, s.instructor
         HAVING SUM(CASE WHEN b.status = 'booked' THEN 1 ELSE 0 END) >= ?
         ORDER BY confirmed DESC, s.name"
    );
    $stmt->bindValue(1, $from);
    $stmt->bindValue(2, $to);
    $stmt->bindValue(3, $minConfirmed, PDO::PARAM_INT);
    $stmt->execute();

    return $stmt->fetchAll();
}
