<?php
declare(strict_types=1);

/**
 * admin/admins.php — Campus Store Staff & Administrator Accounts
 * ───────────────────────────────────────────────────────────────
 * Super Admin control panel for managing moderators & store managers,
 * role permissions, password resets, account activations, and
 * generating single-use moderator invite onboarding links.
 */

require_once __DIR__ . '/includes/auth_guard.php';

// Strict server-side role gate: Only Super Admins can access
require_role('super_admin');

$page_title  = 'Admin & Moderator Management';
$active_page = 'admins';

// Helper: Count currently active super_admins
$count_active_super_admins = static function(PDO $pdo): int {
    try {
        return (int) $pdo->query("SELECT COUNT(*) FROM admins WHERE role = 'super_admin' AND is_active = 1")->fetchColumn();
    } catch (PDOException $e) {
        return 0;
    }
};

// ── 1. POST: Process Create, Update, Reset Password, Status & Invites ────────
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
        $role         = whitelisted($_POST['role'] ?? 'moderator', ['super_admin', 'moderator', 'store_manager'], 'moderator');

        if (empty($admin_id_val) || empty($username) || empty($email) || empty($full_name) || empty($password)) {
            flash_set('error', 'All fields are required to create an admin account.', 'error');
            redirect('admins.php');
        }

        // Email domain verification
        $email_lower = strtolower($email);
        if (!str_ends_with($email_lower, '@carsu.edu.ph') && !str_ends_with($email_lower, '@csucc.edu.ph')) {
            flash_set('error', 'Please use an official CSU email address (@carsu.edu.ph or @csucc.edu.ph).', 'error');
            redirect('admins.php');
        }

        // Password length check
        if (strlen($password) < 8) {
            flash_set('error', 'Admin password must be at least 8 characters long.', 'error');
            redirect('admins.php');
        }

        try {
            // Uniqueness checks
            $chk = $pdo->prepare('SELECT id FROM admins WHERE admin_id = ? OR username = ? OR email = ? LIMIT 1');
            $chk->execute([$admin_id_val, $username, $email]);
            $exists = $chk->fetch();

            if ($exists) {
                flash_set('error', 'An administrator with that Admin ID, username, or email already exists.', 'error');
                redirect('admins.php');
            }

            $pw_hash = password_hash($password, PASSWORD_BCRYPT);
            $stmt = $pdo->prepare(
                'INSERT INTO admins (admin_id, username, email, password, full_name, campus, role, is_active, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, 1, CURRENT_TIMESTAMP)'
            );
            $stmt->execute([$admin_id_val, $username, $email, $pw_hash, $full_name, $campus, $role]);
            $new_id = (int) $pdo->lastInsertId();

            log_activity($pdo, 'admin_created', 'admin', $new_id, "Created admin account '{$username}' ({$full_name}) as {$role} for CSU {$campus}.");

            flash_set('success', "Administrator account for {$full_name} ({$username}) was created successfully.", 'success');
            redirect('admins.php');

        } catch (Exception $e) {
            error_log('[GP Collective] Admin creation error: ' . $e->getMessage());
            flash_set('error', 'Database error creating admin account.', 'error');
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
            if (!str_ends_with($email_lower, '@carsu.edu.ph') && !str_ends_with($email_lower, '@csucc.edu.ph')) {
                flash_set('error', 'Invited email must be an official CSU address (@carsu.edu.ph or @csucc.edu.ph).', 'error');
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
            flash_set('success', "Moderator invitation link generated! (Valid for {$hours} hours)", 'success');
            redirect('admins.php');

        } catch (Exception $e) {
            error_log('[GP Collective] Invite generation error: ' . $e->getMessage());
            flash_set('error', 'Database error generating invitation.', 'error');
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
                flash_set('success', 'Invitation link was successfully revoked and can no longer be used.', 'success');
            } catch (Exception $e) {
                flash_set('error', 'Database error revoking invitation.', 'error');
            }
        }
        redirect('admins.php');
    }

    // ── Action: Update Admin Details ──
    if ($action === 'update_admin') {
        $target_id = safe_id($_POST['admin_db_id'] ?? 0);
        $full_name = trim($_POST['full_name'] ?? '');
        $campus    = whitelisted($_POST['campus'] ?? 'Main', ['Main', 'Cabadbaran'], 'Main');
        $role      = whitelisted($_POST['role'] ?? 'moderator', ['super_admin', 'moderator', 'store_manager'], 'moderator');

        if ($target_id <= 0 || empty($full_name)) {
            flash_set('error', 'Valid admin record and full name are required.', 'error');
            redirect('admins.php');
        }

        try {
            $stmt = $pdo->prepare('SELECT id, username, role, is_active FROM admins WHERE id = ? LIMIT 1');
            $stmt->execute([$target_id]);
            $target_admin = $stmt->fetch();

            if (!$target_admin) {
                flash_set('error', 'Administrator record not found.', 'error');
                redirect('admins.php');
            }

            // Guard: Cannot downgrade the last active super_admin
            if ($target_admin['role'] === 'super_admin' && $role !== 'super_admin') {
                if ($count_active_super_admins($pdo) <= 1) {
                    flash_set('error', 'Protection Guard: Cannot downgrade the last active Super Admin in the system.', 'error');
                    redirect('admins.php');
                }
            }

            $stmt = $pdo->prepare('UPDATE admins SET full_name = ?, campus = ?, role = ? WHERE id = ?');
            $stmt->execute([$full_name, $campus, $role, $target_id]);

            log_activity($pdo, 'admin_updated', 'admin', $target_id, "Updated details for admin '{$target_admin['username']}' (Role: {$role}, Campus: {$campus}).");

            flash_set('success', "Administrator '{$target_admin['username']}' updated successfully.", 'success');
            redirect('admins.php');

        } catch (Exception $e) {
            error_log('[GP Collective] Admin update error: ' . $e->getMessage());
            flash_set('error', 'Database error updating admin.', 'error');
            redirect('admins.php');
        }
    }

    // ── Action: Reset Admin Password ──
    if ($action === 'reset_password') {
        $target_id = safe_id($_POST['admin_db_id'] ?? 0);
        $new_pwd   = $_POST['new_password'] ?? '';

        if ($target_id <= 0 || strlen($new_pwd) < 8) {
            flash_set('error', 'Password reset requires a valid admin record and at least 8 characters.', 'error');
            redirect('admins.php');
        }

        try {
            $stmt = $pdo->prepare('SELECT username FROM admins WHERE id = ? LIMIT 1');
            $stmt->execute([$target_id]);
            $u_row = $stmt->fetch();

            if (!$u_row) {
                flash_set('error', 'Admin not found.', 'error');
                redirect('admins.php');
            }

            $new_hash = password_hash($new_pwd, PASSWORD_BCRYPT);
            $upd = $pdo->prepare('UPDATE admins SET password = ? WHERE id = ?');
            $upd->execute([$new_hash, $target_id]);

            log_activity($pdo, 'admin_password_reset', 'admin', $target_id, "Administrative password reset performed for '{$u_row['username']}'.");

            flash_set('success', "Password for administrator '{$u_row['username']}' was reset successfully.", 'success');
            redirect('admins.php');

        } catch (Exception $e) {
            error_log('[GP Collective] Admin password reset error: ' . $e->getMessage());
            flash_set('error', 'Database error resetting password.', 'error');
            redirect('admins.php');
        }
    }

    // ── Action: Toggle Active Status (Deactivate / Reactivate) ──
    if ($action === 'toggle_active') {
        $target_id = safe_id($_POST['admin_db_id'] ?? 0);

        // Security: Admins cannot deactivate themselves
        if ($target_id === (int)$_SESSION['admin_id']) {
            flash_set('error', 'Self-lockout guard: You cannot deactivate your own account.', 'error');
            redirect('admins.php');
        }

        try {
            $stmt = $pdo->prepare('SELECT username, role, is_active FROM admins WHERE id = ? LIMIT 1');
            $stmt->execute([$target_id]);
            $target = $stmt->fetch();

            if (!$target) {
                flash_set('error', 'Administrator not found.', 'error');
                redirect('admins.php');
            }

            $current_active = (int)$target['is_active'];
            $new_active     = $current_active === 1 ? 0 : 1;

            // Guard: Cannot deactivate the last active super_admin
            if ($new_active === 0 && $target['role'] === 'super_admin') {
                if ($count_active_super_admins($pdo) <= 1) {
                    flash_set('error', 'Protection Guard: Cannot deactivate the system\'s sole active Super Administrator.', 'error');
                    redirect('admins.php');
                }
            }

            $upd = $pdo->prepare('UPDATE admins SET is_active = ? WHERE id = ?');
            $upd->execute([$new_active, $target_id]);

            $label   = $new_active === 1 ? 'activated' : 'deactivated';
            $log_act = $new_active === 1 ? 'admin_reactivated' : 'admin_deactivated';

            log_activity($pdo, $log_act, 'admin', $target_id, "Administrator '{$target['username']}' account was {$label}.");

            flash_set('success', "Administrator '{$target['username']}' has been {$label}.", 'success');
            redirect('admins.php');

        } catch (Exception $e) {
            error_log('[GP Collective] Admin status toggle error: ' . $e->getMessage());
            flash_set('error', 'Database error updating status.', 'error');
            redirect('admins.php');
        }
    }
}

