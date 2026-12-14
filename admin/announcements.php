<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

require_role('admin');
$pageTitle = 'Power Announcements';
$activeNav = 'announcements';
$barangays = get_all_barangays();

require __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <div>
        <h2>Power Announcements</h2>
        <p class="page-subtitle">Publish scheduled maintenance or emergency power interruption advisories and update their status.</p>
    </div>
    <div class="page-actions">
        <a href="<?= e(base_url('admin/create-announcement.php')) ?>" class="btn btn-accent">
            <?= icon('plus', 16) ?> Create Power Announcement
        </a>
    </div>
</div>

<div class="filter-bar">
    <input type="search" id="filterSearch" class="form-control search-input" placeholder="Search title, description, or barangay...">
    <select id="filterBarangay" class="form-control" aria-label="Filter by barangay">
        <option value="">All Barangays</option>
        <?php foreach ($barangays as $b): ?>
            <option value="<?= (int) $b['id'] ?>"><?= e($b['barangay_name']) ?></option>
        <?php endforeach; ?>
    </select>
    <select id="filterType" class="form-control" aria-label="Filter by category">
        <option value="">All Categories</option>
        <option value="Scheduled">Scheduled</option>
        <option value="Emergency">Emergency</option>
    </select>
    <select id="filterStatus" class="form-control" aria-label="Filter by status">
        <option value="">All Statuses</option>
        <option value="Upcoming">Upcoming</option>
        <option value="Ongoing">Ongoing</option>
        <option value="Resolved">Resolved</option>
        <option value="Cancelled">Cancelled</option>
    </select>
</div>

<div class="card">
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>Announcement</th>
                    <th>Barangay</th>
                    <th>Category</th>
                    <th>Schedule</th>
                    <th>Status</th>
                    <th>Notified</th>
                    <th class="text-right">Actions</th>
                </tr>
            </thead>
            <tbody id="announcementsBody">
                <tr><td colspan="7" class="empty-state"><span class="spinner"></span> Loading power announcements...</td></tr>
            </tbody>
        </table>
    </div>
</div>

