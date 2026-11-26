<?php
declare(strict_types=1);

/**
 * admin/includes/handlers/register.inc.php — Moderator Invitation Registration Logic
 * ────────────────────────────────────────────────────────────────────────
 * Requires a valid, unexpired, single-use invite token.
 * Validates form submission, enforces CSU email & credentials,
 * inserts the new moderator account and marks the token as used using PDO.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// If admin already logged in, redirect to dashboard
if (isset($_SESSION['admin_id'])) {
    header("Location: overview.php");
    exit();
}

require_once __DIR__ . '/../../../includes/core/db.php';
require_once __DIR__ . '/../../../config/admin_config.php';
require_once __DIR__ . '/../../../includes/services/validators.php';

if (!function_exists('e')) {
    function e(?string $s): string {
        return htmlspecialchars($s ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

$error_message = '';
$full_name     = '';
$admin_id_val  = '';
$username_val  = '';
$email_val     = '';

// ── 1. Retrieve and Validate Invitation Token ────────────────────────────────
$invite_token = trim($_GET['invite'] ?? $_POST['invite_token'] ?? '');
$invite_valid = false;
$invite_error = '';
$invitation   = null;

if (empty($invite_token)) {
    $invite_error = 'missing';
} else {
    try {
        $tokenSql = 'SELECT i.*, a.full_name AS inviter_name, a.username AS inviter_user
                     FROM admin_invitations i
                     JOIN admins a ON i.created_by = a.id
                     WHERE i.token = ?
                     LIMIT 1';
        $stmt = $pdo->prepare($tokenSql);
        $stmt->execute([$invite_token]);
        $invitation = $stmt->fetch();

        if (!$invitation) {
            $invite_error = 'invalid';
        } elseif (!empty($invitation['used_at'])) {
            $invite_error = 'already_used';
        } elseif (strtotime($invitation['expires_at']) < time()) {
            $invite_error = 'expired';
        } else {
            $invite_valid = true;
        }
    } catch (PDOException $e) {
        error_log('[GP Collective] Token validation error: ' . $e->getMessage());
        $invite_error = 'db_error';
    }
}

// ── 2. Handle POST Registration Submission ──────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $invite_valid) {
    $full_name     = trim($_POST['full_name'] ?? '');
    $admin_id_val  = trim($_POST['admin_id'] ?? '');
    $username_val  = trim($_POST['username'] ?? '');
    $email_val     = strtolower(trim($_POST['email'] ?? ''));
    $password      = $_POST['password'] ?? '';
    $password_conf = $_POST['password_confirm'] ?? '';

    // Enforce invited_email constraint if specified
    if (!empty($invitation['invited_email']) && strtolower($invitation['invited_email']) !== $email_val) {
        $error_message = "This invitation was issued specifically for " . e($invitation['invited_email']) . ". Please use that email.";
    } elseif (empty($full_name) || empty($admin_id_val) || empty($username_val) || empty($email_val) || empty($password)) {
        $error_message = "Please complete all required fields.";
    } elseif ($password !== $password_conf) {
        $error_message = "Password confirmation does not match.";
    } elseif (!is_password_complex($password)) {
        $error_message = validate_password_strength($password)['errors'][0];
    } else {
        // Enforce CSU institutional email domain matching assigned campus
        $assigned_campus = $invitation['campus'];
        $expected_domain = ($assigned_campus === 'Main') ? 'carsu.edu.ph' : 'csucc.edu.ph';
        $email_campus = csu_campus_from_email($email_val);

        if ($email_campus !== $assigned_campus) {
            $error_message = "CSU {$assigned_campus} Campus moderators must use an official @{$expected_domain} email address.";
        } else {
            try {
                // Verify uniqueness of admin_id, username, email
                $checkSql = 'SELECT admin_id, username, email FROM admins
                             WHERE admin_id = ? OR username = ? OR email = ?
                             LIMIT 1';
                $checkStmt = $pdo->prepare($checkSql);
                $checkStmt->execute([$admin_id_val, $username_val, $email_val]);
                $existing = $checkStmt->fetch();

                if ($existing) {
                    if (strcasecmp($existing['admin_id'], $admin_id_val) === 0) {
                        $error_message = "Staff ID '{$admin_id_val}' is already registered.";
                    } elseif (strcasecmp($existing['username'], $username_val) === 0) {
                        $error_message = "Username '{$username_val}' is already taken.";
                    } else {
                        $error_message = "Email '{$email_val}' is already associated with an admin account.";
                    }
                } else {
                    // All validations passed — create account inside transaction
                    $pdo->beginTransaction();

                    $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
                    $assigned_role  = $invitation['role'] ?? 'moderator';

                    $insSql = 'INSERT INTO admins (admin_id, username, email, password, full_name, campus, role, is_active)
                               VALUES (?, ?, ?, ?, ?, ?, ?, 1)';
                    $insertStmt = $pdo->prepare($insSql);
                    $insertStmt->execute([
                        $admin_id_val,
                        $username_val,
                        $email_val,
                        $hashedPassword,
                        $full_name,
                        $assigned_campus,
                        $assigned_role
                    ]);
                    $new_admin_id = (int) $pdo->lastInsertId();

                    // Mark invitation token as consumed
                    $useSql = 'UPDATE admin_invitations
                               SET used_at = CURRENT_TIMESTAMP, used_by = ?
                               WHERE id = ? AND used_at IS NULL';
                    $useStmt = $pdo->prepare($useSql);
                    $useStmt->execute([$new_admin_id, (int)$invitation['id']]);

                    // Audit log entry
                    $ip = $_SERVER['REMOTE_ADDR'] ?? null;
                    $logSql = "INSERT INTO admin_activity_log (admin_id, action, target_type, target_id, detail, ip_address)
                               VALUES (?, ?, ?, ?, ?, ?)";
                    $logStmt = $pdo->prepare($logSql);
                    $act = 'moderator_onboarded';
                    $tt  = 'admin';
                    $det = "Moderator account '{$username_val}' ({$full_name}) registered via single-use invitation for CSU {$assigned_campus}.";
                    $logStmt->execute([$new_admin_id, $act, $tt, $new_admin_id, $det, $ip]);

                    $pdo->commit();

                    $_SESSION['success_message'] = "Your Moderator account has been created successfully! You can now sign in.";
                    header("Location: login.php");
                    exit();
                }
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('[GP Collective] admin register error: ' . $e->getMessage());
                $error_message = "A database error occurred during registration. Please try again.";
            }
        }
    }
}
