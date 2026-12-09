<?php
declare(strict_types=1);

/**
 * admin/includes/security_dashboard.php — Shared security dashboard queries
 * ─────────────────────────────────────────────────────────────────────────────
 * One place for the numbers on Security Monitoring, Login Activity and the
 * 60-second refresh endpoint (api/dashboard_stats.php), so the three always
 * agree. Read-only: SELECTs only (handbook §13.3, the logs are never edited).
 *
 * Needs: $pdo, includes/services/lockout.php (get_active_lockouts).
 */

require_once __DIR__ . '/../../includes/services/lockout.php';

/**
 * The security_events types behind each sign-in result, user and admin
 * together. These are the names the code actually logs (see log_event calls).
 */
function security_event_groups(): array
{
    return [
        // Fully signed in: after the password AND the emailed code
        'signed_in'   => ['login_success', 'admin_login_success'],
        // Stopped at the password step
        'failed'      => ['login_failed', 'admin_login_failed',
                          'login_blocked_locked', 'admin_login_blocked_locked',
                          'login_attempt_suspended', 'admin_login_attempt_deactivated',
                          'captcha_failed_login', 'admin_captcha_failed',
                          'otp_refused_inactive_account'],
        'code_sent'   => ['otp_issued', 'login_otp_issued', 'admin_otp_issued',
                          'otp_resend', 'admin_otp_resend'],
        'code_failed' => ['otp_failed', 'admin_otp_failed'],
        'signed_out'  => ['logout', 'session_expired', 'session_lifetime_expired', 'session_revoked', 'global_session_invalidated'],
        'lockout'     => ['LOCKOUT_TIER_1', 'LOCKOUT_TIER_2', 'LOCKOUT_TIER_3', 'IP_BLOCKED',
                          'account_locked_manual', 'account_unlocked_manual'],
    ];
}

/** Names shown for each group (filters, badges). */
function security_group_labels(): array
{
    return [
        'signed_in'   => 'Signed in',
        'failed'      => 'Failed sign-in',
        'code_sent'   => 'Code sent',
        'code_failed' => 'Wrong code',
        'signed_out'  => 'Signed out',
        'lockout'     => 'Lockout / block',
    ];
}

/** Every event type that belongs on the Login Activity page. */
function login_activity_types(): array
{
    return array_merge(...array_values(security_event_groups()));
}

/** "?, ?, ?" for an IN (...) list of $n values. */
function sql_placeholders(int $n): string
{
    return implode(', ', array_fill(0, max(1, $n), '?'));
}

/**
 * The group an event type belongs to ('' if none), compared without case
 * (MySQL compares them without case too, e.g. IP_BLOCKED / ip_blocked).
 */
function security_event_group(string $eventType): string
{
    $type = strtolower($eventType);
    foreach (security_event_groups() as $group => $types) {
        if (in_array($type, array_map('strtolower', $types), true)) {
            return $group;
        }
    }
    return '';
}

/** Badge colour for an event, from its group (falls back to severity). */
function security_event_badge(string $eventType, string $severity = 'info'): string
{
    return match (security_event_group($eventType)) {
        'signed_in'            => 'badge--success',
        'failed', 'lockout'    => 'badge--danger',
        'code_failed'          => 'badge--warning',
        'code_sent', 'signed_out' => 'badge--neutral',
        default                => match ($severity) {
            'critical' => 'badge--danger',
            'warning'  => 'badge--warning',
            default    => 'badge--neutral',
        },
    };
}

/** Count events of these types in the last 24 hours. */
function count_events_24h(PDO $pdo, array $types): int
{
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM security_events
         WHERE event_type IN (' . sql_placeholders(count($types)) . ')
           AND created_at >= (CURRENT_TIMESTAMP - INTERVAL 24 HOUR)'
    );
    $stmt->execute($types);
    return (int) $stmt->fetchColumn();
}

/**
 * The summary cards (handbook §13.2 #1). Keys match the element IDs on the
 * page (id="dash-<key>") so the refresh script can update them by name.
 */
