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
`libs/`, `scripts/`, `tests/`), each shielded by its own `deny from all` `.htaccess`.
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
| `handlers/` | `*.inc.php` form processors; one per entry-point page; know about `$_POST`/redirects only | `login`, `register`, `logout`, `verify_otp`, `forgot_password`, `reset_password`, `change_password` | `login`, `register` (invite token), `logout`, `verify_otp`, `change_password`, plus the POST actions of `products`, `admins`, `orders`, `customers`, `reviews`, `categories`, `monitoring`, `security_settings`, `overview` |
| `views/` | Layout partials included by pages (HTML fragments) | `views/head.php` (shared `<head>` for storefront pages and the admin sign-in pages) | `views/header.php`, `views/footer.php` |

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
- **Core primitives** (`includes/core/`): `security.php` owns session/CSRF/escape
  and session teardown (`destroy_session()`, `end_session_and_redirect()`),
  `flash.php` owns flash storage/render, `db.php` owns PDO.
- **Services** (`includes/services/`): domain logic (OTP, lockout, mailer,
  validators, password history, answers/questions, crypto).
- **Rule**: add reusable auth/security logic to `includes/core/` or
  `includes/services/`; keep page handlers thin.
- **Shared helpers: reuse these, don't re-implement them.**
  - Sessions: `destroy_session()` and `end_session_and_redirect($location,
    $flashType, $message)` in `core/security.php` (the caller must have
    loaded `core/flash.php`). `client_ip()` instead of reading
    `REMOTE_ADDR`.
  - Forms: `csrf_field()` / `csrf_verify()`; admin pages use `csrf_check()`.
    Admin role gates use `require_role('super_admin', …)`.
  - Messages: `flash_set($key, $message)` takes its type from the key when
    the key is `success`, `danger`, `error`, `warning` or `info`, so pass a
    type only for other keys. Render storefront messages with
    `render_storefront_alerts()` and admin messages with `render_flash()`.
    A page's own one-off message uses `render_alert($type, $msg)`
    (storefront) or `render_flash_message($type, $msg)` (admin); both print
    nothing for an empty message.
  - Form errors (handbook §3.3): handlers collect `$field_errors[field][]`
    and the page prints each list under its input with
    `field_error($inputId, $messages)`. The top of the form shows only
    `fix_fields_message(count($field_errors))`. Admin handlers redirect
    after POST, so they store errors and typed values with
    `form_state_set($form, $errors, $old)` and the page reads them back with
    `form_state($form)`. Never put passwords in `$old`.
  - Empty lists: `render_empty_state($title, $desc, $label, $href)` when
    there is nothing yet; `render_no_matches($things, $clearHref, $search)`
    when search or filters emptied the list (it offers Clear filters).
  - Toasts (storefront JS): `showToast(msg, type)` with type success |
    danger | warning | info. Write success copy short and past tense
    (see the style guide in `docs/UI_UX_PLAN.md`).
  - Confirmations (admin): put `data-confirm="<?= e($msg) ?>"` on the form
    (or link). Never write names into inline `onsubmit`/`onclick` JS.
  - Security events in admin tables: `event_label($code)` and
    `event_details($json)`; keep the raw value in a `title` tooltip.
  - Passwords: `validate_password_strength()` in `services/validators.php`
    for every create, reset or change. Length limits are
    `PASSWORD_MIN_LENGTH` / `PASSWORD_MAX_LENGTH` in
    `config/security_config.php`. Markup prints them into `minlength`, and the
    strength meter in `script.js` reads `minlength`, so there is one source.
  - Lockout: key attempts on `canonical_account_identifier()` so that a
    username, email or ID all count against the same account.
  - Admin lists: `paginate($total, $perPage, $page)` +
    `pagination_links($pager, $_GET)`; audit trail via `log_activity()`.
- **Two handler shapes.** Auth pages start with
  `<?php require_once __DIR__ . '/includes/handlers/<page>.inc.php'; ?>` and
  the handler does all request work before any output. Admin list pages
  `require` their auth guard and page setup first, then include
  `admin/includes/handlers/<page>.inc.php` at the spot where the POST block
  used to be. That handler runs in the page's scope (it sees `$pdo`,
  `$current_admin` and earlier page variables) and only handles POST; the
  page keeps its GET queries.
