<?php
declare(strict_types=1);

/**
 * config/security_config.php — GP Collective Security Configuration
 * ─────────────────────────────────────────────────────────────────────────────
 * Loads credentials exclusively from the external credentials file stored
 * outside the web root. Falls back to safe error halt if the file is missing
 * or malformed. Never defines hardcoded production secrets.
 *
 * SECURITY: Protected by config/.htaccess. Never expose this file directly.
 */

if (!defined('BASE_PATH')) {
    define('BASE_PATH', dirname(__DIR__));
}

// ============================================================================
// EXTERNAL CREDENTIALS LOADER (Strictly outside web root)
// ============================================================================
// Default location on the XAMPP dev machine. Another host can point elsewhere
// with the GPC_CREDENTIALS_FILE environment variable (OS environment, or
// `SetEnv GPC_CREDENTIALS_FILE ...` in the Apache config).
$_credFile = getenv('GPC_CREDENTIALS_FILE') ?: 'C:/xampp/secure_credentials/gp_collective_credentials.php';
if (!defined('CREDENTIALS_FILE')) {
    define('CREDENTIALS_FILE', $_credFile);   // resolved path, for CLI scripts that re-read it
}

if (!file_exists($_credFile)) {
    error_log('[GP Collective CRITICAL] External credentials file missing: ' . $_credFile);
    http_response_code(500);
    die('System configuration error. Please contact the administrator. [ERR-CRED-MISSING]');
}

$_creds = require $_credFile;

if (!is_array($_creds)) {
    error_log('[GP Collective CRITICAL] Credentials file did not return an array.');
    http_response_code(500);
    die('System configuration error. [ERR-CRED-FORMAT]');
}

// Required non-empty keys (db_pass may be empty string for default XAMPP root)
$_requiredNonEmpty = [
    'db_host', 'db_name', 'db_user',
    'smtp_host', 'smtp_user', 'smtp_pass', 'smtp_from',
    'master_key', 'hmac_search_key',
];
foreach ($_requiredNonEmpty as $_k) {
    if (!isset($_creds[$_k]) || trim((string)$_creds[$_k]) === '') {
        error_log("[GP Collective CRITICAL] Missing or empty required credential: {$_k}");
        http_response_code(500);
        die("System configuration error. [ERR-CRED-{$_k}]");
    }
}
if (!array_key_exists('db_pass', $_creds)) {
    error_log('[GP Collective CRITICAL] Missing db_pass key in credentials file.');
    http_response_code(500);
    die('System configuration error. [ERR-CRED-DB-PASS]');
}

// Validate SMTP port (1–65535)
$_smtpPort = (int)($_creds['smtp_port'] ?? 0);
if ($_smtpPort < 1 || $_smtpPort > 65535) {
    error_log('[GP Collective CRITICAL] Invalid SMTP port: ' . ($_creds['smtp_port'] ?? 'unset'));
    http_response_code(500);
    die('System configuration error. [ERR-CRED-SMTP-PORT]');
}

// Validate SMTP from email
if (!filter_var($_creds['smtp_from'], FILTER_VALIDATE_EMAIL)) {
    error_log('[GP Collective CRITICAL] Invalid SMTP from email: ' . $_creds['smtp_from']);
    http_response_code(500);
    die('System configuration error. [ERR-CRED-SMTP-FROM]');
}

// Validate AES-256 master key: 64 hex chars -> exactly 32 bytes
if (!preg_match('/^[0-9a-fA-F]{64}$/', $_creds['master_key'])) {
    error_log('[GP Collective CRITICAL] master_key must be exactly 64 hexadecimal characters.');
    http_response_code(500);
    die('System configuration error. [ERR-CRED-AES-KEY-FORMAT]');
}
$_aesKey = hex2bin($_creds['master_key']);
if ($_aesKey === false || strlen($_aesKey) !== 32) {
    error_log('[GP Collective CRITICAL] master_key decodes to wrong byte length.');
    http_response_code(500);
    die('System configuration error. [ERR-CRED-AES-KEY-LEN]');
}

// Validate HMAC search key: 64 hex chars -> exactly 32 bytes
if (!preg_match('/^[0-9a-fA-F]{64}$/', $_creds['hmac_search_key'])) {
    error_log('[GP Collective CRITICAL] hmac_search_key must be exactly 64 hexadecimal characters.');
    http_response_code(500);
    die('System configuration error. [ERR-CRED-HMAC-KEY-FORMAT]');
}
$_hmacKey = hex2bin($_creds['hmac_search_key']);
if ($_hmacKey === false || strlen($_hmacKey) !== 32) {
    error_log('[GP Collective CRITICAL] hmac_search_key decodes to wrong byte length.');
    http_response_code(500);
    die('System configuration error. [ERR-CRED-HMAC-KEY-LEN]');
}

