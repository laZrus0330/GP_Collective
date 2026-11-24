<?php
declare(strict_types=1);

/**
 * admin/export_monitoring.php — Security Audit Trail CSV Exporter
 * ─────────────────────────────────────────────────────────────────────────────
 * Streams an audit export of security_events in CSV format according to the
 * currently applied filter criteria.
 */

require_once __DIR__ . '/includes/auth_guard.php';

// ── Read Query Filters ───────────────────────────────────────────────────────
$severity_filter = trim($_GET['severity'] ?? 'all');
$event_filter    = trim($_GET['event_type'] ?? 'all');
$search_query    = trim($_GET['search'] ?? '');

$where_parts = ['1=1'];
$bind_values = [];

if ($severity_filter !== 'all' && in_array($severity_filter, ['info', 'warning', 'critical'], true)) {
    $where_parts[] = 'severity = ?';
    $bind_values[] = $severity_filter;
}

if ($event_filter !== 'all') {
    $where_parts[] = 'event_type = ?';
    $bind_values[] = $event_filter;
}

if (!empty($search_query)) {
    $where_parts[] = '(identifier LIKE ? OR ip_address LIKE ? OR event_type LIKE ?)';
    $q = '%' . $search_query . '%';
    $bind_values = array_merge($bind_values, [$q, $q, $q]);
}

$where_sql = implode(' AND ', $where_parts);

// ── Prepare HTTP Headers for Streaming CSV ───────────────────────────────────
$filename = 'gp_collective_security_events_' . date('Y-m-d_His') . '.csv';

if (!headers_sent()) {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');
    header('Expires: 0');
}

// Open output stream
$out = fopen('php://output', 'w');

// UTF-8 BOM for Microsoft Excel compatibility
fwrite($out, "\xEF\xBB\xBF");

// Header row
fputcsv($out, [
    'Event ID',
    'Timestamp',
    'Severity',
    'Event Type',
    'Actor Type',
    'Actor ID',
    'Identifier',
    'IP Address',
    'User Agent',
    'Metadata JSON'
]);

try {
    $stmt = $pdo->prepare(
        "SELECT id, created_at, severity, event_type, actor_type, actor_id, identifier, ip_address, user_agent, metadata
         FROM security_events
         WHERE {$where_sql}
         ORDER BY created_at DESC"
    );
    $stmt->execute($bind_values);

    while ($row = $stmt->fetch()) {
        fputcsv($out, [
            $row['id'],
            $row['created_at'],
            strtoupper($row['severity']),
            $row['event_type'],
            $row['actor_type'],
            $row['actor_id'] ?? '',
            $row['identifier'] ?? '',
            $row['ip_address'] ?? '',
            $row['user_agent'] ?? '',
            $row['metadata'] ?? '',
        ]);
    }
} catch (PDOException $e) {
    error_log('[GP Collective] CSV Export query error: ' . $e->getMessage());
}

fclose($out);
exit();
