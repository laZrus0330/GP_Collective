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
 * Consecutive failed attempts for an identifier (handbook §8.3: "A
 * successful log-in resets the failure counter"). Rows are counted from
 * the newest backwards, stopping at the first success.
 */
function consecutive_failures_for_identifier(PDO $pdo, string $actorType, string $identifier): int
{
    $identClean = strtolower(trim($identifier));
    if (empty($identClean)) {
        return 0;
    }
    $sql = 'SELECT success FROM login_attempts
            WHERE actor_type = ? AND identifier_attempted = ?
            ORDER BY attempted_at DESC, id DESC LIMIT 50';
    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$actorType, $identClean]);
        $count = 0;
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            if ((int)($row['success'] ?? 0) === 1) { break; }
            $count++;
        }
        return $count;
    } catch (PDOException $e) {
        error_log('[GP Collective] consecutive_failures error: ' . $e->getMessage());
        return 0;
    }
}

/**
 * Lockout tier per the advisor values (handbook §8.3):
 *   3 failures → 15 s, 6 → 30 s, 9 → 60 s. Returns 0 when not locked.
 */
function lockout_tier(int $failures): int
{
    if ($failures >= 9) return 3;
    if ($failures >= 6) return 2;
    if ($failures >= 3) return 1;
    return 0;
}

/** Tier durations in seconds. */
function lockout_tier_seconds(int $tier): int
{
    return match ($tier) { 1 => 15, 2 => 30, 3 => 60, default => 0 };
}

/** Full lockout evaluation (handbook §8.3). */
function get_lockout_status(PDO $pdo, string $actorType, string $identifier): array
{
    $failures = consecutive_failures_for_identifier($pdo, $actorType, $identifier);
    $tier = lockout_tier($failures);

    $notLocked = ['locked' => false, 'tier' => 0, 'reason' => null, 'retry_after' => 0, 'failures' => $failures, 'last_failure' => null];
    if ($tier === 0) { return $notLocked; }

    try {
        $sql = 'SELECT attempted_at FROM login_attempts WHERE actor_type = ? AND identifier_attempted = ? AND success = 0 ORDER BY attempted_at DESC LIMIT 1';
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$actorType, strtolower(trim($identifier))]);
        $lastFail = $stmt->fetchColumn();
        if ($lastFail === false) { return $notLocked; }

        $retryAfter = lockout_tier_seconds($tier) - (time() - strtotime($lastFail));
        if ($retryAfter > 0) {
            return [
                'locked'      => true,
                'tier'        => $tier,
                'reason'      => "Account temporarily locked (tier {$tier}). Please try again in " . (($retryAfter <= 10) ? "{$retryAfter}s" : sprintf('%d s', $retryAfter)) . '.',
                'retry_after' => $retryAfter,
                'failures'    => $failures,
                'last_failure'=> $lastFail,
            ];
        }
    } catch (PDOException $e) {
        error_log('[GP Collective] Lockout evaluation error: ' . $e->getMessage());
    }
    return $notLocked;
}

/**
 * Back-compat wrapper (existing callers in login.php / admin portal).
 */
function is_account_locked(PDO $pdo, string $actorType, string $identifier): array
{
    return get_lockout_status($pdo, $actorType, $identifier);
}

/**
 * Canonical account identifier for lockout bookkeeping (handbook §8.3).
 *
 * Resolve an email, Student ID, or username to the account's email so the
 * lockout ladder is shared across the ways the same user can sign in.
 * Unresolvable strings fall back to the lowercased raw input, so brute force
 * through garbage still accumulates against the typed string.
 */
function canonical_account_identifier(PDO $pdo, string $actorType, string $identifier): string
{
    $raw = strtolower(trim($identifier));
    if ($raw === '') {
        return '';
    }

    $isAdmin = ($actorType === 'admin');
    try {
        if ($isAdmin) {
            $stmt = $pdo->prepare('SELECT email FROM admins WHERE email = ? OR username = ? LIMIT 1');
            $stmt->execute([$raw, $raw]);
        } else {
            $stmt = $pdo->prepare('SELECT email FROM users WHERE email = ? OR student_id = ? OR username = ? LIMIT 1');
            $stmt->execute([$raw, $raw, $raw]);
        }
        $email = $stmt->fetchColumn();
        return ($email !== false && (string) $email !== '') ? strtolower((string) $email) : $raw;
    } catch (PDOException $e) {
        error_log('[GP Collective] canonical_account_identifier error: ' . $e->getMessage());
        return $raw;
    }
}

/**
 * Count failed attempts from the current IP in the last 10 minutes
 * (any account) — handbook §5 (IP block threshold: 10).
 */
function count_ip_failures_10m(PDO $pdo, string $actorType = 'user'): int
{
    $ip = client_ip();
    try {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM login_attempts
             WHERE actor_type = ? AND ip_address = ? AND success = 0
               AND attempted_at >= (CURRENT_TIMESTAMP - INTERVAL 10 MINUTE)'
        );
        $stmt->execute([$actorType, $ip]);
        return (int) $stmt->fetchColumn();
    } catch (PDOException $e) {
        error_log('[GP Collective] count_ip_failures_10m error: ' . $e->getMessage());
        return 0;
    }
}

/**
 * Check whether the current IP is blocked (handbook §5).
 * @return array{blocked: bool, retry_after: int}
 */
function is_ip_blocked_login(PDO $pdo, string $actorType = 'user'): array
{
    $ip = client_ip();
    try {
        $stmt = $pdo->prepare('SELECT id, expires_at FROM ip_blocks WHERE ip_address = ? ORDER BY id DESC LIMIT 1');
        $stmt->execute([$ip]);
        $row = $stmt->fetch();
        if (!$row) { return ['blocked' => false, 'retry_after' => 0]; }
        $expires = strtotime((string)($row['expires_at'] ?? ''));
        if ($expires === false || $expires <= time()) {
            // Block expired — leave row for audit; future inserts may renew it.
            return ['blocked' => false, 'retry_after' => 0];
        }
        return ['blocked' => true, 'retry_after' => (int)($expires - time())];
    } catch (PDOException $e) {
        error_log('[GP Collective] is_ip_blocked_login error: ' . $e->getMessage());
        return ['blocked' => false, 'retry_after' => 0];
    }
}

/**
 * Record an IP block in the ip_blocks table (handbook §5).
 * @return bool True when a new active block row was written.
 */
function insert_ip_block(PDO $pdo, string $actorType = 'user', int $blockMinutes = 10, string $reason = ''): bool
{
    $ip = client_ip();
    try {
        // Ignore if this IP is already blocked
        $chk = $pdo->prepare('SELECT id FROM ip_blocks WHERE ip_address = ? AND expires_at > NOW() LIMIT 1');
        $chk->execute([$ip]);
        if ($chk->fetch()) { return false; }

        $stmt = $pdo->prepare(
            'INSERT INTO ip_blocks (actor_type, ip_address, blocked_at, expires_at, reason)
             VALUES (?, ?, CURRENT_TIMESTAMP, DATE_ADD(CURRENT_TIMESTAMP, INTERVAL ? MINUTE), ?)'
        );
        $stmt->execute([$actorType, $ip, $blockMinutes, $reason !== '' ? $reason : "10 failures in 10 minutes"]);
        return (int)$stmt->rowCount() > 0;
    } catch (PDOException $e) {
        error_log('[GP Collective] insert_ip_block error: ' . $e->getMessage());
        return false;
    }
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
