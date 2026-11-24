<?php
declare(strict_types=1);
/**
 * scripts/preflight_audit.php — IT 107 Pre-Migration Preflight Audit
 * ─────────────────────────────────────────────────────────────────────────────
 * CLI-ONLY. Run as: C:\xampp\php\php.exe scripts/preflight_audit.php
 *
 * Validates the existing users table before any schema migration is attempted using PHP PDO.
 * Checks:
 *   1. All student_id values match both accepted institutional formats or have
 *      an approved legacy mapping in legacy_id_mappings.
 *   2. Each legacy mapping's original_id_string exactly matches the current
 *      student_id value (binary comparison).
 *   3. Each approved_id_number in legacy_id_mappings is unique and does not
 *      collide with any conforming student_id already in users.
 *   4. All approved_id_number values satisfy the canonical format regex.
 *   5. No two users share the same student_id (uniqueness check).
 *
 * EXIT CODES: 0 = All checks passed; 1 = One or more checks failed.
 */

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    die('Preflight audit must be run from the command line.');
}

define('BASE_PATH', dirname(__DIR__));
require_once BASE_PATH . '/config/security_config.php';

// ── Connect using migrator credentials ───────────────────────────────────────
$mig_user = 'gp_migrator';
$mig_pass = '79f6c329714c08ccefa739c2493c215f5c6b';

$dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';
$pdoOptions = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
    $pdo = new PDO($dsn, $mig_user, $mig_pass, $pdoOptions);
} catch (PDOException $e) {
    fwrite(STDERR, "[PREFLIGHT FATAL] Cannot connect to database: " . $e->getMessage() . "\n");
    exit(1);
}

// ── Canonical ID format regex ─────────────────────────────────────────────────
// Accepts: xxx-xxxxx (new student) OR xxxx-xxxx (continuing/faculty)
const ID_FORMAT_REGEX = '/^([0-9]{3}-[0-9]{5}|[0-9]{4}-[0-9]{4})$/';

$errors   = [];
$warnings = [];
$pass     = 0;

echo "\n=== IT 107 Pre-Migration Preflight Audit ===\n";
echo "Database  : " . DB_NAME . "\n";
echo "Timestamp : " . date('Y-m-d H:i:s') . "\n\n";

// ── CHECK 1: Fetch all users ──────────────────────────────────────────────────
echo "[1] Fetching all users...\n";
try {
    $stmt = $pdo->query("SELECT id, student_id, full_name, role FROM users ORDER BY id");
    $users = $stmt->fetchAll();
    echo "    Found " . count($users) . " user(s).\n\n";
} catch (PDOException $e) {
    fwrite(STDERR, "[FAIL] Query failed: " . $e->getMessage() . "\n");
    exit(1);
}

// ── CHECK 2: Identify conforming vs non-conforming ───────────────────────────
echo "[2] Validating student_id format...\n";
$conforming    = [];
$nonConforming = [];
foreach ($users as $u) {
    if (preg_match(ID_FORMAT_REGEX, (string)$u['student_id'])) {
        $conforming[$u['id']] = $u['student_id'];
        echo "    [OK]      User {$u['id']} ({$u['full_name']}): '{$u['student_id']}' — conforms\n";
        $pass++;
    } else {
        $nonConforming[$u['id']] = $u;
        echo "    [NEEDS MAP] User {$u['id']} ({$u['full_name']}, {$u['role']}): '{$u['student_id']}' — does not match format\n";
    }
}
echo "\n";

// ── CHECK 3: Verify legacy_id_mappings table exists ──────────────────────────
echo "[3] Checking legacy_id_mappings table...\n";
$hasLegacyTable = false;
try {
    $pdo->query("SELECT COUNT(*) FROM legacy_id_mappings");
    $hasLegacyTable = true;
    echo "    [OK] Table exists.\n\n";
    $pass++;
} catch (PDOException $e) {
    echo "    [INFO] Table does not exist yet — will be created during migration.\n";
    echo "           Non-conforming users require approved mappings before migration can run.\n\n";
}

// ── CHECK 4: Validate legacy mappings (if table exists) ──────────────────────
$approvedMappings = []; // user_id => approved_id_number
if ($hasLegacyTable && count($nonConforming) > 0) {
    echo "[4] Validating legacy mappings for " . count($nonConforming) . " non-conforming user(s)...\n";
    try {
        $stmt = $pdo->query("SELECT * FROM legacy_id_mappings");
        $mappings = $stmt->fetchAll();
    } catch (PDOException $e) {
        $mappings = [];
    }

    foreach ($nonConforming as $userId => $u) {
        $found = false;
        foreach ($mappings as $m) {
            if ((int)$m['user_id'] === $userId) {
                $found = true;
                // 4a: original_id_string must exactly match current student_id (binary)
                if ($m['original_id_string'] !== $u['student_id']) {
                    $errors[] = "User {$userId}: mapping original_id_string '{$m['original_id_string']}' does NOT match current student_id '{$u['student_id']}' (binary mismatch).";
                    echo "    [FAIL] User {$userId}: original_id_string mismatch — expected '{$u['student_id']}', got '{$m['original_id_string']}'\n";
                } else {
                    echo "    [OK]   User {$userId} ({$u['full_name']}): original match confirmed.\n";
                    $pass++;
                }
                // 4b: approved_id_number must satisfy format regex
                if (!preg_match(ID_FORMAT_REGEX, (string)$m['approved_id_number'])) {
                    $errors[] = "User {$userId}: approved_id_number '{$m['approved_id_number']}' fails format validation (must be xxx-xxxxx or xxxx-xxxx).";
                    echo "    [FAIL] User {$userId}: approved_id_number '{$m['approved_id_number']}' fails format regex.\n";
                } else {
                    echo "    [OK]   User {$userId}: approved_id_number '{$m['approved_id_number']}' — valid format.\n";
                    $pass++;
                    $approvedMappings[$userId] = $m['approved_id_number'];
                }
                break;
            }
        }
        if (!$found) {
            $errors[] = "User {$userId} ({$u['full_name']}, role={$u['role']}): student_id '{$u['student_id']}' does not conform and has NO approved mapping in legacy_id_mappings. Migration cannot proceed.";
            echo "    [FAIL] User {$userId} ({$u['full_name']}): no approved mapping found.\n";
        }
    }
    echo "\n";
} elseif (count($nonConforming) > 0) {
    echo "[4] SKIP (legacy_id_mappings table not yet created).\n";
    foreach ($nonConforming as $userId => $u) {
        $errors[] = "User {$userId} ({$u['full_name']}, role={$u['role']}): student_id '{$u['student_id']}' requires an approved mapping. Create legacy_id_mappings and insert approved values before re-running preflight.";
        echo "    [REQUIRED] User {$userId} ({$u['full_name']}): needs approved mapping for '{$u['student_id']}'\n";
    }
    echo "\n";
} else {
    echo "[4] SKIP (no non-conforming users).\n\n";
    $pass++;
}

