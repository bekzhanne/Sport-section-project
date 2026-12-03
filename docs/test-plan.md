# Test plan and results

Each case lists: preparation, steps, expected result, actual result, status and who checked it.
Status values: **Pass**, **Fail**, **Partial** (only part of the case was run), **Not run**.

**Environment for the recorded runs:** Windows 11, Open Server Panel 6, PHP 8.2 (built-in server for the HTTP checks), MySQL 8.0.45 with `ONLY_FULL_GROUP_BY` and `STRICT_TRANS_TABLES`. Data comes from `database/seed.php` (8 sections, 8 instructors, 8 venues, 4 published news and 1 draft, admin and 2 member accounts).

Requests were made with `curl` against the running app. **Browser-only behaviour (Fetch UI, responsive layout, keyboard use) still has to be checked by hand in a browser** and is marked so below.

## Summary

| № | Scenario | Owner | Status |
| --- | --- | --- | --- |
| T01 | Registration: valid, duplicate email, short password, empty field | №2 | Not run |
| T02 | Wrong password, then login and logout | №2 | Not run |
| T03 | Profile/password change with wrong current password or another user's email | №2 | Not run |
| T04 | Guest and regular user open admin pages and handlers directly | №2 | Partial |
| T05 | Admin role revoked or user deleted during a live session | №2 | Not run |
| T06 | Another user's booking ID or user_id is submitted | №2 | Not run |
| T07 | Repeated join/book, cancel/leave, repeated cancel/leave | №2 | Not run |
| T08 | Two users book the last place at the same time | №2 | Not run |
| T09 | User leaves a section vs. admin removes the membership | №2 | Not run |
| T10 | Bad/missing CSRF, ID 0/−1/text/array, unknown action | №2 | Partial |
| T11 | Impossible date, past class, duplicate time, capacity 0 or below members | №1 | Pass |
| T12 | Instructor/venue/section CRUD; deleting a reference that is in use | №1 | Pass |
| T13 | Clean install and migration of an old database copy | №1 | Pass |
| T14 | Reports: empty period, zeros, HAVING threshold, known seed totals | №1 | Pass |
| T15 | Catalog search, filters, sorting, pagination; fast typing; empty result | №3 | Partial |
| T16 | Fetch: success, HTTP error, network failure / DB error | №2 + №3 | Partial |
| T17 | HTML/SQL-like strings in search, names and news | №3 + №2 | Pass |
| T18 | News CRUD, drafts, other roles, unknown slug/ID, image upload, text formatting | №3 | Partial |
| T19 | All links; main path at 360/768/1280 px; keyboard use | №3 | Partial |
| T20 | Deployed version: member and admin journeys on hosting | All | Not run |

## Detailed cases for the catalog, news and interface (№3)

### T13 — Clean install and migration (run by №3 for the new tables; owner №1)

- **Preparation:** a database built from the previous `schema.sql` (5 tables, 1 user, 8 sections), backed up with `mysqldump`.
- **Steps:**
  1. Apply `002_instructors_venues.sql` and `003_news_articles.sql`, then run `php database/seed.php`.
  2. Import the new `schema.sql` into an empty test database, twice.
  3. Compare the columns and foreign keys of both databases through `information_schema`.
- **Expected:** both databases have the same 8 tables. All 8 existing sections are linked to an instructor and a venue. Existing rows are kept. Re-importing `schema.sql` causes no errors.
- **Actual:** the structure (columns, types, nullability, FKs, delete rules) matched exactly, and 8/8 sections were linked in both databases. The second import of `schema.sql` succeeded. The seed reported "kept" for existing rows on re-run.
- **Status:** Pass (2026-11-12, №3).

### T15 — Catalog search, filters, sorting, pagination

- **Preparation:** seed data, 8 active sections.
- **Steps and results (API `GET api/sections.php`):**

| Request | Expected | Actual |
| --- | --- | --- |
| no parameters | 8 items, sorted A–Z | 8, Basketball … Yoga |
| `q=box` | only Boxing | 1: Boxing |
| `venue_id=8` | sections in that venue | 1: Functional fitness |
| `available=1&sort=available_desc&per_page=3` | most free places first, 3 pages | Football, Strength training, Functional fitness; total 8, 3 pages |
| `page=3&per_page=3` | last 2 items | Volleyball, Yoga |
| `q=%` | `%` treated as text, not a wildcard | 0 items, `total_pages` 0 |

