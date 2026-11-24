<?php
declare(strict_types=1);

/**
 * config/admin_config.php — GP Collective Application Configuration
 *
 * SECURITY: This directory is protected by config/.htaccess (Deny from all).
 * Never expose this file via a web-accessible URL.
 * Never commit real secret keys to version control.
 *
 * To use: require_once __DIR__ . '/../config/admin_config.php';
 */

// ── Admin Registration ───────────────────────────────────────────────────────
// Secret key required to register a new admin account.
// Change this immediately after first use.
if (!defined('ADMIN_REGISTRATION_KEY')) {
    define('ADMIN_REGISTRATION_KEY', 'CHANGE-ME-BEFORE-GOING-LIVE');
}

// ── Application ─────────────────────────────────────────────────────────────
if (!defined('APP_NAME')) {
    define('APP_NAME', 'GP Collective Admin');
}

// Absolute filesystem path to the project root (GP_Collective/)
if (!defined('BASE_PATH')) {
    define('BASE_PATH', dirname(__DIR__));
}

// ── File Uploads ─────────────────────────────────────────────────────────────
if (!defined('UPLOADS_PATH')) {
    define('UPLOADS_PATH', BASE_PATH . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'products');
}

// Max image upload size in bytes (2 MB)
if (!defined('MAX_UPLOAD_BYTES')) {
    define('MAX_UPLOAD_BYTES', 2 * 1024 * 1024);
}

// Allowed image MIME types (checked with finfo, not just file extension)
if (!defined('ALLOWED_MIME_TYPES')) {
    define('ALLOWED_MIME_TYPES', ['image/jpeg', 'image/png', 'image/webp']);
}

// ── Pagination ────────────────────────────────────────────────────────────────
if (!defined('DEFAULT_PER_PAGE')) {
    define('DEFAULT_PER_PAGE', 20);
}

// Allowed per-page options (whitelist)
define('ALLOWED_PER_PAGE', [10, 20, 50, 100]);
