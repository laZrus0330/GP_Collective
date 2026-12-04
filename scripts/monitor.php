<?php
/**
 * scripts/monitor.php — GP Collective Anomaly Monitor (handbook §14)
 * ─────────────────────────────────────────────────────────────────────────────
 * CLI-only scan of security_events (last 24 hours) that detects the four
 * handbook patterns, dedupes findings into security_flags, and prints a
 * console report. NOT reachable from the browser (CLI guard + scripts/.htaccess).
 *
 * Patterns (handbook §14.1):
 *   1. IP over threshold      — one IP with failures >= seeded threshold (any usernames)
 *   2. Account targeted       — one username with failures from >= 3 different IPs
 *   3. OTP guessing           — >= 5 OTP_FAILED for one account within 10 minutes
 *   4. Off-hours log-in       — LOGIN_SUCCESS between 00:00–05:00 PHT
 *
 * Writes to security_flags with no duplicate for the same pattern+target on the
 * same day. Permanently read-only: the activity log is NEVER deleted (P0-8, S11).
 *
 * Run:  php scripts/monitor.php
 */
declare(strict_types=1);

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
require_once __DIR__ . '/../config/security_config.php';

$results = [
    'scanned'        => 0,
    'flags_written'  => 0,
    'flags_existing' => 0,
];

