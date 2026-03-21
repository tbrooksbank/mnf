# MNF — Monday Night Football tracker

A small PHP/SQLite web app for tracking results, player stats, and team sheets for a regular 5-a-side football game. No frameworks — plain PHP, vanilla JS, single CSS file.

## Running locally

```bash
php -S localhost:8000 -t website/public_html
```

DB lives at `website/data/mnf.db`. Schema is in `utils/db_setup.sql`. To recreate from scratch:

```bash
sqlite3 website/data/mnf.db < utils/db_setup.sql
```

## File structure

```
website/
  public_html/
    css/styles.css          # Single stylesheet for everything
    includes/
      auth.php              # require_auth() — redirects to /login.php if not admin
      db.php                # get_db() — singleton PDO connection to mnf.db
      layout.php            # render_header() / render_footer()
    index.php               # Home page (recent results + team sheet preview)
    results.php             # Full results list
    table.php               # League table
    teamsheet.php           # Public team sheet view
    login.php / logout.php
    admin/
      index.php             # Admin dashboard (player count, match count, outstanding fees, nav)
      add_match.php         # Record a match result
      players.php           # Add / remove players
      teamsheet.php         # Set next game teams + railway end
      payments.php          # Player balance summary + record payments
      fee_rates.php         # Manage per-game fee rates (effective date ranges)
      import_edn.php        # Import historic match data from EDN format
utils/
  db_setup.sql              # Schema — run once to create the DB
```

## Database schema

```sql
players          (id, name UNIQUE)
matches          (id, date, bibs_goals, bibs_railway, colours_goals, colours_railway)
match_players    (id, match_id, player_id, team)          -- team IN ('bibs','colours')
next_game        (id CHECK(id=1), railway, teams_announced, expected_date)  -- single-row
next_game_players(id, player_id, team)                    -- current team sheet players
fee_rates        (id, effective_from UNIQUE, amount_pence) -- per-game fee history
payments         (id, player_id, amount_pence, paid_date, note)
```

`matches` has `CHECK (bibs_railway != colours_railway)` — exactly one team always has the railway end.

`next_game` uses `CHECK(id = 1)` to enforce a single row. Use `DELETE` + `INSERT` (not `UPDATE`) to replace it. `teams_announced` (0/1) gates public visibility — the team sheet page only shows players when this is 1.

`fee_rates.amount_pence` and `payments.amount_pence` store monetary values as integers (pence) to avoid float arithmetic. The applicable fee for a match is the rate with the highest `effective_from` ≤ match date.

## Domain concepts

**Bibs / Colours** — the two fixed teams every game. Always called "Bibs" and "Colours" (not Team A/B) in `add_match.php`. The `admin/teamsheet.php` uses an abstract A/B system with a "Bibs" assignment select so the admin can swap which physical team wears bibs each week.

**Railway end** — one team starts from the railway end of the pitch each game. Tracked on both matches (historical) and the next game team sheet. Stored as `'bibs'` or `'colours'`.

**Team sheet** — the pre-announced player assignments for the next game. Stored in `next_game` (single metadata row: railway end, `teams_announced` flag, `expected_date`) + `next_game_players` (per-player rows). The "Load from team sheet" button on `add_match.php` copies bibs players, colours players, and railway end into the match form. Public pages only show the team sheet when `teams_announced = 1`.

## UI patterns

### Player picker (combobox + chips)
Used in both `admin/teamsheet.php` and `admin/add_match.php`. Each team gets a `.picker-column` containing:
- `.picker-header` — coloured badge (bibs = orange, colours = blue)
- `.player-chips` — selected players rendered as dismissible chips
- `.combobox-wrapper` → `.combobox-input` + `.combobox-dropdown`

JS state: a `teams` object with `Set` per team, plus `comboState` per column tracking open/activeIndex. Players in either team are filtered out of both dropdowns. Key functions: `renderChips(col)`, `renderDropdown(col)`, `addPlayer(col, id)`, `removePlayer(col, id)`, `setupCombobox(col)`.

Form submission injects hidden `bibs_players[]` / `colours_players[]` inputs from the Sets — the PHP handler receives them identically to a standard multi-select.

### Two-column picker layout
`add_match.php` uses `.picker-layout.picker-layout--two-col` (no centre assignment bar — teams are fixed).
`admin/teamsheet.php` uses `.picker-layout` (three-column: Team A | assignment bar | Team B).

### Railway radio in picker header
In `add_match.php`, each `.picker-header` contains a `<label class="railway-label">` wrapping a `<input type="radio" name="railway">`. Clicking the label selects that team as the railway end. Pre-populated from `$_POST['railway']` on validation failure, or from `TEAMSHEET.railway` when loading from team sheet.

## Admin flow

1. **Add players** — `/admin/players.php`
2. **Set team sheet** — `/admin/teamsheet.php`: assign players to Team A/B, designate which is Bibs and which has the railway end, set expected date, tick "Publish team sheet" to make it publicly visible. Saves to `next_game` + `next_game_players`.
3. **Record match** — `/admin/add_match.php`: optionally click "Load from team sheet" to pre-fill players + railway radio, adjust as needed, enter goals, submit.
4. **Payments** — `/admin/payments.php`: view per-player balances (matches played × fee rate − paid), record payments received.
5. **Fee rates** — `/admin/fee_rates.php`: manage per-game fee rates with effective dates. Initial rate is £7.00 from 2026-01-01. Only matches from 2026-01-01 onwards count toward fees.
6. **Import history** — `/admin/import_edn.php`: paste EDN-format historic match data, preview, and confirm import. Auto-creates any new players. Skips dates already in the DB.

## CSS notes

Single file: `website/public_html/css/styles.css`. Organised by section with `/* ===== Section ===== */` headers. CSS custom properties defined in `:root` — use these for colours rather than hardcoding:

```css
--bibs-color: #f57f17;   --bibs-bg: #fff8e1;
--colours-color: #1565c0; --colours-bg: #e3f2fd;
--primary-color: #1a237e; --secondary-color: #311b92;
```

Mobile breakpoint is `@media (max-width: 768px)`. Multi-column layouts (`.picker-layout`, `.picker-layout--two-col`, `.teamsheet-grid`, `.form-row--two-col`) all collapse to single column at this breakpoint.

## Auth

Session-based. `require_auth()` checks `$_SESSION['admin']`. Password hash is defined in `website/config.php` as `ADMIN_PASSWORD_HASH`. To change the password:

```bash
php -r "echo password_hash('yourpassword', PASSWORD_DEFAULT);"
```

Then update `ADMIN_PASSWORD_HASH` in `website/config.php`.
