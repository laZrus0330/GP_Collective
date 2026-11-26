# GP Collective — Security & Monitoring Upgrade (Master Prompt)

> **Archival note (26 Nov 2026):** This is the historical retrofit prompt used
> to build the security layer. It is kept for development history only. Some
> assumptions here are outdated (for example, the old faculty/staff role
> toggle and older password copy). The current source of truth is
> `docs/FINAL_STATUS.md` and `docs/RENOVATION_PLAN.md`.
>
> Copy everything below the line and paste it into your AI assistant / agent.
> Work through the phases in order. Say "continue" (or "proceed to Phase N")
> after each phase is delivered.

---

You are a senior PHP security engineer. Upgrade my existing e-commerce system,
**GP Collective** (the official campus merchandise & essentials store for
Caraga State University Main Campus [Ampayon] and Cabadbaran Campus), with a
complete, robust security layer: privacy consent (DPA 2012), two-step OTP
verification, self-hosted GD CAPTCHA, brute-force lockout, flash alerts,
password recovery & policy, session hardening, idle session timeout,
back-button cache protection, admin security control panel, and an admin
monitoring dashboard + background maintenance script.

## 1. Project Context & Architecture (Ground Truth)

- **Stack:** Plain PHP 8.x, PDO with prepared statements, MySQL/MariaDB
  (`gp_collective` DB), running on XAMPP on Windows. **No Composer, no
  external frameworks, offline-capable by design.**
- **Folder Layout:**
  - **Storefront & Public Users (Root):**
    - Entry points: `index.php` (public catalog & shopping cart), `login.php`,
      `register.php`, `logout.php`.
    - Handlers: `includes/db.php` (provides `$pdo`), `includes/login.inc.php`,
      `includes/register.inc.php`, `includes/logout.inc.php`.
    - Assets: `assets/css/styles.css`, `assets/js/script.js`, `assets/logo/`.
  - **Admin Portal (`admin/`):**
    - Pages: `overview.php`, `orders.php`, `products.php`, `categories.php`,
      `customers.php`, `reviews.php`, `admins.php`, `activity_log.php`,
      `login.php`, `logout.php`, `register.php`.
    - Handlers & Shell: `admin/includes/auth_guard.php`,
      `admin/includes/functions.php`, `admin/includes/header.php`,
      `admin/includes/footer.php`, `admin/includes/login.inc.php`,
      `admin/includes/logout.inc.php`.
    - Assets: `assets/css/admin.css` (custom dark-forest campus admin system).
  - **Config & Database:**
    - Config: `config/admin_config.php` (protected by `.htaccess`).
    - Schema: `database/schema.sql`, `database/sample_data.sql`.
    - Migrations: `database/migrations/admin_migration.sql` (already executed;
      migrated `admins.role` to `super_admin` / `moderator`, added `is_active`,
      `last_login`, and `admin_activity_log`).
- **Two Distinct Design Systems (DO NOT MIX):**
  1. **Storefront & Public Auth Shell (`assets/css/styles.css`):**
     - Typography: Inter, Plus Jakarta Sans, Playfair Display.
     - Icons: Lucide CDN icons (`<i data-lucide="..."></i>` with
       `lucide.createIcons();`).
     - Alerts: `.alert .alert-success`, `.alert .alert-danger` (with Lucide icon).
     - Forms: `.form-group`, `.form-label`, `.form-control`, `.field-error-msg`.
     - Buttons: `.btn .btn-primary`, `.btn-secondary`, `.btn-danger`, `.btn-green`, `.btn-block`.
     - Layout: `.auth-layout`, `.auth-brand`, `.auth-main`, `.auth-card`.
  2. **Admin Portal (`assets/css/admin.css`):**
     - Typography: Plus Jakarta Sans, Inter, JetBrains Mono.
     - Icons: **Pure inline SVG icons ONLY** (`<svg class="nav-item__icon" width="20" height="20" ...>`).
       **No Lucide script in internal admin pages; must remain 100% offline-capable.**
     - Flash Messages: `.flash .flash--success`, `.flash--error`, `.flash--warning`, `.flash--info`
       (rendered via `render_flash()`).
     - Cards: `.card`, `.card__header`, `.card__title`, `.card__subtitle`, `.card__body`, `.card__footer`.
     - Forms: `.form-group`, `.form-label`, `.form-control`, `.form-select`, `.form-hint`, `.form-error`.
     - Buttons: `.btn .btn--primary`, `.btn--outline`, `.btn--sm`, `.btn--danger`, `.btn--gold` (BEM notation).