// Bind to constants
if (!defined('DB_HOST'))          define('DB_HOST',          (string)$_creds['db_host']);
if (!defined('DB_NAME'))          define('DB_NAME',          (string)$_creds['db_name']);
if (!defined('DB_USER'))          define('DB_USER',          (string)$_creds['db_user']);
if (!defined('DB_PASS'))          define('DB_PASS',          (string)$_creds['db_pass']);
if (!defined('SMTP_HOST'))        define('SMTP_HOST',        (string)$_creds['smtp_host']);
if (!defined('SMTP_PORT'))        define('SMTP_PORT',        $_smtpPort);
if (!defined('SMTP_USER'))        define('SMTP_USER',        (string)$_creds['smtp_user']);
if (!defined('SMTP_PASS'))        define('SMTP_PASS',        (string)$_creds['smtp_pass']);
if (!defined('SMTP_FROM_EMAIL'))  define('SMTP_FROM_EMAIL',  (string)$_creds['smtp_from']);
if (!defined('AES_MASTER_KEY'))   define('AES_MASTER_KEY',   $_aesKey);
if (!defined('HMAC_SEARCH_KEY'))  define('HMAC_SEARCH_KEY',  $_hmacKey);

// Cleanup transient loader variables from global scope
unset($_credFile, $_creds, $_k, $_requiredNonEmpty, $_smtpPort, $_aesKey, $_hmacKey);

// Public base URL of the deployed app (no trailing slash). Used by CLI
// scripts and email notifications to build absolute links; adjust when
// deploying to a different host or production domain.
if (!defined('APP_BASE_URL')) {
    define('APP_BASE_URL', 'http://localhost/GP_Collective');
}

// ── 1. Session & Cookie Security ─────────────────────────────────────────────
if (!defined('SECURITY_SESSION_NAME')) {
    define('SECURITY_SESSION_NAME', 'GPC_SESS_ID');
}

// ── 2. Data Privacy Act (DPA 2012) Policy ────────────────────────────────────
if (!defined('PRIVACY_POLICY_VERSION')) {
    define('PRIVACY_POLICY_VERSION', 'v1.0-2026');
}

// ── 3. OTP (One-Time Password) Constants ─────────────────────────────────────
if (!defined('OTP_LENGTH')) {
    define('OTP_LENGTH', 6);
}
if (!defined('OTP_TTL_MINUTES')) {
    define('OTP_TTL_MINUTES', 5); // course value (handbook: 5 minutes)
}
if (!defined('OTP_MAX_ATTEMPTS')) {
    define('OTP_MAX_ATTEMPTS', 3); // course value (handbook: 3 wrong tries)
}
if (!defined('OTP_RESEND_LIMIT')) {
    define('OTP_RESEND_LIMIT', 3); // handbook §6: "3 resends per 15 minutes"
}
if (!defined('PENDING_ACCOUNT_TTL_HOURS')) {
    // A registration never verified by OTP stops holding its school ID,
    // email and username after this long; a new registration may take them.
    define('PENDING_ACCOUNT_TTL_HOURS', 24);
}
if (!defined('OTP_RESEND_COOLDOWN_SECONDS')) {
    define('OTP_RESEND_COOLDOWN_SECONDS', 60);
}

// ── 4. Password Policy & Reset Limits ────────────────────────────────────────
if (!defined('PASSWORD_MIN_LENGTH')) {
    define('PASSWORD_MIN_LENGTH', 8); // course value (handbook: min 8)
}
// Adviser's fixed values (Dec 2026; replaces the per-student seed). The rest
// live next to the code that enforces them: username 6–20 and names ≤ 50 in
// services/validators.php, lockout ladder 3/6/9 → 15/30/60 s in
// services/lockout.php, OTP_TTL_MINUTES above, idle timeout in
// DEFAULT_SESSION_TIMEOUT_* below. See docs/SECURITY_VALUES.md.
if (!defined('FORGOT_LINK_AFTER_FAILURES')) {
    define('FORGOT_LINK_AFTER_FAILURES', 2); // "Forgot Password?" shows after this many failures
}
if (!defined('IP_BLOCK_THRESHOLD')) {
    define('IP_BLOCK_THRESHOLD', 10);        // failures from one IP in 10 min, any account
}
if (!defined('PASSWORD_MAX_LENGTH')) {
    define('PASSWORD_MAX_LENGTH', 64);
}

// ── 5. Fallback Installation Defaults for Dynamic Security Settings ───────────
// These act as hardcoded defaults if the security_settings table is unavailable.
// (The lockout ladder and IP block are fixed values, not settings; see above.)
if (!defined('DEFAULT_CAPTCHA_THRESHOLD_USERS')) {
    define('DEFAULT_CAPTCHA_THRESHOLD_USERS', '2');
}
if (!defined('DEFAULT_CAPTCHA_THRESHOLD_ADMINS')) {
    define('DEFAULT_CAPTCHA_THRESHOLD_ADMINS', '2');
}

