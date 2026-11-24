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

if (isset($_GET['logged_out']) && $_GET['logged_out'] == '1') {
    $success_message = "Admin session closed successfully.";
}

if (isset($_SESSION['success_message'])) {
    $success_message = $_SESSION['success_message'];
    unset($_SESSION['success_message']);
}

if (isset($_GET['reason']) && $_GET['reason'] === 'timeout') {
    $error_message = "You were logged out due to inactivity. Please sign in again.";
}

if (isset($_GET['reason']) && $_GET['reason'] === 'session_expired') {
    $error_message = "Your session has expired or your account status changed.";
}

// Check if CAPTCHA is required for admin login
$show_captcha = is_captcha_required($pdo, 'admin', '');

// ── POST: Process Admin Login Form ───────────────────────────────────────────
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    // Honeypot check
    if (!empty($_POST['website'])) {
        exit();
    }

    $username_val = trim($_POST['username'] ?? '');
    $password     = $_POST['password'] ?? '';

    if (!$show_captcha && !empty($username_val)) {
        $show_captcha = is_captcha_required($pdo, 'admin', $username_val);
    }

    // CSRF Check
    if (!csrf_verify()) {
        $error_message = "Your security token has expired. Please try submitting again.";
    }
    // Presence check
    elseif (empty($username_val) || empty($password)) {
        $error_message = "Please enter both your admin username/email and password.";
    } else {
        // Lockout Check for Admins
        $lockout = is_account_locked($pdo, 'admin', $username_val);
        if ($lockout['locked']) {
            $error_message = $lockout['reason'] ?? "Admin portal access temporarily locked. Please try again later.";
            log_event($pdo, 'admin_login_blocked_locked', 'admin', null, $username_val, [
                'retry_after' => $lockout['retry_after'],
            ], 'warning');
        }
        // Conditional CAPTCHA Check
        elseif ($show_captcha && !verify_captcha($_POST['captcha'] ?? '')) {
            $error_message = "Security CAPTCHA verification incorrect. Please try again.";
            record_login_attempt($pdo, 'admin', $username_val, null, false);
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
                        record_login_attempt($pdo, 'admin', $username_val, (int)$admin['id'], false);
                        log_event($pdo, 'admin_login_attempt_deactivated', 'admin', (int)$admin['id'], $admin['email'], null, 'warning');
                        $error_message = "This administrative account has been deactivated. Please contact a super administrator.";
                    } else {
                        // ── STEP 1 PASSED: Credentials Valid ─────────────────
                        clear_failed_attempts($pdo, 'admin', $username_val);

                        // Generate Admin Login OTP
                        $otpCode = generate_otp($pdo, $admin['email'], 'admin_login', null, (int)$admin['id']);
                        send_otp_email($admin['email'], $otpCode, 'admin_login', $admin['full_name']);
                        log_event($pdo, 'admin_otp_issued', 'admin', (int)$admin['id'], $admin['email']);

                        // Stage pending admin verification
                        $_SESSION['pending_admin_otp'] = [
                            'admin_id'        => (int)$admin['id'],
                            'admin_code'      => $admin['admin_id'],
                            'admin_username'  => $admin['username'],
                            'admin_full_name' => $admin['full_name'],
                            'admin_name'      => $admin['full_name'],
                            'admin_campus'    => $admin['campus'],
                            'admin_role'      => $admin['role'] ?? 'moderator',
                            'email'           => $admin['email'],
                            'purpose'         => 'admin_login',
                        ];

                        flash_set('info', 'An administrative 6-digit authorization code has been dispatched to your official email.');
                        header('Location: verify_otp.php');
                        exit();
                    }
                } else {
                    $matchedAdminId = $admin ? (int)$admin['id'] : null;
                    record_login_attempt($pdo, 'admin', $username_val, $matchedAdminId, false);
                    log_event($pdo, 'admin_login_failed', 'admin', $matchedAdminId, $username_val, ['ip' => client_ip()]);

                    $show_captcha = is_captcha_required($pdo, 'admin', $username_val);
                    $error_message = "Invalid username or password.";
                }
            } catch (PDOException $e) {
                error_log('[GP Collective] Admin login database error: ' . $e->getMessage());
                $error_message = "A database error occurred. Please try again later.";
            }
        }
    }
}
