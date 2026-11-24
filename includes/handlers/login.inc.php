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
require_once __DIR__ . '/../core/db.php';

secure_session_start();
send_security_headers();
send_no_cache_headers();
require_guest('index.php');

$error_message   = '';
$success_message = '';
$email           = '';

// Flash message from redirect
if (isset($_SESSION['success_message'])) {
    $success_message = $_SESSION['success_message'];
    unset($_SESSION['success_message']);
}

if (isset($_GET['logged_out']) && $_GET['logged_out'] == '1') {
    $success_message = "You have been logged out successfully.";
}

if (isset($_GET['reason']) && $_GET['reason'] === 'timeout') {
    $error_message = "You were logged out due to inactivity. Please sign in again.";
}

// Determine if CAPTCHA is triggered for this session or IP
$show_captcha = is_captcha_required($pdo, 'user', '');

// ── POST: Process Login Form ──────────────────────────────────────────────────
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    // 1. Honeypot check
    if (!empty($_POST['website'])) {
        exit();
    }

    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    // Update dynamic CAPTCHA requirement based on identifier
    if (!$show_captcha && !empty($email)) {
        $show_captcha = is_captcha_required($pdo, 'user', $email);
    }

    // 2. CSRF Verification
    if (!csrf_verify()) {
        $error_message = "Your security token has expired. Please try submitting again.";
    }
    // 3. Presence Check
    elseif (empty($email) || empty($password)) {
        $error_message = "Please enter both your school email (or Student/Employee ID) and password.";
    }
    // 4. IP Hourly Throttle Check
    elseif (is_ip_throttled($pdo, 'user')) {
        $error_message = "Too many failed login attempts from your network. Please try again later.";
        log_event($pdo, 'ip_throttled_login', 'user', null, $email, ['ip' => client_ip()], 'warning');
    } else {
        // 5. Account Lockout Check
        $lockout = is_account_locked($pdo, 'user', $email);
        if ($lockout['locked']) {
            $error_message = $lockout['reason'] ?? "Account temporarily locked. Please try again later.";
            log_event($pdo, 'login_blocked_locked', 'user', null, $email, [
                'retry_after' => $lockout['retry_after'],
            ], 'warning');
        }
        // 6. Conditional CAPTCHA Check
        elseif ($show_captcha && !verify_captcha($_POST['captcha'] ?? '')) {
            $error_message = "Security CAPTCHA verification incorrect. Please try again.";
            record_login_attempt($pdo, 'user', $email, null, false);
            log_event($pdo, 'captcha_failed_login', 'user', null, $email);
            $show_captcha = true;
        }
        // 7. Authenticate User Credentials
        else {
            $sql = "SELECT id, student_id, full_name, email, password, campus, role, course, department, status
                    FROM users
                    WHERE email = ? OR student_id = ?
                    LIMIT 1";

            try {
                $stmt = $pdo->prepare($sql);
                $emailLower = strtolower($email);
                $stmt->execute([$emailLower, $email]);
                $user = $stmt->fetch();

                if ($user && password_verify($password, $user['password'])) {
                    // Check account status
                    if (($user['status'] ?? '') === 'suspended') {
                        record_login_attempt($pdo, 'user', $email, (int)$user['id'], false);
                        log_event($pdo, 'login_attempt_suspended', 'user', (int)$user['id'], $user['email'], null, 'warning');
                        $error_message = "Your account has been suspended. Please contact the campus administrator.";
                    } elseif (($user['status'] ?? '') === 'pending') {
                        // User never verified registration OTP
                        $otp = generate_otp($pdo, $user['email'], 'registration', (int)$user['id']);
                        send_otp_email($user['email'], $otp, 'registration', $user['full_name']);
                        $_SESSION['pending_otp'] = [
                            'actor_type' => 'user',
                            'user_id'    => (int)$user['id'],
                            'email'      => $user['email'],
                            'full_name'  => $user['full_name'],
                            'purpose'    => 'registration',
                        ];
                        flash_set('info', 'Please verify your official school email to complete account activation.');
                        header('Location: verify_otp.php');
                        exit();
                    } else {
                        // ── STEP 1 PASSED: Credentials Valid ─────────────────
                        clear_failed_attempts($pdo, 'user', $email);

                        // Generate Login OTP (Two-Step Authentication)
                        $otpCode = generate_otp($pdo, $user['email'], 'login', (int)$user['id']);
                        send_otp_email($user['email'], $otpCode, 'login', $user['full_name']);
                        log_event($pdo, 'login_otp_issued', 'user', (int)$user['id'], $user['email']);

                        // Stage pending login authentication in session
                        $_SESSION['pending_otp'] = [
                            'actor_type' => 'user',
                            'user_id'    => (int)$user['id'],
                            'email'      => $user['email'],
                            'full_name'  => $user['full_name'],
                            'purpose'    => 'login',
                        ];

                        flash_set('info', 'We sent a 6-digit verification code to your school email. Please enter it below to complete sign in.');
                        header('Location: verify_otp.php');
                        exit();
                    }
                } else {
                    // Invalid credentials
                    $matchedUserId = $user ? (int)$user['id'] : null;
                    record_login_attempt($pdo, 'user', $email, $matchedUserId, false);
                    log_event($pdo, 'login_failed', 'user', $matchedUserId, $email, ['ip' => client_ip()]);

                    $show_captcha = is_captcha_required($pdo, 'user', $email);
                    $error_message = "Invalid email/ID or password.";
                }
            } catch (PDOException $e) {
                error_log('[GP Collective] Login database error: ' . $e->getMessage());
                $error_message = "A database error occurred. Please try again later.";
            }
        }
    }
}
