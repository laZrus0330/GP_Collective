<?php
declare(strict_types=1);

/**
 * includes/core/db.php — GP Collective Database Connection (PHP PDO)
 * ─────────────────────────────────────────────────────────────────────────────
 * Establishes a secure PHP PDO connection using runtime application
 * credentials loaded from the external secure credentials file via
 * config/security_config.php.
 *
 * Standardized database connection variable: $pdo
 *
 * The runtime user (gp_app_user) has DML-only permissions:
 * SELECT, INSERT, UPDATE, DELETE. It cannot ALTER, DROP, or CREATE tables.
 */

require_once __DIR__ . '/../../config/security_config.php';
// Every page that queries users needs the name helper (users has no full_name column).
require_once __DIR__ . '/../services/names.php';

// DB_HOST, DB_NAME, DB_USER, DB_PASS are defined by security_config.php
// via the external credentials file at C:\xampp\secure_credentials\gp_collective_credentials.php

try {
    $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';
    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
} catch (PDOException $e) {
    error_log('[GP Collective] Database connection failed: ' . $e->getMessage());
    http_response_code(503);
    die('We are unable to process your request right now. Please try again later. [ERR-DB-CONN]');
}
