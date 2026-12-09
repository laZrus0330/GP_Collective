/**
 * assets/js/dashboard.js — 60-second refresh of Security Monitoring
 * ─────────────────────────────────────────────────────────────────────────────
 * Handbook §13.2 #5. Fetches admin/api/dashboard_stats.php (which re-checks
 * the admin session every time) and updates the cards, top IPs, flags and,
 * on the unfiltered first page only, the latest 50 events. Every value is
 * escaped before it goes into the page. Loaded only by admin/monitoring.php.
 */
(function () {
    'use strict';

    const statsGrid = document.getElementById('dash-stats-grid');
    if (!statsGrid) return;

    const esc = (v) => String(v == null ? '' : v).replace(/[&<>"']/g, (c) => (
        { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]
    ));
    const fmt = (n) => Number(n || 0).toLocaleString('en-US');

    // Only known badge classes reach the page
    const BADGES = ['badge--success', 'badge--danger', 'badge--warning', 'badge--neutral'];
    const badge = (cls) => (BADGES.includes(cls) ? cls : 'badge--neutral');
    const severityBadge = (s) => (s === 'critical' ? 'badge--danger' : s === 'warning' ? 'badge--warning' : 'badge--neutral');

    const setBody = (sectionId, html) => {
        const tbody = document.querySelector('#' + sectionId + ' tbody');
        if (tbody) tbody.innerHTML = html;
    };

    const render = (d) => {
        // Cards
        Object.entries(d.cards || {}).forEach(([key, val]) => {
            const el = document.getElementById('dash-' + key);
            if (!el) return;
            el.textContent = fmt(val);
            const over = Number(el.dataset.dangerOver ?? -1);
            el.classList.toggle('metric-danger', over >= 0 && Number(val) > over);
        });

        // Top IPs (4 columns, as on the page)
        if (Array.isArray(d.top_ips)) {
            setBody('dash-top-ips-grid', d.top_ips.length
                ? d.top_ips.map((r) =>
                    '<tr><td><a href="login_activity.php?ip=' + encodeURIComponent(r.ip) + '"><code>' + esc(r.ip) + '</code></a></td>' +
                    '<td><span class="badge ' + (r.fails > 5 ? 'badge--danger' : 'badge--warning') + '">' + esc(r.fails) + '</span></td>' +
                    '<td>' + esc(r.accounts) + '</td>' +
                    '<td>' + (r.blocked ? '<span class="badge badge--danger">Blocked</span>' : '<span class="badge badge--neutral">Not blocked</span>') + '</td></tr>'
                ).join('')
                : '<tr><td class="monitoring-empty-cell" colspan="4">No failed sign-ins in the last 24 hours.</td></tr>');
        }

        // Flags (4 columns)
        if (Array.isArray(d.flags)) {
            setBody('dash-flags-grid', d.flags.length
                ? d.flags.map((f) =>
                    '<tr><td>' + esc(f.pattern) + '</td><td><strong>' + esc(f.target) + '</strong></td>' +
                    '<td><span class="badge ' + severityBadge(f.severity) + '">' + esc(f.severity || '—') + '</span></td>' +
                    '<td class="monitoring-td-font-size-color-2">' + esc(f.found) + '</td></tr>'
                ).join('')
                : '<tr><td class="monitoring-empty-cell" colspan="4">No suspicious activity flagged.</td></tr>');
        }

        // Latest events: only when the admin is looking at the unfiltered first page
        const events = document.getElementById('dash-recent-events');
        if (events && events.dataset.live === '1' && Array.isArray(d.recent_events) && d.recent_events.length) {
            setBody('dash-recent-events', d.recent_events.map((ev) =>
                '<tr><td class="monitoring-td-white-space-font-size">' + esc(ev.time) + '</td>' +
                '<td><span class="badge ' + badge(ev.badge) + '">' + esc(ev.severity.charAt(0).toUpperCase() + ev.severity.slice(1)) + '</span></td>' +
                '<td title="' + esc(ev.type) + '">' + esc(ev.event) + '</td>' +
                '<td><span class="u-font-semibold">' + esc(ev.account) + '</span>' +
                '<span class="monitoring-span-font-size-color">' + esc(ev.actor) + '</span></td>' +
                '<td><code class="activity-log-table-code-font-size">' + esc(ev.ip) + '</code></td>' +
                '<td class="monitoring-event-details" title="' + esc(ev.details) + '">' + esc(ev.details) + '</td></tr>'
            ).join(''));
        }

        const updated = document.getElementById('dash-updated');
        if (updated && d.updated) updated.textContent = 'Updated ' + d.updated;
    };

    const load = () => {
        fetch('api/dashboard_stats.php', { credentials: 'same-origin', cache: 'no-store' })
            .then((r) => (r.ok ? r.json() : null))
            .then((d) => { if (d && !d.error) render(d); })
            .catch(() => {});
    };

    setInterval(load, 60000); // the page already shows fresh numbers on load
})();
