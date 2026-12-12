<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

require_role('admin');
$pageTitle = 'Barangay Management';
$activeNav = 'barangays';

require __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <div>
        <h2>Barangays</h2>
        <p class="page-subtitle">Add, rename, or remove barangays and inspect subscribed residents per area.</p>
    </div>
    <div class="page-actions">
        <button type="button" id="addBarangayBtn" class="btn btn-primary">
            <?= icon('plus', 16) ?> Add Barangay
        </button>
    </div>
</div>

<div class="card">
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>Barangay Name</th>
                    <th>Subscribed Residents</th>
                    <th>Active Alerts</th>
                    <th>Total Announcements</th>
                    <th>Outage Reports</th>
                    <th class="text-right">Actions</th>
                </tr>
            </thead>
            <tbody id="barangaysBody">
                <tr><td colspan="6" class="empty-state"><span class="spinner"></span> Loading barangays...</td></tr>
            </tbody>
        </table>
    </div>
</div>

<?php
$extraScript = <<<'HTML'
<script>
(function () {
    const tbody = document.getElementById('barangaysBody');
    let barangaysCache = [];

    async function loadBarangays() {
        try {
            const res = await Abiso.api('api/barangays/index.php');
            barangaysCache = res.data || [];
            renderTable();
        } catch (err) {
            tbody.innerHTML = `<tr><td colspan="6" class="empty-state text-danger">${Abiso.escapeHtml(err.message)}</td></tr>`;
        }
    }

    function renderTable() {
        if (!barangaysCache.length) {
            tbody.innerHTML = '<tr><td colspan="6" class="empty-state"><h3>No barangays yet</h3><p>Add your first barangay to start accepting subscriptions.</p></td></tr>';
            return;
        }
        tbody.innerHTML = barangaysCache.map((b) => `
            <tr>
                <td><strong style="color: var(--navy-800);">${Abiso.escapeHtml(b.barangay_name)}</strong></td>
                <td>
                    <button type="button" class="link-btn view-residents-btn" data-id="${b.id}" data-name="${Abiso.escapeHtml(b.barangay_name)}">
                        ${Number(b.resident_count)} resident${Number(b.resident_count) === 1 ? '' : 's'}
                    </button>
                </td>
                <td><span class="badge ${Number(b.active_announcements) > 0 ? 'badge-ongoing' : 'badge-muted'}">${Number(b.active_announcements)}</span></td>
                <td>${Number(b.total_announcements)}</td>
                <td>${Number(b.total_reports)}</td>
                <td>
                    <div class="table-actions" style="justify-content: flex-end;">
                        <button type="button" class="btn btn-secondary btn-sm edit-btn" data-id="${b.id}">Edit</button>
                        <button type="button" class="btn btn-ghost-danger btn-sm delete-btn" data-id="${b.id}">Delete</button>
                    </div>
                </td>
            </tr>
        `).join('');

        tbody.querySelectorAll('.view-residents-btn').forEach((btn) => {
            btn.addEventListener('click', async () => {
                const id = Number(btn.dataset.id);
                const name = btn.dataset.name;
                Abiso.modal.open('Subscribed Residents — ' + name, '<div class="empty-state"><span class="spinner"></span> Loading...</div>');
                try {
                    const res = await Abiso.api(`api/barangays/index.php?id=${id}&include_residents=1`);
                    if (!res.data.length) {
                        Abiso.modal.open('Subscribed Residents — ' + name, '<div class="empty-state"><p>No residents are subscribed to this barangay yet.</p></div>');
                        return;
                    }
                    const rows = res.data.map((r) => `
                        <tr>
                            <td><strong>${Abiso.escapeHtml(r.full_name)}</strong></td>
                            <td>${Abiso.escapeHtml(r.email)}</td>
                            <td class="text-muted">${Abiso.escapeHtml(Abiso.formatDate(r.subscribed_at))}</td>
                        </tr>
                    `).join('');
                    Abiso.modal.open(
                        'Subscribed Residents — ' + name,
                        `<div class="table-wrap"><table class="table"><thead><tr><th>Name</th><th>Email</th><th>Subscribed</th></tr></thead><tbody>${rows}</tbody></table></div>`
                    );
                } catch (err) {
                    Abiso.modal.open('Error', `<p class="text-danger">${Abiso.escapeHtml(err.message)}</p>`);
                }
            });
        });

        tbody.querySelectorAll('.edit-btn').forEach((btn) => {
            btn.addEventListener('click', () => {
                const item = barangaysCache.find((x) => Number(x.id) === Number(btn.dataset.id));
                if (item) openBarangayForm(item);
            });
        });

        tbody.querySelectorAll('.delete-btn').forEach((btn) => {
            btn.addEventListener('click', async () => {
                const item = barangaysCache.find((x) => Number(x.id) === Number(btn.dataset.id));
                if (!item) return;
                const ok = await Abiso.confirm(
                    'Delete Barangay',
                    `Delete "${item.barangay_name}"? Barangays with linked subscribers, announcements, or reports cannot be removed.`,
                    'Delete'
                );
                if (!ok) return;
                try {
                    const res = await Abiso.api('api/barangays/index.php?id=' + item.id, { method: 'DELETE' });
                    Abiso.toast(res.message, 'success');
                    loadBarangays();
                } catch (err) {
                    Abiso.toast(err.message, 'error');
                }
            });
        });
    }

    function openBarangayForm(existing = null) {
        Abiso.modal.open(
            existing ? 'Edit Barangay' : 'Add New Barangay',
            `<form id="barangayModalForm">
                <div class="form-group">
                    <label class="form-label" for="modalBarangayName">Barangay Name</label>
                    <input type="text" id="modalBarangayName" class="form-control" value="${existing ? Abiso.escapeHtml(existing.barangay_name) : ''}" placeholder="e.g. Barangay Central" required>
                </div>
            </form>`,
            `<button type="button" class="btn btn-secondary" onclick="Abiso.modal.close()">Cancel</button>
             <button type="button" class="btn btn-primary" id="saveBarangayBtn">${existing ? 'Save Changes' : 'Add Barangay'}</button>`
        );

        const saveBtn = document.getElementById('saveBarangayBtn');
        const input = document.getElementById('modalBarangayName');
        input?.focus();

        const submit = async () => {
            const name = input.value.trim();
            if (name.length < 2) {
                Abiso.toast('Barangay name must be at least 2 characters.', 'error');
                return;
            }
            Abiso.setLoading(saveBtn, true, 'Saving...');
            try {
                const res = await Abiso.api('api/barangays/index.php', {
                    method: existing ? 'PUT' : 'POST',
                    body: existing ? { id: Number(existing.id), barangay_name: name } : { barangay_name: name },
                });
                Abiso.modal.close();
                Abiso.toast(res.message, 'success');
                loadBarangays();
            } catch (err) {
                Abiso.toast(err.message, 'error');
                Abiso.setLoading(saveBtn, false);
            }
        };

        saveBtn?.addEventListener('click', submit);
        document.getElementById('barangayModalForm')?.addEventListener('submit', (e) => {
            e.preventDefault();
            submit();
        });
    }

    document.getElementById('addBarangayBtn')?.addEventListener('click', () => openBarangayForm(null));
    loadBarangays();
})();
</script>
HTML;

require __DIR__ . '/../includes/footer.php';
