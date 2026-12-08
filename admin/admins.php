<?php
declare(strict_types=1);

/**
 * admin/admins.php — Campus Store Staff & Administrator Accounts
 * ───────────────────────────────────────────────────────────────
 * Admin control panel for managing moderators & store managers,
 * role permissions, password resets, account activations, and
 * generating single-use moderator invite onboarding links.
 */

require_once __DIR__ . '/includes/auth_guard.php';
require_once __DIR__ . '/../includes/services/validators.php';

// Strict server-side role gate: only Admins (role super_admin) can access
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
require_once __DIR__ . '/includes/handlers/admins.inc.php';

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
    <div class="card admins-card-margin-bottom-border">
        <div class="card__body admins-card-body-padding">
            <div class="admins-div-display-align-items">
                <div class="admins-div-display-align-items-2">
                    <span class="admins-span-display-width">
                        ✓
                    </span>
                    <strong class="admins-strong-font-size-color">Moderator Invitation Link Created!</strong>
                </div>
                <span class="badge badge--success">Single-Use Token</span>
            </div>
            <p class="admins-p-font-size-color">
                Send this private onboarding link to the person via Messenger, Teams, or email. Once they register, the link will automatically expire.
            </p>
            <div class="admins-div-display-gap">
                <input type="text" id="newlyCreatedInviteLink" class="form-control admins-newlycreatedinvitelink-font-family-font-size" readonly value="<?= e($base_invite_url . $newly_created_token) ?>">
                <button type="button" class="btn btn--primary admins-btn-white-space" onclick="copyInviteLink('newlyCreatedInviteLink', this)">
                    📋 Copy Link
                </button>
            </div>
        </div>
    </div>
<?php endif; ?>

