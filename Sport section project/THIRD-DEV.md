# Third Developer (№3): what was added and how it works

This file describes the work of team member №3 from `TEAM_PLAN.md`: the public catalog, news, the shared interface, and project assembly (tasks **C1–C4**). It also covers the instructor pages and the database parts that these pages needed.

For each feature you'll find which files were added or changed, what each function does, and why it was built that way.

---

## 1. Summary

| Task | Result |
| --- | --- |
| **C1** Dynamic catalog | `sections.php` with search, instructor and gym filters, "available only", sorting and pagination. `catalog.js` refreshes the results through `api/sections.php` without reloading the page. |
| **C2** News from the database | `news.php` (list), `news-single.php` (single article), admin CRUD in `admin/news*.php`, and the latest 3 articles on `mp.php`. |
| Instructors | `instructors.php` (list) and `instructor.php` (single profile). |
| **C3** Shared interface | Every `href="#"` was replaced with a real link. New pages `gyms.php` and `contacts.php`. A News tab in the admin menu. Support for page-specific scripts (`$pageScripts`). New CSS and responsive rules. |
| **C4** Assembly | `README.md`, `CONTRIBUTING.md`, a PR template, a GitHub Actions lint check, `.gitignore` and `docs/test-plan.md`, all in the Git root. |
| Database (needed by the pages) | 3 new tables (`instructors`, `venues`, `news_articles`), migrations 002 and 003, and a demo-data seeder. |

> Note for the team: the database tables, the catalog reader (`includes/catalog.php`) and the JSON helper (`includes/json.php`) belong to №1 and №2 in the plan. They were written here because the pages could not work without them. They follow the formats agreed in TEAM_PLAN.md §4.

---

## 2. File map

### New files

```
api/sections.php                         GET JSON endpoint for the catalog
includes/catalog.php                     catalog reader (list_sections, find_section, filters)
includes/news.php                        news readers and helpers
includes/json.php                        JSON response helpers + API error handling
includes/pagination.php                  page-number helpers + pagination HTML
static/scripts/catalog.js                Fetch-based catalog
static/scripts/news-image.js             instant check + preview for the admin image upload field
static/scripts/news-editor.js            Bold / Italic buttons and Ctrl+B / Ctrl+I for the article text
static/img/banner-news-bg.jpg            banner background of news.php (from the Changan project)
static/uploads/news/                     uploaded news images (.gitkeep + .htaccess are tracked, images are not)
news.php, news-single.php                news list and single article (news-single.php was news_item.php)
instructors.php, instructor.php          instructor list and profile
gyms.php                                 venues and the sections that train there
contacts.php                             "About & contacts" (the Map link)
admin/news.php                           admin list of articles
admin/news_form.php                      create / edit article
admin/news_delete.php                    delete article
database/migrations/002_instructors_venues.sql
database/migrations/003_news_articles.sql
database/seed.php                        demo accounts, news, instructor and venue details
```

In the Git root: `README.md`, `CONTRIBUTING.md`, `.gitignore`, `.github/pull_request_template.md`, `.github/workflows/php-lint.yml`, `docs/test-plan.md`.

### Changed files

| File | Change |
| --- | --- |
| `database/schema.sql` | Now creates all 8 tables and links sections to instructors and venues |
| `sections.php` | Rewritten on top of the catalog reader; new filters and pagination |
| `mp.php` | Real news from the database; services cards and the "More" button lead to real pages |
| `includes/header.php` | Links to News, Instructors, Gyms and Map; non-working RU/EN switch removed |
| `includes/footer.php` | Same links; `$pageScripts` loop |
| `admin/_nav.php` | News tab; absolute links; `aria-current` |
| `admin/index.php` | "Write a news article" quick link |
| `static/styles/styles.css` | Styles for the new components (added at the end of the file) |

---

## 3. Database

### 3.1 New tables

| Table | Main columns | Relations |
| --- | --- | --- |
| `instructors` | `id`, `slug` (unique), `name`, `specialty`, `bio`, `is_active` | `sports_sections.instructor_id → instructors.id` |
| `venues` | `id`, `name` (unique), `address`, `description`, `is_active` | `sports_sections.venue_id → venues.id` |
| `news_articles` | `id`, `author_id`, `slug` (unique), `title`, `body`, `image_path`, `is_published`, `published_at`, `created_at`, `updated_at` | `news_articles.author_id → users.id` |

That brings the total to **8 related tables**: `users`, `instructors`, `venues`, `sports_sections`, `section_memberships`, `class_sessions`, `class_bookings`, `news_articles`.

### 3.2 Design decisions

