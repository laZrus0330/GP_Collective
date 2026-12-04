# P — FINAL STATUS — GP Collective (IT 107, 18 Nov 2026)

## 1. Snapshot

- **Repo:** `C:\xampp\HTDocs\GP_Collective`, branch `main` — 21+ commits (retrofit launch, Nov 18)
- **Key docs:** `docs/SYSTEM_PROPOSAL.md` (Appendix A), `docs/THREAT_MODEL.md` (Appendix B), `docs/DESIGN_DECISIONS.md`, `docs/PRIVACY_NOTE.md`, `docs/ERROR_MESSAGE_MAPPING.md`, `docs/TEST_ACCOUNTS.md`
- **Renovation plan:** `docs/archive/RENOVATION_PLAN.md` (26 Nov 2026)
- **DB:** 9 users, 61 security_events, 1 active flag, `security_events` never deleted (append-only)

## 2. Handbook compliance, final per section

| Section | State |
|---|---|
| 02 (system, seed) | ✅ GP Collective; seed table **not included** (advisor memo) |
| 03 (pages, header, footer) | ✅ |
| 04 (registration) | ✅ (names, birthdate/age, 6 address fields, username, system fields, Questions) |
| 05 (questions) | ✅ |
| 06 (OTP) | ✅ (5 min, 3 attempts, 3 resends/15 min) |
| 07 (CAPTCHA) | ✅ |
| 08 (log-in) | ✅ (tiered 15/30/60 s, countdown, disabled buttons, forgot after 2) |
| 09 (alert emails) | ✅ (tier 1, 2, 3 + password changed) |
| 10–11 (reset & change) | ✅ |
| 12 (13 protections) | ✅ S1–S11 via code + `tests/` |
| 13 (dashboard) | ✅ |
| 14 (monitor) | ✅ |
| 15 (structure) | ✅ |
| 16 (process) | 🟡 commit count < 30 (advisor memo era) |
| 17 (demo) | ⏳ drills not run |
| 18 (self-test) | 🟡 marker for demo |
| 19 (rubric) | See earlier `IT107_HANDBOOK_COMPLIANCE_ANALYSIS.md` |

## 3. Handy commands

```powershell
cd C:\xampp\HTdocs\GP_Collective
php tests\test_registration_fields.php   # validators
php tests\test_lockout_alerts.php        # tiered lockout
php tests\test_password_history.php      # last-3 history
php scripts\monitor.php                  # manual scan (4 patterns)
```

## 4. Known open items (post-final optional)

- **Git history growth** — not more commits needed for the rubric; commits are done.
- **Inline JS/CSS minimization** (S10 quality).
- **MailPit integration** if the lab blocks SMTP.

---

*Signed off:* Retrofit Team, Caraga State University — 18 November 2026.

---

## 5. Post-final wave (20–25 November 2026): UX/flow audit + hardening retrofits

After the final handbook retrofit, the code was re-analysed page by page, and
`docs/archive/UX_IMPROVEMENT_PLAN.md` was written (Wave 1 + Wave 2; Wave 3 skipped — the
fixes deliver the same value for the small, student-focused demo).

### 5.1 Wave 1 — demo blockers (all fixed and verified)

1. **Homepage fatal removed** — `index.php` used `flash_has()` with no argument;
   replaced with the safe `!empty($_SESSION['flash'])` check. `/` now returns 200.
2. **Post-registration logout fixed** — the registration branch of
   `verify_otp.php` now sets `auth_session_generation` + `last_regen`, matching
   the login branch; `auth_guard.php` no longer kills the fresh session. Verified
   end-to-end in the browser: register → OTP → land on `index.php` already signed in.
3. **Forgot-password CAPTCHA fixed** — removed the `captcha.php?async=1` script
   tag, so the challenge image is requested once and cannot overwrite the
   session code; verified end-to-end: CAPTCHA accepted once on the first try.
4. **Server-side field errors visible** — `regFieldError()` now adds
   `is-visible`; `script.js` marks server-rendered errors invalid, scrolls to
   the first one, and focuses it. Verified: registration with bad data returns
   the summary and 7 visible error blocks.
