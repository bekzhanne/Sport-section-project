-- Clean install: creates the full 8-table structure and the base catalog data.
-- For an EXISTING database created from an older schema.sql, do not re-run this file;
-- apply the files in database/migrations/ instead (see README.md → "Database").
-- Read this file as UTF-8 whatever the mysql client's default is (otherwise "·" in names becomes "Â·").
SET NAMES utf8mb4;

CREATE DATABASE IF NOT EXISTS kbtu_culturist
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE kbtu_culturist;

CREATE TABLE IF NOT EXISTS users (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name          VARCHAR(100) NOT NULL,
    email         VARCHAR(255) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    is_admin      TINYINT(1)   NOT NULL DEFAULT 0,
    phone         VARCHAR(20)  NULL,
    birth_date    DATE         NULL,
    created_at    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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

-- `instructor` / `location` text columns are kept during the transition to instructor_id / venue_id
-- (see TEAM_PLAN.md §4): readers prefer the joined name and fall back to the text column.
CREATE TABLE IF NOT EXISTS sports_sections (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    slug          VARCHAR(80) NOT NULL,
    name          VARCHAR(120) NOT NULL,
    description   TEXT NOT NULL,
    instructor    VARCHAR(120) NOT NULL,
    instructor_id INT UNSIGNED NULL,
    location      VARCHAR(160) NOT NULL,
    venue_id      INT UNSIGNED NULL,
    capacity      SMALLINT UNSIGNED NOT NULL DEFAULT 20,
    is_active     TINYINT(1) NOT NULL DEFAULT 1,
    created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_sports_sections_slug (slug),
    KEY ix_sections_instructor (instructor_id),
    KEY ix_sections_venue (venue_id),
    CONSTRAINT fk_sections_instructor FOREIGN KEY (instructor_id) REFERENCES instructors (id) ON DELETE RESTRICT,
    CONSTRAINT fk_sections_venue FOREIGN KEY (venue_id) REFERENCES venues (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS section_memberships (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id    INT UNSIGNED NOT NULL,
    section_id INT UNSIGNED NOT NULL,
    status     ENUM('active', 'cancelled') NOT NULL DEFAULT 'active',
    joined_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_section_membership (user_id, section_id),
    KEY ix_memberships_section_status (section_id, status),
    CONSTRAINT fk_memberships_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_memberships_section FOREIGN KEY (section_id) REFERENCES sports_sections (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS class_sessions (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    section_id INT UNSIGNED NOT NULL,
    starts_at  DATETIME NOT NULL,
    capacity   SMALLINT UNSIGNED NOT NULL DEFAULT 20,
    is_active  TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_section_session_start (section_id, starts_at),
    KEY ix_sessions_start (starts_at),
    CONSTRAINT fk_sessions_section FOREIGN KEY (section_id) REFERENCES sports_sections (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS class_bookings (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id    INT UNSIGNED NOT NULL,
    session_id INT UNSIGNED NOT NULL,
    status     ENUM('booked', 'cancelled') NOT NULL DEFAULT 'booked',
    booked_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_class_booking (user_id, session_id),
    KEY ix_bookings_session_status (session_id, status),
    CONSTRAINT fk_bookings_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_bookings_session FOREIGN KEY (session_id) REFERENCES class_sessions (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Author deletion is RESTRICTed so published news never loses its author.
CREATE TABLE IF NOT EXISTS news_articles (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    author_id    INT UNSIGNED NOT NULL,
    slug         VARCHAR(120) NOT NULL,
    title        VARCHAR(200) NOT NULL,
    body         TEXT NOT NULL,
    image_path   VARCHAR(255) NULL,
    is_published TINYINT(1) NOT NULL DEFAULT 0,
    published_at DATETIME NULL,
    created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_news_slug (slug),
    KEY ix_news_published (is_published, published_at),
    CONSTRAINT fk_news_author FOREIGN KEY (author_id) REFERENCES users (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO instructors (slug, name, specialty, bio) VALUES
    ('alex-morgan', 'Alex Morgan', 'Strength & conditioning', 'Certified strength coach focused on safe technique and steady progression for beginners and experienced lifters alike.'),
    ('amina-sadykova', 'Amina Sadykova', 'Yoga & mobility', 'Yoga teacher with a background in physiotherapy; her classes balance mobility, breathing, and recovery.'),
    ('daniyar-karimov', 'Daniyar Karimov', 'Boxing', 'Former national-level amateur boxer who teaches footwork, defence, and conditioning in a disciplined, friendly group.'),
    ('timur-nurlan', 'Timur Nurlan', 'Basketball', 'University team coach who builds shooting fundamentals, team play, and game sense.'),
    ('arman-bek', 'Arman Bek', 'Football', 'Football coach who runs inclusive sessions for every level, from ball control drills to full matches.'),
    ('madina-kassen', 'Madina Kassen', 'Swimming', 'Swimming instructor and lifeguard who helps students improve technique, breathing, and endurance.'),
    ('nursultan-ali', 'Nursultan Ali', 'Volleyball', 'Volleyball player and coach specialising in serves, positioning, and team coordination.'),
    ('dana-ospan', 'Dana Ospan', 'Functional fitness', 'Functional training coach who designs adaptable circuits combining strength, balance, and cardio.');

INSERT IGNORE INTO venues (name, address, description) VALUES
    ('KBTU Sports Hall · Gym 1', 'Tole bi 59, Almaty — Sports Hall, ground floor', 'Free weights, racks, and machines for strength training.'),
    ('KBTU Sports Hall · Studio 1', 'Tole bi 59, Almaty — Sports Hall, 2nd floor', 'Open studio for functional and circuit training.'),
    ('KBTU Sports Hall · Studio 2', 'Tole bi 59, Almaty — Sports Hall, 2nd floor', 'Quiet studio with mats for yoga and stretching.'),
    ('KBTU Sports Hall · Ring', 'Tole bi 59, Almaty — Sports Hall, ground floor', 'Boxing ring with heavy bags and a conditioning area.'),
    ('KBTU Sports Hall · Court 1', 'Tole bi 59, Almaty — Sports Hall, main court', 'Indoor basketball court.'),
    ('KBTU Sports Hall · Court 2', 'Tole bi 59, Almaty — Sports Hall, second court', 'Indoor volleyball court.'),
    ('KBTU Sports Ground', 'Tole bi 59, Almaty — outdoor ground behind the main building', 'Outdoor artificial-turf football pitch.'),
    ('KBTU Pool', 'Tole bi 59, Almaty — Sports Hall, basement level', '25-metre indoor swimming pool.');

INSERT IGNORE INTO sports_sections (slug, name, description, instructor, location, capacity) VALUES
    ('strength-training', 'Strength training', 'Build strength and confidence with coached resistance training for different experience levels.', 'Alex Morgan', 'KBTU Sports Hall · Gym 1', 20),
    ('yoga', 'Yoga', 'Improve mobility, balance, and recovery through guided yoga practice.', 'Amina Sadykova', 'KBTU Sports Hall · Studio 2', 18),
    ('boxing', 'Boxing', 'Learn boxing fundamentals, footwork, and conditioning in a coached group.', 'Daniyar Karimov', 'KBTU Sports Hall · Ring', 16),
    ('basketball', 'Basketball', 'Practice team skills, shooting, and match play on the indoor court.', 'Timur Nurlan', 'KBTU Sports Hall · Court 1', 16),
    ('football', 'Football', 'Train ball control, passing, and team play in a welcoming group.', 'Arman Bek', 'KBTU Sports Ground', 20),
    ('swimming', 'Swimming', 'Develop swimming technique and endurance with instructor guidance.', 'Madina Kassen', 'KBTU Pool', 12),
    ('volleyball', 'Volleyball', 'Work on serves, movement, and team coordination through drills and games.', 'Nursultan Ali', 'KBTU Sports Hall · Court 2', 16),
    ('functional-fitness', 'Functional fitness', 'Combine strength, balance, and cardio exercises in adaptable circuits.', 'Dana Ospan', 'KBTU Sports Hall · Studio 1', 18);

-- Link sections to the instructor / venue rows by their (currently identical) text values.
UPDATE sports_sections s JOIN instructors i ON i.name = s.instructor SET s.instructor_id = i.id WHERE s.instructor_id IS NULL;
UPDATE sports_sections s JOIN venues v ON v.name = s.location SET s.venue_id = v.id WHERE s.venue_id IS NULL;

INSERT IGNORE INTO class_sessions (section_id, starts_at, capacity)
SELECT id, TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 1 DAY), '18:00:00'), capacity
FROM sports_sections
WHERE is_active = 1;

INSERT IGNORE INTO class_sessions (section_id, starts_at, capacity)
SELECT id, TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 8 DAY), '18:00:00'), capacity
FROM sports_sections
WHERE is_active = 1;

-- News articles need an author account, so they are created by `database/seed.php`
-- (which also creates the demo admin/user accounts with password_hash()).
