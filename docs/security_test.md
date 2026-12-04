# GP Collective — Comprehensive Security Verification & Regression Test Matrix

This document provides a systematic verification guide for testing the complete GP Collective security infrastructure. Every test case outlines the target surface, procedure, expected behavior, and pass/fail criteria.

---

## Master Verification Matrix

| ID | Phase / Domain | Test Case Description | Pass Criteria |
|---|---|---|---|
| **TC-01** | Phase 1: Database | Schema migration idempotency | `database/migrations/security_migration.sql` runs without errors on clean or existing databases. |
| **TC-02** | Phase 1: Security Helpers | Dynamic setting resolution & caching | `get_security_setting()` returns DB value, respects cache, and falls back to config constants. |
| **TC-03** | Phase 2: Privacy Notice | RA 10173 consent requirement | Registration cannot proceed without `#reg-privacy-consent` checked; records consent timestamp & IP. |
| **TC-04** | Phase 2: Privacy Policy | Public compliance page | `privacy.php` renders cleanly with official CSU GP Collective branding and data protection officer info. |
| **TC-05** | Phase 3: Mailer | Offline dev mail logging | OTP emails write to `uploads/mail_logs/outbox.log` when SMTP server is unreachable. |
| **TC-06** | Phase 3: OTP Engine | Cryptographic hashing & cooldown | OTP stored as bcrypt hash; 60s cooldown enforced between resends; auto-expires in 5 mins. |
| **TC-07** | Phase 4: GD CAPTCHA | Distortion challenge & reload | `captcha.php` renders noise/lines image; changes code on click; validates case-insensitively. |
| **TC-08** | Phase 4: Lockout Shield | Brute-force account freezing | 3 consecutive failures lock the account for 15 s, 6 for 30 s, 9 for 60 s (students and admins). 10 failures from one IP in 10 min block that IP for 10 min. |
| **TC-09** | Phase 4: Admin Controls | Settings page | `admin/security_settings.php` shows the fixed lockout ladder and IP block read-only; the CAPTCHA trigger and idle timeouts save to the DB immediately. |
| **TC-10** | Phase 5: Customer 2FA | Two-step customer login | Successful password navigates to `verify_otp.php`; correct OTP initializes full session in `index.php`. |
| **TC-11** | Phase 5: Admin 2FA | Two-step admin login | Admin password navigates to `admin/verify_otp.php`; OTP initializes admin session in `overview.php`. |
| **TC-12** | Phase 6: Password Policy | CSU complexity validation | Passwords shorter than 8 or longer than 64 chars, or lacking uppercase, lowercase, digit, or symbol, are rejected. |
| **TC-13** | Phase 6: Anti-Enumeration | Password reset response | `forgot_password.php` gives identical confirmation message regardless of whether identifier exists. |
| **TC-14** | Phase 6: Password Change | Current password & reuse check | Rejects wrong current password; rejects new password matching current password; dispatches email alert. |
| **TC-15** | Phase 7: Idle Timeout | Dynamic inactivity expiration | Inactivity exceeding `session_timeout_*` destroys session and redirects with warning alert. |
| **TC-16** | Phase 7: Global Logout | Emergency session invalidation | "Invalidate All Sessions Now" bumps generation; revokes all existing sessions on next click. |
| **TC-17** | Phase 7: Back-Button | Browser cache prevention | Pressing Back after logout forces server re-validation and redirects to sign-in. |
| **TC-18** | Phase 8: Monitoring | SVG telemetry chart & audit | `admin/monitoring.php` renders 24h chart offline; logs all security events with IP & severity. |
| **TC-19** | Phase 8: CSV Export | Audit trail streaming | `admin/export_monitoring.php` streams CSV with UTF-8 BOM adhering to active UI filters. |
| **TC-20** | Phase 9: CLI Monitor | Automated maintenance daemon | `scripts/monitor.php` cleans expired OTPs, prunes old attempts, and flags intrusion spikes. |

---

## Detailed Step-by-Step Test Procedures

