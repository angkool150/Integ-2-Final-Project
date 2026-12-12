<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

$user = require_role('resident');
$pageTitle = 'Report a Power Outage';
$activeNav = 'report-outage';

$subscription = get_user_subscription((int) $user['id']);
$barangays = get_all_barangays();
$defaultBarangayId = $subscription ? (int) $subscription['barangay_id'] : 0;
$defaultObserved = date('Y-m-d\TH:i');

require __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <div>
        <h2>Power Outage Reporting</h2>
        <p class="page-subtitle">Alert barangay administrators about unexpected power interruptions not listed in official announcements.</p>
    </div>
    <div class="page-actions">
        <a href="<?= e(base_url('resident/my-reports.php')) ?>" class="btn btn-secondary">View My Reports</a>
    </div>
</div>

<div class="alert-banner alert-banner-info" style="max-width: 780px;">
    <div>
        <strong>Admin Verification Process</strong>
        <div style="font-size: 0.85rem; margin-top: 2px;">
            Your submission will be logged with <strong>Pending</strong> status. Administrators review and verify reports before publishing official emergency power announcements.
        </div>
    </div>
</div>

<div class="card" style="max-width: 780px;">
    <div class="card-body">
        <div id="reportAlert" class="alert-banner alert-banner-emergency is-hidden" role="alert"></div>

        <form id="reportOutageForm" novalidate>
            <div class="form-grid">
                <div class="form-group">
                    <label class="form-label" for="barangay_id">Affected Barangay</label>
                    <select id="barangay_id" name="barangay_id" class="form-control" required>
                        <option value="">— Select Barangay —</option>
                        <?php foreach ($barangays as $b): ?>
                            <option value="<?= (int) $b['id'] ?>" <?= $defaultBarangayId === (int) $b['id'] ? 'selected' : '' ?>>
                                <?= e($b['barangay_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label class="form-label" for="observed_datetime">Date and Time Observed</label>
                    <input type="datetime-local" id="observed_datetime" name="observed_datetime" class="form-control"
                           value="<?= e($defaultObserved) ?>" required>
                </div>

                <div class="form-group span-2">
                    <label class="form-label" for="location">Location or Street</label>
                    <input type="text" id="location" name="location" class="form-control"
                           placeholder="e.g. Purok 3, Sampaguita St. near Barangay Hall" required>
                </div>

                <div class="form-group span-2">
                    <label class="form-label" for="description">Description</label>
                    <textarea id="description" name="description" class="form-control" rows="5"
                              placeholder="Describe the power outage: are neighboring houses affected? Did you observe flickering lights, a loud transformer pop, or downed power lines?" required></textarea>
                </div>
            </div>

            <div style="display: flex; justify-content: flex-end; gap: 0.7rem; margin-top: 1.25rem;">
                <a href="<?= e(base_url('resident/dashboard.php')) ?>" class="btn btn-secondary">Cancel</a>
                <button type="submit" id="submitReportBtn" class="btn btn-primary">
                    <?= icon('alert', 16) ?> Submit Power Outage Report
                </button>
            </div>
        </form>
    </div>
</div>

<?php
$extraScript = <<<'HTML'
<script>
(function () {
    const form = document.getElementById('reportOutageForm');
    const alertBox = document.getElementById('reportAlert');
    const submitBtn = document.getElementById('submitReportBtn');

    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        alertBox.classList.add('is-hidden');
        Abiso.showFieldErrors(form, {});

        const payload = {
            barangay_id: Number(form.barangay_id.value),
            observed_datetime: form.observed_datetime.value,
            location: form.location.value.trim(),
            description: form.description.value.trim(),
        };

        Abiso.setLoading(submitBtn, true, 'Submitting...');
        try {
            const res = await Abiso.api('api/reports/index.php', {
                method: 'POST',
                body: payload,
            });
            Abiso.toast(res.message, 'success');
            setTimeout(() => {
                window.location.href = Abiso.url('resident/my-reports.php');
            }, 850);
        } catch (err) {
            alertBox.textContent = err.message;
            alertBox.classList.remove('is-hidden');
            Abiso.showFieldErrors(form, err.errors);
            Abiso.setLoading(submitBtn, false);
        }
    });
})();
</script>
HTML;

require __DIR__ . '/../includes/footer.php';
