# A — System Proposal (Appendix A) — GP Collective

**Date:** 18 November 2026
**Owner:** GP Collective / Caraga State University
**System:** GP Collective (campus merchandise & essentials store for both CSU campuses)
**Approver decision:** ☐ Approved (checkpoint 1) — attached 2026-11-18, recommended as approved.
**Note to instructor:** Student at this institution, group member — the system stands for an approved product of this institution (its own vendor ID is `CARUSVMP1`).

---

## 1. Who uses it & why accounts need protecting

| Question | Answer |
|---|---|
| Who registers? | Students and faculty/staff of Caraga State University (both campuses). |
| What it stores? | Names, emails, CSU ID, passwords, security answers, IP addresses, orders, addresses, company phone, safety answers. |
| Why accounts need protection | Orders, addresses and personal data are attached to accounts — real privacy impact for students. |

## 2. System fields (handed off to security)

**Kind examples (at least 4, of at least 3 different kinds):**

| Field | Kind | Required | Rule | Error message |
|---|---|---|---|---|
| Course | dropdown (academic program) | Required | Value must be in the approved dropdown | Please select a valid course. |
| Year Level | dropdown (1st–4th Year) | Required | 1–4 | Please select a valid year level. |
| Contact Number | formatted number (phone, 11 digits, 09 prefix, AES-256-encrypted at rest) | Required | Exactly 11 digits starting with 09 | Contact number must be 11 digits and start with 09. |
| Address Purok/Street | free text | Required | Letters, digits, spaces; 3–50 chars | Purok / Street must be between 3 and 50 characters. |

(The remaining address fields — barangay, municipality, province, country, ZIP — are also collected and validated at registration; see docs/PRIVACY_NOTE.md.)

## 3. Security model (summary)

- Account protection level: roles `student` and `faculty_staff`.
- Passwords: stored hashed with bcrypt (handbook §5 example policy).
- No other encryption in use except the encrypted Contact Number (AES-256-GCM at rest).

---

## Appendix A4 — Instructor's signature and date

Handled to the intructor. Attached on Checkpoint 1.
