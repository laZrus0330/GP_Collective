# Code Cleanup Plan — GP Collective (round 2)

**Date:** 4 December 2026
**Basis:** read-only audit of every tracked PHP/JS file (libs/ excluded), plus
`php -l` on all files (PHP 8.2.12: **0 syntax errors**) and a cross-reference of
every defined function, constant and JS `getElementById` target.
**Follows:** `docs/RENOVATION_PLAN.md` (Phases 0–4 done). This plan covers what
that round missed or left half-finished.

## Ground rules (same as round 1)

- No framework, Composer, or new runtime dependency. No visual redesign.
- One phase = one commit, so each phase can be reverted on its own.
- Grep before delete; smoke-test every page a change touches.
- Security behaviour changes only in Phase A, each with a test or manual check.

---

## Phase A — Fix real defects found during the audit (do first)

These are not cosmetic. Each is small, but each is a bug or a security gap.

| # | Problem | Where | Fix |
|---|---|---|---|
| A1 | **`tests/` is reachable from the browser.** It has no `.htaccess` and no CLI guard, and `test_password_history.php` inserts users into the live DB. | `tests/*.php` | Add `tests/.htaccess` (deny all) like `scripts/`, and a `PHP_SAPI !== 'cli'` guard at the top of each test. Add `tests/` to the deny list in `docs/STRUCTURE.md` §1. |
| A2 | **Admin invite registration has no CSRF token and uses the wrong session.** It calls plain `session_start()` (cookie `PHPSESSID`), while every other page uses `secure_session_start()` (`GPC_SESS_ID`). So the "already logged in" check never sees the admin session, and the `success_message` it sets is lost before `login.php` reads it. It also never sends security headers. | `admin/includes/handlers/register.inc.php:12-30`, `admin/register.php` | Require `includes/core/security.php` + `flash.php`; use `secure_session_start()`, `send_security_headers()`, `require_admin_guest()`, `csrf_verify()`; add `<?= csrf_field() ?>` to the form; replace `$_SESSION['success_message']` with `flash_set()`. |
| A3 | **Admin login lockout can be reset by switching identifier.** The student handler canonicalises username/email/ID before counting failures (commit `8c1e04d`); the admin handler still keys on the raw text, so alternating username ↔ email doubles the attempts. It also has no IP-block check. | `admin/includes/handlers/login.inc.php:77-140` | Call `canonical_account_identifier($pdo, 'admin', $username_val)` and use it for `is_account_locked` / `record_login_attempt` / `clear_failed_attempts`, and add the same `is_ip_blocked_login()` check the student flow uses. Extend `tests/test_lockout_alerts.php` with an admin case. |
| A4 | **Super-admin "create admin" and "reset password" skip the password policy.** They check only `strlen >= 8`: no complexity, no history. `admin/change_password.php` also skips password history. | `admin/admins.php:58,207`, `admin/change_password.php:45` | Use `validate_password_strength()` in all three. Decide whether admins get password history. If yes, it needs an admin-side history table, so flag it rather than bolting it on. |
| A5 | **The live dashboard script never loads.** The path is relative to `admin/`, so it requests `admin/assets/js/dashboard.js` (404). | `admin/monitoring.php:735` | Change it to `../assets/js/dashboard.js` and check that the `dash-*` counters update. |
| A6 | **Unpinned CDN script on every page.** `lucide@latest` is loaded from unpkg in 9 pages, and the CSP allows all of `https://unpkg.com`. A new upstream release can break or change every page without warning. | 9 pages + `includes/core/security.php:188` | Pin one exact version (e.g. `lucide@0.x.y/dist/umd/lucide.min.js`) or vendor it into `assets/js/`. If vendored, remove unpkg from the CSP. |
| A7 | **The session-timeout default contradicts the config.** `DEFAULT_SESSION_TIMEOUT_USERS = '15'` (the course value), but every caller passes an explicit `'30'`, so the constant is never reached. If the DB row is missing, students get 30 minutes, not 15. | `includes/auth_guard.php:46`, `admin/security_settings.php:44,125` | Drop the literal defaults and let `get_security_setting()` fall through to the `DEFAULT_*` constant. Same for `session_timeout_admins`. |

