<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

$user = require_role('resident');
$pageTitle = 'Notifications';
$activeNav = 'notifications';

require __DIR__ . '/../includes/header.php';
?>

<div class="page-header" style="margin-bottom: 18px;">
    <div>
        <div class="page-subtitle" id="unreadSummary" style="margin-top: 0;">Loading alerts · checks for new alerts every 30 seconds</div>
    </div>
    <div class="page-actions">
        <button type="button" id="refreshNotifBtn" class="btn btn-white" style="border-radius: 12px; box-shadow: var(--shadow-sm);">Refresh</button>
        <button type="button" id="markAllReadBtn" class="btn-rect-accent">Mark all as read</button>
    </div>
</div>

<div class="notif-split">
    <!-- Left List Pane -->
    <section class="notif-list-pane" aria-label="Notification list">
        <div class="notif-tabs" role="tablist" id="notifTabs">
            <button type="button" class="notif-tab is-active" data-tab="all" role="tab" aria-selected="true">All</button>
            <button type="button" class="notif-tab" data-tab="unread" role="tab" aria-selected="false">Unread</button>
            <button type="button" class="notif-tab" data-tab="emergency" role="tab" aria-selected="false">Emergency</button>
            <button type="button" class="notif-tab" data-tab="scheduled" role="tab" aria-selected="false">Scheduled</button>
        </div>

        <div class="notif-list-stack" id="notificationsList">
            <div class="empty-state" style="padding: 2rem 1rem;"><span class="spinner"></span> Loading...</div>
        </div>
    </section>

    <!-- Right Detail Pane -->
    <section class="notif-detail-pane" id="notifDetailPane" aria-label="Notification details">
        <div class="empty-state" style="margin: auto; padding: 3rem 1.5rem;">
            <h3>Select a notification</h3>
            <p>Choose an alert on the left to inspect restoration times, affected barangay, and safety tips.</p>
        </div>
    </section>
</div>

