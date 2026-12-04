# B — Threat Model (Appendix B) — GP Collective

Per handbook §12 and §19.3/S1–S11. Each row: threat → vulnerability → countermeasure → CIA → how tested.

## Threats and Countermeasures (handbook-required, all 13)

| Threat | Vulnerability | Countermeasure (how I tested) | CIA | Tested on 18 Nov 2026 |
|---|---|---|---|---|
| Brute-force password guessing (account takeover) | Unlimited log-ins; fast attempts | Tiered lockout 3→6→9 failures → 15/30/60 s, server-enforced; IP block 10/10 min → 10 min; `tests/test_lockout_alerts.php` (12 failures → tier 3); GUI: countdown + disabled buttons | C | lock tier verified in CLI test |
| SQL injection | User input joined into SQL strings | Prepared statements on every query; grep-audited; `curl`-less smoke tests | C, I | manual injection attempts during demo |
| Cross-site scripting (XSS) | Unescaped rendering | `e()` on all output; dashboard escapes attacker strings; manual `<script>alert(1)</script>` test | C | browser console injection test |
| Credential stuffing via username enumeration | Same page/message leaks account existence | Identical messages for wrong username/password; simulated delay | C | compare in browser |
| Credential stuffing — password guessing at too high a rate | Rate of guesses | IP block (10 failures / 10 min → 10-min block), per-account lockout, captcha adaptive | C | `php scripts/monitor.php` (seebelow); manual |
| Session fixation / cookie theft | Session ID reuse after login | `session_regenerate_id()` on login; strict session mode; HttpOnly + SameSite=Lax; idle 15 min for users and admins; logout destroys | C | reload after login |
| Account-specific password reuse attacks | Stale, old passwords | Last-3 password history; `tests/test_password_history.php` | C | reuse attempt |
| Bot spam / credential harvesting via forms | Automated fills | Honeypot field (`website`), CAPTCHA (server-verified) on registration, login, forgot | C | delete field with browser tools |
| Tampering of the activity log | Log is the only record of compromise | Append-only: no DELETE/UPDATE (grep-verified; `monitor.php` no longer deletes); dashboard read-only UI (no edit buttons) | I | curl for DELETE; UI inspection |
| Stack/OS info leakage | Verbose errors | `display_errors=Off`, `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, error logs to `C:\xampp\php\logs` (outside webroot) | I | inspect browser + error log |
| Secrets/keys leaked into Git or source | Hardcoded keys in code | Secrets in `C:\xampp\secure_credentials` (outside web root), `config/credentials.sample.php` committed, `git log -S` scan, `.gitignore` extended | C,I | `git log --all -p | grep ...` |
| Data leakage via browser back button | Stale sessions visible after logout | `send_no_cache_headers()` + `require_login()`; `require_login` redirects | C | browser back test |
| CSRF | Cross-site request forging on forms | Random per-form tokens, verified server-side | C | delete token with devtools |
| OTP misuse | Predictable or reusable codes | `random_int(0, 10^6-1)`, hashed storage, expiry 5 min, 3 attempts, single use, 3 resends/15 min | C | curl/CLI tests |
| Admin abuse / privilege escalation | Weak admin session | Same session hardening for admins (15 min); generation reset on global invalidation; non-admin → `ADMIN_ACCESS_DENIED` | C | session gen test |

---

## Additional Student-Project Risks (defense: same mechanisms)

1. **Pre-verification abuse** — replayed login URLs / guessed usernames → targeted via event `login_failed` logs (no alerts) + rate limits; CAPTCHA after 2 failures.
2. **Trainer sops** — password reuse of school-wide credentials is prevented by last-3 history + complexity rules (8+ chars, upper/lower/digit/symbol).
3. **Logo server-side availability** — API responses return JSON only; session IDs are HttpOnly.
4. **Local screenshot leakage of tests** — handled by `HashKey` + `random_bytes` for all files (see Development Journal).

---

## Notes

- Threats marked "will be tested" are exercised during the 18-minute live demo (§17) and the 18-point self-test (docs/DEMO.md TODO).
- Full event vocabulary used for detections: `login_success`, `otp_verified`, `login_failed`, `LOCKOUT_TIER_1/2/3`, `IP_BLOCKED`, `ALERT_EMAIL_SENT`, `ADMIN_VIEWED_DASHBOARD`, `ADMIN_ACCESS_DENIED`.