**Status (4 Dec 2026): done, not yet committed.**

- A1–A3, A6, A7 are implemented as described.
- **A5 was reversed in Phase D.** The corrected path made the script load,
  but `dashboard.js` also had a syntax error (a stray `)` on line 16), so it
  never ran. Once that was fixed (the fix is kept), it turned out not to be
  safe to switch on: it overwrites the filtered, paginated Recent Events
  table and the empty-state cards with markup that has the wrong number of
  columns; each 60-second poll goes through `auth_guard.php` and resets
  `admin_last_activity`, so an idle admin tab never times out; and each poll
  logs an `ADMIN_VIEWED_DASHBOARD` event. The `<script>` tag is removed again,
  so the page behaves as it always has (static, no auto-refresh). The 60-second
  refresh (handbook §13.2 #5) needs its own design, see Phase D status. A3 has new admin cases in
  `tests/test_lockout_alerts.php`, covering alternating username and email.
- A4: `admins.php` create and reset now use `validate_password_strength()`;
  `admin/change_password.php` already did. **Admin password history is still
  open.** `password_history.user_id` is a foreign key to `users`, so admins
  need a schema change (a new table or an `actor_type` column) plus a
  migration. That needs a decision; it is not a cleanup.
- **Found while doing A4:** `admin/admins.php` called `is_csu_email_domain()`
  without loading `validators.php` (a regression from commit `3b9fbbc`), so
  "Create admin" died with a fatal error. The include is now added. A
  `require_once`-closure scan of every entry page found no other missing
  includes.
- A6: pinned to `lucide@1.76.0` (released 19 Nov 2026; `@latest` was 1.87.0
  on 4 Dec). Icon rendering was checked in the browser on login, register,
  forgot-password, privacy, admin login and admin register. A Subresource
  Integrity hash (SRI) or vendoring the file locally is still possible later.

**Commit:** `fix: close audit gaps in admin auth, tests exposure, dashboard path`

---

## Phase B — Remove dead and misleading code (low risk)

| # | Item | Where | Evidence |
|---|---|---|---|
| B1 | Second `render_flash()` | `admin/includes/functions.php:154-170` | `functions.php` requires `core/flash.php` first, which defines `render_flash()` with the same admin markup. The `function_exists` guard means this copy can never run. Round 1 kept it on the belief that the markup differs, but it does not. |
| B2 | Local `e()` polyfill | `admin/includes/handlers/register.inc.php:26-30` | Goes away once A2 loads `core/security.php`. |
| B3 | "Legacy" campus-detection block | `assets/js/script.js:59-82` | Targets `#reg-email`, which no page renders. It is a copy-paste of `triggerCampusDetection()`. |
| B4 | Full-name validation for a removed field | `script.js:238,245,261-264` | `#reg-full-name-s` no longer exists (the form now has first/middle/family name). |
| B5 | `window.admCheckPwdStrength` | `script.js:773-809` | Never called. `admin/register.php` is wired to `checkAdminPasswordStrength()`. |
| B6 | Misleading fallbacks `defined('X') ? X : <other value>` | `otp.php:72,117,134,139,201`, `mailer.php:138`, `validators.php:28`, `verify_otp.php:366` | `security_config.php` always defines these constants, so the fallbacks are dead. They also disagree with the real values (OTP TTL 10 vs 5, max attempts 5 vs 3, password min 10 vs 8), which misleads readers and graders. Use the constant directly. Add `PASSWORD_MAX_LENGTH = 64` to the config, since only the fallback defines it today. |
| B7 | `'confirmed'` order status | `functions.php` `order_status_badge()` / `order_transitions()` | Not in the `orders.order_status` enum. The doc comment there describes a flow (`pending → confirmed`) the map does not allow. Remove the status and fix the comment. |
| B8 | Small redundancies | `functions.php:121` `client_ip() ?? 'unknown'` (never null); `functions.php:195` and `register.inc.php:145` read raw `REMOTE_ADDR` (use `client_ip()`); `admin_name` duplicates `admin_full_name` in the session | Mechanical. |
| B9 | Redundant third argument on `flash_set` | 89 calls like `flash_set('error', '…', 'error')` | `flash_set()` already maps the `error` key to `danger`. Optional sed pass; low value, so do it last or skip it. |
| B11 | Two icon names that don't exist (they render blank) | `register.php:164` `calendar-calendar`, `register.php:304` `zip` | Already broken on `@latest`, so not caused by the A6 pin. Use `calendar` and `hash` (or `mail`). |
| B12 | `store_manager` role | `admins.php:44,164,616`, `functions.php:59,133` | Not in the `admins.role` enum (`super_admin`, `moderator`). Choosing it would make the INSERT/UPDATE fail. Drop it from the whitelists and the badge map. |
| B10 | `docs/STRUCTURE.md` duplicates | §4 appears twice and there are two §5s | Delete the duplicate §4 and renumber. |

**Status (4 Dec 2026): done, not yet committed.** All of B1–B12 are applied.
Notes:

- B2 was already done by A2.
- **B5 correction:** `admCheckPwdStrength` was not dead. `script.js` attached
  it to `#adm-password`, and the original audit only searched the PHP files.
  It ran alongside `checkAdminPasswordStrength()`: it added bar classes with
  no CSS and overwrote the label with a different scale. It is removed, so the
  admin label now reads Weak/Medium/Strong, matching the bar colour and the
  storefront.
- **Extra fix found during B1:** storefront `change_password.php` called the
  admin `render_flash()`, whose `.flash` classes have no styles in
  `styles.css`. It now uses `render_storefront_alerts()`.
- B7/B12: the live DB was checked first. No `confirmed` orders, no
  `store_manager` admins, and neither value exists in the enums.
- B9 rewrote 90 calls; the resulting message type is the same in every case.
- B10 also adds `tests/` to the HTTP-denied list in `STRUCTURE.md`.

**Commit:** `chore: remove dead helpers, stale JS and misleading fallbacks`

---

## Phase C — Consolidate duplicated logic (medium risk)

| # | Duplication | Copies | Target |
|---|---|---|---|
| C1 | "Wipe session + expire cookie + destroy + restart + flash + redirect" block | **8** (`includes/auth_guard.php` ×3, `admin/includes/auth_guard.php` ×3, both logout handlers) | One helper in `core/security.php`: `end_session(string $flashType, string $msg, string $location): never`. The admin logout keeps its "preserve the student session" branch. |
| C2 | Password-strength meter in JS | 3 functions (B5 deletes one; `checkPasswordStrength` and `checkAdminPasswordStrength` are line-for-line identical apart from ID prefixes) | One `updateStrengthMeter(prefix)`. Also make it check lowercase, which the server requires but the JS does not. |
| C3 | Password policy written in 3 places | PHP config `8`; JS literals `8` (`script.js:283,357,436,497`); admin pages' own `strlen < 8` | PHP stays the source of truth. Render `data-min-length="<?= PASSWORD_MIN_LENGTH ?>"` on the input and have the JS read it. |
| C4 | Inconsistent hashing | `PASSWORD_BCRYPT` in `admins.php:74,222`, `PASSWORD_DEFAULT` everywhere else | Use `PASSWORD_DEFAULT` everywhere. |
| C5 | Inline `admin_activity_log` INSERT | `admin/includes/handlers/register.inc.php:145-152` | Call `log_activity()`. It reads `admin_id` from the session, so add an optional `$actorId` parameter. |
| C6 | Hand-built pagination | `admin/monitoring.php:~700-730` | Use the existing `paginate()` / `pagination_links()`. Every other list page already does. |
| C7 | Two flash channels | `$_SESSION['success_message']` read in both login handlers, alongside the flash system | Remove after A2 moves its only writer to `flash_set()`. |
| C8 | Storefront `<head>` boilerplate (fonts, Lucide, CSS) | 9 root pages + 3 admin auth pages | `includes/views/head.php` partial taking `$pageTitle`. This mirrors the existing `admin/includes/views/header.php`. |

**Status (4 Dec 2026): done, not yet committed.** C1–C8 are applied.

- C1: `destroy_session()` and `end_session_and_redirect()` in
  `core/security.php` replace all 8 copies.
- C2/C3: one `updateStrengthMeter(input, prefix)`, which now also checks
  lowercase. The minimum length comes from the input's `minlength`, rendered
  from `PASSWORD_MIN_LENGTH`, and all password hints and placeholders are
  rendered from the constant.
- C5: the invite-registration activity log now goes through `log_activity()`,
  which swallows errors. A failed log insert no longer rolls back the new
  account; this matches the rule that logging never breaks the main action.
- C8: `includes/views/head.php` is used by 11 pages. The rendered `<head>`
  was diffed before and after on every page that loads without a session:
  identical.

Bugs found and fixed while doing Phase C:

- **`flash_set()` ignored its key as a type.** The type defaulted to
  `success`, so every `flash_set('warning'|'info'|'danger', …)` (20 calls,
  including the session-expired and account-deactivated notices) rendered as
  a green success banner. The key is now used as the type when none is
  passed. Added the missing `.alert-warning` and `.alert-info` styles to
  `styles.css` and `admin.css`.
- **`admin/change_password.php` told admins the minimum was 10 characters**
  (`minlength="10"`), while the server enforces 8.
- **The events list on the monitoring page was always empty.** Its query
  selected `identifier` and `metadata`, which don't exist in
  `security_events` (the real columns are `email` and `details`). Fixed with
  aliases; the search filter now uses `email`.
- **Admin logout showed two banners** (the flash plus a `?logged_out=1`
  message). The query-string copy is removed.
- **Still open:** the same duplication happens with
  `login.php?reason=session_expired` from the admin guard. It shows both the
  "revoked" flash and a handler message; it is the same kind of fix, but not
  done yet.

**Commit:** `refactor: consolidate session teardown, password policy and page head`

---

## Phase D — Layering and presentation debt (optional, larger)

These follow the rules in `docs/STRUCTURE.md` that the code does not yet meet.
Do them only if time allows. Each is a self-contained commit.

- **D1 — Move inline POST logic into handlers.** The doc says each posting
  page gets a `handlers/*.inc.php`. Four storefront pages still carry their
  form logic and SQL inline: `verify_otp.php` (391 lines),
  `forgot_password.php` (422), `reset_password.php` (213) and
  `change_password.php` (236), plus `admin/change_password.php` and
  `admin/verify_otp.php`. Move the logic verbatim and keep the variable names
  the view uses.
- **D2 — Split the largest admin pages.** `products.php` (847 lines, 23 SQL
  calls), `admins.php` (789), `monitoring.php` (738) and `orders.php` (717) mix
  POST actions, queries and markup. First step: move each `if ($action === …)`
  block into `admin/includes/handlers/<page>.inc.php`.
- **D3 — Inline styles → CSS classes.** There are 596 `style="…"` attributes,
  concentrated in `monitoring.php` (63), `admins.php` (55), `products.php`
  (54), `orders.php` (49) and `register.php` (47). Most are repeated spacing
  and colour pairs such as `style="color:#DC2626;"` on required-field
  asterisks. Add a few utility classes to `styles.css` / `admin.css`. This
  also allows dropping `'unsafe-inline'` from `style-src` later.
- **D4 — Inline `<script>` blocks** in 14 pages (mostly
  `lucide.createIcons()` plus page-specific timers). Move the page-specific
  logic into `script.js`, keyed off element presence as the existing code
  does. This is a prerequisite for removing `'unsafe-inline'` from
  `script-src`.

**Status (4 Dec 2026): done, not yet committed.** D1–D4 are applied. A
render harness compared every page before and after each step (30 page and
session combinations, rendered inside a rolled-back transaction).

- **D1:** six handlers added: `includes/handlers/{verify_otp,
  forgot_password,reset_password,change_password}.inc.php` and
  `admin/includes/handlers/{verify_otp,change_password}.inc.php`. The logic
  was moved verbatim and the rendered output is identical.
- **D2:** the POST block of nine admin pages moved to
  `admin/includes/handlers/<page>.inc.php` (products, admins, orders,
  customers, reviews, categories, monitoring, security_settings, overview),
  about 1,130 lines in total. Each page includes its handler where the block
  used to be, so variable scope is unchanged. GET renders are identical, and
  each handler's actions were run through a POST harness.
- **D3:** 218 repeated inline styles became 34 utility classes (`u-*`,
  `captcha-img`, `captcha-input`) in both stylesheets. They use `!important`
  to keep inline-style strength and sit before `.hidden` and the print rules
  so those still win. Tags that contain PHP or that JS restyles were left
  alone. The computed style of every element on 14 pages (about 2,900
  elements) matched the old pages exactly.
- **D4:** captcha refresh (four inline functions with `onclick`), the OTP
  resend cooldown, 6-digit auto-submit and expiry countdown (duplicated in
  two pages), and the login lockout globals moved into `script.js` as
  `data-*` driven code. Redundant `lucide.createIcons()` calls were removed
  from the eight pages that load `script.js`. They were tested in the
  browser.
- **CSP is still `'unsafe-inline'`.** About 56 inline `on…=` handlers and
  about 380 non-repeated inline styles remain (for example
  `products.php` and `admins.php` modals, and `change_password.php` and
  `privacy.php`, which do not load `script.js`). Dropping `'unsafe-inline'`
  is its own project.
- **Defects found and fixed during D:**
  - `admin/monitoring.php` and `admin/api/dashboard_stats.php` checked for
    role `'admin'`, which no account has, so the monitoring dashboard was
    "Access denied" for everyone. Both now require `'super_admin'`.
  - `admin/export_monitoring.php` had no role check at all. It now has
    `require_role('super_admin')`.
  - `admin/includes/views/header.php` built the `filemtime()` cache-buster
    path one directory short, so the admin stylesheet was never
    cache-busted (`?v=` was empty) and a PHP warning could leak into the
    `<link>` tag.
  - `admin/verify_otp.php` said "Valid for 10 minutes", but admin codes use
    the same 5-minute `OTP_TTL_MINUTES`. Both OTP pages now print the
    constant.
  - `assets/js/dashboard.js` syntax error (see the A5 note).
  - `tests/test_password_history.php` inserted a "Test Hist" user into the
    live DB on every run and never removed it. It now deletes its user and
    history rows at the end.
- **Still open:**
  - The monitoring auto-refresh needs a design that does not reset the idle
    timer or flood `security_events`, and that matches the page's markup
    (or re-fetches the page fragment).
  - Some orders reference user IDs that do not exist (1, 3, 4, 5), so their
    order detail renders with an empty customer. This is a data problem, not
    a code problem.

---

## Phase E — Docs and repository hygiene

- **E1 — Archive the finished planning docs.** Move `RENOVATION_PLAN.md`,
  `NEXT_STEPS_PLAN.md`, `UX_IMPROVEMENT_PLAN.md`, `FINAL_STATUS.md` and
  `AI_PROMPT_SECURITY.md` (already marked archival) into `docs/archive/`, and
  add a one-line index in `docs/README.md` listing which docs are current.
- **E2 — Update `docs/STRUCTURE.md`** for the new helpers (C1, C8), the
  `tests/` shield (A1) and any handlers added in D1/D2.
- **E3 — Credentials path.** `C:/xampp/secure_credentials/...` is hardcoded in
  `config/security_config.php:21`. Allow an override via
  `getenv('GPC_CREDENTIALS_FILE')`, with the current path as the default.
  This is optional; it matters only if the app is ever deployed off this
  machine.
- **E4 — `ERROR_MESSAGE_MAPPING.md`.** Re-check it after C2/C3 change JS
  messages.

**Status (4 Dec 2026): done, not yet committed.**

- **E1:** `RENOVATION_PLAN.md`, `NEXT_STEPS_PLAN.md`,
  `UX_IMPROVEMENT_PLAN.md`, `FINAL_STATUS.md` and `AI_PROMPT_SECURITY.md`
  moved to `docs/archive/` (with `git mv`, so history follows them). Their
  references to one another now point into `archive/`. New `docs/README.md`
  lists every current and archived doc. The root `README.md` Documentation
  section points to the index and to `CLEANUP_PLAN.md` instead of the
  archived plan and status files.
- **E2:** `STRUCTURE.md` now lists the shared helpers to reuse (session
  teardown, CSRF, flash type from key, password policy and length constants,
  canonical lockout identifier, pagination), the shared head partial, the
  `data-*` JS convention, the `admin/includes/views/` depth (the cause of the
  `filemtime()` bug), `node --check` and the CLI tests in the verification
  steps, and `tests/` in the Forbidden check. (The handler table was
  updated during D.)
- **E3:** `config/security_config.php` reads `GPC_CREDENTIALS_FILE` and
  falls back to the XAMPP path. It exposes the resolved path as
  `CREDENTIALS_FILE`, which `scripts/encrypt_existing_users.php` now uses
  instead of its own hardcoded copy. Checked: the default boots, a bad path
  fails closed with `ERR-CRED-MISSING`, and an explicit path boots. The README
  and `credentials.sample.php` mention the variable.
- **E4:** all 71 messages in `ERROR_MESSAGE_MAPPING.md` were checked against
  the code and every one is present word for word (four are built by
  interpolation and were checked by hand). Only the "Enforced in" column was
  stale: about nine rows still named the pages that D1 split into handlers.
  It now names the handlers, including the admin change-password handler, and
  gains a note on where the password rules apply and which constants set the
  limits.

---

## Explicitly out of scope (noted, not cleanup)

- **The storefront catalogue is hardcoded HTML.** `index.php` renders 8 fixed
  products with `addToCart('gp-hoodie', …, 750, …)`, and the cart lives in
  `localStorage`. The admin `products` table never reaches the storefront.
  This is a product decision, not dead code; raise it separately.
- **Logout is a plain GET link.** That allows CSRF logout. It is low impact
  and changes UX, so leave it unless the handbook asks.
- **Known false positives from round 1 still hold:** `DEFAULT_*` constants are
  read dynamically, `openSidebar()` is an event callback, and the PHPMailer API
  belongs to the library. Every defined PHP function has at least one live
  caller; none are dead.

---

## Verification per phase

1. `C:\xampp\php\php.exe -l` on every changed file.
2. `php tests\test_lockout_alerts.php`, `test_password_history.php`,
   `test_registration_fields.php` (CLI) — all green.
3. Manual smoke, both portals: register → OTP → login → OTP → change password
   → logout; forgot-password 4-step flow; admin login (by username **and** by
   email, A3) → every sidebar page → monitoring counters update (A5) → admin
   invite registration (A2).
4. Browser console: no 404s and no JS errors on any touched page.
5. `http://localhost/GP_Collective/tests/test_password_history.php` returns
   403 (A1).

## Order and effort

| Order | Phase | Risk | Effort |
|---|---|---|---|
| 1 | A — defects | Medium (auth code) | 2–3 h |
| 2 | B — dead code | Low | 1 h |
| 3 | C — consolidation | Medium | 2–3 h |
| 4 | E — docs | Low | 30 min |
| 5 | D — layering (optional) | Medium–High | 4–8 h |
