<?php
declare(strict_types=1);

/**
 * admin/security_settings.php — Admin Security & Lockout Control Panel
 * ─────────────────────────────────────────────────────────────────────────────
 * Allows Super Administrators to configure brute-force lockout thresholds,
 * CAPTCHA triggers, idle session timeouts, view active lockouts, unlock
 * accounts, and trigger an emergency global session invalidation.
 */

require_once __DIR__ . '/includes/auth_guard.php';
require_once __DIR__ . '/../includes/services/lockout.php';

// Super Admin Only Access
require_role('super_admin');

$page_title  = 'Security Settings';
$active_page = 'security_settings';

// ── Handle State-Changing POST Actions ────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = trim($_POST['action'] ?? '');
    $adminId = (int) ($current_admin['id'] ?? 0);
    $adminEmail = $current_admin['email'] ?? '';

    // ── 1. UPDATE SECURITY SETTINGS ──────────────────────────────────────────
    if ($action === 'update_settings') {
        $keysToUpdate = [
            'lockout_enabled_users'       => isset($_POST['lockout_enabled_users']) ? '1' : '0',
            'lockout_max_attempts_users'   => (string) max(2, min(20, (int)($_POST['lockout_max_attempts_users'] ?? 5))),
            'lockout_window_users'         => (string) max(1, min(120, (int)($_POST['lockout_window_users'] ?? 15))),
            'lockout_duration_users'       => (string) max(1, min(1440, (int)($_POST['lockout_duration_users'] ?? 15))),
            'captcha_threshold_users'      => (string) max(1, min(10, (int)($_POST['captcha_threshold_users'] ?? 2))),
            'ip_throttle_limit_users'      => (string) max(0, min(100, (int)($_POST['ip_throttle_limit_users'] ?? 15))),

            'lockout_enabled_admins'      => isset($_POST['lockout_enabled_admins']) ? '1' : '0',
            'lockout_max_attempts_admins'  => (string) max(2, min(20, (int)($_POST['lockout_max_attempts_admins'] ?? 4))),
            'lockout_window_admins'        => (string) max(1, min(120, (int)($_POST['lockout_window_admins'] ?? 15))),
            'lockout_duration_admins'      => (string) max(1, min(1440, (int)($_POST['lockout_duration_admins'] ?? 30))),
            'captcha_threshold_admins'     => (string) max(1, min(10, (int)($_POST['captcha_threshold_admins'] ?? 2))),

            'session_timeout_users'        => (string) max(5, min(1440, (int)($_POST['session_timeout_users'] ?? 30))),
            'session_timeout_admins'       => (string) max(5, min(1440, (int)($_POST['session_timeout_admins'] ?? 15))),
        ];

        foreach ($keysToUpdate as $key => $val) {
            set_security_setting($pdo, $key, $val, $adminId);
        }

        log_event($pdo, 'security_settings_updated', 'admin', $adminId, $adminEmail, $keysToUpdate);
        log_activity($pdo, 'security_settings_updated', 'security_settings', null, json_encode($keysToUpdate));

        flash_set('success', 'Security controls and session parameters have been successfully updated.');
        redirect('security_settings.php');
    }

    // ── 2. GLOBAL SESSION INVALIDATION ("Log Out Everyone Now") ──────────────
    if ($action === 'global_session_reset') {
        $currentGen = (int) get_security_setting($pdo, 'session_generation', '1');
        $newGen     = $currentGen + 1;
        set_security_setting($pdo, 'session_generation', (string)$newGen, $adminId);

        // Keep current session authenticated with the new generation
        $_SESSION['auth_session_generation'] = $newGen;

        log_event($pdo, 'global_session_invalidation', 'admin', $adminId, $adminEmail, [
            'new_generation' => $newGen,
        ], 'critical');
        log_activity($pdo, 'global_session_invalidation', 'security_settings', null, "Incremented session generation to {$newGen}");

        flash_set('success', "Global session reset triggered (Gen #{$newGen}). All active student, faculty, and administrative sessions are invalidated.");
        redirect('security_settings.php');
    }

    // ── 3. MANUAL ACCOUNT UNLOCK ─────────────────────────────────────────────
    if ($action === 'unlock_account') {
        $actorType = whitelisted($_POST['actor_type'] ?? '', ['user', 'admin'], 'user');
        $ident     = trim($_POST['identifier'] ?? '');

        if (!empty($ident)) {
            manual_unlock($pdo, $actorType, $ident, $adminId);
            log_activity($pdo, 'account_unlocked', 'user', null, "Manually unlocked {$actorType}: {$ident}");
            flash_set('success', "Account '{$ident}' has been successfully unlocked.");
        }
        redirect('security_settings.php');
    }

    // ── 4. MANUAL LOCKOUT TRIGGER (For Testing / Immediate Mitigation) ───────
    if ($action === 'manual_lock') {
        $actorType = whitelisted($_POST['actor_type'] ?? '', ['user', 'admin'], 'user');
        $ident     = trim($_POST['identifier'] ?? '');
        $duration  = max(5, min(1440, (int)($_POST['duration_minutes'] ?? 15)));

        if (!empty($ident)) {
            // Record simulated failures to cross threshold
            for ($i = 0; $i < 6; $i++) {
                record_login_attempt($pdo, $actorType, $ident, null, false);
            }
            log_event($pdo, 'account_locked_manual', 'admin', $adminId, $adminEmail, [
                'target'   => $ident,
                'duration' => $duration,
            ], 'warning');
            flash_set('warning', "Manual lockout applied to '{$ident}' for {$duration} minutes.");
        }
        redirect('security_settings.php');
    }
}

