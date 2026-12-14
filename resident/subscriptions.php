<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

$user = require_role('resident');
$pageTitle = 'Barangay Subscription';
$activeNav = 'subscriptions';

require __DIR__ . '/../includes/header.php';
?>

<p class="page-subtitle" style="margin-top: -10px; margin-bottom: 18px;">You get alerts for one barangay at a time.</p>

<section id="currentSubCard">
    <div class="sub-hero-dark">
        <div class="empty-state" style="padding: 1rem; color: #CCCCCC;"><span class="spinner"></span> Loading subscription...</div>
    </div>
</section>

<section class="sub-directory-card">
    <div class="sub-dir-head">
        <h2>All barangays <span class="sub-dir-count" id="barangayTotalCount"></span></h2>
        <input type="search" id="searchBarangay" class="form-control" style="max-width: 260px;" placeholder="Search barangay">
    </div>

    <div id="barangayGrid" class="sub-dir-grid">
        <div class="empty-state" style="grid-column: 1 / -1;"><span class="spinner"></span> Loading barangays...</div>
    </div>
</section>

<?php
$extraScript = <<<'HTML'
<script>
(function () {
    const currentCard = document.getElementById('currentSubCard');
    const grid = document.getElementById('barangayGrid');
    const searchEl = document.getElementById('searchBarangay');
    const countEl = document.getElementById('barangayTotalCount');
    let currentSub = null;
    let barangays = [];

    function shortName(name) {
        return (name || '').replace(/^Barangay\s+/i, '');
    }

    async function loadAll() {
        try {
            const [subRes, brgyRes] = await Promise.all([
                Abiso.api('api/subscriptions/index.php'),
                Abiso.api('api/barangays/index.php'),
            ]);
            currentSub = subRes.data || null;
            barangays = brgyRes.data || [];
            if (countEl) countEl.textContent = String(barangays.length);
            renderCurrent();
            renderGrid();
        } catch (err) {
            currentCard.innerHTML = `<div class="card card-body text-danger">${Abiso.escapeHtml(err.message)}</div>`;
        }
    }

    function renderCurrent() {
        const pinSvg = '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 21s7-6 7-11a7 7 0 0 0-14 0c0 5 7 11 7 11z"/><circle cx="12" cy="10" r="2.5"/></svg>';
        const topbarSub = document.querySelector('.topbar-user-sub');
        if (topbarSub) {
            topbarSub.textContent = currentSub ? currentSub.barangay_name : 'No barangay selected';
        }

        if (!currentSub) {
            currentCard.innerHTML = `
                <div class="sub-hero-dark">
                    <div class="sub-hero-left">
                        <span class="sub-pin-badge">${pinSvg}</span>
                        <div>
                            <div class="sub-hero-kicker">Your barangay</div>
                            <div class="sub-hero-name">Not subscribed yet</div>
                            <div class="sub-hero-since">Select your barangay below to receive targeted power alerts</div>
                        </div>
                    </div>
                </div>`;
            return;
        }

        const matched = barangays.find((b) => Number(b.id) === Number(currentSub.barangay_id));
        const activeAlerts = matched ? Number(matched.active_announcements || 0) : 0;
        const subscribers = matched ? Number(matched.resident_count || 0) : 0;

        currentCard.innerHTML = `
            <div class="sub-hero-dark">
                <div class="sub-hero-left">
                    <span class="sub-pin-badge">${pinSvg}</span>
                    <div>
                        <div class="sub-hero-kicker">Your barangay</div>
                        <div class="sub-hero-name">${Abiso.escapeHtml(currentSub.barangay_name)}</div>
                        <div class="sub-hero-since">Subscribed ${Abiso.escapeHtml(Abiso.formatDate(currentSub.subscribed_at))}</div>
                    </div>
                </div>
                <div class="sub-hero-right">
                    <div class="sub-stat-box">
                        <strong>${activeAlerts}</strong>
                        <small>Active alert${activeAlerts === 1 ? '' : 's'}</small>
                    </div>
                    <div class="sub-stat-box">
                        <strong>${subscribers}</strong>
                        <small>Subscriber${subscribers === 1 ? '' : 's'}</small>
                    </div>
                    <button type="button" class="sub-unsub-btn" id="unsubscribeBtn">Unsubscribe</button>
                </div>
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
        const filtered = barangays.filter((b) => b.barangay_name.toLowerCase().includes(q));

        if (!filtered.length) {
            grid.innerHTML = '<div class="empty-state" style="grid-column: 1 / -1;"><h3>No barangays match your search</h3></div>';
            return;
        }

        grid.innerHTML = filtered.map((b) => {
            const isSub = currentSub && Number(currentSub.barangay_id) === Number(b.id);
            const subs = Number(b.resident_count || 0);
            const alerts = Number(b.active_announcements || 0);
            return `
                <div class="sub-tile ${isSub ? 'is-current' : ''}">
                    <div class="sub-tile-info">
                        <div class="sub-tile-name" title="${Abiso.escapeHtml(b.barangay_name)}">${Abiso.escapeHtml(shortName(b.barangay_name))}</div>
                        <div class="sub-tile-meta">
                            <span>${subs} subscriber${subs === 1 ? '' : 's'}</span>
                            ${alerts > 0 ? `<span class="sub-alert-pill">${alerts} alert${alerts === 1 ? '' : 's'}</span>` : ''}
                        </div>
                    </div>
                    ${isSub
                        ? '<span class="sub-current-tag">&#10003; Current</span>'
                        : `<button type="button" class="sub-switch-btn subscribe-btn" data-id="${b.id}">${currentSub ? 'Switch' : 'Subscribe'}</button>`}
                </div>
            `;
        }).join('');

        grid.querySelectorAll('.subscribe-btn').forEach((btn) => {
            btn.addEventListener('click', async () => {
                const barangayId = Number(btn.dataset.id);
                Abiso.setLoading(btn, true, '...');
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