- **Database Tables & Entity Models:**
  - `users`: `id`, `student_id` (format `0000-0000` or `000-00000` for students;
    alphanumeric `EMP-XXXX` 3–20 chars for faculty/staff), `full_name`, `email`
    (`@carsu.edu.ph` for CSU Main, `@csucc.edu.ph` for CSU Cabadbaran),
    `phone_number`, `password` (bcrypt), `campus` (`Main`, `Cabadbaran`),
    `role` (`student`, `faculty_staff`), `course` (students only), `department`
    (faculty/staff only), `status` (`active`, `suspended`), `created_at`, `updated_at`.
  - `admins`: `id`, `admin_id`, `username`, `email`, `password` (bcrypt), `full_name`,
    `campus` (`Main`, `Cabadbaran`), `role` (`super_admin`, `moderator`),
    `is_active` (TINYINT 1), `last_login` (TIMESTAMP NULL), `created_at`.
  - `admin_activity_log`: Immutable audit log for administrative entity actions
    (`admin_id`, `action`, `target_type`, `target_id`, `detail`, `ip_address`, `created_at`).
- **Existing Admin Architecture to Preserve & Harmonize:**
  - `admin/includes/functions.php` currently defines `e()`, `csrf_token()`,
    `csrf_check()`, `flash_set()`, `flash_get()`, `render_flash()`, `log_activity()`.
  - **CRITICAL ARCHITECTURAL RULE:** To prevent PHP fatal errors (`Cannot redeclare function ...`),
    `includes/security.php` and `includes/flash.php` will serve as the canonical foundation.
    In `admin/includes/functions.php`, helper functions must be wrapped with
    `if (!function_exists(...))` or require the core security file, and `csrf_check()`
    must alias/delegate to `csrf_verify()`.

## 2. Global Rules & Security Standards

1. **Prepared Statements Only:** Never interpolate or concatenate variables into
   SQL statements. All queries must use `$pdo->prepare()` with named or positional parameters.
2. **Context-Aware Output Escaping:** Every dynamic output must be escaped via
   `htmlspecialchars($str, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')` (helper `e()`).
3. **No Composer Dependency:** External libraries (such as PHPMailer) must be
   vendored as standalone source files in `libs/phpmailer/` and accessed via an
   `includes/mailer.php` wrapper.
4. **Local / Offline Development Fallback:** In XAMPP Windows development without
   an active external SMTP gateway, `includes/mailer.php` must gracefully log
   outgoing OTPs and password reset links to a local file (`uploads/mail_logs/outbox.log`)
   and PHP `error_log` so local signups and resets can be fully tested without a live mail server.
5. **Configuration Architecture:**
   - Static constants (OTP length, TTL, cooldown, log retention) reside in
     `config/security_config.php`.
   - Dynamic runtime thresholds (lockout limits, lockout durations, CAPTCHA
     thresholds, and idle session timeouts for users and admins) reside in a
     database-backed `security_settings` table so admins can modify them via UI
     without code edits. The constants act as install fallbacks.
6. **OTP Standards:** 6-digit numeric codes generated with `random_int(100000, 999999)`,
   stored **hashed** via `password_hash($otp, PASSWORD_DEFAULT)`, 10-minute expiration,
   maximum 5 failed attempts per OTP before invalidation, 60-second resend cooldown,
   strictly single-use.
7. **CSRF Protection:** Every state-changing POST request must validate a cryptographic
   CSRF token (`hash_equals`). Invalid CSRF tokens return HTTP 403 with user-friendly alerts.
8. **Preserve Dual-Identifier Authentication:**
   - Storefront login accepts either **CSU Email** OR **Student/Employee ID**.
   - Admin login accepts either **Admin Username** OR **CSU Email**.
   - Suspension checks must run prior to issuing login OTPs.

---

## 3. Detailed Feature Specifications

