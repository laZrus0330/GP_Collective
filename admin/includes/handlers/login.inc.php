<?php
declare(strict_types=1);

/**
 * admin/includes/handlers/login.inc.php — Admin Login Logic with Two-Step OTP
 * ─────────────────────────────────────────────────────────────────────────────
 * Enforces admin brute-force lockout, conditional CAPTCHA, and two-step
 * OTP verification before establishing administrative sessions using PDO.
 *
 * Variables exported to admin/login.php:
 *   $error_message   (string)
 *   $success_message (string)
 *   $username_val    (string)
 *   $show_captcha    (bool)
 */

require_once __DIR__ . '/../../../includes/core/security.php';
require_once __DIR__ . '/../../../includes/core/flash.php';
require_once __DIR__ . '/../../../includes/services/otp.php';
require_once __DIR__ . '/../../../includes/services/mailer.php';
require_once __DIR__ . '/../../../includes/services/lockout.php';
require_once __DIR__ . '/../../../includes/core/db.php';

secure_session_start();
send_security_headers();
send_no_cache_headers();
require_admin_guest('overview.php');

$error_message   = '';
$success_message = '';
$username_val    = '';

// Session-end notices (idle timeout, revoked access, global reset) arrive as
// flash messages from admin/includes/auth_guard.php, not as ?reason= flags.
// Right after a session ended, this page holds the Back button.
$lock_back_button = take_session_ended_mark();

// Check if CAPTCHA is required for admin login
$show_captcha = is_captcha_required($pdo, 'admin', '');

// IP block check (handbook §5) — same network block the storefront enforces
$ipBlocked    = is_ip_blocked_login($pdo, 'admin');
$ipBlockedMsg = "Your network has been blocked from signing in due to repeated failures. Please try again later.";

// ── POST: Process Admin Login Form ───────────────────────────────────────────
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    // Honeypot check
    if (!empty($_POST['website'])) {
        exit();
    }

    $username_val = trim($_POST['username'] ?? '');
    $password     = $_POST['password'] ?? '';

    // Lockout bookkeeping is keyed by the resolved admin email, so switching
    // between username and email cannot reset the failure ladder.
    $canonicalIdent = canonical_account_identifier($pdo, 'admin', $username_val);

    if (!$show_captcha && $canonicalIdent !== '') {
        $show_captcha = is_captcha_required($pdo, 'admin', $canonicalIdent);
    }

    // CSRF Check
    if (!csrf_verify()) {
        $error_message = "Your security token has expired. Please try submitting again.";
    }
    // Presence check
    elseif (empty($username_val) || empty($password)) {
        $error_message = "Please enter both your admin username/email and password.";
    }
    // IP Block Check (handbook §5)
    elseif ($ipBlocked['blocked']) {
        $error_message = $ipBlockedMsg;
        log_event($pdo, 'IP_BLOCKED', 'admin', null, $username_val, ['retry_after' => $ipBlocked['retry_after'], 'ip' => client_ip()], 'warning');
    } else {
        // Lockout Check for Admins (canonical identifier)
        $lockout = is_account_locked($pdo, 'admin', $canonicalIdent);
        if ($lockout['locked']) {
            $error_message = $lockout['reason'] ?? "Admin portal access temporarily locked. Please try again later.";
            log_event($pdo, 'admin_login_blocked_locked', 'admin', null, $username_val, [
                'retry_after' => $lockout['retry_after'],
            ], 'warning');
        }
        // Conditional CAPTCHA Check
        elseif ($show_captcha && !verify_captcha($_POST['captcha'] ?? '')) {
            $error_message = "Security CAPTCHA verification incorrect. Please try again.";
            record_login_attempt($pdo, 'admin', $canonicalIdent, null, false);
            log_event($pdo, 'admin_captcha_failed', 'admin', null, $username_val);
            $show_captcha = true;
        }
        // Query Admin Credentials
        else {
            $sql = "SELECT id, admin_id, username, email, password, full_name, campus, role, is_active
                    FROM admins
                    WHERE username = ? OR email = ?
                    LIMIT 1";

            try {
                $stmt = $pdo->prepare($sql);
                $emailLower = strtolower($username_val);
                $stmt->execute([$username_val, $emailLower]);
                $admin = $stmt->fetch();

                if ($admin && password_verify($password, $admin['password'])) {
                    // Check active status
                    if (isset($admin['is_active']) && !(bool)$admin['is_active']) {
                        record_login_attempt($pdo, 'admin', $canonicalIdent, (int)$admin['id'], false);
                        log_event($pdo, 'admin_login_attempt_deactivated', 'admin', (int)$admin['id'], $admin['email'], null, 'warning');
                        $error_message = "This administrative account has been deactivated. Please contact an administrator.";
                    } else {
                        // ── STEP 1 PASSED: Credentials Valid ─────────────────
                        clear_failed_attempts($pdo, 'admin', $canonicalIdent);

                        // Generate Admin Login OTP
                        $otpCode = generate_otp($pdo, $admin['email'], 'admin_login', null, (int)$admin['id']);
                        if ($otpCode === '') {
                            flash_set('warning', otp_limit_message());
                        } else {
                            send_otp_email($admin['email'], $otpCode, 'admin_login', $admin['full_name']);
                            log_event($pdo, 'admin_otp_issued', 'admin', (int)$admin['id'], $admin['email']);
                        }

                        // Stage pending admin verification
                        $_SESSION['pending_admin_otp'] = [
                            'admin_id'        => (int)$admin['id'],
                            'admin_code'      => $admin['admin_id'],
                            'admin_username'  => $admin['username'],
                            'admin_full_name' => $admin['full_name'],
                            'admin_campus'    => $admin['campus'],
                            'admin_role'      => $admin['role'] ?? 'moderator',
                            'email'           => $admin['email'],
                            'purpose'         => 'admin_login',
                        ];

                        header('Location: verify_otp.php');
                        exit();
                    }
                } else {
                    $matchedAdminId = $admin ? (int)$admin['id'] : null;
                    record_login_attempt($pdo, 'admin', $canonicalIdent, $matchedAdminId, false);
                    log_event($pdo, 'admin_login_failed', 'admin', $matchedAdminId, $username_val, ['ip' => client_ip()]);

                    // IP block (handbook §5): 10 failures / 10 min → 10 min
                    $ipFailCount = count_ip_failures_10m($pdo, 'admin');
                    if ($ipFailCount >= IP_BLOCK_THRESHOLD) {
                        insert_ip_block($pdo, 'admin');
                        log_event($pdo, 'IP_BLOCKED', 'admin', null, $username_val, ['failures' => $ipFailCount, 'ip' => client_ip()], 'warning');
                    }

                    $show_captcha = is_captcha_required($pdo, 'admin', $canonicalIdent);
                    $error_message = "Invalid username or password.";
                }
            } catch (PDOException $e) {
                error_log('[GP Collective] Admin login database error: ' . $e->getMessage());
                $error_message = "Something went wrong on our side. Please try again in a moment.";
            }
        }
    }
}
