# Non-trivial SQL queries (Q1–Q8)

The end-term requirements ask for at least 8 non-trivial queries whose results are shown in the application. This file lists each query: what it shows, where it runs, its parameters, the screen where the result appears, and the SQL itself.

| ID | What it shows | Runs in | Screen | Owner | Status |
| --- | --- | --- | --- | --- | --- |
| Q1 | Section catalog with instructor, gym, members and free places; search, filters, sorting, pagination | `includes/catalog.php` → `list_sections()` | `sections.php`, `api/sections.php` | №1 reader, №3 UI | Done |
| Q2 | Class occupancy by section for a period, with a minimum-bookings threshold | `includes/reports.php` → `report_class_occupancy()` | `admin/reports.php` | №1 | Done |
| Q3 | Instructor workload and average fill rate of their classes | `includes/reports.php` → `report_instructor_load()` | `admin/reports.php` | №1 | Done |
| Q4 | Gym usage: classes, booked places, latest class | `includes/reports.php` → `report_venue_usage()` | `admin/reports.php` | №1 | Done |
| Q5 | Popular sections for a period, with a popularity threshold | `includes/reports.php` → `report_popular_sections()` | `admin/reports.php` | №1 | Done |
| Q6 | Members without upcoming active bookings | `admin/users.php` | `admin/users.php` filter | №2 | Done |
| Q7 | Confirmed and cancelled bookings per week of the class date | `admin/bookings.php` | `admin/bookings.php` summary | №2 | Done |
| Q8 | A member's booking history with section, time, gym, instructor and status; period and pagination | `profile.php` | `profile.php` | №2 | Done |

## Coverage of the requirements

| Requirement | Queries |
| --- | --- |
| Multi-table JOIN | Q1, Q2, Q3, Q4, Q5 |
| LEFT JOIN | Q1, Q2, Q3, Q4, Q5 |
| Subqueries | Q1 (pre-aggregated memberships), Q2–Q4 (pre-aggregated bookings per class) |
| COUNT / AVG / SUM / MAX | COUNT: Q1–Q5 · AVG: Q3 · SUM: Q2, Q4, Q5 · MAX: Q1, Q4 |
| GROUP BY and HAVING | GROUP BY: Q1 (subquery), Q2–Q5 · HAVING: Q2, Q5 |
| Filtering and sorting with several conditions | Q1 (text, instructor, gym, free places, sort), Q2 and Q5 (period + threshold, ordered) |
| Date-based queries and statistical reports | Q2, Q3, Q4, Q5 (period filter on `class_sessions.starts_at`) |
| At least 3 queries combining several tables with aggregates | Q2, Q3, Q4, Q5 |

## How the reports avoid wrong totals

- **No row multiplication.** Bookings are first counted per class in a subquery (`booked_count`), and only then joined to sections, instructors and gyms. Joining raw bookings and memberships together would multiply rows and inflate the sums.
- **No division by zero.** Percentages use `NULLIF(capacity, 0)`; a missing value is shown as "—".
- **Zeros stay visible.** Q3 and Q4 start from `instructors` / `venues` with `LEFT JOIN`, so an instructor or a gym without classes in the period is listed with 0.
- **Strict SQL mode.** Every selected column is either in `GROUP BY` or inside an aggregate, so the queries run with `ONLY_FULL_GROUP_BY`.
- **Safe parameters.** The period and thresholds are validated in `admin/reports.php` (real dates, `from ≤ to`, whole numbers 0–10 000) and passed as prepared-statement parameters. Invalid input never reaches SQL.

The period on `admin/reports.php` is inclusive: `from 00:00` up to, but not including, `to + 1 day 00:00`. Defaults: the last 30 days and the next 30 days, minimum bookings 0 (Q2), popularity threshold 5 (Q5).

---

## Q1 — Section catalog

- **Runs in:** `includes/catalog.php`, `list_sections(array $filters, int $userId)`.
- **Parameters:** current user id (for `has_membership`), optional search text `q`, `instructor_id`, `venue_id`, `available`, `sort` (mapped to a fixed SQL fragment), `page`, `per_page`.
- **Screen:** `sections.php` (and the JSON endpoint `api/sections.php` used by the dynamic catalog).

