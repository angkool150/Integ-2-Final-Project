<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

require_role('admin');
$pageTitle = 'Edit Power Announcement';
$activeNav = 'announcements';

$id = (int) ($_GET['id'] ?? 0);
$conn = Database::getInstance()->getConnection();

$stmt = $conn->prepare('SELECT * FROM announcements WHERE id = :id LIMIT 1');
$stmt->execute([':id' => $id]);
$announcement = $stmt->fetch();

if (!$announcement) {
    header('Location: ' . base_url('admin/announcements.php'));
    exit;
}

$barangays = get_all_barangays();

require __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <div>
        <h2>Edit Power Announcement #<?= (int) $announcement['id'] ?></h2>
        <p class="page-subtitle">Update announcement details, schedule window, or interruption status.</p>
    </div>
    <div class="page-actions">
        <a href="<?= e(base_url('admin/announcements.php')) ?>" class="btn btn-secondary">Back to Power Announcements</a>
    </div>
</div>

<div class="card" style="max-width: 820px;">
    <div class="card-body">
        <div id="editAlert" class="alert-banner alert-banner-emergency is-hidden" role="alert"></div>

        <form id="editAnnouncementForm" novalidate>
            <input type="hidden" name="id" value="<?= (int) $announcement['id'] ?>">

            <div class="form-grid">
                <div class="form-group span-2">
                    <label class="form-label" for="title">Announcement Title</label>
                    <input type="text" id="title" name="title" class="form-control" value="<?= e($announcement['title']) ?>" required>
                </div>

                <div class="form-group span-2">
                    <label class="form-label" for="barangay_id">Affected Barangay</label>
                    <select id="barangay_id" name="barangay_id" class="form-control" required>
                        <?php foreach ($barangays as $b): ?>
                            <option value="<?= (int) $b['id'] ?>" <?= (int) $announcement['barangay_id'] === (int) $b['id'] ? 'selected' : '' ?>>
                                <?= e($b['barangay_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label class="form-label" for="announcement_type">Category</label>
                    <select id="announcement_type" name="announcement_type" class="form-control" required>
                        <option value="Scheduled" <?= $announcement['announcement_type'] === 'Scheduled' ? 'selected' : '' ?>>Scheduled</option>
                        <option value="Emergency" <?= $announcement['announcement_type'] === 'Emergency' ? 'selected' : '' ?>>Emergency</option>
                    </select>
                </div>

                <div class="form-group">
                    <label class="form-label" for="status">Status</label>
                    <select id="status" name="status" class="form-control" required>
                        <?php foreach (['Upcoming', 'Ongoing', 'Resolved', 'Cancelled'] as $st): ?>
                            <option value="<?= $st ?>" <?= $announcement['status'] === $st ? 'selected' : '' ?>><?= $st ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label class="form-label" for="start_datetime">Start Date and Time</label>
                    <input type="datetime-local" id="start_datetime" name="start_datetime" class="form-control"
                           value="<?= e(to_datetime_local($announcement['start_datetime'])) ?>" required>
                </div>

                <div class="form-group">
                    <label class="form-label" for="end_datetime">Expected End Date and Time</label>
                    <input type="datetime-local" id="end_datetime" name="end_datetime" class="form-control"
                           value="<?= e(to_datetime_local($announcement['end_datetime'])) ?>" required>
                </div>

                <div class="form-group span-2">
                    <label class="form-label" for="description">Description</label>
                    <textarea id="description" name="description" class="form-control" rows="5" required><?= e($announcement['description']) ?></textarea>
                </div>
            </div>

            <div style="display: flex; justify-content: flex-end; gap: 0.7rem; margin-top: 1.25rem;">
                <a href="<?= e(base_url('admin/announcements.php')) ?>" class="btn btn-secondary">Cancel</a>
                <button type="submit" id="saveBtn" class="btn btn-primary">Save Changes</button>
            </div>
        </form>
    </div>
</div>

<?php
$extraScript = <<<'HTML'
<script>
(function () {
    const form = document.getElementById('editAnnouncementForm');
    const alertBox = document.getElementById('editAlert');
    const saveBtn = document.getElementById('saveBtn');

    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        alertBox.classList.add('is-hidden');
        Abiso.showFieldErrors(form, {});

        const payload = {
            id: Number(form.id.value),
            title: form.title.value.trim(),
            barangay_id: Number(form.barangay_id.value),
            announcement_type: form.announcement_type.value,
            status: form.status.value,
            start_datetime: form.start_datetime.value,
            end_datetime: form.end_datetime.value,
            description: form.description.value.trim(),
        };

        Abiso.setLoading(saveBtn, true, 'Saving...');
        try {
            const res = await Abiso.api('api/announcements/index.php', {
                method: 'PUT',
                body: payload,
            });
            Abiso.toast(res.message, 'success');
            setTimeout(() => {
                window.location.href = Abiso.url('admin/announcements.php');
            }, 700);
        } catch (err) {
            alertBox.textContent = err.message;
            alertBox.classList.remove('is-hidden');
            Abiso.showFieldErrors(form, err.errors);
            Abiso.setLoading(saveBtn, false);
        }
    });
})();
</script>
HTML;

require __DIR__ . '/../includes/footer.php';
