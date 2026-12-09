<?php
declare(strict_types=1);

/**
 * includes/services/otp.php — GP Collective OTP Generation, Hashing & Verification Engine
 * ─────────────────────────────────────────────────────────────────────────────
 * Provides secure handling of One-Time Passwords using PHP PDO:
 *   - Cryptographic generation of 6-digit codes
 *   - Bcrypt hashing before database persistence
 *   - Automatic invalidation of stale/prior codes
 *   - Rate limiting and 60-second resend cooldown tracking
 *   - Masking of school email addresses for safe UI display
 */

require_once __DIR__ . '/../../config/security_config.php';
require_once __DIR__ . '/../core/security.php';

/**
 * Mask an email address for privacy-safe display in the UI.
 * Example: 'juan.delacruz@carsu.edu.ph' → 'j***@carsu.edu.ph'
 *
 * @param string $email
 * @return string
 */
function mask_email(string $email): string
{
    $parts = explode('@', trim($email));
    if (count($parts) !== 2) {
        return '***@***.edu.ph';
    }

    $name   = $parts[0];
    $domain = $parts[1];

    if (strlen($name) <= 1) {
        $maskedName = '*';
    } elseif (strlen($name) === 2) {
        $maskedName = substr($name, 0, 1) . '*';
    } else {
        $maskedName = substr($name, 0, 1) . '***' . substr($name, -1);
    }

    return $maskedName . '@' . $domain;
}

/**
 * Calculate the remaining resend cooldown time in seconds for an email & purpose.
 *
 * @param PDO    $pdo     Active database connection
 * @param string $email   Recipient email
 * @param string $purpose Purpose e.g. 'registration', 'login', 'password_reset'
 * @return int Seconds remaining before next resend is allowed (0 if ready)
 */
function get_resend_cooldown_remaining(PDO $pdo, string $email, string $purpose): int
{
    $emailClean = strtolower(trim($email));
    $sql = 'SELECT created_at FROM otps
            WHERE email = ? AND purpose = ?
            ORDER BY id DESC LIMIT 1';

    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$emailClean, $purpose]);
        $row = $stmt->fetch();

        if (!$row || empty($row['created_at'])) {
            return 0;
        }

        $createdAt = strtotime($row['created_at']);
        $elapsed   = time() - $createdAt;
        $cooldown  = OTP_RESEND_COOLDOWN_SECONDS;

        return max(0, $cooldown - $elapsed);
    } catch (PDOException $e) {
        error_log('[GP Collective] get_resend_cooldown_remaining error: ' . $e->getMessage());
        return 0;
    }
}

/**
 * What to tell someone when generate_otp() made no new code (the limit of
 * codes per 15 minutes was reached). Their latest code still works if it
 * has not expired.
 */
function otp_limit_message(): string
{
    return 'We already sent you several codes. Use the latest code from your email, or request a new one in a few minutes.';
}

/**
 * Seconds until the current code for this email and purpose expires, so the
 * page timer continues where it was after a refresh instead of restarting.
 * 0 when there is no usable code (none, used, expired or out of attempts).
 * Uses the same clock as verify_otp() (PHP time vs the stored expires_at).
 */
