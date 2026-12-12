<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

$user = require_role('resident');
$id = (int) ($_GET['id'] ?? 0);

$conn = Database::getInstance()->getConnection();
$stmt = $conn->prepare(
    'SELECT a.*, b.barangay_name, u.full_name AS admin_name
     FROM announcements a
     INNER JOIN barangays b ON b.id = a.barangay_id
     INNER JOIN users u ON u.id = a.admin_id
     WHERE a.id = :id LIMIT 1'
);
$stmt->execute([':id' => $id]);
$announcement = $stmt->fetch();

if (!$announcement) {
    header('Location: ' . base_url('resident/announcements.php'));
    exit;
}

// Mark any unread notification for this resident & announcement as read when opened directly.
$markRead = $conn->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = :uid AND announcement_id = :aid AND is_read = 0');
$markRead->execute([':uid' => $user['id'], ':aid' => $id]);

$pageTitle = 'Power Announcement Details';
$activeNav = 'announcements';

require __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <div>
        <h2><?= e($announcement['title']) ?></h2>
        <p class="page-subtitle">Official power interruption advisory for <?= e($announcement['barangay_name']) ?></p>
    </div>
    <div class="page-actions">
        <a href="<?= e(base_url('resident/announcements.php')) ?>" class="btn btn-secondary">Back to Power Announcements</a>
    </div>
</div>

<div class="grid-main-aside">
    <section class="card">
        <div class="card-header">
            <div class="badge-row">
                <?= render_badge($announcement['announcement_type']) ?>
                <?= render_badge($announcement['status']) ?>
            </div>
            <span class="text-muted" style="font-size: 0.82rem;">Advisory #<?= (int) $announcement['id'] ?></span>
        </div>
        <div class="card-body">
            <h3 style="font-size: 1rem; margin-bottom: 0.65rem;">Reason &amp; Advisory Details</h3>
            <p style="white-space: pre-line; color: var(--text-secondary); line-height: 1.7;">
                <?= e($announcement['description']) ?>
            </p>
        </div>
    </section>

    <aside class="card" style="align-self: start;">
        <div class="card-header">
            <h3 class="card-title">Interruption Schedule</h3>
        </div>
        <div class="card-body" style="display: flex; flex-direction: column; gap: 0.9rem;">
            <div>
                <div class="stat-label">Affected Barangay</div>
                <div style="font-weight: 700; color: var(--navy-800); margin-top: 2px;"><?= e($announcement['barangay_name']) ?></div>
            </div>
            <div>
                <div class="stat-label">Category</div>
                <div style="margin-top: 4px;"><?= render_badge($announcement['announcement_type']) ?></div>
            </div>
            <div>
                <div class="stat-label">Start Date &amp; Time</div>
                <div style="font-weight: 600; margin-top: 2px;"><?= e(format_datetime($announcement['start_datetime'], 'l, F j, Y · g:i A')) ?></div>
            </div>
            <div>
                <div class="stat-label">Estimated Restoration</div>
                <div style="font-weight: 600; margin-top: 2px;"><?= e(format_datetime($announcement['end_datetime'], 'l, F j, Y · g:i A')) ?></div>
            </div>
            <div>
                <div class="stat-label">Current Status</div>
                <div style="margin-top: 4px;"><?= render_badge($announcement['status']) ?></div>
            </div>
            <div style="border-top: 1px solid var(--border); padding-top: 0.85rem; font-size: 0.82rem; color: var(--text-muted);">
                Published by <?= e($announcement['admin_name']) ?><br>
                <?= e(format_datetime($announcement['created_at'])) ?>
            </div>
        </div>
    </aside>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