function security_cards(PDO $pdo): array
{
    $g = security_event_groups();
    $cards = [
        'signed_in'       => 0,
        'failed'          => 0,
        'codes_sent'      => 0,
        'codes_failed'    => 0,
        'accounts_locked' => 0,
        'ips_blocked'     => 0,
        'warnings'        => 0,
        'alert_emails'    => 0,
    ];
    try {
        $cards['signed_in']       = count_events_24h($pdo, $g['signed_in']);
        $cards['failed']          = count_events_24h($pdo, $g['failed']);
        $cards['codes_sent']      = count_events_24h($pdo, $g['code_sent']);
        $cards['codes_failed']    = count_events_24h($pdo, $g['code_failed']);
        $cards['accounts_locked'] = count(get_active_lockouts($pdo));
        $cards['ips_blocked']     = (int) $pdo->query('SELECT COUNT(*) FROM ip_blocks WHERE expires_at > NOW()')->fetchColumn();
        $cards['warnings']        = (int) $pdo->query(
            "SELECT COUNT(*) FROM security_events
             WHERE severity IN ('warning', 'critical')
               AND created_at >= (CURRENT_TIMESTAMP - INTERVAL 24 HOUR)"
        )->fetchColumn();
        $cards['alert_emails']    = count_events_24h($pdo, ['alert_email_sent']);
    } catch (PDOException $e) {
        error_log('[GP Collective] security_cards error: ' . $e->getMessage());
    }
    return $cards;
}

/**
 * Sign-ins per hour for the last 24 hours (handbook §13.2 #2): completed
 * sign-ins against failures (password, code and lockouts).
 *
 * @return array{labels: string[], success: int[], failed: int[]}
 */
function security_hourly(PDO $pdo): array
{
    $g       = security_event_groups();
    $bad     = array_merge($g['failed'], $g['code_failed'], $g['lockout']);
    $series  = ['labels' => [], 'success' => [], 'failed' => []];
    $map     = [];
    try {
        $stmt = $pdo->prepare(
            "SELECT DATE_FORMAT(created_at, '%Y-%m-%d %H:00:00') AS hr,
                    SUM(event_type IN (" . sql_placeholders(count($g['signed_in'])) . ")) AS ok_cnt,
                    SUM(event_type IN (" . sql_placeholders(count($bad)) . ")) AS bad_cnt
             FROM security_events
             WHERE created_at >= (CURRENT_TIMESTAMP - INTERVAL 24 HOUR)
             GROUP BY hr"
        );
        $stmt->execute(array_merge($g['signed_in'], $bad));
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $map[$row['hr']] = [(int) $row['ok_cnt'], (int) $row['bad_cnt']];
        }
    } catch (PDOException $e) {
        error_log('[GP Collective] security_hourly error: ' . $e->getMessage());
    }
    $now = time();
    for ($i = 23; $i >= 0; $i--) {
        $slot = $now - $i * 3600;
        $key  = date('Y-m-d H:00:00', $slot);
        $series['labels'][]  = date('ga', $slot);
        $series['success'][] = $map[$key][0] ?? 0;
        $series['failed'][]  = $map[$key][1] ?? 0;
    }
    return $series;
}

/**
 * Top IPs by failed sign-ins in the last 24 hours, with whether each is
 * blocked right now (handbook §13.2 #3).
 */
function security_top_ips(PDO $pdo, int $limit = 5): array
{
    $g   = security_event_groups();
    $bad = array_merge($g['failed'], $g['code_failed']);
    $rows = [];
    try {
        $stmt = $pdo->prepare(
            'SELECT ip_address,
                    COUNT(*) AS fails,
                    COUNT(DISTINCT email) AS accounts,
                    MAX(created_at) AS last_seen
             FROM security_events
             WHERE event_type IN (' . sql_placeholders(count($bad)) . ')
               AND created_at >= (CURRENT_TIMESTAMP - INTERVAL 24 HOUR)
               AND ip_address IS NOT NULL AND ip_address <> \'\'
             GROUP BY ip_address
             ORDER BY fails DESC, last_seen DESC
             LIMIT ' . max(1, $limit)
        );
        $stmt->execute($bad);
        $chk = $pdo->prepare('SELECT 1 FROM ip_blocks WHERE ip_address = ? AND expires_at > NOW() LIMIT 1');
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $chk->execute([$row['ip_address']]);
            $rows[] = [
                'ip'        => (string) $row['ip_address'],
                'fails'     => (int) $row['fails'],
                'accounts'  => (int) $row['accounts'],
                'last_seen' => format_datetime($row['last_seen']),
                'blocked'   => (bool) $chk->fetchColumn(),
            ];
        }
    } catch (PDOException $e) {
        error_log('[GP Collective] security_top_ips error: ' . $e->getMessage());
    }
    return $rows;
}

/** Findings written by scripts/monitor.php (handbook §13.2 #4), newest first. */
function security_flags_list(PDO $pdo, int $limit = 50): array
{
    try {
        $rows = $pdo->query(
            'SELECT id, flag_type, target, severity, flagged_at
             FROM security_flags ORDER BY flagged_at DESC, id DESC LIMIT ' . max(1, $limit)
        )->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log('[GP Collective] security_flags_list error: ' . $e->getMessage());
        return [];
    }
    foreach ($rows as $k => $r) {
        $rows[$k]['found'] = format_datetime($r['flagged_at']);
    }
    return $rows;
}

