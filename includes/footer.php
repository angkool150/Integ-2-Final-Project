<?php
declare(strict_types=1);

$mobileUser = current_user();
$isAppLayout = (($layout ?? 'app') === 'app' && $mobileUser !== null);
$activeNavKey = $activeNav ?? '';
?>
<?php if ($isAppLayout): ?>
        </main>
    </div>
</div>
</div>

<!-- Mobile Bottom Navigation Bar (visible <= 860px) -->
<nav class="mobile-bottom-nav" aria-label="Mobile navigation">
    <?php if ($mobileUser['role'] === 'resident'): ?>
        <?php $mobUnread = isset($unreadCount) ? (int) $unreadCount : get_unread_notification_count((int) $mobileUser['id']); ?>
        <a href="<?= e(base_url('resident/dashboard.php')) ?>" class="mob-nav-link <?= $activeNavKey === 'dashboard' ? 'is-active' : '' ?>">
            <?= icon('dashboard', 20) ?><span>Home</span>
        </a>
        <a href="<?= e(base_url('resident/announcements.php')) ?>" class="mob-nav-link <?= $activeNavKey === 'announcements' ? 'is-active' : '' ?>">
            <?= icon('bolt', 20) ?><span>Alerts</span>
        </a>
        <a href="<?= e(base_url('resident/notifications.php')) ?>" class="mob-nav-link <?= $activeNavKey === 'notifications' ? 'is-active' : '' ?>">
            <span class="mob-nav-icon-wrap">
                <?= icon('bell', 20) ?>
                <span class="mob-nav-badge <?= $mobUnread > 0 ? '' : 'is-hidden' ?>" data-unread-badge><?= $mobUnread ?></span>
            </span>
            <span>Inbox</span>
        </a>
        <a href="<?= e(base_url('resident/report-outage.php')) ?>" class="mob-nav-link <?= $activeNavKey === 'report-outage' ? 'is-active' : '' ?>">
            <?= icon('alert', 20) ?><span>Report</span>
        </a>
        <a href="<?= e(base_url('resident/profile.php')) ?>" class="mob-nav-link <?= $activeNavKey === 'profile' ? 'is-active' : '' ?>">
            <?= icon('user', 20) ?><span>Profile</span>
        </a>
    <?php else: ?>
        <a href="<?= e(base_url('admin/dashboard.php')) ?>" class="mob-nav-link <?= $activeNavKey === 'dashboard' ? 'is-active' : '' ?>">
            <?= icon('dashboard', 20) ?><span>Home</span>
        </a>
        <a href="<?= e(base_url('admin/announcements.php')) ?>" class="mob-nav-link <?= $activeNavKey === 'announcements' ? 'is-active' : '' ?>">
            <?= icon('bolt', 20) ?><span>Alerts</span>
        </a>
        <a href="<?= e(base_url('admin/reports.php')) ?>" class="mob-nav-link <?= $activeNavKey === 'reports' ? 'is-active' : '' ?>">
            <?= icon('alert', 20) ?><span>Reports</span>
        </a>
        <a href="<?= e(base_url('admin/barangays.php')) ?>" class="mob-nav-link <?= $activeNavKey === 'barangays' ? 'is-active' : '' ?>">
            <?= icon('map-pin', 20) ?><span>Areas</span>
        </a>
        <a href="<?= e(base_url('admin/profile.php')) ?>" class="mob-nav-link <?= $activeNavKey === 'profile' ? 'is-active' : '' ?>">
            <?= icon('user', 20) ?><span>Profile</span>
        </a>
    <?php endif; ?>
</nav>
<?php endif; ?>

<!-- Reusable Modal Dialog -->
<div class="modal-overlay is-hidden" id="abisoModal" role="dialog" aria-modal="true" aria-labelledby="abisoModalTitle">
    <div class="modal-card">
        <div class="modal-header">
            <h3 class="modal-title" id="abisoModalTitle"></h3>
            <button type="button" class="icon-btn" id="abisoModalClose" aria-label="Close dialog">&times;</button>
        </div>
        <div class="modal-body" id="abisoModalBody"></div>
        <div class="modal-footer is-hidden" id="abisoModalFooter"></div>
    </div>
</div>

<!-- Toast Container -->
<div class="toast-container" id="toastContainer" aria-live="polite" aria-atomic="true"></div>

<script src="<?= e(base_url('assets/js/app.js')) ?>"></script>
<?php if (!empty($extraScript)): ?>
    <?= $extraScript ?>
<?php endif; ?>
</body>
</html>
