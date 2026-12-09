<?php
declare(strict_types=1);

/**
 * includes/handlers/login.inc.php — Student & Faculty Login Logic with Two-Step OTP
 * ─────────────────────────────────────────────────────────────────────────────
 * Enforces brute-force lockout, IP throttling, conditional CAPTCHA, and
 * two-step verification via email OTP before authenticating user sessions using PDO.
 *
 * Variables exported to login.php:
 *   $error_message   (string)
 *   $success_message (string)
 *   $email           (string)
 *   $show_captcha    (bool)
 */

require_once __DIR__ . '/../core/security.php';
require_once __DIR__ . '/../core/flash.php';
require_once __DIR__ . '/../services/otp.php';
require_once __DIR__ . '/../services/mailer.php';
require_once __DIR__ . '/../services/lockout.php';
require_once __DIR__ . '/../services/alerts.php';
require_once __DIR__ . '/../core/db.php';

secure_session_start();
send_security_headers();
send_no_cache_headers();
require_guest('index.php');

$error_message   = '';
$success_message = '';
$email           = '';

// Session-end notices (idle timeout, deactivation, global reset) arrive as
// flash messages from includes/auth_guard.php, not as ?reason= flags.
// Right after a session ended, this page holds the Back button.
$lock_back_button = take_session_ended_mark();

// Determine if CAPTCHA is triggered for this session or IP
$show_captcha = is_captcha_required($pdo, 'user', '');

// IP block check (handbook §5: block an IP after 10 failures in 10 minutes)
$ipBlocked       = is_ip_blocked_login($pdo, 'user');
$ipBlockedMsg    = "Your network has been blocked from signing in due to repeated failures. Please try again later.";