/**
 * Accounts with failed sign-ins or wrong codes in the last 24 hours, with
 * their last completed sign-in and whether they are locked right now.
 */
function accounts_with_failures(PDO $pdo, int $limit = 10): array
{
    $g    = security_event_groups();
    $bad  = array_merge($g['failed'], $g['code_failed']);
    $rows = [];
    try {
        $stmt = $pdo->prepare(
            'SELECT email, actor_type, COUNT(*) AS fails, COUNT(DISTINCT ip_address) AS ips,
                    MAX(created_at) AS last_fail
             FROM security_events
             WHERE event_type IN (' . sql_placeholders(count($bad)) . ')
               AND created_at >= (CURRENT_TIMESTAMP - INTERVAL 24 HOUR)
               AND email IS NOT NULL AND email <> \'\'
             GROUP BY email, actor_type
             ORDER BY fails DESC, last_fail DESC
             LIMIT ' . max(1, $limit)
        );
        $stmt->execute($bad);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $okStmt = $pdo->prepare(
            'SELECT MAX(created_at) FROM security_events
             WHERE email = ? AND event_type IN (' . sql_placeholders(count($g['signed_in'])) . ')'
        );
        $locked = [];
        foreach (get_active_lockouts($pdo) as $l) {
            $locked[$l['actor_type'] . '|' . strtolower($l['identifier'])] = true;
        }
        foreach ($rows as $k => $r) {
            $okStmt->execute(array_merge([$r['email']], $g['signed_in']));
            $lastOk = $okStmt->fetchColumn();
            $rows[$k]['last_ok'] = $lastOk ? format_datetime((string) $lastOk) : '';
            $rows[$k]['locked']  = isset($locked[$r['actor_type'] . '|' . strtolower((string) $r['email'])]);
        }
    } catch (PDOException $e) {
        error_log('[GP Collective] accounts_with_failures error: ' . $e->getMessage());
    }
    return $rows;
}

/** Short "Chrome on Windows" text from a user agent string. */
function device_summary(?string $ua): string
{
    $ua = (string) $ua;
    if ($ua === '') {
        return '—';
    }
    $browser = match (true) {
        str_contains($ua, 'Edg/')     => 'Edge',
        str_contains($ua, 'OPR/')     => 'Opera',
        str_contains($ua, 'Firefox/') => 'Firefox',
        str_contains($ua, 'Chrome/')  => 'Chrome',
        str_contains($ua, 'Safari/')  => 'Safari',
        str_contains($ua, 'curl/')    => 'curl',
        default                       => 'Other browser',
    };
    $os = match (true) {
        str_contains($ua, 'Android')                                  => 'Android',
        str_contains($ua, 'iPhone'), str_contains($ua, 'iPad')        => 'iOS',
        str_contains($ua, 'Windows')                                  => 'Windows',
        str_contains($ua, 'Mac OS X')                                 => 'macOS',
        str_contains($ua, 'Linux')                                    => 'Linux',
        default                                                       => '',
    };
    return $os !== '' ? "{$browser} on {$os}" : $browser;
}

/**
 * Latest events for the live table (handbook §13.2 #5: latest 50), as plain
 * text: the browser script escapes every value before showing it.
 */
function security_recent_events(PDO $pdo, int $limit = 50): array
{
    try {
        $rows = $pdo->query(
            'SELECT id, event_type, actor_type, actor_id, email, ip_address, severity, details, created_at
             FROM security_events ORDER BY id DESC LIMIT ' . max(1, $limit)
        )->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log('[GP Collective] security_recent_events error: ' . $e->getMessage());
        return [];
    }
    return array_map(static fn(array $r): array => [
        'time'     => date('M j, Y g:i:s A', strtotime((string) $r['created_at'])),
        'severity' => (string) $r['severity'],
        'badge'    => security_event_badge((string) $r['event_type'], (string) $r['severity']),
        'event'    => event_label((string) $r['event_type']),
        'type'     => (string) $r['event_type'],
        'account'  => (string) ($r['email'] ?: 'Guest / Unknown'),
        'actor'    => (string) $r['actor_type'] . ($r['actor_id'] !== null && $r['actor_id'] !== '' ? ' #' . $r['actor_id'] : ''),
        'ip'       => (string) ($r['ip_address'] ?: '—'),
        'details'  => event_details($r['details']) ?: '—',
    ], $rows);
}
