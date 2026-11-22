# KBTU culturist — sport sections

A website for the KBTU sports community. Visitors browse sport sections, instructors, gyms and news. Members join sections and book classes. Admins manage sections, class schedules, news, users and bookings.

The app is plain PHP (no framework) with PDO/MySQL and vanilla HTML/CSS/JS.

> The repository root is this folder. The PHP application itself lives in the nested
> **`Sport section project/`** folder. All app paths below are relative to that folder.

## Requirements

| Component | Version / notes |
| --- | --- |
| PHP | 8.1+ with the `pdo_mysql` and `mbstring` extensions |
| MySQL | 8.0+ (strict mode and `ONLY_FULL_GROUP_BY` are supported). MariaDB 10.6+ should also work but is untested. |
| Web server | Any that serves PHP: Open Server Panel 6, XAMPP, or `php -S` for a quick start |

## Quick start

### 1. Configure the database connection

Edit `includes/config.php`:

| Environment | `DB_HOST` |
| --- | --- |
| Open Server Panel 6 | the module name, e.g. `MySQL-8.0`. OSPanel gives each module its own IP, so `127.0.0.1` gives "connection refused". |
| XAMPP / local MySQL | `127.0.0.1` |

Defaults: port `3306`, database `kbtu_culturist`, user `root`, empty password.

### 2. Create the database

**Clean install (new database).** Import one file:

```bash
mysql -h <DB_HOST> -u root < "Sport section project/database/schema.sql"
```

It creates all 8 tables (`users`, `instructors`, `venues`, `sports_sections`, `section_memberships`, `class_sessions`, `class_bookings`, `news_articles`) and the base catalog. Running it again is safe. Do **not** run the migrations after a clean install, because `schema.sql` already includes them.

**Upgrading an existing database** (created from an older `schema.sql`). Apply only the migrations you don't have yet, in order:

| File | When to run | Re-runnable? |
| --- | --- | --- |
| `database/migrations/001_admin_profile_search.sql` | only if `users` has no `is_admin` column | no, it fails on a second run |
| `database/migrations/002_instructors_venues.sql` | if there is no `instructors` table | no (`ALTER TABLE`) |
| `database/migrations/003_news_articles.sql` | if there is no `news_articles` table | yes |

Migration 002 keeps every existing section, membership and booking. It copies the old free-text `instructor` / `location` values into the new `instructors` / `venues` tables and links them through `instructor_id` / `venue_id`. Back up first with `mysqldump kbtu_culturist > backup.sql`.

### 3. Load demo data

```bash
cd "Sport section project"
php database/seed.php
```

The seed script can be run repeatedly; rows are keyed by email or slug. It creates demo accounts and news articles (4 published, 1 draft), and fills in instructor and venue descriptions on upgraded databases.

| Role | Email | Password |
| --- | --- | --- |
| Admin | `admin@kbtu-culturist.local` | `Demo12345!` |
| Member | `aruzhan@kbtu-culturist.local` | `Demo12345!` |
| Member | `bekzat@kbtu-culturist.local` | `Demo12345!` |

To use another password, set the `SEED_PASSWORD` environment variable before running the seed. These accounts are for local demos only; never seed them on a public server.

### 4. Run

- **Open Server Panel**: point a project domain at the `Sport section project` folder (see `.osp/project.ini`) and open `https://kbtu-culturist.local`.
- **XAMPP**: place the folder under `htdocs` and open `http://localhost/<folder>/`. Links work from a sub-folder too (`APP_BASE` in `includes/session.php`).
- **Built-in server**: `php -S 127.0.0.1:8000 -t "Sport section project"`, then open `http://127.0.0.1:8000/`.

### Time zone

PHP (`date.timezone`) and MySQL (`time_zone`) must use the same zone. The app uses **UTC+5 (Almaty)**: Open Server's defaults are `Etc/GMT-5` for both. Class times and news publication times are stored as `Y-m-d H:i:s` in this zone.

## Site map

| Page | Purpose |
| --- | --- |
| `mp.php` | Home: hero, services, reviews, latest 3 published news |
| `sections.php` | Section catalog: search, instructor/gym filters, "available only", sorting, pagination. Updates through Fetch without reloading and still works without JS. |
| `section.php?id=` | Section details, join/leave, class schedule and booking |
| `instructors.php` / `instructor.php?slug=` | Instructor list and profile (their sections, next classes) |
| `gyms.php` | Venues and the sections training there |
| `news.php` / `news-single.php?slug=` | News list (paginated) and single article. Drafts and unknown slugs return 404. |
| `contacts.php` | About and contacts, address, gym locations ("Map" in the menu) |
| `register.php`, `login.php`, `profile.php`, `profile_edit.php` | Account pages |
| `admin/` | Dashboard, sections and classes, news CRUD, users, bookings (admins only) |

## JSON API

| Endpoint | Description |
| --- | --- |
| `GET api/sections.php` | Catalog search. Parameters: `q`, `instructor_id`, `venue_id`, `available` (`0`/`1`), `sort` (`name_asc`, `name_desc`, `available_desc`), `page`, `per_page` (≤ 50). |

Responses follow the team contract: `{"ok":true,"data":{...}}` or `{"ok":false,"error":{"code":"...","message":"..."}}`. The catalog response has `data.items` and `data.pagination` (`page`, `per_page`, `total`, `total_pages`). Invalid parameters return `400 invalid_parameter`, non-GET requests return `405`, and server errors return `500 server_error` (details go to the server log only).

The second asynchronous operation, `POST api/enrollment.php` (join/leave/book/cancel), belongs to the enrollment module (TEAM_PLAN.md, B2).

## Project structure

```
Sport section project/
├── admin/            admin pages (require_admin)
├── api/              JSON endpoints
├── database/         schema.sql, migrations/, seed.php
├── includes/         config, db, session, header/footer, catalog/news/json/pagination helpers
├── static/           styles/, scripts/ (script.js, validation.js, catalog.js, news-image.js, news-editor.js), img/, fonts/, uploads/news/
└── *.php             public pages
```

Page-specific scripts are loaded by setting `$pageScripts = ['static/scripts/name.js'];` before `includes/header.php` is included. The footer prints them with `asset()` cache busting.

## Team workflow

See [CONTRIBUTING.md](CONTRIBUTING.md) for branches, pull requests and file ownership. The test plan is in [docs/test-plan.md](docs/test-plan.md), hosting setup in [docs/deployment.md](docs/deployment.md), and the defense walkthrough in [docs/demo-scenario.md](docs/demo-scenario.md).
