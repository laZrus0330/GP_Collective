<?php
declare(strict_types=1);

/**
 * admin/monitoring.php — Security Events Logging & Intrusion Dashboard
 * ─────────────────────────────────────────────────────────────────────────────
 * Real-time monitoring hub for administrative review of authentication events,
 * brute-force lockout activity, system health, and audit trail records.
 */

require_once __DIR__ . '/includes/auth_guard.php';
require_once __DIR__ . '/../includes/services/lockout.php';

// Handelbook §13.1 — only the admin role may open the dashboard.
if (($current_admin['role'] ?? '') !== 'admin') {
    log_event($pdo, 'ADMIN_ACCESS_DENIED', 'admin', (int)($_SESSION['admin_id'] ?? 0),
              $_SESSION['admin_username'] ?? null, ['page' => 'monitoring']);
    die('Access denied');
}
log_event($pdo, 'ADMIN_VIEWED_DASHBOARD', 'admin', (int)($_SESSION['admin_id'] ?? 0), $_SESSION['admin_username'] ?? null);

$page_title  = 'Security Monitoring';
$active_page = 'monitoring';

// ── 1. Filters & Search Parameters ───────────────────────────────────────────
$severity_filter = trim($_GET['severity'] ?? 'all');
$event_filter    = trim($_GET['event_type'] ?? 'all');
$search_query    = trim($_GET['search'] ?? '');
$page            = max(1, (int) ($_GET['page'] ?? 1));
$per_page        = 25;
$offset          = ($page - 1) * $per_page;

// ── 2. Handle Unlock Account Quick Action ─────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = trim($_POST['action'] ?? '');

    if ($action === 'unlock_account') {
        $actorType  = trim($_POST['actor_type'] ?? 'user');
        $identifier = trim($_POST['identifier'] ?? '');
        $adminId    = (int) ($current_admin['id'] ?? 0);

        if (!empty($identifier)) {
            manual_unlock($pdo, $actorType, $identifier, $adminId);
            flash_set('success', "Account {$identifier} unlocked successfully.");
        }
        header('Location: monitoring.php');
        exit();
    }
}

// ── 3. Gather Dashboard Metrics (Past 24 Hours) ──────────────────────────────
$stats = [
    'logins_success'   => 0,
    'logins_failed'    => 0,
    'critical_alerts'  => 0,
    'active_lockouts'  => 0,
];

try {
    // Logins Success (24h)
    $stats['logins_success'] = (int) $pdo->query(
        "SELECT COUNT(*) FROM security_events
         WHERE event_type = 'login_success'
           AND created_at >= (CURRENT_TIMESTAMP - INTERVAL 24 HOUR)"
    )->fetchColumn();

    // Logins Failed (24h)
    $stats['logins_failed'] = (int) $pdo->query(
        "SELECT COUNT(*) FROM security_events
         WHERE event_type IN ('login_failed', 'otp_failed')
           AND created_at >= (CURRENT_TIMESTAMP - INTERVAL 24 HOUR)"
    )->fetchColumn();

    // Security Incidents / Warnings (24h)
    $stats['critical_alerts'] = (int) $pdo->query(
        "SELECT COUNT(*) FROM security_events
         WHERE severity IN ('warning', 'critical')
           AND created_at >= (CURRENT_TIMESTAMP - INTERVAL 24 HOUR)"
    )->fetchColumn();

    // Active Lockouts Count
    $active_lockouts = get_active_lockouts($pdo);
    $stats['active_lockouts'] = count($active_lockouts);

} catch (Exception $e) {
    error_log('[GP Collective] Monitoring metric query error: ' . $e->getMessage());
    $active_lockouts = [];
}

// ── 4. Hourly Activity Data (Past 24 Hours) for SVG Chart ───────────────────
$hourly_labels = [];
$hourly_success = [];
$hourly_failed = [];

