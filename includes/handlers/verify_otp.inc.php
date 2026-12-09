<?php
declare(strict_types=1);

/**
 * includes/handlers/verify_otp.inc.php — Email OTP verification (registration, login, password reset)
 * ─────────────────────────────────────────────────────────────────────────────
 * Request logic for verify_otp.php (moved verbatim from the page; see docs/STRUCTURE.md §2).
 * Variables it sets are consumed by the page template.
 */

require_once __DIR__ . '/../core/security.php';
require_once __DIR__ . '/../core/flash.php';
require_once __DIR__ . '/../services/otp.php';
require_once __DIR__ . '/../services/mailer.php';
require_once __DIR__ . '/../core/db.php';

secure_session_start();
send_security_headers();
send_no_cache_headers();

// If already fully authenticated, redirect to store
if (!empty($_SESSION['user_id'])) {
    header('Location: index.php');
    exit();
}

// Check for staged pending authentication/verification
$pending = $_SESSION['pending_otp'] ?? null;
if (!$pending || empty($pending['email']) || empty($pending['purpose'])) {
    flash_set('danger', 'No pending verification request found. Please sign in or register.');
    header('Location: login.php');
    exit();
}

$email    = strtolower(trim($pending['email']));
$purpose  = trim($pending['purpose']);
$userId   = !empty($pending['user_id']) ? (string) $pending['user_id'] : null;
$adminId  = !empty($pending['admin_id']) ? (int) $pending['admin_id'] : null;
$fullName = $pending['full_name'] ?? 'CSU Member';

$error_message   = '';
$success_message = '';

/**
 * A correct code for an account that is not active (suspended or
 * deactivated): log it, end the pending step and send them to log-in.
 */
function refuse_inactive_account(PDO $pdo, array $user, string $purpose): never
{
    log_event($pdo, 'otp_refused_inactive_account', 'user', $user['id_number'], $user['email'],
        ['purpose' => $purpose, 'status' => $user['status']], 'warning');
    unset($_SESSION['pending_otp']);
    flash_set('danger', $user['status'] === 'suspended'
        ? 'Your account has been suspended. Please contact the campus administrator.'
        : 'This account is not active. Please contact the campus administrator.');
    header('Location: login.php');
    exit();
}

// Handle Cancel / Abort
if (isset($_GET['cancel']) && $_GET['cancel'] === '1') {
    unset($_SESSION['pending_otp']);
    if ($purpose === 'password_reset') {
        flash_set('info', 'Password reset cancelled. You can start again whenever you are ready.');
        header('Location: forgot_password.php');
    } else {
        header('Location: login.php');
    }
    exit();
}

