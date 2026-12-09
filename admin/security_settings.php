<?php
declare(strict_types=1);

/**
 * admin/security_settings.php — Admin Security & Lockout Control Panel
 * ─────────────────────────────────────────────────────────────────────────────
 * Allows Admins to configure brute-force lockout thresholds,
 * CAPTCHA triggers, idle session timeouts, view active lockouts, unlock
 * accounts, and trigger an emergency global session invalidation.
 */

require_once __DIR__ . '/includes/auth_guard.php';
require_once __DIR__ . '/../includes/services/lockout.php';

// Admin-only access
require_role('super_admin');

$page_title  = 'Security Settings';
$active_page = 'security_settings';

// ── Handle State-Changing POST Actions ────────────────────────────────────────
require_once __DIR__ . '/includes/handlers/security_settings.inc.php';

// ── Load Current Dynamic Settings ────────────────────────────────────────────
// Lockout ladder and IP block are fixed values (services/lockout.php,
// config IP_BLOCK_THRESHOLD); only these settings are read at runtime.
$captchaUserThreshold  = (int) get_security_setting($pdo, 'captcha_threshold_users', '2');
$captchaAdminThreshold = (int) get_security_setting($pdo, 'captcha_threshold_admins', '2');

$timeoutUsers      = (int) get_security_setting($pdo, 'session_timeout_users');
$timeoutAdmins     = (int) get_security_setting($pdo, 'session_timeout_admins');
$sessionGeneration = (int) get_security_setting($pdo, 'session_generation', '1');

// Session time limit, stored in seconds; shown in the largest whole unit
$lifetimeParts = static function (int $secs): array {
    foreach (['days' => 86400, 'hours' => 3600, 'minutes' => 60] as $unit => $size) {
        if ($secs >= $size && $secs % $size === 0) {
            return [intdiv($secs, $size), $unit];
        }
    }
    return [$secs, 'seconds'];
};
$lifetimeUsers  = (int) get_security_setting($pdo, 'session_lifetime_users');
$lifetimeAdmins = (int) get_security_setting($pdo, 'session_lifetime_admins');

// Fetch Currently Active Lockouts
$activeLockouts = get_active_lockouts($pdo);

require_once __DIR__ . '/includes/views/header.php';
?>

<div class="admin-content-header change-password-form-group-margin-bottom">
    <div>
        <h1 class="page-title security-settings-page-title-display-align-items">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <circle cx="12" cy="12" r="3"></circle>
                <path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"></path>
            </svg>
            Security &amp; Lockout Controls
        </h1>
        <p class="page-subtitle">Configure runtime brute-force protections, CAPTCHA thresholds, idle session timeouts, and review active lockouts.</p>
    </div>
</div>