try {
    $res = $pdo->query(
        "SELECT 
            DATE_FORMAT(created_at, '%Y-%m-%d %H:00:00') AS hr,
            SUM(CASE WHEN event_type = 'login_success' THEN 1 ELSE 0 END) AS success_cnt,
            SUM(CASE WHEN event_type IN ('login_failed', 'lockout', 'captcha_failed', 'otp_failed') THEN 1 ELSE 0 END) AS fail_cnt
         FROM security_events
         WHERE created_at >= (CURRENT_TIMESTAMP - INTERVAL 24 HOUR)
         GROUP BY hr
         ORDER BY hr ASC"
    );
    $rawHourly = $res ? $res->fetchAll() : [];

    $hourlyMap = [];
    foreach ($rawHourly as $row) {
        $hourlyMap[$row['hr']] = [
            'success' => (int) $row['success_cnt'],
            'failed'  => (int) $row['fail_cnt'],
        ];
    }

    // Build complete 24-hour continuous series
    $now = time();
    for ($i = 23; $i >= 0; $i--) {
        $slotTime = $now - ($i * 3600);
        $slotKey  = date('Y-m-d H:00:00', $slotTime);
        $hourly_labels[]  = date('ga', $slotTime);
        $hourly_success[] = $hourlyMap[$slotKey]['success'] ?? 0;
        $hourly_failed[]  = $hourlyMap[$slotKey]['failed'] ?? 0;
    }
} catch (Exception $e) {
    error_log('[GP Collective] Hourly monitoring query error: ' . $e->getMessage());
}

$chart_max = max(1, max(array_merge($hourly_success, $hourly_failed)));

// ── 5. Top 5 IPs in the last 24 hours + blocked state (handbook §13.2 #3) ────
$top_ips = [];
try {
    $res = $pdo->query(
        "SELECT 
            ip_address,
            COUNT(*) AS total_events,
            SUM(CASE WHEN event_type IN ('login_failed', 'otp_failed', 'lockout') THEN 1 ELSE 0 END) AS failed_attempts,
            SUM(CASE WHEN severity = 'critical' THEN 1 ELSE 0 END) AS critical_count,
            MAX(created_at) AS last_seen
         FROM security_events
         WHERE created_at >= (CURRENT_TIMESTAMP - INTERVAL 24 HOUR)
           AND ip_address IS NOT NULL AND ip_address != ''
         GROUP BY ip_address
         ORDER BY failed_attempts DESC, total_events DESC
         LIMIT 5"
    );
    $top_ips = $res ? $res->fetchAll() : [];
    foreach ($top_ips as $k => $row) {
        $chk = $pdo->prepare('SELECT id FROM ip_blocks WHERE ip_address = ? AND expires_at > NOW() LIMIT 1');
        $chk->execute([$row['ip_address']]);
        $top_ips[$k]['blocked'] = (bool) $chk->fetch();
    }
} catch (Exception $e) {
    error_log('[GP Collective] Top IPs query error: ' . $e->getMessage());
}

// ── 4b. Security flags from monitor.php (handbook §13.2 #4) ─────────────────
$flags = [];
try {
    $flags = $pdo->query(
        'SELECT id, flag_type, target, severity, flagged_at FROM security_flags ORDER BY flagged_at DESC LIMIT 50'
    )->fetchAll();
} catch (PDOException $e) {
    error_log('[GP Collective] security_flags query error: ' . $e->getMessage());
}

// ── 6. Filterable Security Events Table ──────────────────────────────────────
$where_parts = ['1=1'];
$bind_values = [];

if ($severity_filter !== 'all' && in_array($severity_filter, ['info', 'warning', 'critical'], true)) {
    $where_parts[] = 'severity = ?';
    $bind_values[] = $severity_filter;
}

if ($event_filter !== 'all') {
    $where_parts[] = 'event_type = ?';
    $bind_values[] = $event_filter;
}

if (!empty($search_query)) {
    $where_parts[] = '(identifier LIKE ? OR ip_address LIKE ? OR event_type LIKE ?)';
    $q = '%' . $search_query . '%';
    $bind_values   = array_merge($bind_values, [$q, $q, $q]);
}

$where_sql = implode(' AND ', $where_parts);

$total_events = 0;
$events_list = [];

try {
    // Total count for pagination
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM security_events WHERE {$where_sql}");
    $stmt->execute($bind_values);
    $total_events = (int) $stmt->fetchColumn();

    // Page items
    $stmt = $pdo->prepare(
        "SELECT id, event_type, actor_type, actor_id, identifier, ip_address, severity, metadata, created_at
         FROM security_events
         WHERE {$where_sql}
         ORDER BY created_at DESC
         LIMIT ? OFFSET ?"
    );
    $list_values = array_merge($bind_values, [(int)$per_page, (int)$offset]);
    $stmt->execute($list_values);
    $events_list = $stmt->fetchAll();
} catch (Exception $e) {
    error_log('[GP Collective] Security events list query error: ' . $e->getMessage());
}

$total_pages = max(1, (int) ceil($total_events / $per_page));