// ── Process POST Actions ─────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // CSRF Check
    if (!csrf_verify()) {
        $error_message = 'Security token expired. Please try again.';
    } else {
        $action = trim($_POST['action'] ?? 'verify');

        // ── RESEND OTP ACTION ────────────────────────────────────────────────
        if ($action === 'resend') {
            if (!can_resend_otp($pdo, $email, $purpose)) {
                $rem = get_resend_cooldown_remaining($pdo, $email, $purpose);
                $error_message = "Please wait {$rem} second(s) before requesting another verification code.";
            } else {
                $newCode = generate_otp($pdo, $email, $purpose, $userId);
                if ($newCode === '') {
                    $error_message = 'You have reached the resend limit (3 resends per 15 minutes). Please use your latest code or try again later.';
                } else {
                    send_otp_email($email, $newCode, $purpose, $fullName);
                    log_event($pdo, 'otp_resend', 'user', $userId, $email, ['purpose' => $purpose]);

                    flash_set('info', 'We sent a new code to ' . mask_email($email) . '.');
                    header('Location: verify_otp.php');
                    exit();
                }
            }
        }
        // ── VERIFY OTP ACTION ────────────────────────────────────────────────
        else {
            $code = trim($_POST['otp_code'] ?? '');
            $result = verify_otp($pdo, $email, $purpose, $code);

            if (!$result['success'] && otp_just_verified($pdo, $email, $purpose)) {
                // The same code posted twice: the first post already moved
                // this browser on under a new session ID. Follow it there.
                unset($_SESSION['pending_otp']);
                header('Location: ' . ($purpose === 'password_reset' ? 'reset_password.php' : 'index.php'));
                exit();
            }

            if (!$result['success']) {
                $error_message = $result['error'] ?? 'Incorrect verification code.';
                log_event($pdo, 'otp_failed', 'user', $userId, $email, [
                    'purpose' => $purpose,
                    'error'   => $error_message,
                ]);
            } else {
                // OTP verified successfully
                log_event($pdo, 'otp_verified', 'user', $userId, $email, ['purpose' => $purpose]);

                if ($purpose === 'registration') {
                    try {
                        // Activate the account, but only while it is still
                        // pending: a code must never undo a suspension.
                        $updStmt = $pdo->prepare("UPDATE users SET status = 'active' WHERE id_number = ? AND status = 'pending'");
                        $updStmt->execute([$userId]);

                        // Fetch complete user profile for session
                        $stmt = $pdo->prepare(
                            "SELECT id_number, " . user_name_sql() . " AS full_name, email, campus, role, department, status
                             FROM users WHERE id_number = ? LIMIT 1"
                        );
                        $stmt->execute([$userId]);
                        $user = $stmt->fetch();

                        if ($user && $user['status'] !== 'active') {
                            refuse_inactive_account($pdo, $user, $purpose);
                        }
                        if ($user) {
                            session_regenerate_id(true);

                            $_SESSION['user_id']       = $user['id_number'];
                            $_SESSION['student_id']    = $user['id_number'];
                            $_SESSION['full_name']     = $user['full_name'];
                            $_SESSION['email']         = $user['email'];
                            $_SESSION['campus']        = $user['campus'];
                            $_SESSION['role']          = $user['role'];
                            $_SESSION['department']    = $user['department'];
                            $_SESSION['last_activity'] = time();
                            $_SESSION['auth_started_at'] = time();   // for the session time limit
                            $_SESSION['last_regen']    = time();
                            $_SESSION['auth_session_generation'] = (int) get_security_setting($pdo, 'session_generation', '1');

                            unset($_SESSION['pending_otp']);

                            // Activation signs them in, so it counts as a
                            // log-in: last_login and the dashboard's count.
                            $lastLogStmt = $pdo->prepare("UPDATE users SET last_login = CURRENT_TIMESTAMP WHERE id_number = ?");
                            $lastLogStmt->execute([$user['id_number']]);
                            log_event($pdo, 'login_success', 'user', $user['id_number'], $user['email'], ['via' => 'registration']);

                            flash_set('success', 'Your account is verified. Welcome to GP Collective.');
                            header('Location: index.php');
                            exit();
                        } else {
                            $error_message = "We couldn't find your account. Please register again.";
                        }
                    } catch (PDOException $e) {
                        error_log('[GP Collective] verify_otp registration error: ' . $e->getMessage());
                        $error_message = "We couldn't activate your account. Please try again.";
                    }
                } elseif ($purpose === 'login') {
                    try {
                        // Two-Step Login verification
                        $stmt = $pdo->prepare(
                            "SELECT id_number, " . user_name_sql() . " AS full_name, email, campus, role, department, status
                             FROM users WHERE id_number = ? LIMIT 1"
                        );
                        $stmt->execute([$userId]);
                        $user = $stmt->fetch();

                        // Suspended or deactivated after the password step:
                        // the code alone must not sign them in.
                        if ($user && $user['status'] !== 'active') {
                            refuse_inactive_account($pdo, $user, $purpose);
                        }
                        if ($user) {
                            session_regenerate_id(true);

                            $_SESSION['user_id']                 = $user['id_number'];
                            $_SESSION['student_id']              = $user['id_number'];
                            $_SESSION['full_name']               = $user['full_name'];
                            $_SESSION['email']                   = $user['email'];
                            $_SESSION['campus']                  = $user['campus'];
                            $_SESSION['role']                    = $user['role'];
                            $_SESSION['department']              = $user['department'];
                            $_SESSION['last_activity']           = time();
                            $_SESSION['auth_started_at']         = time();   // for the session time limit
                            $_SESSION['last_regen']              = time();   // ID renewed just above
                            $_SESSION['auth_session_generation'] = (int) get_security_setting($pdo, 'session_generation', '1');

                            // Update last_login
                            $lastLogStmt = $pdo->prepare("UPDATE users SET last_login = CURRENT_TIMESTAMP WHERE id_number = ?");
                            $lastLogStmt->execute([$userId]);

                            unset($_SESSION['pending_otp']);
                            log_event($pdo, 'login_success', 'user', $user['id_number'], $user['email']);

                            flash_set('success', 'Welcome back, ' . $user['full_name'] . '.');
                            header('Location: index.php');
                            exit();
                        } else {
                            $error_message = "We couldn't find your account. Please sign in again.";
                        }
                    } catch (PDOException $e) {
                        error_log('[GP Collective] verify_otp login error: ' . $e->getMessage());
                        $error_message = "We couldn't sign you in. Please try again.";
                    }
                } elseif ($purpose === 'password_reset') {
                    // Password Reset (Phase 6)
                    $_SESSION['password_reset_verified'] = [
                        'email'    => $email,
                        'user_id'  => $userId,
                        'admin_id' => $adminId,
                        'time'     => time(),
                    ];
                    unset($_SESSION['pending_otp']);
                    header('Location: reset_password.php');
                    exit();
                }
            }
        }
    }
}

// Calculate remaining cooldown for client-side timer
$cooldownRemaining = get_resend_cooldown_remaining($pdo, $email, $purpose);
// Time left on the code itself, so a refresh does not restart the timer
$otpSecondsLeft = get_otp_seconds_left($pdo, $email, $purpose);
$maskedEmail = mask_email($email);
