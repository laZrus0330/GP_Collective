<?php
/**
 * includes/services/alerts.php
 * ─────────────────────────────────────────────────────────────────────────────
 * IT 107 Handbook alert emails (§9). Owner-facing alerts when their account
 * is attacked (lockout tiers) or changed (password changed).
 *
 * Rules (handbook):
 *   - Sent at lockout tier 1, once per tier (never per attempt)
 *   - Contents: failure count, PHT time, IP, user agent, reset link
 *   - Never contains the attempted or real password
 *   - The login page must reveal nothing to the attacker (caller's concern)
 *   - Every send is logged as ALERT_EMAIL_SENT (§13.4)
 */
declare(strict_types=1);

require_once __DIR__ . '/mailer.php';
require_once __DIR__ . '/../core/security.php';
require_once __DIR__ . '/lockout.php';

/**
 * Whether an alert of this tier was sent for this user within 10 minutes.
 */
function tier_alert_recently_sent(PDO $pdo, string $userId, int $tier): bool
{
    if ($userId === '') { return false; }
    $stmt = $pdo->prepare(
        "SELECT COUNT(*) FROM security_events
         WHERE event_type = 'alert_email_sent' AND actor_id = ? AND details LIKE ?
           AND created_at >= (CURRENT_TIMESTAMP - INTERVAL 10 MINUTE)"
    );
    $stmt->execute([$userId, '%"tier":' . $tier . '%']);
    return ((int) $stmt->fetchColumn()) > 0;
}

/**
 * Send a lockout-tier alert (handbook §9).
 */
function send_lockout_alert(PDO $pdo, array $user, int $tier, int $failures): bool
{
    $to  = (string)($user['email'] ?? '');
    $uid = (string) ($user['id'] ?? '');
    if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) { return false; }

    $ip        = client_ip();
    $ua        = user_agent();
    $resetLink = APP_BASE_URL . '/forgot_password.php';
    $seconds   = lockout_tier_seconds($tier);
    $subject   = $tier >= 2
        ? 'Repeated failed sign-ins on your GP Collective account'
        : 'Failed sign-ins on your GP Collective account';

    $mail = email_layout([
        'preheader' => "{$failures} wrong passwords were entered for your account.",
        'tone'      => 'warning',
        'eyebrow'   => 'Security alert',
        'title'     => 'Someone tried to sign in to your account',
        'name'      => (string) ($user['full_name'] ?? ''),
        'intro'     => ["We blocked sign-ins to your account for {$seconds} seconds after {$failures} wrong passwords in a row."],
        'details'   => [
            'When'              => date('F j, Y, g:i:s A') . ' (Philippine Time)',
            'Failed attempts'   => (string) $failures,
            'Locked for'        => "{$seconds} seconds (level {$tier} of 3)",
            'IP address'        => $ip,
            'Browser / device'  => $ua !== '' ? $ua : 'Unknown',
        ],
        'button'    => ['label' => 'Reset my password', 'url' => $resetLink],
        'outro'     => ['If this was you, wait for the lock to end and try again. If it wasn\'t, reset your password now.'],
        'note'      => 'We never include passwords in emails, and we will never ask for yours.',
    ]);
    $body     = $mail['html'];
    $bodyText = $mail['text'];

    $ok = send_email($to, (string)($user['full_name'] ?? 'User'), $subject, $body, $bodyText);
    log_event($pdo, 'alert_email_sent', 'user', $uid ?: null, $to, ['tier' => $tier, 'failures' => $failures, 'ip' => $ip]);
    return $ok;
}

/**
 * Send a password-changed alert (handbook §9, "Your password was changed").
 */
function send_password_changed_alert(PDO $pdo, array $user): bool
{
    $to  = (string)($user['email'] ?? '');
    $uid = (string) ($user['id'] ?? '');
    if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) { return false; }

    $mail = email_layout([
        'preheader' => 'Your GP Collective password was just changed.',
        'eyebrow'   => 'Account update',
        'title'     => 'Your password was changed',
        'name'      => (string) ($user['full_name'] ?? ''),
        'intro'     => ['The password for your GP Collective account was just changed. You can sign in with the new one now.'],
        'details'   => [
            'When'             => date('F j, Y, g:i A') . ' (Philippine Time)',
            'IP address'       => client_ip(),
        ],
        'button'    => ['label' => 'I didn\'t do this — reset password', 'url' => APP_BASE_URL . '/forgot_password.php'],
        'outro'     => ["If this was you, there's nothing else to do."],
        'note'      => 'We never include passwords in emails, and we will never ask for yours.',
    ]);
    $ok = send_email($to, (string)($user['full_name'] ?? 'User'), 'Your GP Collective password was changed', $mail['html'], $mail['text']);
    log_event($pdo, 'alert_email_sent', 'user', $uid ?: null, $to, ['reason' => 'password_changed']);
    return $ok;
}