### Feature A — Privacy Consent & Notice (Data Privacy Act of 2012)
- **Legal Context:** Compliance with Republic Act No. 10173 (Data Privacy Act of
  the Philippines) governing Caraga State University student and faculty records.
- **Registration Form:** Add a required consent checkbox to `register.php`
  (both student and faculty/staff panes) linking to a new `privacy.php` page.
- **Validation:** Server-side verification in `includes/register.inc.php`
  (reject with "You must agree to the Data Privacy Notice to register" if missing).
- **Persistence:** Add columns to `users` table:
  `privacy_consent_at` (TIMESTAMP NULL), `privacy_consent_ip` (VARCHAR(45) NULL),
  `privacy_consent_version` (VARCHAR(20) NULL, e.g. `'v1.0-2026'`).
- **Privacy Page (`privacy.php`):** Public page using the storefront design system
  explaining what CSU student/faculty data is gathered (ID, email, name, campus,
  course/department), how it is processed for campus order pickups, and rights under RA 10173.

### Feature B — Verified Signup via Registration OTP
- **Pending Registration:** Upon submitting `register.php`, the user account is
  inserted into `users` with `status = 'pending'` (alter `users.status` ENUM to
  `'active', 'suspended', 'pending'`). No authenticated session is granted yet.
- **OTP Generation & Dispatch:** Generate a 6-digit OTP, record the hash in the
  `otps` table (`purpose = 'registration'`), and send it to the CSU email via
  `includes/mailer.php` (with offline fallback to `uploads/mail_logs/outbox.log`).
- **Verification Page (`verify_otp.php`):**
  - Uses the storefront auth shell (`styles.css` + Lucide).
  - Displays masked email (e.g. `j***@carsu.edu.ph`).
  - Inputs 6-digit code with clean numeric entry.
  - "Resend Code" button with client-side 60s countdown timer and server-side cooldown.
  - On success: updates `users.status = 'active'`, marks OTP used, destroys pending
    state, starts active session, and redirects to `index.php` with a welcome flash.
- **Re-issuance Safety:** Requesting a new OTP for the same email and purpose marks
  any previous unexpired OTPs for that purpose as expired/invalid.

### Feature C — Self-Hosted GD CAPTCHA
- **Architecture:** Zero external dependencies; self-contained in `captcha.php`
  using PHP GD (`imagecreatetruecolor`, `imagestring` / `imageellipse` / `imageline`).
  Sends `Cache-Control: no-store, no-cache, must-revalidate` headers and emits a PNG.
- **Code Generation:** 5–6 alphanumeric uppercase/numeric characters (excluding
  ambiguous glyphs like `0, O, 1, I, l`). Stores the code in `$_SESSION['captcha_code']`.
- **Application:**
  - Always required on `register.php` and `forgot_password.php`.
  - Dynamically triggered on `login.php` and `admin/login.php` once failed attempts
    in the session/IP reach the configured threshold (`captcha_threshold_users` /
    `captcha_threshold_admins`, default: 2 failures).
- **UX:** Clean reload button (`lucide:refresh-cw` on storefront; inline SVG on admin)
  allowing users to generate a fresh image without page reload. Case-insensitive server check.

### Feature D — Two-Step Authentication with OTP (Users & Admins)
- **Step 1: Primary Credentials Verification:**
  - User submits identifier (email or student/employee ID) and password on `login.php`.
  - Admin submits identifier (username or email) and password on `admin/login.php`.
  - Rate limiting, lockout, and conditional CAPTCHA checks run first.
  - Suspended users or inactive admins receive immediate refusal without OTP generation.
  - Correct password stages temporary session data:
    `$_SESSION['pending_auth'] = ['actor_type' => 'user'|'admin', 'id' => ..., 'email' => ..., 'purpose' => 'login']`.
  - Generates a 6-digit OTP (`purpose = 'login'` or `'admin_login'`), dispatches via
    mailer, and redirects to `verify_otp.php` (or `admin/verify_otp.php`).
- **Step 2: Second Factor Verification:**
  - Validates the 6-digit code against `otps`.
  - On success: calls `session_regenerate_id(true)`, clears `pending_auth`, populates
    official session keys (`user_id`, `student_id`, `full_name`, `email`, `campus`, `role`
    for users; `admin_id`, `admin_code`, `admin_username`, `admin_name`, `admin_campus`, `admin_role`
    for admins), updates `last_login`, writes `security_events`, and redirects to destination.
  - Cancel link allows returning to the login form and clears pending session state.

