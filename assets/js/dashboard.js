/**
 * assets/js/dashboard.js
 * ─────────────────────────────────────────────────────────────────────────────
 * Handelbook §13.2 #5: 60-second auto-refresh of the monitoring dashboard via
 * the admin JSON endpoint. The endpoint re-checks the admin session on every
 * request, so refresh while logged out returns nothing.
 */
(function () {
    const $statsGrid = document.querySelector('#dash-stats-grid');
    const $flagsGrid = document.querySelector('#dash-flags-grid');
    const $topIpsGrid = document.querySelector('#dash-top-ips-grid');
    const $recentEvents = document.querySelector('#dash-recent-events');
    if (!$statsGrid && !$flagsGrid && !$topIpsGrid && !$recentEvents) return;

    const render = (d) => {
        const esc = (v) => { try { return (v == null ? '' : v).toString().replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]); } catch { return ''; } };

        if ($statsGrid && d.cards) {
            const c = d.cards;
            const set = (id, val, desc) => {
                const el = document.getElementById('dash-' + id);
                if (el) {
                    el.textContent = val;
                    if (id === 'logins_failed') {
                        el.classList.toggle('metric-danger', val > 10);
                    }
                    if (id === 'accounts_locked') {
                        el.classList.toggle('metric-danger', val > 0);
                    }
                }
                const dd = document.getElementById('dash-' + id + '-desc');
                if (dd && desc) dd.textContent = desc;
            };
            set('logins_success', c.logins_success_24h, 'Legitimate student & admin sessions');
            set('logins_failed', c.logins_failed_24h, 'Password or OTP challenge mismatches');
            set('ips_blocked', c.ips_blocked_now, 'IPs blocked by firewall rule');
            set('otps_sent', c.otps_sent_24h, 'One-time passwords issued');
            set('otps_failed', c.otps_failed_24h, 'OTP entries rejected');
            set('alert_emails', c.alert_emails_sent_24h, 'Owners warned about attacks');
            set('accounts_locked', c.accounts_locked_now);
        }

        if ($topIpsGrid && Array.isArray(d.top_ips_24h)) {
            const tbody = $topIpsGrid.querySelector('tbody') || $topIpsGrid;
            const rows = d.top_ips_24h.map(r =>
                '<tr><td><code>' + esc(r.ip) + '</code></td><td>' + esc(r.fails_24h) + '</td><td>' +
                (r.blocked ? '<span class="badge badge--danger">Blocked</span>' : '<span class="badge badge--neutral">—</span>') +
                '</td></tr>').join('');
            if (tbody) tbody.innerHTML = rows || '<tr><td class="monitoring-empty-cell" colspan="3">No failures recorded.</td></tr>';
        }

        if ($flagsGrid && Array.isArray(d.flags)) {
            const tbody = $flagsGrid.querySelector('tbody') || $flagsGrid;
            const rows = d.flags.map(f =>
                '<tr><td>' + esc(f.flag_type) + '</td><td><strong>' + esc(f.target) + '</strong></td>' +
                '<td><span class="badge badge--' + esc(f.severity) + '">' + esc(f.severity) + '</span></td></tr>').join('');
            if (tbody) tbody.innerHTML = rows || '<tr><td class="monitoring-empty-cell" colspan="3">No flags written yet.</td></tr>';
        }

        if ($recentEvents && Array.isArray(d.recent_events)) {
            const tbody = $recentEvents.querySelector('tbody') || $recentEvents;
            const rows = d.recent_events.slice(0, 50).map(ev =>
                '<tr><td class="monitoring-event-time">' + esc(ev.created_at) + '</td>' +
                '<td><span class="badge badge--' + esc(ev.severity || 'info') + '">' + esc(ev.severity || 'info') + '</span></td>' +
                '<td>' + esc(ev.event_type) + '</td><td><strong>' + esc(ev.email || ev.actor_id || '') + '</strong></td>' +
                '<td><code>' + esc(ev.ip_address) + '</code></td><td class="monitoring-event-details">' + esc(ev.details || '') + '</td></tr>').join('');
            if (tbody) tbody.innerHTML = rows || '<tr><td class="monitoring-empty-cell" colspan="6">No events.</td></tr>';
        }
    };

    const load = () => {
        fetch('api/dashboard_stats.php')
            .then(r => r.json())
            .then(d => { if (!d || d.error) return; render(d); })
            .catch(() => {});
    };
    load();
    setInterval(load, 60000); // handbook §13.2 #5 — refresh every 60 s
})();
