# System Renovation Plan — GP Collective

**Date:** 26 November 2026  
**Scope:** `C:\xampp\HTDocs\GP_Collective`  
**Basis:** read-only audit of the current tree, plus `docs/archive/NEXT_STEPS_PLAN.md`,
`docs/archive/UX_IMPROVEMENT_PLAN.md`, and `docs/archive/FINAL_STATUS.md`.  
**Status:** Phase 0–1 complete (26 Nov 2026); Phase 2 pending. Phase 1 changed
docs/setup files only — no application logic changed.

## Assumption

“Renovation” here means **clean, consolidate, document, and polish the existing
system** so it is easier to maintain, defend, and submit. It is **not** a rewrite
of the authentication/security flows and **not** a visual redesign.

If a visual redesign is wanted, treat it as a separate Track B after this plan.

## Non-goals

- No framework, Composer, or new runtime dependency.
- No change from MySQL/XAMPP or the current folder structure.
- No rewrite of OTP, lockout, CAPTCHA, security questions, alerts, or monitoring.
- No new seed/security-question table (advisor memo).
- No deletion of handbook evidence just to make the tree smaller.
- No live demo walkthrough; verification stays scripted/non-demo.

## Principles

1. **One phase = one commit** (revertable).
2. **Grep before delete**, then smoke-test the affected page.
3. **Docs truth before code deletion** — setup instructions must match the code.
4. **No security behaviour change without a test.**
5. **Keep the demo simple** — this is a security class project, not a product rewrite.

---

## Phase 0 — Baseline and safety net

**Goal:** make every later change reversible.

- [x] Confirm working tree is clean.
- [x] Create a local tag: `pre-renovation-2026-11-26`.
- [x] Back up the live database outside the repo (temp folder is fine).
- [x] Record the baseline:
  - `php -l` on all PHP files (64 files, 0 failures),
  - existing `tests/*` results (registration 38/38; lockout 0 failures),
  - HTTP status for `/`, `login.php`, `register.php`, `forgot_password.php`,
    `admin/login.php` (all 200),
  - no new PHP fatal/warning lines in Apache/PHP logs.
- [x] Confirm demo accounts from `docs/TEST_ACCOUNTS.md` still exist.

**Exit:** tag exists, baseline recorded, rollback is one command.

**Commit:** none (tag only).

---

## Phase 1 — Make setup/docs truthful (highest value, lowest risk)

**Goal:** a fresh reader can set up and understand the system without hitting
missing files or an outdated schema.

### Tasks

1. **`README.md`** — update the tree and setup steps:
   - registration is student-only now (not “Student / Faculty”);
   - remove references to missing `database/seeds/seed_admin.php`;
   - point setup at the canonical DB artifact chosen below;
   - list the current services/handlers/scripts and test accounts;
   - remove unused-logo claims if those assets are archived.
2. **`database/README.md`** — define the canonical database path:
   - `gp_collective_dump.sql` for full restore,
   - `gp_collective_schema_only.sql` for empty schema,
   - `migrations/` for upgrade history;
   - remove the missing `database/seeds/` instructions;
   - document a restore command and the migration order.
3. **`docs/STRUCTURE.md`** — remove the missing `database/seeds/` path and
   refresh the file-placement list.
4. **`docs/archive/FINAL_STATUS.md`** — fix the duplicated `SYSTEM_PROPOSAL.md` entry and
   add a short “renovation” pointer to this plan.
5. **`docs/archive/AI_PROMPT_SECURITY.md`** — label as historical/archival (or move to
   `docs/archive/`); it contains older assumptions that now contradict
   `FINAL_STATUS.md`.
6. **Legacy DB files** — choose one:
   - **preferred:** move `database/schema.sql` and `database/sample_data.sql`
     to `database/legacy/` with a one-line README (“historical, do not use for
     setup”);
   - or keep them but add the same warning at the top of each file.
7. **`.env.example`** — decide: remove it, or mark it as “not loaded by this
   app; real credentials live in `C:\xampp\secure_credentials`”. Current code
   never reads `.env`.

**Completed (26 Nov 2026):** all seven tasks applied. `README.md` and
`database/README.md` were rewritten around the current student-only system;
`docs/STRUCTURE.md` no longer points at `database/seeds/`; the duplicate doc
entry in `docs/archive/FINAL_STATUS.md` was fixed and this plan was linked;
`docs/archive/AI_PROMPT_SECURITY.md` is marked archival; `database/schema.sql` and
`database/sample_data.sql` moved to `database/legacy/` with a warning README;
`.env.example` was removed because no code loads it.

### Acceptance

