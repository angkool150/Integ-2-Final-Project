<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

$user = require_role('resident');
$pageTitle = 'Notifications';
$activeNav = 'notifications';

require __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <div>
        <h2>My Notifications</h2>
        <p class="page-subtitle">In-app power interruption alerts delivered for your subscribed barangay. New alerts check automatically every 30 seconds.</p>
    </div>
    <div class="page-actions">
        <button type="button" id="refreshNotifBtn" class="btn btn-secondary">Refresh</button>
        <button type="button" id="markAllReadBtn" class="btn btn-primary">Mark All as Read</button>
    </div>
</div>

<div class="filter-bar">
    <select id="filterReadState" class="form-control" aria-label="Filter notifications">
        <option value="all">All Notifications</option>
        <option value="unread">Unread Only</option>
    </select>
    <span class="text-muted" style="font-size: 0.84rem; margin-left: auto;" id="unreadSummary"></span>
</div>

<div class="card">
    <div id="notificationsList">
        <div class="empty-state"><span class="spinner"></span> Loading notifications...</div>
    </div>
</div>

<?php
$extraScript = <<<'HTML'
<script>
(function () {
    const listEl = document.getElementById('notificationsList');
    const filterEl = document.getElementById('filterReadState');
    const summaryEl = document.getElementById('unreadSummary');
    const markAllBtn = document.getElementById('markAllReadBtn');
    const refreshBtn = document.getElementById('refreshNotifBtn');

    async function loadNotifications() {
        const params = new URLSearchParams({ limit: '100' });
        if (filterEl.value === 'unread') params.set('unread_only', '1');

        try {
            const res = await Abiso.api('api/notifications/index.php?' + params.toString());
            const items = res.data || [];
            const unread = Number(res.unread_count || 0);
            Abiso.updateUnreadBadges(unread);
            summaryEl.textContent = unread === 0 ? 'All caught up' : `${unread} unread notification${unread === 1 ? '' : 's'}`;

            if (!items.length) {
                listEl.innerHTML = `<div class="empty-state">
                    <h3>${filterEl.value === 'unread' ? 'No unread notifications' : 'No notifications yet'}</h3>
                    <p>Make sure you are subscribed to your barangay so new advisories reach your inbox.</p>
                </div>`;
                return;
            }

            listEl.innerHTML = items.map((n) => `
                <div class="notif-item ${Number(n.is_read) === 0 ? 'is-unread' : ''}" style="display: flex; align-items: flex-start; justify-content: space-between; gap: 1rem; flex-wrap: wrap;">
                    <div style="flex: 1; min-width: 220px;">
                        <div class="badge-row" style="margin-bottom: 0.35rem;">
                            <span class="badge badge-${n.announcement_type.toLowerCase()}">${Abiso.escapeHtml(n.announcement_type)}</span>
                            <span class="badge badge-muted">${Abiso.escapeHtml(n.barangay_name)}</span>
                            ${Number(n.is_read) === 0 ? '<span class="badge badge-warning">Unread</span>' : ''}
                        </div>
                        <div style="font-weight: 600; color: var(--navy-800); margin-bottom: 0.25rem;">${Abiso.escapeHtml(n.message)}</div>
                        <div class="text-muted" style="font-size: 0.79rem;">
                            Received ${Abiso.escapeHtml(Abiso.formatDate(n.created_at))} · Schedule: ${Abiso.escapeHtml(Abiso.formatDate(n.start_datetime))}
                        </div>
                    </div>
                    <div class="table-actions">
                        <a href="${Abiso.url('resident/announcement-details.php?id=' + n.announcement_id)}" class="btn btn-secondary btn-sm">Open Announcement</a>
                        ${Number(n.is_read) === 0
                            ? `<button type="button" class="btn btn-primary btn-sm mark-one-btn" data-id="${n.id}">Mark Read</button>`
                            : ''}
                    </div>
                </div>
            `).join('');

            listEl.querySelectorAll('.mark-one-btn').forEach((btn) => {
                btn.addEventListener('click', async () => {
                    const id = Number(btn.dataset.id);
                    try {
                        const up = await Abiso.api('api/notifications/index.php', { method: 'PUT', body: { id } });
                        Abiso.updateUnreadBadges(up.unread_count);
                        Abiso.toast('Marked as read.', 'success');
                        loadNotifications();
                    } catch (err) {
                        Abiso.toast(err.message, 'error');
                    }
                });
            });
        } catch (err) {
            listEl.innerHTML = `<div class="empty-state text-danger">${Abiso.escapeHtml(err.message)}</div>`;
        }
    }

    markAllBtn.addEventListener('click', async () => {
        Abiso.setLoading(markAllBtn, true, 'Updating...');
        try {
            await Abiso.api('api/notifications/index.php', { method: 'PUT', body: { mark_all: true } });
            Abiso.updateUnreadBadges(0);
            Abiso.toast('All notifications marked as read.', 'success');
            loadNotifications();
        } catch (err) {
            Abiso.toast(err.message, 'error');
        } finally {
            Abiso.setLoading(markAllBtn, false);
        }
    });

    refreshBtn.addEventListener('click', loadNotifications);
    filterEl.addEventListener('change', loadNotifications);
    loadNotifications();
})();
</script>
HTML;

require __DIR__ . '/../includes/footer.php';
