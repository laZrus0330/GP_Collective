# GP Collective — Database Documentation

This directory contains the canonical database snapshots, upgrade migrations,
and archived pre-handbook files.

## Canonical files

```
database/
├── gp_collective_dump.sql          # Full restore: current schema + demo data
├── gp_collective_schema_only.sql   # Empty schema only
├── migrations/                     # Historical upgrade migrations
├── legacy/                         # Old schema/seed (do not use for setup)
└── README.md
```

- **`gp_collective_dump.sql`** — use this for a complete demo restore. It
  includes the current table shape and the seeded demo accounts.
- **`gp_collective_schema_only.sql`** — use this when you want an empty database
  with the current structure.
- **`migrations/`** — use these only when upgrading an older database. For a
  fresh install, the two snapshots above already contain the final shape.
- **`legacy/`** — `schema.sql` and `sample_data.sql` predate the IT 107
  handbook retrofit. They are kept for history and must **not** be used to set
  up the current system.

## Restore

```powershell
# Full demo database
C:\xampp\mysql\bin\mysql.exe -u root -p gp_collective < database\gp_collective_dump.sql

# Empty schema
C:\xampp\mysql\bin\mysql.exe -u root -p gp_collective < database\gp_collective_schema_only.sql
```

Create the database first if it does not exist:

```sql
CREATE DATABASE gp_collective
  DEFAULT CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;
```

The application connects with the runtime account from
`C:\xampp\secure_credentials\gp_collective_credentials.php` (DML only:
`SELECT`, `INSERT`, `UPDATE`, `DELETE`). Schema changes need a separate
DDL-capable account.

## Upgrades

The live database records applied migrations in `schema_migrations`. If you are
upgrading an existing installation, apply the files in `migrations/` in the
order they were committed, and check `schema_migrations` before re-running
anything. Each migration is written to be idempotent where practical.

Notable migrations:

| File | Purpose |
|---|---|
| `security_migration.sql` | OTPs, login attempts, lockouts, security events, settings |
| `admin_migration.sql` | Admin activity logs, invitations, soft-deletes |
| `handbook_registration_fields.sql` | Handbook registration columns |
| `handbook_security_flags_shape.sql` | Security-flag dedupe/severity shape |
| `add_inactive_status_migration.sql` | Adds the `inactive` account status |
| `it107_upgrade_migration.sql` | IT 107 dual-key/security upgrade |
| `phone_tag_varchar_migration.sql` | Widens `users.phone_tag` to `VARCHAR(64)` |
| `department_replaces_course.sql` | Moves each user's course into `users.department` (the college at their campus), then drops `users.course` |
| `users_drop_column_comments.sql` | Removes the column comments (notes and examples) from `users` |
| `drop_column_comments.sql` | Removes the remaining column and table comments from every other table |
| `users_id_number_only.sql` | Makes `users.id_number` the only user ID: drops `users.id` and `users.student_id`; every `user_id` column and its foreign key now uses the school ID |
| `database_polish.sql` | OTP/invite expiry no longer resets on update; handbook column sizes and CHECK rules; removes unused columns, indexes, settings and `legacy_id_mappings`; triggers make the three log tables append-only |
| `users_name_parts_only.sql` | Each fact stored once: drops `users.full_name` (the name is kept as its parts), `users.age` (worked out from `birthdate`) and `order_items.subtotal` (quantity × unit price); registration fields become required; `year_level` takes only 1–4; `security_flags.flag_date` is generated from `flagged_at` |
| `users_drop_key_version.sql` | Drops `users.key_version`, which nothing used; the contact number keeps `phone_encrypted`, `phone_iv` and `phone_tag` |

## Demo accounts

See `docs/TEST_ACCOUNTS.md`. Demo credentials are for local demonstration only.

## Before publishing

`gp_collective_dump.sql` contains demo accounts, password hashes, and security
event history. Review/sanitize it before putting it in a public repository.
