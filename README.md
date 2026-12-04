# GP Collective — Official Campus Merchandise & Essentials

GP Collective is a PHP/MySQL campus store for **Caraga State University**. It
combines a student storefront with the IT 107 security features: student
registration and DPA consent, email OTP verification, tiered login lockout with
CAPTCHA, security-question password recovery, password history, and an admin
portal with monitoring.

## Stack

- Apache + PHP 8.x (`pdo_mysql`, `gd` for the CAPTCHA image)
- MySQL 8.x / MariaDB 10.2+
- No Composer and no framework; PHPMailer is bundled under `libs/phpmailer/`

## Quick start (XAMPP)

1. Place the project at `C:\xampp\HTDocs\GP_Collective`.
2. Create the credentials file **outside the web root**:
   - copy `config/credentials.sample.php` to
     `C:\xampp\secure_credentials\gp_collective_credentials.php`;
   - fill in the database, SMTP, `master_key`, and `hmac_search_key` values.
   `config/security_config.php` refuses to boot if the file is missing or
   invalid. There is no `.env` loader in this project. To keep the file
   somewhere else, set the `GPC_CREDENTIALS_FILE` environment variable to
   its full path.
3. Restore the database using one of the canonical files:
   ```powershell
   # Full demo database (schema + current demo data)
   C:\xampp\mysql\bin\mysql.exe -u root -p gp_collective < database\gp_collective_dump.sql

   # Empty schema only
   C:\xampp\mysql\bin\mysql.exe -u root -p gp_collective < database\gp_collective_schema_only.sql
   ```
   Do **not** use `database/legacy/*` for setup; those files are historical.
4. Start Apache and MySQL, then open
   <http://localhost/GP_Collective/>.
5. Sign in with an account from `docs/TEST_ACCOUNTS.md`.
6. If the host/path differs, update `APP_BASE_URL` in
   `config/security_config.php`.

## Database layout

```
database/
├── gp_collective_dump.sql          # Canonical full restore (schema + demo data)
├── gp_collective_schema_only.sql   # Canonical empty schema
├── migrations/                     # Historical upgrade migrations
├── legacy/                         # Old pre-handbook schema/seed (do not use)
└── README.md                       # Restore/upgrade notes
```

- **Fresh install:** use `gp_collective_dump.sql` (demo data) or
  `gp_collective_schema_only.sql` (empty).
- **Upgrading an older database:** apply `migrations/*.sql` in the order they
  were committed, or restore the current dump if this is a disposable demo.
- **Legacy files:** `database/legacy/schema.sql` and
  `database/legacy/sample_data.sql` predate the handbook retrofit. They are kept
  for history and must not be used for setup.

## Main features

- Student-only registration with DPA consent and server-side validation.
- Official CSU email verification via 6-digit OTP (5-minute expiry, resend cap).
- Login with conditional CAPTCHA, 3/6/9 failure lockout tiers, and IP blocking.
- Forgot-password flow: identifier + CAPTCHA → security questions → OTP → reset.
- Password change/reset with last-3 password history enforcement.
- Admin portal: overview, products, orders, customers, reviews, categories,
  activity log, monitoring, security settings, and CSV export.
- Append-only `security_events` audit trail and background monitoring script.

## Directory map

```
GP_Collective/
├── index.php, login.php, register.php, verify_otp.php,
│   forgot_password.php, reset_password.php, change_password.php,
│   privacy.php, captcha.php, logout.php      # Web entry points
├── admin/                                    # Admin portal
│   ├── includes/                             # Auth guard, helpers, handlers, views
│   └── api/dashboard_stats.php               # Dashboard JSON endpoint
├── ajax/check_username.php                   # Live username availability
├── assets/
│   ├── css/styles.css, css/admin.css
│   ├── js/script.js, js/dashboard.js
│   └── logo/gp-logo.png
├── config/
│   ├── security_config.php                   # Credentials loader + policy defaults
│   ├── admin_config.php                      # Admin/store constants
│   └── credentials.sample.php                # Template only (never live secrets)
├── includes/
│   ├── auth_guard.php                        # Storefront session guard
│   ├── core/                                 # db, security, flash primitives
│   ├── handlers/                             # login, register, logout processors
│   └── services/                             # otp, lockout, alerts, mailer, crypto,
│                                             # validators, answers, questions,
│                                             # password_history
├── libs/phpmailer/                           # Bundled PHPMailer
├── scripts/                                  # monitor, preflight, encrypt-existing-users
├── tests/                                    # CLI regression tests
├── docs/                                     # Handbook + status + plans
├── uploads/mail_logs/                        # Offline mail fallback (runtime, ignored)
├── logs/                                     # Monitor logs (runtime, ignored)
├── .htaccess                                 # Directory listing/dotfile guard
└── .gitignore
```

## Documentation

- `docs/README.md` — index of current and archived docs
- `docs/CLEANUP_PLAN.md` — phased code cleanup plan with per-phase status
- `docs/SECURITY_VALUES.md` — the adviser's fixed security values and where each is enforced
- `docs/TEST_ACCOUNTS.md` — demo accounts and security answers
- `docs/STRUCTURE.md` — layering and file-placement rules
- `docs/SYSTEM_PROPOSAL.md`, `docs/THREAT_MODEL.md`,
  `docs/DESIGN_DECISIONS.md`, `docs/PRIVACY_NOTE.md`,
  `docs/ERROR_MESSAGE_MAPPING.md` — submission deliverables
- `docs/archive/` — finished plans and status reports (`FINAL_STATUS.md`,
  `RENOVATION_PLAN.md`, the retrofit prompt and others), kept for history
- `docs/monitoring_setup.md`, `docs/security_test.md` — operations/testing notes

## Verification

```powershell
cd C:\xampp\HTDocs\GP_Collective

# PHP syntax
Get-ChildItem -Recurse -Filter *.php | ForEach-Object {
    C:\xampp\php\php.exe -l $_.FullName
}

# Safe regression tests
C:\xampp\php\php.exe tests\test_registration_fields.php
C:\xampp\php\php.exe tests\test_lockout_alerts.php
```

`tests/test_password_history.php` inserts a temporary user and does not delete
it; run it only against a disposable database, or clean up its `TH-*` user
afterward.

## Security notes

- Live credentials and encryption keys stay in
  `C:\xampp\secure_credentials`, outside the web root.
- `.htaccess` files deny direct access to private folders and dotfiles.
- Runtime logs (`logs/`, `uploads/mail_logs/outbox.log`) are ignored by Git.
- Before publishing `gp_collective_dump.sql`, review it for personal data; it
  contains demo accounts and security-event history.