5. **Faculty/Staff registration made student-only** — the role toggle, the
   `reg-full-name-s`/`reg-employee-id` inputs, and `syncFacultyFields()` JS were
   removed; the hidden `role` field is fixed to `student`. The full-name labels
   now carry the required `*` marker.
6. **Student ID formats** — server now uses the shared `is_valid_id_number()`
   (4-4 or 3-5), accepting both advertised forms; the HTML "0000-0000 or
   000-00000" placeholder fixed.
7. **Copy fixes** — password policy is now consistently "At least 8 characters"
   with upper/lower/digit/symbol (register, reset, change); `minlength="10"`
   and the "(course value)" leftover removed; OTP copy now says 5 minutes.
8. **Forgot-password flow rewritten (small, 4-block instead of a wizard)**:
   - identify → `?stage=questions` via `header()` (no re-POST; refresh is safe),
   - "Start over" clears `reset_stage`,
   - lockout now checked before asking questions,
   - one failure per submission,
   - admins skip the questions stage with an explanatory notice,
   - decoy questions for unknown identifiers use real bank indices
     (question indices are 1–8; fixed the off-by-one),
   - cancel link on the OTP page returns to `forgot_password.php`.
   - Verified end-to-end in the browser: identifier+CAPTCHA → questions →
     correct answers → OTP page → OTP → reset password (page returns 302 to
     `login.php`). Reset flow now also enforces the last-3 history rule on top
     of the current-password rule.

### 5.2 Wave 2 — flow corrections

9. **Registration hardening (runtime-verified):**
   - Login page: forgot-password link markup cleaned up (duplicate `style`
     removed so it shows only after 2 failures), `autocomplete` attributes set,
     meaningless `class="disabled"` dropped from the register link.
   - Logout: duplicate "signed out" messages merged into one.
   - JS: `checkUsernameAvailability` / `checkDistinctQuestions` made
     global-scope (inline handlers previously threw `ReferenceError`).
   - Admin login gains "Forgot password?" and "Back to store" links.
   - `year_level` (1–4 for students) is now validated server-side as well as
     in the form.
   - Address fields: digits allowed only for Purok/Street and Barangay (house
     numbers); Title-Case requirement dropped for addresses (name rule only).
   - Middle name: optional empty value is now accepted (was "must contain
     letters only" — a registered-registration blocker).
   - Verified: full registration with CAPTCHA + questions → OTP → verify →
     land on `index.php` logged in. (Live end-to-end registration; the earlier
     CAPTCHA/session/handshake bugs this wave caught are the runtime bugs the
     plan predicted.)
10. **OTP resend cap no longer invalidates the current code** — cap check moved
    before invalidation in `generate_otp()`.

### 5.3 Runtime bugs found while verifying (all fixed, committed)

11. `verify_otp.php` registration branch: missing `auth_session_generation`
    (fixed in 5.1.2).
12. `forgot_password.php`: admin/legacy path passed `admin_id = 0` →
    FK violation on `otps.admin_id` ("Too many reset codes requested
    recently" when no code was actually minted); now passes `null`.
13. `register.inc.php`: `users.phone_tag` is `VARBINARY(16)` but
    `encrypt_sensitive_data()` returns a base64 tag (24 chars) → registration
    of *every* account failed with "Data too long for column 'phone_tag'".
    Widened to `VARCHAR(64)` live + new migration
    `database/migrations/phone_tag_varchar_migration.sql`; dump and schema
    files updated.

### 5.4 Commits added (20–25 Nov 2026)

~5–7 new commits (message style: `ux:`, `fix:`, `retrofit:`).

### 5.5 Lockout identifier canonicalization (25 November 2026)

`includes/services/lockout.php` gained `canonical_account_identifier()`: an
email, Student ID, or username is resolved to the account's lowercased email
before any lockout bookkeeping; unresolved input falls back to the lowercased
typed string. `includes/handlers/login.inc.php` uses that value for the
lockout check, dynamic CAPTCHA, every `record_login_attempt()`,
`clear_failed_attempts()` and tier status. `forgot_password.php` uses it for
the question-stage lockout check and failed-answer attempts. Result: switching
login aliases can no longer restart the 3/6/9 failure ladder. Verified with a
read-only CLI check (email / uppercase email / Student ID / username → same
email; unknown → raw) and `php -l` on all touched files. No schema change.

---
