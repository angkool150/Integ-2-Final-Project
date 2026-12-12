<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

$user = require_role('resident');
$pageTitle = 'Resident Dashboard';
$activeNav = 'dashboard';

$conn = Database::getInstance()->getConnection();
$subscription = get_user_subscription((int) $user['id']);
$barangayId = $subscription ? (int) $subscription['barangay_id'] : null;

$emergencyAnnouncements = [];
$activePowerInterruptions = [];
$recentAnnouncements = [];

if ($barangayId !== null) {
    $emStmt = $conn->prepare(
        "SELECT a.*, b.barangay_name
         FROM announcements a
         INNER JOIN barangays b ON b.id = a.barangay_id
         WHERE a.barangay_id = :bid AND a.announcement_type = 'Emergency' AND a.status IN ('Ongoing', 'Upcoming')
         ORDER BY a.created_at DESC
         LIMIT 4"
    );
    $emStmt->execute([':bid' => $barangayId]);
    $emergencyAnnouncements = $emStmt->fetchAll();

    $actStmt = $conn->prepare(
        "SELECT a.*, b.barangay_name
         FROM announcements a
         INNER JOIN barangays b ON b.id = a.barangay_id
         WHERE a.barangay_id = :bid AND a.status IN ('Upcoming', 'Ongoing')
         ORDER BY CASE WHEN a.announcement_type = 'Emergency' THEN 0 ELSE 1 END, a.start_datetime ASC
         LIMIT 4"
    );
    $actStmt->execute([':bid' => $barangayId]);
    $activePowerInterruptions = $actStmt->fetchAll();

    $latStmt = $conn->prepare(
        "SELECT a.*, b.barangay_name
         FROM announcements a
         INNER JOIN barangays b ON b.id = a.barangay_id
         WHERE a.barangay_id = :bid
         ORDER BY a.created_at DESC
         LIMIT 5"
    );
    $latStmt->execute([':bid' => $barangayId]);
    $recentAnnouncements = $latStmt->fetchAll();
} else {
    $recentAnnouncements = $conn->query(
        "SELECT a.*, b.barangay_name
         FROM announcements a
         INNER JOIN barangays b ON b.id = a.barangay_id
         ORDER BY a.created_at DESC
         LIMIT 5"
    )->fetchAll();
}

$notifStmt = $conn->prepare(
    'SELECT n.id, n.announcement_id, n.message, n.is_read, n.created_at, b.barangay_name
     FROM notifications n
     INNER JOIN announcements a ON a.id = n.announcement_id
     INNER JOIN barangays b ON b.id = a.barangay_id
     WHERE n.user_id = :uid
     ORDER BY n.created_at DESC
     LIMIT 5'
);
$notifStmt->execute([':uid' => $user['id']]);
$recentNotifications = $notifStmt->fetchAll();

$unreadTotal = get_unread_notification_count((int) $user['id']);
$myReportCountStmt = $conn->prepare('SELECT COUNT(*) FROM outage_reports WHERE user_id = :uid');
$myReportCountStmt->execute([':uid' => $user['id']]);
$myReportCount = (int) $myReportCountStmt->fetchColumn();

require __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <div>
        <h2>Welcome, <?= e($user['full_name']) ?></h2>
        <p class="page-subtitle">Stay informed about scheduled maintenance and emergency power interruptions in your barangay.</p>
    </div>
    <div class="page-actions">
        <a href="<?= e(base_url('resident/report-outage.php')) ?>" class="btn btn-accent">
            <?= icon('alert', 16) ?> Report a Power Outage
        </a>
    </div>
</div>

<?php if (!$subscription): ?>
    <div class="alert-banner alert-banner-warning">
        <div style="flex: 1;">
            <strong>No Barangay Selected Yet</strong>
            <div style="font-size: 0.87rem; margin-top: 2px;">
                Subscribe to your barangay so you automatically receive power interruption notifications for your area.
            </div>
        </div>
        <a href="<?= e(base_url('resident/subscriptions.php')) ?>" class="btn btn-primary btn-sm">Choose Barangay</a>
    </div>