- **Server-rendered page:** `sections.php?q=yoga` showed "1 section found". `sections.php?page=2&per_page=3` showed "page 2 of 3". An invalid filter showed "Some filters were invalid and have been reset" without a PHP warning.
- **Still to check in a browser:** results update while typing (300 ms debounce), selects apply immediately, a slow older response never overwrites a newer one (AbortController and request ID), the URL updates, and Back/reload keeps the filters.
- **Status:** Partial. The server side passes; the browser checks have not been run.

### T16 — Fetch error handling (catalog part)

- **Actual (API):** wrong types return `400 invalid_parameter` with JSON, e.g. `instructor_id=abc`, `q[]=x`, `per_page=51`, `available=yes`, `sort=evil;DROP`. POST returns `405 method_not_allowed`. The Content-Type is always `application/json; charset=utf-8`. Uncaught errors become `500 server_error` and the details are only logged on the server.
- **Still to check in a browser:** stop MySQL or go offline and confirm the catalog shows the error box with "Try again" and the loading state ends.
- **Status:** Partial.

### T17 — Escaping of HTML/SQL-like input

- **Steps:**
  1. Search the API with `q=<script>`.
  2. As admin, create a published article titled `<script>alert(1)</script> Test news` with `<b>` in the body.
- **Expected:** the text is shown literally, nothing runs, and the queries keep their meaning.
- **Actual:** the search returned 0 items with no error. The article page contained 0 raw `<script>` tags; the title rendered as `&lt;script&gt;…` and the body as `First &lt;b&gt;para&lt;/b&gt;.`. Catalog cards are built with `textContent` in `catalog.js`.
- **Status:** Pass (2026-11-12, №3).

### T18 — News CRUD, drafts, roles

