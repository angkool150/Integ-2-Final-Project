<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

$user = require_role('admin');
$pageTitle = 'Dashboard';
$activeNav = 'dashboard';

$conn = Database::getInstance()->getConnection();

$totalResidents = (int) $conn->query("SELECT COUNT(*) FROM users WHERE role = 'resident'")->fetchColumn();
$totalBarangays = (int) $conn->query('SELECT COUNT(*) FROM barangays')->fetchColumn();
$activePowerInterruptions = (int) $conn->query("SELECT COUNT(*) FROM announcements WHERE status IN ('Upcoming', 'Ongoing')")->fetchColumn();
$pendingOutageReports = (int) $conn->query("SELECT COUNT(*) FROM outage_reports WHERE status = 'Pending'")->fetchColumn();
$totalAnnouncements = (int) $conn->query('SELECT COUNT(*) FROM announcements')->fetchColumn();
$totalReports = (int) $conn->query('SELECT COUNT(*) FROM outage_reports')->fetchColumn();

$activeAnnouncements = $conn->query(
    "SELECT a.id, a.title, a.description, a.announcement_type, a.start_datetime, a.end_datetime, a.status,
            b.barangay_name,
            (SELECT COUNT(*) FROM notifications n WHERE n.announcement_id = a.id) AS notified_count
     FROM announcements a
     INNER JOIN barangays b ON b.id = a.barangay_id
     WHERE a.status IN ('Upcoming', 'Ongoing')
     ORDER BY CASE WHEN a.announcement_type = 'Emergency' THEN 0 ELSE 1 END, a.start_datetime ASC
     LIMIT 6"
)->fetchAll();

$monthStartTs = strtotime(date('Y-m-01 00:00:00'));
$monthEndTs = strtotime(date('Y-m-t 23:59:59'));
$monthStart = date('Y-m-01 00:00:00');
$monthEnd = date('Y-m-t 23:59:59');
$calStmt = $conn->prepare(
    "SELECT a.title, a.start_datetime, a.end_datetime, a.status, b.barangay_name
     FROM announcements a
     INNER JOIN barangays b ON b.id = a.barangay_id
     WHERE a.start_datetime <= :me AND a.end_datetime >= :ms"
);
$calStmt->execute([':ms' => $monthStart, ':me' => $monthEnd]);
$calDayMap = [];
$calDayTitles = [];
foreach ($calStmt->fetchAll() as $ev) {
    $evStart = max($monthStartTs, strtotime((string) $ev['start_datetime']) ?: $monthStartTs);
    $evEnd = min($monthEndTs, strtotime((string) $ev['end_datetime']) ?: $evStart);
    if ($evEnd < $evStart) {
        $evEnd = $evStart;
    }
    $firstDay = (int) date('j', $evStart);
    $lastDay = (int) date('j', $evEnd);
    $st = (string) $ev['status'];
    $label = $ev['barangay_name'] . ': ' . $ev['title'] . ' (' . $st . ')';

    for ($day = $firstDay; $day <= $lastDay; $day++) {
        if ($st === 'Upcoming' || $st === 'Ongoing') {
            $calDayMap[$day] = 'cal-sch';
        } elseif (!isset($calDayMap[$day])) {
            $calDayMap[$day] = 'cal-done';
        }
        $calDayTitles[$day][] = $label;
    }
}

$todayDay = (int) date('j');
$daysInMonth = (int) date('t');
$firstDow = (int) date('w', strtotime(date('Y-m-01')));
$prevMonthDays = (int) date('t', strtotime('first day of previous month'));

require __DIR__ . '/../includes/header.php';
?>

