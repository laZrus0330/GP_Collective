# Security values

These are the fixed security settings from the adviser's update (handout §2.3,
December 2026). They replace the per-student seed formulas in §2.2, so the
seed table is no longer part of the documentation. Wherever the handout says
"seeded", the matching value below applies.

| Setting | Value | Enforced in |
|---|---|---|
| Min username length | 6 characters | `includes/services/validators.php` `validate_username()`; `register.php` hint |
| Max username length | 20 characters | `validate_username()`; `register.php` `maxlength="20"` |
| Min password length | 8 characters | `PASSWORD_MIN_LENGTH` in `config/security_config.php` (forms render it into `minlength`; the JS strength meter reads that) |
| Max length of each name field | 50 characters | `validate_name_part()`; `register.php` `maxlength="50"` |
| Failed log-ins before "Forgot Password?" appears | 2 | `FORGOT_LINK_AFTER_FAILURES` in `config/security_config.php`, used by `login.php` |
| Lockout tier 1 (3 failed log-ins) | 15 seconds | `lockout_tier()` / `lockout_tier_seconds()` in `includes/services/lockout.php` |
| Lockout tier 2 (3 more, 6 in total) | 30 seconds | same |
| Lockout tier 3 (3 more, 9 in total) | 60 seconds | same |
| OTP expiry | 5 minutes | `OTP_TTL_MINUTES` in `config/security_config.php`; both OTP pages print it |
| Idle session timeout | 15 minutes | `DEFAULT_SESSION_TIMEOUT_USERS` / `_ADMINS` and the `session_timeout_*` rows in `security_settings` (both 15) |
| IP block threshold (failures in 10 minutes, any account) | 10 | `IP_BLOCK_THRESHOLD` in `config/security_config.php`, used by both login handlers and pattern 1 of `scripts/monitor.php` |
| Authentication questions | The user picks 3 different questions from the bank in §5 | `includes/handlers/register.inc.php`, `includes/services/answers.php`; duplicate picks are rejected server-side and in `script.js` |

Notes:

- The lockout counts consecutive failures for an account, whether the user
  typed their email, Student ID or username (`canonical_account_identifier()`).
  A successful log-in resets the count.
- An IP block lasts 10 minutes.
- The admin **Security Settings** page shows the lockout ladder and IP block
  as read-only, because they are fixed. Only the CAPTCHA trigger and the idle
  timeouts are editable there; keep the timeouts at 15 for the course.
