# GP Collective — Official Campus Merchandise & Essentials

**GP Collective** is a full-featured campus merchandise and student essentials web application tailored for **Caraga State University (CSU)** students, faculty, and administrative staff across both **Main Campus (Ampayon)** and **Cabadbaran Campus**.

---

## 📁 System Architecture & Directory Structure

Two layers: a **web-exposed surface** (only entry-point pages, assets, uploads)
and a **private application core** (every folder below is HTTP-denied by its own
`.htaccess`). See `docs/STRUCTURE.md` for layering rules and rationale.

```
GP_Collective/
│
│  ═══ WEB-EXPOSED SURFACE (entry points only) ═══
│
├── index.php                        # Public storefront catalog & shopping cart
├── login.php                        # Student / Faculty login (step 1 of OTP flow)
├── register.php                     # Student / Faculty registration + privacy consent
├── verify_otp.php                   # OTP verification (numerous flows) — storefront
├── forgot_password.php              # Password recovery request + CAPTCHA
├── reset_password.php               # OTP-verified password reset
├── change_password.php              # Logged-in password change (storefront side)
├── privacy.php                      # Data Privacy Act (RA 10173) consent policy
├── captcha.php                      # Self-hosted GD image CAPTCHA endpoint
├── logout.php                       # Storefront logout (kills session + cache)
│
├── admin/                           # Staff portal (fully encapsulated)
│   ├── index.php                    # Entry point → redirects to overview.php
│   ├── login.php                    # Admin login (step 1 of OTP flow)
│   ├── register.php                 # Invite-token admin onboarding
│   ├── verify_otp.php               # OTP verification — admin portal
│   ├── logout.php                   # Admin logout
│   ├── overview.php                 # KPI cards, metrics, action queue
│   ├── products.php                 # Catalog, stock, archiving
│   ├── orders.php                   # Order processing & status transitions
│   ├── categories.php               # Category taxonomy
│   ├── customers.php                # Student/faculty account oversight
│   ├── admins.php                   # Staff roster + invite tokens (super_admin)
│   ├── reviews.php                  # Review moderation
│   ├── activity_log.php             # Immutable audit trail
│   ├── monitoring.php               # Security monitoring dashboard (live events)
│   ├── security_settings.php        # Lockout/session-timeout control panel (super_admin)
│   ├── export_monitoring.php        # CSV export of filtered monitoring data
│   ├── change_password.php          # Admin password change
│   └── includes/                    # Private admin backend (HTTP-denied)
│       ├── .htaccess                # Deny all direct web access
│       ├── auth_guard.php           # Session verification, permissions, CSRF boot
│       ├── functions.php            # Formatting helpers, badges, role checks
│       ├── handlers/                # Form processors
│       │   ├── login.inc.php        # Admin authentication processor
│       │   ├── register.inc.php     # Token-based admin registration
│       │   └── logout.inc.php       # Admin session teardown
│       └── views/                   # Layout partials
│           ├── header.php           # Sidebar navigation & admin header shell
│           └── footer.php           # Footer shell, drawer JS, toast alerts
│
│  ═══ PRIVATE APPLICATION CODE (HTTP-denied) ═══
│
├── includes/                        # Storefront application internals
│   ├── .htaccess                    # Deny all direct web access
│   ├── auth_guard.php               # Storefront guard: session, suspension, timeout
│   ├── core/                        # Kernel/shared primitives
│   │   ├── db.php                   # PDO connection singleton
│   │   ├── security.php             # Sessions, CSRF, escaping, route guards, log_event()
│   │   └── flash.php                # Flash/alert message queue
│   ├── services/                    # Domain services
│   │   ├── otp.php                  # OTP issue/verify (hashed, expiring, single-use)
│   │   ├── lockout.php              # Brute-force lockout + CAPTCHA gating (users & admins)
│   │   ├── mailer.php               # PHPMailer SMTP wrapper + offline outbox fallback
│   │   └── validators.php           # Input & password-strength validation
│   └── handlers/                    # Form processors
│       ├── login.inc.php            # Customer authentication (password → OTP staging)
│       ├── register.inc.php         # Registration, consent, pending-status creation
│       └── logout.inc.php           # Customer session teardown
│
├── assets/                          # Shared static assets (web-served)
│   ├── css/admin.css                # Admin portal design system
│   ├── css/styles.css               # Storefront stylesheet
│   ├── js/script.js                 # Storefront interactions
│   └── logo/                        # gp-logo.png, gp-boat-logo.png, v-logo.png
│
├── uploads/                         # User-generated content (web-served, no PHP exec)
│   ├── products/                    # Product images (.htaccess: static files only)
│   └── mail_logs/                   # Offline SMTP outbox log (HTTP-denied)
│
├── config/                          # Protected configuration (HTTP-denied)
│   ├── .htaccess
│   ├── admin_config.php             # Store constants, upload sizes, pagination
│   └── security_config.php          # Security defaults, SMTP creds, settings helpers
│
├── database/                        # Schema, migrations, seeds (HTTP-denied)
│   ├── .htaccess
│   ├── schema.sql                   # Canonical schema
│   ├── sample_data.sql              # Seed catalog & test users
│   ├── README.md                    # Database setup guide
│   ├── migrations/
│   │   ├── admin_migration.sql      # Admin tables & audit log
│   │   └── security_migration.sql   # Security layer tables (otps, lockouts, settings…)
│   └── seeds/
│       └── seed_admin.php           # One-time super admin CLI seeder
│
├── libs/                            # Bundled third-party code (HTTP-denied)
│   └── phpmailer/                   # PHPMailer (Exception, PHPMailer, SMTP)
│
├── scripts/                         # CLI maintenance (HTTP-denied)
│   └── monitor.php                  # Scheduled security maintenance & anomaly alerts
│
├── docs/                            # Developer documentation (HTTP-denied)
│   ├── STRUCTURE.md                 # ← Layering rules & file-placement guide
│   ├── DESIGN.md                    # UI/UX specifications
│   ├── PRODUCT.md                   # Product specification
│   ├── monitoring_setup.md          # Task Scheduler setup for monitor.php
│   ├── security_test.md             # Security regression test checklist
│   └── AI_PROMPT_SECURITY.md        # Security-upgrade master prompt (historical)
│
├── .htaccess                        # Root guard: no dir listing, dotfiles blocked
├── .env.example                     # Environment template (copy → .env)
└── .gitignore                       # Secrets, uploads, logs excluded from Git
```

---

## 🚀 Quick Setup & Installation

### 1. Prerequisites
- **Web Server**: Apache (XAMPP / WampServer)
- **PHP**: PHP 8.0 or newer with `pdo_mysql` enabled
- **Database**: MySQL 5.7+ or MariaDB 10.2+

### 2. Database Setup
1. Import the database schema from `database/schema.sql`:
   ```bash
   mysql -u root -p < database/schema.sql
   ```
2. (Optional) Populate sample data:
   ```bash
   mysql -u root -p gp_collective < database/sample_data.sql
   ```
3. Run the admin seeder (CLI only — `database/` is HTTP-denied):
   ```bash
   C:\xampp\php\php.exe database\seeds\seed_admin.php
   ```
   Then delete `database/seeds/seed_admin.php` immediately after use.
