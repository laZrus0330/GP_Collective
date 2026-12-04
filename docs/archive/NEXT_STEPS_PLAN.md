# Next-Steps Plan — lockout canonicalization + Wave 3 polish + deliverables

Extends the previous audit: `docs/archive/UX_IMPROVEMENT_PLAN.md`. Two deferred
audit items + two carry-overs from before the plan. Ordered by impact.

## 1. Lockout: canonicalize the identifier — DONE (25 Nov 2026)

**Problem:** failures are keyed by the exact typed text. Failing 3 times with
`juan@carsu` then switching to `2021-0281` starts a fresh ladder (`lockout.php`
`consecutive_failures_for_identifier()`, used by `get_lockout_status()` and
`is_account_locked()`; call sites in `login.inc.php`).

**Plan (small, no new tables):**

- New helper in `includes/services/lockout.php`:
  ```php
  function canonical_account_identifier(PDO $pdo, string $actorType, string $identifier): string
  ```
  - resolve the raw input (email / Student ID / username / lowercased) against
    `users` (users.email, users.id_number, users.username) or `admins`
    (admins.email, admins.username) and return the lowercased account email;
  - if nothing matches, return the lowercased trimmed raw input (attacks that
    type garbage each time still accumulate against the same string).
- `login.inc.php`: replace `$email` with
  `$canonical = canonical_account_identifier($pdo, 'user', $identifier)` at the
  top of the failure path (lines ~80/90/110/152/156), pass it to
  `get_lockout_status()`, `record_login_attempt()`, `is_account_locked()`.
  The redirect to login should use the resolved email as the prefill (nice).
- `forgot_password.php`: same canonicalization for the question-stage
  `get_lockout_status()` and for the failed-answers `record_login_attempt()`.
- What it changes: failing 3× with `juan@carsu` then typing `2021-0281` or
  `juan` now counts against one ladder. Displaying failures by canonical
  email on the login page is optional polish.
- **Implemented:** `canonical_account_identifier()` in `lockout.php`; wired
  into `login.inc.php` (lockout check, CAPTCHA trigger, all attempt records,
  clear-on-success, tier status) and `forgot_password.php` (question-stage
  lockout check + failed-answer records). No schema change. Verified with a
  read-only CLI check: email, uppercase email, Student ID and username all
  resolve to the same lowercased account email; unknown input falls back to
  itself. PHP lint clean on all touched files.

## 2. Wave 3 polish (from the audit plan; deliberately small)

- **OTP page: live "Expires in MM:SS".** In `verify_otp.php`, read
  `expires_at` from the newest `otps` row (or store it in the session during
  generation) into `$_SESSION['otp_expires_at']`; render a span + JS timer
  that decrements every second. Small JS addition in `assets/js/script.js`.
- **OTP page: refocus + clear on error.** In the POST-error branch,
  `document.getElementById('otp_code').focus(); .select();` (and clear if
  expired).
- **OTP page: resend-limit hint.** `generate_otp()` now returns `''` at the
  3-per-15-min cap; `verify_otp.php`'s resend branch already prints the real
  message — reuse it ("Waiting Xs" alternative; keep simple).
- **Admin login: "Forgot password?"** `admin/login.php`: add a link to
  `forgot_password.php` (page supports admins) + "Back to store".

## 3. Carry-over: submission docs to `.docx`

Checklist for the professor (PDFs they ask for are accepted):
- [ ] Convert the Markdown deliverables to Word (`.docx`):
      `docs/SYSTEM_PROPOSAL.md`, `docs/THREAT_MODEL.md`,
      `docs/DESIGN_DECISIONS.md`, `docs/PRIVACY_NOTE.md`,
      `docs/ERROR_MESSAGE_MAPPING.md`, `docs/TEST_ACCOUNTS.md`,
      `docs/archive/UX_IMPROVEMENT_PLAN.md`, `docs/archive/FINAL_STATUS.md`.
- [ ] Keep `.md` copies in the repo (or rename) and note the upload format in
      `docs/archive/FINAL_STATUS.md`.

## 4. Carry-over: GitLab repo + push

- [ ] Create the GitLab repo (task requires a link in the private comment),
      push the branch(es). `git remote -v` on C:\xampp\HTDocs\GP_Collective
      is still empty.

## Suggested order

1 → 2 → 3 → 4. Each step is a single commit with the message style used so far
(`feat(lockout):`, `feat(ux):`, `docs:`, `chore(gitlab):`).
