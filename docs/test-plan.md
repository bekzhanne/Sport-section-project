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
| T11 | Impossible date, past class, duplicate time, capacity 0 or below members | №1 | Not run |
| T12 | Instructor/venue/section CRUD; deleting a reference that is in use | №1 | Partial |
| T13 | Clean install and migration of an old database copy | №1 | Pass |
| T14 | Reports: empty period, zeros, HAVING threshold, known seed totals | №1 | Not run |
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

## Cases owned by №1 and №2

Steps and expected results for T01–T12, T14 and T20 are listed in TEAM_PLAN.md §8. Each owner adds their detailed section here in the same format before the defence.