<div class="admins-div-display-grid-template-columns">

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
                            <th class="u-text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($admins_list as $a): ?>
                            <?php
                            $is_self = ((int)$a['id'] === (int)$_SESSION['admin_id']);
                            $is_act  = (int)$a['is_active'] === 1;
                            ?>
                            <tr class="<?= !$is_act ? 'row-inactive' : '' ?>">
                                <td>
                                    <div>
                                        <strong><?= e($a['full_name']) ?></strong>
                                        <?php if ($is_self): ?>
                                            <span class="badge badge--primary admins-badge-font-size-margin-left">You</span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="u-hint-sm">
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
                                        <span class="activity-log-span-color-font-size">Never</span>
                                    <?php endif; ?>
                                </td>

                                <td class="u-text-right">
                                    <div class="u-inline-flex-gap6">
                                        <a href="admins.php?edit=<?= (int)$a['id'] ?>" class="btn btn--outline btn--sm">
                                            Edit
                                        </a>

                                        <!-- Deactivate / Activate Button (disabled for self) -->
                                        <?php if (!$is_self): ?>
                                            <form method="POST" action="admins.php" data-confirm="<?= e($is_act ? "Deactivate {$a['username']}? They won't be able to sign in." : "Reactivate {$a['username']}? They will be able to sign in again.") ?>">
                                                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                                                <input type="hidden" name="action" value="toggle_active">
                                                <input type="hidden" name="admin_db_id" value="<?= (int)$a['id'] ?>">

                                                <?php if ($is_act): ?>
                                                    <button type="submit" class="btn btn--outline btn--sm u-text-danger u-inline" title="Deactivate account">
                                                        Disable
                                                    </button>
                                                <?php else: ?>
                                                    <button type="submit" class="btn btn--outline btn--sm u-text-success" title="Reactivate account">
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
        <div class="card admins-div-margin-top-24px">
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
                            <th class="u-text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($invitations_list)): ?>
                            <tr>
                                <td colspan="5">
                                    <?php render_empty_state('No invite links yet', 'Invite a moderator with a private, single-use sign-up link.', 'Create invite link', '#invite-card'); ?>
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
                                        <div class="admins-div-font-weight-600">
                                            <?= !empty($inv['invited_email']) ? e($inv['invited_email']) : 'Open to Any CSU Staff' ?>
                                        </div>
                                        <div class="admins-div-font-family-monospace">
                                            <?= substr($inv['token'], 0, 16) ?>...
                                        </div>
                                        <input type="hidden" id="<?= $input_id ?>" value="<?= e($full_link) ?>">
                                    </td>

                                    <td>
                                        <?= campus_badge($inv['campus']) ?>
                                        <span class="badge badge--warning admins-span-margin-left-4px">Moderator</span>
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
                                        <span class="admins-span-font-size-0-82rem" title="<?= e($inv['expires_at']) ?>">
                                            <?= $is_pending ? 'in ' . time_ago($inv['expires_at']) : date('M d, Y', strtotime($inv['expires_at'])) ?>
                                        </span>
                                    </td>

                                    <td class="u-text-right">
                                        <div class="u-inline-flex-gap6">
                                            <?php if ($is_pending): ?>
                                                <button type="button" class="btn btn--outline btn--sm" onclick="copyInviteLink('<?= $input_id ?>', this)" title="Copy link to clipboard">
                                                    Copy Link
                                                </button>
                                                <form class="u-inline" method="POST" action="admins.php" data-confirm="Revoke this invite link? It stops working right away.">
                                                    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                                                    <input type="hidden" name="action" value="revoke_invite">
                                                    <input type="hidden" name="invite_id" value="<?= (int)$inv['id'] ?>">
                                                    <button type="submit" class="btn btn--outline btn--sm u-text-danger" title="Revoke invite">
                                                        Revoke
                                                    </button>
                                                </form>
                                            <?php else: ?>
                                                <span class="admins-span-color-var-color-text-muted">—</span>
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
        <?php
        // Field errors and typed values from a failed save (form_state_set() in
        // includes/handlers/admins.inc.php), one entry per form on this page.
        $edit_state   = form_state('admin_edit');
        $reset_state  = form_state('admin_reset');
        $create_state = form_state('admin_create');
        $invite_state = form_state('admin_invite');
        $create_old   = $create_state['old'];
        ?>
        <?php if ($admin_edit): ?>
            <!-- Edit Existing Admin Account Form -->
            <div class="card u-mb-24px">
                <div class="card__header">
                    <h3 class="card__title">Edit Staff Account</h3>
                    <a href="admins.php" class="btn btn--outline btn--sm">Cancel</a>
                </div>
                <div class="card__body">
                    <form method="POST" action="admins.php" novalidate data-validate-form>
                        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                        <input type="hidden" name="action" value="update_admin">
                        <input type="hidden" name="admin_db_id" value="<?= (int)$admin_edit['id'] ?>">

                        <div class="admins-div-margin-bottom-16px">
                            <div class="admins-div-font-weight-700"><?= e($admin_edit['username']) ?> (<?= e($admin_edit['admin_id']) ?>)</div>
                            <div class="admins-div-font-size-0-8rem"><?= e($admin_edit['email']) ?></div>
                        </div>

                        <div class="form-group">
                            <label for="full_name" class="form-label">Full Name <span class="u-text-danger">*</span></label>
                            <input type="text" name="full_name" id="full_name" class="form-control" required data-validate="required" data-label="Full name" placeholder="e.g. Maria Santos" value="<?= e($edit_state['old']['full_name'] ?? $admin_edit['full_name'] ?? '') ?>">
                            <?php field_error('full_name', $edit_state['errors']['full_name'] ?? []); ?>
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
                                <option value="moderator" <?= ($admin_edit['role'] ?? 'moderator') === 'moderator' ? 'selected' : '' ?>>Moderator (Campus Scoped)</option>
                                <option value="super_admin" <?= ($admin_edit['role'] ?? '') === 'super_admin' ? 'selected' : '' ?>>Admin (full access)</option>
                            </select>
                            <div class="form-hint">Admins can manage other staff and system settings. Moderators manage day-to-day operations for one campus.</div>
                        </div>

                        <button type="submit" class="btn btn--primary u-w-full">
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
                    <form method="POST" action="admins.php" novalidate data-validate-form>
                        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                        <input type="hidden" name="action" value="reset_password">
                        <input type="hidden" name="admin_db_id" value="<?= (int)$admin_edit['id'] ?>">

                        <div class="form-group">
                            <label for="new_password" class="form-label">New Password <span class="u-text-danger">*</span></label>
                            <input type="password" name="new_password" id="new_password" class="form-control" required data-validate="new-password" data-label="New password" data-msg-required="Please enter a new password." minlength="<?= PASSWORD_MIN_LENGTH ?>" placeholder="At least <?= PASSWORD_MIN_LENGTH ?> characters, with upper, lower, number &amp; symbol">
                            <?php field_error('new_password', $reset_state['errors']['new_password'] ?? []); ?>
                        </div>

                        <button type="submit" class="btn btn--outline admins-button-width-100">
                            Set New Password
                        </button>
                    </form>
                </div>
            </div>

        <?php else: ?>
            <!-- 1. Generate Invite Link Card (Recommended Modern Flow) -->
            <div class="card admins-div-margin-bottom-24px" id="invite-card">
                <div class="card__header">
                    <div>
                        <h3 class="card__title">Invite Moderator</h3>
                        <p class="card__subtitle">Create a private single-use registration link</p>
                    </div>
                </div>
                <div class="card__body">
                    <form method="POST" action="admins.php" novalidate data-validate-form>
                        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                        <input type="hidden" name="action" value="create_invite">
                        <input type="hidden" name="role" value="moderator">

                        <div class="form-group">
                            <label for="inv_campus" class="form-label">Assigned Campus <span class="u-text-danger">*</span></label>
                            <select name="campus" id="inv_campus" class="form-select">
                                <option value="Main">CSU Main Campus</option>
                                <option value="Cabadbaran">CSU Cabadbaran Campus</option>
                            </select>
                        </div>

                        <div class="form-group">
                            <label for="inv_email" class="form-label">Designated Email <small class="admins-small-color-var-color-text-muted">(Optional)</small></label>
                            <input type="email" name="invited_email" id="inv_email" class="form-control" data-validate="email" data-label="Email" placeholder="staff@example.com" value="<?= e($invite_state['old']['invited_email'] ?? '') ?>">
                            <?php field_error('inv_email', $invite_state['errors']['invited_email'] ?? []); ?>
                            <div class="form-hint">Leave blank to let anyone with the link use it.</div>
                        </div>

                        <div class="form-group">
                            <label for="inv_expiry" class="form-label">Link Expiration</label>
                            <select name="expiry_hours" id="inv_expiry" class="form-select">
                                <option value="24">Expires in 24 Hours</option>
                                <option value="48" selected>Expires in 48 Hours (Recommended)</option>
                                <option value="168">Expires in 7 Days</option>
                            </select>
                        </div>

                        <button type="submit" class="btn btn--primary u-w-full">
                            🔗 Generate Invite Link
                        </button>
                    </form>
                </div>
            </div>

            <!-- 2. Manual Direct Admin Creation (Accordion / Collapsible) -->
            <details class="card u-mb-24px" <?= !empty($create_state['errors']) ? 'open' : '' ?>>
                <summary class="admins-summary-padding-16px-20px">
                    <span>Direct Account Creation</span>
                    <span class="admins-span-font-size-0-8rem">Manual setup ▼</span>
                </summary>
                <div class="card__body admins-div-padding-top-0">
                    <p class="admins-p-font-size-0-82rem">
                        Use this if you prefer to set up a username and initial password directly for a staff member.
                    </p>
                    <form method="POST" action="admins.php" novalidate data-validate-form>
                        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                        <input type="hidden" name="action" value="create_admin">

                        <div class="form-group">
                            <label for="admin_id" class="form-label">Admin ID <span class="u-text-danger">*</span></label>
                            <input type="text" name="admin_id" id="admin_id" class="form-control" required data-validate="staff-id" data-label="Admin ID" placeholder="ADM-1001 or 0000-0000" value="<?= e($create_old['admin_id'] ?? '') ?>">
                            <?php field_error('admin_id', $create_state['errors']['admin_id'] ?? []); ?>
                        </div>

                        <div class="form-group">
                            <label for="username" class="form-label">Username <span class="u-text-danger">*</span></label>
                            <input type="text" name="username" id="username" class="form-control" required data-validate="admin-username" data-label="Username" placeholder="e.g. jdelacruz_admin" value="<?= e($create_old['username'] ?? '') ?>">
                            <?php field_error('username', $create_state['errors']['username'] ?? []); ?>
                        </div>

                        <div class="form-group">
                            <label for="email" class="form-label">Official CSU Email <span class="u-text-danger">*</span></label>
                            <input type="email" name="email" id="email" class="form-control" required data-validate="email" data-label="Email" placeholder="admin@example.com" value="<?= e($create_old['email'] ?? '') ?>">
                            <?php field_error('email', $create_state['errors']['email'] ?? []); ?>
                        </div>

                        <div class="form-group">
                            <label for="full_name" class="form-label">Full Name <span class="u-text-danger">*</span></label>
                            <input type="text" name="full_name" id="full_name" class="form-control" required data-validate="required" data-label="Full name" placeholder="e.g. Maria Santos" value="<?= e($create_old['full_name'] ?? '') ?>">
                            <?php field_error('full_name', $create_state['errors']['full_name'] ?? []); ?>
                        </div>

                        <div class="form-group">
                            <label for="campus_dir" class="form-label">Assigned Campus</label>
                            <select name="campus" id="campus_dir" class="form-select">
                                <option value="Main">CSU Main Campus</option>
                                <option value="Cabadbaran" <?= ($create_old['campus'] ?? '') === 'Cabadbaran' ? 'selected' : '' ?>>CSU Cabadbaran Campus</option>
                            </select>
                        </div>

                        <div class="form-group">
                            <label for="role_dir" class="form-label">System Role</label>
                            <select name="role" id="role_dir" class="form-select">
                                <option value="moderator">Moderator (Campus Scoped)</option>
                                <option value="super_admin" <?= ($create_old['role'] ?? '') === 'super_admin' ? 'selected' : '' ?>>Admin (full access)</option>
                            </select>
                        </div>

                        <div class="form-group">
                            <label for="password" class="form-label">Initial Password <span class="u-text-danger">*</span></label>
                            <input type="password" name="password" id="password" class="form-control" required data-validate="new-password" data-label="Password" minlength="<?= PASSWORD_MIN_LENGTH ?>" placeholder="At least <?= PASSWORD_MIN_LENGTH ?> characters, with upper, lower, number &amp; symbol">
                            <?php field_error('password', $create_state['errors']['password'] ?? []); ?>
                        </div>

                        <button type="submit" class="btn btn--outline u-w-full">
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
