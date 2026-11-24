<?php
declare(strict_types=1);

/**
 * includes/services/lockout.php — GP Collective Attempt Tracking, Lockout & CAPTCHA Engine
 * ─────────────────────────────────────────────────────────────────────────────
 * Implements dynamic, admin-controlled brute-force defense using PHP PDO:
 *   - Authentication attempt tracking in login_attempts table
 *   - Dynamic lockout evaluation for storefront users and admin portal
 *   - Per-IP rate limiting and throttling
 *   - Dynamic CAPTCHA trigger thresholds
 *   - Manual unlock, manual lock, and active lockout inspection
 */

require_once __DIR__ . '/../../config/security_config.php';
require_once __DIR__ . '/../core/security.php';

/**
 * Verify a submitted CAPTCHA challenge code against the session.
 * Always single-use: clears the stored challenge code immediately.
 *
 * @param string|null $submitted
 * @return bool
 */
function verify_captcha(?string $submitted): bool
{
    secure_session_start();
    $expected  = $_SESSION['captcha_code'] ?? '';
    unset($_SESSION['captcha_code']); // strictly single-use

    if (empty($expected) || empty($submitted)) {
        return false;
    }

    return strcasecmp(trim($submitted), trim($expected)) === 0;
}

/**
 * Record an authentication attempt (success or failure) in login_attempts.
 *
 * @param PDO      $pdo
 * @param string   $actorType  'user' | 'admin'
 * @param string   $identifier Email, Student ID, or Admin Username attempted
 * @param int|null $actorId    Resolved account ID if found
 * @param bool     $success    true = authenticated, false = failed
 * @return void
 */
function record_login_attempt(
    PDO    $pdo,
    string $actorType,
    string $identifier,
    ?int   $actorId,
    bool   $success
): void {
    $ip = client_ip();
    $ua = user_agent();
    $identClean = strtolower(trim($identifier));
    $successInt = $success ? 1 : 0;

    $sql = 'INSERT INTO login_attempts
                (actor_type, identifier_attempted, actor_id, ip_address, user_agent, success, attempted_at)
            VALUES
                (?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP)';

    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$actorType, $identClean, $actorId, $ip, $ua, $successInt]);
    } catch (PDOException $e) {
        error_log('[GP Collective] Failed to record login_attempt: ' . $e->getMessage());
    }

    secure_session_start();
    $sessKey = "login_failures_{$actorType}";
    if ($success) {
        $_SESSION[$sessKey] = 0;
    } else {
        $_SESSION[$sessKey] = ((int)($_SESSION[$sessKey] ?? 0)) + 1;
    }
}

/**
 * Check whether an account identifier is currently locked out.
 *
 * @param PDO    $pdo
 * @param string $actorType  'user' | 'admin'
 * @param string $identifier Email, Student ID, or Admin Username
 * @return array{locked: bool, reason: ?string, retry_after: int}
 */
function is_account_locked(PDO $pdo, string $actorType, string $identifier): array
{
    $notLocked = ['locked' => false, 'reason' => null, 'retry_after' => 0];

    // Check if lockout is enabled for this actor type
    $enabledSetting = get_security_setting($pdo, "lockout_enabled_{$actorType}s", '1');
    if ($enabledSetting === '0') {
        return $notLocked;
    }

    $identClean = strtolower(trim($identifier));
    if (empty($identClean)) {
        return $notLocked;
    }

    // Read dynamic thresholds
    $maxAttempts = (int) get_security_setting(
        $pdo,
        "lockout_max_attempts_{$actorType}s",
        $actorType === 'admin' ? '4' : '5'
    );
    $windowMinutes = (int) get_security_setting($pdo, "lockout_window_{$actorType}s", '15');
    $durationMinutes = (int) get_security_setting(
        $pdo,
        "lockout_duration_{$actorType}s",
        $actorType === 'admin' ? '30' : '15'
    );

    // Count failures within the counting window
    $sql = 'SELECT COUNT(*) as fail_count, MAX(attempted_at) as last_fail
            FROM login_attempts
            WHERE actor_type = ?
              AND identifier_attempted = ?
              AND success = 0
              AND attempted_at >= (CURRENT_TIMESTAMP - INTERVAL ' . (int)$windowMinutes . ' MINUTE)';

    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$actorType, $identClean]);
        $row = $stmt->fetch();

        if (!$row || (int) $row['fail_count'] < $maxAttempts || empty($row['last_fail'])) {
            return $notLocked;
        }

        $lastFailTime = strtotime((string)$row['last_fail']);
        $lockExpires  = $lastFailTime + ($durationMinutes * 60);
        $now          = time();

        if ($now < $lockExpires) {
            $retryAfter = $lockExpires - $now;
            $retryMinutes = max(1, (int) ceil($retryAfter / 60));
            return [
                'locked'      => true,
                'reason'      => "Too many failed login attempts. For your security, access is temporarily locked. Please try again in {$retryMinutes} minute(s).",
                'retry_after' => $retryAfter,
            ];
        }
    } catch (PDOException $e) {
        error_log('[GP Collective] Lockout evaluation error: ' . $e->getMessage());
    }

    return $notLocked;
}

/**
 * Check whether the current client IP address has exceeded the hourly failure cap.
 *
 * @param PDO    $pdo
 * @param string $actorType 'user' | 'admin'
 * @return bool
 */
