# GP Collective — File Structure & Layering Rules

> Companion to `README.md` (full tree) and `docs/DESIGN.md` (visual system).
> This document exists so every future file lands in the right place the first
> time. If a new file doesn't fit a box below, stop and extend this doc first.

---

## 1. The two-layer rule

The web root (`htdocs/GP_Collective`) is the app's **exposed surface**. Only two
kinds of things live directly under it or under `admin/` and `assets/`:

1. **Entry-point pages** — files a browser is allowed to request directly.
2. **Public data** — `assets/`, `uploads/` (no PHP execution), `captcha.php` /
   `export_monitoring.php` endpoints that must stay reachable.

Everything else — connections, services, form processors, guards, partials,
configs, SQL, docs, CLI scripts, bundled libraries — sits in **HTTP-denied
folders** (`includes/`, `admin/includes/`, `config/`, `database/`, `docs/`,
`libs/`, `scripts/`), each shielded by its own `deny from all` `.htaccess`.
**Rule: a file is either reachable on purpose, or unreachable with a shield.**
Copying any code-bearing file into a web folder must pass this test first.

## 2. Application layering (includes/ as the model)

Storefront internals (`includes/`) and admin internals (`admin/includes/`)
mirror the same four layers:

| Layer folder | What belongs here | Files (storefront) | Files (admin) |
|---|---|---|---|
| *(guard root)* | Per-portal auth guards only | `includes/auth_guard.php` | `admin/includes/auth_guard.php` |
| `core/` | Kernel primitives every layer needs: DB, sessions, CSRF, escaping, route guards, flash, event log | `core/db.php`, `core/security.php`, `core/flash.php` | `functions.php` (helpers kept at root; see §3) |
| `services/` | Self-contained domain services, callable from any entry point, no dependence on form context | `services/otp.php`, `services/lockout.php`, `services/mailer.php`, `services/validators.php` | — |
| `handlers/` | `*.inc.php` form processors; one per entry-point page; know about `$_POST`/redirects only | `handlers/login.inc.php`, `handlers/register.inc.php`, `handlers/logout.inc.php` | same three + invite-token registration |
| `views/` | Layout partials included by pages (HTML fragments) | — | `views/header.php`, `views/footer.php` |

Dependency direction (strictly downward):

```
web page → handler → service → core
   ↘ guard (auth_guard) → core
views/ are consumed last by pages, never by handlers or services
```

- **Never** let a `service` include a `handler`.
- **Never** put raw `$_POST` reading in `services/` or `core/`.
- `core/` may not know about either portal; portal specifics live in guards,
  handlers, or the page.

## 3. Known deliberate exceptions (do not "fix" silently)

- `admin/includes/functions.php` lives at the includes root because the admin
  guard and every admin page import it as a helper bundle; moving it would
  churn 17 files for zero behavior gain.
- `admin/index.php` is a 2-line redirect stub so `admin/` has a valid index
  (keeps directory checks and bookmarks sane). Same pattern as a front
  controller without framework overhead.
- `uploads/mail_logs/outbox.log` is web-denied and exists solely for offline
  mail dev-fallback; never move it — `MAIL_OFFLINE_LOG_PATH` in
  `config/security_config.php` pins the path.

## 4. Authentication flow (quick map)

- **Storefront pages**: `require_once includes/auth_guard.php` for protected
  pages; login/register handlers live in `includes/handlers/`.
- **Admin pages**: `require_once admin/includes/auth_guard.php`; it loads core
  DB/security/flash, config, and `admin/includes/functions.php`.
- **Core primitives** (`includes/core/`): `security.php` owns session/CSRF/escape,
  `flash.php` owns flash storage/render, `db.php` owns PDO.
- **Services** (`includes/services/`): domain logic (OTP, lockout, mailer,
  validators, password history, answers/questions, crypto).
- **Rule**: add reusable auth/security logic to `includes/core/` or
  `includes/services/`; keep page handlers thin.

## 4. Authentication flow (quick map)

- **Storefront pages**: `require_once includes/auth_guard.php` for protected
  pages; login/register handlers live in `includes/handlers/`.
- **Admin pages**: `require_once admin/includes/auth_guard.php`; it loads core
  DB/security/flash, config, and `admin/includes/functions.php`.
- **Core primitives** (`includes/core/`): `security.php` owns session/CSRF/escape,
  `flash.php` owns flash storage/render, `db.php` owns PDO.
- **Services** (`includes/services/`): domain logic (OTP, lockout, mailer,
  validators, password history, answers/questions, crypto).
- **Rule**: add reusable auth/security logic to `includes/core/` or
  `includes/services/`; keep page handlers thin.

## 5. Where new things go (routing table)

| You are adding… | Destination |
|---|---|
| A new storefront/consumer page | project root (`*.php`) + a handler in `includes/handlers/` if it posts forms |
| A new admin page | `admin/` + handler in `admin/includes/handlers/` if it posts |
| A reusable security/queue/mail/data routine | `includes/services/` |
| A session/CSRF/escape/log primitive | `includes/core/` (extend existing file first — usually `core/security.php`) |
| Admin-only HTML partial | `admin/includes/views/` |
| Deployment/AI/security constant set | `config/` |
| A new DB table/adjustment | new numbered file in `database/migrations/` |
| A one-shot seeder or repair script | `scripts/` (CLI guard; do not add a `database/seeds/` path) |
| Scheduled/CLI automation | `scripts/` + CLI-only guard (see `scripts/monitor.php` header) |
| Bundled third-party library (manual, no Composer) | `libs/<libname>/` |
| Documentation | `docs/` |

## 5. Include-path conventions

- Always `require_once __DIR__ . '/...'` with the explicit relative path —
  never bare `require 'includes/db.php'` (CWD-dependent; silently breaks under
  CLI schedulers). Example: `scripts/monitor.php` uses
  `__DIR__ . '/../config/security_config.php'` precisely for this reason.
- Depth map for the private tree:
  - `includes/core|services|handlers/*.php` → project root is `../../`
  - `admin/includes/*` → project root is `../../`
  - `admin/includes/handlers/*` → project root is `../../../`  ← one level deeper
  - `admin/*.php`, root `*.php` → project root is `./`
- URL references inside HTML must stay relative to the current web folder
  (root pages: `assets/...`; admin pages: `../assets/...`,
  `../captcha.php`, `../logout.php`).
- Host-dependent absolute URLs may appear **only** via the `APP_BASE_URL`
  constant in `config/security_config.php` (used by `scripts/monitor.php`,
  emails, and future deployments).

## 6. Verification ritual after any restructure

1. `C:\xampp\php\php.exe -l <file>` every changed PHP file (`last ran clean on
   all 52 files after the 2026-10-31 reorganization`).
2. Grep-audit every `require`/`include` target actually resolves inside the
   project folder.
3. Smoke-test: storefront login (OTP step), admin login (OTP step),
   monitoring dashboard, security settings save.
4. Confirm browser access to `includes/`, `libs/`, `scripts/`, `docs/`,
   `config/`, `database/` returns *Forbidden*.
