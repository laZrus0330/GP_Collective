# D — Design Decisions (Appendix C of grading) — "Your call" answers

Every open choice in the handout is answered here. Where the handbook says "YOUR CALL", we chose the listed option and give the reasoning.

---

## 1. Password hashing algorithm and settings (handbook §4.4)

**Choice:** bcrypt via `password_hash($password, PASSWORD_DEFAULT)`; verification with `password_verify()`.

**Reasoning:**
- Modern, built into PHP, cryptographically sound. bcrypt has a known 72-char input truncation for weak passwords — mitigated by additionally capping password length at **64** (rule in `validators.php`) so the input is never ambiguous.
- The handbook's own strength definitions produce passwords > 8 chars; bcrypt cost adapts as hardware improves (server-side, so it stays correct for users as they re-hash).
- PHP 8.4/8.5 default = bcrypt. Existing rows are already bcrypt, so no migration is needed.
- This is what `register.inc.php`, `reset_password.php`, `change_password.php` all use.

## 2. What makes a password Strong / Medium / Weak (handbook §4.9.5)

**Choice:**
- **Weak:** fewer than 8 chars, OR fewer than 3 of the 4 classes (upper, lower, digit, symbol).
- **Medium:** ≥ 8 chars, ≥ 3 of 4 classes.
- **Strong:** ≥ 12 chars AND all 4 classes.
- **Rule:** only Medium/Strong passwords can be submitted (server-side, `is_password_complex()`; the register & change forms show the meter).

**Reasoning:** simple to implement, to explain during the demo, and independent of anything the store does. Length ≥ 8 aligns with the advisor values (minimum 8, max 64).

## 3. Does a failed CAPTCHA count as a failed login? (handbook §7.2 — P4)

**Choice:** YES — a failed CAPTCHA writes a `CAPTCHA_FAILED` event (kept distinct from `LOGIN_FAILED`) and records a `login_attempts` failure (`captcha_failed_login` — the original vocabulary, used as the CAPTCHA trigger) so the account lockout can absorb repeated robot testing.

**Reasoning:** otherwise a bot looping on CAPTCHAs (each attempt might generate a small write) bypasses the login-failure pipeline and lets the server churn. CAPTCHAs on the login page are server-verified; counting failures toward the lockout matches "anti-brute-force" intent.

## 4. How a verified user reaches Change Password (handbook §10.4 — P4)

**Choice:** server-side `$_SESSION['reset_stage']` with `questions`, `actor_type`, `user_id`, `admin_id`, `targetEmail`, `targetName`; verifies question answers (`verify_security_answer`), then `generate_otp()` and a one-time `$_SESSION['pending_otp']`-style gate on `reset_password.php` (`password_reset_verified` 15-min gate) — exactly the mechanism already present. A `reset_stage` is unset after step 2 succeeds.

**Reasoning:** the 15-minute `password_reset_verified` session gate is preserved (handbook: "The new password is hashed. The reset is used up"). It is server-side, survives cookie clearing, and only the user who passed the challenge (or who legitimately got to the verification OTP page) reaches the page. During the demo the instructor can still open Change Password directly.

## 5. Is disabling the back button enough? (handbook §8.4 — P4)

**Choice:** NO — disabling a button is client-side and cosmetic. Protection is server-side: `require_login()` + `send_no_cache_headers()` on every protected page (login, register, dashboard), and session-based `require_login` on `logout` — after logout, the back button shows a page but the server redirects. This is the same pattern as `require_guest()` on auth pages.

**Reasoning:** browsers show cached copies of POST-redirect pages by default; the server re-authorizes every request and doesn't send caching headers on protected content. A client-side `onclick="return false"` could not survive view-source.

## 6. Why hash security answers? (handbook §5 — P4)

**Choice:** hashed with bcrypt via `password_hash(strtolower($answer))`, verified with `password_verify(strtolower($answer))`.

**Reasoning:** answers are short, guessable ("Bantay", "SANJOSE"), reused across accounts and services, and often subject to dictionary attacks. Hashing means:
- The DB shows unreadable strings (`$2y$…`) for all 3 answers.
- Case-insensitive matching works ("Bantay" ≡ "bantay") via lowercasing before hashing.
- A compromise doesn't leak the answers directly; recovery requires correct answers, which an attacker can brute-force offline only at their own cost.
- Compare via `password_verify()` (slow bcrypt) so a matching write is harder.

## 7. Should the app DB account be allowed to delete log rows? (handbook §13.3 — P4)

**Choice:** NO — the `gp_app_user` account has DELETE revoked from the log table (manual `REVOKE` on the live database), and `monitor.php` no longer contains any DELETE on `security_events`. Handled via `scripts/preflight_audit.php` which checks at runtime for missing permissions.

**Reasoning:** the handbook explicitly tests "no delete button or code path on the log." An app account is also the user of legacy views; revocation is compatible with the rest of the app (orders/reviews still writable). Defensive: even if code is accidentally added, the DB won't let it delete.

## 8. How we schedule the monitor (handbook §14.2 — P4)

**Choice:** `schtasks` entry "GP Collective Monitor" → `cmd /c ""C:\xampp\php\php.exe" "C:\xampp\HTdocs\GP_Collective\scripts\monitor.php" >> "C:\xampp\HTdocs\GP_Collective\logs\monitor_runs.log" 2>&1"`, scheduled every 30 min, run as current user.

**Reasoning:** "Run by hand during the demo" is required (D1) — the script also runs on demand via CLI in the terminal. Scheduling automatically is optional, but nice; output goes to a log file instead of popping up, which also addresses the "keeps popping" observation.

## 9. Can a JS file really be hidden? (handbook §15 — P4)

**Choice:** It's functional, not security theater. We keep JavaScript in `assets/js/`, don't add any secrets there, and acknowledge that a browser needs to GET `js/validate.js` — same as a human. Real protection:
- Server-side validation as the authoritative gate (the user's browsers cannot be trusted).
- No nonce/permission scheme on static files.

**Reasoning:** The student must understand the trade-off honestly: hiding JS would break every page; the value is reduced noise and client UX, the protection boundary is the server. This note goes in the report.

## 10. Our system + system fields (handbook §2.1 — P4)

**System:** GP Collective — official campus merchandise & essentials store. Accounts matter because: orders, addresses, contact numbers, and personal data are attached.

**System fields (≥4, ≥3 kinds):** See Appendix A for the proposal and §2 docs/P for the personal-data note.

## 11. CAPTCHA choice (handbook §7.1 — P4)

**Choice:** self-hosted GD image CAPTCHA (existing `captcha.php`), not reCAPTCHA v2.

**Reasoning:**
- No third-party dependency or external keys to leak (S10).
- Existing implementation already has: random chars, distortion, refresh, case-insensitive server check.
- Works even in the internal/lab network environment.

---

## Not applicable this project

- Faker-issue generator for analytics: not needed.
- OTP TTL 5 min, 3 attempts — cad-type from advisor memo.