function is_ip_throttled(PDO $pdo, string $actorType = 'user'): bool
{
    $limit = (int) get_security_setting($pdo, "ip_throttle_limit_users", '15');
    if ($limit <= 0) {
        return false;
    }

    $ip = client_ip();
    $sql = 'SELECT COUNT(*) as fail_count
            FROM login_attempts
            WHERE actor_type = ?
              AND ip_address = ?
              AND success = 0
              AND attempted_at >= (CURRENT_TIMESTAMP - INTERVAL 1 HOUR)';

    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$actorType, $ip]);
        $row = $stmt->fetch();
        return $row && ((int) $row['fail_count'] >= $limit);
    } catch (PDOException $e) {
        error_log('[GP Collective] IP throttle error: ' . $e->getMessage());
        return false;
    }
}

/**
 * Check whether CAPTCHA challenge is required for an upcoming login attempt.
 *
 * @param PDO    $pdo
 * @param string $actorType  'user' | 'admin'
 * @param string $identifier Email or Username attempted
 * @return bool
 */
function is_captcha_required(PDO $pdo, string $actorType, string $identifier = ''): bool
{
    $threshold = (int) get_security_setting($pdo, "captcha_threshold_{$actorType}s", '2');

    // 1. Session-based failure check
    secure_session_start();
    $sessionFailures = (int) ($_SESSION["login_failures_{$actorType}"] ?? 0);
    if ($sessionFailures >= $threshold) {
        return true;
    }

    // 2. IP / Identifier-based failure check
    $identClean = strtolower(trim($identifier));
    $ip = client_ip();

    $sql = 'SELECT COUNT(*) as fail_count
            FROM login_attempts
            WHERE actor_type = ?
              AND (identifier_attempted = ? OR ip_address = ?)
              AND success = 0
              AND attempted_at >= (CURRENT_TIMESTAMP - INTERVAL 15 MINUTE)';

    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$actorType, $identClean, $ip]);
        $row = $stmt->fetch();
        return $row && ((int) $row['fail_count'] >= $threshold);
    } catch (PDOException $e) {
        return false;
    }
}

/**
 * Clear failed attempts upon successful login so future attempts start fresh.
 *
 * @param PDO    $pdo
 * @param string $actorType
 * @param string $identifier
 * @return void
 */
function clear_failed_attempts(PDO $pdo, string $actorType, string $identifier): void
{
    $identClean = strtolower(trim($identifier));
    $sql = 'DELETE FROM login_attempts
            WHERE actor_type = ?
              AND identifier_attempted = ?
              AND success = 0';

    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$actorType, $identClean]);
    } catch (PDOException $e) {
        error_log('[GP Collective] Clear failed attempts error: ' . $e->getMessage());
    }

    secure_session_start();
    $_SESSION["login_failures_{$actorType}"] = 0;
}

/**
 * Retrieve all currently active lockouts across users and admins for admin dashboard review.
 *
 * @param PDO $pdo
 * @return array<int, array{actor_type: string, identifier: string, fail_count: int, last_attempt: string, expires_at: string, ip_address: string, remaining_seconds: int}>
 */
function get_active_lockouts(PDO $pdo): array
{
    $lockouts = [];
    $now = time();

    foreach (['user', 'admin'] as $actor) {
        $enabled = get_security_setting($pdo, "lockout_enabled_{$actor}s", '1');
        if ($enabled === '0') {
            continue;
        }

        $maxAttempts     = (int) get_security_setting($pdo, "lockout_max_attempts_{$actor}s", $actor === 'admin' ? '4' : '5');
        $windowMinutes   = (int) get_security_setting($pdo, "lockout_window_{$actor}s", '15');
        $durationMinutes = (int) get_security_setting($pdo, "lockout_duration_{$actor}s", $actor === 'admin' ? '30' : '15');

        $sql = 'SELECT identifier_attempted, ip_address, COUNT(*) as fail_count, MAX(attempted_at) as last_attempt
                FROM login_attempts
                WHERE actor_type = ?
                  AND success = 0
                  AND attempted_at >= (CURRENT_TIMESTAMP - INTERVAL ' . (int)$windowMinutes . ' MINUTE)
                GROUP BY identifier_attempted, ip_address
                HAVING fail_count >= ?';

        try {
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$actor, $maxAttempts]);
            while ($row = $stmt->fetch()) {
                $lastAttemptTime = strtotime((string)$row['last_attempt']);
                $expiresTime     = $lastAttemptTime + ($durationMinutes * 60);

                if ($expiresTime > $now) {
                    $lockouts[] = [
                        'actor_type'        => $actor,
                        'identifier'        => $row['identifier_attempted'],
                        'fail_count'        => (int) $row['fail_count'],
                        'last_attempt'      => $row['last_attempt'],
                        'expires_at'        => date('Y-m-d H:i:s', $expiresTime),
                        'ip_address'        => $row['ip_address'],
                        'remaining_seconds' => $expiresTime - $now,
                    ];
                }
            }
        } catch (PDOException $e) {
            error_log('[GP Collective] get_active_lockouts error: ' . $e->getMessage());
        }
    }

    return $lockouts;
}

/**
 * Manually unlock an account by clearing recorded failed attempts.
 *
 * @param PDO      $pdo
 * @param string   $actorType
 * @param string   $identifier
 * @param int|null $adminId
 * @return bool
 */
function manual_unlock(PDO $pdo, string $actorType, string $identifier, ?int $adminId = null): bool
{
    clear_failed_attempts($pdo, $actorType, $identifier);
    log_event($pdo, 'account_unlocked_manual', 'admin', $adminId, null, [
        'unlocked_actor'      => $actorType,
        'unlocked_identifier' => $identifier,
    ]);
    return true;
}
