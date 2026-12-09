<?php
declare(strict_types=1);

/**
 * admin/includes/handlers/verify_otp.inc.php — Admin login OTP verification
 * ─────────────────────────────────────────────────────────────────────────────
 * Request logic for admin/verify_otp.php (moved verbatim from the page; see docs/STRUCTURE.md §2).
 * Variables it sets are consumed by the page template.
 */

require_once __DIR__ . '/../../../includes/core/security.php';
require_once __DIR__ . '/../../../includes/core/flash.php';
require_once __DIR__ . '/../../../includes/services/otp.php';
require_once __DIR__ . '/../../../includes/services/mailer.php';
require_once __DIR__ . '/../../../includes/core/db.php';

secure_session_start();
send_security_headers();
send_no_cache_headers();

// If already authenticated as admin, redirect to dashboard
if (!empty($_SESSION['admin_id'])) {
    header('Location: overview.php');
    exit();
}

// Check for staged pending admin authentication
$pending = $_SESSION['pending_admin_otp'] ?? null;
if (!$pending || empty($pending['email']) || empty($pending['admin_id'])) {
    flash_set('danger', 'Your sign-in expired. Please sign in again.');
    header('Location: login.php');
    exit();
}

$email     = strtolower(trim($pending['email']));
$adminId   = (int) $pending['admin_id'];
$adminName = $pending['admin_full_name'] ?? 'Admin';
$purpose   = 'admin_login';

$error_message   = '';
$success_message = '';

// Handle Cancel / Abort
if (isset($_GET['cancel']) && $_GET['cancel'] === '1') {
    unset($_SESSION['pending_admin_otp']);
    header('Location: login.php');
    exit();
}

// ── Process POST Actions ─────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $error_message = 'Security token expired. Please try again.';
    } else {
        $action = trim($_POST['action'] ?? 'verify');

        // ── RESEND ADMIN OTP ─────────────────────────────────────────────────
        if ($action === 'resend') {
            if (!can_resend_otp($pdo, $email, $purpose)) {
                $rem = get_resend_cooldown_remaining($pdo, $email, $purpose);
                $error_message = "Please wait {$rem} second(s) before requesting another code.";
            } else {
                $newCode = generate_otp($pdo, $email, $purpose, null, $adminId);
                if ($newCode === '') {
                    $error_message = otp_limit_message();
                } else {
                    send_otp_email($email, $newCode, $purpose, $adminName);
                    log_event($pdo, 'admin_otp_resend', 'admin', $adminId, $email, ['purpose' => $purpose]);

                    flash_set('info', 'We sent a new code to ' . mask_email($email) . '.');
                    header('Location: verify_otp.php');
                    exit();
                }
            }
        }
        // ── VERIFY ADMIN OTP ─────────────────────────────────────────────────
        else {
            $code   = trim($_POST['otp_code'] ?? '');
            $result = verify_otp($pdo, $email, $purpose, $code);

            if (!$result['success'] && otp_just_verified($pdo, $email, $purpose)) {
                // The same code posted twice: the first post already signed
                // this browser in under a new session ID. Go on to the
                // portal, where the admin guard checks that session.
                unset($_SESSION['pending_admin_otp']);
                header('Location: overview.php');
                exit();
            }

            if (!$result['success']) {
                $error_message = $result['error'] ?? 'Incorrect authorization code.';
                log_event($pdo, 'admin_otp_failed', 'admin', $adminId, $email, [
                    'error' => $error_message,
                ]);
            } else {
                // Success: Establish administrative session
                session_regenerate_id(true);

                $_SESSION['admin_id']        = $pending['admin_id'];
                $_SESSION['admin_code']      = $pending['admin_code'];
                $_SESSION['admin_username']  = $pending['admin_username'];
                $_SESSION['admin_full_name'] = $pending['admin_full_name'];
                $_SESSION['admin_campus']    = $pending['admin_campus'];
                $_SESSION['admin_role']      = $pending['admin_role'];
                $_SESSION['admin_last_activity'] = time();
                $_SESSION['admin_auth_started_at'] = time();   // for the session time limit
                // The ID was just renewed above: the guard's periodic renewal
                // starts counting from now instead of renewing again at once.
                $_SESSION['last_regen'] = time();
                // The admin guard compares this key (not the storefront's
                // auth_session_generation) with the global session generation.
                $_SESSION['admin_auth_session_generation'] = (int) get_security_setting($pdo, 'session_generation', '1');

                try {
                    // Update last_login timestamp on admins record
                    $updStmt = $pdo->prepare('UPDATE admins SET last_login = CURRENT_TIMESTAMP WHERE id = ?');
                    $updStmt->execute([$adminId]);
                } catch (PDOException $e) {
                    error_log('[GP Collective] admin verify_otp update last_login error: ' . $e->getMessage());
                }

                unset($_SESSION['pending_admin_otp']);

                log_event($pdo, 'admin_login_success', 'admin', $adminId, $email);

                flash_set('success', "Welcome back, {$adminName}.");
                header('Location: overview.php');
                exit();
            }
        }
    }
}

$cooldownRemaining = get_resend_cooldown_remaining($pdo, $email, $purpose);
// Time left on the code itself, so a refresh does not restart the timer
$otpSecondsLeft = get_otp_seconds_left($pdo, $email, $purpose);
$maskedEmail = mask_email($email);
