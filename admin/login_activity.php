<?php
declare(strict_types=1);

/**
 * admin/login_activity.php — Login Activity
 * ─────────────────────────────────────────────────────────────────────────────
 * Every sign-in, sign-in failure, code, sign-out and lockout, for students
 * and admins, from the security_events log. Read-only: nothing here edits or
 * deletes a log row (handbook §13.3). Opening it is itself logged (§13.4).
 */

require_once __DIR__ . '/includes/auth_guard.php';
require_once __DIR__ . '/includes/security_dashboard.php';

// Same gate as Security Monitoring (handbook §13.1)
if (($current_admin['role'] ?? '') !== 'super_admin') {
    deny_admin_access($pdo, 'admin', (int) ($_SESSION['admin_id'] ?? 0), $_SESSION['admin_username'] ?? null, ['page' => 'login_activity']);
}
log_event($pdo, 'ADMIN_VIEWED_DASHBOARD', 'admin', (int) ($_SESSION['admin_id'] ?? 0), $_SESSION['admin_username'] ?? null, ['page' => 'login_activity']);

$page_title  = 'Login Activity';
$active_page = 'login_activity';

// ── Filters (shared with the CSV export) ─────────────────────────────────────
$filters  = security_event_filters($_GET, true);
$page     = max(1, (int) ($_GET['page'] ?? 1));
$per_page = 50;

// ── Summary (last 24 hours) ──────────────────────────────────────────────────
$cards           = security_cards($pdo);
$failing_accounts = accounts_with_failures($pdo, 10);

// ── Activity list ────────────────────────────────────────────────────────────
$total  = 0;
$rows   = [];
$pager  = paginate(0, $per_page, $page);
try {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM security_events WHERE {$filters['where_sql']}");
    $stmt->execute($filters['values']);
    $total = (int) $stmt->fetchColumn();
    $pager = paginate($total, $per_page, $page);

    $stmt = $pdo->prepare(
        "SELECT id, event_type, actor_type, actor_id, email, ip_address, user_agent, severity, details, created_at
         FROM security_events
         WHERE {$filters['where_sql']}
         ORDER BY created_at DESC, id DESC
         LIMIT ? OFFSET ?"
    );
    $stmt->execute(array_merge($filters['values'], [$pager['per_page'], $pager['offset']]));
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log('[GP Collective] login activity query error: ' . $e->getMessage());
}

$export_query = http_build_query(array_merge(array_diff_key($_GET, ['page' => 1]), ['scope' => 'login']));

require_once __DIR__ . '/includes/views/header.php';
?>

<!-- ── Page Header ── -->
<div class="admin-page-header">
    <div class="admin-page-header__content">
        <h2 class="admin-page-header__title">Login Activity</h2>
        <p class="admin-page-header__subtitle">
            Every sign-in, failed attempt, verification code, sign-out and lockout for students and admins.
        </p>
    </div>
    <div class="admin-page-header__actions">
        <a href="monitoring.php" class="btn btn--outline btn--sm">Security Monitoring</a>
        <a href="export_monitoring.php?<?= e($export_query) ?>" class="btn btn--primary btn--sm">Export CSV</a>
    </div>
</div>

<!-- ── Last 24 hours ── -->
<div class="stats-grid monitoring-stats-grid">
    <div class="stat-card">
        <div class="stat-card__header"><span class="stat-card__title">Signed In (24h)</span></div>
        <div class="stat-card__value"><?= number_format($cards['signed_in']) ?></div>
        <div class="stat-card__desc">Password and code both correct</div>
    </div>
    <div class="stat-card">
        <div class="stat-card__header"><span class="stat-card__title">Failed Sign-Ins (24h)</span></div>
        <div class="stat-card__value <?= $cards['failed'] > 10 ? 'metric-danger' : '' ?>"><?= number_format($cards['failed']) ?></div>
        <div class="stat-card__desc">Wrong password, CAPTCHA, locked or disabled account</div>
    </div>
    <div class="stat-card">
        <div class="stat-card__header"><span class="stat-card__title">Wrong Codes (24h)</span></div>
        <div class="stat-card__value"><?= number_format($cards['codes_failed']) ?></div>
        <div class="stat-card__desc">Verification codes that were wrong or expired</div>
    </div>
    <div class="stat-card">
        <div class="stat-card__header"><span class="stat-card__title">Accounts Locked Now</span></div>
        <div class="stat-card__value <?= $cards['accounts_locked'] > 0 ? 'metric-danger' : '' ?>"><?= number_format($cards['accounts_locked']) ?></div>
        <div class="stat-card__desc"><a href="security_settings.php">Unlock in Security Settings</a></div>
    </div>
</div>

