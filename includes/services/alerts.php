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

/**
 * Whether an alert of this tier was sent for this user within 10 minutes.
 */
function tier_alert_recently_sent(PDO $pdo, int $userId, int $tier): bool
{
    if ($userId <= 0) { return false; }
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
    $uid = (int)($user['id'] ?? 0);
    if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) { return false; }

    $ip       = client_ip();
    $ua       = user_agent();
    $resetLink = APP_BASE_URL . '/forgot_password.php';
    $subject   = match ($tier) {
        1 => 'Failed sign-in attempts on your account',
        2 => 'Multiple failed sign-in attempts on your account',
        default => 'Failed sign-in attempts on your account',
    };

    $body = "<h2>Failed sign-in attempts on your account</h2>"
          . "<p>We detected {$failures} failed sign-in attempts on your account "
          . "and locked it for {$tier}. (Tier {$tier}) at " . date('Y-m-d H:i:s P', strtotime('now')) . ".</p>"
          . "<p><strong>Date and time:</strong> " . date('F j, Y, g:i:s a T') . " (Philippine Time)</p>"
          . "<p><strong>IP address:</strong> " . htmlspecialchars($ip) . "</p>"
          . "<p><strong>Browser/Device (user agent):</strong> " . htmlspecialchars($ua) . "</p>"
          . "<p>If this was not you, <a href=\"{$resetLink}\">reset your password now</a>.</p>";

    $bodyText = strip_tags(str_replace(['<br>', '<br/>', '</p>'], "\n", $body));

    $ok = send_email($to, (string)($user['full_name'] ?? 'User'), $subject, $body, $bodyText);
    log_event($pdo, 'alert_email_sent', 'user', $uid, $to, ['tier' => $tier, 'failures' => $failures, 'ip' => $ip]);
    return $ok;
}

/**
 * Send a password-changed alert (handbook §9, "Your password was changed").
 */
function send_password_changed_alert(PDO $pdo, array $user): bool
{
    $to  = (string)($user['email'] ?? '');
    $uid = (int)($user['id'] ?? 0);
    if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) { return false; }

    $body = "<h2>Your password was changed</h2>"
          . "<p>Your password was successfully changed at " . date('Y-m-d H:i:s T') . ".</p>";
    $ok = send_email($to, (string)($user['full_name'] ?? 'User'), 'Your password was changed', $body);
    log_event($pdo, 'alert_email_sent', 'user', $uid, $to, ['reason' => 'password_changed']);
    return $ok;
}