```sql
SELECT s.id, s.slug, s.name, s.description, s.capacity,
       s.instructor_id, COALESCE(i.name, s.instructor) AS instructor, i.slug AS instructor_slug,
       s.venue_id, COALESCE(v.name, s.location) AS location,
       COALESCE(m.active_members, 0) AS active_members,
       GREATEST(CAST(s.capacity AS SIGNED) - COALESCE(m.active_members, 0), 0) AS available_places,
       COALESCE(m.has_membership, 0) AS has_membership
FROM sports_sections s
LEFT JOIN instructors i ON i.id = s.instructor_id
LEFT JOIN venues v ON v.id = s.venue_id
LEFT JOIN (
    SELECT section_id, COUNT(*) AS active_members, MAX(user_id = ?) AS has_membership
    FROM section_memberships
    WHERE status = 'active'
    GROUP BY section_id
) m ON m.section_id = s.id
WHERE s.is_active = 1
  -- optional, added only when the filter is set:
  AND (s.name LIKE ? OR s.description LIKE ? OR COALESCE(i.name, s.instructor) LIKE ? OR COALESCE(v.name, s.location) LIKE ?)
  AND s.instructor_id = ?
  AND s.venue_id = ?
  AND CAST(s.capacity AS SIGNED) - COALESCE(m.active_members, 0) > 0
ORDER BY s.name ASC, s.id ASC   -- or one of the other whitelisted sort fragments
LIMIT 8 OFFSET 0;
```

A second query with the same `FROM … WHERE` and `SELECT COUNT(*)` gives the total for pagination.

## Q2 — Class occupancy by section

- **Runs in:** `includes/reports.php`, `report_class_occupancy($from, $to, $minBooked)`.
- **Parameters:** period start, period end (exclusive), minimum confirmed bookings (form field "Q2: minimum confirmed bookings").
- **Screen:** `admin/reports.php`, card "Q2 · Class occupancy by section". Section names link to the section's classes.

```sql
SELECT s.id, s.name,
       COUNT(DISTINCT cs.id) AS classes,
       SUM(cs.capacity) AS places,
       SUM(COALESCE(b.booked_count, 0)) AS booked,
       SUM(CASE WHEN COALESCE(b.booked_count, 0) >= cs.capacity THEN 1 ELSE 0 END) AS full_classes,
       ROUND(100.0 * SUM(COALESCE(b.booked_count, 0)) / NULLIF(SUM(cs.capacity), 0), 1) AS fill_pct
FROM sports_sections s
JOIN class_sessions cs ON cs.section_id = s.id
LEFT JOIN (
    SELECT session_id, COUNT(*) AS booked_count
    FROM class_bookings
    WHERE status = 'booked'
    GROUP BY session_id
) b ON b.session_id = cs.id
WHERE cs.is_active = 1 AND cs.starts_at >= ? AND cs.starts_at < ?
GROUP BY s.id, s.name
HAVING SUM(COALESCE(b.booked_count, 0)) >= ?
ORDER BY fill_pct DESC, s.name;
```

## Q3 — Instructor workload

- **Runs in:** `includes/reports.php`, `report_instructor_load($from, $to)`.
- **Parameters:** period start, period end (exclusive).
- **Screen:** `admin/reports.php`, card "Q3 · Instructor workload".

```sql
SELECT i.id, i.name, i.is_active,
       COUNT(DISTINCT s.id) AS sections,
       COUNT(cs.id) AS classes,
       COALESCE(SUM(b.booked_count), 0) AS booked,
       ROUND(AVG(100.0 * COALESCE(b.booked_count, 0) / NULLIF(cs.capacity, 0)), 1) AS avg_fill_pct
FROM instructors i
LEFT JOIN sports_sections s ON s.instructor_id = i.id
LEFT JOIN class_sessions cs ON cs.section_id = s.id
                           AND cs.is_active = 1 AND cs.starts_at >= ? AND cs.starts_at < ?
LEFT JOIN (
    SELECT session_id, COUNT(*) AS booked_count
    FROM class_bookings
    WHERE status = 'booked'
    GROUP BY session_id
) b ON b.session_id = cs.id
GROUP BY i.id, i.name, i.is_active
ORDER BY classes DESC, i.name;
```

The period condition sits in the `ON` clause, not in `WHERE`: a `WHERE` condition on `cs` would drop instructors without classes and lose the zeros.

## Q4 — Gym usage

- **Runs in:** `includes/reports.php`, `report_venue_usage($from, $to)`.
- **Parameters:** period start, period end (exclusive).
- **Screen:** `admin/reports.php`, card "Q4 · Gym usage".

```sql
SELECT v.id, v.name, v.is_active,
       COUNT(DISTINCT s.id) AS sections,
       COUNT(cs.id) AS classes,
       COALESCE(SUM(b.booked_count), 0) AS booked_places,
       MAX(cs.starts_at) AS last_class
FROM venues v
LEFT JOIN sports_sections s ON s.venue_id = v.id
LEFT JOIN class_sessions cs ON cs.section_id = s.id
                           AND cs.is_active = 1 AND cs.starts_at >= ? AND cs.starts_at < ?
LEFT JOIN (
    SELECT session_id, COUNT(*) AS booked_count
    FROM class_bookings
    WHERE status = 'booked'
    GROUP BY session_id
) b ON b.session_id = cs.id
GROUP BY v.id, v.name, v.is_active
ORDER BY booked_places DESC, v.name;
```

