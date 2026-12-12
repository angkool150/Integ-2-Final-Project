<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

$user = require_role('resident');
$pageTitle = 'Barangay Subscription';
$activeNav = 'subscriptions';

require __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <div>
        <h2>Barangay Subscription</h2>
        <p class="page-subtitle">Subscribe to your barangay to receive relevant power interruption alerts automatically.</p>
    </div>
</div>

<section class="card mb-3" id="currentSubCard">
    <div class="card-body">
        <div class="empty-state" style="padding: 1rem;"><span class="spinner"></span> Loading subscription...</div>
    </div>
</section>

<div class="page-header" style="margin-bottom: 0.9rem;">
    <div>
        <h3 style="font-size: 1.05rem;">Available Barangays</h3>
        <p class="page-subtitle" style="font-size: 0.84rem;">Select a barangay below to subscribe or switch your active barangay.</p>
    </div>
    <input type="search" id="searchBarangay" class="form-control" style="max-width: 260px;" placeholder="Filter barangays...">
</div>

<div id="barangayGrid" class="grid-3">
    <div class="card empty-state"><span class="spinner"></span> Loading barangays...</div>
</div>

<?php
$extraScript = <<<'HTML'
<script>
(function () {
    const currentCard = document.getElementById('currentSubCard');
    const grid = document.getElementById('barangayGrid');
    const searchEl = document.getElementById('searchBarangay');
    let currentSub = null;
    let barangays = [];

    async function loadAll() {
        try {
            const [subRes, brgyRes] = await Promise.all([
                Abiso.api('api/subscriptions/index.php'),
                Abiso.api('api/barangays/index.php'),
            ]);
            currentSub = subRes.data || null;
            barangays = brgyRes.data || [];
            renderCurrent();
            renderGrid();
        } catch (err) {
            currentCard.innerHTML = `<div class="card-body text-danger">${Abiso.escapeHtml(err.message)}</div>`;
        }
    }

    function renderCurrent() {
        if (!currentSub) {
            currentCard.innerHTML = `
                <div class="card-body" style="display: flex; align-items: center; justify-content: space-between; gap: 1rem; flex-wrap: wrap;">
                    <div>
                        <div class="stat-label">Current Subscription</div>
                        <h3 style="margin-top: 4px; color: var(--navy-800);">Not subscribed to any barangay</h3>
                        <p class="text-muted" style="font-size: 0.86rem; margin-top: 4px;">Pick your barangay below so interruption alerts reach your account.</p>
                    </div>
                    <span class="badge badge-warning">Action Needed</span>
                </div>`;
            return;
        }
        currentCard.innerHTML = `
            <div class="card-body" style="display: flex; align-items: center; justify-content: space-between; gap: 1rem; flex-wrap: wrap;">
                <div>
                    <div class="stat-label">Active Barangay Subscription</div>
                    <h3 style="margin-top: 4px; color: var(--navy-800);">${Abiso.escapeHtml(currentSub.barangay_name)}</h3>
                    <div class="text-muted" style="font-size: 0.82rem; margin-top: 4px;">
                        Subscribed on ${Abiso.escapeHtml(Abiso.formatDate(currentSub.subscribed_at))}
                    </div>
                </div>
                <button type="button" class="btn btn-ghost-danger btn-sm" id="unsubscribeBtn">Unsubscribe</button>
            </div>`;

        document.getElementById('unsubscribeBtn')?.addEventListener('click', async () => {
            const ok = await Abiso.confirm(
                'Remove Subscription',
                `Unsubscribe from ${currentSub.barangay_name}? You will stop receiving alerts for this barangay until you subscribe again.`,
                'Unsubscribe'
            );
            if (!ok) return;
            try {
                const res = await Abiso.api('api/subscriptions/index.php?id=' + currentSub.id, { method: 'DELETE' });
                Abiso.toast(res.message, 'success');
                loadAll();
            } catch (err) {
                Abiso.toast(err.message, 'error');
            }
        });
    }

    function renderGrid() {
        const q = searchEl.value.trim().toLowerCase();
        const filtered = barangays.filter((b) => !q || b.barangay_name.toLowerCase().includes(q));
        if (!filtered.length) {
            grid.innerHTML = '<div class="card empty-state" style="grid-column: 1 / -1;"><h3>No barangays match your search</h3></div>';
            return;
        }

        grid.innerHTML = filtered.map((b) => {
            const isSub = currentSub && Number(currentSub.barangay_id) === Number(b.id);
            return `
                <div class="barangay-card ${isSub ? 'is-subscribed' : ''}">
                    <div>
                        <div class="announcement-top" style="margin-bottom: 0.35rem;">
                            <strong style="font-size: 1rem; color: var(--navy-800);">${Abiso.escapeHtml(b.barangay_name)}</strong>
                            ${isSub ? '<span class="badge badge-success">Subscribed</span>' : ''}
                        </div>
                        <div class="text-muted" style="font-size: 0.82rem;">
                            ${Number(b.resident_count)} subscriber${Number(b.resident_count) === 1 ? '' : 's'} ·
                            ${Number(b.active_announcements)} active alert${Number(b.active_announcements) === 1 ? '' : 's'}
                        </div>
                    </div>
                    <div>
                        ${isSub
                            ? '<button type="button" class="btn btn-secondary btn-sm btn-block" disabled>Current Barangay</button>'
                            : `<button type="button" class="btn btn-primary btn-sm btn-block sub-btn" data-id="${b.id}" data-name="${Abiso.escapeHtml(b.barangay_name)}">
                                   ${currentSub ? 'Switch to this Barangay' : 'Subscribe'}
                               </button>`}
                    </div>
                </div>
            `;
        }).join('');

        grid.querySelectorAll('.sub-btn').forEach((btn) => {
            btn.addEventListener('click', async () => {
                const barangayId = Number(btn.dataset.id);
                Abiso.setLoading(btn, true, 'Updating...');
                try {
                    const res = await Abiso.api('api/subscriptions/index.php', {
                        method: 'POST',
                        body: { barangay_id: barangayId },
                    });
                    Abiso.toast(res.message, 'success');
                    loadAll();
                } catch (err) {
                    Abiso.toast(err.message, 'error');
                    Abiso.setLoading(btn, false);
                }
            });
        });
    }

    searchEl.addEventListener('input', renderGrid);
    loadAll();
})();
</script>
HTML;

require __DIR__ . '/../includes/footer.php';