// ── Load Current Dynamic Settings ────────────────────────────────────────────
$lockoutUserEnabled   = get_security_setting($pdo, 'lockout_enabled_users', '1') === '1';
$lockoutUserMax       = (int) get_security_setting($pdo, 'lockout_max_attempts_users', '5');
$lockoutUserWindow    = (int) get_security_setting($pdo, 'lockout_window_users', '15');
$lockoutUserDuration  = (int) get_security_setting($pdo, 'lockout_duration_users', '15');
$captchaUserThreshold = (int) get_security_setting($pdo, 'captcha_threshold_users', '2');
$ipThrottleLimit      = (int) get_security_setting($pdo, 'ip_throttle_limit_users', '15');

$lockoutAdminEnabled   = get_security_setting($pdo, 'lockout_enabled_admins', '1') === '1';
$lockoutAdminMax       = (int) get_security_setting($pdo, 'lockout_max_attempts_admins', '4');
$lockoutAdminWindow    = (int) get_security_setting($pdo, 'lockout_window_admins', '15');
$lockoutAdminDuration  = (int) get_security_setting($pdo, 'lockout_duration_admins', '30');
$captchaAdminThreshold = (int) get_security_setting($pdo, 'captcha_threshold_admins', '2');

$timeoutUsers      = (int) get_security_setting($pdo, 'session_timeout_users', '30');
$timeoutAdmins     = (int) get_security_setting($pdo, 'session_timeout_admins', '15');
$sessionGeneration = (int) get_security_setting($pdo, 'session_generation', '1');

// Fetch Currently Active Lockouts
$activeLockouts = get_active_lockouts($pdo);

require_once __DIR__ . '/includes/views/header.php';
?>

<div class="admin-content-header" style="margin-bottom: 1.5rem;">
    <div>
        <h1 class="page-title" style="display:flex;align-items:center;gap:0.6rem;">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <circle cx="12" cy="12" r="3"></circle>
                <path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"></path>
            </svg>
            Security &amp; Lockout Controls
        </h1>
        <p class="page-subtitle">Configure runtime brute-force protections, CAPTCHA thresholds, idle session timeouts, and review active lockouts.</p>
    </div>
</div>

<?php render_flash(); ?>

