<?php
declare(strict_types=1);

/**
 * admin/includes/handlers/security_settings.inc.php — Security settings save, unlock and global session reset
 * ─────────────────────────────────────────────────────────────────────────────
 * POST actions for admin/security_settings.php (moved verbatim from the page; see docs/STRUCTURE.md §2).
 * Included by the page after auth_guard.php, in the page's scope, so it sees
 * $pdo, $current_admin and any variables the page set before the include.
 */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = trim($_POST['action'] ?? '');
    $adminId = (int) ($current_admin['id'] ?? 0);
    $adminEmail = $current_admin['email'] ?? '';

    // ── 1. UPDATE SECURITY SETTINGS ──────────────────────────────────────────
    if ($action === 'update_settings') {
        // Session time limit: a number and a unit, saved in seconds
        $lifetimeFromPost = static function (string $prefix, string $default): string {
            $units = ['seconds' => 1, 'minutes' => 60, 'hours' => 3600, 'days' => 86400];
            $unit  = whitelisted((string) ($_POST[$prefix . '_unit'] ?? 'hours'), array_keys($units), 'hours');
            $value = (int) ($_POST[$prefix . '_value'] ?? 0);
            $secs  = $value > 0 ? $value * $units[$unit] : (int) $default;
            return (string) max(SESSION_LIFETIME_MIN_SECONDS, min(SESSION_LIFETIME_MAX_SECONDS, $secs));
        };

        $keysToUpdate = [
            // The lockout ladder and IP block are fixed (adviser values), so only
            // settings that the code actually reads are saved here.
            'captcha_threshold_users'      => (string) max(1, min(10, (int)($_POST['captcha_threshold_users'] ?? 2))),
            'captcha_threshold_admins'     => (string) max(1, min(10, (int)($_POST['captcha_threshold_admins'] ?? 2))),

            'session_timeout_users'        => (string) max(5, min(1440, (int)($_POST['session_timeout_users'] ?? DEFAULT_SESSION_TIMEOUT_USERS))),
            'session_timeout_admins'       => (string) max(5, min(1440, (int)($_POST['session_timeout_admins'] ?? DEFAULT_SESSION_TIMEOUT_ADMINS))),

            'session_lifetime_users'       => $lifetimeFromPost('session_lifetime_users', DEFAULT_SESSION_LIFETIME_USERS),
            'session_lifetime_admins'      => $lifetimeFromPost('session_lifetime_admins', DEFAULT_SESSION_LIFETIME_ADMINS),
        ];

        foreach ($keysToUpdate as $key => $val) {
            set_security_setting($pdo, $key, $val, $adminId);
        }

        log_event($pdo, 'security_settings_updated', 'admin', $adminId, $adminEmail, $keysToUpdate);
        log_activity($pdo, 'security_settings_updated', 'security_settings', null, json_encode($keysToUpdate));

        flash_set('success', 'Security settings saved.');
        redirect('security_settings.php');
    }

    // ── 2. GLOBAL SESSION INVALIDATION ("Log Out Everyone Now") ──────────────
    if ($action === 'global_session_reset') {
        $currentGen = (int) get_security_setting($pdo, 'session_generation', '1');
        $newGen     = $currentGen + 1;
        set_security_setting($pdo, 'session_generation', (string)$newGen, $adminId);

        // Keep the admin who pressed the button signed in
        $_SESSION['admin_auth_session_generation'] = $newGen;

        log_event($pdo, 'global_session_invalidation', 'admin', $adminId, $adminEmail, [
            'new_generation' => $newGen,
        ], 'critical');
        log_activity($pdo, 'global_session_invalidation', 'security_settings', null, "Incremented session generation to {$newGen}");

        flash_set('success', 'Everyone has been signed out, including students and admins.');
        redirect('security_settings.php');
    }

    // ── 3. MANUAL ACCOUNT UNLOCK ─────────────────────────────────────────────
    if ($action === 'unlock_account') {
        $actorType = whitelisted($_POST['actor_type'] ?? '', ['user', 'admin'], 'user');
        $ident     = trim($_POST['identifier'] ?? '');

        if (!empty($ident)) {
            manual_unlock($pdo, $actorType, $ident, $adminId);
            log_activity($pdo, 'account_unlocked', 'user', null, "Manually unlocked {$actorType}: {$ident}");
            flash_set('success', "Account \"{$ident}\" unlocked.");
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
            flash_set('warning', "Account \"{$ident}\" locked for {$duration} minutes.");
        }
        redirect('security_settings.php');
    }
}
