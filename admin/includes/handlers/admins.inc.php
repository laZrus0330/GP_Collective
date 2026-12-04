<?php
declare(strict_types=1);

/**
 * admin/includes/handlers/admins.inc.php — Admin account create, update, password reset, status and invite actions
 * ─────────────────────────────────────────────────────────────────────────────
 * POST actions for admin/admins.php (moved verbatim from the page; see docs/STRUCTURE.md §2).
 * Included by the page after auth_guard.php, in the page's scope, so it sees
 * $pdo, $current_admin and any variables the page set before the include.
 */

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    csrf_check();

    $action = trim($_POST['action'] ?? '');

    // ── Action: Create Admin Account (Direct Manual) ──
    if ($action === 'create_admin') {
        $admin_id_val = trim($_POST['admin_id'] ?? '');
        $username     = trim($_POST['username'] ?? '');
        $email        = trim($_POST['email'] ?? '');
        $full_name    = trim($_POST['full_name'] ?? '');
        $password     = $_POST['password'] ?? '';
        $campus       = whitelisted($_POST['campus'] ?? 'Main', ['Main', 'Cabadbaran'], 'Main');
        $role         = whitelisted($_POST['role'] ?? 'moderator', ['super_admin', 'moderator'], 'moderator');

        // Every problem goes under its own field (handbook §3.3).
        $create_old = [
            'admin_id' => $admin_id_val, 'username' => $username, 'email' => $email,
            'full_name' => $full_name, 'campus' => $campus, 'role' => $role,
        ];
        $create_fail = static function (array $errors) use ($create_old): never {
            form_state_set('admin_create', $errors, $create_old);
            flash_set('error', fix_fields_message(count($errors)));
            redirect('admins.php');
        };

        $errors = [];
        foreach (validate_admin_id($admin_id_val)['errors'] as $e) {
            $errors['admin_id'][] = $e;
        }
        foreach (validate_admin_username($username)['errors'] as $e) {
            $errors['username'][] = $e;
        }
        if ($email === '') {
            $errors['email'][] = 'Email is required.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'][] = 'Please enter a valid email address.';
        } elseif (!is_csu_email_domain($email)) {
            $errors['email'][] = 'Please use an official CSU email address (@carsu.edu.ph or @csucc.edu.ph).';
        }
        if ($full_name === '') {
            $errors['full_name'][] = 'Full name is required.';
        }
        if ($password === '') {
            $errors['password'][] = 'Password is required.';
        } else {
            foreach (validate_password_strength($password)['errors'] as $e) {
                $errors['password'][] = $e;
            }
        }
        if (!empty($errors)) {
            $create_fail($errors);
        }

        try {
            // Uniqueness checks, reported on the field that clashes
            $chk = $pdo->prepare('SELECT admin_id, username, email FROM admins WHERE admin_id = ? OR username = ? OR email = ?');
            $chk->execute([$admin_id_val, $username, $email]);
            foreach ($chk->fetchAll() as $row) {
                if (strcasecmp((string) $row['admin_id'], $admin_id_val) === 0) {
                    $errors['admin_id'] = ['This Admin ID is already registered.'];
                }
                if (strcasecmp((string) $row['username'], $username) === 0) {
                    $errors['username'] = ['This username is already taken.'];
                }
                if (strcasecmp((string) $row['email'], $email) === 0) {
                    $errors['email'] = ['This email address already has an admin account.'];
                }
            }
            if (!empty($errors)) {
                $create_fail($errors);
            }

            $pw_hash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare(
                'INSERT INTO admins (admin_id, username, email, password, full_name, campus, role, is_active, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, 1, CURRENT_TIMESTAMP)'
            );
            $stmt->execute([$admin_id_val, $username, $email, $pw_hash, $full_name, $campus, $role]);
            $new_id = (int) $pdo->lastInsertId();

            log_activity($pdo, 'admin_created', 'admin', $new_id, "Created admin account '{$username}' ({$full_name}) as {$role} for CSU {$campus}.");

            flash_set('success', "Administrator account for {$full_name} ({$username}) was created successfully.");
            redirect('admins.php');

        } catch (Exception $e) {
            error_log('[GP Collective] Admin creation error: ' . $e->getMessage());
            flash_set('error', "We couldn't create the admin account. Please try again.");
            redirect('admins.php');
        }
    }

    // ── Action: Generate Moderator Invite Link ──
    if ($action === 'create_invite') {
        $campus = whitelisted($_POST['campus'] ?? 'Main', ['Main', 'Cabadbaran'], 'Main');
        $role   = whitelisted($_POST['role'] ?? 'moderator', ['moderator'], 'moderator');
        $email  = trim($_POST['invited_email'] ?? '');
        $hours  = (int)($_POST['expiry_hours'] ?? 48);
        if ($hours < 1 || $hours > 168) {
            $hours = 48;
        }

        if (!empty($email)) {
            $email_lower = strtolower($email);
            if (!filter_var($email_lower, FILTER_VALIDATE_EMAIL) || !is_csu_email_domain($email_lower)) {
                form_state_set('admin_invite',
                    ['invited_email' => ['Please use an official CSU email address (@carsu.edu.ph or @csucc.edu.ph).']],
                    ['invited_email' => $email, 'campus' => $campus, 'expiry_hours' => $hours]);
                flash_set('error', fix_fields_message(1));
                redirect('admins.php');
            }
            $target_email = $email_lower;
        } else {
            $target_email = null;
        }

        try {
            $token      = bin2hex(random_bytes(32));
            $creator_id = (int)($_SESSION['admin_id'] ?? 0);
            $expires_at = date('Y-m-d H:i:s', time() + ($hours * 3600));

            $stmt = $pdo->prepare('
                INSERT INTO admin_invitations (token, campus, role, invited_email, created_by, expires_at)
                VALUES (?, ?, ?, ?, ?, ?)
            ');
            $stmt->execute([$token, $campus, $role, $target_email, $creator_id, $expires_at]);
            $inv_id = (int) $pdo->lastInsertId();

            log_activity($pdo, 'invite_generated', 'admin', $inv_id, "Generated moderator invite link for CSU {$campus} (expires {$expires_at}).");

            $_SESSION['new_invite_token'] = $token;
            flash_set('success', "Moderator invitation link generated! (Valid for {$hours} hours)");
            redirect('admins.php');

        } catch (Exception $e) {
            error_log('[GP Collective] Invite generation error: ' . $e->getMessage());
            flash_set('error', "We couldn't create the invite link. Please try again.");
            redirect('admins.php');
        }
    }

    // ── Action: Revoke Unused Invite Link ──
    if ($action === 'revoke_invite') {
        $inv_id = safe_id($_POST['invite_id'] ?? 0);
        if ($inv_id > 0) {
            try {
                $stmt = $pdo->prepare('DELETE FROM admin_invitations WHERE id = ? AND used_at IS NULL');
                $stmt->execute([$inv_id]);

                log_activity($pdo, 'invite_revoked', 'admin', $inv_id, "Revoked unused invitation token ID #{$inv_id}.");
                flash_set('success', 'Invitation link was successfully revoked and can no longer be used.');
            } catch (Exception $e) {
                flash_set('error', "We couldn't revoke the invite link. Please try again.");
            }
        }
        redirect('admins.php');
    }

    // ── Action: Update Admin Details ──
    if ($action === 'update_admin') {
        $target_id = safe_id($_POST['admin_db_id'] ?? 0);
        $full_name = trim($_POST['full_name'] ?? '');
        $campus    = whitelisted($_POST['campus'] ?? 'Main', ['Main', 'Cabadbaran'], 'Main');
        $role      = whitelisted($_POST['role'] ?? 'moderator', ['super_admin', 'moderator'], 'moderator');

        if ($target_id <= 0) {
            flash_set('error', 'That admin account no longer exists. It may have been deleted.');
            redirect('admins.php');
        }
        if ($full_name === '') {
            form_state_set('admin_edit', ['full_name' => ['Full name is required.']],
                ['full_name' => $full_name, 'campus' => $campus, 'role' => $role]);
            flash_set('error', fix_fields_message(1));
            redirect('admins.php?edit=' . $target_id);
        }

        try {
            $stmt = $pdo->prepare('SELECT id, username, role, is_active FROM admins WHERE id = ? LIMIT 1');
            $stmt->execute([$target_id]);
            $target_admin = $stmt->fetch();

            if (!$target_admin) {
                flash_set('error', 'That admin account no longer exists. It may have been deleted.');
                redirect('admins.php');
            }

            // Guard: Cannot downgrade the last active super_admin
            if ($target_admin['role'] === 'super_admin' && $role !== 'super_admin') {
                if ($count_active_super_admins($pdo) <= 1) {
                    flash_set('error', "You can't change the role of the only active Super Admin. Make another admin a Super Admin first.");
                    redirect('admins.php');
                }
            }

            $stmt = $pdo->prepare('UPDATE admins SET full_name = ?, campus = ?, role = ? WHERE id = ?');
            $stmt->execute([$full_name, $campus, $role, $target_id]);

            log_activity($pdo, 'admin_updated', 'admin', $target_id, "Updated details for admin '{$target_admin['username']}' (Role: {$role}, Campus: {$campus}).");

            flash_set('success', "Administrator '{$target_admin['username']}' updated successfully.");
            redirect('admins.php');

        } catch (Exception $e) {
            error_log('[GP Collective] Admin update error: ' . $e->getMessage());
            flash_set('error', "We couldn't save the admin account. Please try again.");
            redirect('admins.php');
        }
    }

    // ── Action: Reset Admin Password ──
    if ($action === 'reset_password') {
        $target_id = safe_id($_POST['admin_db_id'] ?? 0);
        $new_pwd   = $_POST['new_password'] ?? '';

        if ($target_id <= 0) {
            flash_set('error', 'That admin account no longer exists. It may have been deleted.');
            redirect('admins.php');
        }
        $pwd_errors = ($new_pwd === '')
            ? ['Please enter a new password.']
            : validate_password_strength($new_pwd)['errors'];
        if (!empty($pwd_errors)) {
            form_state_set('admin_reset', ['new_password' => $pwd_errors]);
            flash_set('error', fix_fields_message(1));
            redirect('admins.php?edit=' . $target_id);
        }

        try {
            $stmt = $pdo->prepare('SELECT username FROM admins WHERE id = ? LIMIT 1');
            $stmt->execute([$target_id]);
            $u_row = $stmt->fetch();

            if (!$u_row) {
                flash_set('error', 'That admin account no longer exists. It may have been deleted.');
                redirect('admins.php');
            }

            $new_hash = password_hash($new_pwd, PASSWORD_DEFAULT);
            $upd = $pdo->prepare('UPDATE admins SET password = ? WHERE id = ?');
            $upd->execute([$new_hash, $target_id]);

            log_activity($pdo, 'admin_password_reset', 'admin', $target_id, "Administrative password reset performed for '{$u_row['username']}'.");

            flash_set('success', "Password for administrator '{$u_row['username']}' was reset successfully.");
            redirect('admins.php');

        } catch (Exception $e) {
            error_log('[GP Collective] Admin password reset error: ' . $e->getMessage());
            flash_set('error', "We couldn't reset the password. Please try again.");
            redirect('admins.php');
        }
    }

    // ── Action: Toggle Active Status (Deactivate / Reactivate) ──
    if ($action === 'toggle_active') {
        $target_id = safe_id($_POST['admin_db_id'] ?? 0);

        // Security: Admins cannot deactivate themselves
        if ($target_id === (int)$_SESSION['admin_id']) {
            flash_set('error', "You can't deactivate your own account.");
            redirect('admins.php');
        }

        try {
            $stmt = $pdo->prepare('SELECT username, role, is_active FROM admins WHERE id = ? LIMIT 1');
            $stmt->execute([$target_id]);
            $target = $stmt->fetch();

            if (!$target) {
                flash_set('error', 'That admin account no longer exists. It may have been deleted.');
                redirect('admins.php');
            }

            $current_active = (int)$target['is_active'];
            $new_active     = $current_active === 1 ? 0 : 1;

            // Guard: Cannot deactivate the last active super_admin
            if ($new_active === 0 && $target['role'] === 'super_admin') {
                if ($count_active_super_admins($pdo) <= 1) {
                    flash_set('error', "You can't deactivate the only active Super Admin. Make another admin a Super Admin first.");
                    redirect('admins.php');
                }
            }

            $upd = $pdo->prepare('UPDATE admins SET is_active = ? WHERE id = ?');
            $upd->execute([$new_active, $target_id]);

            $label   = $new_active === 1 ? 'activated' : 'deactivated';
            $log_act = $new_active === 1 ? 'admin_reactivated' : 'admin_deactivated';

            log_activity($pdo, $log_act, 'admin', $target_id, "Administrator '{$target['username']}' account was {$label}.");

            flash_set('success', "Administrator '{$target['username']}' has been {$label}.");
            redirect('admins.php');

        } catch (Exception $e) {
            error_log('[GP Collective] Admin status toggle error: ' . $e->getMessage());
            flash_set('error', "We couldn't change the account status. Please try again.");
            redirect('admins.php');
        }
    }
}
