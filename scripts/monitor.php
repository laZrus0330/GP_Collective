<?php
declare(strict_types=1);

/**
 * scripts/monitor.php — Background Security Maintenance & Anomaly Monitor
 * ─────────────────────────────────────────────────────────────────────────────
 * Scheduled CLI maintenance daemon for GP Collective using PHP PDO.
 * Run automatically via Windows Task Scheduler every 15 or 30 minutes:
 *   C:\xampp\php\php.exe C:\xampp\htdocs\GP_Collective\scripts\monitor.php
 */

// 1. Strict CLI-only Execution Guard
if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    echo "Access Denied: This maintenance script must be executed via the PHP Command Line Interface (CLI).\n";
    exit(1);
}

$startTime = microtime(true);
$runDate   = date('Y-m-d H:i:s');

echo "====================================================================\n";
echo " [GP Collective] Security Maintenance & Anomaly Monitor\n";
echo " Execution Time: {$runDate}\n";
echo "====================================================================\n\n";

require_once __DIR__ . '/../includes/core/db.php';
require_once __DIR__ . '/../includes/core/security.php';
require_once __DIR__ . '/../includes/services/mailer.php';
require_once __DIR__ . '/../config/security_config.php';

$results = [
    'purged_otps'           => 0,
    'purged_login_attempts' => 0,
    'purged_old_events'     => 0,
    'expired_registrations' => 0,
    'anomalies_detected'    => 0,
];

try {
    // ── Task 1: Purge Expired OTP Codes (> 24 hours expired) ─────────────────
    echo "[1/5] Purging expired OTP records (> 24 hours old)... ";
    $results['purged_otps'] = (int) $pdo->exec(
        "DELETE FROM otps 
         WHERE expires_at < (CURRENT_TIMESTAMP - INTERVAL 24 HOUR)"
    );
    echo "Done. ({$results['purged_otps']} records removed)\n";

    // ── Task 2: Prune Stale Login Attempts (> 7 days old) ───────────────────
    echo "[2/5] Pruning settled login attempts (> 7 days old)... ";
    $results['purged_login_attempts'] = (int) $pdo->exec(
        "DELETE FROM login_attempts 
         WHERE attempted_at < (CURRENT_TIMESTAMP - INTERVAL 7 DAY)"
    );
    echo "Done. ({$results['purged_login_attempts']} records removed)\n";

    // ── Task 3: Retain Security Events (append-only; no deletes) ────────────
    // Self-test requirement: nothing may edit or delete rows on the log table.
    echo "[3/5] Checking security event retention (append-only, no deletes)... ";
    $olderThan90d = (int) $pdo->query(
        "SELECT COUNT(*) FROM security_events 
         WHERE created_at < (CURRENT_TIMESTAMP - INTERVAL 90 DAY)"
    )->fetchColumn();
    $results['purged_old_events'] = 0; // intentionally 0: the activity log is retained, never pruned
    echo "Skipped. ({$olderThan90d} rows older than 90 days retained for audit)\n";

    // ── Task 4: Auto-expire Stale Pending Registrations (> 7 days unverified) ─
    echo "[4/5] Archiving unverified pending student registrations (> 7 days)... ";
    $results['expired_registrations'] = (int) $pdo->exec(
        "UPDATE users 
         SET status = 'inactive' 
         WHERE status = 'pending' 
           AND created_at < (CURRENT_TIMESTAMP - INTERVAL 7 DAY)"
    );
    echo "Done. ({$results['expired_registrations']} unverified accounts marked inactive)\n";

    // ── Task 5: Threat & Anomaly Detection (Past 1 Hour) ──────────────────────
    echo "[5/5] Scanning for attack spikes & brute-force anomalies (past 1 hour)... ";
    
    // Check 5a: Excessive Failed Logins in past hour (> 10 failures)
    $hourlyFailures = (int) $pdo->query(
        "SELECT COUNT(*) FROM security_events 
         WHERE event_type IN ('login_failed', 'otp_failed') 
           AND created_at >= (CURRENT_TIMESTAMP - INTERVAL 1 HOUR)"
    )->fetchColumn();

    // Check 5b: Rapid Lockouts in past hour (> 3 accounts locked)
    $hourlyLockouts = (int) $pdo->query(
        "SELECT COUNT(*) FROM security_events 
         WHERE event_type IN ('login_blocked_locked', 'admin_login_blocked_locked') 
           AND created_at >= (CURRENT_TIMESTAMP - INTERVAL 1 HOUR)"
    )->fetchColumn();

    if ($hourlyFailures >= 10 || $hourlyLockouts >= 3) {
        $results['anomalies_detected']++;
        $alertMsg = "ALERT: Attack spike detected! {$hourlyFailures} failed logins and {$hourlyLockouts} account lockouts occurred in the past hour.";
        echo "\n      >>> {$alertMsg} <<<\n";

        log_event($pdo, 'anomaly_attack_spike', 'system', null, null, [
            'hourly_failures' => $hourlyFailures,
            'hourly_lockouts' => $hourlyLockouts,
            'detected_at'     => $runDate,
        ], 'critical');

        // Dispatch alert notice to security email or outbox log
        $alertHtml = "<h2>Security Alert: High-Frequency Intrusion Spike</h2>"
                   . "<p>GP Collective intrusion sensors detected elevated failed authentications on " . htmlspecialchars($runDate) . ":</p>"
                   . "<ul>"
                   . "<li><strong>Failed Attempts (Past Hour):</strong> {$hourlyFailures}</li>"
                   . "<li><strong>Account Lockouts (Past Hour):</strong> {$hourlyLockouts}</li>"
                   . "</ul>"
                   . "<p>Please inspect the <a href='" . APP_BASE_URL . "/admin/monitoring.php'>Intrusion Monitoring Dashboard</a>.</p>";
        
        $adminNotifyEmail = defined('SECURITY_ALERT_EMAIL') ? SECURITY_ALERT_EMAIL : 'security@carsu.edu.ph';
        send_email($adminNotifyEmail, 'GP Collective Security Team', 'Intrusion Alert: High-Frequency Auth Spike Detected', $alertHtml);
    } else {
        echo "Clean. ({$hourlyFailures} failed logins, {$hourlyLockouts} lockouts in past hour)\n";
    }

    // Log the maintenance run
    log_event($pdo, 'maintenance_completed', 'system', null, null, $results);

} catch (Exception $e) {
    echo "\n[ERROR] Database error during maintenance: " . $e->getMessage() . "\n";
}

$elapsed = round(microtime(true) - $startTime, 3);
echo "\n====================================================================\n";
echo " Maintenance Summary:\n";
echo "   - Expired OTPs Purged:           {$results['purged_otps']}\n";
echo "   - Stale Login Attempts Pruned:   {$results['purged_login_attempts']}\n";
echo "   - Old Security Events Cleaned:   {$results['purged_old_events']}\n";
echo "   - Expired Registrations Handled: {$results['expired_registrations']}\n";
echo "   - Anomalies/Alerts Logged:       {$results['anomalies_detected']}\n";
echo " Execution Duration: {$elapsed} seconds\n";
echo "====================================================================\n";
exit(0);
