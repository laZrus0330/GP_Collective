<?php
/**
 * includes/services/password_history.php
 * ─────────────────────────────────────────────────────────────────────────────
 * IT 107 Handbook password history (§11): the last 3 password hashes are
 * kept per user and reuse is refused ("You cannot reuse a recent password.").
 * Hashing like everywhere else; never stored as plain text.
 */
declare(strict_types=1);

const PASSWORD_HISTORY_LIMIT = 3; // handbook §11, §19 S5

/**
 * Store a new password hash in the history table, keeping the last N per user.
 */
function record_password_history(PDO $pdo, string $userId, string $password): void
{
    if ($userId === '') { return; }
    $hash = password_hash($password, PASSWORD_DEFAULT);
    $pdo->prepare('INSERT INTO password_history (user_id, password_hash, changed_at) VALUES (?, ?, CURRENT_TIMESTAMP)')
        ->execute([$userId, $hash]);

    // Keep only the most recent PASSWORD_HISTORY_LIMIT entries
    $idsStmt = $pdo->prepare('SELECT id FROM password_history WHERE user_id = ? ORDER BY changed_at DESC, id DESC');
    $idsStmt->execute([$userId]);
    $keep = array_map('intval', array_column($idsStmt->fetchAll(PDO::FETCH_ASSOC), 'id'));
    if (count($keep) > PASSWORD_HISTORY_LIMIT) {
        $chunk = array_slice($keep, PASSWORD_HISTORY_LIMIT);
        foreach ($chunk as $id) {
            $pdo->prepare('DELETE FROM password_history WHERE id = ?')->execute([$id]);
        }
    }
}

/**
 * True if the submitted password matches one of the user's last 3 stored hashes.
 */
function is_password_in_history(PDO $pdo, string $userId, string $password): bool
{
    if ($userId === '' || trim($password) === '') { return false; }
    $stmt = $pdo->prepare('SELECT password_hash FROM password_history WHERE user_id = ? ORDER BY changed_at DESC, id DESC LIMIT ?');
    $stmt->execute([$userId, PASSWORD_HISTORY_LIMIT]);
    foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $hash) {
        if (password_verify($password, (string) $hash)) { return true; }
    }
    return false;
}
