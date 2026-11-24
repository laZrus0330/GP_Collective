<?php
/**
 * tests/test_lockout_alerts.php
 * CLI assertions for the handbook §8.3 lockout ladder + §5 IP block (handbook).
 */
declare(strict_types=1);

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

echo "Done. failures = {$failures}" . ($firstFailure ? " — FIRST: {$firstFailure}" : '') . "\n";
exit($failures > 0 ? 1 : 0);