### Test 1: Data Privacy Act Consent & Timestamping (Phase 2)
1. Navigate to [`register.php`](http://localhost/GP_Collective/register.php).
2. Fill out all registration fields with valid student information, but leave the **Data Privacy Consent** checkbox unchecked.
3. Click **Create Student Account**.
4. **Expected:** Registration is blocked client-side and server-side.
5. Check the consent box, solve the CAPTCHA, and submit.
6. **Expected:** Registration succeeds, stages OTP, and records `privacy_consent_at`, `privacy_consent_ip`, and `privacy_consent_version` in the database.

---

### Test 2: Two-Step Login with OTP & Mail Fallback (Phases 3 & 5)
1. Navigate to [`login.php`](http://localhost/GP_Collective/login.php).
2. Enter valid student email or Student ID and correct password.
3. Submit form $\rightarrow$ system redirects to [`verify_otp.php`](http://localhost/GP_Collective/verify_otp.php).
4. Open [`uploads/mail_logs/outbox.log`](file:///c:/xampp/htdocs/GP_Collective/uploads/mail_logs/outbox.log) to retrieve the dispatched 6-digit verification code.
5. Enter code on `verify_otp.php`.
6. **Expected:** Session starts, `index.php` loads, and welcome banner renders with student name.

---

### Test 3: Brute-Force Lockout & CAPTCHA Escalation (Phase 4)
1. On [`login.php`](http://localhost/GP_Collective/login.php), enter a valid email and intentionally incorrect passwords.
2. After 2 failed attempts:
   - **Expected:** CAPTCHA challenge box appears, and the "Forgot Password? Reset Here" link shows.
3. After 3 failed attempts:
   - **Expected:** Account locks for 15 seconds. The page shows a live countdown and disables the sign-in button. After 6 failures the lock is 30 s, after 9 it is 60 s.
4. Sign in to [`admin/security_settings.php`](http://localhost/GP_Collective/admin/security_settings.php) as Super Admin.
5. Locate the locked account in the **Active Lockouts** table and click **Unlock Now**.
6. **Expected:** Account is immediately unfrozen and student can sign in again.

---

### Test 4: Password Complexity & Recovery (Phase 6)
1. Navigate to [`forgot_password.php`](http://localhost/GP_Collective/forgot_password.php).
2. Enter an unassociated email address (e.g., `nobody@carsu.edu.ph`).
3. Solve CAPTCHA and submit.
4. **Expected:** Identical generic success notification appears to prevent user enumeration attacks.
5. Enter a real registered account and solve CAPTCHA.
6. Verify OTP on `verify_otp.php` to access `reset_password.php`.
7. Attempt setting new password to `simplepassword` or `Test12345`.
8. **Expected:** Rejected with specific policy violations (requires 8–64 chars, uppercase, lowercase, number, symbol).
9. Supply compliant password `CampusSecure2026#` $\rightarrow$ password updates successfully.

---

### Test 5: Inactivity Timeout & Back-Button Defense (Phase 7)
1. Sign in to [`index.php`](http://localhost/GP_Collective/index.php).
2. Click user avatar and select **Logout**.
3. After being redirected to `login.php?logged_out=1`, click the browser's **Back** button.
4. **Expected:** Due to `Cache-Control: no-store, no-cache, must-revalidate` and `Clear-Site-Data: "cache", "storage"`, the browser does not display the cached dashboard and re-verifies session status with the server.

---

### Test 6: Intrusion Monitoring & CSV Export (Phase 8)
1. Sign in as Admin and navigate to [`admin/monitoring.php`](http://localhost/GP_Collective/admin/monitoring.php).
2. Observe KPI metric counters and 24-hour SVG activity graph.
3. In the audit trail, filter by **Severity: Warning** or search by target IP.
4. Click **Export Audit CSV**.
5. **Expected:** Browser downloads `gp_collective_security_events_YYYY-MM-DD_HHMMSS.csv` containing filtered records.

---

### Test 7: CLI Maintenance & Threat Spikes (Phase 9)
1. Open PowerShell or Command Prompt.
2. Execute the maintenance monitor:
   ```cmd
   C:\xampp\php\php.exe C:\xampp\htdocs\GP_Collective\scripts\monitor.php
   ```
3. **Expected:** Clean execution summary showing expired OTPs purged, login attempts cleaned, and zero unhandled errors.
4. Attempt running via browser at [`http://localhost/GP_Collective/scripts/monitor.php`](http://localhost/GP_Collective/scripts/monitor.php).
5. **Expected:** HTTP 403 Forbidden (*Access Denied: This maintenance script must be executed via the PHP Command Line Interface*).