<?php endif; ?>

<?php if ($emergencyAnnouncements): ?>
    <div class="alert-banner alert-banner-emergency">
        <div style="flex: 1;">
            <strong>Active Emergency Power Alert<?= count($emergencyAnnouncements) > 1 ? 's' : '' ?> in <?= e($subscription['barangay_name']) ?></strong>
            <?php foreach ($emergencyAnnouncements as $em): ?>
                <div style="margin-top: 0.45rem; font-size: 0.88rem;">
                    <?= render_badge('Emergency') ?>
                    <a href="<?= e(base_url('resident/announcement-details.php?id=' . $em['id'])) ?>" style="color: #7F1D1D; font-weight: 700; margin-left: 0.35rem;">
                        <?= e($em['title']) ?>
                    </a>
                    <span style="font-size: 0.8rem; opacity: 0.85;"> · <?= e(format_datetime($em['start_datetime'])) ?></span>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
<?php endif; ?>

<section class="stats-grid">
    <div class="stat-card">
        <div>
            <div class="stat-label">Subscribed Barangay</div>
            <div class="stat-value" style="font-size: 1.15rem; margin-top: 0.35rem;">
                <?= $subscription ? e($subscription['barangay_name']) : 'Not Subscribed' ?>
            </div>
            <div class="stat-sub"><a href="<?= e(base_url('resident/subscriptions.php')) ?>"><?= $subscription ? 'Change barangay' : 'Subscribe now' ?></a></div>
        </div>
        <div class="stat-icon stat-icon-navy"><?= icon('map-pin', 22) ?></div>
    </div>

    <div class="stat-card">
        <div>
            <div class="stat-label">Active Power Interruptions</div>
            <div class="stat-value"><?= count($activePowerInterruptions) ?></div>
            <div class="stat-sub"><a href="<?= e(base_url('resident/announcements.php')) ?>">View advisories</a></div>
        </div>
        <div class="stat-icon stat-icon-amber"><?= icon('bolt', 22) ?></div>
    </div>

    <div class="stat-card">
        <div>
            <div class="stat-label">Unread Notifications</div>
            <div class="stat-value"><?= $unreadTotal ?></div>
            <div class="stat-sub"><a href="<?= e(base_url('resident/notifications.php')) ?>">Open inbox</a></div>
        </div>
        <div class="stat-icon stat-icon-blue"><?= icon('bell', 22) ?></div>
    </div>

    <div class="stat-card">
        <div>
            <div class="stat-label">My Power Outage Reports</div>
            <div class="stat-value"><?= $myReportCount ?></div>
            <div class="stat-sub"><a href="<?= e(base_url('resident/my-reports.php')) ?>">Track reports</a></div>
        </div>
        <div class="stat-icon stat-icon-red"><?= icon('alert', 22) ?></div>
    </div>
</section>

