-- Upgrade an EXISTING kbtu_culturist database (created by an older schema.sql) to the
-- instructors / venues structure. Run ONCE. Not needed after a clean install of the current
-- schema.sql — that file already contains these tables and columns.
-- Existing sections, memberships, and bookings are kept untouched; the old text columns
-- `instructor` / `location` stay in place as a fallback.
USE kbtu_culturist;

CREATE TABLE IF NOT EXISTS instructors (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    slug       VARCHAR(80)  NOT NULL,
    name       VARCHAR(120) NOT NULL,
    specialty  VARCHAR(120) NOT NULL DEFAULT '',
    bio        TEXT         NOT NULL,
    is_active  TINYINT(1)   NOT NULL DEFAULT 1,
    created_at TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_instructors_slug (slug),
    KEY ix_instructors_active_name (is_active, name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS venues (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name        VARCHAR(160) NOT NULL,
    address     VARCHAR(255) NOT NULL DEFAULT '',
    description TEXT         NOT NULL,
    is_active   TINYINT(1)   NOT NULL DEFAULT 1,
    created_at  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_venues_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE sports_sections
    ADD COLUMN instructor_id INT UNSIGNED NULL AFTER instructor,
    ADD COLUMN venue_id      INT UNSIGNED NULL AFTER location,
    ADD KEY ix_sections_instructor (instructor_id),
    ADD KEY ix_sections_venue (venue_id),
    ADD CONSTRAINT fk_sections_instructor FOREIGN KEY (instructor_id) REFERENCES instructors (id) ON DELETE RESTRICT,
    ADD CONSTRAINT fk_sections_venue FOREIGN KEY (venue_id) REFERENCES venues (id) ON DELETE RESTRICT;

-- Move existing free-text values into the new reference tables.
INSERT IGNORE INTO instructors (slug, name, bio)
SELECT COALESCE(NULLIF(TRIM(BOTH '-' FROM LOWER(REGEXP_REPLACE(t.name, '[^A-Za-z0-9]+', '-'))), ''), LEFT(MD5(t.name), 12)),
       t.name,
       ''
FROM (SELECT DISTINCT TRIM(instructor) AS name FROM sports_sections WHERE TRIM(instructor) <> '') t;

INSERT IGNORE INTO venues (name, description)
SELECT DISTINCT TRIM(location), '' FROM sports_sections WHERE TRIM(location) <> '';

UPDATE sports_sections s JOIN instructors i ON i.name = TRIM(s.instructor) SET s.instructor_id = i.id WHERE s.instructor_id IS NULL;
UPDATE sports_sections s JOIN venues v ON v.name = TRIM(s.location) SET s.venue_id = v.id WHERE s.venue_id IS NULL;

-- Check: sections that could not be linked (should return 0 rows).
-- SELECT id, name, instructor, location FROM sports_sections WHERE instructor_id IS NULL OR venue_id IS NULL;
