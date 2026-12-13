<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

require_role('admin');
$pageTitle = 'Power Outage Reports';
$activeNav = 'reports';
$barangays = get_all_barangays();

require __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <div>
        <h2>Resident Power Outage Reports</h2>
        <p class="page-subtitle">Review unexpected power outage submissions, verify or reject them, and publish official emergency announcements for confirmed incidents.</p>
    </div>
</div>

<div class="filter-bar">
    <select id="filterStatus" class="form-control" aria-label="Filter by status">
        <option value="">All Statuses</option>
        <option value="Pending">Pending</option>
        <option value="Verified">Verified</option>
        <option value="Rejected">Rejected</option>
        <option value="Resolved">Resolved</option>
    </select>
    <select id="filterBarangay" class="form-control" aria-label="Filter by barangay">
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
                    <th>Report</th>
                    <th>Barangay &amp; Location</th>
                    <th>Observed</th>
                    <th>Status</th>
                    <th>Submitted</th>
                    <th class="text-right">Actions</th>
                </tr>
            </thead>
            <tbody id="reportsBody">
                <tr><td colspan="6" class="empty-state"><span class="spinner"></span> Loading power outage reports...</td></tr>
            </tbody>
        </table>
    </div>
</div>

<?php
$extraScript = <<<'HTML'
<script>
(function () {
    const tbody = document.getElementById('reportsBody');
    const fStatus = document.getElementById('filterStatus');
    const fBarangay = document.getElementById('filterBarangay');

    function statusBadge(status) {
        const cls = status === 'Verified' || status === 'Resolved' ? 'success'
            : status === 'Pending' ? 'warning' : 'muted';
        return `<span class="badge badge-${cls}">${Abiso.escapeHtml(status)}</span>`;
    }

    async function loadReports() {
        const params = new URLSearchParams();
        if (fStatus.value) params.set('status', fStatus.value);
        if (fBarangay.value) params.set('barangay_id', fBarangay.value);

        try {
            const res = await Abiso.api('api/reports/index.php?' + params.toString());
            const items = res.data || [];
            if (!items.length) {
                tbody.innerHTML = '<tr><td colspan="6"><div class="empty-state"><h3>No power outage reports found</h3><p>Resident power outage reports will appear here for review.</p></div></td></tr>';
                return;
            }
            tbody.innerHTML = items.map((r) => `
                <tr>
                    <td>
                        <strong style="color: var(--navy-800);">#${r.id} · ${Abiso.escapeHtml(r.reporter_name)}</strong>
                        <div class="text-muted" style="font-size: 0.78rem;">${Abiso.escapeHtml(r.reporter_email)}</div>
                    </td>
                    <td>
                        <div><strong>${Abiso.escapeHtml(r.barangay_name)}</strong></div>
                        <div class="text-muted" style="font-size: 0.8rem;">${Abiso.escapeHtml(r.location)}</div>
                    </td>
                    <td style="font-size: 0.81rem;">${Abiso.escapeHtml(Abiso.formatDate(r.observed_datetime))}</td>
                    <td>${statusBadge(r.status)}</td>
                    <td class="text-muted" style="font-size: 0.81rem;">${Abiso.escapeHtml(Abiso.formatDate(r.created_at))}</td>
                    <td>
                        <div class="table-actions" style="justify-content: flex-end;">
                            <button type="button" class="btn btn-secondary btn-sm review-btn" data-id="${r.id}">Review</button>
                            ${r.status === 'Verified'
                                ? `<a href="${Abiso.url('admin/create-announcement.php?from_report=' + r.id)}" class="btn btn-accent btn-sm">Issue Advisory</a>`
                                : ''}
                        </div>
                    </td>
                </tr>
            `).join('');

            tbody.querySelectorAll('.review-btn').forEach((btn) => {
                btn.addEventListener('click', () => openReviewModal(Number(btn.dataset.id)));
            });
        } catch (err) {
            tbody.innerHTML = `<tr><td colspan="6" class="empty-state text-danger">${Abiso.escapeHtml(err.message)}</td></tr>`;
        }
    }

    async function openReviewModal(reportId) {
        Abiso.modal.open('Review Power Outage Report #' + reportId, '<div class="empty-state"><span class="spinner"></span> Loading details...</div>');
        try {
            const res = await Abiso.api('api/reports/index.php?id=' + reportId);
            const r = res.data;
            const historyHtml = (r.history && r.history.length)
                ? `<div class="mt-2"><strong style="font-size: 0.84rem;">Status History</strong>
                   <div class="timeline mt-1">${r.history.map((h) => `
                       <div class="timeline-item" style="font-size: 0.82rem;">
                           <div><strong>${Abiso.escapeHtml(h.previous_status)} &rarr; ${Abiso.escapeHtml(h.new_status)}</strong> by ${Abiso.escapeHtml(h.admin_name)}</div>
                           ${h.remarks ? `<div class="text-secondary">${Abiso.escapeHtml(h.remarks)}</div>` : ''}
                           <div class="text-muted" style="font-size: 0.74rem;">${Abiso.escapeHtml(Abiso.formatDate(h.created_at))}</div>
                       </div>
                   `).join('')}</div></div>`
                : '';

            Abiso.modal.open(
                `Power Outage Report #${r.id}`,
                `<div class="badge-row mb-2">
                    ${statusBadge(r.status)}
                </div>
                <div class="demo-box" style="margin-top: 0; margin-bottom: 1rem;">
                    <div><strong>Reporter:</strong> ${Abiso.escapeHtml(r.reporter_name)} (${Abiso.escapeHtml(r.reporter_email)})</div>
                    <div><strong>Barangay:</strong> ${Abiso.escapeHtml(r.barangay_name)}</div>
                    <div><strong>Location / Street:</strong> ${Abiso.escapeHtml(r.location)}</div>
                    <div><strong>Date &amp; Time Observed:</strong> ${Abiso.escapeHtml(Abiso.formatDate(r.observed_datetime))}</div>
                    <div><strong>Submitted:</strong> ${Abiso.escapeHtml(Abiso.formatDate(r.created_at))}</div>
                </div>
                <div class="form-group">
                    <label class="form-label">Resident Description</label>
                    <p style="white-space: pre-line; color: var(--text-secondary); background: var(--surface-subtle); padding: 0.75rem; border-radius: var(--radius-sm); border: 1px solid var(--border);">${Abiso.escapeHtml(r.description)}</p>
                </div>
                <div class="form-grid">
                    <div class="form-group">
                        <label class="form-label" for="reviewStatus">Update Status</label>
                        <select id="reviewStatus" class="form-control">
                            ${['Pending', 'Verified', 'Rejected', 'Resolved'].map((st) =>
                                `<option value="${st}" ${r.status === st ? 'selected' : ''}>${st}</option>`
                            ).join('')}
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="reviewRemarks">Admin Remarks</label>
                        <input type="text" id="reviewRemarks" class="form-control" placeholder="Verification note or line crew update...">
                    </div>
                </div>
                ${historyHtml}`,
                `<button type="button" class="btn btn-secondary" onclick="Abiso.modal.close()">Close</button>
                 <button type="button" class="btn btn-primary" id="saveReportStatusBtn">Save Status</button>
                 <a href="${Abiso.url('admin/create-announcement.php?from_report=' + r.id)}"
                    class="btn btn-accent ${r.status === 'Verified' ? '' : 'is-hidden'}" id="issueAdvisoryLink">
                    Create Emergency Announcement
                 </a>`
            );

            const saveBtn = document.getElementById('saveReportStatusBtn');
            saveBtn?.addEventListener('click', async () => {
                const status = document.getElementById('reviewStatus').value;
                const remarks = document.getElementById('reviewRemarks').value.trim();
                Abiso.setLoading(saveBtn, true, 'Updating...');
                try {
                    const up = await Abiso.api('api/reports/index.php', {
                        method: 'PUT',
                        body: { id: r.id, status, remarks },
                    });
                    Abiso.toast(up.message, 'success');
                    loadReports();
                    if (status === 'Verified') {
                        document.getElementById('issueAdvisoryLink')?.classList.remove('is-hidden');
                        Abiso.setLoading(saveBtn, false);
                    } else {
                        Abiso.modal.close();
                    }
                } catch (err) {
                    Abiso.toast(err.message, 'error');
                    Abiso.setLoading(saveBtn, false);
                }
            });
        } catch (err) {
            Abiso.modal.open('Error', `<p class="text-danger">${Abiso.escapeHtml(err.message)}</p>`);
        }
    }

    [fStatus, fBarangay].forEach((el) => el.addEventListener('change', loadReports));
    loadReports();
})();
</script>
HTML;

require __DIR__ . '/../includes/footer.php';