- **`ON DELETE RESTRICT`** on `instructor_id`, `venue_id` and `author_id`. An instructor or gym that a section uses cannot be deleted, and a news author cannot be deleted while their articles exist. This prevents broken links in the data.
- **The old text columns stay.** `sports_sections.instructor` and `location` are still there. Readers use `COALESCE(i.name, s.instructor)`: the linked name when a link exists, otherwise the old text. The existing admin section form keeps working until №1 switches it to dropdowns (task A3).
- **`slug`** gives readable URLs (`instructor.php?slug=amina-sadykova`, `news-single.php?slug=creatine-benefits-and-uses`). The UNIQUE key guarantees one page per slug.
- **`published_at` is separate from `is_published`.** An article is public only when `is_published = 1` **and** `published_at <= NOW()`. Drafts are hidden, and an article with a future date is effectively scheduled.
- **The article body is plain text,** not HTML. It is always escaped on output, which rules out XSS through news content. Paragraphs are separated by an empty line.
- **Images** are either a built-in project file from the whitelist (`NEWS_IMAGES`) or a file an admin uploads in `admin/news_form.php`. Uploads are checked with `getimagesize()` (JPG, PNG, WebP or GIF only, up to 5 MB and 8000 × 8000 px) and saved to `static/uploads/news/` under a random 32-character name whose extension comes from the detected image type, never from the original file name. `news_image()` renders only whitelisted paths or names matching that exact pattern. A replaced or deleted article's uploaded file is removed from disk; uploaded files are git-ignored.

### 3.3 Clean install vs. upgrade

- **New database:** import `schema.sql` only. It contains everything and can be run twice without errors.
- **Existing database:** run `002_instructors_venues.sql`, then `003_news_articles.sql`. Migration 002:
  1. creates `instructors` and `venues`;
  2. adds `instructor_id` and `venue_id` to `sports_sections`, with indexes and FKs;
  3. copies the distinct old text values into the new tables (the slug is built with `REGEXP_REPLACE`);
  4. links each section through `UPDATE … JOIN … ON name = text`.

  Existing memberships and bookings are not touched.

Both paths were tested: the resulting columns, types and foreign keys are identical.

### 3.4 `database/seed.php`

This is a CLI script (`php database/seed.php`); in a browser it returns 404. It can be run many times, because every insert uses `INSERT IGNORE` keyed by email or slug. It:

1. creates an admin and two member accounts with `password_hash()`. The password comes from `SEED_PASSWORD`, defaulting to `Demo12345!`;
2. fills in `specialty` and `bio` for instructors and `address` and `description` for venues, only where they are empty (useful after migration 002);
3. inserts 4 published articles dated relative to today (−20, −12, −6 and −2 days), plus 1 draft.

News needs an author account, which `schema.sql` cannot create safely. That's why the seeder is PHP and not SQL.

---

## 4. Catalog reader: `includes/catalog.php`

This file is the single source of section data for `sections.php`, `api/sections.php`, `instructor.php` and any future page.

### Constants

| Constant | Meaning |
| --- | --- |
| `CATALOG_DEFAULT_PER_PAGE = 8` | default page size |
| `CATALOG_MAX_PER_PAGE = 50` | upper limit for `per_page` |
| `CATALOG_SORTS` | maps allowed sort keys to **fixed SQL fragments**: `name_asc`, `name_desc`, `available_desc` |

### `parse_catalog_filters(array $input): array`

Turns raw `$_GET` into clean filters, or throws `CatalogFilterError`.

| Parameter | Rule |
| --- | --- |
| `q` | string, at most 100 characters. An array (`q[]=x`) is rejected. |
| `instructor_id`, `venue_id` | empty, or a positive integer |
| `available` | `''`, `0` or `1` |
| `sort` | must be a key of `CATALOG_SORTS` |
| `page` | positive integer, default 1 |
| `per_page` | 1–50, default 8 |

**Why:** the plan requires rejecting wrong types and IDs. The API answers them with 400; the HTML page shows "Some filters were invalid and have been reset" and uses the defaults.

### `list_sections(array $filters, int $userId = 0): array`

This is SQL query **Q1** from the plan. It returns `['items', 'page', 'per_page', 'total']`.

How the query is built:

```sql
SELECT s.id, s.name, …,
       COALESCE(i.name, s.instructor) AS instructor,
       COALESCE(v.name, s.location)   AS location,
       COALESCE(m.active_members, 0)  AS active_members,
       GREATEST(capacity - active_members, 0) AS available_places,
       COALESCE(m.has_membership, 0)  AS has_membership
FROM sports_sections s
LEFT JOIN instructors i ON i.id = s.instructor_id
LEFT JOIN venues v      ON v.id = s.venue_id
LEFT JOIN (                                   -- pre-aggregated subquery
    SELECT section_id, COUNT(*) AS active_members,
           MAX(user_id = ?) AS has_membership
    FROM section_memberships WHERE status = 'active'
    GROUP BY section_id
) m ON m.section_id = s.id
WHERE s.is_active = 1 [AND filters…]
ORDER BY <fixed fragment> LIMIT n OFFSET k
```

Why it is written this way:

