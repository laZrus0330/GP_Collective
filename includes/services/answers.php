<?php
/**
 * includes/services/answers.php
 * ─────────────────────────────────────────────────────────────────────────────
 * IT 107 Handbook security answers (§5). Answers are stored hashed like
 * passwords — they are low-entropy secrets reused elsewhere, so a leak
 * should not expose them. Values are lowercased before hashing, so
 * "Bantay" and "bantay" both match.
 */
declare(strict_types=1);

require_once __DIR__ . '/validators.php';

const SECURITY_ANSWER_MAX = 50;

/**
 * Validate one security answer (handbook §5): letters and spaces only,
 * 2–50 characters, no double spaces.
 *
 * @return array{valid: bool, errors: string[]}
 */
function validate_security_answer(string $value): array
{
    $v = trim($value);
    $errors = [];
    if ($v === '') {
        return ['valid' => false, 'errors' => ['Answer is required.']];
    }
    if (!preg_match('/^[A-Za-z][A-Za-z ]*$/', $v) || !preg_match('/^[A-Za-z ]+$/', $v)) {
        $errors[] = 'Answer may contain letters and spaces only.';
    }
    if (strpos($v, '  ') !== false) {
        $errors[] = 'Answer must not contain double spaces.';
    }
    if (strlen($v) > SECURITY_ANSWER_MAX) {
        $errors[] = 'Answer must be at most ' . SECURITY_ANSWER_MAX . ' characters.';
    }
    if (strlen($v) < 2) {
        $errors[] = 'Answer must be at least 2 characters.';
    }
    return ['valid' => empty($errors), 'errors' => array_values(array_unique($errors))];
}

/**
 * Hash a security answer for storage (lowercased, hashed like a password).
 */
function hash_security_answer(string $value): string
{
    return password_hash(strtolower(trim($value)), PASSWORD_DEFAULT);
}

/**
 * Check whether the user already has answers stored (3, one per chosen question).
 */
function security_answers_set(PDO $pdo, int $userId): bool
{
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM user_security_answers WHERE user_id = ?');
    $stmt->execute([$userId]);
    return ((int) $stmt->fetchColumn()) >= 3;
}

/**
 * Verify an answer against the stored hash (case-insensitive via lowercase).
 */
function verify_security_answer(PDO $pdo, int $userId, int $questionIndex, string $value): bool
{
    $stmt = $pdo->prepare('SELECT answer_hash FROM user_security_answers WHERE user_id = ? AND question_index = ? LIMIT 1');
    $stmt->execute([$userId, $questionIndex]);
    $row = $stmt->fetch();
    if (!$row || empty($row['answer_hash'])) {
        return false;
    }
    return password_verify(strtolower(trim($value)), (string) $row['answer_hash']);
}

/**
 * Fetch the questions a user answered at registration, mapped to slots
 * (a, b, c — display order), so the forgot flow can show exactly those.
 *
 * @return array{a?: int, b?: int, c?: int}
 */
function fetch_security_questions(PDO $pdo, int $userId): array
{
    $stmt = $pdo->prepare('SELECT question_index FROM user_security_answers WHERE user_id = ? ORDER BY question_index LIMIT 3');
    $stmt->execute([$userId]);
    $idxs = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    $out = [];
    foreach ($idxs as $i => $qIdx) {
        $out[chr(ord('a') + $i)] = $qIdx;
    }
    return $out;
}

/**
 * Delete all answers for a user and re-insert up to 3 (chosen at registration).
 */
function set_security_answers(PDO $pdo, int $userId, array $answers): void
{
    $pdo->prepare('DELETE FROM user_security_answers WHERE user_id = ?')->execute([$userId]);
    // preserve_keys: question indices are 1-8, and reindexing would store 0-2.
    foreach (array_slice($answers, 0, 3, true) as $questionIndex => $answer) {
        $pdo->prepare('INSERT INTO user_security_answers (user_id, question_index, answer_hash, created_at) VALUES (?, ?, ?, CURRENT_TIMESTAMP)')
             ->execute([$userId, (int) $questionIndex, hash_security_answer((string) $answer)]);
    }
}
