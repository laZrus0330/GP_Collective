<?php
/**
 * admin/api/dashboard_stats.php
 * ─────────────────────────────────────────────────────────────────────────────
 * JSON endpoint behind the monitoring dashboard (handbook §13.2/§13.3):
 * - Requires an admin session (returns nothing otherwise).
 * - Read-only: only SELECTs; logs ADMIN_VIEWED_DASHBOARD on success and
 *   ADMIN_ACCESS_DENIED for non-admins.
 */
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../../includes/core/security.php';

// Only the admin role (super_admin) may call this endpoint (handbook §13.1)
if (($current_admin['role'] ?? '') !== 'super_admin') {
    log_event($pdo, 'ADMIN_ACCESS_DENIED', 'admin', (int)($_SESSION['admin_id'] ?? 0),
              $_SESSION['admin_username'] ?? null, ['page' => 'dashboard_stats', 'remote' => true]);
    exit('{"error":"Access denied"}');
}

$loggedView = false;

function dashboard_json(array $data): void
{
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
}

try {
    // (No $now variable: all queries use SQL CURRENT_TIMESTAMP.)

    // ── Today's summary cards (§13.2 #1) ────────────────────────────────
    $cards = [];
    $cards['logins_success_24h'] = (int) $pdo->query(
        "SELECT COUNT(*) FROM security_events WHERE event_type = 'login_success' AND created_at >= (CURRENT_TIMESTAMP - INTERVAL 24 HOUR)")->fetchColumn();
    $cards['logins_failed_24h'] = (int) $pdo->query(
        "SELECT COUNT(*) FROM security_events WHERE event_type IN ('login_failed','otp_failed') AND created_at >= (CURRENT_TIMESTAMP - INTERVAL 24 HOUR)")->fetchColumn();
    $cards['accounts_locked_now'] = (int) $pdo->query(
        "SELECT COUNT(*) FROM security_events WHERE event_type IN ('LOCKOUT_TIER_1','LOCKOUT_TIER_2','LOCKOUT_TIER_3') AND created_at >= (CURRENT_TIMESTAMP - INTERVAL 10 MINUTE)")->fetchColumn();
    $cards['ips_blocked_now'] = (int) $pdo->query(
        "SELECT COUNT(*) FROM ip_blocks WHERE expires_at > NOW()")->fetchColumn();
    $cards['otps_sent_24h'] = (int) $pdo->query(
        "SELECT COUNT(*) FROM security_events WHERE event_type = 'otp_issued' AND created_at >= (CURRENT_TIMESTAMP - INTERVAL 24 HOUR)")->fetchColumn();
    $cards['otps_failed_24h'] = (int) $pdo->query(
        "SELECT COUNT(*) FROM security_events WHERE event_type = 'otp_failed' AND created_at >= (CURRENT_TIMESTAMP - INTERVAL 24 HOUR)")->fetchColumn();
    $cards['alert_emails_sent_24h'] = (int) $pdo->query(
        "SELECT COUNT(*) FROM security_events WHERE event_type = 'ALERT_EMAIL_SENT' AND created_at >= (CURRENT_TIMESTAMP - INTERVAL 24 HOUR)")->fetchColumn();

    // ── Top 5 IPs in 24h + blocked state (§13.2 #3) ─────────────────────
    $topIps = [];
    $ipRows = $pdo->query(
        "SELECT ip_address, COUNT(*) AS fails FROM security_events
         WHERE created_at >= (CURRENT_TIMESTAMP - INTERVAL 24 HOUR)
         GROUP BY ip_address ORDER BY fails DESC, ip_address LIMIT 5")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($ipRows as $row) {
        $chk = $pdo->prepare('SELECT id, expires_at FROM ip_blocks WHERE ip_address = ? AND expires_at > NOW() LIMIT 1');
        $chk->execute([$row['ip_address']]);
        $topIps[] = ['ip' => $row['ip_address'], 'fails_24h' => (int)$row['fails'], 'blocked' => (bool)$chk->fetch()];
    }

    // ── Flags from monitor (§13.2 #4) ────────────────────────────────────
    $flags = [];
    try {
        $flags = $pdo->query("SELECT id, flag_type, target, severity, flagged_at, flag_date FROM security_flags ORDER BY flagged_at DESC LIMIT 50")->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log('[GP Collective] security_flags query: ' . $e->getMessage());
    }

    // ── Recent events: latest 50, escaped on display (§13.2 #5) ─────────
    $recent = $pdo->query(
        "SELECT event_type, actor_type, actor_id, email, ip_address, user_agent, details, created_at
         FROM security_events ORDER BY id DESC LIMIT 50")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($recent as $k => $row) {
        foreach (['email','ip_address','user_agent','details','created_at'] as $col) {
            $recent[$k][$col] = is_string($row[$col] ?? null) ? htmlspecialchars((string)$row[$col], ENT_QUOTES, 'UTF-8') : (string)($row[$col] ?? '');
        }
    }

    dashboard_json([
        'cards'            => $cards,
        'top_ips_24h'      => $topIps,
        'flags'            => $flags,
        'recent_events'    => $recent,
        'generated_at'     => date('Y-m-d H:i:s'),
    ]);
    $loggedView = true;

} catch (PDOException $e) {
    error_log('[GP Collective] dashboard_stats error: ' . $e->getMessage());
    exit('{"error":"Data unavailable"}');
} finally {
    // Log the view (§13.4) — the act of reading logs is itself logged.
    if ($loggedView) {
        try {
            log_event($pdo, 'ADMIN_VIEWED_DASHBOARD', 'admin', (int)($_SESSION['admin_id'] ?? 0),
                      $_SESSION['admin_username'] ?? null, ['remote' => true]);
        } catch (PDOException $e) {
            error_log('[GP Collective] ADMIN_VIEWED_DASHBOARD log: ' . $e->getMessage());
        }
    }
}