<?php
$extraScript = <<<'HTML'
<script>
(function () {
    const listEl = document.getElementById('notificationsList');
    const detailEl = document.getElementById('notifDetailPane');
    const summaryEl = document.getElementById('unreadSummary');
    const markAllBtn = document.getElementById('markAllReadBtn');
    const refreshBtn = document.getElementById('refreshNotifBtn');
    const tabs = Array.from(document.querySelectorAll('#notifTabs .notif-tab'));

    let allItems = [];
    let activeTab = 'all';
    let selectedId = null;

    function fmtTime(dt) {
        if (!dt) return '—';
        const d = new Date(dt.replace(' ', 'T'));
        if (Number.isNaN(d.getTime())) return dt;
        return d.toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit' });
    }

    function fmtDayLabel(dt) {
        if (!dt) return '';
        const d = new Date(dt.replace(' ', 'T'));
        if (Number.isNaN(d.getTime())) return '';
        const now = new Date();
        const sameDay = d.toDateString() === now.toDateString();
        const tom = new Date(now); tom.setDate(now.getDate() + 1);
        const isTom = d.toDateString() === tom.toDateString();
        const monthDay = d.toLocaleDateString('en-US', { month: 'long', day: 'numeric' });
        if (sameDay) return `Today, ${monthDay}`;
        if (isTom) return `Tomorrow, ${monthDay}`;
        return d.toLocaleDateString('en-US', { weekday: 'long', month: 'long', day: 'numeric' });
    }

    function shortBarangay(name) {
        return (name || '').replace(/^Barangay\s+/i, '');
    }

    function getFiltered() {
        return allItems.filter((n) => {
            if (activeTab === 'unread') return Number(n.is_read) === 0;
            if (activeTab === 'emergency') return n.announcement_type === 'Emergency';
            if (activeTab === 'scheduled') return n.announcement_type === 'Scheduled';
            return true;
        });
    }

    function renderList() {
        const items = getFiltered();
        if (!items.length) {
            listEl.innerHTML = `<div class="empty-state" style="padding: 2.5rem 1rem;">
                <h3>No notifications</h3>
                <p>No alerts match this filter right now.</p>
            </div>`;
            renderDetail(null);
            return;
        }

        if (!items.some((i) => Number(i.id) === Number(selectedId))) {
            selectedId = Number(items[0].id);
        }

        listEl.innerHTML = items.map((n) => {
            const isEm = n.announcement_type === 'Emergency';
            const isUnread = Number(n.is_read) === 0;
            const isSel = Number(n.id) === Number(selectedId);
            const iconSvg = isEm
                ? '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3 2 21h20zM12 10v5M12 18h.01"/></svg>'
                : '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>';
            const snippet = (n.description || n.message || '').slice(0, 72);
            return `
                <button type="button" class="notif-card-row ${isSel ? 'is-selected' : ''}" data-id="${n.id}">
                    <span class="chip-i ${isEm ? 'chip-r' : 'chip-b'}">${iconSvg}</span>
                    <span class="notif-card-body">
                        <span class="notif-card-title" style="display:block;">${Abiso.escapeHtml(n.title || n.message)}</span>
                        <span class="notif-card-snippet">${Abiso.escapeHtml(snippet)}</span>
                    </span>
                    <span class="notif-card-right">
                        <span class="notif-card-time">${Abiso.escapeHtml(fmtTime(n.created_at))}</span>
                        ${isUnread ? '<span class="notif-unread-dot" title="Unread"></span>' : ''}
                    </span>
                </button>
            `;
        }).join('');

        listEl.querySelectorAll('.notif-card-row').forEach((btn) => {
            btn.addEventListener('click', () => {
                selectedId = Number(btn.dataset.id);
                renderList();
                if (window.innerWidth <= 1100) {
                    detailEl.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }
            });
        });

        const selectedItem = items.find((i) => Number(i.id) === Number(selectedId)) || items[0];
        renderDetail(selectedItem);
    }

    function renderDetail(n) {
        if (!n) {
            detailEl.innerHTML = `<div class="empty-state" style="margin: auto; padding: 3rem 1.5rem;">
                <h3>No alert selected</h3>
                <p>When power advisories are published for your barangay, full details will appear here.</p>
            </div>`;
            return;
        }

        const isEm = n.announcement_type === 'Emergency';
        const isResolved = n.status === 'Resolved' || n.status === 'Cancelled';
        const heroCls = isResolved ? 'is-resolved' : (isEm ? '' : 'is-scheduled');
        const kicker = n.status === 'Ongoing' ? 'Expected back by' : (n.status === 'Upcoming' ? 'Scheduled to begin at' : 'Ended at');
        const bigTime = n.status === 'Upcoming' ? fmtTime(n.start_datetime) : fmtTime(n.end_datetime);
        const dayLabel = fmtDayLabel(n.status === 'Upcoming' ? n.start_datetime : n.end_datetime);
        const tips = isEm
            ? ['Keep away from downed or hanging lines', 'Unplug appliances until power is stable']
            : ['Charge phones and power banks ahead of time', 'Unplug sensitive appliances before maintenance starts'];

        detailEl.innerHTML = `
            <div class="notif-detail-hero ${heroCls}">
                <span class="notif-hero-pill">${Abiso.escapeHtml(n.announcement_type)} · ${Abiso.escapeHtml(n.status)}</span>
                <h2>${Abiso.escapeHtml(n.title || 'Power Interruption Advisory')}</h2>
                <div class="notif-hero-kicker">${kicker}</div>
                <div class="notif-hero-bigtime">${Abiso.escapeHtml(bigTime)}</div>
                <div class="notif-hero-date">${Abiso.escapeHtml(dayLabel)}</div>
            </div>

            <div class="notif-detail-body">
                <div class="notif-meta-strip">
                    <div>
                        <small>Started</small>
                        <strong>${Abiso.escapeHtml(fmtTime(n.start_datetime))}</strong>
                    </div>
                    <div>
                        <small>Barangay</small>
                        <strong>${Abiso.escapeHtml(shortBarangay(n.barangay_name))}</strong>
                    </div>
                    <div>
                        <small>Provider</small>
                        <strong>DORECO</strong>
                    </div>
                </div>

                <p class="notif-detail-desc">${Abiso.escapeHtml(n.description || n.message)}</p>

                <div class="notif-tips">
                    <h4>What you can do</h4>
                    <ul>
                        ${tips.map((t) => `<li><span class="notif-tip-check">&#10003;</span><span>${Abiso.escapeHtml(t)}</span></li>`).join('')}
                    </ul>
                </div>

                <div class="notif-detail-actions">
                    <a href="${Abiso.url('resident/announcement-details.php?id=' + n.announcement_id)}" class="btn-rect-accent">Open announcement</a>
                    <a href="${Abiso.url('resident/report-outage.php')}" class="btn btn-secondary" style="border-radius: 12px; min-height: 44px;">Report a problem</a>
                    ${Number(n.is_read) === 0
                        ? `<button type="button" class="btn btn-soft-blue" id="detailMarkReadBtn" style="border-radius: 12px; min-height: 44px;">Mark as read</button>`
                        : ''}
                </div>
            </div>
        `;

        document.getElementById('detailMarkReadBtn')?.addEventListener('click', async () => {
            try {
                const up = await Abiso.api('api/notifications/index.php', { method: 'PUT', body: { id: Number(n.id) } });
                Abiso.updateUnreadBadges(up.unread_count);
                Abiso.refreshNotifications();
                Abiso.toast('Marked as read.', 'success');
                loadNotifications();
            } catch (err) {
                Abiso.toast(err.message, 'error');
            }
        });
    }

    async function loadNotifications() {
        try {
            const res = await Abiso.api('api/notifications/index.php?limit=100');
            allItems = res.data || [];
            const unread = Number(res.unread_count || 0);
            Abiso.updateUnreadBadges(unread);
            summaryEl.textContent = `${unread} unread · checks for new alerts every 30 seconds`;
            renderList();
        } catch (err) {
            listEl.innerHTML = `<div class="empty-state text-danger">${Abiso.escapeHtml(err.message)}</div>`;
        }
    }

    tabs.forEach((tab) => {
        tab.addEventListener('click', () => {
            activeTab = tab.dataset.tab;
            tabs.forEach((t) => {
                t.classList.toggle('is-active', t === tab);
                t.setAttribute('aria-selected', t === tab ? 'true' : 'false');
            });
            renderList();
        });
    });

    markAllBtn.addEventListener('click', async () => {
        try {
            const res = await Abiso.api('api/notifications/index.php', { method: 'PUT', body: { mark_all: true } });
            Abiso.updateUnreadBadges(0);
            Abiso.refreshNotifications();
            Abiso.toast(res.message, 'success');
            loadNotifications();
        } catch (err) {
            Abiso.toast(err.message, 'error');
        }
    });

    refreshBtn.addEventListener('click', loadNotifications);
    window.addEventListener('abiso:notifications-updated', loadNotifications);
    loadNotifications();
})();
</script>
HTML;

require __DIR__ . '/../includes/footer.php';
