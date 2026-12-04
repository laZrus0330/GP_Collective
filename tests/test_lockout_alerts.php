<?php
/**
 * tests/test_lockout_alerts.php
 * CLI assertions for the handbook §8.3 lockout ladder + §5 IP block (handbook).
 */
declare(strict_types=1);
// CLI only: these tests write to the live database (handbook test harness).
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Access denied: run this test from the command line.');
}

require_once __DIR__ . '/../config/security_config.php';
require_once __DIR__ . '/../includes/core/security.php';
require_once __DIR__ . '/../includes/core/db.php';
require_once __DIR__ . '/../includes/services/lockout.php';
require_once __DIR__ . '/../includes/services/alerts.php';

function assert_eq(string $case, mixed $actual, mixed $expected, ?string &$firstFailure = null): void
{
    global $failures;
    $ok = ($actual === $expected);
    if (!$ok && $firstFailure === null) { $firstFailure = "{$case}: expected " . var_export($expected, true) . ", got " . var_export($actual, true); }
    if (!$ok) { $failures++; }
    printf("%s %-58s %s\n", $ok ? '✅' : '❌', $case, ($ok ? "= {$expected}" : "expected " . var_export($expected, true) . " got " . var_export($actual, true)));
}

$failures = 0;
$firstFailure = null;

assert_eq("lockout_tier(0) = 0", lockout_tier(0), 0, $firstFailure);
assert_eq("lockout_tier(1) = 0", lockout_tier(1), 0, $firstFailure);
assert_eq("lockout_tier(2) = 0", lockout_tier(2), 0, $firstFailure);
assert_eq("lockout_tier(3) = 1 (tier 1 @3)", lockout_tier(3), 1, $firstFailure);
assert_eq("lockout_tier(4) = 1", lockout_tier(4), 1, $firstFailure);
assert_eq("lockout_tier(5) = 1", lockout_tier(5), 1, $firstFailure);
assert_eq("lockout_tier(6) = 2 (tier 2 @6)", lockout_tier(6), 2, $firstFailure);
assert_eq("lockout_tier(8) = 2", lockout_tier(8), 2, $firstFailure);
assert_eq("lockout_tier(9) = 3 (tier 3 @9)", lockout_tier(9), 3, $firstFailure);
assert_eq("lockout_tier(12) = 3", lockout_tier(12), 3, $firstFailure);

assert_eq("lockout_tier_seconds(1) = 15s", lockout_tier_seconds(1), 15, $firstFailure);
assert_eq("lockout_tier_seconds(2) = 30s", lockout_tier_seconds(2), 30, $firstFailure);
assert_eq("lockout_tier_seconds(3) = 60s", lockout_tier_seconds(3), 60, $firstFailure);

// Live ladder check against login_attempts (uses a throwaway identifier)
$testId = 'GPC-LOCKOUT-TEST-' . bin2hex(random_bytes(5));
$uid = null;
try {
    for ($i = 1; $i <= 12; $i++) {
        record_login_attempt($pdo, 'user', $testId, $uid, false);
    }
    $n = consecutive_failures_for_identifier($pdo, 'user', $testId);
    assert_eq("consecutive_failures(testId) == 12", $n, 12, $firstFailure);
    $st = get_lockout_status($pdo, 'user', $testId);
    assert_eq("tier(12) = 3", $st['tier'], 3, $firstFailure);
    assert_eq("locked = true", $st['locked'], true, $firstFailure);
    assert_eq("retry_after > 0", ($st['retry_after'] > 0), true, $firstFailure);
    // Success resets the chain
    record_login_attempt($pdo, 'user', $testId, $uid, true);
    $n2 = consecutive_failures_for_identifier($pdo, 'user', $testId);
    assert_eq("consecutive_failures after success = 0", $n2, 0, $firstFailure);
} catch (PDOException $e) {
    assert_eq("DB access", false, true, $firstFailure);
} finally {
    // Cleanup test attempts (best-effort; ladder history not part of the log in this test DB)
    $pdo->prepare('DELETE FROM login_attempts WHERE actor_type = ? AND identifier_attempted = ?')->execute(['user', $testId]);
}

// Admin canonical identifier: username and email must share one failure ladder
$admSuffix = bin2hex(random_bytes(3));
$admUser   = 'lockouttest_' . $admSuffix;
$admEmail  = 'lockouttest.' . $admSuffix . '@carsu.edu.ph';
$admRowId  = null;
try {
    $pdo->prepare('INSERT INTO admins (admin_id, username, email, password, full_name, campus, role, is_active)
                   VALUES (?, ?, ?, ?, ?, ?, ?, 0)')
        ->execute(['LT-' . $admSuffix, $admUser, $admEmail, password_hash('Unused1!', PASSWORD_DEFAULT), 'Lockout Test', 'Main', 'moderator']);
    $admRowId = (int) $pdo->lastInsertId();

    $byUser  = canonical_account_identifier($pdo, 'admin', $admUser);
    $byEmail = canonical_account_identifier($pdo, 'admin', strtoupper($admEmail));
    assert_eq("admin canonical(username) = email", $byUser, $admEmail, $firstFailure);
    assert_eq("admin canonical(EMAIL) = email", $byEmail, $admEmail, $firstFailure);

    // Alternate username / email: failures must accumulate on one ladder
    for ($i = 1; $i <= 6; $i++) {
        $typed = ($i % 2) ? $admUser : $admEmail;
        record_login_attempt($pdo, 'admin', canonical_account_identifier($pdo, 'admin', $typed), $admRowId, false);
    }
    assert_eq("admin alternating failures = 6", consecutive_failures_for_identifier($pdo, 'admin', $admEmail), 6, $firstFailure);
    assert_eq("admin alternating tier = 2", get_lockout_status($pdo, 'admin', $admEmail)['tier'], 2, $firstFailure);
} catch (PDOException $e) {
    assert_eq("admin DB access", false, true, $firstFailure);
} finally {
    $pdo->prepare('DELETE FROM login_attempts WHERE actor_type = ? AND identifier_attempted = ?')->execute(['admin', $admEmail]);
    if ($admRowId) {
        $pdo->prepare('DELETE FROM admins WHERE id = ?')->execute([$admRowId]);
    }
}

echo "Done. failures = {$failures}" . ($firstFailure ? " — FIRST: {$firstFailure}" : '') . "\n";
exit($failures > 0 ? 1 : 0);
