<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

$user = require_role('resident');
$pageTitle = 'Power Announcements';
$activeNav = 'announcements';

$conn = Database::getInstance()->getConnection();
$subscription = get_user_subscription((int) $user['id']);
$myBarangayId = $subscription ? (int) $subscription['barangay_id'] : 0;
$myBarangayName = $subscription ? $subscription['barangay_name'] : '';

// Compute status banner for the resident's barangay
$bannerActiveCount = 0;
$bannerLastCompleted = null;
$bannerFirstActive = null;

if ($myBarangayId > 0) {
    $actStmt = $conn->prepare(
        "SELECT title, announcement_type, status, start_datetime, end_datetime
         FROM announcements
         WHERE barangay_id = :bid AND status IN ('Ongoing', 'Upcoming')
         ORDER BY CASE WHEN status = 'Ongoing' THEN 0 ELSE 1 END, start_datetime ASC"
    );
    $actStmt->execute([':bid' => $myBarangayId]);
    $actRows = $actStmt->fetchAll();
    $bannerActiveCount = count($actRows);
    $bannerFirstActive = $actRows[0] ?? null;

    if ($bannerActiveCount === 0) {
        $lastStmt = $conn->prepare(
            "SELECT end_datetime FROM announcements
             WHERE barangay_id = :bid AND status = 'Resolved'
             ORDER BY end_datetime DESC LIMIT 1"
        );
        $lastStmt->execute([':bid' => $myBarangayId]);
        $lastDt = $lastStmt->fetchColumn();
        if ($lastDt) {
            $bannerLastCompleted = date('F j', strtotime((string) $lastDt));
        }
    }
}

require __DIR__ . '/../includes/header.php';
?>

<!-- Dark Status Banner -->
<section class="ann-status-banner" aria-label="Barangay power status">
    <div class="ann-status-left">
        <?php if ($bannerActiveCount > 0): ?>
            <span class="ann-status-icon is-alert"><?= icon('alert', 22) ?></span>
            <div>
                <div class="ann-status-title">
                    <?= $bannerActiveCount ?> active interruption<?= $bannerActiveCount === 1 ? '' : 's' ?> listed for <?= e($myBarangayName) ?>
                </div>
                <?php
                $bfStart = strtotime($bannerFirstActive['start_datetime']);
                $bfEnd = strtotime($bannerFirstActive['end_datetime']);
                $bfEndStr = date('Y-m-d', $bfStart) === date('Y-m-d', $bfEnd)
                    ? date('g:i A', $bfEnd)
                    : date('M j, g:i A', $bfEnd);
                ?>
                <div class="ann-status-sub">
                    <?= e($bannerFirstActive['title']) ?> · <?= e(date('M j, g:i A', $bfStart)) ?> – <?= e($bfEndStr) ?>
                </div>
            </div>
        <?php elseif ($myBarangayId > 0): ?>
            <span class="ann-status-icon">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>
            </span>
            <div>
                <div class="ann-status-title">No interruptions listed for <?= e($myBarangayName) ?></div>
                <div class="ann-status-sub">
                    Nothing ongoing or scheduled.<?= $bannerLastCompleted ? ' The last work was completed on ' . e($bannerLastCompleted) . '.' : '' ?>
                </div>
            </div>
        <?php else: ?>
            <span class="ann-status-icon"><?= icon('map-pin', 22) ?></span>
            <div>
                <div class="ann-status-title">Viewing all Mati City barangays</div>
                <div class="ann-status-sub">Subscribe to your barangay to get personalized power status and alerts.</div>
            </div>
        <?php endif; ?>
    </div>
    <a href="<?= e(base_url('resident/report-outage.php')) ?>" class="btn-rect-accent">Power out? Report it</a>
</section>

<!-- Filter Strip -->
<div class="ann-filter-row">
    <div class="ann-scope-toggle" role="tablist" id="scopeToggle">
        <button type="button" class="ann-scope-btn" data-scope="mine" <?= $myBarangayId === 0 ? 'disabled title="Subscribe to a barangay first"' : '' ?>>My barangay</button>
        <button type="button" class="ann-scope-btn is-active" data-scope="all">All of Mati</button>
    </div>

    <input type="search" id="filterSearch" class="ann-filter-input" placeholder="Search announcements" aria-label="Search announcements">

    <select id="filterType" class="ann-filter-select" aria-label="Filter by type">
        <option value="">All types</option>
        <option value="Scheduled">Scheduled</option>
        <option value="Emergency">Emergency</option>
    </select>

    <select id="filterStatus" class="ann-filter-select" aria-label="Filter by status">
        <option value="">All statuses</option>
        <option value="Upcoming">Upcoming</option>
        <option value="Ongoing">Ongoing</option>
        <option value="Resolved">Resolved</option>
        <option value="Cancelled">Cancelled</option>
    </select>
</div>

<div id="residentAnnouncementsList" class="ann-row-list">
    <div class="card empty-state"><span class="spinner"></span> Loading power announcements...</div>
</div>