<!-- ── Main Settings Form ── -->
<form action="security_settings.php" method="POST" id="security-settings-form">
    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
    <input type="hidden" name="action" value="update_settings">

    <div class="security-settings-div-display-grid-template-columns">

        <!-- ── CARD 1: Storefront Users Lockout ── -->
        <div class="card">
            <div class="card__header security-settings-card-header-border-bottom-padding">
                <h2 class="card__title security-settings-card-title-display-align-items">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path>
                        <circle cx="9" cy="7" r="4"></circle>
                        <path d="M23 21v-2a4 4 0 0 0-3-3.87"></path>
                        <path d="M16 3.13a4 4 0 0 1 0 7.75"></path>
                    </svg>
                    Student &amp; Faculty Lockout
                </h2>
                <span class="card__subtitle">Storefront brute-force defense</span>
            </div>
            <div class="card__body security-settings-card-body-padding">

                <div class="u-mb-1">
                    <span class="form-label">Lockout ladder (fixed)</span>
                    <table class="table">
                        <thead><tr><th>Consecutive failed log-ins</th><th>Locked for</th></tr></thead>
                        <tbody>
                            <?php foreach ([1, 2, 3] as $tier): ?>
                            <tr><td><?= $tier * 3 ?></td><td><?= lockout_tier_seconds($tier) ?> seconds</td></tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <span class="form-hint">A successful log-in resets the count. These are the course's fixed security values, so they are not editable here.</span>
                </div>

                <div class="u-mb-1">
                    <span class="form-label">IP block (fixed)</span>
                    <span class="form-hint"><?= IP_BLOCK_THRESHOLD ?> failed log-ins from one IP in 10 minutes, across any accounts, block that IP for 10 minutes. The &ldquo;Forgot Password?&rdquo; link appears after <?= FORGOT_LINK_AFTER_FAILURES ?> failed log-ins.</span>
                </div>

                <div class="form-group">
                    <label class="form-label" for="captcha_threshold_users">CAPTCHA Trigger</label>
                    <input type="number" name="captcha_threshold_users" id="captcha_threshold_users" class="form-control" min="1" max="10" value="<?= $captchaUserThreshold ?>" required>
                    <span class="form-hint">Fails before challenge</span>
                </div>

            </div>
        </div>

        <!-- ── CARD 2: Admin Portal Lockout ── -->
        <div class="card">
            <div class="card__header security-settings-card-header-border-bottom-padding">
                <h2 class="card__title security-settings-card-title-display-align-items">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path>
                    </svg>
                    Admin Portal Lockout
                </h2>
                <span class="card__subtitle">Store manager &amp; staff protections</span>
            </div>
            <div class="card__body security-settings-card-body-padding">

                <div class="u-mb-1">
                    <span class="form-label">Lockout ladder (fixed)</span>
                    <table class="table">
                        <thead><tr><th>Consecutive failed log-ins</th><th>Locked for</th></tr></thead>
                        <tbody>
                            <?php foreach ([1, 2, 3] as $tier): ?>
                            <tr><td><?= $tier * 3 ?></td><td><?= lockout_tier_seconds($tier) ?> seconds</td></tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <span class="form-hint">A successful log-in resets the count. These are the course's fixed security values, so they are not editable here.</span>
                </div>

                <div class="form-group">
                    <label class="form-label" for="captcha_threshold_admins">CAPTCHA Trigger</label>
                    <input type="number" name="captcha_threshold_admins" id="captcha_threshold_admins" class="form-control" min="1" max="10" value="<?= $captchaAdminThreshold ?>" required>
                    <span class="form-hint">Default: 2 fails</span>
                </div>

            </div>
        </div>

        <!-- ── CARD 3: Session Inactivity & Reset ── -->
        <div class="card">
            <div class="card__header security-settings-card-header-border-bottom-padding">
                <h2 class="card__title security-settings-card-title-display-align-items">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <circle cx="12" cy="12" r="10"></circle>
                        <polyline points="12 6 12 12 16 14"></polyline>
                    </svg>
                    Session Timeouts &amp; Reset
                </h2>
                <span class="card__subtitle">Server-side session management</span>
            </div>
            <div class="card__body security-settings-card-body-padding">

                <div class="form-group u-mb-1">
                    <label class="form-label" for="session_timeout_users">Storefront Idle Timeout (Minutes)</label>
                    <input type="number" name="session_timeout_users" id="session_timeout_users" class="form-control" min="5" max="1440" value="<?= $timeoutUsers ?>" required>
                    <span class="form-hint">Minutes of inactivity before a student/faculty session expires (Default: <?= (int) DEFAULT_SESSION_TIMEOUT_USERS ?> min).</span>
                </div>

                <div class="form-group u-mb-1">
                    <label class="form-label" for="session_timeout_admins">Admin Portal Idle Timeout (Minutes)</label>
                    <input type="number" name="session_timeout_admins" id="session_timeout_admins" class="form-control" min="5" max="1440" value="<?= $timeoutAdmins ?>" required>
                    <span class="form-hint">Minutes of inactivity before an admin is logged out (Default: <?= (int) DEFAULT_SESSION_TIMEOUT_ADMINS ?> min).</span>
                </div>

                <?php foreach ([
                    'session_lifetime_users'  => ['Storefront Session Time Limit', $lifetimeUsers, 'a student/faculty', DEFAULT_SESSION_LIFETIME_USERS],
                    'session_lifetime_admins' => ['Admin Portal Session Time Limit', $lifetimeAdmins, 'an admin', DEFAULT_SESSION_LIFETIME_ADMINS],
                ] as $field => [$label, $secs, $who, $default]): ?>
                    <?php [$amount, $unit] = $lifetimeParts($secs); ?>
                    <div class="form-group u-mb-1">
                        <label class="form-label" for="<?= $field ?>_value"><?= e($label) ?></label>
                        <div class="u-inline-flex-gap6 u-w-full">
                            <input type="number" name="<?= $field ?>_value" id="<?= $field ?>_value" class="form-control" min="1" max="2592000" value="<?= (int) $amount ?>" required>
                            <select name="<?= $field ?>_unit" class="form-select u-minw-140px" aria-label="<?= e($label) ?> unit">
                                <?php foreach (['seconds' => 'Seconds', 'minutes' => 'Minutes', 'hours' => 'Hours', 'days' => 'Days'] as $u => $uLabel): ?>
                                    <option value="<?= $u ?>" <?= $unit === $u ? 'selected' : '' ?>><?= $uLabel ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <span class="form-hint">How long <?= e($who) ?> stays signed in after signing in, even while active (<?= e(format_duration(SESSION_LIFETIME_MIN_SECONDS)) ?> to <?= e(format_duration(SESSION_LIFETIME_MAX_SECONDS)) ?>; default <?= e(format_duration((int) $default)) ?>). Now: <strong><?= e(format_duration($secs)) ?></strong>.</span>
                    </div>
                <?php endforeach; ?>

                <div class="security-settings-div-border-top-padding-top">
                    <span class="security-settings-span-font-size-color">
                        Current Session Generation: <strong>#<?= $sessionGeneration ?></strong>
                    </span>
                    <button type="submit" form="global-logout-form" class="btn btn--danger btn--sm security-settings-btn-width-display">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M18.36 6.64a9 9 0 1 1-12.73 0"></path>
                            <line x1="12" y1="2" x2="12" y2="12"></line>
                        </svg>
                        Log Out Everyone Now
                    </button>
                    <span class="form-hint security-settings-form-hint-margin-top-text-align">Forces re-login on all active sessions across school and admin portals.</span>
                </div>

            </div>
        </div>

    </div>

    <!-- Save Settings Action Bar -->
    <div class="security-settings-div-background-padding">
        <span class="categories-span-font-size-color">
            Changes take effect immediately on the very next authentication attempt.
        </span>
        <button type="submit" class="btn btn--primary">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"></path>
                <polyline points="17 21 17 13 7 13 7 21"></polyline>
                <polyline points="7 3 7 8 15 8"></polyline>
            </svg>
            Save Security Controls
        </button>
    </div>