function get_otp_seconds_left(PDO $pdo, string $email, string $purpose): int
{
    try {
        $stmt = $pdo->prepare('SELECT expires_at, attempt_count FROM otps
                               WHERE email = ? AND purpose = ? AND used_at IS NULL
                               ORDER BY id DESC LIMIT 1');
        $stmt->execute([strtolower(trim($email)), $purpose]);
        $row = $stmt->fetch();
        if (!$row || (int) $row['attempt_count'] >= (int) OTP_MAX_ATTEMPTS) {
            return 0;
        }
        $expires = strtotime((string) $row['expires_at']);
        return $expires === false ? 0 : max(0, $expires - time());
    } catch (PDOException $e) {
        error_log('[GP Collective] get_otp_seconds_left error: ' . $e->getMessage());
        return 0;
    }
}

/**
 * Check whether a new OTP may be requested for the given email and purpose.
 *
 * @param PDO    $pdo
 * @param string $email
 * @param string $purpose
 * @return bool
 */
/**
 * True when the latest code for this email and purpose was accepted within
 * the last $seconds seconds. A second post of the same code (Enter pressed
 * as the form auto-submits) finds no code left; this tells the handler the
 * person is already through, so it moves them on instead of showing
 * "No active verification code found".
 */
function otp_just_verified(PDO $pdo, string $email, string $purpose, int $seconds = 30): bool
{
    try {
        $stmt = $pdo->prepare(
            'SELECT used_at, attempt_count, (used_at >= NOW() - INTERVAL ? SECOND) AS recent
             FROM otps
             WHERE email = ? AND purpose = ?
             ORDER BY id DESC LIMIT 1'
        );
        $stmt->execute([$seconds, strtolower(trim($email)), $purpose]);
        $row = $stmt->fetch();
    } catch (PDOException $e) {
        error_log('[GP Collective] otp_just_verified error: ' . $e->getMessage());
        return false;
    }
    // A code locked by too many wrong tries also gets used_at; it is not a success.
    return $row && $row['used_at'] !== null && (int) $row['recent'] === 1
        && (int) $row['attempt_count'] < (int) OTP_MAX_ATTEMPTS;
}

function can_resend_otp(PDO $pdo, string $email, string $purpose): bool
{
    return get_resend_cooldown_remaining($pdo, $email, $purpose) <= 0;
}

/**
 * Generate a new 6-digit numeric OTP, invalidate previous codes, and persist hashed.
 *
 * @param PDO      $pdo      Active database connection
 * @param string   $email    Recipient email address
 * @param string   $purpose  'registration' | 'login' | 'password_reset' | 'admin_login'
 * @param string|null $userId Refers to users.id_number (optional)
 * @param int|null $adminId  Refers to admins.id (optional)
 * @return string Plaintext 6-digit OTP code to dispatch to the recipient
 */
function generate_otp(
    PDO    $pdo,
    string $email,
    string $purpose,
    ?string $userId  = null,   // user's school ID
    ?int    $adminId = null
): string {
    $emailLower = strtolower(trim($email));

    try {
        // 1. Resend cap (handbook §6): 3 resends per 15 minutes, so the
        //    first code plus 3 more. Checked before invalidation so a capped
        //    request never kills the code the user already has.
        $resendLimit = (int) OTP_RESEND_LIMIT + 1;
        $capStmt = $pdo->prepare('SELECT COUNT(*) FROM otps WHERE email = ? AND purpose = ? AND created_at >= (CURRENT_TIMESTAMP - INTERVAL 15 MINUTE)');
        $capStmt->execute([$emailLower, $purpose]);
        $recentCount = (int) $capStmt->fetchColumn();
        if ($recentCount >= $resendLimit) {
            error_log('[GP Collective] OTP resend cap reached for ' . $emailLower . ' (' . $purpose . ')');
            return '';
        }

        // 2. Invalidate any unconsumed OTPs for this email and purpose
        $invalSql = 'UPDATE otps
                     SET used_at = CURRENT_TIMESTAMP
                     WHERE email = ? AND purpose = ? AND used_at IS NULL';
        $invalStmt = $pdo->prepare($invalSql);
        $invalStmt->execute([$emailLower, $purpose]);

        // 3. Generate cryptographically strong 6-digit numeric code
        $otpLength = OTP_LENGTH;
        $rawCode   = sprintf('%0' . $otpLength . 'd', random_int(0, (10 ** $otpLength) - 1));
        $codeHash  = password_hash($rawCode, PASSWORD_DEFAULT);

        // 4. Calculate expiration timestamp
        $ttlMinutes = OTP_TTL_MINUTES;
        $expiresAt  = date('Y-m-d H:i:s', time() + ($ttlMinutes * 60));

        // 4. Persist hashed OTP to database
        $insertSql = 'INSERT INTO otps (user_id, admin_id, email, purpose, code_hash, expires_at, attempt_count, created_at)
                      VALUES (?, ?, ?, ?, ?, ?, 0, CURRENT_TIMESTAMP)';
        $insertStmt = $pdo->prepare($insertSql);
        $insertStmt->execute([$userId, $adminId, $emailLower, $purpose, $codeHash, $expiresAt]);

        return $rawCode;
    } catch (PDOException $e) {
        error_log('[GP Collective] Failed to generate/insert OTP: ' . $e->getMessage());
        return '';
    }
}

/**
 * Verify a submitted OTP code against active unexpired database records.
 *
 * @param PDO    $pdo           Active database connection
 * @param string $email         Recipient email address
 * @param string $purpose       'registration' | 'login' | 'password_reset' | 'admin_login'
 * @param string $submittedCode 6-digit code entered by user
 * @return array{success: bool, error: ?string, user_id: ?string, admin_id: ?int, otp_id: ?int}
 */
function verify_otp(PDO $pdo, string $email, string $purpose, string $submittedCode): array
{
    $emailLower = strtolower(trim($email));
    $cleanCode  = trim($submittedCode);

    if (empty($cleanCode)) {
        return [
            'success'  => false,
            'error'    => 'Please enter your 6-digit verification code.',
            'user_id'  => null,
            'admin_id' => null,
            'otp_id'   => null,
        ];
    }

    try {
        // Query the most recent active unused OTP
        $sql = 'SELECT id, user_id, admin_id, code_hash, expires_at, attempt_count, used_at
                FROM otps
                WHERE email = ? AND purpose = ? AND used_at IS NULL
                ORDER BY id DESC LIMIT 1';

        $stmt = $pdo->prepare($sql);
        $stmt->execute([$emailLower, $purpose]);
        $otp = $stmt->fetch();

        if (!$otp) {
            return [
                'success'  => false,
                'error'    => 'No active verification code found. Please request a new code.',
                'user_id'  => null,
                'admin_id' => null,
                'otp_id'   => null,
            ];
        }

        $otpId       = (int) $otp['id'];
        $maxAttempts = OTP_MAX_ATTEMPTS;
        $expiresAt   = strtotime($otp['expires_at']);

        // Check if expired
        if (time() > $expiresAt) {
            return [
                'success'  => false,
                'error'    => 'This verification code has expired. Please request a new one.',
                'user_id'  => ($otp['user_id'] ?? null) !== null ? (string) $otp['user_id'] : null,
                'admin_id' => (int) ($otp['admin_id'] ?? 0) ?: null,
                'otp_id'   => $otpId,
            ];
        }

        // Check attempt threshold
        if ((int) $otp['attempt_count'] >= $maxAttempts) {
            // Mark code as invalidated due to excessive attempts
            $invStmt = $pdo->prepare('UPDATE otps SET used_at = CURRENT_TIMESTAMP WHERE id = ?');
            $invStmt->execute([$otpId]);

            return [
                'success'  => false,
                'error'    => 'Too many incorrect attempts. For security, this code has been deactivated. Please request a new code.',
                'user_id'  => ($otp['user_id'] ?? null) !== null ? (string) $otp['user_id'] : null,
                'admin_id' => (int) ($otp['admin_id'] ?? 0) ?: null,
                'otp_id'   => $otpId,
            ];
        }

        // Verify cryptographic hash
        if (!password_verify($cleanCode, $otp['code_hash'])) {
            // Increment attempt counter
            $incStmt = $pdo->prepare('UPDATE otps SET attempt_count = attempt_count + 1 WHERE id = ?');
            $incStmt->execute([$otpId]);
            $remaining = $maxAttempts - ((int)$otp['attempt_count'] + 1);

            return [
                'success'  => false,
                'error'    => 'Incorrect verification code. ' . ($remaining > 0 ? "You have {$remaining} attempt(s) remaining." : 'Please request a new code.'),
                'user_id'  => ($otp['user_id'] ?? null) !== null ? (string) $otp['user_id'] : null,
                'admin_id' => (int) ($otp['admin_id'] ?? 0) ?: null,
                'otp_id'   => $otpId,
            ];
        }

        // Success: Mark OTP as consumed
        $usedStmt = $pdo->prepare('UPDATE otps SET used_at = CURRENT_TIMESTAMP WHERE id = ?');
        $usedStmt->execute([$otpId]);

        return [
            'success'  => true,
            'error'    => null,
            'user_id'  => ($otp['user_id'] ?? null) !== null ? (string) $otp['user_id'] : null,
            'admin_id' => (int) ($otp['admin_id'] ?? 0) ?: null,
            'otp_id'   => $otpId,
        ];
    } catch (PDOException $e) {
        error_log('[GP Collective] verify_otp error: ' . $e->getMessage());
        return [
            'success'  => false,
            'error'    => "We couldn't check the code. Please try again in a moment.",
            'user_id'  => null,
            'admin_id' => null,
            'otp_id'   => null,
        ];
    }
}
