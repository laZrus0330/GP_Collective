# O — Test Accounts (Handbook §16.2 / A: "Test accounts")

**Documented 20 November 2026.** Accounts are demo data used in the live demo; delete them after the presentation or rotate the passwords.

> Note: These are "Demo Student One" / "Demo Student Two" — accounts named for the demo. In production they'd be real students.

| Role | Email (inbox) | Known password | Access |
|---|---|---|---|
| Student 1 | `student1@carsu.edu.ph` | `StudentPass123!` | Login, store, forgot/reset flows |
| Student 2 | `student2@carsu.edu.ph` | `StudentPass456!` | Same, for 2-user demos |
| Admin | `admin@carsu.edu.ph` | `DemoAdmin2026!` | Admin dashboard, monitoring log, flags |

### Security questions & answers (shared, canonical)

`student1` (id 15, username `student1`) and `student2` (id 16, username `student2`)
have three hand-picked security questions each. The forgot/reset flow asks these;
the same answers work (case-insensitive, letters/spaces only):

| User | Q1 | A1 | Q2 | A2 | Q3 | A3 |
|---|---|---|---|---|---|---|
| Student 1 (`student1@carsu.edu.ph`) | 1. First pet? | `Bantay` | 4. Mother's maiden first name? | `Maria` | 7. Elementary school? | `Central Elementary School` |
| Student 2 (`student2@carsu.edu.ph`) | 1. First pet? | `Brownie` | 3. Favorite high-school teacher? | `Reyes` | 8. First dish you cooked? | `Adobo` |

**Do not register a new demo user with answers you need to remember — the
reset flow needs them.** Adding a user is done via normal registration, and
`includes/services/answers.php` + `database/migrations/` hold the helper and
the matching schema.

**Demo scripts using them (6-minute flow, §17):**
1. Fresh demo account: register `demo01@carsu.edu.ph`, OTP-verify → log in, fail 3 times (alert email arrives), run forgot flow, run change, run monitor, open dashboard.
2. Admin: log in as `admin@carsu.edu.ph` / `DemoAdmin2026!` → open dashboard.
3. Forgot/reset: request code on a student account, verify question answer, new password.
4. Lockout: after 3 failures, see the 15 s countdown, then wait/observe.

**Where to look:** OTPs are dispatched via SMTP or logged to `uploads/mail_logs/outbox.log` (offline fallback), which now holds only redacted codes.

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
