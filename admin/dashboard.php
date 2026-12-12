<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

$user = require_role('admin');
$pageTitle = 'Admin Dashboard';
$activeNav = 'dashboard';

$conn = Database::getInstance()->getConnection();

$totalResidents = (int) $conn->query("SELECT COUNT(*) FROM users WHERE role = 'resident'")->fetchColumn();
$totalBarangays = (int) $conn->query('SELECT COUNT(*) FROM barangays')->fetchColumn();
$activePowerInterruptions = (int) $conn->query("SELECT COUNT(*) FROM announcements WHERE status IN ('Upcoming', 'Ongoing')")->fetchColumn();
$pendingOutageReports = (int) $conn->query("SELECT COUNT(*) FROM outage_reports WHERE status = 'Pending'")->fetchColumn();
$totalAnnouncements = (int) $conn->query('SELECT COUNT(*) FROM announcements')->fetchColumn();
$totalReports = (int) $conn->query('SELECT COUNT(*) FROM outage_reports')->fetchColumn();

$activeAnnouncements = $conn->query(
    "SELECT a.id, a.title, a.announcement_type, a.start_datetime, a.end_datetime, a.status,
            b.barangay_name,
            (SELECT COUNT(*) FROM notifications n WHERE n.announcement_id = a.id) AS notified_count
     FROM announcements a
     INNER JOIN barangays b ON b.id = a.barangay_id
     WHERE a.status IN ('Upcoming', 'Ongoing')
     ORDER BY CASE WHEN a.announcement_type = 'Emergency' THEN 0 ELSE 1 END, a.start_datetime ASC
     LIMIT 6"
)->fetchAll();

$recentActivities = $conn->query(
    "(SELECT 'announcement' AS kind, a.id AS ref_id, a.title AS summary, b.barangay_name AS area,
             a.announcement_type AS tag, a.created_at
      FROM announcements a
      INNER JOIN barangays b ON b.id = a.barangay_id
      ORDER BY a.created_at DESC LIMIT 5)
     UNION ALL
     (SELECT 'report' AS kind, r.id AS ref_id,
             CONCAT(u.full_name, ' reported power outage at ', r.location) AS summary,
             b.barangay_name AS area, r.status AS tag, r.created_at
      FROM outage_reports r
      INNER JOIN users u ON u.id = r.user_id
      INNER JOIN barangays b ON b.id = r.barangay_id
      ORDER BY r.created_at DESC LIMIT 5)
     ORDER BY created_at DESC
     LIMIT 8"
)->fetchAll();

require __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <div>
        <h2>Power Interruption Overview</h2>
        <p class="page-subtitle">Real-time power interruption advisories, barangay coverage, and incoming resident outage reports.</p>
    </div>
    <div class="page-actions">
        <a href="<?= e(base_url('admin/reports.php')) ?>" class="btn btn-secondary">
            <?= icon('alert', 16) ?> Review Reports (<?= $pendingOutageReports ?> pending)
        </a>
        <a href="<?= e(base_url('admin/create-announcement.php')) ?>" class="btn btn-primary">
            <?= icon('plus', 16) ?> Publish Power Announcement
        </a>
    </div>
</div>

