# Contributing

Read this before your first pull request. The full team plan with responsibilities is in `TEAM_PLAN.md` (shared separately).

## Branches

- `main` is the shared working version. Do not push to it directly.
- Create one short-lived branch per issue, named by type:
  `feat/catalog-ajax`, `feat/news`, `feat/instructors-venues`, `feat/enrollment-api`, `fix/admin-membership-cancel`.
- Start from a fresh `main`:

```bash
git switch main
git pull --ff-only origin main
git switch -c feat/<short-name>
```

- Keep your branch current with a merge. Don't rebase shared history or force-push:

```bash
git fetch origin
git merge origin/main
```

If a merge conflict touches someone else's file, resolve it together with that file's owner, then repeat the checks your change affects.

## Commits

- Describe the concrete change, e.g. `Add venue filter to section catalog` rather than `update`.
- Each author commits their own work. If a PR is squashed, keep `Co-authored-by:` lines.
- Never commit secrets, real passwords, database dumps with personal data, or IDE folders (see `.gitignore`).

## Pull requests

1. Open a PR into `main` and fill in the template.
2. Link the issue (`Closes #12`).
3. If the PR adds a migration, explain how to upgrade an existing database.
4. Add a screenshot for UI changes (desktop and 360 px mobile).
5. Wait for the **PHP lint** check and one review from another team member.

## Shared files and owners

Change a shared file only through its owner, or after agreeing in the issue or PR first.

| Area | Owner |
| --- | --- |
| `database/**`, `includes/config.php`, `includes/db.php`, `includes/catalog.php` | №1 |
| `includes/session.php`, enrollment / JSON-error helpers, `api/enrollment.php` | №2 |
| `includes/header.php`, `includes/footer.php`, `admin/_nav.php`, `static/styles/styles.css`, `static/scripts/script.js`, README / CI / `.github/**` | №3 |

## Code rules

- Use prepared statements for every value in SQL. Map sort and filter keys to fixed SQL fragments.
- Escape all output with `e()` in PHP and `textContent` in JS.
- Every state-changing form checks `verify_csrf()`. Take the user ID from the session, never from the request.
- Check syntax locally before pushing: `php -l file.php`. CI runs the same check on every PHP file.