</form>

<!-- ── Separate Global Session Reset Form ── -->
<form class="u-hidden" action="security_settings.php" method="POST" id="global-logout-form"
      data-confirm="Sign out everyone? Every student and admin except you will have to sign in again.">
    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
    <input type="hidden" name="action" value="global_session_reset">
</form>

<!-- ── CARD 4: Active Lockouts Table ── -->
<div class="card security-settings-card-margin-bottom">
    <div class="card__header security-settings-card-header-display-justify-content">
        <div>
            <h2 class="card__title security-settings-card-title-display-align-items-2">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect>
                    <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
                </svg>
                Active Lockouts &amp; Restricted Accounts
            </h2>
            <span class="card__subtitle">Real-time inspection of accounts temporarily throttled by brute-force filters</span>
        </div>
        <span class="badge <?= empty($activeLockouts) ? 'badge--success' : 'badge--danger' ?>">
            <?= count($activeLockouts) ?> Locked Account(s)
        </span>
    </div>

    <div class="card__body u-p-0">
        <?php if (empty($activeLockouts)): ?>
            <?php render_empty_state('No accounts are locked out', 'Accounts locked after repeated failed sign-ins show here.'); ?>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table security-settings-table-width">
                    <thead>
                        <tr>
                            <th>Portal / Actor</th>
                            <th>Identifier (Email / ID)</th>
                            <th>Client IP</th>
                            <th>Failed Attempts</th>
                            <th>Lockout Expires</th>
                            <th>Remaining</th>
                            <th class="u-text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($activeLockouts as $lock): ?>
                            <tr>
                                <td>
                                    <?php if ($lock['actor_type'] === 'admin'): ?>
                                        <span class="badge badge--danger">Admin Portal</span>
                                    <?php else: ?>
                                        <span class="badge badge--neutral">Storefront User</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <strong><?= e($lock['identifier']) ?></strong>
                                </td>
                                <td>
                                    <code class="activity-log-table-code-font-size"><?= e($lock['ip_address']) ?></code>
                                </td>
                                <td>
                                    <span class="security-settings-span-color-font-weight"><?= $lock['fail_count'] ?> failures</span>
                                </td>
                                <td>
                                    <?= format_datetime($lock['expires_at']) ?>
                                </td>
                                <td>
                                    <span class="badge badge--warning">
                                        <?= max(1, (int) $lock['remaining_seconds']) ?>s left
                                    </span>
                                </td>
                                <td class="u-text-right">
                                    <form class="u-inline" action="security_settings.php" method="POST" data-confirm="<?= e("Unlock {$lock['identifier']}? They can try to sign in again right away.") ?>">
                                        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                                        <input type="hidden" name="action" value="unlock_account">
                                        <input type="hidden" name="actor_type" value="<?= e($lock['actor_type']) ?>">
                                        <input type="hidden" name="identifier" value="<?= e($lock['identifier']) ?>">
                                        <button type="submit" class="btn btn--outline btn--sm monitoring-btn-color-border-color">
                                            Unlock Now
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php
require_once __DIR__ . '/includes/views/footer.php';
?>