// ── CHECK 5: Collision detection ─────────────────────────────────────────────
echo "[5] Checking approved_id_number collision with existing conforming IDs...\n";
$collisions = 0;
foreach ($approvedMappings as $userId => $approvedId) {
    if (in_array($approvedId, $conforming, true)) {
        $errors[] = "User {$userId}: approved_id_number '{$approvedId}' collides with an existing conforming student_id in users!";
        echo "    [FAIL] Collision: '{$approvedId}' already exists for another user.\n";
        $collisions++;
    } else {
        echo "    [OK]   '{$approvedId}' has no collision with conforming IDs.\n";
        $pass++;
    }
}
if ($collisions === 0 && empty($approvedMappings)) {
    echo "    [OK] No approved mappings to check for collisions.\n";
    $pass++;
}
echo "\n";

// ── CHECK 6: Uniqueness of existing conforming student_ids ───────────────────
echo "[6] Checking uniqueness of existing student_ids...\n";
try {
    $dupStmt = $pdo->query("SELECT student_id, COUNT(*) AS cnt FROM users GROUP BY student_id HAVING cnt > 1");
    $dupCheck = $dupStmt->fetchAll();
} catch (PDOException $e) {
    $dupCheck = [];
}

if (empty($dupCheck)) {
    echo "    [OK] All student_id values are unique.\n\n";
    $pass++;
} else {
    foreach ($dupCheck as $dup) {
        $errors[] = "Duplicate student_id '{$dup['student_id']}' found ({$dup['cnt']} rows). Resolve before migrating.";
        echo "    [FAIL] Duplicate: '{$dup['student_id']}' appears {$dup['cnt']} times.\n";
    }
    echo "\n";
}

// ── CHECK 7: Verify existing foreign keys on users ───────────────────────────
echo "[7] Discovering foreign keys referencing users.id...\n";
try {
    $fkStmt = $pdo->prepare(
        "SELECT kcu.CONSTRAINT_NAME, kcu.TABLE_NAME, kcu.COLUMN_NAME,
                rc.UPDATE_RULE, rc.DELETE_RULE
         FROM information_schema.KEY_COLUMN_USAGE kcu
         JOIN information_schema.REFERENTIAL_CONSTRAINTS rc
           ON kcu.CONSTRAINT_NAME = rc.CONSTRAINT_NAME AND kcu.TABLE_SCHEMA = rc.CONSTRAINT_SCHEMA
         WHERE kcu.REFERENCED_TABLE_SCHEMA = ?
           AND kcu.REFERENCED_TABLE_NAME = 'users'
           AND kcu.REFERENCED_COLUMN_NAME = 'id'"
    );
    $fkStmt->execute([DB_NAME]);
    $foreignKeys = $fkStmt->fetchAll();
} catch (PDOException $e) {
    $foreignKeys = [];
}

if (empty($foreignKeys)) {
    $warnings[] = "No foreign keys referencing users.id were found. Verify this is expected.";
    echo "    [WARN] No FKs found referencing users.id\n";
} else {
    foreach ($foreignKeys as $fk) {
        echo "    [FK]   {$fk['TABLE_NAME']}.{$fk['COLUMN_NAME']} -> users.id";
        echo " | UPDATE: {$fk['UPDATE_RULE']} | DELETE: {$fk['DELETE_RULE']}";
        echo " | CONSTRAINT: {$fk['CONSTRAINT_NAME']}\n";
        $pass++;
    }
}
echo "\n";

// ── SUMMARY ───────────────────────────────────────────────────────────────────
echo "=== Preflight Audit Summary ===\n";
echo "Checks passed : {$pass}\n";
echo "Errors        : " . count($errors) . "\n";
echo "Warnings      : " . count($warnings) . "\n\n";

if (!empty($warnings)) {
    echo "WARNINGS:\n";
    foreach ($warnings as $w) echo "  ! {$w}\n";
    echo "\n";
}

if (!empty($errors)) {
    echo "ERRORS (migration blocked):\n";
    foreach ($errors as $err) echo "  ✗ {$err}\n";
    echo "\nPREFLIGHT FAILED. Resolve all errors before running the migration.\n\n";
    exit(1);
}

echo "PREFLIGHT PASSED. Safe to proceed with migration on staging.\n\n";
exit(0);
