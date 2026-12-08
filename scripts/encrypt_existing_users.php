<?php
declare(strict_types=1);

/**
 * scripts/encrypt_existing_users.php — One-Time Phone Encryption Migration
 * ──────────────────────────────────────────────────────────────────────────
 * CLI ONLY.  Encrypts plaintext phone_number values for all existing users,
 * stores the result in phone_encrypted / phone_iv / phone_tag / phone_bindex,
 * verifies via round-trip decryption, and finally drops the phone_number
 * column after 100 % of rows pass using PHP PDO.
 *
 * Usage:
 *   C:\xampp\php\php.exe scripts\encrypt_existing_users.php [--dry-run]
 *
 * Flags:
 *   --dry-run   Show what would be done without writing to the DB or dropping
 *               the column.
 *
 * Safe to re-run: rows where phone_encrypted IS NOT NULL are skipped.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script must be run from the command line.\n");
}

$dry_run = in_array('--dry-run', $argv ?? [], true);

// ─── Bootstrap ───────────────────────────────────────────────────────────────

$root = dirname(__DIR__);
require_once $root . '/config/security_config.php';
require_once $root . '/includes/services/crypto.php';

// Credentials: gp_migrator has DDL access; load from credentials file directly.
$_creds_path = CREDENTIALS_FILE;   // resolved by config/security_config.php
$_creds_raw  = file_exists($_creds_path) ? (require $_creds_path) : [];
$_mig_user   = $_creds_raw['migration_user'] ?? DB_USER;
$_mig_pass   = $_creds_raw['migration_pass'] ?? DB_PASS;

$dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';
$pdoOptions = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
    $pdo = new PDO($dsn, $_mig_user, $_mig_pass, $pdoOptions);
} catch (PDOException $e) {
    echo "[FATAL] Cannot connect to database: " . $e->getMessage() . "\n";
    exit(1);
}

$can_ddl = ($_mig_user === ($_creds_raw['migration_user'] ?? null));
echo "Connected as: {$_mig_user}" . ($can_ddl ? ' (DDL enabled)' : ' (DML only — DROP COLUMN skipped)') . "\n";

echo "=== GP Collective — Phone Encryption Migration ===\n";
echo ($dry_run ? "[DRY RUN] No writes will be performed.\n" : '') . "\n";

// ─── Step 1: Check if phone_number column still exists ───────────────────────

$col_check = (int) $pdo->query(
    "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME   = 'users'
       AND COLUMN_NAME  = 'phone_number'"
)->fetchColumn();

if ($col_check === 0) {
    echo "[OK] phone_number column does not exist — migration already complete.\n";
    exit(0);
}

// ─── Step 2: Find rows that still need encryption ────────────────────────────

$stmt = $pdo->query(
    "SELECT id_number, phone_number, phone_encrypted
     FROM users
     WHERE phone_number IS NOT NULL
       AND phone_number <> ''
       AND (phone_encrypted IS NULL OR phone_encrypted = '')"
);
$pending = $stmt->fetchAll();
$total_pending = count($pending);

// Count already-done rows
$done_count = (int) $pdo->query(
    "SELECT COUNT(*) FROM users
     WHERE phone_encrypted IS NOT NULL AND phone_encrypted <> ''"
)->fetchColumn();

echo "Rows already encrypted : {$done_count}\n";
echo "Rows pending encryption: {$total_pending}\n\n";

if ($total_pending === 0) {
    echo "[OK] All rows with phone numbers are already encrypted.\n";
} else {
    $ok  = 0;
    $err = 0;

    $upd = $pdo->prepare(
        "UPDATE users
         SET phone_encrypted = ?,
             phone_iv        = ?,
             phone_tag       = ?,
             phone_bindex    = ?
         WHERE id_number = ?"
    );

    foreach ($pending as $row) {
        $uid   = (string) $row['id_number'];
        $phone = $row['phone_number'];

        // Normalize phone before encrypting
        $normalized = normalize_phone($phone);
        if ($normalized === false) {
            // Store raw digits if normalization fails (keeps data, allows manual review)
            $normalized = preg_replace('/\D/', '', $phone);
            echo "  [WARN] User {$uid}: phone '{$phone}' could not be normalized — storing raw digits '{$normalized}'.\n";
        }

        try {
            $enc  = encrypt_sensitive_data($normalized);
            $bidx = phone_blind_index($normalized);

            // ── Round-trip assertion (must pass BEFORE any write) ──────────
            $verify = decrypt_sensitive_data($enc['ciphertext'], $enc['iv'], $enc['tag']);
            if ($verify !== $normalized) {
                echo "  [FAIL] User {$uid}: round-trip verification failed — SKIPPING.\n";
                $err++;
                continue;
            }

            if ($dry_run) {
                echo "  [DRY] User {$uid}: would encrypt '{$normalized}' → ciphertext OK, bindex=" . substr($bidx, 0, 12) . "...\n";
                $ok++;
                continue;
            }

            $upd->execute([$enc['ciphertext'], $enc['iv'], $enc['tag'], $bidx, $uid]);

            echo "  [OK] User {$uid}: encrypted successfully.\n";
            $ok++;

        } catch (Throwable $e) {
            echo "  [FAIL] User {$uid}: exception — " . $e->getMessage() . "\n";
            $err++;
        }
    }

    echo "\nResults: {$ok} encrypted, {$err} errors.\n";

    if ($err > 0) {
        echo "\n[ABORT] Errors occurred. Resolve them before dropping the column.\n";
        exit(1);
    }
}

// ─── Step 3: Verify 100 % coverage (no unencrypted phones remain) ────────────

$unencrypted = (int) $pdo->query(
    "SELECT COUNT(*) FROM users
     WHERE phone_number IS NOT NULL
       AND phone_number <> ''
       AND (phone_encrypted IS NULL OR phone_encrypted = '')"
)->fetchColumn();

if ($unencrypted > 0) {
    echo "[ABORT] {$unencrypted} row(s) still have unencrypted phone data. Column NOT dropped.\n";
    exit(1);
}

echo "\n[OK] All phone numbers are encrypted. Running full round-trip spot-check...\n";

// ─── Step 4: Spot-check — decrypt all encrypted phones and verify non-empty ──

$stmt = $pdo->query(
    "SELECT id_number, phone_encrypted, phone_iv, phone_tag FROM users
     WHERE phone_encrypted IS NOT NULL AND phone_encrypted <> ''"
);
$all_enc = $stmt->fetchAll();

$spot_ok  = 0;
$spot_err = 0;

foreach ($all_enc as $row) {
    $pt = decrypt_sensitive_data($row['phone_encrypted'], $row['phone_iv'], $row['phone_tag']);
    if ($pt === false || $pt === '') {
        echo "  [FAIL] User {$row['id_number']}: decrypt returned false/empty.\n";
        $spot_err++;
    } else {
        $spot_ok++;
    }
}

echo "Spot-check: {$spot_ok} OK, {$spot_err} FAIL.\n";

if ($spot_err > 0) {
    echo "\n[ABORT] Decryption failures detected. Column NOT dropped.\n";
    exit(1);
}

// ─── Step 5: Drop phone_number column ────────────────────────────────────────

if ($dry_run) {
    echo "\n[DRY] Would now run: ALTER TABLE users DROP COLUMN phone_number\n";
    exit(0);
}

if (!$can_ddl) {
    echo "\n[WARN] DDL not available with current DB user. Run this manually:\n";
    echo "  ALTER TABLE users DROP COLUMN phone_number;\n";
    exit(0);
}

echo "\nDropping phone_number column...\n";
$pdo->exec('ALTER TABLE users DROP COLUMN phone_number');
echo "[OK] phone_number column dropped.\n";

echo "\n=== Migration complete. ===\n";
exit(0);