// ── 2. Fetch Administrators & Invitations ────────────────────────────────────
try {
    $res = $pdo->query(
        'SELECT a.*,
                (SELECT COUNT(*) FROM admin_activity_log WHERE admin_id = a.id) AS action_count
         FROM admins a
         ORDER BY a.role DESC, a.created_at ASC'
    );
    $admins_list = $res ? $res->fetchAll() : [];

    // Fetch Invitations
    $inv_res = $pdo->query('
        SELECT i.*, 
               creator.full_name AS creator_name,
               used_admin.username AS used_username,
               used_admin.full_name AS used_fullname
        FROM admin_invitations i
        LEFT JOIN admins creator ON i.created_by = creator.id
        LEFT JOIN admins used_admin ON i.used_by = used_admin.id
        ORDER BY i.created_at DESC
        LIMIT 25
    ');
    $invitations_list = $inv_res ? $inv_res->fetchAll() : [];
} catch (PDOException $e) {
    error_log('[GP Collective] Admins/invitations fetch error: ' . $e->getMessage());
    $admins_list = [];
    $invitations_list = [];
}

// Base invite URL calculation
$protocol   = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://';
$host       = $_SERVER['HTTP_HOST'] ?? 'localhost';
$script_dir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME']));
$app_root   = dirname($script_dir);
if ($app_root === '/' || $app_root === '\\') {
    $app_root = '';
}
$base_invite_url = $protocol . $host . $app_root . '/admin/register.php?invite=';

$newly_created_token = $_SESSION['new_invite_token'] ?? null;
unset($_SESSION['new_invite_token']);

$edit_id    = safe_id($_GET['edit'] ?? null);
$admin_edit = null;
if ($edit_id > 0) {
    try {
        $e_stmt = $pdo->prepare('SELECT * FROM admins WHERE id = ? LIMIT 1');
        $e_stmt->execute([$edit_id]);
        $admin_edit = $e_stmt->fetch();
    } catch (PDOException $e) {
        error_log('[GP Collective] Edit admin fetch error: ' . $e->getMessage());
        $admin_edit = null;
    }
}

require_once __DIR__ . '/includes/views/header.php';
?>

<!-- ── Newly Created Invite Link Banner ── -->
<?php if ($newly_created_token): ?>
    <div class="card" style="margin-bottom: 24px; border: 2px solid var(--color-success); background: linear-gradient(135deg, rgba(16,185,129,0.08) 0%, rgba(5,150,105,0.03) 100%);">
        <div class="card__body" style="padding: 20px;">
            <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 8px;">
                <div style="display: flex; align-items: center; gap: 8px;">
                    <span style="display: inline-flex; width: 28px; height: 28px; background: var(--color-success); color: #fff; border-radius: 50%; align-items: center; justify-content: center; font-size: 14px;">
                        ✓
                    </span>
                    <strong style="font-size: 1.05rem; color: #065f46;">Moderator Invitation Link Created!</strong>
                </div>
                <span class="badge badge--success">Single-Use Token</span>
            </div>
            <p style="font-size: 0.88rem; color: #047857; margin-bottom: 12px;">
                Send this private onboarding link to the person via Messenger, Teams, or email. Once they register, the link will automatically expire.
            </p>
            <div style="display: flex; gap: 10px; align-items: center;">
                <input type="text" id="newlyCreatedInviteLink" class="form-control" readonly value="<?= e($base_invite_url . $newly_created_token) ?>" style="font-family: monospace; font-size: 0.88rem; background: #fff; font-weight: 600; color: #1e293b;">
                <button type="button" class="btn btn--primary" onclick="copyInviteLink('newlyCreatedInviteLink', this)" style="white-space: nowrap;">
                    📋 Copy Link
                </button>
            </div>
        </div>
    </div>
<?php endif; ?>

<div style="display: grid; grid-template-columns: 1fr 380px; gap: 24px; align-items: start;">

    <!-- ── Left Column: Directory & Invitations ── -->
    <div>
        <!-- 1. Administrators Directory -->
        <div class="card">
            <div class="card__header">
                <div>
                    <h3 class="card__title">System Administrators</h3>
                    <p class="card__subtitle"><?= count($admins_list) ?> authorized campus store staff members</p>
                </div>
                <a href="activity_log.php" class="btn btn--outline btn--sm">View Audit Trail</a>
            </div>

            <div class="table-wrapper">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Administrator</th>
                            <th>Admin ID</th>
                            <th>Campus</th>
                            <th>Role</th>
                            <th>Status</th>
                            <th>Last Login</th>
                            <th style="text-align: right;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($admins_list as $a): ?>
                            <?php
                            $is_self = ((int)$a['id'] === (int)$_SESSION['admin_id']);
                            $is_act  = (int)$a['is_active'] === 1;
                            ?>
                            <tr style="<?= !$is_act ? 'opacity: 0.65; background-color: var(--color-bg-subtle);' : '' ?>">
                                <td>
                                    <div>
                                        <strong><?= e($a['full_name']) ?></strong>
                                        <?php if ($is_self): ?>
                                            <span class="badge badge--primary" style="font-size: 0.65rem; margin-left: 4px;">You</span>
                                        <?php endif; ?>
                                    </div>
                                    <div style="font-size: 0.78rem; color: var(--color-text-muted);">
                                        <?= e($a['username']) ?> &bull; <a href="mailto:<?= e($a['email']) ?>"><?= e($a['email']) ?></a>
                                    </div>
                                </td>

                                <td>
                                    <span class="table-code"><?= e($a['admin_id']) ?></span>
                                </td>

                                <td><?= campus_badge($a['campus']) ?></td>

                                <td><?= role_badge($a['role']) ?></td>

                                <td>
                                    <?php if ($is_act): ?>
                                        <span class="badge badge--success">Active</span>
                                    <?php else: ?>
                                        <span class="badge badge--danger">Deactivated</span>
                                    <?php endif; ?>
                                </td>

                                <td>
                                    <?php if (!empty($a['last_login'])): ?>
                                        <span title="<?= e($a['last_login']) ?>"><?= time_ago($a['last_login']) ?></span>
                                    <?php else: ?>
                                        <span style="color: var(--color-text-muted); font-size: 0.82rem;">Never</span>
                                    <?php endif; ?>
                                </td>

                                <td style="text-align: right;">
                                    <div style="display: inline-flex; gap: 6px;">
                                        <a href="admins.php?edit=<?= (int)$a['id'] ?>" class="btn btn--outline btn--sm">
                                            Edit
                                        </a>

                                        <!-- Deactivate / Activate Button (disabled for self) -->
                                        <?php if (!$is_self): ?>
                                            <form method="POST" action="admins.php" style="display: inline;" onsubmit="return confirm('<?= $is_act ? 'Deactivate ' . e($a['username']) . '? They will be barred from signing in.' : 'Reactivate ' . e($a['username']) . '?' ?>');">
                                                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                                                <input type="hidden" name="action" value="toggle_active">
                                                <input type="hidden" name="admin_db_id" value="<?= (int)$a['id'] ?>">

                                                <?php if ($is_act): ?>
                                                    <button type="submit" class="btn btn--outline btn--sm" style="color: var(--color-danger);" title="Deactivate account">
                                                        Disable
                                                    </button>
                                                <?php else: ?>
                                                    <button type="submit" class="btn btn--outline btn--sm" style="color: var(--color-success);" title="Reactivate account">
                                                        Enable
                                                    </button>
                                                <?php endif; ?>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- 2. Moderator Invitation Links -->
        <div class="card" style="margin-top: 24px;">
            <div class="card__header">
                <div>
                    <h3 class="card__title">Moderator Invitation Links</h3>
                    <p class="card__subtitle">Single-use, time-limited onboarding links for incoming staff</p>
                </div>
            </div>

            <div class="table-wrapper">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Link / Target</th>
                            <th>Scope</th>
                            <th>Status</th>
                            <th>Expires</th>
                            <th style="text-align: right;">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($invitations_list)): ?>
                            <tr>
                                <td colspan="5" style="text-align: center; color: var(--color-text-muted); padding: 32px 16px;">
                                    No invitation links generated yet. Use the form on the right to invite a new Moderator.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($invitations_list as $inv): ?>
                                <?php
                                $is_used    = !empty($inv['used_at']);
                                $is_expired = !$is_used && (strtotime($inv['expires_at']) < time());
                                $is_pending = !$is_used && !$is_expired;
                                $full_link  = $base_invite_url . $inv['token'];
                                $input_id   = 'inv_' . (int)$inv['id'];
                                ?>
                                <tr>
                                    <td>
                                        <div style="font-weight: 600; font-size: 0.88rem;">
                                            <?= !empty($inv['invited_email']) ? e($inv['invited_email']) : 'Open to Any CSU Staff' ?>
                                        </div>
                                        <div style="font-family: monospace; font-size: 0.75rem; color: var(--color-text-muted);">
                                            <?= substr($inv['token'], 0, 16) ?>...
                                        </div>
                                        <input type="hidden" id="<?= $input_id ?>" value="<?= e($full_link) ?>">
                                    </td>

                                    <td>
                                        <?= campus_badge($inv['campus']) ?>
                                        <span class="badge badge--warning" style="margin-left: 4px;">Moderator</span>
                                    </td>

                                    <td>
                                        <?php if ($is_used): ?>
                                            <span class="badge badge--neutral" title="Used by <?= e($inv['used_username'] ?? 'Staff') ?>">
                                                ✓ Used by <?= e($inv['used_username'] ?? 'Account') ?>
                                            </span>
                                        <?php elseif ($is_expired): ?>
                                            <span class="badge badge--danger">Expired</span>
                                        <?php else: ?>
                                            <span class="badge badge--success">Active &bull; Ready</span>
                                        <?php endif; ?>
                                    </td>

                                    <td>
                                        <span style="font-size: 0.82rem; color: var(--color-text-muted);" title="<?= e($inv['expires_at']) ?>">
                                            <?= $is_pending ? 'in ' . time_ago($inv['expires_at']) : date('M d, Y', strtotime($inv['expires_at'])) ?>
                                        </span>
                                    </td>

                                    <td style="text-align: right;">
                                        <div style="display: inline-flex; gap: 6px;">
                                            <?php if ($is_pending): ?>
                                                <button type="button" class="btn btn--outline btn--sm" onclick="copyInviteLink('<?= $input_id ?>', this)" title="Copy link to clipboard">
                                                    Copy Link
                                                </button>
                                                <form method="POST" action="admins.php" style="display: inline;" onsubmit="return confirm('Revoke this invitation link? It will become invalid immediately.');">
                                                    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                                                    <input type="hidden" name="action" value="revoke_invite">
                                                    <input type="hidden" name="invite_id" value="<?= (int)$inv['id'] ?>">
                                                    <button type="submit" class="btn btn--outline btn--sm" style="color: var(--color-danger);" title="Revoke invite">
                                                        Revoke
                                                    </button>
                                                </form>
                                            <?php else: ?>
                                                <span style="color: var(--color-text-muted); font-size: 0.8rem;">—</span>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- ── Right Column: Invite / Edit Admin Form & Password Reset ── -->
    <div>
        <?php if ($admin_edit): ?>
            <!-- Edit Existing Admin Account Form -->
            <div class="card" style="margin-bottom: 24px;">
                <div class="card__header">
                    <h3 class="card__title">Edit Staff Account</h3>
                    <a href="admins.php" class="btn btn--outline btn--sm">Cancel</a>
                </div>
                <div class="card__body">
                    <form method="POST" action="admins.php">
                        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                        <input type="hidden" name="action" value="update_admin">
                        <input type="hidden" name="admin_db_id" value="<?= (int)$admin_edit['id'] ?>">

                        <div style="margin-bottom: 16px; padding: 12px; background-color: var(--color-bg-subtle); border-radius: var(--radius-md);">
                            <div style="font-weight: 700; font-size: 0.95rem;"><?= e($admin_edit['username']) ?> (<?= e($admin_edit['admin_id']) ?>)</div>
                            <div style="font-size: 0.8rem; color: var(--color-text-muted);"><?= e($admin_edit['email']) ?></div>
                        </div>

                        <div class="form-group">
                            <label for="full_name" class="form-label">Full Name <span style="color: var(--color-danger);">*</span></label>
                            <input type="text" name="full_name" id="full_name" class="form-control" required placeholder="e.g. Maria Santos" value="<?= e($admin_edit['full_name'] ?? '') ?>">
                        </div>

                        <div class="form-group">
                            <label for="campus" class="form-label">Assigned Campus</label>
                            <select name="campus" id="campus" class="form-select">
                                <option value="Main" <?= ($admin_edit['campus'] ?? 'Main') === 'Main' ? 'selected' : '' ?>>CSU Main Campus</option>
                                <option value="Cabadbaran" <?= ($admin_edit['campus'] ?? '') === 'Cabadbaran' ? 'selected' : '' ?>>CSU Cabadbaran Campus</option>
                            </select>
                        </div>

                        <div class="form-group">
                            <label for="role" class="form-label">System Role</label>
                            <select name="role" id="role" class="form-select">
                                <option value="moderator" <?= in_array($admin_edit['role'] ?? 'moderator', ['moderator', 'store_manager'], true) ? 'selected' : '' ?>>Moderator (Campus Scoped)</option>
                                <option value="super_admin" <?= ($admin_edit['role'] ?? '') === 'super_admin' ? 'selected' : '' ?>>Super Administrator (Full System Root)</option>
                            </select>
                            <div class="form-hint">Super Admins can manage other staff and system configurations. Moderators manage day-to-day operations.</div>
                        </div>

                        <button type="submit" class="btn btn--primary" style="width: 100%;">
                            Save Staff Changes
                        </button>
                    </form>
                </div>
            </div>

            <!-- Password Reset Box (Shown when editing an admin) -->
            <div class="card">
                <div class="card__header">
                    <h3 class="card__title">Reset Password</h3>
                </div>
                <div class="card__body">
                    <form method="POST" action="admins.php">
                        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                        <input type="hidden" name="action" value="reset_password">
                        <input type="hidden" name="admin_db_id" value="<?= (int)$admin_edit['id'] ?>">

                        <div class="form-group">
                            <label for="new_password" class="form-label">New Password</label>
                            <input type="password" name="new_password" id="new_password" class="form-control" required placeholder="At least 8 characters">
                        </div>

                        <button type="submit" class="btn btn--outline" style="width: 100%; color: var(--color-warning);">
                            Set New Password
                        </button>
                    </form>
                </div>
            </div>

        <?php else: ?>
            <!-- 1. Generate Invite Link Card (Recommended Modern Flow) -->
            <div class="card" style="margin-bottom: 24px; border-top: 3px solid var(--color-primary);">
                <div class="card__header">
                    <div>
                        <h3 class="card__title">Invite Moderator</h3>
                        <p class="card__subtitle">Create a private single-use registration link</p>
                    </div>
                </div>
                <div class="card__body">
                    <form method="POST" action="admins.php">
                        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                        <input type="hidden" name="action" value="create_invite">
                        <input type="hidden" name="role" value="moderator">

                        <div class="form-group">
                            <label for="inv_campus" class="form-label">Assigned Campus <span style="color: var(--color-danger);">*</span></label>
                            <select name="campus" id="inv_campus" class="form-select">
                                <option value="Main">CSU Main Campus</option>
                                <option value="Cabadbaran">CSU Cabadbaran Campus</option>
                            </select>
                        </div>

                        <div class="form-group">
                            <label for="inv_email" class="form-label">Designated Email <small style="color: var(--color-text-muted);">(Optional)</small></label>
                            <input type="email" name="invited_email" id="inv_email" class="form-control" placeholder="staff@carsu.edu.ph">
                            <div class="form-hint">Leave blank to allow any staff with official CSU email to use the link.</div>
                        </div>

                        <div class="form-group">
                            <label for="inv_expiry" class="form-label">Link Expiration</label>
                            <select name="expiry_hours" id="inv_expiry" class="form-select">
                                <option value="24">Expires in 24 Hours</option>
                                <option value="48" selected>Expires in 48 Hours (Recommended)</option>
                                <option value="168">Expires in 7 Days</option>
                            </select>
                        </div>

                        <button type="submit" class="btn btn--primary" style="width: 100%;">
                            🔗 Generate Invite Link
                        </button>
                    </form>
                </div>
            </div>

            <!-- 2. Manual Direct Admin Creation (Accordion / Collapsible) -->
            <details class="card" style="margin-bottom: 24px;">
                <summary style="padding: 16px 20px; font-weight: 700; cursor: pointer; color: var(--color-text); list-style: none; display: flex; justify-content: space-between; align-items: center;">
                    <span>Direct Account Creation</span>
                    <span style="font-size: 0.8rem; font-weight: 500; color: var(--color-text-muted);">Manual setup ▼</span>
                </summary>
                <div class="card__body" style="padding-top: 0;">
                    <p style="font-size: 0.82rem; color: var(--color-text-muted); margin-bottom: 16px;">
                        Use this if you prefer to set up a username and initial password directly for a staff member.
                    </p>
                    <form method="POST" action="admins.php">
                        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                        <input type="hidden" name="action" value="create_admin">

                        <div class="form-group">
                            <label for="admin_id" class="form-label">Admin ID <span style="color: var(--color-danger);">*</span></label>
                            <input type="text" name="admin_id" id="admin_id" class="form-control" required placeholder="ADM-1001 or 0000-0000">
                        </div>

                        <div class="form-group">
                            <label for="username" class="form-label">Username <span style="color: var(--color-danger);">*</span></label>
                            <input type="text" name="username" id="username" class="form-control" required placeholder="e.g. jdelacruz_admin">
                        </div>

                        <div class="form-group">
                            <label for="email" class="form-label">Official CSU Email <span style="color: var(--color-danger);">*</span></label>
                            <input type="email" name="email" id="email" class="form-control" required placeholder="user@carsu.edu.ph">
                        </div>

                        <div class="form-group">
                            <label for="full_name" class="form-label">Full Name <span style="color: var(--color-danger);">*</span></label>
                            <input type="text" name="full_name" id="full_name" class="form-control" required placeholder="e.g. Maria Santos">
                        </div>

                        <div class="form-group">
                            <label for="campus_dir" class="form-label">Assigned Campus</label>
                            <select name="campus" id="campus_dir" class="form-select">
                                <option value="Main">CSU Main Campus</option>
                                <option value="Cabadbaran">CSU Cabadbaran Campus</option>
                            </select>
                        </div>

                        <div class="form-group">
                            <label for="role_dir" class="form-label">System Role</label>
                            <select name="role" id="role_dir" class="form-select">
                                <option value="moderator">Moderator (Campus Scoped)</option>
                                <option value="super_admin">Super Administrator (Full System Root)</option>
                            </select>
                        </div>

                        <div class="form-group">
                            <label for="password" class="form-label">Initial Password <span style="color: var(--color-danger);">*</span></label>
                            <input type="password" name="password" id="password" class="form-control" required placeholder="Minimum 8 characters">
                        </div>

                        <button type="submit" class="btn btn--outline" style="width: 100%;">
                            Create Account Manually
                        </button>
                    </form>
                </div>
            </details>
        <?php endif; ?>
    </div>

</div>

<script>
function copyInviteLink(inputId, btn) {
    const input = document.getElementById(inputId);
    if (!input) return;
    const originalText = btn.innerHTML;

    if (navigator.clipboard && window.isSecureContext) {
        navigator.clipboard.writeText(input.value).then(() => {
            btn.innerHTML = '✓ Copied!';
            setTimeout(() => { btn.innerHTML = originalText; }, 2500);
        }).catch(() => {
            fallbackCopy(input, btn, originalText);
        });
    } else {
        fallbackCopy(input, btn, originalText);
    }
}

function fallbackCopy(input, btn, originalText) {
    input.focus();
    input.select();
    try {
        document.execCommand('copy');
        btn.innerHTML = '✓ Copied!';
    } catch (err) {
        btn.innerHTML = 'Press Ctrl+C';
    }
    setTimeout(() => { btn.innerHTML = originalText; }, 2500);
}
</script>

<?php
require_once __DIR__ . '/includes/views/footer.php';
?>