## Q5 — Popular sections

- **Runs in:** `includes/reports.php`, `report_popular_sections($from, $to, $minConfirmed)`.
- **Parameters:** period start, period end (exclusive), popularity threshold (form field "Q5: popularity threshold").
- **Screen:** `admin/reports.php`, card "Q5 · Popular sections".

```sql
SELECT s.id, s.name, COALESCE(i.name, s.instructor) AS instructor,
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
ORDER BY confirmed DESC, s.name;
```

Here bookings are joined directly, without a subquery, because only bookings are counted (no memberships or capacities in the same query), so no row is counted twice.

## Q6 — Members without upcoming bookings

- **Runs in:** `admin/users.php`, filter `filter=no_upcoming_bookings`.
- **Parameters:** page/offset; the optional name/email search (`q`) is combined with the same `WHERE`.
- **Screen:** `admin/users.php`, "Q6 · No upcoming bookings" tab.

```sql
SELECT u.id, u.name, u.email, u.phone, u.is_admin, u.created_at,
       COUNT(DISTINCT CASE WHEN m.status = 'active' THEN m.id END) AS active_sections
FROM users u
LEFT JOIN section_memberships m ON m.user_id = u.id
WHERE EXISTS (SELECT 1 FROM section_memberships m2 WHERE m2.user_id = u.id AND m2.status = 'active')
  AND NOT EXISTS (
        SELECT 1 FROM class_bookings b
        INNER JOIN class_sessions cs ON cs.id = b.session_id
        WHERE b.user_id = u.id AND b.status = 'booked' AND cs.starts_at > NOW()
      )
GROUP BY u.id
ORDER BY u.created_at DESC
LIMIT 20 OFFSET 0;
```

Scoped to users who hold at least one active membership — a user who never joined a section is not an interesting result for this report. A second query with the same `WHERE` and `SELECT COUNT(*)` gives the total for pagination.

## Q7 — Bookings by week of class date

- **Runs in:** `admin/bookings.php`.
- **Parameters:** none (last 12 weeks with any booking).
- **Screen:** `admin/bookings.php`, "Q7 · Bookings by week of class date" card.

```sql
SELECT YEARWEEK(cs.starts_at, 3) AS year_week,
       MIN(DATE(cs.starts_at)) AS week_start,
       SUM(CASE WHEN b.status = 'booked' THEN 1 ELSE 0 END) AS confirmed,
       SUM(CASE WHEN b.status = 'cancelled' THEN 1 ELSE 0 END) AS cancelled
FROM class_bookings b
INNER JOIN class_sessions cs ON cs.id = b.session_id
GROUP BY YEARWEEK(cs.starts_at, 3)
ORDER BY year_week DESC
LIMIT 12;
```

`YEARWEEK(…, 3)` uses the ISO week (Monday start), so `week_start` lines up with the calendar week. This reads the current state of `class_bookings.status`, not a log of individual cancel events.

## Q8 — Member's booking history

- **Runs in:** `profile.php`.
- **Parameters:** user id from the session (never from the request), optional `from` / `to` date filters, page/offset.
- **Screen:** `profile.php#bookings`.

```sql
SELECT b.id, b.status, cs.id AS session_id, cs.section_id, cs.starts_at,
       s.name AS section_name, COALESCE(v.name, s.location) AS location,
       COALESCE(i.name, s.instructor) AS instructor
FROM class_bookings b
INNER JOIN class_sessions cs ON cs.id = b.session_id
INNER JOIN sports_sections s ON s.id = cs.section_id
LEFT JOIN venues v ON v.id = s.venue_id
LEFT JOIN instructors i ON i.id = s.instructor_id
WHERE b.user_id = ?
  AND cs.starts_at >= ?   -- only when "from" is set
  AND cs.starts_at < ?    -- only when "to" is set (day after, so "to" is inclusive)
ORDER BY cs.starts_at DESC
LIMIT 10 OFFSET 0;
```

A second query with the same `WHERE` and `SELECT COUNT(*)` gives the total for pagination. An invalid `from`/`to` is ignored rather than rejected, since this is a read-only filter on the member's own data.

## Demo data for the reports

`php database/seed.php` (from the `Sport section project` folder) adds, relative to the day it runs: 8 member accounts, memberships in 7 sections (one section with none, two cancelled memberships), classes 21, 14, 7 and 2 days ago and 5 days ahead, bookings with every fourth past booking cancelled, one full upcoming yoga class (3 places, 3 bookings) and an instructor and a gym that no section uses. This gives non-empty results, a full class, zeros in Q3/Q4 and rows that a higher HAVING threshold removes. The block runs once; a second run reports "kept".
