# Legacy database files — do not use for setup

These files predate the IT 107 handbook retrofit and describe an older
`users`/`admins` shape (for example, `users.phone_number` and the old status
set). They are kept only for history and comparison.

For current setup, use:

- `database/gp_collective_dump.sql` — full demo restore
- `database/gp_collective_schema_only.sql` — empty current schema
- `database/migrations/` — upgrade path for an older database

Do not import `schema.sql` or `sample_data.sql` into the current database.