try {
    // ── Task 1: Read last 24 hours of the activity log ──────────────────────
    echo "[1/5] Scanning security events (last 24 hours)...\n";
    $results['scanned'] = (int) $pdo->query(
        "SELECT COUNT(*) FROM security_events WHERE created_at >= (CURRENT_TIMESTAMP - INTERVAL 24 HOUR)"
    )->fetchColumn();

    $where24h = "created_at >= (CURRENT_TIMESTAMP - INTERVAL 24 HOUR)";

    // ── Task 2: The four patterns ───────────────────────────────────────────
    $flags = [];

    // Pattern 1 — IP over threshold: failed log-ins/OTPs from one IP, across any
    // accounts, at or above the IP block threshold (adviser value: 10).
    $ipThreshold = IP_BLOCK_THRESHOLD;
    $sql1 = "SELECT ip_address AS target
             FROM security_events
             WHERE {$where24h} AND ip_address IS NOT NULL AND ip_address != ''
               AND event_type IN ('login_failed','admin_login_failed','otp_failed','admin_otp_failed')
             GROUP BY ip_address HAVING COUNT(*) >= ?";
    $stmt1 = $pdo->prepare($sql1);
    $stmt1->execute([$ipThreshold]);
    foreach ($stmt1->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $flags[] = ['pattern' => 'IP over threshold', 'target' => (string) $row['target'], 'severity' => 'HIGH'];
    }

    // Pattern 2 — Account targeted (failures from 3+ different IPs)
    $sql2 = "SELECT email AS target
             FROM security_events WHERE {$where24h} AND email IS NOT NULL AND email != ''
             GROUP BY email HAVING COUNT(DISTINCT ip_address) >= 3";
    foreach ($pdo->query($sql2) as $row) {
        $flags[] = ['pattern' => 'Account targeted', 'target' => (string) $row['target'], 'severity' => 'MED'];
    }

    // Pattern 3 — OTP guessing (5+ OTP_FAILED per account within 10 minutes)
    $sql3 = "SELECT email AS target
             FROM security_events
             WHERE event_type = 'otp_failed' AND created_at >= (CURRENT_TIMESTAMP - INTERVAL 10 MINUTE)
               AND email IS NOT NULL AND email != ''
             GROUP BY email HAVING COUNT(*) >= 5";
    foreach ($pdo->query($sql3) as $row) {
        $flags[] = ['pattern' => 'OTP guessing', 'target' => (string) $row['target'], 'severity' => 'MED'];
    }

    // Pattern 4 — Off-hours successful logins (00:00–05:00 PHT)
    $sql4 = "SELECT DISTINCT email AS target
             FROM security_events
             WHERE event_type IN ('login_success','otp_verified')
               AND TIME(created_at) BETWEEN '00:00:00' AND '05:00:00'
               AND email IS NOT NULL AND email != ''";
    foreach ($pdo->query($sql4) as $row) {
        $flags[] = ['pattern' => 'Off-hours log-in', 'target' => (string) $row['target'], 'severity' => 'LOW'];
    }

    echo "       found " . count($flags) . " pattern(s)\n";

    // ── Task 3: Write flags (deduped per pattern+target+day) ─────────────────
    echo "[3/5] Writing security_flags (no duplicate per pattern+target+day)...\n";
    $written = 0;
    $existing = 0;
    foreach (array_unique(array_map(fn($f) => $f['pattern'] . '|' . $f['target'], $flags)) as $key) {
        [$pattern, $target] = explode('|', $key, 2);
        $sev = array_values(array_filter($flags, fn($f) => $f['pattern'] === $pattern && $f['target'] === $target))[0]['severity'] ?? 'LOW';
        // Handelbook §14: no duplicate for the same pattern and target on the same day
        $chk = $pdo->prepare('SELECT id FROM security_flags WHERE flag_type = ? AND target = ? AND flag_date = DATE(NOW())');
        $chk->execute([$pattern, $target]);
        if ($chk->fetch()) { $existing++; continue; }
        $ins = $pdo->prepare('INSERT INTO security_flags (flag_type, target, severity, flagged_at, flag_date) VALUES (?, ?, ?, NOW(), DATE(NOW()))');
        $ins->execute([$pattern, $target, $sev]);
        $written++;
    }
    $results['flags_written'] = $written;
    $results['flags_existing'] = $existing;
    echo "       wrote {$written}, already flagged today: {$existing}\n";

    // ── Task 4: Anomaly spike alert (recent failures/lockouts) ──────────────
    echo "[4/5] Scanning for attack spikes & brute-force anomalies (past 1 hour)... ";
    $hourlyFailures = (int) $pdo->query(
        "SELECT COUNT(*) FROM security_events WHERE event_type IN ('login_failed','otp_failed') AND created_at >= (CURRENT_TIMESTAMP - INTERVAL 1 HOUR)"
    )->fetchColumn();
    $hourlyLockouts = (int) $pdo->query(
        "SELECT COUNT(*) FROM security_events WHERE event_type IN ('login_blocked_locked','admin_login_blocked_locked') AND created_at >= (CURRENT_TIMESTAMP - INTERVAL 1 HOUR)"
    )->fetchColumn();
    if ($hourlyFailures >= 10 || $hourlyLockouts >= 3) {
        $alertMsg = "ALERT: Attack spike detected! {$hourlyFailures} failed logins and {$hourlyLockouts} account lockouts occurred in the past hour.";
        echo "\n      >>> {$alertMsg} <<<\n";
    } else {
        echo "Clean. ({$hourlyFailures} failed logins, {$hourlyLockouts} lockouts in past hour)\n";
    }

    // ── Task 5: Log the run ──────────────────────────────────────────────────
    log_event($pdo, 'maintenance_completed', 'system', null, null, $results);

} catch (PDOException $e) {
    echo "\n[ERROR] Database error during maintenance: " . $e->getMessage() . "\n";
}

// ── Maintenance Summary (always printed) ───────────────────────────────────
echo "\n====================================================================\n";
echo " IT 107 Monitoring Report  -  " . date('Y-m-d H:i A') . " PHT\n";
echo " Scanned: {$results['scanned']} events (last 24 hours)\n";
foreach ($flags ?? [] as $flag) {
    printf("[%-4s] %-22s %-30s\n", $flag['severity'], $flag['pattern'], e($flag['target'] ?? ''));
}
if (empty($flags)) { echo " No patterns detected.\n"; }
echo " New flags written: {$results['flags_written']}    Already flagged today: {$results['flags_existing']}\n";
echo " Execution Duration: " . round(microtime(true) - $startTime, 3) . " seconds\n";
echo "====================================================================\n";
exit(0);