<div class="dash-layout">
    <div class="dash-main">
        <div class="bento-head">
            <h2>System Overview</h2>
            <a href="<?= e(base_url('admin/announcements.php')) ?>">View All</a>
        </div>

        <section class="bento-four" aria-label="Key metrics">
            <a href="<?= e(base_url('admin/announcements.php')) ?>" class="bento-stat">
                <span class="chip-i chip-r"><?= icon('bolt', 20) ?></span>
                <div>
                    <h3>Active</h3>
                    <small><?= $activePowerInterruptions ?> advisories</small>
                </div>
                <dl>
                    <div><dt>Total</dt><dd><?= $totalAnnouncements ?></dd></div>
                    <div><dt>Scope</dt><dd>Live</dd></div>
                </dl>
            </a>

            <a href="<?= e(base_url('admin/reports.php')) ?>" class="bento-stat">
                <span class="chip-i chip-b"><?= icon('alert', 20) ?></span>
                <div>
                    <h3>Reports</h3>
                    <small><?= $pendingOutageReports ?> pending</small>
                </div>
                <dl>
                    <div><dt>Total</dt><dd><?= $totalReports ?></dd></div>
                    <div><dt>Queue</dt><dd><?= $pendingOutageReports > 0 ? 'Review' : 'Clear' ?></dd></div>
                </dl>
            </a>

            <a href="<?= e(base_url('admin/barangays.php')) ?>" class="bento-stat">
                <span class="chip-i chip-g"><?= icon('map-pin', 20) ?></span>
                <div>
                    <h3>Barangays</h3>
                    <small><?= $totalBarangays ?> areas</small>
                </div>
                <dl>
                    <div><dt>City</dt><dd>Mati</dd></div>
                    <div><dt>Active</dt><dd><?= $totalBarangays ?></dd></div>
                </dl>
            </a>

            <a href="<?= e(base_url('admin/residents.php')) ?>" class="bento-stat">
                <span class="chip-i chip-m"><?= icon('users', 20) ?></span>
                <div>
                    <h3>Residents</h3>
                    <small><?= $totalResidents ?> users</small>
                </div>
                <dl>
                    <div><dt>Role</dt><dd>Portal</dd></div>
                    <div><dt>Count</dt><dd><?= $totalResidents ?></dd></div>
                </dl>
            </a>
        </section>

        <div class="bento-head">
            <h2>Active Power Interruptions</h2>
            <a href="<?= e(base_url('admin/announcements.php')) ?>">Manage announcements</a>
        </div>

        <section class="advisory-stack" aria-label="Active announcements">
            <?php if ($activeAnnouncements): ?>
                <?php foreach ($activeAnnouncements as $a): ?>
                    <?php
                    $isEm = ($a['announcement_type'] === 'Emergency');
                    $chipClass = $isEm ? 'chip-r' : 'chip-b';
                    $badgeClass = badge_class((string) $a['status']);
                    ?>
                    <article class="advisory-row">
                        <span class="chip-i <?= $chipClass ?>">
                            <?= icon($isEm ? 'alert' : 'clock', 20) ?>
                        </span>
                        <div class="advisory-grow">
                            <h4>
                                <a href="<?= e(base_url('admin/edit-announcement.php?id=' . $a['id'])) ?>">
                                    <?= e($a['title']) ?>
                                </a>
                            </h4>
                            <small>
                                <?= e($a['barangay_name']) ?> · <?= (int) $a['notified_count'] ?> resident<?= (int) $a['notified_count'] === 1 ? '' : 's' ?> notified
                            </small>
                        </div>
                        <div class="advisory-time">
                            <small><?= $a['status'] === 'Ongoing' ? 'Expected end' : 'Starts' ?></small>
                            <strong><?= e(date('M j, g:i A', strtotime($a['status'] === 'Ongoing' ? $a['end_datetime'] : $a['start_datetime']))) ?></strong>
                        </div>
                        <span class="badge <?= $badgeClass ?>"><?= e($a['status']) ?></span>
                    </article>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="card empty-state" style="padding: 2rem 1rem;">
                    <h3>No active power interruptions</h3>
                    <p>There are no upcoming or ongoing power interruption advisories right now.</p>
                    <a href="<?= e(base_url('admin/create-announcement.php')) ?>" class="btn btn-accent btn-sm">Create Power Announcement</a>
                </div>
            <?php endif; ?>
        </section>
    </div>

    <aside class="dash-aside" aria-label="Admin quick actions and calendar">
        <section class="dark-hero-card">
            <h2>Power Alert?</h2>
            <p>Publish a scheduled or emergency advisory and notify subscribed residents automatically.</p>
            <a href="<?= e(base_url('admin/create-announcement.php')) ?>" class="btn btn-accent">Create Announcement</a>
        </section>

        <section class="cal-card">
            <h2><?= e(date('F Y')) ?></h2>
            <div class="mini-cal" aria-label="Monthly outage calendar">
                <small>S</small><small>M</small><small>T</small><small>W</small><small>T</small><small>F</small><small>S</small>
                <?php for ($i = $firstDow - 1; $i >= 0; $i--): ?>
                    <span class="cal-mute"><?= $prevMonthDays - $i ?></span>
                <?php endfor; ?>
                <?php for ($d = 1; $d <= $daysInMonth; $d++): ?>
                    <?php
                    $classes = [];
                    if ($d === $todayDay) {
                        $classes[] = 'cal-today';
                        if (isset($calDayMap[$d]) && $calDayMap[$d] === 'cal-sch') {
                            $classes[] = 'cal-has-event';
                        }
                    } elseif (isset($calDayMap[$d])) {
                        $classes[] = $calDayMap[$d];
                    }
                    $cls = implode(' ', $classes);
                    $dayTip = isset($calDayTitles[$d]) ? implode(' | ', $calDayTitles[$d]) : '';
                    ?>
                    <span<?= $cls !== '' ? ' class="' . $cls . '"' : '' ?><?= $dayTip !== '' ? ' title="' . e($dayTip) . '"' : '' ?>><?= $d ?></span>
                <?php endfor; ?>
                <?php
                $totalCells = $firstDow + $daysInMonth;
                $trailing = (7 - ($totalCells % 7)) % 7;
                for ($n = 1; $n <= $trailing; $n++):
                ?>
                    <span class="cal-mute"><?= $n ?></span>
                <?php endfor; ?>
            </div>
            <div class="cal-legend">
                <span><i class="cal-dot" style="background: #E01A4F;"></i> Today</span>
                <span><i class="cal-dot" style="background: #DCE9FD;"></i> Scheduled</span>
                <span><i class="cal-dot" style="background: #E8E8EA;"></i> Past</span>
            </div>
        </section>
    </aside>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
