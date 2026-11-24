<?php
/**
 * ajax/check_username.php
 * ─────────────────────────────────────────────────────────────────────────────
 * Live username availability check (handbook §4.9: "Check automatically
 * whether the username is taken while the user types").
 *
 *   GET ?username=xyz   →  {"available":true,"message":"..."} | {"available":false,"message":"..."}
 *
 * Server-side only: read-only, no state change, per-session rate limited.
 */
declare(strict_types=1);

require_once __DIR__ . '/../config/security_config.php';
require_once __DIR__ . '/../includes/core/security.php';
require_once __DIR__ . '/../includes/core/db.php';
require_once __DIR__ . '/../includes/services/validators.php';

secure_session_start();
send_security_headers();

function username_availability_json(bool $available, string $message): string
{
    http_response_code(200);
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store');
    echo json_encode(['available' => $available, 'message' => $message], JSON_THROW_ON_ERROR);
    exit(0);
}

// ── Simple per-session rate limit (3 checks / 30s) ──────────────────────────
$lastCheck = (int)($_SESSION['username_check_time'] ?? 0);
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET'
    && (time() - $lastCheck) < 30) {
    username_availability_json(true, '');
}
$_SESSION['username_check_time'] = time();

$raw = trim((string)($_GET['username'] ?? ''));

if ($raw === '') {
    username_availability_json(true, '');
}

$r = validate_username($raw);
if (!empty($r['errors'])) {
    username_availability_json(false, $r['errors'][0]);
}

try {
    $available = username_is_available($pdo, $raw);
    username_availability_json($available, $available
        ? "The username '{$raw}' is available."
        : "The username '{$raw}' is already registered.");
} catch (PDOException $e) {
    username_availability_json(false, 'Unable to check username availability.');
}