// Available distinct event types for filter dropdown
$distinct_events = [];
try {
    $res = $pdo->query("SELECT DISTINCT event_type FROM security_events ORDER BY event_type ASC");
    if ($res) {
        while ($row = $res->fetch(PDO::FETCH_NUM)) {
            $distinct_events[] = $row[0];
        }
    }
} catch (Exception $e) {}

require_once __DIR__ . '/includes/views/header.php';
?>

<!-- ── Page Header ── -->
<div class="admin-page-header">
    <div class="admin-page-header__content">
        <h2 class="admin-page-header__title">Security &amp; Intrusion Monitoring</h2>
        <p class="admin-page-header__subtitle">
            Live telemetry of authentication attempts, brute-force countermeasures, and security audit events.
        </p>
    </div>
    <div class="admin-page-header__actions">
        <a href="security_settings.php" class="btn btn--outline btn--sm">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <circle cx="12" cy="12" r="3"></circle>
                <path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"></path>
            </svg>
            <span>Shield Config</span>
        </a>
        <a href="export_monitoring.php?<?= http_build_query($_GET) ?>" class="btn btn--primary btn--sm">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                <polyline points="7 10 12 15 17 10"></polyline>
                <line x1="12" y1="15" x2="12" y2="3"></line>
            </svg>
            <span>Export Audit CSV</span>
        </a>
    </div>
</div>

