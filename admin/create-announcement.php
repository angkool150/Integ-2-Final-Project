<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

require_role('admin');
$pageTitle = 'Create Power Announcement';
$activeNav = 'announcements';

$conn = Database::getInstance()->getConnection();
$barangays = $conn->query(
    'SELECT b.id, b.barangay_name,
            (SELECT COUNT(*) FROM subscriptions s WHERE s.barangay_id = b.id) AS subscriber_count
     FROM barangays b
     ORDER BY b.barangay_name ASC'
)->fetchAll();

// Optional pre-fill when creating an emergency power announcement from a verified resident outage report.
$sourceReport = null;
if (!empty($_GET['from_report'])) {
    $stmt = $conn->prepare(
        'SELECT r.*, b.barangay_name, u.full_name AS reporter_name
         FROM outage_reports r
         INNER JOIN barangays b ON b.id = r.barangay_id
         INNER JOIN users u ON u.id = r.user_id
         WHERE r.id = :id LIMIT 1'
    );
    $stmt->execute([':id' => (int) $_GET['from_report']]);
    $sourceReport = $stmt->fetch() ?: null;
}

$defaultStart = date('Y-m-d\TH:i');
$defaultEnd = date('Y-m-d\TH:i', strtotime('+4 hours'));
$prefillBarangayId = $sourceReport ? (int) $sourceReport['barangay_id'] : 0;
$prefillAnnType = $sourceReport ? 'Emergency' : 'Scheduled';
$prefillStatus = $sourceReport ? 'Ongoing' : 'Upcoming';
$prefillTitle = $sourceReport
    ? sprintf('Emergency Power Interruption near %s', $sourceReport['location'])
    : '';
$prefillDesc = $sourceReport
    ? sprintf(
        "Verified resident power outage report at %s, %s (observed %s).\n\nDetails: %s\n\nLine crews have been alerted and power restoration is underway.",
        $sourceReport['location'],
        $sourceReport['barangay_name'],
        format_datetime($sourceReport['observed_datetime']),
        $sourceReport['description']
    )
    : '';

require __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <div>
        <h2>Publish New Power Announcement</h2>
        <p class="page-subtitle">Publishing automatically notifies residents subscribed to the affected barangay via the Observer Pattern.</p>
    </div>
    <div class="page-actions">
        <a href="<?= e(base_url('admin/announcements.php')) ?>" class="btn btn-secondary">Back to Power Announcements</a>
    </div>
</div>

<?php if ($sourceReport): ?>
    <div class="alert-banner alert-banner-info">
        <div>
            <strong>Prefilled from Verified Power Outage Report #<?= (int) $sourceReport['id'] ?></strong>
            <div style="font-size: 0.85rem; margin-top: 2px;">
                Reported by <?= e($sourceReport['reporter_name']) ?> in <?= e($sourceReport['barangay_name']) ?> (<?= e($sourceReport['location']) ?>). Review and publish as an official emergency power advisory.
            </div>
        </div>
    </div>
<?php endif; ?>

