# GP Collective — Database Documentation

This directory contains the database structure, seed data, and schema migrations for GP Collective.

## Directory Structure

```
database/
├── schema.sql                     # Full canonical database schema
├── sample_data.sql                # Seed data for categories, products, test users, and orders
├── migrations/
│   └── admin_migration.sql        # Migration for admin activity logs, invitations, and soft-deletes
└── seeds/
    └── seed_admin.php             # Initial administrator account generator
```

## Quick Setup

### 1. Create the Database & Schema
```bash
mysql -u root -p < database/schema.sql
```

### 2. Populate Sample Data (Optional)
```bash
mysql -u root -p gp_collective < database/sample_data.sql
```

### 3. Run the Admin Seeder
```bash
php database/seeds/seed_admin.php
```
Or in a web browser: `http://localhost/GP_Collective/seed_admin.php`