<?php
$extraScript = <<<'HTML'
<script>
(function () {
    const tbody = document.getElementById('announcementsBody');
    const filters = {
        search: document.getElementById('filterSearch'),
        barangay: document.getElementById('filterBarangay'),
        type: document.getElementById('filterType'),
        status: document.getElementById('filterStatus'),
    };
    let rowsCache = [];
    let searchTimer = null;

    async function loadAnnouncements() {
        const params = new URLSearchParams();
        if (filters.search.value.trim()) params.set('search', filters.search.value.trim());
        if (filters.barangay.value) params.set('barangay_id', filters.barangay.value);
        if (filters.type.value) params.set('announcement_type', filters.type.value);
        if (filters.status.value) params.set('status', filters.status.value);

        try {
            const res = await Abiso.api('api/announcements/index.php?' + params.toString());
            rowsCache = res.data || [];
            renderTable();
        } catch (err) {
            tbody.innerHTML = `<tr><td colspan="7" class="empty-state text-danger">${Abiso.escapeHtml(err.message)}</td></tr>`;
        }
    }

    function renderTable() {
        if (!rowsCache.length) {
            tbody.innerHTML = `<tr><td colspan="7"><div class="empty-state"><h3>No power announcements found</h3><p>Create a power announcement or clear your filters.</p></div></td></tr>`;
            return;
        }

        tbody.innerHTML = rowsCache.map((a) => `
            <tr>
                <td style="max-width: 280px;">
                    <strong style="color: var(--navy-800);">${Abiso.escapeHtml(a.title)}</strong>
                    <div class="text-muted" style="font-size: 0.78rem; margin-top: 2px;">By ${Abiso.escapeHtml(a.admin_name)}</div>
                </td>
                <td>${Abiso.escapeHtml(a.barangay_name)}</td>
                <td>
                    <span class="badge badge-${a.announcement_type.toLowerCase()}">${Abiso.escapeHtml(a.announcement_type)}</span>
                </td>
                <td style="font-size: 0.81rem;">
                    <div>${Abiso.escapeHtml(Abiso.formatDate(a.start_datetime))}</div>
                    <div class="text-muted">to ${Abiso.escapeHtml(Abiso.formatDate(a.end_datetime))}</div>
                </td>
                <td>
                    <select class="form-control status-select" data-id="${a.id}" style="padding: 0.32rem 0.5rem; font-size: 0.8rem; width: 120px;">
                        ${['Upcoming', 'Ongoing', 'Resolved', 'Cancelled'].map((st) =>
                            `<option value="${st}" ${a.status === st ? 'selected' : ''}>${st}</option>`
                        ).join('')}
                    </select>
                </td>
                <td><span class="badge badge-muted">${Number(a.notified_count)}</span></td>
                <td>
                    <div class="table-actions" style="justify-content: flex-end;">
                        <button type="button" class="btn btn-secondary btn-sm view-btn" data-id="${a.id}">View</button>
                        <a href="${Abiso.url('admin/edit-announcement.php?id=' + a.id)}" class="btn btn-secondary btn-sm">Edit</a>
                        <button type="button" class="btn btn-ghost-danger btn-sm delete-btn" data-id="${a.id}">Delete</button>
                    </div>
                </td>
            </tr>
        `).join('');

        tbody.querySelectorAll('.status-select').forEach((sel) => {
            sel.addEventListener('change', async () => {
                const id = Number(sel.dataset.id);
                const newStatus = sel.value;
                try {
                    await Abiso.api('api/announcements/index.php', {
                        method: 'PUT',
                        body: { id, status: newStatus },
                    });
                    const cached = rowsCache.find((x) => Number(x.id) === id);
                    if (cached) cached.status = newStatus;
                    Abiso.toast('Power interruption status updated to ' + newStatus + '.', 'success');
                    if (filters.status.value && filters.status.value !== newStatus) {
                        loadAnnouncements();
                    }
                } catch (err) {
                    Abiso.toast(err.message, 'error');
                    loadAnnouncements();
                }
            });
        });

        tbody.querySelectorAll('.view-btn').forEach((btn) => {
            btn.addEventListener('click', () => {
                const item = rowsCache.find((x) => Number(x.id) === Number(btn.dataset.id));
                if (!item) return;
                Abiso.modal.open(
                    item.title,
                    `<div class="badge-row mb-2">
                        <span class="badge badge-${item.announcement_type.toLowerCase()}">${Abiso.escapeHtml(item.announcement_type)}</span>
                        <span class="badge badge-${item.status === 'Resolved' ? 'success' : item.status === 'Cancelled' ? 'muted' : item.status.toLowerCase()}">${Abiso.escapeHtml(item.status)}</span>
                    </div>
                    <p style="white-space: pre-line; color: var(--text-secondary);">${Abiso.escapeHtml(item.description)}</p>
                    <div class="demo-box">
                        <div><strong>Affected Barangay:</strong> ${Abiso.escapeHtml(item.barangay_name)}</div>
                        <div><strong>Start:</strong> ${Abiso.escapeHtml(Abiso.formatDate(item.start_datetime))}</div>
                        <div><strong>Expected End:</strong> ${Abiso.escapeHtml(Abiso.formatDate(item.end_datetime))}</div>
                        <div><strong>Residents Notified:</strong> ${Number(item.notified_count)}</div>
                    </div>`
                );
            });
        });

        tbody.querySelectorAll('.delete-btn').forEach((btn) => {
            btn.addEventListener('click', async () => {
                const id = Number(btn.dataset.id);
                const ok = await Abiso.confirm(
                    'Delete Power Announcement',
                    'Are you sure you want to delete this power announcement and its linked notification records? This cannot be undone.',
                    'Delete'
                );
                if (!ok) return;
                try {
                    await Abiso.api('api/announcements/index.php?id=' + id, { method: 'DELETE' });
                    Abiso.toast('Power announcement deleted.', 'success');
                    loadAnnouncements();
                } catch (err) {
                    Abiso.toast(err.message, 'error');
                }
            });
        });
    }

    filters.search.addEventListener('input', () => {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(loadAnnouncements, 250);
    });
    [filters.barangay, filters.type, filters.status].forEach((el) =>
        el.addEventListener('change', loadAnnouncements)
    );

    loadAnnouncements();
})();
</script>
HTML;

require __DIR__ . '/../includes/footer.php';