| Step | Expected | Actual |
| --- | --- | --- |
| Admin creates an article with a 2-character title, short text and the image path `../../etc/passwd` | 3 field errors, nothing saved | errors for title, image and text |
| Admin creates a valid published article | redirect `status=created`; article public | 302 → created; public page 200 |
| Second article with the same slug | "slug already used" error | shown |
| Admin unpublishes the article | public page 404 | 404 |
| Seed draft `gym-renovation-draft` | 404 publicly; not on `news.php` | 404; not listed |
| `news-single.php?slug=../x` and an unknown slug | 404 page | 404 |
| Delete with a bad CSRF token | rejected | `status=invalid_request` |
| Delete, then delete again | deleted, then not found | `deleted` → `not_found` |
| Member opens `admin/news_form.php` | no access | 302 → `mp.php` |
| `news.php?page=99` | empty-page message, no error | 200 with message |
| Old URL `news_item.php?slug=…` | 404 (page was renamed to `news-single.php`) | not run |
| Admin uploads a JPG / PNG on create and on edit | form reopens with "Image uploaded successfully." under the field; image shown on `news.php`, `news-single.php`, `mp.php` | not run |
| Upload a PDF, a PHP file renamed to `.jpg`, a 6 MB image | red error under the field, nothing saved | upload helpers reject all three (HTTP test against PHP's built-in server); full form not run |
| Replace an uploaded image, then delete the article | old file removed from `static/uploads/news/` each time | not run |
| Body with `**bold**`, `*italic*`, `## `, `> `, `- `, `1. ` and `<script>` | formatting rendered; script shown as text | `news_inline()` / `news_blocks()` behave as expected (CLI); page not run |
| B / I buttons and Ctrl+B / Ctrl+I in the admin form | selection wrapped / unwrapped, Ctrl+Z undoes | not run (browser) |

- **Status:** Partial. The first ten rows passed on 2026-11-12, when the single page was still `news_item.php`. The news pages, the admin form and the single-page URL changed afterwards (see `THIRD-DEV.md` §14), so the whole case must be re-run, including the new rows marked "not run".

### T19 — Links, responsive layout, keyboard

- **Actual:** none of the 17 requested pages contains `href="#"`. Header, footer, mobile menu, home services cards, "More" and "All news" all lead to real pages. The non-working RU/EN switch was removed. Every catalog and news-admin field has a visible `<label>`, and `:focus-visible` outlines were added.
- **Keyboard fixes after a code review (2026-11-22):** the desktop "Services" submenu now also opens on keyboard focus (`:focus-within`), not only on mouse hover; the closed mobile menu is `visibility: hidden`, so Tab no longer walks through its invisible links; the burger has `aria-expanded` / `aria-controls`, opening the menu moves focus to its close button, and Escape or the close button returns focus to the burger.
- **Still to check in a browser:** layout at 360/768/1280 px (including the redesigned news pages), Tab order through the menu (Services submenu, mobile menu open/close with Escape), filters and pagination, and tables scrolling inside `.table-scroll` without breaking the page.
- **Status:** Partial.

### T04 / T10 / T12 — parts covered by this module

- T04: a member requesting an admin news page is redirected and nothing changes.
- T10: news deletion with a wrong CSRF token is rejected; malformed catalog IDs are rejected with 400.
- T12: sections show the linked instructor and venue names. `ON DELETE RESTRICT` on `instructor_id` / `venue_id` blocks deleting an instructor or venue that is in use. Admin CRUD for instructors and venues is task A2 (№1) and is not built yet.

## Detailed cases for instructors, gyms, sections, classes and reports (№1)

**Environment for these runs (2026-12-02, №1):** PHP 8.3.6 built-in server, requests made with `curl` as `admin@kbtu-culturist.local`. MySQL 8.0.46 with `sql_mode` = `ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION`, database from `schema.sql` + `php database/seed.php` (run twice). The cases were first run on a SQLite copy of the schema and then re-run on MySQL; both runs gave the results below (ids and counts can differ slightly between fresh databases).

Found during the MySQL run and fixed: `schema.sql` had no `SET NAMES utf8mb4`, so a `mysql` client defaulting to latin1 stored "·" in gym names as "Â·". The file now sets the connection charset itself.

### T11 — Dates and capacity of classes and sections

- **Preparation:** `schema.sql` + `php database/seed.php`, signed in as `admin@kbtu-culturist.local`.
- **Steps** (Admin → Sections → *Classes* of Yoga, and Admin → Sections → *Edit*):
  1. Add a class on `30.02` (type `2027-02-30T18:00` if the browser blocks it).
  2. Add a class in the past (yesterday).
  3. Add a class at the same date and time as an existing class of the same section.
  4. Add a class with capacity 0.
  5. Edit an upcoming class that has bookings (e.g. the full Yoga class) and set its capacity below the number of confirmed bookings; then equal to it.
  6. Move an upcoming class with bookings to another future time.
  7. Open *Edit* for a past class (`sessions.php?section_id=…&edit=<past id>`).
  8. Edit the Yoga section and set capacity below its number of active members.
  9. Send the class form with a wrong CSRF token, and with array values (`starts_at[]=x`).
- **Expected:** steps 1–4 and 8 are refused with a clear message next to the field and nothing is saved; step 5 refuses the lower value and accepts the equal one; step 6 keeps the class id and all its bookings; step 7 shows "Past classes cannot be changed"; step 9 shows "The request could not be completed" or field errors, with no PHP warnings.
- **Actual:** 30 February → "Enter a real date and time. For example, 30 February does not exist."; past time → "A class can only be scheduled for a future date and time."; same time (also 18:00 vs 18:00:30) → "This section already has a class at that time."; capacity 0 → "Capacity must be a whole number from 1 to 500."; a class with 2 confirmed bookings set to 1 → "This class already has 2 bookings, so capacity can't be lower than 2.", 2 was saved; moved class kept its id and 3 booking rows; past class → "Past classes cannot be changed."; section capacity 2 with 3 members → "This section already has 3 active members, so capacity can't be lower than 3."; wrong CSRF → invalid request; arrays → field errors, no warnings.
- **MySQL re-run:** same messages; the full Yoga class (3 bookings) refused capacity 2 ("…can't be lower than 3.") and accepted 3; a moved class kept its id and bookings; Yoga capacity 3 with 4 active members was refused; the number of classes was the same before and after steps 1–4.
- **Status:** Pass (2026-12-02, №1, MySQL 8.0.46).

### T12 — Instructor, gym and section CRUD; deleting a reference that is in use

- **Preparation:** as T11. The seed adds instructor *Aliya Seitkali* and gym *KBTU Sports Hall · Studio 3*, which no section uses.
- **Steps:**
  1. Admin → Instructors: add an instructor; add another with an existing slug; add one with a 1-letter name; send the form with a wrong CSRF token.
  2. Rename an instructor who leads a section; open the public catalog.
  3. Delete an instructor who leads a section; delete *Aliya Seitkali*; send a delete for an unknown id and for id `-1`.
  4. Repeat 1–3 for Admin → Gyms (duplicate gym name instead of slug; *Studio 3* as the unused gym).
  5. Deactivate an instructor, then edit a section: check the dropdowns when creating a new section and when editing the section that already uses that instructor.
  6. Edit a section, choose another instructor and gym; try an instructor id that does not exist (edit the form in the browser tools); try an existing section slug.
- **Expected:** valid rows are created and listed with a success message; duplicates, short names and bad tokens are refused with a message; a rename shows up in the section list and catalog; deleting a used instructor/gym is refused with an explanation and the row stays; unused ones are deleted after a confirm dialog; an inactive instructor is not offered for new sections but stays selectable on its own section; unknown ids are refused.
- **Actual:** create → "Instructor added."; duplicate slug → "That URL slug is already used by another instructor."; 1-letter name → "Name must be between 2 and 120 characters."; bad CSRF → "Your session has expired."; rename updated the instructor and the linked section's text column; deleting a used instructor → "This instructor still leads 1 section(s), so it cannot be deleted…", row kept; unused → "Instructor deleted."; unknown id → "That instructor no longer exists."; id -1 → invalid request. Gyms: same results ("Another gym already has this name.", in-use refusal, delete, rename). Sections: unknown or inactive instructor for a new section → "Choose an instructor from the list."; a section keeps its now-inactive instructor; a section saved only as text could be linked to an instructor and a gym; duplicate slug → "That URL slug is already used by another section."
- **MySQL re-run:** all steps gave the same results, including the inactive instructor shown as "(inactive)" on its own section only, and renames visible in `sections.php`, `section.php` and `gyms.php`.
- **Status:** Pass (2026-12-02, №1, MySQL 8.0.46, via curl). The confirm dialogs before deleting still need one click-through in a browser.

### T14 — Reports: empty period, zeros, HAVING thresholds, known totals

- **Preparation:** a fresh database: `schema.sql`, then `php database/seed.php` **twice**.
- **Steps:**
  1. Check that the second seed run prints "kept" and adds no rows.
  2. Open Admin → Reports with the default filters (last 30 days to next 30 days, Q2 minimum 0, Q5 threshold 5).
  3. Compare Football and Yoga in Q2 and Q5 with a hand count from the seed plan in `database/seed.php`.
  4. Set both thresholds to 15.
  5. Choose a period with no classes (January 2020).
  6. Enter an impossible date (`2026-02-30`), a start date after the end date, and thresholds `-5` / `abc`.
- **Expected:** the seed is idempotent; Q2–Q5 show data; totals match the hand count (no row multiplication); higher thresholds remove sections; an empty period shows "No data…" in Q2/Q5 while Q3/Q4 still list every instructor and gym with zeros; invalid filters show field messages and the default period, without SQL errors.
- **Actual:** second seed run: "kept demo memberships, classes and bookings", row counts unchanged (9 users, 29 memberships, 50 classes, 120 bookings: 95 confirmed, 25 cancelled); no class over capacity; no booking without an active membership. Default filters: Q2 lists 8 sections; Football 7 classes, 140 places, 21 booked, 15%; Yoga 8 classes, 129 places, 17 booked, 1 full class, 13.2%; Q5 Football 21 confirmed / 6 cancelled / 6 members — all equal to the hand count. Thresholds 15 → 3 sections in Q2 and Q5. January 2020 → "No data for this period and threshold." (Q2) and "No section reaches the threshold in this period." (Q5); Q3/Q4 list everyone with 0, including *Aliya Seitkali* and *Studio 3*. Invalid filters → "Enter a real start date.", "The end date must be on or after the start date.", "Enter a whole number from 0 to 10 000.", default period shown.
- **MySQL re-run:** same totals; Q2–Q5 from `docs/sql-queries.md` run directly in MySQL matched `admin/reports.php` cell by cell, with no `ONLY_FULL_GROUP_BY` errors; PHP `date()` and MySQL `NOW()` through `db()` showed the same time.
- **Status:** Pass (2026-12-02, №1, MySQL 8.0.46).

## Cases owned by №2

Steps and expected results for T01–T10 and T20 are listed in TEAM_PLAN.md §8. The owner adds their detailed section here in the same format before the defence.