// ── POST: Process Login Form ──────────────────────────────────────────────────
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    // 1. Honeypot check
    if (!empty($_POST['website'])) {
        exit();
    }

    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    // Lockout bookkeeping is keyed by the resolved account email, so switching
    // between email, Student ID and username cannot reset the failure ladder.
    $canonicalEmail = canonical_account_identifier($pdo, 'user', $email);

    // Update dynamic CAPTCHA requirement based on identifier
    if (!$show_captcha && $canonicalEmail !== '') {
        $show_captcha = is_captcha_required($pdo, 'user', $canonicalEmail);
    }

    // 2. CSRF Verification
    if (!csrf_verify()) {
        $error_message = "Your security token has expired. Please try submitting again.";
    }
    // 3. Presence Check
    elseif (empty($email) || empty($password)) {
        $error_message = "Please enter your email or Student ID, and your password.";
    }
    // 4. IP Block Check (handbook §5)
    elseif ($ipBlocked['blocked']) {
        $error_message = $ipBlockedMsg;
        log_event($pdo, 'IP_BLOCKED', 'user', null, $email, ['retry_after' => $ipBlocked['retry_after'], 'ip' => client_ip()], 'warning');
    } else {
        // 5. Account Lockout Check (canonical identifier)
        $lockout = is_account_locked($pdo, 'user', $canonicalEmail);
        if ($lockout['locked']) {
            $error_message = $lockout['reason'] ?? "Account temporarily locked. Please try again later.";
            log_event($pdo, 'login_blocked_locked', 'user', null, $email, [
                'retry_after' => $lockout['retry_after'],
            ], 'warning');
        }
        // 6. Conditional CAPTCHA Check
        elseif ($show_captcha && !verify_captcha($_POST['captcha'] ?? '')) {
            $error_message = "Security CAPTCHA verification incorrect. Please try again.";
            record_login_attempt($pdo, 'user', $canonicalEmail, null, false);
            log_event($pdo, 'captcha_failed_login', 'user', null, $email);
            $show_captcha = true;
        }
        // 7. Authenticate User Credentials
        else {
            $sql = "SELECT id_number, " . user_name_sql() . " AS full_name, email, password, campus, role, department, status
                    FROM users
                    WHERE email = ? OR id_number = ?
                    LIMIT 1";

            try {
                $stmt = $pdo->prepare($sql);
                $emailLower = strtolower($email);
                $stmt->execute([$emailLower, $email]);
                $user = $stmt->fetch();

                if ($user && password_verify($password, $user['password'])) {
                    // Check account status
                    if (($user['status'] ?? '') === 'suspended') {
                        record_login_attempt($pdo, 'user', $canonicalEmail, $user['id_number'], false);
                        log_event($pdo, 'login_attempt_suspended', 'user', $user['id_number'], $user['email'], null, 'warning');
                        $error_message = "Your account has been suspended. Please contact the campus administrator.";
                    } elseif (($user['status'] ?? '') === 'pending') {
                        // User never verified registration OTP. The password
                        // was right, so earlier failures stop counting (same
                        // as an active account below).
                        clear_failed_attempts($pdo, 'user', $canonicalEmail);
                        $otp = generate_otp($pdo, $user['email'], 'registration', $user['id_number']);
                        if ($otp === '') {
                            flash_set('warning', otp_limit_message());
                        } else {
                            send_otp_email($user['email'], $otp, 'registration', $user['full_name']);
                        }
                        $_SESSION['pending_otp'] = [
                            'actor_type' => 'user',
                            'user_id'    => $user['id_number'],
                            'email'      => $user['email'],
                            'full_name'  => $user['full_name'],
                            'purpose'    => 'registration',
                        ];
                        header('Location: verify_otp.php');
                        exit();
                    } else {
                        // ── STEP 1 PASSED: Credentials Valid ─────────────────
                        clear_failed_attempts($pdo, 'user', $canonicalEmail);

                        // Generate Login OTP (Two-Step Authentication)
                        $otpCode = generate_otp($pdo, $user['email'], 'login', $user['id_number']);
                        if ($otpCode === '') {
                            flash_set('warning', otp_limit_message());
                        } else {
                            send_otp_email($user['email'], $otpCode, 'login', $user['full_name']);
                            log_event($pdo, 'login_otp_issued', 'user', $user['id_number'], $user['email']);
                        }

                        // Stage pending login authentication in session
                        $_SESSION['pending_otp'] = [
                            'actor_type' => 'user',
                            'user_id'    => $user['id_number'],
                            'email'      => $user['email'],
                            'full_name'  => $user['full_name'],
                            'purpose'    => 'login',
                        ];

                        header('Location: verify_otp.php');
                        exit();
                    }
                } else {
                    // Invalid credentials
                    $matchedUserId = $user ? $user['id_number'] : null;
                    record_login_attempt($pdo, 'user', $canonicalEmail, $matchedUserId, false);
                    log_event($pdo, 'login_failed', 'user', $matchedUserId, $email, ['ip' => client_ip()]);

                    // ── Lockout tiers + alerts (handbook §8.3, §9) ──────────
                    $tierStatus = get_lockout_status($pdo, 'user', $canonicalEmail);
                    if ($tierStatus['tier'] > 0) {
                        log_event($pdo, 'LOCKOUT_TIER_' . $tierStatus['tier'], 'user', $matchedUserId, $email, [
                            'tier'        => $tierStatus['tier'],
                            'failures'    => $tierStatus['failures'],
                            'retry_after' => $tierStatus['retry_after'],
                        ]);
                        if (!tier_alert_recently_sent($pdo, $matchedUserId ?? '', $tierStatus['tier'])) {
                            send_lockout_alert($pdo, [
                                'id'        => $matchedUserId,
                                'email'     => $user['email'] ?? $canonicalEmail,
                                'full_name' => $user['full_name'] ?? null,
                            ], $tierStatus['tier'], (int)($tierStatus['failures'] ?? 0));
                        }
                    }

                    // ── IP block (handbook §5): 10 failures / 10 min → 10 min ─
                    $ipFailCount = count_ip_failures_10m($pdo, 'user');
                    if ($ipFailCount >= IP_BLOCK_THRESHOLD) {
                        insert_ip_block($pdo, 'user');
                        log_event($pdo, 'IP_BLOCKED', 'user', null, $email, ['failures' => $ipFailCount, 'ip' => client_ip()], 'warning');
                    }

                    $show_captcha = is_captcha_required($pdo, 'user', $canonicalEmail);
                    $error_message = "Invalid email/ID or password.";
                }
            } catch (PDOException $e) {
                error_log('[GP Collective] Login database error: ' . $e->getMessage());
                $error_message = "Something went wrong on our side. Please try again in a moment.";
            }
        }
    }
}