- No README/database doc references a missing file.
- A fresh setup can follow exactly one documented path.
- `grep` for `seed_admin.php` and `database/seeds` returns only an intentional
  historical note (or nothing).
- No application code changes.

**Commit:** `docs: make setup and architecture docs match the current system`

---

## Phase 2 — Remove clearly dead code and assets (low risk)

**Goal:** delete code that is provably unreachable or unused, without touching
security behaviour.

### 2.1 PHP dead helpers

- [x] `includes/core/flash.php`: remove `flash_get()` and `flash_has()`
      (keep `flash_set()` and the render functions).
- [x] `admin/includes/functions.php`: remove its duplicate `flash_get()` shim
      after confirming admin include order.
- [x] `includes/services/validators.php`: remove `is_user_adult()` and
      `is_csu_email()` **only after** deciding the canonical CSU-domain policy;
      age validation stays in `validate_birthdate()`.
- [x] `includes/services/answers.php`: remove `security_answers_set()` (live path
      uses `set_security_answers()`).
- [x] `includes/services/lockout.php`: remove `is_ip_throttled()` only; keep
      `is_ip_blocked_login()`, `count_ip_failures_10m()`, `insert_ip_block()`,
      and all lockout tiers.

### 2.2 Config constants

Remove only the constants with no literal and no dynamic use:

- [x] `KEY_VERSION`
- [x] `PASSWORD_MAX_LENGTH`
- [x] `PASSWORD_RESET_MAX_PER_HOUR`
- [x] `LOG_RETENTION_DAYS`
- [x] `LOGIN_ATTEMPTS_RETENTION_DAYS`
- [x] `ADMIN_REGISTRATION_KEY` (admin onboarding is invite-token based)

**Do not remove** `DEFAULT_LOCKOUT_*`, `DEFAULT_CAPTCHA_*`,
`DEFAULT_SESSION_TIMEOUT_*`, `DEFAULT_IP_THROTTLE_LIMIT_USERS`: these are
resolved dynamically by `get_security_setting()` via
`constant('DEFAULT_' . strtoupper($key))`.

### 2.3 JavaScript

- [x] `assets/js/script.js`: remove the dead faculty-registration block
      (`switchRole`, `syncFacultyFields`, `syncStudentFields`,
      `bindFacultyLiveSync`, faculty field lookups, and the
      `role === 'faculty_staff'` validation branch).
- [x] Remove stale admin branches only after grep confirmation:
      `admSwitch`, `admFilter`, `adm-secret-key` handling, and unused
      `adm-campus-chip` class assignments.
- [x] Keep `openSidebar` — it is used as an event callback, not called with
      parentheses.

### 2.4 CSS

- [x] `assets/css/styles.css`: remove faculty-only selectors
      (`.faculty-active`, `#fields-faculty`, old role-slider/toggle layout) but
      keep base `.role-fields-track` / `#fields-student` if the student pane
      still uses them.
- [x] `assets/css/admin.css`: remove clearly dead legacy blocks reported by the
      audit (old dashboard/profile/store-placeholder classes) only after a
      page-by-page class grep.
- [x] Do not bulk-delete shared-looking classes without checking every admin
      page.

### 2.5 Assets and tooling

- [x] Archive/remove `assets/logo/gp-boat-logo.png` and
      `assets/logo/v-logo.png` if no doc/branding use remains; keep
      `gp-logo.png` (used).
- [x] Decide whether `.impeccable/` belongs in the deliverable. If not needed
      for the demo, remove it from the repo (or move it outside the project).

**Progress (26 Nov 2026):** dead PHP helpers, unused config constants, dead
faculty/admin JS, stale role-toggle/faculty CSS in `styles.css` and the same
dead block in `admin.css`, unused logos, and `.impeccable/` removed. Remaining
Phase 2 work is the broader admin-CSS legacy audit (needs page-by-page class
grep before deletion).

### Acceptance

- `php -l` clean on every touched PHP file.
- `grep` shows no remaining references to removed functions/IDs/classes.
- Register, login, forgot-password, admin login, and admin overview still load
  with HTTP 200 and no browser console errors.
- No handbook security feature removed.

**Commit:** `chore: remove dead code and unused assets`

---

## Phase 3 — Consolidate shared helpers (medium risk, optional but valuable)

**Goal:** remove duplication that will confuse future changes.

- [x] Admin `e()`, `csrf_token()`, `flash_set` wrappers:
      keep only the core implementations after auditing include order in every
      admin entry point. `admin/includes/functions.php` keeps `csrf_check()`
      and admin-specific `render_flash()` (admin `.flash` markup differs from
      storefront `.alert` rendering).
