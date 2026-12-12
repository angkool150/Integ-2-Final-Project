<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

$user = require_role('resident');
$pageTitle = 'My Power Outage Reports';
$activeNav = 'my-reports';

require __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <div>
        <h2>My Power Outage Reports</h2>
        <p class="page-subtitle">Track the verification status and administrator remarks on power outage reports you submitted.</p>
    </div>
    <div class="page-actions">
        <a href="<?= e(base_url('resident/report-outage.php')) ?>" class="btn btn-primary">
            <?= icon('plus', 16) ?> Report a Power Outage
        </a>
    </div>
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
                    <th class="text-right">Details</th>
                </tr>
            </thead>
            <tbody id="myReportsBody">
                <tr><td colspan="6" class="empty-state"><span class="spinner"></span> Loading your reports...</td></tr>
            </tbody>
        </table>
    </div>
</div>

<?php
$extraScript = <<<'HTML'
<script>
(function () {
    const tbody = document.getElementById('myReportsBody');

    function statusBadge(st) {
        const cls = st === 'Verified' || st === 'Resolved' ? 'success'
            : st === 'Pending' ? 'warning' : 'muted';
        return `<span class="badge badge-${cls}">${Abiso.escapeHtml(st)}</span>`;
    }

    async function loadMyReports() {
        try {
            const res = await Abiso.api('api/reports/index.php');
            const items = res.data || [];
            if (!items.length) {
                tbody.innerHTML = `<tr><td colspan="6"><div class="empty-state">
                    <h3>No power outage reports submitted yet</h3>
                    <p>If you experience an unannounced blackout, submit a report to help alert your barangay.</p>
                    <a href="${Abiso.url('resident/report-outage.php')}" class="btn btn-primary btn-sm">Report a Power Outage</a>
                </div></td></tr>`;
                return;
            }
            tbody.innerHTML = items.map((r) => `
                <tr>
                    <td><strong>Report #${r.id}</strong></td>
                    <td>
                        <div><strong>${Abiso.escapeHtml(r.barangay_name)}</strong></div>
                        <div class="text-muted" style="font-size: 0.8rem;">${Abiso.escapeHtml(r.location)}</div>
                    </td>
                    <td style="font-size: 0.81rem;">${Abiso.escapeHtml(Abiso.formatDate(r.observed_datetime))}</td>
                    <td>${statusBadge(r.status)}</td>
                    <td class="text-muted" style="font-size: 0.81rem;">${Abiso.escapeHtml(Abiso.formatDate(r.created_at))}</td>
                    <td class="text-right">
                        <button type="button" class="btn btn-secondary btn-sm track-btn" data-id="${r.id}">Track Status</button>
                    </td>
                </tr>
            `).join('');

            tbody.querySelectorAll('.track-btn').forEach((btn) => {
                btn.addEventListener('click', () => openReportDetail(Number(btn.dataset.id)));
            });
        } catch (err) {
            tbody.innerHTML = `<tr><td colspan="6" class="empty-state text-danger">${Abiso.escapeHtml(err.message)}</td></tr>`;
        }
    }

    async function openReportDetail(id) {
        Abiso.modal.open('Power Outage Report #' + id, '<div class="empty-state"><span class="spinner"></span> Loading...</div>');
        try {
            const res = await Abiso.api('api/reports/index.php?id=' + id);
            const r = res.data;
            const historyHtml = (r.history && r.history.length)
                ? `<div class="mt-2"><strong style="font-size: 0.86rem;">Verification History</strong>
                   <div class="timeline mt-1">${r.history.map((h) => `
                       <div class="timeline-item" style="font-size: 0.83rem;">
                           <div><strong>${Abiso.escapeHtml(h.previous_status)} &rarr; ${Abiso.escapeHtml(h.new_status)}</strong></div>
                           ${h.remarks ? `<div class="text-secondary">${Abiso.escapeHtml(h.remarks)}</div>` : ''}
                           <div class="text-muted" style="font-size: 0.74rem;">${Abiso.escapeHtml(Abiso.formatDate(h.created_at))}</div>
                       </div>
                   `).join('')}</div></div>`
                : '<p class="text-muted mt-2" style="font-size: 0.84rem;">Pending review by barangay administrators.</p>';

            Abiso.modal.open(
                `Power Outage Report #${r.id}`,
                `<div class="badge-row mb-2">
                    ${statusBadge(r.status)}
                </div>
                <div class="demo-box" style="margin-top: 0; margin-bottom: 1rem;">
                    <div><strong>Barangay:</strong> ${Abiso.escapeHtml(r.barangay_name)}</div>
                    <div><strong>Location / Street:</strong> ${Abiso.escapeHtml(r.location)}</div>
                    <div><strong>Date &amp; Time Observed:</strong> ${Abiso.escapeHtml(Abiso.formatDate(r.observed_datetime))}</div>
                    <div><strong>Submitted:</strong> ${Abiso.escapeHtml(Abiso.formatDate(r.created_at))}</div>
                </div>
                <p style="white-space: pre-line; color: var(--text-secondary);">${Abiso.escapeHtml(r.description)}</p>
                ${historyHtml}`
            );
        } catch (err) {
            Abiso.modal.open('Error', `<p class="text-danger">${Abiso.escapeHtml(err.message)}</p>`);
        }
    }

    loadMyReports();
})();
</script>
HTML;

require __DIR__ . '/../includes/footer.php';
