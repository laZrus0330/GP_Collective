<?php
declare(strict_types=1);

/**
 * admin/api/dashboard_stats.php — JSON for the 60-second dashboard refresh
 * ─────────────────────────────────────────────────────────────────────────────
 * Handbook §13.2 #5 / §13.4:
 * - Admin session required: the guard answers 401 with no data otherwise,
 *   and a non-super-admin is refused and logged (ADMIN_ACCESS_DENIED).
 * - Read-only: only SELECTs, through includes/security_dashboard.php (the
 *   same queries as the monitoring page, so the numbers match).
 * - Values are sent as plain text; assets/js/dashboard.js escapes every one
 *   before it goes into the page.
 * - Reading the logs is logged (ADMIN_VIEWED_DASHBOARD), at most once every
 *   10 minutes per session, so the refresh does not flood the log.
 */

require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../includes/security_dashboard.php';

// Only the admin role (super_admin) may call this endpoint (handbook §13.1)
if (($current_admin['role'] ?? '') !== 'super_admin') {
    deny_admin_access($pdo, 'admin', (int) ($_SESSION['admin_id'] ?? 0), $_SESSION['admin_username'] ?? null, ['page' => 'dashboard_stats']);
}

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');

try {
    $data = [
        'cards'         => security_cards($pdo),
        'top_ips'       => security_top_ips($pdo, 5),
        'flags'         => array_map(static fn(array $f): array => [
            'pattern'  => ucfirst(str_replace('_', ' ', (string) $f['flag_type'])),
            'target'   => (string) ($f['target'] ?? ''),
            'severity' => (string) ($f['severity'] ?? ''),
            'found'    => (string) $f['found'],
        ], security_flags_list($pdo, 50)),
        'recent_events' => security_recent_events($pdo, 50),
        'updated'       => date('g:i:s A'),
    ];
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR);
} catch (Throwable $e) {
    error_log('[GP Collective] dashboard_stats error: ' . $e->getMessage());
    http_response_code(500);
    echo '{"error":"Data unavailable"}';
    exit();
}

$lastLogged = (int) ($_SESSION['dashboard_view_logged_at'] ?? 0);
if (time() - $lastLogged >= 600) {
    $_SESSION['dashboard_view_logged_at'] = time();
    log_event($pdo, 'ADMIN_VIEWED_DASHBOARD', 'admin', (int) ($_SESSION['admin_id'] ?? 0),
              $_SESSION['admin_username'] ?? null, ['page' => 'monitoring', 'auto_refresh' => true]);
}