- **Form validation** lives in `assets/js/forms.js`: a form with
  `data-validate-form` checks every field that has `data-validate="<rule>"`
  (plus `data-label`, `required`, `data-msg-required`) on submit, using the
  same rules and messages as `services/validators.php`. Add a rule there and
  in the PHP validator together. Pages that post forms load `forms.js`
  before `script.js`; the admin footer loads it for every admin page.
- **Front-end behaviour** lives in `assets/js/script.js` and is driven by
  `data-*` attributes rather than inline `<script>`: `data-captcha-reload`,
  `data-cooldown` / `data-cooldown-text`, `data-otp-autosubmit`,
  `data-expires-in`, and `data-locked` / `data-retry-after` on
  `#lockout-countdown`. Repeated inline styles use the `u-*` utility classes
  at the end of the utilities section in `styles.css` and before the print
  rules in `admin.css`.

## 5. Where new things go (routing table)

| You are adding… | Destination |
|---|---|
| A new storefront/consumer page | project root (`*.php`) + a handler in `includes/handlers/` if it posts forms |
| A new admin page | `admin/` + handler in `admin/includes/handlers/` if it posts |
| A reusable security/queue/mail/data routine | `includes/services/` |
| A session/CSRF/escape/log primitive | `includes/core/` (extend existing file first — usually `core/security.php`) |
| Admin-only HTML partial | `admin/includes/views/` |
| `<head>` markup for a storefront or admin sign-in page | reuse `includes/views/head.php` (set `$page_title`, `$page_stylesheet`, `$page_fonts`) |
| Page-specific JS behaviour | `assets/js/script.js`, triggered by a `data-*` attribute (no inline `<script>`) |
| A new form field check | PHP validator in `services/validators.php` + matching rule in `assets/js/forms.js` + a row in `docs/ERROR_MESSAGE_MAPPING.md` |
| Deployment/AI/security constant set | `config/` |
| A new DB table/adjustment | new numbered file in `database/migrations/` |
| A one-shot seeder or repair script | `scripts/` (CLI guard; do not add a `database/seeds/` path) |
| Scheduled/CLI automation | `scripts/` + CLI-only guard (see `scripts/monitor.php` header) |
| Bundled third-party library (manual, no Composer) | `libs/<libname>/` |
| Documentation | `docs/` (list it in `docs/README.md`; move finished plans to `docs/archive/`) |

## 6. Include-path conventions

- Always `require_once __DIR__ . '/...'` with the explicit relative path —
  never bare `require 'includes/db.php'` (CWD-dependent; silently breaks under
  CLI schedulers). Example: `scripts/monitor.php` uses
  `__DIR__ . '/../config/security_config.php'` precisely for this reason.
- Depth map for the private tree:
  - `includes/core|services|handlers/*.php` → project root is `../../`
  - `admin/includes/*` → project root is `../../`
  - `admin/includes/handlers/*` and `admin/includes/views/*` → project root
    is `../../../`  ← one level deeper (a `views/header.php` path that used
    `../../` left the admin stylesheet un-cache-busted until Dec 2026)
  - `admin/*.php`, root `*.php` → project root is `./`
- URL references inside HTML must stay relative to the current web folder
  (root pages: `assets/...`; admin pages: `../assets/...`,
  `../captcha.php`, `../logout.php`).
- Host-dependent absolute URLs may appear **only** via the `APP_BASE_URL`
  constant in `config/security_config.php` (used by `scripts/monitor.php`,
  emails, and future deployments).

## 7. Verification ritual after any restructure

1. `C:\xampp\php\php.exe -l <file>` every changed PHP file, and
   `node --check` every changed file in `assets/js/`.
2. Grep-audit every `require`/`include` target actually resolves inside the
   project folder.
3. Smoke-test: storefront login (OTP step), admin login (OTP step),
   monitoring dashboard, security settings save.
4. Confirm browser access to `includes/`, `libs/`, `scripts/`, `docs/`,
   `config/`, `database/`, `tests/` returns *Forbidden*.
5. Run the CLI tests: `tests/test_lockout_alerts.php`,
   `tests/test_password_history.php`, `tests/test_registration_fields.php`.
   They write to the live DB and clean up after themselves.