<!-- ── KPI Stats Grid (§13.2 #1) ── -->
<div id="dash-stats-grid" class="stats-grid" style="grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); margin-bottom: 1.75rem;">
    <!-- Successful Logins -->
    <div class="stat-card">
        <div class="stat-card__header">
            <span class="stat-card__title">Successful Sign-Ins (24h)</span>
            <div class="stat-card__icon" style="color:var(--color-success,#15803d);background:rgba(21,128,61,0.1);">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path>
                    <circle cx="9" cy="7" r="4"></circle>
                    <polyline points="16 11 18 13 22 9"></polyline>
                </svg>
            </div>
        </div>
        <div class="stat-card__value" id="dash-logins_success"><?= number_format($stats['logins_success']) ?></div>
        <div class="stat-card__desc">Legitimate student &amp; admin sessions</div>
    </div>

    <!-- Failed Logins -->
    <div class="stat-card">
        <div class="stat-card__header">
            <span class="stat-card__title">Failed Logins (24h)</span>
            <div class="stat-card__icon" style="color:var(--color-warning,#d97706);background:rgba(217,119,6,0.1);">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="12" cy="12" r="10"></circle>
                    <line x1="15" y1="9" x2="9" y2="15"></line>
                    <line x1="9" y1="9" x2="15" y2="15"></line>
                </svg>
            </div>
        </div>
        <div class="stat-card__value" id="dash-logins_failed" style="color:<?= $stats['logins_failed'] > 10 ? 'var(--color-danger,#b91c1c)' : 'inherit' ?>;">
            <?= number_format($stats['logins_failed']) ?>
        </div>
        <div class="stat-card__desc">Password or OTP challenge mismatches</div>
    </div>

    <!-- Active Lockouts -->
    <div class="stat-card">
        <div class="stat-card__header">
            <span class="stat-card__title">Active Lockouts</span>
            <div class="stat-card__icon" style="color:var(--color-danger,#b91c1c);background:rgba(185,28,28,0.1);">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect>
                    <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
                </svg>
            </div>
        </div>
        <div class="stat-card__value" style="color:<?= $stats['active_lockouts'] > 0 ? 'var(--color-danger,#b91c1c)' : 'inherit' ?>;">
            <?= number_format($stats['active_lockouts']) ?>
        </div>
        <div class="stat-card__desc">Accounts currently frozen by shield</div>
    </div>

    <!-- Critical Alerts -->
    <div class="stat-card">
        <div class="stat-card__header">
            <span class="stat-card__title">Security Incidents (24h)</span>
            <div class="stat-card__icon" style="color:#6366f1;background:rgba(99,102,241,0.1);">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path>
                    <line x1="12" y1="9" x2="12" y2="13"></line>
                    <line x1="12" y1="17" x2="12.01" y2="17"></line>
                </svg>
            </div>
        </div>
        <div class="stat-card__value" id="dash-critical_alerts"><?= number_format($stats['critical_alerts']) ?></div>
        <div class="stat-card__desc">Rate limit hits &amp; threshold events</div>
    </div>

    <!-- Accounts Locked Now (handbook §13.2 #1: "accounts locked now") -->
    <div class="stat-card">
        <div class="stat-card__header">
            <span class="stat-card__title">Accounts Locked Now</span>
            <div class="stat-card__icon" style="color:var(--color-danger,#b91c1c);background:rgba(185,28,28,0.1);">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect><path d="M7 11V7a5 5 0 0 1 10 0v4"></path></svg>
            </div>
        </div>
        <div class="stat-card__value" id="dash-accounts_locked" style="color:<?= $stats['active_lockouts'] > 0 ? 'var(--color-danger,#b91c1c)' : 'inherit' ?>;"><?= number_format($stats['active_lockouts']) ?></div>
        <div class="stat-card__desc">Fresh tier events in the last 10 minutes</div>
    </div>

    <!-- IPs Blocked Now (handbook §13.2 #1) -->
    <div class="stat-card">
        <div class="stat-card__header">
            <span class="stat-card__title">IPs Blocked Now</span>
            <div class="stat-card__icon" style="color:var(--color-danger,#b91c1c);background:rgba(185,28,28,0.1);">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path><polyline points="9 12 11 14 15 10"></polyline></svg>
            </div>
        </div>
        <div class="stat-card__value" id="dash-ips_blocked"><?= number_format((int) $pdo->query('SELECT COUNT(*) FROM ip_blocks WHERE expires_at > NOW()')->fetchColumn()) ?></div>
        <div class="stat-card__desc">IPs blocked by the new firewall rule</div>
    </div>

    <!-- OTPs Sent (handbook §13.2 #1) -->
    <div class="stat-card">
        <div class="stat-card__header">
            <span class="stat-card__title">OTPs Sent (24h)</span>
            <div class="stat-card__icon" style="color:#6366f1;background:rgba(99,102,241,0.1);">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M15 7a2 2 0 0 1-2 2 2 2 0 0 1-2-2 2 2 0 0 1 2-2 2 2 0 0 1 2 2M9 20V8h6l-2 3h2l-2 3h2l-2 4z"></path></svg>
            </div>
        </div>
        <div class="stat-card__value" id="dash-otps_sent"><?= number_format((int) $pdo->query("SELECT COUNT(*) FROM security_events WHERE event_type='otp_issued' AND created_at >= (CURRENT_TIMESTAMP - INTERVAL 24 HOUR)")->fetchColumn()) ?></div>
        <div class="stat-card__desc">One-time passwords issued</div>
    </div>

    <!-- OTPs Failed (handbook §13.2 #1) -->
    <div class="stat-card">
        <div class="stat-card__header">
            <span class="stat-card__title">OTPs Failed (24h)</span>
            <div class="stat-card__icon" style="color:var(--color-danger,#b91c1c);background:rgba(185,28,28,0.1);">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M15 7a2 2 0 0 1-2 2 2 2 0 0 1-2-2 2 2 0 0 1 2-2 2 2 0 0 1 2 2M9 20V8h6l-2 3h2l-2 3h2l-2 4z"></path></svg>
            </div>
        </div>
        <div class="stat-card__value" id="dash-otps_failed"><?= number_format((int) $pdo->query("SELECT COUNT(*) FROM security_events WHERE event_type='otp_failed' AND created_at >= (CURRENT_TIMESTAMP - INTERVAL 24 HOUR)")->fetchColumn()) ?></div>
        <div class="stat-card__desc">Rejected or expired one-time passwords</div>
    </div>

    <!-- Alert Emails Sent (handbook §13.2 #1) -->
    <div class="stat-card">
        <div class="stat-card__header">
            <span class="stat-card__title">Alert Emails Sent (24h)</span>
            <div class="stat-card__icon" style="color:#d97706;background:rgba(217,119,6,0.1);">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8.11-11-8.11a4.67 4.67 0 0 0 2.6 4.65L1 21.37a1 1 0 0 0 1.49 1.27 3.66 3.66 0 0 1-.8-.85 12 12 0 0 1 1.65-4.64L2.53 13a4.13 4.13 0 0 0 4.5 4.23c.97 0 2.32-.9 4.45-3a10.7 10.7 0 0 1 2.8 2.7 5.5 5.5 0 0 1 1.3 3.6z"></path></svg>
            </div>
        </div>
        <div class="stat-card__value" id="dash-alert_emails"><?= number_format((int) $pdo->query("SELECT COUNT(*) FROM security_events WHERE event_type='ALERT_EMAIL_SENT' AND created_at >= (CURRENT_TIMESTAMP - INTERVAL 24 HOUR)")->fetchColumn()) ?></div>
        <div class="stat-card__desc">Owners warned about their accounts</div>
    </div>
</div>

<!-- ── Interactive Hourly 24-Hour SVG Activity Chart ── -->
<div class="admin-card" style="margin-bottom: 1.75rem;">
    <div class="admin-card__header">
        <div>
            <h3 class="admin-card__title">24-Hour Authentication Telemetry</h3>
            <p style="font-size:0.8rem;color:var(--color-text-muted,#64748b);margin:0.2rem 0 0 0;">Hourly distribution of successful sign-ins vs. failed/blocked attempts</p>
        </div>
        <div style="display:flex;gap:1.25rem;align-items:center;font-size:0.8rem;">
            <div style="display:flex;align-items:center;gap:0.4rem;">
                <span style="display:inline-block;width:12px;height:12px;border-radius:3px;background:#15803d;"></span>
                <span>Success</span>
            </div>
            <div style="display:flex;align-items:center;gap:0.4rem;">
                <span style="display:inline-block;width:12px;height:12px;border-radius:3px;background:#ef4444;"></span>
                <span>Failed / Blocked</span>
            </div>
        </div>
    </div>
    <div class="admin-card__body" style="padding: 1.25rem 1.5rem;">
        <div style="width:100%;overflow-x:auto;">
            <svg viewBox="0 0 960 180" style="width:100%;min-width:680px;height:auto;display:block;">
                <!-- Grid Lines -->
                <line x1="40" y1="20" x2="940" y2="20" stroke="#f1f5f9" stroke-width="1" />
                <line x1="40" y1="60" x2="940" y2="60" stroke="#f1f5f9" stroke-width="1" />
                <line x1="40" y1="100" x2="940" y2="100" stroke="#f1f5f9" stroke-width="1" />
                <line x1="40" y1="140" x2="940" y2="140" stroke="#cbd5e1" stroke-width="1" />

                <!-- Left Y-Axis Values -->
                <text x="32" y="24" font-size="10" fill="#94a3b8" text-anchor="end"><?= $chart_max ?></text>
                <text x="32" y="84" font-size="10" fill="#94a3b8" text-anchor="end"><?= round($chart_max / 2) ?></text>
                <text x="32" y="144" font-size="10" fill="#94a3b8" text-anchor="end">0</text>

                <!-- Bars & Labels -->
                <?php
                $slotWidth = 36;
                $barW = 12;
                $baseY = 140;
                $availH = 120;

                for ($i = 0; $i < 24; $i++):
                    $xGroup = 55 + ($i * $slotWidth);
                    $sVal = $hourly_success[$i] ?? 0;
                    $fVal = $hourly_failed[$i] ?? 0;

                    $sHeight = max(2, (int) round(($sVal / $chart_max) * $availH));
                    $fHeight = max(2, (int) round(($fVal / $chart_max) * $availH));
                ?>
                    <!-- Success Bar (Green) -->
                    <rect x="<?= $xGroup ?>" y="<?= $baseY - ($sVal > 0 ? $sHeight : 0) ?>" width="<?= $barW ?>" height="<?= $sVal > 0 ? $sHeight : 0 ?>"
                          fill="#15803d" rx="2" opacity="0.85">
                        <title><?= $hourly_labels[$i] ?>: <?= $sVal ?> Successes</title>
                    </rect>

                    <!-- Failed Bar (Red) -->
                    <rect x="<?= $xGroup + $barW + 2 ?>" y="<?= $baseY - ($fVal > 0 ? $fHeight : 0) ?>" width="<?= $barW ?>" height="<?= $fVal > 0 ? $fHeight : 0 ?>"
                          fill="#ef4444" rx="2" opacity="0.85">
                        <title><?= $hourly_labels[$i] ?>: <?= $fVal ?> Failed</title>
                    </rect>

                    <!-- Time label every 2 hours -->
                    <?php if ($i % 2 === 0): ?>
                        <text x="<?= $xGroup + 12 ?>" y="162" font-size="10" fill="#64748b" text-anchor="middle"><?= $hourly_labels[$i] ?></text>
                    <?php endif; ?>
                <?php endfor; ?>
            </svg>
        </div>
    </div>
</div>

<div style="display:grid;grid-template-columns: 1fr 1fr; gap:1.75rem; margin-bottom: 1.75rem;">
    <!-- Active Lockouts Quick Table -->
    <div class="admin-card">
        <div class="admin-card__header">
            <h3 class="admin-card__title">Active Account Lockouts (<?= count($active_lockouts) ?>)</h3>
            <span class="badge badge--danger"><?= count($active_lockouts) ?> Frozen</span>
        </div>
        <div class="admin-card__body" style="padding:0;">
            <?php if (empty($active_lockouts)): ?>
                <div style="padding:2rem;text-align:center;color:var(--color-text-muted,#64748b);font-size:0.875rem;">
                    <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" style="margin:0 auto 0.5rem auto;display:block;color:var(--color-success,#15803d);">
                        <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path>
                        <polyline points="9 12 11 14 15 10"></polyline>
                    </svg>
                    No accounts are currently locked out.
                </div>
            <?php else: ?>
                <div class="table-wrapper">
                    <table class="admin-table">
                        <thead>
                            <tr>
                                <th>Account</th>
                                <th>Type</th>
                                <th>Locked Until</th>
                                <th style="text-align:right;">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($active_lockouts as $lock): ?>
                                <tr>
                                    <td><strong><?= e($lock['identifier']) ?></strong></td>
                                    <td><span class="badge badge--neutral"><?= e($lock['actor_type']) ?></span></td>
                                    <td style="font-size:0.8rem;color:var(--color-danger,#b91c1c);"><?= !empty($lock['expires_at']) ? date('M j, g:i A', strtotime($lock['expires_at'])) : 'Active' ?></td>
                                    <td style="text-align:right;">
                                        <form method="POST" action="monitoring.php" style="display:inline;">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="unlock_account">
                                            <input type="hidden" name="actor_type" value="<?= e($lock['actor_type']) ?>">
                                            <input type="hidden" name="identifier" value="<?= e($lock['identifier']) ?>">
                                            <button type="submit" class="btn btn--outline btn--sm" style="color:var(--color-success);border-color:var(--color-success);">
                                                Unlock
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

    <!-- Top Flagged IPs (Past 7 Days) -->
    <div id="dash-top-ips-grid" class="admin-card">
        <div class="admin-card__header">
            <h3 class="admin-card__title">Top Attacking / Flagged IPs (24 Hours, With Blocked State)</h3>
            <span class="badge badge--neutral">Threat Matrix</span>
        </div>
        <div class="admin-card__body" style="padding:0;">
            <?php if (empty($top_ips)): ?>
                <div style="padding:2rem;text-align:center;color:var(--color-text-muted,#64748b);font-size:0.875rem;">
                    No suspicious IP patterns recorded in the past 7 days.
                </div>
            <?php else: ?>
                <div class="table-wrapper">
                    <table class="admin-table">
                        <thead>
                            <tr>
                                <th>IP Address</th>
                                <th>Failed Attempts</th>
                                <th>Total Events</th>
                                <th>Last Seen</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($top_ips as $ipRow): ?>
                                <tr>
                                    <td><code><?= e($ipRow['ip_address']) ?></code></td>
                                    <td>
                                        <span class="badge <?= $ipRow['failed_attempts'] > 5 ? 'badge--danger' : 'badge--warning' ?>">
                                            <?= (int) $ipRow['failed_attempts'] ?> fails
                                        </span>
                                    </td>
                                    <td><?= (int) $ipRow['total_events'] ?></td>
                                    <td><?= !empty($ipRow['blocked']) ? '<span class="badge badge--danger">Blocked</span>' : '<span class="badge badge--neutral">—</span>' ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- ── Monitoring Flags (handbook §13.2 #4) ── -->
<div id="dash-flags-grid" class="admin-card" style="margin-bottom: 1.75rem;">
    <div class="admin-card__header">
        <h3 class="admin-card__title">Security Flags</h3>
        <span class="badge badge--neutral"><?= count($flags) ?> flag(s)</span>
    </div>
    <div class="admin-card__body" style="padding:0;">
        <?php if (empty($flags)): ?>
            <div style="padding:2rem;text-align:center;color:var(--color-text-muted,#64748b);font-size:0.875rem;">
                No flags written yet — run `php scripts/monitor.php` to detect and flag attack patterns.
            </div>
        <?php else: ?>
            <div class="table-wrapper">
                <table class="admin-table">
                    <thead><tr><th>Pattern</th><th>Target</th><th>Severity</th><th>Found</th></tr></thead>
                    <tbody>
                        <?php foreach ($flags as $f): ?>
                        <tr>
                            <td><?= e($f['flag_type']) ?></td>
                            <td><strong><?= e($f['target'] ?? '') ?></strong></td>
                            <td><span class="badge badge--<?= e($f['severity'] ?? 'neutral') ?>"><?= e($f['severity'] ?? '—') ?></span></td>
                            <td style="font-size:0.8rem;color:var(--color-text-muted,#64748b);"><?= isset($f['flagged_at']) ? date('M j, g:i A', strtotime($f['flagged_at'])) : '' ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- ── Latest Events (handbook §13.2 #5: latest 50, filters) ── -->
<div id="dash-recent-events" class="admin-card" style="margin-bottom: 1.75rem;">
    <div class="admin-card__header">
        <h3 class="admin-card__title">Recent Events</h3>
        <span class="badge badge--neutral">Latest 50</span>
    </div>
    <form method="GET" action="monitoring.php" id="recent-events-filters" style="display:flex;gap:0.5rem;align-items:center;flex-wrap:wrap;margin-bottom:0.75rem;">
        <input type="text" name="username" placeholder="Username" class="form-control" style="width:200px;padding:0.35rem 0.65rem;font-size:0.85rem;" value="<?= e($_GET['username'] ?? '') ?>">
        <input type="text" name="event_type" placeholder="Event type" class="form-control" style="width:160px;padding:0.35rem 0.65rem;font-size:0.85rem;" value="<?= e($_GET['event_type'] ?? '') ?>">
        <input type="date" name="date_from" class="form-control" style="width:140px;padding:0.35rem 0.65rem;font-size:0.85rem;" value="<?= e($_GET['date_from'] ?? '') ?>">
        <input type="date" name="date_to" class="form-control" style="width:140px;padding:0.35rem 0.65rem;font-size:0.85rem;" value="<?= e($_GET['date_to'] ?? '') ?>">
        <button type="submit" class="btn btn--secondary btn--sm">Filter</button>
    </form>
    <div class="admin-card__body" style="padding:0;">
        <?php $recentRows = array_slice($events_list, 0, 50); ?>
        <?php if (empty($recentRows)): ?>
            <div style="padding:3rem;text-align:center;color:var(--color-text-muted,#64748b);font-size:0.875rem;">No events yet.</div>
        <?php else: ?>
            <div class="table-wrapper">
                <table class="admin-table">
                    <thead><tr><th>Time</th><th>Severity</th><th>Event Type</th><th>Username / ID</th><th>IP</th><th>Details</th></tr></thead>
                    <tbody>
                        <?php foreach ($recentRows as $ev): ?>
                        <tr>
                            <td style="font-size:0.8rem;color:var(--color-text-muted,#64748b);white-space:nowrap;"><?= date('M j, g:i A', strtotime($ev['created_at'])) ?></td>
                            <td><span class="badge badge--<?= e($ev['severity'] ?? 'info') ?>"><?= e($ev['severity'] ?? 'info') ?></span></td>
                            <td><?= e($ev['event_type'] ?? '') ?></td>
                            <td><strong><?= e($ev['identifier'] ?? $ev['actor_id'] ?? '') ?></strong></td>
                            <td><code><?= e($ev['ip_address'] ?? '') ?></code></td>
                            <td style="max-width:200px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;font-size:0.8rem;">
                                <?= isset($ev['metadata']) && $ev['metadata'] !== '' ? e($ev['metadata']) : '' ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- ── Filterable Security Events Audit Trail ── -->
<div class="admin-card">
    <div class="admin-card__header" style="flex-wrap: wrap; gap: 1rem;">
        <div>
            <h3 class="admin-card__title">Security Events Audit Trail (<?= number_format($total_events) ?>)</h3>
            <p style="font-size:0.8rem;color:var(--color-text-muted,#64748b);margin:0.2rem 0 0 0;">Comprehensive chronological ledger of all access and shield events</p>
        </div>

        <!-- Filter Form -->
        <form method="GET" action="monitoring.php" style="display:flex;gap:0.5rem;align-items:center;flex-wrap:wrap;">
            <!-- Severity Filter -->
            <select name="severity" class="form-control" style="width:auto;padding:0.35rem 0.65rem;font-size:0.85rem;" onchange="this.form.submit()">
                <option value="all" <?= $severity_filter === 'all' ? 'selected' : '' ?>>All Severities</option>
                <option value="info" <?= $severity_filter === 'info' ? 'selected' : '' ?>>Info Only</option>
                <option value="warning" <?= $severity_filter === 'warning' ? 'selected' : '' ?>>Warnings Only</option>
                <option value="critical" <?= $severity_filter === 'critical' ? 'selected' : '' ?>>Critical Only</option>
            </select>

            <!-- Event Type Filter -->
            <select name="event_type" class="form-control" style="width:auto;padding:0.35rem 0.65rem;font-size:0.85rem;" onchange="this.form.submit()">
                <option value="all" <?= $event_filter === 'all' ? 'selected' : '' ?>>All Event Types</option>
                <?php foreach ($distinct_events as $ev): ?>
                    <option value="<?= e($ev) ?>" <?= $event_filter === $ev ? 'selected' : '' ?>><?= e($ev) ?></option>
                <?php endforeach; ?>
            </select>

            <!-- Text Search -->
            <input type="text" name="search" value="<?= e($search_query) ?>" placeholder="Search IP or account..."
                   class="form-control" style="width:180px;padding:0.35rem 0.65rem;font-size:0.85rem;">

            <button type="submit" class="btn btn--secondary btn--sm">Filter</button>
            <?php if ($severity_filter !== 'all' || $event_filter !== 'all' || !empty($search_query)): ?>
                <a href="monitoring.php" class="btn btn--outline btn--sm" title="Clear Filters">Clear</a>
            <?php endif; ?>
        </form>
    </div>

    <div class="admin-card__body" style="padding:0;">
        <?php if (empty($events_list)): ?>
            <div style="padding:3rem;text-align:center;color:var(--color-text-muted,#64748b);">
                No security events matched the specified filter criteria.
            </div>
        <?php else: ?>
            <div class="table-wrapper">
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th>Timestamp</th>
                            <th>Severity</th>
                            <th>Event Type</th>
                            <th>Actor / Target</th>
                            <th>IP Address</th>
                            <th>Details &amp; Metadata</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($events_list as $event): ?>
                            <?php
                            $sev = $event['severity'] ?? 'info';
                            $badgeClass = 'badge--neutral';
                            if ($sev === 'warning') $badgeClass = 'badge--warning';
                            if ($sev === 'critical') $badgeClass = 'badge--danger';
                            if ($sev === 'info' && str_contains($event['event_type'], 'success')) $badgeClass = 'badge--success';
                            ?>
                            <tr>
                                <td style="white-space:nowrap;font-size:0.8rem;color:var(--color-text-muted,#64748b);">
                                    <?= date('M j, Y g:i:s A', strtotime($event['created_at'])) ?>
                                </td>
                                <td>
                                    <span class="badge <?= $badgeClass ?>"><?= strtoupper(e($sev)) ?></span>
                                </td>
                                <td>
                                    <code><?= e($event['event_type']) ?></code>
                                </td>
                                <td>
                                    <span style="font-weight:600;"><?= e($event['identifier'] ?: 'Guest / Unknown') ?></span>
                                    <span style="font-size:0.75rem;color:var(--color-text-muted,#64748b);display:block;">
                                        <?= e($event['actor_type']) ?><?= !empty($event['actor_id']) ? ' #' . (int)$event['actor_id'] : '' ?>
                                    </span>
                                </td>
                                <td>
                                    <code style="font-size:0.8rem;"><?= e($event['ip_address'] ?: '—') ?></code>
                                </td>
                                <td style="font-size:0.8rem;color:var(--color-text-muted,#64748b);max-width:320px;word-break:break-all;">
                                    <?= e($event['metadata'] ?: '—') ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- Pagination -->
            <?php if ($total_pages > 1): ?>
                <div style="padding: 1rem 1.5rem; display: flex; justify-content: space-between; align-items: center; border-top: 1px solid var(--color-border,#e2e8f0); font-size: 0.85rem;">
                    <div>Showing Page <strong><?= $page ?></strong> of <strong><?= $total_pages ?></strong></div>
                    <div style="display:flex;gap:0.4rem;">
                        <?php if ($page > 1): ?>
                            <a href="?<?= http_build_query(array_merge($_GET, ['page' => $page - 1])) ?>" class="btn btn--outline btn--sm">&laquo; Prev</a>
                        <?php endif; ?>
                        <?php if ($page < $total_pages): ?>
                            <a href="?<?= http_build_query(array_merge($_GET, ['page' => $page + 1])) ?>" class="btn btn--outline btn--sm">Next &raquo;</a>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>

<script src="assets/js/dashboard.js"></script>
<?php
require_once __DIR__ . '/includes/views/footer.php';
?>
