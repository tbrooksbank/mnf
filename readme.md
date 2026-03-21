# MNF Website

Simple HTML, PHP and SQLlite website for tracking football scores

## Testing

From the public_html folder

```bash
php -S localhost:8000
```

## Database

The DB lives at `website/data/mnf.db`. To delete it and recreate a blank one:

```bash
rm website/data/mnf.db
sqlite3 website/data/mnf.db < utils/db_setup.sql
```

This will drop all data and recreate the schema with the initial fee rate (£7.00 from 01/01/2026) seeded.

## Config file

`website/config.php` is excluded from git. You must create it manually before the site will work.

1. Generate a password hash:
   ```bash
   php -r "echo password_hash('yourpassword', PASSWORD_DEFAULT);"
   ```

2. Create `website/config.php` with the output:
   ```php
   <?php
   define('ADMIN_PASSWORD_HASH', 'paste-the-hash-here');
   ```

Do not use `password_hash()` inside `config.php` itself — store the pre-computed hash string so the password is never in plaintext on the server.

## Deploying to a host

The host needs PHP and SQLite support (standard on most shared hosts).

1. **Upload files** — copy everything inside `website/public_html/` to the host's web root (e.g. `public_html/` or `htdocs/`). The `website/data/` directory must sit **outside** the web root so the database is not publicly accessible. A typical layout on the server:
   ```
   public_html/      ← contents of website/public_html/ go here
   data/             ← create this folder outside the web root
     mnf.db          ← database lives here
   config.php        ← lives alongside data/, also outside web root
   ```

2. **Adjust paths** — `includes/db.php` references the DB path relative to itself. If your host layout differs from the above, update the path in `get_db()` accordingly.

3. **Create the database** — either upload a copy of `mnf.db`, or run the schema on the server:
   ```bash
   sqlite3 data/mnf.db < utils/db_setup.sql
   ```
   Ensure the web server process has write permission to `data/mnf.db` and its parent directory.

4. **Create config.php** on the server (see Config file section above).

5. **Check PHP version** — the codebase uses PHP 8.0+ features (named arguments, `match` expressions). Verify your host runs PHP 8.0 or later.