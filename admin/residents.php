<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

require_role('admin');
$pageTitle = 'Resident Management';
$activeNav = 'residents';
$barangays = get_all_barangays();

require __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <div>
        <h2>Registered Residents</h2>
        <p class="page-subtitle">View resident accounts, inspect their barangay subscriptions, and manage account information.</p>
    </div>
</div>

<div class="filter-bar">
    <input type="search" id="searchResident" class="form-control search-input" placeholder="Search resident name or email...">
    <select id="filterBarangay" class="form-control" aria-label="Filter by subscribed barangay">
        <option value="">All Barangays</option>
        <?php foreach ($barangays as $b): ?>
            <option value="<?= (int) $b['id'] ?>"><?= e($b['barangay_name']) ?></option>
        <?php endforeach; ?>
    </select>
</div>

<div class="card">
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>Resident</th>
                    <th>Subscribed Barangay</th>
                    <th>Outage Reports</th>
                    <th>Notifications</th>
                    <th>Joined</th>
                    <th class="text-right">Actions</th>
                </tr>
            </thead>
            <tbody id="residentsBody">
                <tr><td colspan="6" class="empty-state"><span class="spinner"></span> Loading residents...</td></tr>
            </tbody>
        </table>
    </div>
</div>

<?php
$extraScript = <<<'HTML'
<script>
(function () {
    const tbody = document.getElementById('residentsBody');
    const searchInput = document.getElementById('searchResident');
    const brgyFilter = document.getElementById('filterBarangay');
    let residentsCache = [];
    let timer = null;

    async function loadResidents() {
        const params = new URLSearchParams();
        if (searchInput.value.trim()) params.set('search', searchInput.value.trim());
        if (brgyFilter.value) params.set('barangay_id', brgyFilter.value);

        try {
            const res = await Abiso.api('api/residents/index.php?' + params.toString());
            residentsCache = res.data || [];
            if (!residentsCache.length) {
                tbody.innerHTML = '<tr><td colspan="6"><div class="empty-state"><h3>No residents found</h3><p>No resident accounts match your current filter.</p></div></td></tr>';
                return;
            }
            tbody.innerHTML = residentsCache.map((u) => `
                <tr>
                    <td>
                        <strong style="color: var(--navy-800);">${Abiso.escapeHtml(u.full_name)}</strong>
                        <div class="text-muted" style="font-size: 0.79rem;">${Abiso.escapeHtml(u.email)}</div>
                    </td>
                    <td>
                        ${u.barangay_name
                            ? `<span class="badge badge-scheduled">${Abiso.escapeHtml(u.barangay_name)}</span>`
                            : '<span class="badge badge-muted">Not subscribed</span>'}
                    </td>
                    <td>${Number(u.report_count)}</td>
                    <td>${Number(u.notification_count)}</td>
                    <td class="text-muted" style="font-size: 0.81rem;">${Abiso.escapeHtml(Abiso.formatDate(u.created_at))}</td>
                    <td>
                        <div class="table-actions" style="justify-content: flex-end;">
                            <button type="button" class="btn btn-secondary btn-sm edit-res-btn" data-id="${u.id}">Edit</button>
                            <button type="button" class="btn btn-ghost-danger btn-sm del-res-btn" data-id="${u.id}">Remove</button>
                        </div>
                    </td>
                </tr>
            `).join('');

            tbody.querySelectorAll('.edit-res-btn').forEach((btn) => {
                btn.addEventListener('click', () => {
                    const u = residentsCache.find((x) => Number(x.id) === Number(btn.dataset.id));
                    if (u) openEditModal(u);
                });
            });

            tbody.querySelectorAll('.del-res-btn').forEach((btn) => {
                btn.addEventListener('click', async () => {
                    const u = residentsCache.find((x) => Number(x.id) === Number(btn.dataset.id));
                    if (!u) return;
                    const ok = await Abiso.confirm(
                        'Remove Resident Account',
                        `Remove ${u.full_name} (${u.email})? Their subscriptions, notifications, and outage reports will also be removed.`,
                        'Remove Account'
                    );
                    if (!ok) return;
                    try {
                        const res = await Abiso.api('api/residents/index.php?id=' + u.id, { method: 'DELETE' });
                        Abiso.toast(res.message, 'success');
                        loadResidents();
                    } catch (err) {
                        Abiso.toast(err.message, 'error');
                    }
                });
            });
        } catch (err) {
            tbody.innerHTML = `<tr><td colspan="6" class="empty-state text-danger">${Abiso.escapeHtml(err.message)}</td></tr>`;
        }
    }

    function openEditModal(u) {
        Abiso.modal.open(
            'Edit Resident Account',
            `<form id="editResidentForm">
                <div class="form-group">
                    <label class="form-label" for="resName">Full Name</label>
                    <input type="text" id="resName" class="form-control" value="${Abiso.escapeHtml(u.full_name)}" required>
                </div>
                <div class="form-group">
                    <label class="form-label" for="resEmail">Email Address</label>
                    <input type="email" id="resEmail" class="form-control" value="${Abiso.escapeHtml(u.email)}" required>
                </div>
                <div class="form-group">
                    <label class="form-label" for="resPass">Reset Password (Optional)</label>
                    <input type="password" id="resPass" class="form-control" placeholder="Leave blank to keep current password">
                </div>
            </form>`,
            `<button type="button" class="btn btn-secondary" onclick="Abiso.modal.close()">Cancel</button>
             <button type="button" class="btn btn-primary" id="saveResBtn">Save Changes</button>`
        );

        const saveBtn = document.getElementById('saveResBtn');
        saveBtn?.addEventListener('click', async () => {
            const payload = {
                id: Number(u.id),
                full_name: document.getElementById('resName').value.trim(),
                email: document.getElementById('resEmail').value.trim(),
                new_password: document.getElementById('resPass').value,
            };
            Abiso.setLoading(saveBtn, true, 'Saving...');
            try {
                const res = await Abiso.api('api/residents/index.php', { method: 'PUT', body: payload });
                Abiso.modal.close();
                Abiso.toast(res.message, 'success');
                loadResidents();
            } catch (err) {
                Abiso.toast(err.message, 'error');
                Abiso.setLoading(saveBtn, false);
            }
        });
    }

    searchInput.addEventListener('input', () => {
        clearTimeout(timer);
        timer = setTimeout(loadResidents, 250);
    });
    brgyFilter.addEventListener('change', loadResidents);
    loadResidents();
})();
</script>
HTML;

require __DIR__ . '/../includes/footer.php';
