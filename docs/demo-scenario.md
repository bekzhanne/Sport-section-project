# Demo scenario for the defense

A suggested 10–12 minute walkthrough. Each member presents their own module and explains their checks and SQL queries (TEAM_PLAN.md §8). Run it on the deployed site if possible, otherwise locally. Rehearse once beforehand on fresh seed data.

**Before you start:** log out everywhere; open two browser windows (one normal, one private) for the member and the admin; have `docs/sql-queries.md` (№1) and `docs/test-plan.md` open in tabs.

## 1. Visitor tour (№3, ~2 min)

1. **Home page** (`mp.php`): the latest 3 news come from the database. Click through the header (About, News, Services → Sport sections / Instructors / Gyms, Map) to show there are no dead links.
2. **Catalog** (`sections.php`): type in search, combine instructor + gym filters, tick "available only", change sorting, go to page 2. Point out that the page does **not reload** (async operation 1: `GET api/sections.php`, JSON). Open the browser's Network tab to show the JSON response.
3. Type a search that matches nothing → the empty state. Reload the page with filters in the URL → the same results (the plain GET form works without JS).
4. **News** (`news.php` → an article): pagination, the article layout, "Other news".
5. **Mobile:** narrow the window to ~360 px → burger menu; close it with Escape.

## 2. Member journey (№2, ~3 min)

1. Register or log in as a member.
2. Open a section → **join** → **book a class** → **cancel** the booking, without reloading (async operation 2: `POST api/enrollment.php`, task B2).
3. Profile: booking history with filters and pagination (Q8).
4. **Error 1, the last place is taken:** in the second window, a second member books the last free place; the first member then gets the "full" error and capacity is not exceeded (T08).

## 3. Admin journey (№1 and №3, ~4 min)

1. Log in as admin.
2. **№1:** create an instructor and a gym, link them to a section, add and reschedule a class. Open `admin/reports.php` and explain Q2–Q5 (JOIN, GROUP BY, HAVING, aggregates).
3. **Error 2, invalid input:** create a class on 30 February, or lower a section's capacity below its current members → clear validation error, nothing saved (T11).
4. **№3, news CRUD:** write an article with **bold** / *italic* text (B / I buttons), a list and a quote; upload a JPG and show "Image uploaded successfully." under the field; save it as a draft and show it is invisible publicly (404); publish it and show it on the news page and the home page; try uploading a PDF to show the error under the field; delete the article.

## 4. Access control (№2, ~1 min)

**Error 3, someone else's / admin operation:** as a member, open an `admin/` URL directly → redirected, nothing changes; send a request with another user's booking ID → rejected (T04, T06).

## 5. Wrap-up (~1 min)

- Show the GitHub repository: PRs per member, the PHP lint check (`.github/workflows/php-lint.yml`), README and this folder.
- Show `docs/test-plan.md`: what passed, and what is still open.

## Backup plan

- If the hosting is down: run locally (`php -S 127.0.0.1:8000 -t "Sport section project"`) with seed data.
- If an async feature fails live: show the same action through the plain form or page reload, then the API response in the Network tab.