<!-- ── Main Settings Form ── -->
<form action="security_settings.php" method="POST" id="security-settings-form">
    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
    <input type="hidden" name="action" value="update_settings">

    <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(340px, 1fr));gap:1.5rem;margin-bottom:1.5rem;">

        <!-- ── CARD 1: Storefront Users Lockout ── -->
        <div class="card">
            <div class="card__header" style="border-bottom:1px solid var(--color-border);padding:1rem 1.25rem;">
                <h2 class="card__title" style="display:flex;align-items:center;gap:0.5rem;font-size:1.05rem;">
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
            <div class="card__body" style="padding:1.25rem;">

                <div class="form-group" style="margin-bottom:1rem;">
                    <label style="display:flex;align-items:center;gap:0.6rem;cursor:pointer;font-weight:600;">
                        <input type="checkbox" name="lockout_enabled_users" value="1" <?= $lockoutUserEnabled ? 'checked' : '' ?> style="width:17px;height:17px;accent-color:var(--color-primary);">
                        <span>Enable User Account Lockout</span>
                    </label>
                    <span class="form-hint">Temporarily locks storefront accounts after excessive failed passwords.</span>
                </div>

                <div style="display:grid;grid-template-columns:1fr 1fr;gap:1rem;margin-bottom:1rem;">
                    <div class="form-group">
                        <label class="form-label" for="lockout_max_attempts_users">Max Failed Attempts</label>
                        <input type="number" name="lockout_max_attempts_users" id="lockout_max_attempts_users" class="form-control" min="2" max="20" value="<?= $lockoutUserMax ?>" required>
                        <span class="form-hint">Default: 5 fails</span>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="lockout_window_users">Window (Minutes)</label>
                        <input type="number" name="lockout_window_users" id="lockout_window_users" class="form-control" min="1" max="120" value="<?= $lockoutUserWindow ?>" required>
                        <span class="form-hint">Default: 15 min</span>
                    </div>
                </div>

                <div style="display:grid;grid-template-columns:1fr 1fr;gap:1rem;margin-bottom:1rem;">
                    <div class="form-group">
                        <label class="form-label" for="lockout_duration_users">Lockout Duration (Min)</label>
                        <input type="number" name="lockout_duration_users" id="lockout_duration_users" class="form-control" min="1" max="1440" value="<?= $lockoutUserDuration ?>" required>
                        <span class="form-hint">Default: 15 min</span>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="captcha_threshold_users">CAPTCHA Trigger</label>
                        <input type="number" name="captcha_threshold_users" id="captcha_threshold_users" class="form-control" min="1" max="10" value="<?= $captchaUserThreshold ?>" required>
                        <span class="form-hint">Fails before challenge</span>
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label" for="ip_throttle_limit_users">IP Hourly Throttle Cap</label>
                    <input type="number" name="ip_throttle_limit_users" id="ip_throttle_limit_users" class="form-control" min="0" max="100" value="<?= $ipThrottleLimit ?>" required>
                    <span class="form-hint">Maximum failed attempts per IP per hour across all identifiers (Default: 15). Set to 0 to disable.</span>
                </div>

            </div>
        </div>

        <!-- ── CARD 2: Admin Portal Lockout ── -->
        <div class="card">
            <div class="card__header" style="border-bottom:1px solid var(--color-border);padding:1rem 1.25rem;">
                <h2 class="card__title" style="display:flex;align-items:center;gap:0.5rem;font-size:1.05rem;">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path>
                    </svg>
                    Admin Portal Lockout
                </h2>
                <span class="card__subtitle">Store manager &amp; staff protections</span>
            </div>
            <div class="card__body" style="padding:1.25rem;">

                <div class="form-group" style="margin-bottom:1rem;">
                    <label style="display:flex;align-items:center;gap:0.6rem;cursor:pointer;font-weight:600;">
                        <input type="checkbox" name="lockout_enabled_admins" value="1" <?= $lockoutAdminEnabled ? 'checked' : '' ?> style="width:17px;height:17px;accent-color:var(--color-primary);" id="admin-lockout-toggle">
                        <span>Enable Admin Portal Lockout</span>
                    </label>
                    <span class="form-hint">Tighter security for administrative staff and campus officers.</span>
                </div>

                <div style="background:#FEF3C7;border:1px solid #FCD34D;color:#92400E;padding:0.75rem 1rem;border-radius:6px;font-size:0.8rem;line-height:1.45;margin-bottom:1rem;">
                    <strong>Notice on Denial of Service:</strong> Setting admin threshold too low may allow attackers who know an admin's email or username to deliberately lock them out. Keep the unlock mechanism accessible.
                </div>

                <div style="display:grid;grid-template-columns:1fr 1fr;gap:1rem;margin-bottom:1rem;">
                    <div class="form-group">
                        <label class="form-label" for="lockout_max_attempts_admins">Max Failed Attempts</label>
                        <input type="number" name="lockout_max_attempts_admins" id="lockout_max_attempts_admins" class="form-control" min="2" max="20" value="<?= $lockoutAdminMax ?>" required>
                        <span class="form-hint">Default: 4 fails</span>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="lockout_window_admins">Window (Minutes)</label>
                        <input type="number" name="lockout_window_admins" id="lockout_window_admins" class="form-control" min="1" max="120" value="<?= $lockoutAdminWindow ?>" required>
                        <span class="form-hint">Default: 15 min</span>
                    </div>
                </div>

                <div style="display:grid;grid-template-columns:1fr 1fr;gap:1rem;">
                    <div class="form-group">
                        <label class="form-label" for="lockout_duration_admins">Lockout Duration (Min)</label>
                        <input type="number" name="lockout_duration_admins" id="lockout_duration_admins" class="form-control" min="1" max="1440" value="<?= $lockoutAdminDuration ?>" required>
                        <span class="form-hint">Default: 30 min</span>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="captcha_threshold_admins">CAPTCHA Trigger</label>
                        <input type="number" name="captcha_threshold_admins" id="captcha_threshold_admins" class="form-control" min="1" max="10" value="<?= $captchaAdminThreshold ?>" required>
                        <span class="form-hint">Default: 2 fails</span>
                    </div>
                </div>

            </div>
        </div>

        <!-- ── CARD 3: Session Inactivity & Reset ── -->
        <div class="card">
            <div class="card__header" style="border-bottom:1px solid var(--color-border);padding:1rem 1.25rem;">
                <h2 class="card__title" style="display:flex;align-items:center;gap:0.5rem;font-size:1.05rem;">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <circle cx="12" cy="12" r="10"></circle>
                        <polyline points="12 6 12 12 16 14"></polyline>
                    </svg>
                    Session Inactivity &amp; Reset
                </h2>
                <span class="card__subtitle">Server-side session management</span>
            </div>
            <div class="card__body" style="padding:1.25rem;">

                <div class="form-group" style="margin-bottom:1rem;">
                    <label class="form-label" for="session_timeout_users">Storefront Idle Timeout (Minutes)</label>
                    <input type="number" name="session_timeout_users" id="session_timeout_users" class="form-control" min="5" max="1440" value="<?= $timeoutUsers ?>" required>
                    <span class="form-hint">Minutes of inactivity before a student/faculty session expires (Default: 30 min).</span>
                </div>

                <div class="form-group" style="margin-bottom:1rem;">
                    <label class="form-label" for="session_timeout_admins">Admin Portal Idle Timeout (Minutes)</label>
                    <input type="number" name="session_timeout_admins" id="session_timeout_admins" class="form-control" min="5" max="1440" value="<?= $timeoutAdmins ?>" required>
                    <span class="form-hint">Minutes of inactivity before an admin is logged out (Default: 15 min).</span>
                </div>

                <div style="border-top:1px solid var(--color-border);padding-top:1rem;margin-top:1rem;">
                    <span style="font-size:0.75rem;color:var(--color-text-muted);display:block;margin-bottom:0.5rem;">
                        Current Session Generation: <strong>#<?= $sessionGeneration ?></strong>
                    </span>
                    <button type="button" class="btn btn--danger btn--sm" onclick="confirmGlobalLogout()" style="width:100%;display:inline-flex;align-items:center;justify-content:center;gap:0.4rem;">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M18.36 6.64a9 9 0 1 1-12.73 0"></path>
                            <line x1="12" y1="2" x2="12" y2="12"></line>
                        </svg>
                        Log Out Everyone Now
                    </button>
                    <span class="form-hint" style="margin-top:0.35rem;text-align:center;">Forces re-login on all active sessions across school and admin portals.</span>
                </div>

            </div>
        </div>

    </div>

    <!-- Save Settings Action Bar -->
    <div style="background:var(--color-bg-surface);padding:1rem 1.5rem;border:1px solid var(--color-border);border-radius:var(--radius-lg);display:flex;justify-content:space-between;align-items:center;margin-bottom:2rem;">
        <span style="font-size:0.85rem;color:var(--color-text-muted);">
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
<form action="security_settings.php" method="POST" id="global-logout-form" style="display:none;">
    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
    <input type="hidden" name="action" value="global_session_reset">