<?php
$myBidJs = (int) $myBarangayId;
$extraScript = <<<HTML
<script>
(function () {
    const myBarangayId = {$myBidJs};
    const listEl = document.getElementById('residentAnnouncementsList');
    const searchEl = document.getElementById('filterSearch');
    const typeEl = document.getElementById('filterType');
    const statusEl = document.getElementById('filterStatus');
    const scopeBtns = Array.from(document.querySelectorAll('#scopeToggle .ann-scope-btn'));
    let activeScope = 'all';
    let timer = null;

    function fmtParts(startDt, endDt) {
        const s = new Date((startDt || '').replace(' ', 'T'));
        const e = new Date((endDt || '').replace(' ', 'T'));
        const mon = Number.isNaN(s.getTime()) ? '---' : s.toLocaleDateString('en-US', { month: 'short' }).toUpperCase();
        const day = Number.isNaN(s.getTime()) ? '--' : String(s.getDate());
        const sTime = Number.isNaN(s.getTime()) ? '' : s.toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit' });
        const sameDay = !Number.isNaN(s.getTime()) && !Number.isNaN(e.getTime()) && s.toDateString() === e.toDateString();
        const eTime = Number.isNaN(e.getTime())
            ? ''
            : (sameDay
                ? e.toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit' })
                : e.toLocaleString('en-US', { month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' }));
        return { mon, day, range: sTime && eTime ? (sTime + ' – ' + eTime) : sTime };
    }

    async function load() {
        const params = new URLSearchParams();
        if (searchEl.value.trim()) params.set('search', searchEl.value.trim());
        if (activeScope === 'mine' && myBarangayId > 0) params.set('barangay_id', String(myBarangayId));
        if (typeEl.value) params.set('announcement_type', typeEl.value);
        if (statusEl.value) params.set('status', statusEl.value);

        try {
            const res = await Abiso.api('api/announcements/index.php?' + params.toString());
            const items = res.data || [];
            if (!items.length) {
                listEl.innerHTML = '<div class="card empty-state"><h3>No matching power announcements</h3><p>Try switching to "All of Mati" or clearing your filters.</p></div>';
                return;
            }
            listEl.innerHTML = items.map((a) => {
                const isEm = a.announcement_type === 'Emergency';
                const p = fmtParts(a.start_datetime, a.end_datetime);
                const statusBadge = a.status === 'Resolved' ? 'badge-success'
                    : a.status === 'Cancelled' ? 'badge-muted'
                    : a.status === 'Ongoing' ? 'badge-emergency'
                    : 'badge-scheduled';
                return `
                    <article class="ann-row-card">
                        <div class="ann-row-main">
                            <div class="ann-date-badge \${isEm ? 'is-em' : 'is-sch'}">
                                <span class="ann-date-mon">\${Abiso.escapeHtml(p.mon)}</span>
                                <span class="ann-date-day">\${Abiso.escapeHtml(p.day)}</span>
                            </div>
                            <div class="ann-row-info">
                                <div class="badge-row">
                                    <span class="badge \${isEm ? 'badge-emergency' : 'badge-scheduled'}">\${Abiso.escapeHtml(a.announcement_type)}</span>
                                    <span class="badge \${statusBadge}">\${Abiso.escapeHtml(a.status)}</span>
                                </div>
                                <h3 class="ann-row-title">
                                    <a href="\${Abiso.url('resident/announcement-details.php?id=' + a.id)}">\${Abiso.escapeHtml(a.title)}</a>
                                </h3>
                                <div class="ann-row-meta">
                                    \${Abiso.escapeHtml(a.barangay_name)} · \${Abiso.escapeHtml(p.range)}
                                </div>
                            </div>
                            <button type="button" class="ann-expand-btn" aria-expanded="false" aria-label="Toggle description">+</button>
                        </div>
                        <div class="ann-row-detail is-hidden">
                            <p>\${Abiso.escapeHtml(a.description)}</p>
                            <a href="\${Abiso.url('resident/announcement-details.php?id=' + a.id)}" class="btn btn-primary btn-sm">View full details</a>
                        </div>
                    </article>
                `;
            }).join('');

            listEl.querySelectorAll('.ann-expand-btn').forEach((btn) => {
                btn.addEventListener('click', () => {
                    const card = btn.closest('.ann-row-card');
                    const detail = card?.querySelector('.ann-row-detail');
                    if (!detail) return;
                    const open = detail.classList.toggle('is-hidden');
                    btn.textContent = open ? '+' : '−';
                    btn.setAttribute('aria-expanded', open ? 'false' : 'true');
                });
            });
        } catch (err) {
            listEl.innerHTML = `<div class="card empty-state text-danger">\${Abiso.escapeHtml(err.message)}</div>`;
        }
    }

    scopeBtns.forEach((btn) => {
        btn.addEventListener('click', () => {
            if (btn.disabled) return;
            activeScope = btn.dataset.scope;
            scopeBtns.forEach((b) => b.classList.toggle('is-active', b === btn));
            load();
        });
    });

    searchEl.addEventListener('input', () => {
        clearTimeout(timer);
        timer = setTimeout(load, 250);
    });
    [typeEl, statusEl].forEach((el) => el.addEventListener('change', load));
    load();
})();
</script>
HTML;

require __DIR__ . '/../includes/footer.php';
