# Deploying to a hosting server

This guide covers putting the site on a real PHP + MySQL host for the defense (test T20). For a local setup, see the [README](../README.md).

## 1. What the host must have

| Requirement | How to check |
| --- | --- |
| PHP 8.1+ with `pdo_mysql` and `mbstring` | hosting panel → PHP settings, or a temporary `phpinfo()` page (delete it afterwards) |
| MySQL 8.0+ (MariaDB 10.6+ should work, untested) | hosting panel → databases |
| File upload in PHP enabled, `upload_max_filesize` and `post_max_size` ≥ 6 MB | `phpinfo()`; the app itself limits news images to 5 MB |
| A way to import SQL | phpMyAdmin in the panel, or SSH with the `mysql` client |

## 2. Upload the files

Upload the **contents of the nested `Sport section project/` folder** (not the Git root) to the site's web root, for example `public_html/`. A sub-folder such as `public_html/culturist/` also works: links adapt automatically (`APP_BASE` in `includes/session.php`).

Do **not** upload: `.git/`, `.osp/`, `docs/`, `README.md`, `CONTRIBUTING.md`, `.github/`.

## 3. Create and fill the database

1. In the hosting panel, create a database and a user with all privileges on it. Note the host name (often `localhost`), database name, user and password.
2. Import `database/schema.sql` (phpMyAdmin → *Import*, or `mysql -h HOST -u USER -p DBNAME < database/schema.sql`).
   - `schema.sql` starts with a `CREATE DATABASE IF NOT EXISTS kbtu_culturist …;` statement (lines 4–7) and `USE kbtu_culturist;` (line 8). Shared hosts usually forbid creating databases and give names like `user_kbtu`. In that case, delete both statements from a copy of the file, select your database in phpMyAdmin, and import the copy.
   - Do **not** run the migrations after a clean install.

## 4. Configure the connection

Set the values from step 3.1 in `includes/config.php` **on the server only**:

```php
const DB_HOST = 'localhost';
const DB_PORT = 3306;
const DB_NAME = 'user_kbtu';
const DB_USER = 'user_kbtu';
const DB_PASS = '...';
```

Never commit real hosting credentials. `.gitignore` already reserves `includes/config.local.php` for this, but `config.php` does not load it yet. **Handoff to №1** (owner of `includes/config.php`): load `config.local.php` when it exists, so server credentials can live outside Git.

## 5. Accounts for the demo

The demo accounts in the README use a public password, so **never seed them with the default password on a public server**.

- **With SSH:** `SEED_PASSWORD='a-strong-password' php database/seed.php`. Share the password with the team privately, and delete or re-password the accounts after the defense.
- **Without SSH:** register an account on the site, then in phpMyAdmin set `users.is_admin = 1` for it. Register one or two member accounts the same way. Demo news can then be written in the admin panel.

## 6. Permissions, time zone and errors

| Item | What to do |
| --- | --- |
| News image uploads | `static/uploads/news/` must be writable by PHP (usually `755`, or `775` if PHP runs as another user). Test by uploading an image in the admin panel. |
| PHP code in the upload folder | On Apache the folder's `.htaccess` turns PHP off. On Nginx it is ignored, but uploaded files always get a random name with an image extension, so a `.php` file cannot be created there. |
| Time zone | PHP and MySQL must agree (the app uses UTC+5, Almaty). Set `date.timezone = Asia/Almaty` in the panel or a `.user.ini` file, then compare `SELECT NOW();` in phpMyAdmin with the time shown on the site. If MySQL runs in UTC and cannot be changed, tell №1 before the defense: class and news times would be off by 5 hours. |
| Error output | `display_errors = Off` on the public site; errors go to the server log. |
| HTTPS | Turn on the free certificate in the panel if offered (sessions and passwords travel over the network). |

## 7. Check after deploying (T20)

Record the results in [test-plan.md](test-plan.md), case T20.

1. The home page loads with CSS, JS, fonts and images (no 404s in the browser's Network tab).
2. **Member:** register → open the catalog → filter without reloading → open a section → join → book a class → cancel the booking.
3. **Admin:** log in → create a section and a class → write a news article with an uploaded image and bold/italic text → open it on the public news page → delete it.
4. A visitor cannot open `admin/` pages.
5. The time on a newly created news article matches the real local time.