<!-- ── Accounts with failures ── -->
<div class="card monitoring-card-margin-bottom">
    <div class="card__header">
        <div>
            <h3 class="card__title">Accounts With Failed Sign-Ins (24 Hours)</h3>
            <p class="monitoring-p-font-size-color">Wrong passwords and wrong codes per account, with the last time it signed in successfully</p>
        </div>
    </div>
    <div class="card__body u-p-0">
        <?php if (empty($failing_accounts)): ?>
            <?php render_empty_state('No failed sign-ins in the last 24 hours'); ?>
        <?php else: ?>
            <div class="table-wrapper">
                <table class="table">
                    <thead>
                        <tr><th>Account</th><th>Portal</th><th>Failures</th><th>From IPs</th><th>Last Failure</th><th>Last Sign-In</th><th>Status</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($failing_accounts as $a): ?>
                        <tr>
                            <td>
                                <a href="login_activity.php?<?= e(http_build_query(['username' => $a['email']])) ?>"><strong><?= e($a['email']) ?></strong></a>
                            </td>
                            <td><span class="badge badge--neutral"><?= $a['actor_type'] === 'admin' ? 'Admin' : 'Student' ?></span></td>
                            <td><span class="badge <?= (int) $a['fails'] >= 5 ? 'badge--danger' : 'badge--warning' ?>"><?= (int) $a['fails'] ?></span></td>
                            <td><?= (int) $a['ips'] ?></td>
                            <td class="monitoring-td-font-size-color"><?= e(format_datetime($a['last_fail'])) ?></td>
                            <td class="monitoring-td-font-size-color"><?= $a['last_ok'] !== '' ? e($a['last_ok']) : 'Never' ?></td>
                            <td><?= $a['locked'] ? '<span class="badge badge--danger">Locked</span>' : '<span class="badge badge--neutral">—</span>' ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- ── Activity ── -->
<div class="card">
    <div class="card__header monitoring-card-header-flex-wrap-gap">
        <div>
            <h3 class="card__title">Sign-In History (<?= number_format($total) ?>)</h3>
            <p class="monitoring-p-font-size-color">Newest first, 50 per page</p>
        </div>
    </div>

    <div class="u-p-16-20">
        <form method="GET" action="login_activity.php" class="filter-bar u-mb-0">
            <select name="outcome" class="form-select" aria-label="Result">
                <option value="all">All results</option>
                <?php foreach (security_group_labels() as $key => $label): ?>
                    <option value="<?= e($key) ?>" <?= $filters['outcome'] === $key ? 'selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="portal" class="form-select" aria-label="Portal">
                <option value="all">Students and admins</option>
                <option value="user" <?= $filters['portal'] === 'user' ? 'selected' : '' ?>>Students only</option>
                <option value="admin" <?= $filters['portal'] === 'admin' ? 'selected' : '' ?>>Admins only</option>
            </select>
            <input type="text" name="username" class="form-control" placeholder="Account (email or username)" aria-label="Account" value="<?= e($filters['username']) ?>">
            <input type="text" name="ip" class="form-control" placeholder="IP address" aria-label="IP address" value="<?= e($filters['ip']) ?>">
            <input type="date" name="date_from" class="form-control" aria-label="From date" value="<?= e($filters['date_from']) ?>">
            <input type="date" name="date_to" class="form-control" aria-label="To date" value="<?= e($filters['date_to']) ?>">
            <button type="submit" class="btn btn--secondary btn--sm">Filter</button>
            <?php if ($filters['filtered']): ?>
                <a href="login_activity.php" class="btn btn--outline btn--sm">Clear</a>
            <?php endif; ?>
        </form>
    </div>

    <div class="card__body u-p-0">
        <?php if (empty($rows)): ?>
            <?php $filters['filtered'] ? render_no_matches('sign-in events', 'login_activity.php', $filters['username'] !== '' ? $filters['username'] : $filters['ip'])
                                       : render_empty_state('No sign-in activity yet', 'Sign-ins, failed attempts and codes show here.'); ?>
        <?php else: ?>
            <div class="table-wrapper">
                <table class="table">
                    <thead>
                        <tr><th>Time</th><th>Result</th><th>Event</th><th>Account</th><th>IP Address</th><th>Device</th><th>Details</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $r): ?>
                            <?php $group = security_event_group((string) $r['event_type']); ?>
                            <tr>
                                <td class="monitoring-td-white-space-font-size"><?= e(date('M j, Y g:i:s A', strtotime((string) $r['created_at']))) ?></td>
                                <td><span class="badge <?= e(security_event_badge((string) $r['event_type'], (string) $r['severity'])) ?>"><?= e(security_group_labels()[$group] ?? 'Other') ?></span></td>
                                <td title="<?= e($r['event_type']) ?>"><?= e(event_label((string) $r['event_type'])) ?></td>
                                <td>
                                    <span class="u-font-semibold"><?= e($r['email'] ?: 'Unknown') ?></span>
                                    <span class="monitoring-span-font-size-color"><?= $r['actor_type'] === 'admin' ? 'Admin' : 'Student' ?></span>
                                </td>
                                <td><code class="activity-log-table-code-font-size"><?= e($r['ip_address'] ?: '—') ?></code></td>
                                <td class="monitoring-td-font-size-color" title="<?= e($r['user_agent'] ?? '') ?>"><?= e(device_summary($r['user_agent'])) ?></td>
                                <td class="monitoring-event-details" title="<?= e(event_details($r['details'])) ?>"><?= e(event_details($r['details']) ?: '—') ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?= pagination_links($pager, $_GET) ?>
        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/includes/views/footer.php'; ?>