### Feature E — Attempt Tracking & Brute-Force Lockout
- **Audit Table (`login_attempts`):**
  - Columns: `id`, `actor_type` (`user`, `admin`), `identifier_attempted` (VARCHAR(100)),
    `actor_id` (INT NULL), `ip_address` (VARCHAR(45)), `user_agent` (VARCHAR(255)),
    `success` (TINYINT), `attempted_at` (TIMESTAMP).
  - Indexes: `(actor_type, identifier_attempted, attempted_at)`, `(actor_type, ip_address, attempted_at)`.
- **Dynamic Lockout Rules (Stored in `security_settings`):**
  - **Users:** Lockout after 5 failed attempts within 15 min; lock duration 15 min;
    per-IP throttle cap of 15 failures per hour.
  - **Admins:** Lockout after 4 failed attempts within 15 min; lock duration 30 min.
- **Handling:**
  - Locked identifier or IP triggers a generic message: *"Too many failed login attempts. Please try again in X minutes."*
  - Emits `log_event('account_locked', ...)`.
  - Successful login resets failed attempt counters for that identifier and IP.

### Feature E2 — Admin Security Control Panel (`admin/security_settings.php`)
- **Restricted Access:** Super Admin only (`require_role('super_admin')`), displaying
  a `<span class="nav-item__pill">Root</span>` badge in the admin navigation.
- **Admin Design System (`admin.css`):** Built with `.card`, `.card__header`, `.card__title`,
  `.form-group`, `.btn--primary`, and inline SVGs.
- **Controls & Settings:**
  1. *User Lockout Card:* Enable toggle, max failed attempts, window (min), lock duration (min),
     CAPTCHA threshold, per-IP limit.
  2. *Admin Lockout Card:* Enable toggle, max failed attempts, window (min), lock duration (min),
     with confirmation prompt regarding administrative DoS risk.
  3. *Session Timeout Card:* Idle timeout for students (`session_timeout_users`, default 30 min)
     and admins (`session_timeout_admins`, default 15 min).
  4. *Global Session Reset ("Log Out Everyone Now"):* Increments `session_generation` in
     `security_settings`. All active sessions whose generation is below the current value
     are instantly invalidated on their next request across root and admin.
  5. *Active Lockouts Table:* Real-time list of locked users/admins/IPs with options to
     "Unlock Now" or "Extend Lockout".

### Feature F — Unified Flash Message & Alert System
- **Single Source of Truth (`includes/flash.php`):**
  - Functions: `flash_set($key, $message, $type = 'success')`, `flash_get($key)`,
    `flash_has($key)`, `render_storefront_alerts()`.
  - Harmonizes with `admin/includes/functions.php` so `render_flash()` continues to
    output `.flash .flash--{type}` for the admin portal while storefront pages render
    `.alert .alert-{success|danger}` with matching Lucide icons.
  - Messages persist across exactly one redirect and are auto-cleared on retrieval.

### Feature G — Forgot Password & Password Policy Enforcement
- **Forgot Password Flow (`forgot_password.php` & `reset_password.php`):**
  - User submits CSU email or Student/Employee ID + CAPTCHA.
  - Displays generic confirmation ("If an account exists, a verification code has been sent").
  - Sends a 6-digit OTP (`purpose = 'password_reset'`). Max 3 reset requests per email per hour.
  - `reset_password.php` validates code and accepts new password + confirmation.
- **Password Policy (`includes/validators.php`):**
  - Minimum 10 characters, at least 1 uppercase letter, 1 lowercase letter, 1 number, and 1 symbol.
  - Rejects passwords matching the current password.
  - Hashes using `password_hash($pw, PASSWORD_DEFAULT)` (bcrypt).
  - Invalidates active sessions upon reset.
- **Change Password (`change_password.php`):**
  - Authenticated users/admins only.
  - Requires current password, validates new password strength, updates hash, logs event.
  - Link placed in storefront profile dropdown (`index.php`) and admin top bar / profile.