</form>

<!-- ── CARD 4: Active Lockouts Table ── -->
<div class="card" style="margin-bottom:2rem;">
    <div class="card__header" style="display:flex;justify-content:space-between;align-items:center;border-bottom:1px solid var(--color-border);padding:1rem 1.25rem;">
        <div>
            <h2 class="card__title" style="display:flex;align-items:center;gap:0.5rem;font-size:1.1rem;">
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

    <div class="card__body" style="padding:0;">
        <?php if (empty($activeLockouts)): ?>
            <div style="text-align:center;padding:3rem 1.5rem;">
                <div style="display:inline-flex;align-items:center;justify-content:center;width:44px;height:44px;border-radius:50%;background:#E7F0E9;color:#176B45;margin-bottom:0.75rem;">
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path>
                        <polyline points="22 4 12 14.01 9 11.01"></polyline>
                    </svg>
                </div>
                <p style="font-weight:700;color:var(--color-text-main);margin:0 0 4px;">No Active Lockouts</p>
                <p style="font-size:0.85rem;color:var(--color-text-muted);margin:0;">All student, faculty, and administrative accounts are currently in good standing.</p>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="data-table" style="width:100%;">
                    <thead>
                        <tr>
                            <th>Portal / Actor</th>
                            <th>Identifier (Email / ID)</th>
                            <th>Client IP</th>
                            <th>Failed Attempts</th>
                            <th>Lockout Expires</th>
                            <th>Remaining</th>
                            <th style="text-align:right;">Actions</th>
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
                                    <code style="font-size:0.8rem;"><?= e($lock['ip_address']) ?></code>
                                </td>
                                <td>
                                    <span style="color:var(--color-danger);font-weight:700;"><?= $lock['fail_count'] ?> failures</span>
                                </td>
                                <td>
                                    <?= format_datetime($lock['expires_at']) ?>
                                </td>
                                <td>
                                    <span class="badge badge--warning">
                                        <?= max(1, (int) ceil($lock['remaining_seconds'] / 60)) ?> min left
                                    </span>
                                </td>
                                <td style="text-align:right;">
                                    <form action="security_settings.php" method="POST" style="display:inline;" onsubmit="return confirm('Are you sure you want to unlock <?= e(addslashes($lock['identifier'])) ?> immediately?');">
                                        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                                        <input type="hidden" name="action" value="unlock_account">
                                        <input type="hidden" name="actor_type" value="<?= e($lock['actor_type']) ?>">
                                        <input type="hidden" name="identifier" value="<?= e($lock['identifier']) ?>">
                                        <button type="submit" class="btn btn--outline btn--sm" style="color:var(--color-success);border-color:var(--color-success);">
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

<script>
function confirmGlobalLogout() {
    if (confirm("WARNING: Are you sure you want to invalidate ALL active sessions across both the storefront and admin portal?\n\nEvery student, faculty member, and staff member will be required to re-authenticate immediately.")) {
        document.getElementById('global-logout-form').submit();
    }
}
</script>

<?php
require_once __DIR__ . '/includes/views/footer.php';
?>
