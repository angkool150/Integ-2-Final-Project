<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

$user = require_role('resident');
$pageTitle = 'Power Announcements';
$activeNav = 'announcements';

$subscription = get_user_subscription((int) $user['id']);
$barangays = get_all_barangays();
$defaultBarangayId = $subscription ? (int) $subscription['barangay_id'] : '';

require __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <div>
        <h2>Power Interruption Announcements</h2>
        <p class="page-subtitle">Browse scheduled maintenance and emergency power advisories by barangay or category.</p>
    </div>
</div>

<div class="filter-bar">
    <input type="search" id="filterSearch" class="form-control search-input" placeholder="Search power announcements...">
    <select id="filterBarangay" class="form-control" aria-label="Filter by barangay">
        <option value="">All Barangays</option>
        <?php foreach ($barangays as $b): ?>
            <option value="<?= (int) $b['id'] ?>" <?= (string) $defaultBarangayId === (string) $b['id'] ? 'selected' : '' ?>>
                <?= e($b['barangay_name']) ?><?= (string) $defaultBarangayId === (string) $b['id'] ? ' (My Barangay)' : '' ?>
            </option>
        <?php endforeach; ?>
    </select>
    <select id="filterType" class="form-control" aria-label="Filter by category">
        <option value="">Scheduled &amp; Emergency</option>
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

<div id="residentAnnouncementsList" class="announcement-list">
    <div class="card empty-state"><span class="spinner"></span> Loading power announcements...</div>
</div>

<?php
$extraScript = <<<'HTML'
<script>
(function () {
    const listEl = document.getElementById('residentAnnouncementsList');
    const searchEl = document.getElementById('filterSearch');
    const brgyEl = document.getElementById('filterBarangay');
    const typeEl = document.getElementById('filterType');
    const statusEl = document.getElementById('filterStatus');
    let timer = null;

    async function load() {
        const params = new URLSearchParams();
        if (searchEl.value.trim()) params.set('search', searchEl.value.trim());
        if (brgyEl.value) params.set('barangay_id', brgyEl.value);
        if (typeEl.value) params.set('announcement_type', typeEl.value);
        if (statusEl.value) params.set('status', statusEl.value);

        try {
            const res = await Abiso.api('api/announcements/index.php?' + params.toString());
            const items = res.data || [];
            if (!items.length) {
                listEl.innerHTML = '<div class="card empty-state"><h3>No matching power announcements</h3><p>Try switching to "All Barangays" or clearing your filters.</p></div>';
                return;
            }
            listEl.innerHTML = items.map((a) => `
                <article class="announcement-card ${a.announcement_type === 'Emergency' ? 'is-emergency' : ''}">
                    <div class="announcement-top">
                        <div class="badge-row">
                            <span class="badge badge-${a.announcement_type.toLowerCase()}">${Abiso.escapeHtml(a.announcement_type)}</span>
                            <span class="badge badge-${a.status === 'Resolved' ? 'success' : a.status === 'Cancelled' ? 'muted' : a.status.toLowerCase()}">${Abiso.escapeHtml(a.status)}</span>
                        </div>
                        <span class="text-muted" style="font-size: 0.82rem; font-weight: 600;">${Abiso.escapeHtml(a.barangay_name)}</span>
                    </div>
                    <h3 class="announcement-title">
                        <a href="${Abiso.url('resident/announcement-details.php?id=' + a.id)}">${Abiso.escapeHtml(a.title)}</a>
                    </h3>
                    <p class="announcement-desc">${Abiso.escapeHtml(a.description)}</p>
                    <div class="announcement-meta">
                        <span>Start: ${Abiso.escapeHtml(Abiso.formatDate(a.start_datetime))}</span>
                        <span>Expected End: ${Abiso.escapeHtml(Abiso.formatDate(a.end_datetime))}</span>
                        <a href="${Abiso.url('resident/announcement-details.php?id=' + a.id)}" style="margin-left: auto; font-weight: 600;">View Full Details &rarr;</a>
                    </div>
                </article>
            `).join('');
        } catch (err) {
            listEl.innerHTML = `<div class="card empty-state text-danger">${Abiso.escapeHtml(err.message)}</div>`;
        }
    }

    searchEl.addEventListener('input', () => {
        clearTimeout(timer);
        timer = setTimeout(load, 250);
    });
    [brgyEl, typeEl, statusEl].forEach((el) => el.addEventListener('change', load));
    load();
})();
</script>
HTML;

require __DIR__ . '/../includes/footer.php';
