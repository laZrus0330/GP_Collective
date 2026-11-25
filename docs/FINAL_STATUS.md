# P — FINAL STATUS — GP Collective (IT 107, 18 Nov 2026)

## 1. Snapshot

- **Repo:** `C:\xampp\HTdocs\GP_Collective`, branch `main` — 21+ commits (retrofit launch, Nov 18)
- **Key docs:** `docs/SYSTEM_PROPOSAL.md` (Appendix A), `docs/THREAT_MODEL.md` (Appendix B), `docs/DESIGN_DECISIONS.md`, `docs/PRIVACY_NOTE.md`, `docs/ERROR_MESSAGE_MAPPING.md`, `docs/TEST_ACCOUNTS.md`, `docs/SYSTEM_PROPOSAL.md`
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