- **Membership counts come from a subquery,** so joining instructors and venues never multiplies rows, and the outer query needs no `GROUP BY`. It works under MySQL's strict `ONLY_FULL_GROUP_BY`.
- **Every value is a `?` placeholder** (prepared statement). `LIMIT` and `OFFSET` are integers that were already validated and cast with `(int)`.
- **Sorting** uses only the fixed fragments from `CATALOG_SORTS`; text from the request never reaches the SQL.
- **The search escapes `%` and `_`** with `addcslashes`, so searching for `%` finds a literal percent sign instead of everything.
- **"Available only" is a SQL condition** applied *before* `COUNT` and `LIMIT`. The old code filtered in PHP after loading, which made totals and pages wrong.
- **Two queries run:** `SELECT COUNT(*)` with the same `FROM`/`WHERE` for the total, then the page itself.

### Other functions

| Function | What it does |
| --- | --- |
| `find_section(int $id, int $userId = 0): ?array` | One active section in the same format, or `null` |
| `catalog_instructor_options()` / `catalog_venue_options()` | Dropdown options: only instructors and venues with at least one active section (`EXISTS` subquery) |
| `catalog_normalize_row()` | Casts numbers to `int`, `has_membership` to `bool`, and nullable IDs to `null` |
| `person_initials(string $name)` | "Alex Morgan" → "AM", used for the round avatar (there are no instructor photos) |

---

## 5. JSON API: `api/sections.php` and `includes/json.php`

### `includes/json.php`

| Function | Purpose |
| --- | --- |
| `json_send($status, $payload)` | Clears any output buffer, sets the HTTP status, `Content-Type: application/json; charset=utf-8` and `Cache-Control: no-store`, prints the JSON and exits |
| `json_ok($data)` | `{"ok":true,"data":{…}}` |
| `json_error($status, $code, $message)` | `{"ok":false,"error":{"code":"…","message":"…"}}` |
| `json_require_method('GET')` | Any other method gets `405 method_not_allowed` with an `Allow` header |

Including the file also:
- turns off `display_errors`, so PHP warnings never end up inside the JSON;
- turns warnings into exceptions (`set_error_handler`);
- catches any uncaught error (`set_exception_handler`), writes it to the server log, and answers `500 server_error` with a generic message. SQL text and file paths are never shown to the user.

### `api/sections.php`, step by step

1. Only GET is allowed.
2. `parse_catalog_filters($_GET)`. On error it answers `400 invalid_parameter` with the message.
3. It reads the user ID **from the session**, never from the query, and only to mark "View schedule" for the visitor's own sections. It then calls `session_write_close()` so parallel requests don't wait on the session lock.
4. It calls `list_sections()` and adds `url` and `instructor_url` to each item.
5. It answers with:

```json
{
  "ok": true,
  "data": {
    "items": [ { "id": 3, "name": "Boxing", "instructor": "Daniyar Karimov",
                 "location": "KBTU Sports Hall · Ring", "available_places": 16,
                 "has_membership": false, "url": "/section.php?id=3", … } ],
    "pagination": { "page": 1, "per_page": 8, "total": 1, "total_pages": 1 }
  }
}
```

This is the first of the two asynchronous operations the requirements ask for (the second is №2's `POST api/enrollment.php`).

---

## 6. Dynamic catalog: `sections.php` + `static/scripts/catalog.js`

### Progressive enhancement

`sections.php` renders the complete result on the server: cards, the summary line and pagination. Without JavaScript, the form is a normal GET form and the page links are normal links. With JavaScript, `catalog.js` intercepts the same form and links, and loads data through Fetch instead.

The page enables the script with `$pageScripts = ['static/scripts/catalog.js'];`.

### How `catalog.js` works

| Part | Logic |
| --- | --- |
| `buildParams(page)` | Reads the form into `URLSearchParams` and skips empty and default values, so URLs stay short (`?q=box&sort=name_desc`) |
| Events | Typing in search waits **300 ms** after the last key (debounce). Changes to selects and the checkbox apply at once. Any filter change resets to page 1. |
| `load(page)` | 1) aborts the previous request with an `AbortController`; 2) gives the request an increasing `requestId`; 3) sets `aria-busy` and the `is-loading` class; 4) updates the address bar with `history.replaceState`, so reload or sharing keeps the filters; 5) fetches the API |
| Stale responses | When a response arrives, its id is compared with the latest `requestId`, so **an older answer never overwrites a newer one**, even if it arrives later |
| `renderResults()` | Builds the cards with `document.createElement` and **`textContent`** (never `innerHTML`), which prevents XSS from database text. Also updates "N sections found" and the Clear link. |
| `renderPagination()` | Same layout as the PHP version: Prev, numbers around the current page, `…`, Next |
| `renderError()` | Shows an error box with a "Try again" button. A network failure gets "Could not reach the server"; an HTTP or API error shows the server's message. |
| Pagination clicks | Event delegation on the container: one listener catches clicks on any `a[data-page]` |
| Clear | Resets every field and loads page 1 without reloading |

States covered: **loading** (dimmed results, `aria-busy`), **empty** ("No sections match your search"), **error** (message and retry), and **success**. The summary line has `aria-live="polite"`, so screen readers announce the new count.

