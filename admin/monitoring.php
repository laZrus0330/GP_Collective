<?php
declare(strict_types=1);

/**
 * admin/monitoring.php — Security Monitoring dashboard (handbook §13)
 * ─────────────────────────────────────────────────────────────────────────────
 * Summary cards, the 24-hour sign-in chart, locked accounts, top IPs, monitor
 * flags and the security event log with filters. Read-only except for the
 * Unlock button. The numbers come from includes/security_dashboard.php, the
 * same code as the 60-second refresh (api/dashboard_stats.php) and Login
 * Activity, so they always agree.
 */

require_once __DIR__ . '/includes/auth_guard.php';
require_once __DIR__ . '/includes/security_dashboard.php';

// Handbook §13.1 — only the admin role (super_admin) may open the dashboard.
if (($current_admin['role'] ?? '') !== 'super_admin') {
    deny_admin_access($pdo, 'admin', (int) ($_SESSION['admin_id'] ?? 0), $_SESSION['admin_username'] ?? null, ['page' => 'monitoring']);
}

// ── Unlock action (POST, then back here) ─────────────────────────────────────
require_once __DIR__ . '/includes/handlers/monitoring.inc.php';

// Reading the logs is itself logged (handbook §13.4)
log_event($pdo, 'ADMIN_VIEWED_DASHBOARD', 'admin', (int) ($_SESSION['admin_id'] ?? 0), $_SESSION['admin_username'] ?? null, ['page' => 'monitoring']);

$page_title  = 'Security Monitoring';
$active_page = 'monitoring';

// ── Dashboard data ───────────────────────────────────────────────────────────
$cards           = security_cards($pdo);
$hourly          = security_hourly($pdo);
$chart_max       = max(1, max(array_merge($hourly['success'], $hourly['failed'])));
$active_lockouts = get_active_lockouts($pdo);
$top_ips         = security_top_ips($pdo, 5);
$flags           = security_flags_list($pdo, 50);

// ── Event log: filters shared with export_monitoring.php ────────────────────
$filters  = security_event_filters($_GET);
$page     = max(1, (int) ($_GET['page'] ?? 1));
$per_page = 50;   // handbook §13.2 #5: the latest 50

$total_events = 0;
$events_list  = [];
$pager        = paginate(0, $per_page, $page);
try {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM security_events WHERE {$filters['where_sql']}");
    $stmt->execute($filters['values']);
    $total_events = (int) $stmt->fetchColumn();
    $pager        = paginate($total_events, $per_page, $page);

    $stmt = $pdo->prepare(
        "SELECT id, event_type, actor_type, actor_id, email, ip_address, severity, details, created_at
         FROM security_events
         WHERE {$filters['where_sql']}
         ORDER BY created_at DESC, id DESC
         LIMIT ? OFFSET ?"
    );
    $stmt->execute(array_merge($filters['values'], [$pager['per_page'], $pager['offset']]));
    $events_list = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log('[GP Collective] Security events list query error: ' . $e->getMessage());
}

// Event types for the dropdown
$distinct_events = [];
try {
    $distinct_events = $pdo->query('SELECT DISTINCT event_type FROM security_events ORDER BY event_type')->fetchAll(PDO::FETCH_COLUMN);
} catch (PDOException $e) {
    error_log('[GP Collective] event type list error: ' . $e->getMessage());
}

// The 60-second refresh replaces the event rows only on the unfiltered first page
$events_live = !$filters['filtered'] && $pager['page'] === 1;

$card_defs = [
    'signed_in'       => ['Signed In (24h)',        'Students and admins who finished signing in'],
    'failed'          => ['Failed Sign-Ins (24h)',  'Wrong password, CAPTCHA, locked or disabled account'],
    'codes_sent'      => ['Codes Sent (24h)',       'Verification codes emailed, including resends'],
    'codes_failed'    => ['Wrong Codes (24h)',      'Codes entered wrong or after they expired'],
    'accounts_locked' => ['Accounts Locked Now',    'Locked after repeated failed sign-ins'],
    'ips_blocked'     => ['IPs Blocked Now',        'Blocked after 10 failed sign-ins in 10 minutes'],
    'warnings'        => ['Warnings (24h)',         'Events logged as warning or critical'],
    'alert_emails'    => ['Alert Emails Sent (24h)', 'Owners warned about their accounts'],
];
$danger_when = [
    'failed'          => static fn(int $v): bool => $v > 10,
    'accounts_locked' => static fn(int $v): bool => $v > 0,
    'ips_blocked'     => static fn(int $v): bool => $v > 0,
];

require_once __DIR__ . '/includes/views/header.php';
?>

