<?php
/**
 * tests/test_password_history.php
 * CLI assertions for the handbook §11 password history (limit 3 + reuse refusal).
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
require_once __DIR__ . '/../includes/services/password_history.php';

$failures = 0;
function ok(string $case, bool $actual): void
{
    global $failures;
    printf("%s %s\n", ($actual ? '✅' : '❌'), $case);
    if (!$actual) { $failures++; }
}
function eq(string $case, int $actual, int $expected): void
{
    global $failures;
    $ok = ($actual === $expected);
    printf("%s %s — expected=%d actual=%d\n", ($ok ? '✅' : '❌'), $case, $expected, $actual);
    if (!$ok) { $failures++; }
}

$testUser = null;
try {
    $id = 'TH-' . bin2hex(random_bytes(2));
    $stmt = $pdo->prepare('INSERT INTO users (id_number, student_id, full_name, email, password, campus, role, status, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)');
    $stmt->execute([$id, $id, 'Test Hist', strtolower($id) . '@carsu.edu.ph', password_hash('Initial1!', PASSWORD_DEFAULT), 'Main', 'student', 'active']);
    $testUser = (int) $pdo->lastInsertId();
} catch (PDOException $e) {
    ok("setup user insert", false);
}

if ($testUser) {
    ok("record history works", $testUser > 0);
    record_password_history($pdo, $testUser, 'Password1!');
    ok("reuse of recorded password refused", is_password_in_history($pdo, $testUser, 'Password1!'));
    ok("different password not flagged", !is_password_in_history($pdo, $testUser, 'Different2!'));

    for ($i = 0; $i < 4; $i++) { record_password_history($pdo, $testUser, "PwHist{$i}!"); }
    eq("history capped at 3", (int) $pdo->query('SELECT COUNT(*) FROM password_history WHERE user_id = ' . $testUser)->fetchColumn(), 3);
    ok("stored entries are bcrypt hashes", $pdo->query('SELECT COUNT(*) FROM password_history WHERE user_id = ' . $testUser . " AND password_hash NOT LIKE '\$2%'")->fetchColumn() === 0);
}

// Clean up: the test writes to the live DB, so remove its user and history rows.
if ($testUser) {
    $pdo->prepare('DELETE FROM password_history WHERE user_id = ?')->execute([$testUser]);
    $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$testUser]);
    ok("test user cleaned up", (int) $pdo->query('SELECT COUNT(*) FROM users WHERE id = ' . $testUser)->fetchColumn() === 0);
}

echo ($failures ? "FAILED: {$failures}\n" : "OK: all pass\n");
exit($failures ? 1 : 0);