### Feature H — Session Hardening, Idle Timeout & Back-Button Protection
- **Session Hardening (`includes/security.php`):**
  - `ini_set('session.use_strict_mode', '1');`
  - Cookie flags: `httponly = true`, `samesite = 'Lax'`, `secure = (HTTPS ? true : false)`.
  - Custom session name (`GPC_SESS_ID`).
- **Cache-Control & Back-Button Protection:**
  - Authenticated and sensitive pages emit headers:
    `Cache-Control: no-store, no-cache, must-revalidate, max-age=0`
    `Pragma: no-cache`
    `Expires: 0`
  - Pressing the browser's "Back" button after logout re-requests the URL from Apache;
    the auth guard intercepts and forces a redirect to `login.php`.
- **Logout Clean-up (`logout.php` & `admin/logout.php`):**
  - Server-side session destruction and unsetting of auth keys.
  - Deletes session cookie with past timestamp.
  - Emits header `Clear-Site-Data: "cache", "storage"`.
  - Redirects to `login.php?logged_out=1`.
- **Idle Session Timeout:**
  - Tracks `$_SESSION['last_activity'] = time()`.
  - Checked on every request via `includes/auth_guard.php` (for students) and
    `admin/includes/auth_guard.php` (for admins).
  - If `time() - last_activity` exceeds the setting from `security_settings`,
    destroys session and redirects to `login.php?reason=timeout` (displaying "You were logged out due to inactivity").
- **Catalog Browsing Note:** `index.php` is a public storefront. Visitors can browse
  merchandise freely as guests. The user auth guard protects checkout, orders, profile,
  and password changes.

### Feature I — HTTP Hardening & Error Handling
- **Security Headers (`send_security_headers()`):**
  - `X-Frame-Options: DENY`
  - `X-Content-Type-Options: nosniff`
  - `Referrer-Policy: strict-origin-when-cross-origin`
  - `Permissions-Policy: geolocation=(), camera=(), microphone=()`
  - `Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline' https://unpkg.com; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src 'self' https://fonts.gstatic.com; img-src 'self' data:; connect-src 'self';`
- **Honeypot:** Hidden field `<div style="display:none;"><input type="text" name="website" tabindex="-1" autocomplete="off"></div>`
  on registration and login. If filled, the request is silently halted.
- **Production Error Handling:** Custom exception handler that logs stack traces via
  `error_log` and displays a sanitized, brand-styled error page.

### Feature J & K — Security Events Logging & Admin Monitoring Dashboard
- **Security Audit Table (`security_events`):**
  - Columns: `id`, `event_type`, `actor_type` (`user`, `admin`, `system`), `actor_id` (INT NULL),
    `email` (VARCHAR(100)), `ip_address` (VARCHAR(45)), `user_agent` (VARCHAR(255)),
    `request_uri` (VARCHAR(255)), `details` (JSON), `severity` (`info`, `warning`, `critical`),
    `created_at` (TIMESTAMP).
- **Monitoring Dashboard (`admin/monitoring.php`):**
  - Styled with `assets/css/admin.css` using native cards and tables.
  - KPI Tiles: Logins Today, Failed Logins Today, Active User Lockouts, Active Admin Lockouts,
    OTP Failures, New Pending Accounts, Suspended Users, Idle Timeouts Today.
  - Visual Charts: Lightweight, self-contained SVG hourly login/failure chart and top attacking IPs
    (fully functional offline without CDN dependencies).
  - Filterable Events Feed: Filter by severity, event type, date range, or IP/keyword.
  - Export: CSV export via `admin/export_monitoring.php`.
  - System Health Checks: PHP version, GD status, mailer status, database connection, pending verifications.
- **Admin Navigation (`admin/includes/header.php`):**
  - Add to the `Administration` navigation section:
    - **Monitoring** (`monitoring.php`) with inline SVG shield:
      ```html
      <a href="monitoring.php" class="nav-item <?= $active_page === 'monitoring' ? 'nav-item--active' : '' ?>">
          <svg class="nav-item__icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
              <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path>
          </svg>
          <span class="nav-item__label">Monitoring</span>
      </a>
      ```
    - **Security Settings** (`security_settings.php`) for `super_admin` only:
      ```html
      <?php if ($is_super_admin): ?>
      <a href="security_settings.php" class="nav-item <?= $active_page === 'security_settings' ? 'nav-item--active' : '' ?>">
          <svg class="nav-item__icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
              <circle cx="12" cy="12" r="3"></circle>
              <path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"></path>
          </svg>
          <span class="nav-item__label">Security Settings</span>
          <span class="nav-item__pill">Root</span>
      </a>
      <?php endif; ?>
      ```

