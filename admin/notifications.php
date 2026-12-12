<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

require_role('admin');
$pageTitle = 'Notification History';
$activeNav = 'notifications';

$conn = Database::getInstance()->getConnection();
$totalSent = (int) $conn->query('SELECT COUNT(*) FROM notifications')->fetchColumn();
$totalRead = (int) $conn->query('SELECT COUNT(*) FROM notifications WHERE is_read = 1')->fetchColumn();
$totalUnread = $totalSent - $totalRead;

require __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <div>
        <h2>Notification Delivery History</h2>
        <p class="page-subtitle">Track how many subscribed residents were notified for each announcement by the Observer Pattern.</p>
    </div>
</div>

<section class="stats-grid" style="grid-template-columns: repeat(3, minmax(0, 1fr));">
    <div class="stat-card">
        <div>
            <div class="stat-label">Total Notifications Sent</div>
            <div class="stat-value"><?= $totalSent ?></div>
        </div>
        <div class="stat-icon stat-icon-navy"><?= icon('bell', 22) ?></div>
    </div>
    <div class="stat-card">
        <div>
            <div class="stat-label">Read by Residents</div>
            <div class="stat-value"><?= $totalRead ?></div>
        </div>
        <div class="stat-icon stat-icon-green"><?= icon('check', 22) ?></div>
    </div>
    <div class="stat-card">
        <div>
            <div class="stat-label">Unread</div>
            <div class="stat-value"><?= $totalUnread ?></div>
        </div>
        <div class="stat-icon stat-icon-amber"><?= icon('clock', 22) ?></div>
    </div>
</section>

<div class="card">
    <div class="card-header">
        <h3 class="card-title">Notifications by Announcement</h3>
    </div>
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>Power Announcement</th>
                    <th>Barangay</th>
                    <th>Category</th>
                    <th>Residents Notified</th>
                    <th>Read Status</th>
                    <th>Published</th>
                    <th class="text-right">Details</th>
                </tr>
            </thead>
            <tbody id="notifHistoryBody">
                <tr><td colspan="7" class="empty-state"><span class="spinner"></span> Loading notification history...</td></tr>
            </tbody>
        </table>
    </div>
</div>

<?php
$extraScript = <<<'HTML'
<script>
(function () {
    const tbody = document.getElementById('notifHistoryBody');

    async function loadHistory() {
        try {
            const res = await Abiso.api('api/notifications/index.php');
            const items = res.data || [];
            if (!items.length) {
                tbody.innerHTML = '<tr><td colspan="7"><div class="empty-state"><h3>No notification records yet</h3><p>Publish an announcement to trigger barangay-targeted notifications.</p></div></td></tr>';
                return;
            }
            tbody.innerHTML = items.map((row) => `
                <tr>
                    <td><strong style="color: var(--navy-800);">${Abiso.escapeHtml(row.title)}</strong></td>
                    <td>${Abiso.escapeHtml(row.barangay_name)}</td>
                    <td>
                        <span class="badge badge-${row.announcement_type.toLowerCase()}">${Abiso.escapeHtml(row.announcement_type)}</span>
                    </td>
                    <td><span class="badge badge-scheduled">${Number(row.total_notified)} notified</span></td>
                    <td>${Number(row.read_count)} / ${Number(row.total_notified)} read</td>
                    <td class="text-muted" style="font-size: 0.81rem;">${Abiso.escapeHtml(Abiso.formatDate(row.created_at))}</td>
                    <td class="text-right">
                        <button type="button" class="btn btn-secondary btn-sm view-recipients-btn"
                                data-id="${row.announcement_id}" data-title="${Abiso.escapeHtml(row.title)}">
                            Recipients
                        </button>
                    </td>
                </tr>
            `).join('');

            tbody.querySelectorAll('.view-recipients-btn').forEach((btn) => {
                btn.addEventListener('click', () => openRecipients(Number(btn.dataset.id), btn.dataset.title));
            });
        } catch (err) {
            tbody.innerHTML = `<tr><td colspan="7" class="empty-state text-danger">${Abiso.escapeHtml(err.message)}</td></tr>`;
        }
    }

    async function openRecipients(announcementId, title) {
        Abiso.modal.open('Notified Residents', '<div class="empty-state"><span class="spinner"></span> Loading...</div>');
        try {
            const res = await Abiso.api('api/notifications/index.php?announcement_id=' + announcementId);
            const list = res.data || [];
            if (!list.length) {
                Abiso.modal.open('Notified Residents', `<p class="text-muted">No residents were subscribed to the target barangay when "${Abiso.escapeHtml(title)}" was published.</p>`);
                return;
            }
            const rows = list.map((n) => `
                <tr>
                    <td>
                        <strong>${Abiso.escapeHtml(n.full_name)}</strong>
                        <div class="text-muted" style="font-size: 0.77rem;">${Abiso.escapeHtml(n.email)}</div>
                    </td>
                    <td><span class="badge ${Number(n.is_read) === 1 ? 'badge-success' : 'badge-warning'}">${Number(n.is_read) === 1 ? 'Read' : 'Unread'}</span></td>
                    <td class="text-muted" style="font-size: 0.79rem;">${Abiso.escapeHtml(Abiso.formatDate(n.created_at))}</td>
                </tr>
            `).join('');
            Abiso.modal.open(
                'Recipients — ' + title,
                `<div class="table-wrap"><table class="table"><thead><tr><th>Resident</th><th>Status</th><th>Delivered</th></tr></thead><tbody>${rows}</tbody></table></div>`
            );
        } catch (err) {
            Abiso.modal.open('Error', `<p class="text-danger">${Abiso.escapeHtml(err.message)}</p>`);
        }
    }

    loadHistory();
})();
</script>
HTML;

require __DIR__ . '/../includes/footer.php';