<div class="grid-main-aside">
    <div style="display: flex; flex-direction: column; gap: 1.25rem;">
        <section class="card">
            <div class="card-header">
                <h3 class="card-title">Active Power Interruptions</h3>
                <a href="<?= e(base_url('resident/announcements.php')) ?>" class="btn btn-secondary btn-sm">View All</a>
            </div>
            <div class="card-body">
                <?php if ($activePowerInterruptions): ?>
                    <div class="announcement-list">
                        <?php foreach ($activePowerInterruptions as $a): ?>
                            <article class="announcement-card <?= $a['announcement_type'] === 'Emergency' ? 'is-emergency' : '' ?>">
                                <div class="announcement-top">
                                    <div class="badge-row">
                                        <?= render_badge($a['announcement_type']) ?>
                                        <?= render_badge($a['status']) ?>
                                    </div>
                                    <a href="<?= e(base_url('resident/announcement-details.php?id=' . $a['id'])) ?>" class="btn btn-secondary btn-sm">Details</a>
                                </div>
                                <div class="announcement-title">
                                    <a href="<?= e(base_url('resident/announcement-details.php?id=' . $a['id'])) ?>"><?= e($a['title']) ?></a>
                                </div>
                                <div class="announcement-meta">
                                    <span class="meta-item"><?= icon('clock', 14) ?> <?= e(format_datetime($a['start_datetime'])) ?> &ndash; <?= e(format_datetime($a['end_datetime'])) ?></span>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="empty-state" style="padding: 1.5rem 1rem;">
                        <h3>No active power interruptions</h3>
                        <p><?= $subscription ? 'There are currently no upcoming or ongoing power interruptions in ' . e($subscription['barangay_name']) . '.' : 'Subscribe to your barangay to view tailored power interruption advisories.' ?></p>
                    </div>
                <?php endif; ?>
            </div>
        </section>

        <section class="card">
            <div class="card-header">
                <h3 class="card-title">Recent Power Announcements<?= $subscription ? ' — ' . e($subscription['barangay_name']) : '' ?></h3>
            </div>
            <div class="card-body">
                <?php if ($recentAnnouncements): ?>
                    <div class="announcement-list">
                        <?php foreach ($recentAnnouncements as $a): ?>
                            <article class="announcement-card <?= $a['announcement_type'] === 'Emergency' ? 'is-emergency' : '' ?>">
                                <div class="announcement-top">
                                    <div class="badge-row">
                                        <?= render_badge($a['announcement_type']) ?>
                                        <?= render_badge($a['status']) ?>
                                    </div>
                                    <span class="text-muted" style="font-size: 0.78rem;"><?= e($a['barangay_name']) ?></span>
                                </div>
                                <div class="announcement-title">
                                    <a href="<?= e(base_url('resident/announcement-details.php?id=' . $a['id'])) ?>"><?= e($a['title']) ?></a>
                                </div>
                                <p class="announcement-desc"><?= e(mb_strimwidth($a['description'], 0, 150, '...')) ?></p>
                                <div class="announcement-meta">
                                    <span class="meta-item"><?= icon('clock', 14) ?> <?= e(format_datetime($a['start_datetime'])) ?></span>
                                    <a href="<?= e(base_url('resident/announcement-details.php?id=' . $a['id'])) ?>" style="margin-left: auto; font-weight: 600;">Read details &rarr;</a>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="empty-state">
                        <h3>No power announcements yet</h3>
                        <p>Published power advisories for your barangay will appear here.</p>
                    </div>
                <?php endif; ?>
            </div>
        </section>
    </div>

    <section class="card" style="align-self: start;">
        <div class="card-header">
            <h3 class="card-title">Recent Notifications</h3>
            <a href="<?= e(base_url('resident/notifications.php')) ?>" class="link-btn">View all</a>
        </div>
        <div>
            <?php if ($recentNotifications): ?>
                <?php foreach ($recentNotifications as $n): ?>
                    <a href="<?= e(base_url('resident/announcement-details.php?id=' . $n['announcement_id'])) ?>"
                        class="notif-item <?= (int) $n['is_read'] === 0 ? 'is-unread' : '' ?>">
                        <div class="notif-item-msg"><?= e($n['message']) ?></div>
                        <div class="notif-item-meta">
                            <span><?= (int) $n['is_read'] === 0 ? 'Unread' : 'Read' ?></span>
                            <span><?= e(time_ago($n['created_at'])) ?></span>
                        </div>
                    </a>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="empty-state">
                    <div class="empty-state-icon"><?= icon('bell', 20) ?></div>
                    <h3>No notifications yet</h3>
                    <p>When an administrator publishes a power interruption notice for your subscribed barangay, you'll see it here.</p>
                </div>
            <?php endif; ?>
        </div>
    </section>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>