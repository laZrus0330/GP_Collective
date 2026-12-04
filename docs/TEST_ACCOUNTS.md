# Test Accounts (Handbook §16.2 / A: "Test accounts")

**Updated 26 November 2026.** These are the current live database accounts created for the project/demo environment. Passwords are intentionally simple for testing; rotate them before any real deployment.

## Accounts

| Role | ID | Full name | Email | Username | Password | Campus | Status |
|---|---|---|---|---|---|---|---|
| Admin | ADM-0001 | GP Collective Admin | `admin@carsu.edu.ph` | `admin` | `Admin123!` | Main | active |
| Student | 2026-0101 | CSU Student 01 | `student01@carsu.edu.ph` | `student01` | `Student01!` | Main | active |
| Student | 2026-0102 | CSU Student 02 | `student02@carsu.edu.ph` | `student02` | `Student02!` | Main | active |
| Student | 2026-0103 | CSU Student 03 | `student03@carsu.edu.ph` | `student03` | `Student03!` | Main | active |
| Student | 2026-0104 | CSU Student 04 | `student04@carsu.edu.ph` | `student04` | `Student04!` | Main | active |
| Student | 2026-0105 | CSU Student 05 | `student05@carsu.edu.ph` | `student05` | `Student05!` | Main | active |
| Student | 2026-0106 | CSU Student 06 | `student06@carsu.edu.ph` | `student06` | `Student06!` | Main | active |
| Student | 2026-0107 | CSU Student 07 | `student07@carsu.edu.ph` | `student07` | `Student07!` | Main | active |
| Student | 2026-0108 | CSU Student 08 | `student08@csucc.edu.ph` | `student08` | `Student08!` | Cabadbaran | active |
| Student | 2026-0109 | CSU Student 09 | `student09@csucc.edu.ph` | `student09` | `Student09!` | Cabadbaran | active |
| Student | 2026-0110 | CSU Student 10 | `student10@csucc.edu.ph` | `student10` | `Student10!` | Cabadbaran | active |

## Security questions & answers (default for all students)

All student accounts have the same 3 default security questions set (3/3). Answers are case-insensitive in the app.

| # | Question | Answer |
|---:|---|---|
| 1 | What was the name of your first pet? | `Blue` |
| 2 | Who was your best friend in elementary school? | `Alex` |
| 3 | Who was your favorite teacher in high school? | `Maria` |

**Applies to:** `student01`–`student10`.

**Admin note:** the admin account does not use the student security-question flow.

**Quick checks:**
1. **Admin:** sign in at `admin/login.php` with `admin@carsu.edu.ph` / `Admin123!`.
2. **Student:** sign in at `login.php` with any `student01`–`student10` account above.
3. **Forgot/reset:** use a student account, answer the 3 default questions (`Blue`, `Alex`, `Maria`), then complete OTP/reset.
4. **Lockout:** 2 failed log-ins show the “Forgot Password?” link; 3 lock the account for 15 s, 6 for 30 s, 9 for 60 s (see `docs/SECURITY_VALUES.md`).

**Where to look:** OTPs are dispatched via SMTP or logged to `uploads/mail_logs/outbox.log` (offline fallback), which stores redacted codes.

---

## Appendix C — Development Journal

Per handbook §16.2, Appendix C — one page per week. Written honestly (per Appendix C: read for honesty, not polish).

### Week of 18–24 Nov 2026 — Retrofit launch (Day 1–3)
- **Built:** P0 (repo + values + append-only), P1 (registration columns + validators + form), P2 (questions + forgot), P3 (lockout + IP), P4 (countdown), P5 (dashboard), P6 (pending at start).
- **Stuck:** Several PowerShell string-interpolation issues (blue smoke, not code); MySQL drops twice (XAMPP server management); `$2y$` strings inside scripts.
- **Solved:** Used `Get-Content | mysql` for idempotent migrations; for migrations used a private procedure (`usp_gpc_add_col_if_missing`); for unit tests, CLI scripts under `tests/`.
- **Commits:** 22 by end of day 1.

### Week 1 — Hardening, questions, lockout, alerts
- **Built:** password min 8/max 64, OTP 5/3, idle 15, tiered lockout ladder, IP block, lockout alerts, questions on forgot, password-changed alerts (§9).
- **Stuck:** Choosing which of the app's questions fit the handbook's §5 question bank; the `user_security_answers` schema reuse vs. the seed I wrote.
- **Solved:** Documented in DESIGN_DECISIONS.md.

### Week 2 — Dashboard + monitor rebuild
- **Built:** 4-card dashboard → expanded to 6 cards, flags panel, recent-50 + filters, auto-refresh; monitor rebuilt to 4 patterns + deduped flags + handbook console report.
- **Stuck:** `security_flags` table already existed in the codebase — I had to migrate shape instead of creating it.
- **Solved:** Migration SQL + code updates, tested.

### Week 3 — Polish + docs
- **Built:** Error mapping, privacy note, threat model, test accounts, demo drills.
- **Stuck:** Finding an SMTP inbox that works without a configured SMTP host (MailPit approved for demo).
- **Solved:** used `log_offline_mail` fallback; documented.

### Remaining (if budget allows)
- Restore server power backup (on approved).
- Rerun baseline smoke of the demo in front of an audience (checkpoint).
