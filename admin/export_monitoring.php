<?php
declare(strict_types=1);

/**
 * admin/export_monitoring.php — Security Audit Trail CSV Exporter
 * ─────────────────────────────────────────────────────────────────────────────
 * Streams security_events as CSV, using the same filters as monitoring.php
 * (security_event_filters() in includes/functions.php).
 */

require_once __DIR__ . '/includes/auth_guard.php';
require_once __DIR__ . '/includes/security_dashboard.php';

// Same gate as monitoring.php (handbook §13.1)
require_role('super_admin');

// ── Same filters as monitoring.php, or login_activity.php with scope=login ──
$loginScope = ($_GET['scope'] ?? '') === 'login';
$backPage   = $loginScope ? 'login_activity.php' : 'monitoring.php';
$filters    = security_event_filters($_GET, $loginScope);

// Run the query before sending any headers, so a database error can go back
// to the page with a message instead of downloading an empty file.
try {
    $stmt = $pdo->prepare(
        "SELECT id, created_at, severity, event_type, actor_type, actor_id, email,
                ip_address, request_uri, user_agent, details
         FROM security_events
         WHERE {$filters['where_sql']}
         ORDER BY created_at DESC"
    );
    $stmt->execute($filters['values']);
} catch (PDOException $e) {
    error_log('[GP Collective] CSV export query error: ' . $e->getMessage());
    flash_set('error', "We couldn't export the security events. Please try again.");
    $back = $_GET;
    unset($back['page'], $back['scope']);
    header('Location: ' . $backPage . ($back ? '?' . http_build_query($back) : ''));
    exit();
}

// ── Stream the CSV ───────────────────────────────────────────────────────────
$filename = 'gp_collective_' . ($loginScope ? 'login_activity_' : 'security_events_') . date('Y-m-d_His') . '.csv';

header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Cache-Control: no-store');

$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel reads the file as UTF-8

fputcsv($out, [
    'Event ID',
    'Timestamp',
    'Severity',
    'Event Type',
    'Actor Type',
    'Actor ID',
    'Email / Username',
    'IP Address',
    'Request URI',
    'User Agent',
    'Details (JSON)',
]);

while ($row = $stmt->fetch()) {
    fputcsv($out, array_map('csv_safe', [
        $row['id'],
        $row['created_at'],
        strtoupper((string) $row['severity']),
        $row['event_type'],
        $row['actor_type'],
        $row['actor_id'],
        $row['email'],
        $row['ip_address'],
        $row['request_uri'],
        $row['user_agent'],
        $row['details'],
    ]));
}

fclose($out);
exit();