- [x] Email-domain validation: choose the allowed domains
      (`@carsu.edu.ph`, `@csucc.edu.ph`; decide whether `@csu.edu.ph` is valid)
      and use one helper in both storefront and admin registration handlers.
      Canonical helpers: `is_csu_email_domain()` and `csu_campus_from_email()`
      in `includes/services/validators.php`.
- [x] `includes/auth_guard.php` / `admin/includes/auth_guard.php`: simplify
      redundant `require_once` chains only if include order stays obvious.
      Audited; no circular/redundant chains found that were safe to remove.
- [x] Add a short “authentication flow” section to `docs/STRUCTURE.md` so the
      next change lands in the right file.

### Acceptance

- Same visible behaviour before/after.
- Existing tests pass; admin and storefront smoke checks pass.
- No circular includes; no new warnings.

**Commit:** `refactor: consolidate shared helpers and document auth flow`

---

## Phase 4 — Small UX polish (optional, keep simple)

**Goal:** finish the deferred Wave 3 items without changing the design system.

- [x] OTP page: live “Expires in MM:SS” countdown.
- [x] OTP page: refocus/clear the code field after an error.
- [x] OTP resend: show the real “3 resends per 15 minutes” cap message.
- [x] Admin login: “Forgot password?” and “Back to store” links.
- [x] Copy/pass: verify password text is consistently “At least 8 characters”
      and OTP text says 5 minutes.

### Acceptance

- OTP expiry and resend cap messages are accurate.
- No layout regressions on mobile/desktop.
- No new JavaScript errors.

**Commit:** `feat(ux): finish OTP and admin login polish`

---

## Phase 5 — Verification, packaging, and submission

**Goal:** ship a clean, defensible final state.

### 5.1 Verification (non-demo)

- [ ] `php -l` all PHP files.
- [ ] Run `tests/test_registration_fields.php`,
      `tests/test_lockout_alerts.php`,
      `tests/test_password_history.php`.
- [ ] HTTP 200: `/`, `login.php`, `register.php`, `forgot_password.php`,
      `admin/login.php`.
- [ ] Register → OTP → signed-in storefront.
- [ ] Forgot password: identifier + CAPTCHA → questions → OTP → reset → login.
- [ ] Three bad logins → forgot link appears; lockout countdown works.
- [ ] Admin login → overview → monitoring page.
- [ ] Check Apache/PHP log for new fatals/warnings.

### 5.2 Documentation and packaging

- [ ] Update `docs/archive/FINAL_STATUS.md` with the renovation summary and final commit.
- [ ] Convert submission docs to `.docx` (proposal, threat model, design
      decisions, privacy note, error mapping, test accounts, status).
- [ ] Before publishing the dump, review it for real personal data; either
      sanitize it or state clearly that it contains demo data only.
- [ ] Create the GitLab repository, push `main`, and put the link in the
      professor’s private comment.
- [ ] Tag the final state: `final-2026-11-26`.

**Commit:** `docs: final renovation status and submission package`

---

## Risk map

| Change | Risk | Mitigation |
|---|---|---|
| Deleting config constants | Medium | Keep `DEFAULT_*`; grep literal + dynamic names first |
| Removing admin wrappers | Medium | Audit include order in every admin entry point |
| Bulk CSS deletion | Medium | Class-by-class grep + page smoke check |
| Moving legacy SQL | High if setup depends on it | Keep under `database/legacy/` with a clear warning |
| Touching auth/OTP/lockout logic | High | Do not refactor behaviour; only remove dead helpers |
| Publishing DB dump | Privacy risk | Sanitize or label as demo-only before push |

## Suggested order and effort

| Session | Work | Expected effort |
|---|---|---|
| 1 | Phase 0 + Phase 1 | 1–2 hours |
| 2 | Phase 2 | 2–3 hours |
| 3 | Phase 3 | 2–3 hours |
| 4 | Phase 4 + Phase 5 | 2–3 hours |

Each phase is independently shippable; stop after any phase if time is short.

## Definition of done

- Working tree clean, one commit per phase.
- No dead faculty-registration code, unused helpers, or stale setup paths.
- One canonical database setup path documented.
- All handbook/security features still present and verified.
- Final tag, `.docx` deliverables, and GitLab link ready.

## Known false positives (do not “fix”)

- `DEFAULT_*` constants are used dynamically by `get_security_setting()`.
- `openSidebar()` is used as an event callback in `admin/includes/views/footer.php`.
- PHPMailer class methods (`clearAddresses`, `errorMessage`) are library API, not
  dead project code.
- `gp-logo.png`, `styles.css`, `admin.css`, `script.js`, and `dashboard.js` are
  referenced by live pages.
- `is_account_locked()` is a live compatibility wrapper around
  `get_lockout_status()`.
