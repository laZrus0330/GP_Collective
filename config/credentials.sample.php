<?php
/**
 * config/credentials.sample.php - Master Credentials Template
 * 
 * Copy this file to: C:\xampp\secure_credentials\gp_collective_credentials.php
 * (or anywhere outside the web root, and set the GPC_CREDENTIALS_FILE
 * environment variable to that path).
 * DO NOT commit live credentials, API secrets, or master encryption keys into Git.
 */

return [
    // Runtime application database credentials (DML only: SELECT, INSERT, UPDATE, DELETE)
    'db_host'          => 'localhost',
    'db_name'          => 'gp_collective',
    'db_user'          => 'gp_app_user',
    'db_pass'          => 'GENERATE_STRONG_RANDOM_PASSWORD',

    // CLI monitoring daemon database credentials (Audit read + security flags only)
    'monitor_user'     => 'gp_monitor_user',
    'monitor_pass'     => 'GENERATE_STRONG_RANDOM_PASSWORD',

    // Dedicated CLI migration credentials (DDL + DML)
    'migration_user'   => 'gp_migrator',
    'migration_pass'   => 'GENERATE_STRONG_RANDOM_PASSWORD',

    // SMTP Configuration (PHPMailer)
    'smtp_host'        => 'smtp.gmail.com',
    'smtp_port'        => 587,
    'smtp_user'        => 'gpcollective.csu@gmail.com',
    'smtp_pass'        => 'YOUR_APP_SPECIFIC_PASSWORD',
    'smtp_from'        => 'gpcollective.csu@gmail.com',

    // Cryptographic Keys (64 hex characters = 32 bytes = 256 bits)
    // Generate with: bin2hex(random_bytes(32))
    'master_key'       => '0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef',
    'hmac_search_key'  => 'fedcba9876543210fedcba9876543210fedcba9876543210fedcba9876543210',
];

