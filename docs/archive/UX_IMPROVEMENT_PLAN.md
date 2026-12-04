# UX / Flow Improvement Plan — GP Collective (post-final audit)

Audited after the handbook retrofit by reading the six auth pages, their
handlers, `assets/js/script.js`, `styles.css`, and by hitting the running app.
The architecture (strict_types, `e()`, CSRF, DPA text, no framework) is kept;
this plan is incremental, not a wizard rewrite. The minimalist-demo constraint
is why Wave 3 was dropped: Waves 1–2 already fix the flow bugs, copy, and
error visibility the demo would show.

## Findings (severity order)

### P0 — breaks the demo / contradicts the handbook memo

| # | Fix | Files |
|---|-----|-------|
| 1 | Homepage fatal: `flash_has()` called with 0 args → use `!empty($_SESSION['flash'])` | `index.php` |
| 2 | New registrations log out immediately: set `auth_session_generation` + `last_regen` | `verify_otp.php` |
| 3 | Forgot CAPTCHA: remove `<script src="captcha.php?async=1">` so the challenge is not double-loaded | `forgot_password.php` |
| 4 | Server field errors invisible: `regFieldError()` now emits `.is-visible`; JS marks inputs invalid, scrolls/focuses first error, error summary with jump links | `register.php`, `script.js` |
| 5 | Faculty/Staff registration impossible: removed the role toggle, `reg-full-name-s` / `reg-employee-id` inputs and JS; `role` hidden field fixed to `student`; labels get required markers | `register.php`, `script.js` |
| 6 | Student ID: use shared `is_valid_id_number()` (4-4 or 3-5), fix placeholder copy | `register.inc.php` |
| 7 | Password policy copy: "At least 8 characters" everywhere; `minlength="10"` removed; "(course value)" removed | `reset_password.php`, `change_password.php` |
| 8 | OTP copy says 5 minutes; verify the real resend-cap message when `generate_otp()` returns `''` | `verify_otp.php` |

### P1 — flow correctness / requirement mismatches

| # | Fix | Files |
|---|-----|-------|
| 9 | Forgot rewrite: `header()` redirect after identify, questions render on GET only, "Start over" clears `reset_stage`, lockout checked, one failure per submission, admins skip questions with a note, decoy questions use real bank indices | `forgot_password.php` |
| 10 | OTP cancel link targets `forgot_password.php` on reset (it used to drop you to login) | `verify_otp.php` |
| 11 | Login page markup: forgot link truly hidden until 2 failures; set `autocomplete`; drop meaningless `class="disabled"` on the register link | `login.php` |
| 12 | Logout: keep one success message (remove the duplicate `logged_out=1` variant) | `logout.inc.php` |
| 13 | JS: `checkUsernameAvailability` / `checkDistinctQuestions` at global scope (inline handlers used them as globals before) | `script.js` |
| 14 | Admin login: add "Forgot password?" + "Back to store" | `admin/login.php` |
| 15 | Lockout identifier: use account email when available — **DONE 25 Nov 2026** via `canonical_account_identifier()` (see `docs/archive/NEXT_STEPS_PLAN.md`) |
| 16 | `year_level` (1–4) validated server-side too | `register.inc.php` |

### Runtime bugs found during verification (all fixed)

| # | Fix | Files |
|---|-----|-------|
| A | `users.phone_tag` is `VARBINARY(16)` but `encrypt_sensitive_data()` returns a base64 tag (24 chars) → every registration failed with "Data too long" | `includes/services/crypto.php`, `database/migrations/phone_tag_varchar_migration.sql`, dump/schema files |
| B | `generate_otp()` resend cap ran after invalidation, killing the user's current code | `includes/services/otp.php` |
| C | `set_security_answers()` reindexed keyed answers (0,1,2 instead of 1,4,7) so displays were empty | `includes/services/answers.php` |
| D | Optional-but-valid name parts (e.g. Middle Name) rejected when empty | `includes/services/validators.php` |
| E | Address fields: digits allowed everywhere + required Title Case; fixed to digits only for Purok/Street + Barangay, no Title Case for addresses | `register.inc.php` |

## Acceptance checks

1. `GET /` → 200, no PHP fatal.
2. Register a fresh account → OTP → land on storefront already signed in.
3. Invalid registration data → visible per-field errors + summary with anchors, scroll to first error.
4. Student ID `123-12345` accepted.
5. Forgot password: identifier + CAPTCHA once → reach questions.
6. Forgot: refresh the questions page → no re-POST; "Start over" returns to step 1.
7. Forgot as admin → straight to OTP with a note.
8. 3 bad logins → forgot link appears; countdown + disabled buttons; 15 s ladder.
9. 8-char valid password accepted on change/reset.
10. OTP page says 5 minutes; 4th resend shows the real cap message.

## Done in order

Wave 1 (P0) → Wave 2 (P1 + flow fixes) → runtime bug fixes → docs
(`docs/archive/FINAL_STATUS.md`, `docs/TEST_ACCOUNTS.md` updated;
`database/gp_collective_dump.sql` regenerated).