---

## 7. Pagination: `includes/pagination.php`

| Function | Purpose |
| --- | --- |
| `total_pages($total, $perPage)` | `ceil(total / perPage)`; 0 for an empty result |
| `render_pagination($page, $totalPages, $query, $baseUrl, $extraClass = '')` | Returns the `<nav class="pagination">` HTML. `$extraClass` adds a modifier class to the `<nav>` (the news list passes `news-pagination` for its round-arrow look); other callers are unchanged. **Keeps the current filters** (`$query`) in every link, shows up to 2 pages on each side of the current one plus the first and last page, puts `…` in the gaps, and marks the current page with `aria-current="page"`. Renders nothing when there is only one page. |
| `query_page()` | Reads `?page=` safely; anything invalid becomes 1 |

It is used by the catalog, the news list and the admin news list. The old fixed `LIMIT 50/100` simply cut lists off; this replaces it with real pagination.

---

## 8. News

### `includes/news.php`

| Function / constant | Purpose |
| --- | --- |
| `NEWS_PER_PAGE = 6` | public page size |
| `NEWS_IMAGES` | built-in images an editor can pick (path → label for the admin dropdown) |
| `NEWS_UPLOAD_DIR`, `NEWS_UPLOAD_MAX_BYTES`, `NEWS_UPLOAD_TYPES` | upload folder (`static/uploads/news`), size limit (5 MB) and accepted image types (JPEG, PNG, WebP, GIF → file extension) |
| `news_public_where()` | the single rule for "visible to visitors": `is_published = 1 AND published_at IS NOT NULL AND published_at <= NOW()` |
| `list_published_news($page)` | one page of published news, newest first, joined with `users` to get the author's name; returns items and total |
| `latest_news($limit)` | the first N items, for the home page and the "Latest news" block |
| `find_published_news($slug)` | one article by slug, published only |
| `news_neighbours($article)` | the previous and next published articles. Ties on the same date are broken by `id`, so the order is always stable. |
| `news_excerpt($body, $length)` | collapses whitespace, cuts at the length and adds "…" (multibyte-safe with `mb_*`) |
| `news_paragraphs($body)` | splits the body on empty lines into paragraphs |
| `news_blocks($body)` | turns the body into typed blocks for `news-single.php`: the first ordinary paragraph is the **lead**; a paragraph `## Title` is a **subtitle**; a paragraph whose every line starts with `> ` is a **quote**, with `- ` a **bulleted list**, with `1. ` / `1) ` a **numbered list**; anything else is a normal paragraph. Values stay raw text and are escaped by the template. |
| `news_inline($text)` | prints one piece of article text: escapes it with `e()` **first**, then turns `***x***` into `<strong><em>`, `**x**` into `<strong>` and `*x*` into `<em>`, and line breaks into `<br>`. Markers must touch the words (`** x **`, `2 * 3 * 4` and `a*b*c` stay as typed). Because escaping happens before, the only tags in the output are the ones this function adds. |
| `news_image($path)` | returns the path only if it is a built-in image or an uploaded file whose name matches the upload pattern and exists on disk; any other stored value is ignored |
| `is_news_upload($path)` | true only for names this code generates: `static/uploads/news/<32 hex chars>.(jpg\|png\|webp\|gif)` |
| `news_upload_file($path)` | absolute file-system path of an upload |
| `check_news_upload($file)` | validates one `$_FILES` entry: `null` when no file was chosen, otherwise `['error' => message]` or `['ext' => 'jpg']`. Checks the PHP upload error code, `is_uploaded_file()`, the 5 MB limit, the real image type via `getimagesize()` and a maximum of 8000 × 8000 px. |
| `store_news_upload($file, $ext)` | creates the folder if needed and moves the file to a random name (`bin2hex(random_bytes(16))`); returns the relative path or `null` |
| `delete_news_upload($path)` | deletes a file only if `is_news_upload()` accepts the path, so built-in images are never touched |
| `news_date($datetime)` | formats a date as `dd.mm.yyyy` |
| `news_date_long($datetime)` | formats a date as `25 April 2026` (shown next to the "News" marker) |
| `slugify($value)` | "Almaty Marathon 2026" → `almaty-marathon-2026`. Guarded with `function_exists` because `admin/section_form.php` has its own copy. |

### Public pages

The layout of both pages follows `news.html` and `news-single.html` from the Changan project (see §14).

- **`news.php`**: dark banner (`banner-news-bg.jpg`) with "Home /" breadcrumbs and the title, then a 3-column grid of cards: rounded image, a "News" marker with the long date, and the bold title. Below it, pagination with round prev/next arrow buttons. An empty page shows a message and a link back to the first page.
- **`news-single.php`** (renamed from `news_item.php`): the slug must match `^[a-z0-9-]{1,120}$` before any query runs. A missing, malformed, draft or future article gets HTTP **404**, shown inside the same dark hero. The same 404 for all of these means a visitor cannot tell whether a draft exists. The page has a dark hero (breadcrumbs, title, divider, marker + date + author, large image), the article column built from `news_blocks()` (every value, including list items and subtitles, printed with `news_inline()`, so it is escaped and supports bold / italic), a "Share with friends" block with the club's Instagram link (`instagram-icon.svg`), older/newer links with round arrows, and a grey "Other news" band with 3 cards.
- **`mp.php`**: the latest 3 published articles replace the hard-coded cards. "All news" leads to `news.php`.