<div class="card" style="max-width: 820px;">
    <div class="card-body">
        <div id="createAlert" class="alert-banner alert-banner-emergency is-hidden" role="alert"></div>

        <form id="createAnnouncementForm" novalidate>
            <div class="form-grid">
                <div class="form-group span-2">
                    <label class="form-label" for="title">Announcement Title</label>
                    <input type="text" id="title" name="title" class="form-control"
                           value="<?= e($prefillTitle) ?>"
                           placeholder="e.g. Scheduled Feeder Line Maintenance along Quezon St., Barangay Central" required>
                </div>

                <div class="form-group span-2">
                    <label class="form-label" for="barangay_id">Affected Barangay</label>
                    <select id="barangay_id" name="barangay_id" class="form-control" required>
                        <option value="">— Select Barangay —</option>
                        <?php foreach ($barangays as $b): ?>
                            <option value="<?= (int) $b['id'] ?>"
                                    data-subscribers="<?= (int) $b['subscriber_count'] ?>"
                                    <?= $prefillBarangayId === (int) $b['id'] ? 'selected' : '' ?>>
                                <?= e($b['barangay_name']) ?> (<?= (int) $b['subscriber_count'] ?> subscribed)
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <div class="form-hint" id="subscriberHint">Only residents subscribed to the chosen barangay will be notified.</div>
                </div>

                <div class="form-group">
                    <label class="form-label" for="announcement_type">Category</label>
                    <select id="announcement_type" name="announcement_type" class="form-control" required>
                        <option value="Scheduled" <?= $prefillAnnType === 'Scheduled' ? 'selected' : '' ?>>Scheduled</option>
                        <option value="Emergency" <?= $prefillAnnType === 'Emergency' ? 'selected' : '' ?>>Emergency</option>
                    </select>
                </div>

                <div class="form-group">
                    <label class="form-label" for="status">Status</label>
                    <select id="status" name="status" class="form-control" required>
                        <option value="Upcoming" <?= $prefillStatus === 'Upcoming' ? 'selected' : '' ?>>Upcoming</option>
                        <option value="Ongoing" <?= $prefillStatus === 'Ongoing' ? 'selected' : '' ?>>Ongoing</option>
                        <option value="Resolved">Resolved</option>
                        <option value="Cancelled">Cancelled</option>
                    </select>
                </div>

                <div class="form-group">
                    <label class="form-label" for="start_datetime">Start Date and Time</label>
                    <input type="datetime-local" id="start_datetime" name="start_datetime" class="form-control" value="<?= e($defaultStart) ?>" required>
                </div>

                <div class="form-group">
                    <label class="form-label" for="end_datetime">Expected End Date and Time</label>
                    <input type="datetime-local" id="end_datetime" name="end_datetime" class="form-control" value="<?= e($defaultEnd) ?>" required>
                </div>

                <div class="form-group span-2">
                    <label class="form-label" for="description">Description</label>
                    <textarea id="description" name="description" class="form-control" rows="5"
                              placeholder="Explain the reason for the power interruption, affected streets/feeders, and safety reminders..." required><?= e($prefillDesc) ?></textarea>
                </div>
            </div>

            <div style="display: flex; justify-content: flex-end; gap: 0.7rem; margin-top: 1.25rem;">
                <a href="<?= e(base_url('admin/announcements.php')) ?>" class="btn btn-secondary">Cancel</a>
                <button type="submit" id="publishBtn" class="btn btn-primary">
                    <?= icon('bolt', 16) ?> Publish &amp; Notify Residents
                </button>
            </div>
        </form>
    </div>
</div>

<?php
$extraScript = <<<'HTML'
<script>
(function () {
    const form = document.getElementById('createAnnouncementForm');
    const alertBox = document.getElementById('createAlert');
    const publishBtn = document.getElementById('publishBtn');
    const brgySelect = document.getElementById('barangay_id');
    const hint = document.getElementById('subscriberHint');
    const annType = document.getElementById('announcement_type');
    const statusSel = document.getElementById('status');

    function updateSubscriberHint() {
        const opt = brgySelect.options[brgySelect.selectedIndex];
        if (!opt || !opt.value) {
            hint.textContent = 'Only residents subscribed to the chosen barangay will be notified.';
            return;
        }
        const count = Number(opt.dataset.subscribers || 0);
        hint.textContent = `Observer Pattern target: ${count} subscribed ${count === 1 ? 'resident' : 'residents'} in this barangay will receive an in-app power alert.`;
    }

    brgySelect.addEventListener('change', updateSubscriberHint);
    annType.addEventListener('change', () => {
        if (annType.value === 'Emergency' && statusSel.value === 'Upcoming') {
            statusSel.value = 'Ongoing';
        }
    });
    updateSubscriberHint();

    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        alertBox.classList.add('is-hidden');
        Abiso.showFieldErrors(form, {});

        const payload = {
            title: form.title.value.trim(),
            barangay_id: Number(form.barangay_id.value),
            announcement_type: form.announcement_type.value,
            status: form.status.value,
            start_datetime: form.start_datetime.value,
            end_datetime: form.end_datetime.value,
            description: form.description.value.trim(),
        };

        Abiso.setLoading(publishBtn, true, 'Publishing...');
        try {
            const res = await Abiso.api('api/announcements/index.php', {
                method: 'POST',
                body: payload,
            });
            Abiso.toast(res.message, 'success');
            setTimeout(() => {
                window.location.href = Abiso.url('admin/announcements.php');
            }, 900);
        } catch (err) {
            alertBox.textContent = err.message;
            alertBox.classList.remove('is-hidden');
            Abiso.showFieldErrors(form, err.errors);
            Abiso.setLoading(publishBtn, false);
        }
    });
})();
</script>
HTML;

require __DIR__ . '/../includes/footer.php';