### Feature L — Background Maintenance & Monitoring Script (`scripts/monitor.php`)
- **CLI Script:** Executable via `php C:\xampp\htdocs\GP_Collective\scripts\monitor.php`.
- **Maintenance Actions:**
  - Purge expired/used OTPs older than 24 hours.
  - Purge `login_attempts` older than 7 days.
  - Purge `security_events` older than configured retention (default: 90 days).
  - Automatically deactivate or notify accounts pending verification > 7 days.
  - Check security thresholds (alert if > 50 failed logins, > 10 lockouts, or any critical severity events in the last 24h).
  - Supports `--dry-run` and single-instance file lock (`monitor.lock`).
- **Documentation:** Create `docs/monitoring_setup.md` with instructions for
  running manually or scheduling via Windows Task Scheduler (`schtasks`).

---

## 4. Phase-by-Phase Implementation Roadmap

Execute the upgrade in this exact order. Deliver one phase at a time and wait for approval before advancing:

| Phase | Title | Deliverables |
|---|---|---|
| **Phase 1** | Foundation, Schema & Helpers | `database/migrations/security_migration.sql`, `config/security_config.php`, `includes/security.php`, `includes/flash.php`, harmonize with `admin/includes/functions.php`. |
| **Phase 2** | Privacy Notice & Consent | `privacy.php`, update `register.php`, update `includes/register.inc.php` with DPA 2012 checkbox and DB persistence. |
| **Phase 3** | Mailer Wrapper & Registration OTP | Standalone PHPMailer in `libs/phpmailer/`, `includes/mailer.php` (with offline file fallback), `verify_otp.php`, update registration flow to `status='pending'`. |
| **Phase 4** | GD CAPTCHA & Security Control Panel | `captcha.php`, `security_settings` table, `admin/security_settings.php` (lockout thresholds, session timeouts, active lockouts, global logout), honeypot inputs. |
| **Phase 5** | Two-Step Login with OTP | Update `login.php` & `includes/login.inc.php`, update `admin/login.php` & `admin/includes/login.inc.php`, rate limiting, lockout enforcement, staged OTP verification. |
| **Phase 6** | Password Recovery & Policy | `includes/validators.php`, `forgot_password.php`, `reset_password.php`, `change_password.php`, add change password link in `index.php` and admin portal. |
| **Phase 7** | Session Hardening & Idle Timeout | Strict session params, `includes/auth_guard.php`, update `admin/includes/auth_guard.php`, idle timeout enforcement, `logout.php` & `admin/logout.php` cache clearing, Back-button cache-control headers. |
| **Phase 8** | Security Events & Monitoring Dashboard | `security_events` logging, `admin/monitoring.php`, `admin/export_monitoring.php`, update `admin/includes/header.php` with Monitoring and Security Settings nav items. |
| **Phase 9** | Automation Script & Windows Task Scheduler | `scripts/monitor.php` (cleanup & alerting), `docs/monitoring_setup.md` with Windows `schtasks` setup commands. |
| **Phase 10** | Comprehensive Security Verification | `docs/security_test.md` containing end-to-end testing matrix, curl commands, and penetration test verification checklist. |

---

## 5. Execution Rules for Each Phase

1. **Read Before Writing:** Inspect existing files before applying edits. Never guess functions or variable names.
2. **Surgical Precision:** Retain all existing features, CSU campus auto-detection logic (`@carsu.edu.ph` / `@csucc.edu.ph`), student/faculty toggle, cart mechanics, and admin order workflows.
3. **Delivery Structure:** Each phase report must conclude with:
   - Specific files created or modified.
   - SQL queries to run (if applicable).
   - Clear, step-by-step instructions on how to test the phase on a local XAMPP Windows setup.

Begin with **Phase 1** now.
