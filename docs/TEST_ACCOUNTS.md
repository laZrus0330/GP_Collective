# Test Accounts (Handbook §16.2 / A: "Test accounts")

**Updated 4 December 2026.** The database was reset to these three demo accounts (1 admin, 2 students), and each email is an inbox the owner can open on demo day. Passwords are simple on purpose for testing; change them before any real deployment.

## Accounts

| Role | ID | Full name | Email | Username | Password | Campus | Status |
|---|---|---|---|---|---|---|---|
| Admin | ADM-0001 | GP Collective Admin | `lazrus0330@gmail.com` | `admin` | `Admin123!` | Main | active |
| Student | 2026-0101 | Vhen Ian Balsicas | `vhenian.balsicas@csucc.edu.ph` | `student01` | `Student01!` | Cabadbaran | active |
| Student | 2026-0102 | Alexandria Camarin Dagani | `adagani0330@gmail.com` | `student02` | `Student02!` | Main | active |

Any email domain can register. A CSU address (@carsu.edu.ph → Main, @csucc.edu.ph → Cabadbaran) sets the campus automatically; any other address picks it from the Campus dropdown.

## Security questions & answers (both students)

Both student accounts have the same 3 security questions set. Answers are case-insensitive in the app.

| # | Question | Answer |
|---:|---|---|
| 1 | What was the name of your first pet? | `Blue` |
| 2 | Who was your best friend in elementary school? | `Alex` |
| 3 | Who was your favorite teacher in high school? | `Maria` |

**Applies to:** `student01` and `student02`.

**Admin note:** the admin account does not use the student security-question flow.

**Quick checks:**
1. **Admin:** sign in at `admin/login.php` with `admin` (or `lazrus0330@gmail.com`) / `Admin123!`.
2. **Student:** sign in at `login.php` with `student01` or `student02` (Student ID, email or username).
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
