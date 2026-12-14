<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

$user = require_role('resident');
$pageTitle = 'Report an Outage';
$activeNav = 'report-outage';

$conn = Database::getInstance()->getConnection();
$subscription = get_user_subscription((int) $user['id']);
$barangays = get_all_barangays();
$defaultBarangayId = $subscription ? (int) $subscription['barangay_id'] : 0;
$defaultObserved = date('Y-m-d\TH:i');

// Fetch ongoing announcements keyed by barangay_id to show duplicate warning banner
$ongoingRows = $conn->query(
    "SELECT a.id, a.barangay_id, a.title, a.description, a.announcement_type, a.end_datetime, b.barangay_name
     FROM announcements a
     INNER JOIN barangays b ON b.id = a.barangay_id
     WHERE a.status = 'Ongoing'
     ORDER BY CASE WHEN a.announcement_type = 'Emergency' THEN 0 ELSE 1 END, a.created_at DESC"
)->fetchAll();

$ongoingByBarangay = [];
foreach ($ongoingRows as $row) {
    $bid = (int) $row['barangay_id'];
    if (!isset($ongoingByBarangay[$bid])) {
        $eTs = strtotime($row['end_datetime']);
        $expectedBack = date('Y-m-d', $eTs) === date('Y-m-d')
            ? date('g:i A', $eTs)
            : date('M j, g:i A', $eTs);
        $ongoingByBarangay[$bid] = [
            'id' => (int) $row['id'],
            'barangay_name' => $row['barangay_name'],
            'title' => $row['title'],
            'type' => $row['announcement_type'],
            'expected_back' => $expectedBack,
        ];
    }
}
$ongoingJson = json_encode($ongoingByBarangay, JSON_FORCE_OBJECT | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

require __DIR__ . '/../includes/header.php';
?>

<div class="page-header" style="margin-bottom: 18px;">
    <div>
        <div class="page-subtitle" style="margin-top: 0;">For outages that aren't in the official announcements.</div>
    </div>
    <div class="page-actions">
        <a href="<?= e(base_url('resident/my-reports.php')) ?>" class="btn btn-white" style="border-radius: 12px; box-shadow: var(--shadow-sm);">View my reports</a>
    </div>
</div>

<!-- Smart Duplicate Warning Banner (shown dynamically when selected barangay has an Ongoing outage) -->
<div id="dupWarningBanner" class="dup-warning-banner is-hidden" role="status">
    <div class="dup-warning-left">
        <?= icon('alert', 20) ?>
        <div>
            <strong id="dupWarningTitle"></strong>
            <small id="dupWarningDesc"></small>
        </div>
    </div>
    <a href="#" id="dupWarningLink" class="btn-rect-accent" style="min-height: 38px; padding: 0 18px;">View it</a>
</div>

<div class="report-split">
    <section class="report-form-card">
        <div id="reportAlert" class="alert-banner alert-banner-emergency is-hidden" role="alert"></div>

        <form id="reportOutageForm" novalidate>
            <div class="form-grid">
                <div class="form-group">
                    <label class="form-label" for="barangay_id">Affected barangay</label>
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
                    <label class="form-label" for="observed_datetime">Date and time observed</label>
                    <input type="datetime-local" id="observed_datetime" name="observed_datetime" class="form-control"
                           value="<?= e($defaultObserved) ?>" required>
                </div>

                <div class="form-group span-2">
                    <label class="form-label" for="location">Location or street</label>
                    <input type="text" id="location" name="location" class="form-control"
                           placeholder="e.g. Purok 3, Sampaguita St. near Barangay Hall" required>
                </div>

                <div class="form-group span-2">
                    <span class="form-label">What did you notice?</span>
                    <div class="symptom-chips" id="symptomChips">
                        <button type="button" class="symptom-chip" data-chip="No power at all">No power at all</button>
                        <button type="button" class="symptom-chip" data-chip="Flickering lights">Flickering lights</button>
                        <button type="button" class="symptom-chip" data-chip="Loud transformer pop">Loud transformer pop</button>
                        <button type="button" class="symptom-chip" data-chip="Downed power line">Downed power line</button>
                        <button type="button" class="symptom-chip" data-chip="Neighbors also affected">Neighbors also affected</button>
                    </div>
                </div>

                <div class="form-group span-2">
                    <label class="form-label" for="description">Description</label>
                    <textarea id="description" name="description" class="form-control" rows="5"
                              placeholder="Add anything else the administrator should know" required></textarea>
                </div>
            </div>

            <div style="display: flex; justify-content: flex-end; gap: 10px; margin-top: 1.25rem;">
                <button type="button" id="clearReportBtn" class="btn btn-secondary" style="border-radius: 12px; min-height: 44px;">Clear</button>
                <button type="submit" id="submitReportBtn" class="btn-rect-accent">Submit report</button>
            </div>
        </form>
    </section>

    <aside class="report-aside" aria-label="Safety hotline and verification process">
        <section class="hotline-dark-card">
            <h3>Downed or sparking line?</h3>
            <p>Stay far away and don't touch it. Call the community hotline.</p>
            <div class="hotline-number">(02) 8555-0194</div>
        </section>

        <section class="next-steps-card">
            <h3>What happens next</h3>
            <div class="v-stepper">
                <div class="v-step is-active">
                    <span class="v-step-dot" aria-hidden="true"></span>
                    <div>
                        <strong>Pending</strong>
                        <small>Your report is logged</small>
                    </div>
                </div>
                <div class="v-step">
                    <span class="v-step-dot" aria-hidden="true"></span>
                    <div>
                        <strong>Reviewed</strong>
                        <small>An administrator checks it</small>
                    </div>
                </div>
                <div class="v-step">
                    <span class="v-step-dot" aria-hidden="true"></span>
                    <div>
                        <strong>Verified</strong>
                        <small>An emergency announcement is published</small>
                    </div>
                </div>
            </div>
        </section>
    </aside>
</div>

<?php
$extraScript = <<<HTML
<script>
(function () {
    const ongoingMap = {$ongoingJson};
    const form = document.getElementById('reportOutageForm');
    const alertBox = document.getElementById('reportAlert');
    const submitBtn = document.getElementById('submitReportBtn');
    const clearBtn = document.getElementById('clearReportBtn');
    const barangaySel = document.getElementById('barangay_id');
    const dupBanner = document.getElementById('dupWarningBanner');
    const dupTitle = document.getElementById('dupWarningTitle');
    const dupDesc = document.getElementById('dupWarningDesc');
    const dupLink = document.getElementById('dupWarningLink');
    const chips = Array.from(document.querySelectorAll('#symptomChips .symptom-chip'));

    function updateDuplicateBanner() {
        const bid = Number(barangaySel.value || 0);
        const info = ongoingMap[bid];
        if (!info) {
            dupBanner.classList.add('is-hidden');
            return;
        }
        dupTitle.textContent = info.type === 'Emergency'
            ? 'An emergency repair is already listed for ' + info.barangay_name
            : 'An active power interruption is already listed for ' + info.barangay_name;
        dupDesc.textContent = info.title + ' · expected back ' + info.expected_back + ". You don't need to report this one again.";
        dupLink.href = Abiso.url('resident/announcement-details.php?id=' + info.id);
        dupBanner.classList.remove('is-hidden');
    }

    barangaySel.addEventListener('change', updateDuplicateBanner);
    updateDuplicateBanner();

    chips.forEach((chip) => {
        chip.addEventListener('click', () => {
            chip.classList.toggle('is-selected');
        });
    });

    clearBtn.addEventListener('click', () => {
        form.location.value = '';
        form.description.value = '';
        chips.forEach((c) => c.classList.remove('is-selected'));
        alertBox.classList.add('is-hidden');
        Abiso.showFieldErrors(form, {});
    });

    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        alertBox.classList.add('is-hidden');
        Abiso.showFieldErrors(form, {});

        const selectedSymptoms = chips.filter((c) => c.classList.contains('is-selected')).map((c) => c.dataset.chip);
        let desc = form.description.value.trim();
        if (selectedSymptoms.length) {
            const prefix = 'Observed: ' + selectedSymptoms.join(', ') + '.';
            desc = desc ? (prefix + ' ' + desc) : prefix;
        }

        const payload = {
            barangay_id: Number(form.barangay_id.value),
            observed_datetime: form.observed_datetime.value,
            location: form.location.value.trim(),
            description: desc,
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
            }, 600);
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