<section class="stats-grid" aria-label="Key metrics">
    <div class="stat-card">
        <div>
            <div class="stat-label">Total Registered Residents</div>
            <div class="stat-value"><?= $totalResidents ?></div>
            <div class="stat-sub"><a href="<?= e(base_url('admin/residents.php')) ?>">Manage residents</a></div>
        </div>
        <div class="stat-icon stat-icon-navy"><?= icon('users', 22) ?></div>
    </div>

    <div class="stat-card">
        <div>
            <div class="stat-label">Total Barangays</div>
            <div class="stat-value"><?= $totalBarangays ?></div>
            <div class="stat-sub"><a href="<?= e(base_url('admin/barangays.php')) ?>">Manage barangays</a></div>
        </div>
        <div class="stat-icon stat-icon-blue"><?= icon('map-pin', 22) ?></div>
    </div>

    <div class="stat-card">
        <div>
            <div class="stat-label">Active Power Interruptions</div>
            <div class="stat-value"><?= $activePowerInterruptions ?></div>
            <div class="stat-sub"><?= $totalAnnouncements ?> total announcement<?= $totalAnnouncements === 1 ? '' : 's' ?></div>
        </div>
        <div class="stat-icon stat-icon-amber"><?= icon('bolt', 22) ?></div>
    </div>

    <div class="stat-card">
        <div>
            <div class="stat-label">Pending Power Outage Reports</div>
            <div class="stat-value"><?= $pendingOutageReports ?></div>
            <div class="stat-sub"><?= $totalReports ?> total report<?= $totalReports === 1 ? '' : 's' ?> submitted</div>
        </div>
        <div class="stat-icon stat-icon-red"><?= icon('alert', 22) ?></div>
    </div>
</section>

<div class="grid-main-aside">
    <section class="card">
        <div class="card-header">
            <h3 class="card-title">Active Power Interruption Announcements</h3>
            <a href="<?= e(base_url('admin/announcements.php')) ?>" class="btn btn-secondary btn-sm">View All</a>
        </div>
        <div class="card-body">
            <?php if ($activeAnnouncements): ?>
                <div class="announcement-list">
                    <?php foreach ($activeAnnouncements as $a): ?>
                        <div class="announcement-card <?= $a['announcement_type'] === 'Emergency' ? 'is-emergency' : '' ?>">
                            <div class="announcement-top">
                                <div class="badge-row">
                                    <?= render_badge($a['announcement_type']) ?>
                                    <?= render_badge($a['status']) ?>
                                </div>
                                <a href="<?= e(base_url('admin/edit-announcement.php?id=' . $a['id'])) ?>" class="btn btn-secondary btn-sm">Edit</a>
                            </div>
                            <div class="announcement-title"><?= e($a['title']) ?></div>
                            <div class="announcement-meta">
                                <span class="meta-item"><?= icon('map-pin', 14) ?> <?= e($a['barangay_name']) ?></span>
                                <span class="meta-item"><?= icon('clock', 14) ?> <?= e(format_datetime($a['start_datetime'])) ?></span>
                                <span class="meta-item"><?= icon('bell', 14) ?> <?= (int) $a['notified_count'] ?> notified</span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="empty-state">
                    <div class="empty-state-icon"><?= icon('bolt', 22) ?></div>
                    <h3>No active power interruptions</h3>
                    <p>There are no upcoming or ongoing power interruption advisories right now.</p>
                    <a href="<?= e(base_url('admin/create-announcement.php')) ?>" class="btn btn-primary btn-sm">Create Power Announcement</a>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <section class="card">
        <div class="card-header">
            <h3 class="card-title">Recent Activities</h3>
        </div>
        <div class="card-body">
            <?php if ($recentActivities): ?>
                <div class="timeline">
                    <?php foreach ($recentActivities as $act): ?>
                        <div class="timeline-item">
                            <div class="badge-row" style="margin-bottom: 0.25rem;">
                                <span class="badge <?= $act['kind'] === 'announcement' ? 'badge-scheduled' : 'badge-warning' ?>">
                                    <?= $act['kind'] === 'announcement' ? 'Power Advisory' : 'Power Report' ?>
                                </span>
                                <?= render_badge($act['tag']) ?>
                            </div>
                            <div style="font-size: 0.87rem; font-weight: 500; color: var(--text-primary);">
                                <?= e($act['summary']) ?>
                            </div>
                            <div class="text-muted" style="font-size: 0.76rem; margin-top: 0.15rem;">
                                <?= e($act['area']) ?> · <?= e(time_ago($act['created_at'])) ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="empty-state">
                    <p>No recorded activities yet.</p>
                </div>
            <?php endif; ?>
        </div>
    </section>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