### Admin CRUD

| File | Logic |
| --- | --- |
| `admin/news.php` | `require_admin()`. Filter tabs All / Published / Drafts (only these values are accepted), 10 per page. Status pill shows *Published*, *Scheduled* (published with a future date) or *Draft*. Actions: View (live articles only), Edit, Delete (POST form with CSRF and a `confirm()` dialog). |
| `admin/news_form.php` | One form for create and edit (`?id=`). Checks: CSRF token; title 3–200 characters; text 10–20 000; slug auto-generated from the title when left empty (≤120); image: a built-in one from the dropdown, the article's current upload, or a new file upload (see §14.2 for the upload flow and §14.3 for the messages). A duplicate slug is caught from the UNIQUE key (`SQLSTATE 23000`) and shown as a field error. The author is **the logged-in admin from the session**. `published_at` is set the **first** time the article is published and kept afterwards, so unpublishing and republishing doesn't move it to the top. |
| `admin/news_delete.php` | POST only, CSRF checked, ID validated, then `DELETE`. If a row was deleted, its uploaded image file (if any) is deleted too. Redirects with `deleted` or `not_found` (deleting an already deleted article doesn't fail). |

---

## 9. Instructors, gyms, contacts

### `instructors.php`, the instructor list

One query collects each active instructor with:
- `COUNT(s.id)`: number of active sections;
- `SUM(m.active_members)`: active members across those sections (from the same pre-aggregated subquery idea);
- `GROUP_CONCAT(s.name …)`: section names as text.

`GROUP BY` lists every selected instructor column, so it is valid in strict mode. Each card shows a round initials avatar, the name (a link), specialty, bio, sections, member count and "View profile".

### `instructor.php`, the instructor profile

1. The slug is validated with a regex, then the instructor is loaded (active only); otherwise a **404** page is shown.
2. Their sections come from `list_sections(['instructor_id' => …])`, the same reader as the catalog, so places and membership are calculated the same way.
3. **Next classes:** up to 6 future active classes across all their sections, with places left (`capacity − booked`, from a subquery over `class_bookings`).
4. A summary block (sections, active members, upcoming classes) and a "Find in the catalog" button that opens `sections.php?instructor_id=…`.

In the catalog, the instructor's name on each card links to this profile.

### `gyms.php`

Lists the active venues. The active sections are loaded in **one** query and grouped by `venue_id` in PHP; this avoids one query per gym (the "N+1" problem). Each card has an anchor `#gym-<id>` and a "Sections here" button that opens `sections.php?venue_id=…`.

### `contacts.php` (the Map link)

Shows the "About us" text, the campus address, WhatsApp and Instagram, an "Open in maps" link (a public Google Maps search URL, since the plan says no map API is needed), and the list of gym locations linking to `gyms.php#gym-<id>`. It has the anchors `#about` (for the "More" button on the home page) and `#map` (for the menu).

---

## 10. Shared interface (C3)

- **Navigation:** header, mobile menu and footer now link to `news.php`, `instructors.php`, `gyms.php` and `contacts.php#map`. No `href="#"` is left on any of the pages checked.
- **RU/EN switch removed.** It did nothing, and multilingual support is not required. The plan allows removing it from the active interface.
- **`$pageScripts`:** a page sets `$pageScripts = ['static/scripts/name.js']` before including the header, and `footer.php` prints each one through `asset()`, which adds `?v=<file time>` so browsers reload changed files. №2 can plug in `booking.js` the same way.
- **`admin/_nav.php`:** News tab added. Links are now built with `url('admin/…')`, so they work from any folder. The active tab has `aria-current="page"`.
- **Accessibility:** every catalog and news form field has a visible `<label>`; there are `:focus-visible` outlines for keyboard users; a `.visually-hidden` class (for example "Read more: <title>" for screen readers); and `aria-live` on the catalog summary.
- **CSS** (added at the end of `styles.css`): filter grid, pagination, news list and article, instructor avatar and profile, contacts grid, admin filter tabs. Breakpoints at **1100 / 900 / 520 px**: filters go from 4 columns to 2 to 1, news cards stack, and the profile header becomes a column.

---

## 11. Security checklist

| Threat | Protection |
| --- | --- |
| SQL injection | Prepared statements everywhere; sorting through a whitelist; `LIMIT`/`OFFSET` cast to `int` |
| XSS | `e()` (`htmlspecialchars`) for all PHP output; `textContent` in JS; news stored as plain text (the `##` / `>` / `-` / `1.` markers only choose a block type; `news_inline()` escapes the text before adding `<strong>` / `<em>` for `**` / `*`); images limited to the whitelist or names matching the upload pattern |
| Malicious file upload | Admin only; content checked with `getimagesize()`; 5 MB and 8000 × 8000 px limits; random file name with an extension taken from the detected type, never from the visitor's file name, so a `.php` file can never be created; `.htaccess` in the folder turns off PHP for Apache; paths like `../` are never rendered or deleted |
| CSRF | Every state-changing admin form checks `verify_csrf()` |
| Access control | `require_admin()` on every admin news page; author ID and user ID taken from the session, never from the request |
| Information leaks | The API hides PHP/SQL errors and logs them on the server; drafts and unknown articles get the same 404 |
| Bad input | Strict type and range checks; arrays rejected; regex check on slugs before any query |

---

## 12. Project assembly (C4)

| File (Git root) | Content |
| --- | --- |
| `README.md` | Requirements, `DB_HOST` for OSPanel vs. XAMPP, clean install vs. upgrade (which migration to run when), the seed and demo accounts, three ways to run the site, time zone (UTC+5 for both PHP and MySQL), site map, API description, project structure |
| `CONTRIBUTING.md` | Branch naming, `git pull --ff-only` / `git merge origin/main` workflow (no force-push), commit rules, PR steps, owners of shared files, code rules |
| `.github/pull_request_template.md` | What changed / Closes # / migration notes / how it was tested / screenshots |
| `.github/workflows/php-lint.yml` | On every PR and push to `main`: `php -l` on every PHP file, and `node --check` on our own JS files |
| `.gitignore` | OS and IDE files, local config, logs and database dumps (the shared `.osp/project.ini` stays tracked) |
| `docs/test-plan.md` | Cases T01–T20 with owners. The catalog, news and interface cases are filled in with real results and an honest Pass / Partial / Not run status. |

---

## 13. What was tested, and what's left

**Tested** (curl against the running app, MySQL 8 in strict mode):
- `php -l` passes for all 40 PHP files;
- clean install and upgrade give identical structures; `schema.sql` can be run twice;
- the API returns correct results for search, filters, sorting and pagination, and answers bad input with 400 JSON and POST with 405;
- news CRUD, validation, duplicate slugs, hidden drafts, 404 pages, CSRF rejection, and members blocked from admin pages;
- HTML in titles and bodies is shown as text.

**Still needs a real browser:**
- live catalog updates while typing;
- the catalog error box when the server is unavailable;
- layout at 360 / 768 / 1280 px;
- keyboard navigation through the menu and filters.

**Not part of this work** (other members' tasks): admin CRUD for instructors and gyms (A2), dropdowns for instructor and gym in the section form (A3), reports Q2–Q8 (A4, B3), and the enrollment API with `booking.js` (B2).

## 14. Changelog: news redesign and image uploads (branch `third_dev`)

These changes came after the first version of this document. Nothing here is committed yet.

### 14.1 News pages redesigned after the Changan project

| What | Details |
| --- | --- |
| Source of the design | `news.html` → `news.php`, `news-single.html` → `news-single.php` (project in `Documents/Codes/WWW/Changan/`) |
| Rename | `news_item.php` → **`news-single.php`**. Every link was updated: `mp.php`, `admin/news.php`, `includes/news.php`, this file, `README.md` and `docs/test-plan.md` (Git root). Old `news_item.php?slug=…` links now return 404. |
| Colours and fonts | Changan's orange accent was replaced by the site's navy through one variable, `--news-accent` on `.news-page` (set it to `rgb(255, 150, 50)` for the original orange). The site keeps its Inter font. |
| Sizes | Like Changan, desktop sizes are in `rem` scaled to a 1920 px screen, but with `max(…, Npx)` floors so text stays readable on smaller desktops. Breakpoints: 2 columns at ≤1100 px, phone layout at ≤900 px, 1 column at ≤640 px (in "Other news" only the first card keeps its image). |
| Class names | Changan names that clashed with existing site classes were renamed so the home page cards and the admin/catalog pagination look the same as before: list cards are `.news-tile*`, the pagination modifier is `.news-pagination`. Kept from Changan: `.breadcrumbs`, `.marker`, `.marker-date`, `.news-cards-grid`, `.ns-*`. |
| Old CSS removed | `.news-list*`, `.news-article*`, `.news-neighbours*`, `.related-news` (no longer used anywhere) |
| Not taken over | Changan's photo gallery slider and video block (articles have one image and no video), and the fixed-header top margins (the site header is sticky) |
| Images | `static/img/banner-news-bg.jpg` was copied from Changan. **It shows a Changan car with its logo**, so it should be replaced with a sport photo. |
| Share icons | The Changan page shares to VK, Facebook, X and Instagram. The share block was later reduced to the club's Instagram link only, using the existing `static/img/instagram-icon.svg` through `<img>`, so no extra SVG files are needed. Arrows, bullets and quote marks are drawn with CSS. |
| Article formatting | Optional line markers in the article text (`##`, `>`, `-`, `1.`), see `news_blocks()` in §8. The hint under the "Text" field in the admin form explains them. |

### 14.2 Image upload in the admin form

Before, an article's picture could only be chosen from the built-in list. Now `admin/news_form.php` also has an **"Upload a new image"** field (`enctype="multipart/form-data"`):

1. The dropdown keeps "No image", the built-in images, and "Current uploaded image" when the article already has an upload. An uploaded file **replaces** the dropdown choice.
2. When editing, the current image is shown as a small preview next to the field.
3. On submit, `check_news_upload()` validates the file. The file is moved into `static/uploads/news/` **only when the whole form is valid**, so a form with errors leaves no orphan files. If the database insert/update still fails (duplicate slug), the new file is deleted and the editor is asked to choose it again.
4. After a successful update, the article's **previous** uploaded file is deleted if it is no longer used. `admin/news_delete.php` deletes the uploaded file together with the article. Built-in images are never deleted.
5. A request larger than PHP's `post_max_size` arrives with an empty `$_POST`; the form detects that and shows "The image is too large" instead of a misleading "session expired".
6. `.gitignore` (Git root) ignores everything in `static/uploads/news/` except `.gitkeep` and `.htaccess`.

Server limits checked on OSPanel: PHP `upload_max_filesize` 128 MB, `post_max_size` 160 MB, Nginx `client_max_body_size` 160 MB, so the app's own 5 MB limit is the one that applies.

### 14.3 Upload messages under the image field

All messages appear directly **under the upload field** in a `.news-image-status` element with `aria-live="polite"`, so screen readers announce them too.

| When | Message | Where it comes from |
| --- | --- | --- |
| A valid file is picked | green: `"photo.jpg" (1.2 MB) is ready. Save the article to upload it.` and the preview switches to the picked image, labelled "New image (not saved yet)" | `static/scripts/news-image.js` (instant, before sending) |
| Wrong type is picked | red: `"file.pdf" is not a JPG, PNG, WebP or GIF image.` The file input is cleared so the file is not sent. | `news-image.js` |
| File over 5 MB is picked | red: `"big.jpg" is 6.2 MB. Maximum size is 5.0 MB.` The input is cleared. | `news-image.js` |
| Saved with a new image | green: **Image uploaded successfully.** under the field, the new image in the preview, and "Article updated." / "Article created." with a "Back to all articles" link at the top of the form | server: after saving, the form redirects to `news_form.php?id=…&image=uploaded` instead of the list |
| Server rejects the file (type, size, pixel size, save error) | red message under the field, red field border | `check_news_upload()` / `store_news_upload()` |

Saving **without** a new image still returns to the article list with the usual "Article updated." notice. The JavaScript only gives early feedback; the server check stays authoritative (a browser without JS still gets the server messages). New CSS: `.form-success`, `.form-input.is-valid`, `.news-image-field`, `.news-image-preview`, `.news-image-upload`.

### 14.4 Git

- The remote `origin` already pointed to `https://github.com/bekzhanne/Sport-section-project`.
- The local branch `third_dev` (same commit as `origin/main`) is set to track `origin/third_dev`. The first `git push -u origin third_dev` was stopped at the GitHub sign-in prompt, so **the branch still has to be pushed** by running that command and signing in.

### 14.5 What was tested, and what's left

**Tested:**
- `php -l` passes for every changed PHP file;
- `news_blocks()` on a sample body: lead, subtitle, bulleted and numbered lists, quote, and lines that only look like markers stay paragraphs; HTML in the text stays raw text for `e()`;
- `render_pagination()` with and without the extra class (existing callers produce the same HTML);
- uploads through real HTTP requests to PHP's built-in server: a PNG is accepted, stored under a random name, rendered by `news_image()` and deleted by `delete_news_upload()`; a PHP script renamed to `.jpg` is rejected; a 6 MB file is rejected; no file gives `null`; a `static/uploads/news/../../…` path is never rendered.

**Still needs testing with the database running (OSPanel) and a real browser:**
- the redesigned `news.php` / `news-single.php` with real articles, at 360 / 768 / 1280 / 1920 px;
- the full admin flow: upload on create and on edit, the success redirect and messages, replacing and removing an image, deleting an article with an upload;
- the instant messages and preview from `news-image.js`.

### 14.6 Bold and italic in the article text

The "Text" field in `admin/news_form.php` now has a small toolbar with **B** (bold) and *I* (italic) buttons. The text is still stored as plain text; the buttons only add Markdown-style markers, which the public page turns into formatting.

| Typed in the admin form | Shown on `news-single.php` |
| --- | --- |
| `**text**` | **bold** (`<strong>`) |
| `*text*` | *italic* (`<em>`) |
| `***text***` | ***bold and italic*** |

How the toolbar (`static/scripts/news-editor.js`) works:
- Select text and click **B** / *I*, or press **Ctrl+B** / **Ctrl+I** (Cmd on Mac). With nothing selected, a placeholder such as `**bold text**` is inserted with the placeholder selected, so you can type over it.
- Clicking again with the formatted text selected (with or without its markers) removes the formatting.
- Spaces at the edges of the selection are kept outside the markers (double-click often selects a trailing space).
- With several lines selected, each line is wrapped on its own and the line prefixes (`## `, `> `, `- `, `1. `) stay outside the markers, so subtitles, quotes and lists are still recognised.
- The change goes through `document.execCommand('insertText')`, so Ctrl+Z undoes it; `setRangeText` is the fallback.
- Without JavaScript, editors can type the markers by hand; the hint under the field explains them.

Other changes:
- The "Text" field is now a `<div class="form-group">` with `<label for="news-body">`, because buttons inside a `<label>` would become the label's control.
- `news_inline()` in `includes/news.php` renders the markers (see §8). Every text value on `news-single.php` uses it: lead, paragraphs, subtitles, quotes and list items.
- New CSS: `.news-editor-toolbar`, `.news-editor-btn`.

**Tested:** `php -l` on the changed files; `news_inline()` gives `<strong>` / `<em>` for normal, combined (`***x***`) and nested (`**a *b* c**`) markers; `2 * 3 * 4`, `** x **` and `a*b*c` stay as typed; `**<script>…</script>**` comes out escaped inside `<strong>`; bolded list lines (`- **one**`) are still detected as a list. **Still needs a real browser:** the toolbar buttons, the keyboard shortcuts and undo. `node --check` could not be run locally (Node is not installed); the CI lint workflow runs it.

### 14.7 Requirements check against TEAM_PLAN.md (2026-11-22)

All of №3's tasks were re-checked against the code. Result per task:

| Task | State | Notes |
| --- | --- | --- |
| **C1** Dynamic catalog | Done | Search, instructor / gym / "available" filters, 3 sort orders, pagination; Fetch with debounce, `AbortController` + request ID (an older response never overwrites a newer one), loading / empty / error states, `aria-live` summary; the plain GET form works without JS. |
| **C2** News from the database | Done | CRUD, drafts hidden (404), author linked to `users`, paginated lists, latest 3 on `mp.php`. The plan names the page `news_item.php`; it is now `news-single.php` (§14.1). The plan also said uploads are not needed; they were added on request (§14.2). |
| **C3** Shared interface | Fixed now | No `href="#"`, RU/EN switch removed, `$pageScripts`, News tab in the admin menu, labels on all fields. **Three keyboard gaps were found and fixed** (see below). Responsive layout still needs a browser check. |
| **C4** GitHub, launch, defense | Fixed now | README, CONTRIBUTING, PR template, CI (PHP lint + `node --check`), `.gitignore`, test plan were there. **Missing: a hosting deployment guide and a demo scenario**, now added. Actual deployment to a host is still to do (with the hosting owner). |
| Fix #7 (dead links, RU switch) | Done | |
| Tests T15, T17–T19 | Updated | T17 stays Pass. **T18 went from Pass back to Partial**: it passed before the news redesign, rename, uploads and formatting, so it must be re-run; new rows were added. T19 lists the keyboard fixes. T15 / T16 / T19 still need a browser. |

Keyboard fixes (C3):
- `static/styles/styles.css`: `.nav-dropdown:focus-within` opens the desktop "Services" submenu when a keyboard user tabs onto it (before, it opened only on mouse hover, so Sport sections / Instructors / Gyms were unreachable from the desktop menu by keyboard).
- `static/styles/styles.css`: the closed `.mobile-menu` is now `visibility: hidden` (it was only moved off-screen, so Tab walked through about 15 invisible links on desktop). Visibility switches after the 0.3 s slide-out, so the animation is unchanged.
- `static/scripts/script.js` + `includes/header.php`: the burger has `aria-expanded` / `aria-controls="mobile-menu"`; opening the menu moves focus to its close button; Escape (new) or the close button closes it and returns focus to the burger.

New documents (Git root):
- `docs/deployment.md`: host requirements, which folder to upload, importing `schema.sql` on shared hosting (remove `CREATE DATABASE` / `USE`), configuring credentials without committing them, safe demo accounts (never the default seed password on a public server), upload-folder permissions, time zone check, and a T20 checklist.
- `docs/demo-scenario.md`: a timed defense walkthrough per member, covering both async operations and the three required error demos (last place taken, access to an admin / someone else's operation, invalid date or capacity), plus a backup plan.
- `README.md` links both documents; its project structure lists the new scripts and `uploads/news/`.

Handoffs to other members (not changed here, outside №3's files):
- **№1:** `includes/config.php` should load `includes/config.local.php` when it exists (`.gitignore` already expects it), so hosting credentials stay out of Git. The working copy of `config.php` also has `DB_HOST = 'MySQL-8.0'` for Open Server; do not commit that by accident.
- **№1 / №2:** tasks A2–A4 and B1–B4 (instructor / gym CRUD, reports, enrollment API) are needed for the full demo scenario.
