# P — Privacy Note (per handbook §4.3, P5, CO1)

**System:** GP Collective — campus merchandise & essentials store (Caraga State University).
**Published on:** 18 November 2026.
**Version:** v1.0-2026 (constant `PRIVACY_POLICY_VERSION`).

> **Note for students:** The word "student" in this system follows CSU's use of it; accounts are used by students of Caraga State University.

## 1. What we collect, why, and how it is protected

| Data | Personal/sensitive under RA 10173? | Required by | How protected |
|---|---|---|---|
| ID Number (e.g., `2026-1234`) | Yes — identifies a person | Registration (§4.4) | PK of `users`; unique on `students_id`; Hashed with bcrypt (never reversible) |
| Names: First, Middle, Family, Extension | Yes — personal identifiers | Registration (§4.5) | Validation only; not separately indexed |
| Birthdate | Sensitive Personal Information | Registration (§4.6) | Server-validates; readable on profile page |
| Address (Purok, Barangay, Municipality, Province, Country, ZIP) | Sensitive — spatial | Registration (§4.7) | Stored plainly (less sensitive than phone; see note below) |
| Email (official CSU) | Sensitive Personal Information | Registration (§4.8) | `strtolower()`, unique, CSU-only domain |
| Username | Sensitive (account identifier) | Registration (§4.9) | Unique; 6–20 chars; encrypted on logins |
| Password + re-enter | Sensitive — secret | Registration (§4.9) | Hashed (bcrypt) |
| Security answers (3 questions) | Sensitive — reused across services | Registration (§5) | Hashed, lowercase, never shown back |
| Contact number | Sensitive — physical address/contact point | Registration (system fields) | **AES-256-GCM at rest** (ciphertext + blind index); shown only on owner's profile |
| Course, Year Level, Campus | Mildly personal | Registration (§4.9.5) | Searchable; not "sensitive" under the usual definition |
| Orders/Reviews | Sensitive — financial & activity data | Existing | Hashed on PII tables |

## 2. Who we are & how to reach us

- **Owner:** Caraga State University — PH. | (All data is kept in the database, protected by the Application module)
- **We do NOT share data with third parties.**

## 3. How long we keep it

- User data: retained while the account is active (see `security_settings.session_timeout_*`);
- Audit log (`security_events`): **append-only; retained indefinitely** — the DB has no DELETE path on it (see docs/THREAT_MODEL.md);
- OTP records (`otps`): expired records purged > 24 h;
- Login attempts: settled records pruned after 7 days;
- Reset requests: rate-limited per email (3/hour), expire in 15 minutes.

## 4. Sharing

Shared only with:
- The account owner (self) — the profile page, visible on their screens;
- Admins (Caraga State University's IT security team) — via the admin dashboard (read-only) & monitoring log (read-only);
- **No sharing with third parties** — the store, the cart, the surfboards, the network, the router (app seems fine).

## 5. Protection of personal data (design level, references)

- Passwords/answers/OTPs: hashed (bcrypt)
- Phone: AES-256-GCM at rest (`phone_encrypted`, `phone_iv`, `phone_tag`, `phone_bindex` via `includes/services/crypto.php`)
- DB & SMTP secrets: outside web root (`C:\xampp\secure_credentials`)
- `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`

---

**Data subject rights (per RPAS §35.4):** contact the university security team (see §2). This system's access to user data is read-by-admin; rights requests go to CSUAdminTeam@carsu.edu.ph.
