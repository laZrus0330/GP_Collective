<?php
declare(strict_types=1);

/**
 * admin/includes/handlers/register.inc.php — Moderator Invitation Registration Logic
 * ────────────────────────────────────────────────────────────────────────
 * Requires a valid, unexpired, single-use invite token.
 * Validates form submission, enforces CSU email & credentials,
 * inserts the new moderator account and marks the token as used using PDO.
 */

require_once __DIR__ . '/../../../includes/core/security.php';
require_once __DIR__ . '/../../../includes/core/flash.php';
require_once __DIR__ . '/../../../includes/core/db.php';
require_once __DIR__ . '/../../../config/admin_config.php';
require_once __DIR__ . '/../../../includes/services/validators.php';
require_once __DIR__ . '/../functions.php';

// Same session cookie (GPC_SESS_ID) and headers as every other admin page,
// so the "already signed in" check and the post-registration flash both work.
secure_session_start();
send_security_headers();
send_no_cache_headers();
require_admin_guest('overview.php');

$error_message = '';
$full_name     = '';
$admin_id_val  = '';
$username_val  = '';
$email_val     = '';
$field_errors  = []; // field => messages, printed under each input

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
    $password_conf = $_POST['confirm_password'] ?? '';

    if (!csrf_verify()) {
        $error_message = "Your security token has expired. Please try submitting again.";
    } else {
        // Every problem goes under its own field (handbook §3.3).
        if ($full_name === '') {
            $field_errors['full_name'][] = 'Full name is required.';
        }
        foreach (validate_admin_id($admin_id_val)['errors'] as $e) {
            $field_errors['admin_id'][] = $e;
        }
        foreach (validate_admin_username($username_val)['errors'] as $e) {
            $field_errors['username'][] = $e;
        }

        $assigned_campus = $invitation['campus'];
        $expected_domain = ($assigned_campus === 'Main') ? 'carsu.edu.ph' : 'csucc.edu.ph';
        if ($email_val === '') {
            $field_errors['email'][] = 'Email is required.';
        } elseif (!filter_var($email_val, FILTER_VALIDATE_EMAIL)) {
            $field_errors['email'][] = 'Please enter a valid email address.';
        } elseif (!empty($invitation['invited_email']) && strtolower($invitation['invited_email']) !== $email_val) {
            $field_errors['email'][] = 'This invitation is for ' . $invitation['invited_email'] . '. Please use that email.';
        } elseif (csu_campus_from_email($email_val) !== $assigned_campus) {
            $field_errors['email'][] = "This invitation is for the {$assigned_campus} Campus. Please use your @{$expected_domain} email address.";
        }

        if ($password === '') {
            $field_errors['password'][] = 'Password is required.';
        } else {
            foreach (validate_password_strength($password)['errors'] as $e) {
                $field_errors['password'][] = $e;
            }
        }
        if ($password_conf === '') {
            $field_errors['confirm_password'][] = 'Please re-enter your password.';
        } elseif ($password !== $password_conf) {
            $field_errors['confirm_password'][] = 'Passwords do not match.';
        }

        if (empty($field_errors)) {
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
                        $field_errors['admin_id'][] = 'This Admin ID is already registered.';
                    }
                    if (strcasecmp($existing['username'], $username_val) === 0) {
                        $field_errors['username'][] = 'This username is already taken.';
                    }
                    if (strcasecmp($existing['email'], $email_val) === 0) {
                        $field_errors['email'][] = 'This email address already has an admin account.';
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

                    // Audit log entry (the new moderator is both actor and target)
                    log_activity(
                        $pdo,
                        'moderator_onboarded',
                        'admin',
                        $new_admin_id,
                        "Moderator account '{$username_val}' ({$full_name}) registered via single-use invitation for CSU {$assigned_campus}.",
                        $new_admin_id
                    );

                    $pdo->commit();

                    flash_set('success', 'Your Moderator account has been created successfully! You can now sign in.');
                    header("Location: login.php");
                    exit();
                }
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('[GP Collective] admin register error: ' . $e->getMessage());
                $error_message = "We couldn't create your account. Please try again.";
            }
        }

        if (!empty($field_errors)) {
            $error_message = fix_fields_message(count($field_errors));
        }
    }
}