<!-- ── Page Header ── -->
<div class="admin-page-header">
    <div class="admin-page-header__content">
        <h2 class="admin-page-header__title">Security Monitoring</h2>
        <p class="admin-page-header__subtitle">
            Sign-ins, lockouts, blocked IPs and every security event. Updates every 60 seconds.
            <span class="monitoring-span-font-size-color" id="dash-updated">Updated <?= e(date('g:i:s A')) ?></span>
        </p>
    </div>
    <div class="admin-page-header__actions">
        <a href="login_activity.php" class="btn btn--outline btn--sm">Login Activity</a>
        <a href="security_settings.php" class="btn btn--outline btn--sm">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <circle cx="12" cy="12" r="3"></circle>
                <path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"></path>
            </svg>
            <span>Security Settings</span>
        </a>
        <a href="export_monitoring.php?<?= e(http_build_query(array_diff_key($_GET, ['page' => 1]))) ?>" class="btn btn--primary btn--sm">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                <polyline points="7 10 12 15 17 10"></polyline>
                <line x1="12" y1="15" x2="12" y2="3"></line>
            </svg>
            <span>Export CSV</span>
        </a>
    </div>
</div>

<!-- ── Summary cards (§13.2 #1) ── -->
<div id="dash-stats-grid" class="stats-grid monitoring-stats-grid">
    <?php foreach ($card_defs as $key => [$title, $desc]): ?>
        <?php $val = (int) $cards[$key]; $danger = isset($danger_when[$key]) && $danger_when[$key]($val); ?>
        <div class="stat-card">
            <div class="stat-card__header"><span class="stat-card__title"><?= e($title) ?></span></div>
            <div class="stat-card__value <?= $danger ? 'metric-danger' : '' ?>" id="dash-<?= e($key) ?>"
                 data-danger-over="<?= $key === 'failed' ? 10 : (isset($danger_when[$key]) ? 0 : -1) ?>"><?= number_format($val) ?></div>
            <div class="stat-card__desc"><?= e($desc) ?></div>
        </div>
    <?php endforeach; ?>
</div>

<!-- ── 24-hour chart (§13.2 #2) ── -->
<div class="card monitoring-card-margin-bottom">
    <div class="card__header">
        <div>
            <h3 class="card__title">Sign-Ins in the Last 24 Hours</h3>
            <p class="monitoring-p-font-size-color">Completed sign-ins against failed sign-ins, wrong codes and lockouts, per hour</p>
        </div>
        <div class="monitoring-div-display-gap">
            <div class="monitoring-div-display-align-items">
                <span class="monitoring-span-display-width"></span>
                <span>Signed in</span>
            </div>
            <div class="monitoring-div-display-align-items">
                <span class="monitoring-span-display-width-2"></span>
                <span>Failed / blocked</span>
            </div>
        </div>
    </div>
    <div class="card__body monitoring-card-body-padding">
        <div class="monitoring-div-width-overflow-x">
            <svg class="monitoring-svg-width-min-width" viewBox="0 0 960 180" role="img" aria-label="Sign-ins per hour in the last 24 hours">
                <line x1="40" y1="20" x2="940" y2="20" class="monitoring-chart-grid" />
                <line x1="40" y1="60" x2="940" y2="60" class="monitoring-chart-grid" />
                <line x1="40" y1="100" x2="940" y2="100" class="monitoring-chart-grid" />
                <line x1="40" y1="140" x2="940" y2="140" class="monitoring-chart-axis" />

                <text x="32" y="24" class="monitoring-chart-scale" text-anchor="end"><?= $chart_max ?></text>
                <text x="32" y="84" class="monitoring-chart-scale" text-anchor="end"><?= round($chart_max / 2) ?></text>
                <text x="32" y="144" class="monitoring-chart-scale" text-anchor="end">0</text>

                <?php
                $slotWidth = 36;
                $barW      = 12;
                $baseY     = 140;
                $availH    = 120;
                for ($i = 0; $i < 24; $i++):
                    $xGroup  = 55 + ($i * $slotWidth);
                    $sVal    = $hourly['success'][$i] ?? 0;
                    $fVal    = $hourly['failed'][$i] ?? 0;
                    $sHeight = $sVal > 0 ? max(2, (int) round(($sVal / $chart_max) * $availH)) : 0;
                    $fHeight = $fVal > 0 ? max(2, (int) round(($fVal / $chart_max) * $availH)) : 0;
                ?>
                    <rect x="<?= $xGroup ?>" y="<?= $baseY - $sHeight ?>" width="<?= $barW ?>" height="<?= $sHeight ?>" class="monitoring-chart-success" rx="2">
                        <title><?= e($hourly['labels'][$i]) ?>: <?= $sVal ?> signed in</title>
                    </rect>
                    <rect x="<?= $xGroup + $barW + 2 ?>" y="<?= $baseY - $fHeight ?>" width="<?= $barW ?>" height="<?= $fHeight ?>" class="monitoring-chart-failure" rx="2">
                        <title><?= e($hourly['labels'][$i]) ?>: <?= $fVal ?> failed or blocked</title>
                    </rect>
                    <?php if ($i % 2 === 0): ?>
                        <text x="<?= $xGroup + 12 ?>" y="162" class="monitoring-chart-hour" text-anchor="middle"><?= e($hourly['labels'][$i]) ?></text>
                    <?php endif; ?>
                <?php endfor; ?>
            </svg>
        </div>
    </div>
</div>

<div class="monitoring-div-display-grid-template-columns">
    <!-- ── Locked accounts ── -->
    <div class="card">
        <div class="card__header">
            <h3 class="card__title">Locked Accounts (<?= count($active_lockouts) ?>)</h3>
            <a href="security_settings.php" class="btn btn--outline btn--sm">Manage</a>
        </div>
        <div class="card__body u-p-0">
            <?php if (empty($active_lockouts)): ?>
                <?php render_empty_state('No accounts are locked out', 'Accounts locked after repeated failed sign-ins show here.'); ?>
            <?php else: ?>
                <div class="table-wrapper">
                    <table class="table">
                        <thead>
                            <tr><th>Account</th><th>Portal</th><th>Locked Until</th><th class="u-text-right">Action</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($active_lockouts as $lock): ?>
                                <tr>
                                    <td><strong><?= e($lock['identifier']) ?></strong></td>
                                    <td><span class="badge badge--neutral"><?= $lock['actor_type'] === 'admin' ? 'Admin' : 'Student' ?></span></td>
                                    <td class="monitoring-td-font-size-color"><?= e(date('M j, g:i A', strtotime($lock['expires_at']))) ?></td>
                                    <td class="u-text-right">
                                        <form class="u-inline" method="POST" action="monitoring.php" data-confirm="Unlock <?= e($lock['identifier']) ?>?">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="unlock_account">
                                            <input type="hidden" name="actor_type" value="<?= e($lock['actor_type']) ?>">
                                            <input type="hidden" name="identifier" value="<?= e($lock['identifier']) ?>">
                                            <button type="submit" class="btn btn--outline btn--sm monitoring-btn-color-border-color">Unlock</button>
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

    <!-- ── Top IPs (§13.2 #3) ── -->
    <div id="dash-top-ips-grid" class="card">
        <div class="card__header">
            <h3 class="card__title">Top IPs by Failed Sign-Ins (24 Hours)</h3>
        </div>
        <div class="card__body u-p-0">
            <div class="table-wrapper">
                <table class="table">
                    <thead><tr><th>IP Address</th><th>Failures</th><th>Accounts Tried</th><th>Status</th></tr></thead>
                    <tbody>
                        <?php if (empty($top_ips)): ?>
                            <tr><td class="monitoring-empty-cell" colspan="4">No failed sign-ins in the last 24 hours.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($top_ips as $ipRow): ?>
                            <tr>
                                <td><a href="login_activity.php?<?= e(http_build_query(['ip' => $ipRow['ip']])) ?>"><code><?= e($ipRow['ip']) ?></code></a></td>
                                <td><span class="badge <?= $ipRow['fails'] > 5 ? 'badge--danger' : 'badge--warning' ?>"><?= (int) $ipRow['fails'] ?></span></td>
                                <td><?= (int) $ipRow['accounts'] ?></td>
                                <td><?= $ipRow['blocked'] ? '<span class="badge badge--danger">Blocked</span>' : '<span class="badge badge--neutral">Not blocked</span>' ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- ── Monitor flags (§13.2 #4) ── -->
<div id="dash-flags-grid" class="card monitoring-card-margin-bottom">
    <div class="card__header">
        <div>
            <h3 class="card__title">Security Flags</h3>
            <p class="monitoring-p-font-size-color">Attack patterns found by the security monitor (runs every 30 minutes)</p>
        </div>
    </div>
    <div class="card__body u-p-0">
        <div class="table-wrapper">
            <table class="table">
                <thead><tr><th>Pattern</th><th>Target</th><th>Severity</th><th>Found</th></tr></thead>
                <tbody>
                    <?php if (empty($flags)): ?>
                        <tr><td class="monitoring-empty-cell" colspan="4">No suspicious activity flagged.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($flags as $f): ?>
                        <tr>
                            <td><?= e(ucfirst(str_replace('_', ' ', (string) $f['flag_type']))) ?></td>
                            <td><strong><?= e($f['target'] ?? '') ?></strong></td>
                            <td><span class="badge <?= ($f['severity'] ?? '') === 'critical' ? 'badge--danger' : (($f['severity'] ?? '') === 'warning' ? 'badge--warning' : 'badge--neutral') ?>"><?= e($f['severity'] ?? '—') ?></span></td>
                            <td class="monitoring-td-font-size-color-2"><?= e($f['found']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- ── Security event log (§13.2 #5: latest 50, filters) ── -->
<div id="dash-recent-events" class="card" data-live="<?= $events_live ? '1' : '0' ?>">
    <div class="card__header monitoring-card-header-flex-wrap-gap">
        <div>
            <h3 class="card__title">Security Events (<?= number_format($total_events) ?>)</h3>
            <p class="monitoring-p-font-size-color">Newest first, 50 per page. Logs can't be edited or deleted.</p>
        </div>
    </div>

    <div class="u-p-16-20">
        <form method="GET" action="monitoring.php#dash-recent-events" class="filter-bar u-mb-0">
            <select name="severity" class="form-select" aria-label="Severity">
                <option value="all">All severities</option>
                <?php foreach (['info' => 'Info', 'warning' => 'Warning', 'critical' => 'Critical'] as $sv => $svLabel): ?>
                    <option value="<?= $sv ?>" <?= $filters['severity'] === $sv ? 'selected' : '' ?>><?= $svLabel ?></option>
                <?php endforeach; ?>
            </select>
            <select name="event_type" class="form-select" aria-label="Event type">
                <option value="all">All event types</option>
                <?php foreach ($distinct_events as $ev): ?>
                    <option value="<?= e($ev) ?>" <?= $filters['event_type'] === $ev ? 'selected' : '' ?>><?= e(event_label((string) $ev)) ?></option>
                <?php endforeach; ?>
            </select>
            <input type="text" name="username" class="form-control" placeholder="Account (email or username)" aria-label="Account" value="<?= e($filters['username']) ?>">
            <input type="text" name="ip" class="form-control" placeholder="IP address" aria-label="IP address" value="<?= e($filters['ip']) ?>">
            <input type="date" name="date_from" class="form-control" aria-label="From date" value="<?= e($filters['date_from']) ?>">
            <input type="date" name="date_to" class="form-control" aria-label="To date" value="<?= e($filters['date_to']) ?>">
            <button type="submit" class="btn btn--secondary btn--sm">Filter</button>
            <?php if ($filters['filtered']): ?>
                <a href="monitoring.php#dash-recent-events" class="btn btn--outline btn--sm">Clear</a>
            <?php endif; ?>
        </form>
    </div>

    <div class="card__body u-p-0">
        <?php if (empty($events_list)): ?>
            <?php $filters['filtered'] ? render_no_matches('events', 'monitoring.php#dash-recent-events', $filters['username'] !== '' ? $filters['username'] : $filters['ip'])
                                       : render_empty_state('No security events yet', 'Sign-ins, sign-outs and other security events show here.'); ?>
        <?php else: ?>
            <div class="table-wrapper">
                <table class="table">
                    <thead>
                        <tr><th>Time</th><th>Severity</th><th>Event</th><th>Account</th><th>IP Address</th><th>Details</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($events_list as $event): ?>
                            <tr>
                                <td class="monitoring-td-white-space-font-size"><?= e(date('M j, Y g:i:s A', strtotime((string) $event['created_at']))) ?></td>
                                <td><span class="badge <?= e(security_event_badge((string) $event['event_type'], (string) $event['severity'])) ?>"><?= e(ucfirst((string) $event['severity'])) ?></span></td>
                                <td title="<?= e($event['event_type']) ?>"><?= e(event_label((string) $event['event_type'])) ?></td>
                                <td>
                                    <span class="u-font-semibold"><?= e($event['email'] ?: 'Guest / Unknown') ?></span>
                                    <span class="monitoring-span-font-size-color"><?= e($event['actor_type']) ?><?= ($event['actor_id'] ?? '') !== '' ? ' #' . e($event['actor_id']) : '' ?></span>
                                </td>
                                <td><code class="activity-log-table-code-font-size"><?= e($event['ip_address'] ?: '—') ?></code></td>
                                <td class="monitoring-event-details" title="<?= e(event_details($event['details'])) ?>"><?= e(event_details($event['details']) ?: '—') ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?= pagination_links($pager, $_GET) ?>
        <?php endif; ?>
    </div>
</div>

<script src="<?= e(asset_url('../assets/js/dashboard.js')) ?>"></script>
<?php require_once __DIR__ . '/includes/views/footer.php'; ?>