if (!defined('DEFAULT_SESSION_TIMEOUT_USERS')) {
    define('DEFAULT_SESSION_TIMEOUT_USERS', '15'); // minutes (course value: idle 15)
}
if (!defined('DEFAULT_SESSION_TIMEOUT_ADMINS')) {
    define('DEFAULT_SESSION_TIMEOUT_ADMINS', '15'); // minutes
}
// Session time limit: signed out this many SECONDS after signing in, even
// while active (the idle timeout above only counts inactivity).
if (!defined('DEFAULT_SESSION_LIFETIME_USERS')) {
    define('DEFAULT_SESSION_LIFETIME_USERS', '2592000'); // 30 days
}
if (!defined('DEFAULT_SESSION_LIFETIME_ADMINS')) {
    define('DEFAULT_SESSION_LIFETIME_ADMINS', '14400'); // 4 hours
}
if (!defined('SESSION_LIFETIME_MIN_SECONDS')) {
    define('SESSION_LIFETIME_MIN_SECONDS', 10);         // shortest allowed (demos)
}
if (!defined('SESSION_LIFETIME_MAX_SECONDS')) {
    define('SESSION_LIFETIME_MAX_SECONDS', 2592000);    // 30 days
}
if (!defined('DEFAULT_SESSION_GENERATION')) {
    define('DEFAULT_SESSION_GENERATION', '1');
}

// ── 6. SMTP Mailer & Offline Local Fallback ────────────────────────────────
// SMTP credentials (SMTP_HOST, SMTP_PORT, SMTP_USER, SMTP_PASS, SMTP_FROM_EMAIL)
// are loaded from the external credentials file above. Only non-secret constants
// are defined here.
if (!defined('SMTP_ENCRYPTION')) {
    define('SMTP_ENCRYPTION', 'tls'); // 'tls' or 'ssl'
}
if (!defined('SMTP_FROM_NAME')) {
    define('SMTP_FROM_NAME', 'GP Collective — Caraga State University');
}
if (!defined('MAIL_OFFLINE_LOG_PATH')) {
    define('MAIL_OFFLINE_LOG_PATH', BASE_PATH . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'mail_logs' . DIRECTORY_SEPARATOR . 'outbox.log');
}

// ============================================================================
// DYNAMIC SECURITY SETTINGS HELPERS (PHP PDO)
// ============================================================================

/**
 * Retrieve a dynamic security setting from the database with in-memory caching.
 * Falls back to constant defaults if the database query fails or key is missing.
 *
 * @param PDO         $pdo        Active database connection
 * @param string      $key        Settings key (e.g. 'session_timeout_users')
 * @param string|null $default    Optional explicit default value
 * @param bool        $resetCache Whether to force-reload settings from DB
 * @return string
 */
function get_security_setting(PDO $pdo, string $key, ?string $default = null, bool $resetCache = false): string
{
    static $settings_cache = null;

    if ($resetCache || $settings_cache === null) {
        $settings_cache = [];
        try {
            $stmt = $pdo->query('SELECT settings_key, settings_value FROM security_settings');
            while ($row = $stmt->fetch()) {
                $settings_cache[$row['settings_key']] = (string) $row['settings_value'];
            }
        } catch (PDOException $e) {
            error_log('[GP Collective] Failed to read security_settings: ' . $e->getMessage());
        }
    }

    if (isset($settings_cache[$key])) {
        return $settings_cache[$key];
    }

    if ($default !== null) {
        return $default;
    }

    // Fall back to defined constants if available
    $const_name = 'DEFAULT_' . strtoupper($key);
    if (defined($const_name)) {
        return (string) constant($const_name);
    }

    return '';
}

/**
 * Update or insert a dynamic security setting in the database and refresh the cache.
 *
 * @param PDO      $pdo      Active database connection
 * @param string   $key      Settings key
 * @param string   $value    New value
 * @param int|null $admin_id Admin ID performing the update
 * @return bool
 */
function set_security_setting(PDO $pdo, string $key, string $value, ?int $admin_id = null): bool
{
    $sql = 'INSERT INTO security_settings (settings_key, settings_value, updated_by)
            VALUES (?, ?, ?)
            ON DUPLICATE KEY UPDATE settings_value = VALUES(settings_value), updated_by = VALUES(updated_by)';

    try {
        $stmt = $pdo->prepare($sql);
        $success = $stmt->execute([$key, $value, $admin_id]);
        get_security_setting($pdo, '', null, true);
        return $success;
    } catch (PDOException $e) {
        error_log('[GP Collective] Failed to execute security_setting update: ' . $e->getMessage());
        return false;
    }
}
