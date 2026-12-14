<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

$user = require_role('resident');
$pageTitle = 'Dashboard';
$activeNav = 'dashboard';

$conn = Database::getInstance()->getConnection();
$subscription = get_user_subscription((int) $user['id']);
$barangayId = $subscription ? (int) $subscription['barangay_id'] : null;

$activeAnnouncements = [];
if ($barangayId !== null) {
    $stmt = $conn->prepare(
        "SELECT a.*, b.barangay_name
         FROM announcements a
         INNER JOIN barangays b ON b.id = a.barangay_id
         WHERE a.barangay_id = :bid AND a.status IN ('Ongoing', 'Upcoming')
         ORDER BY
            CASE WHEN a.status = 'Ongoing' AND a.announcement_type = 'Emergency' THEN 0
                 WHEN a.status = 'Ongoing' THEN 1
                 WHEN a.announcement_type = 'Emergency' THEN 2
                 ELSE 3 END,
            a.start_datetime ASC
         LIMIT 10"
    );
    $stmt->execute([':bid' => $barangayId]);
    $activeAnnouncements = $stmt->fetchAll();
} else {
    $activeAnnouncements = $conn->query(
        "SELECT a.*, b.barangay_name
         FROM announcements a
         INNER JOIN barangays b ON b.id = a.barangay_id
         WHERE a.status IN ('Ongoing', 'Upcoming')
         ORDER BY
            CASE WHEN a.status = 'Ongoing' AND a.announcement_type = 'Emergency' THEN 0
                 WHEN a.status = 'Ongoing' THEN 1
                 ELSE 2 END,
            a.start_datetime ASC
         LIMIT 10"
    )->fetchAll();
}

// Primary hero advisory (prefer Ongoing, else next Upcoming)
$heroAdvisory = $activeAnnouncements[0] ?? null;
$heroMode = 'clear';
$heroTargetTs = null;
$heroStatusText = 'Power is operating normally';
$heroSubText = $subscription
    ? 'No ongoing or upcoming interruptions in ' . $subscription['barangay_name']
    : 'No active interruptions reported right now';

if ($heroAdvisory) {
    $isOngoing = ($heroAdvisory['status'] === 'Ongoing');
    $isEm = ($heroAdvisory['announcement_type'] === 'Emergency');
    if ($isOngoing) {
        $heroMode = $isEm ? 'emergency' : 'scheduled';
        $heroTargetTs = strtotime($heroAdvisory['end_datetime']);
        $heroStatusText = $subscription
            ? 'Power is out in your barangay'
            : 'Ongoing power interruption in ' . $heroAdvisory['barangay_name'];
        $endTimeLabel = date('Y-m-d', $heroTargetTs) === date('Y-m-d')
            ? date('g:i A', $heroTargetTs)
            : date('M j, g:i A', $heroTargetTs);
        $heroSubText = $heroTargetTs > time()
            ? 'until power is expected back, at ' . $endTimeLabel
            : 'Expected restoration (' . $endTimeLabel . ') has passed — restoration in progress';
    } else {
        $heroMode = $isEm ? 'emergency' : 'scheduled';
        $heroTargetTs = strtotime($heroAdvisory['start_datetime']);
        $heroStatusText = $isEm ? 'Upcoming emergency advisory' : 'Upcoming scheduled interruption';
        $heroSubText = $heroTargetTs > time()
            ? 'until interruption begins, on ' . date('M j \a\t g:i A', $heroTargetTs)
            : 'Scheduled start (' . date('M j \a\t g:i A', $heroTargetTs) . ') reached';
    }
}

$nowTs = time();
$diffSec = $heroTargetTs ? max(0, $heroTargetTs - $nowTs) : 0;
$initHours = intdiv($diffSec, 3600);
$initMins = intdiv($diffSec % 3600, 60);

// Group announcements into Today and Tomorrow (including multi-day & ongoing-from-yesterday spans)
$todayYmd = date('Y-m-d');
$tomorrowYmd = date('Y-m-d', strtotime('+1 day'));
$todayBars = [];
$tomorrowBars = [];
$nextScheduled = null;

foreach ($activeAnnouncements as $a) {
    $startYmd = date('Y-m-d', strtotime($a['start_datetime']));
    $endYmd = date('Y-m-d', strtotime($a['end_datetime']));
    if (($startYmd <= $todayYmd && $endYmd >= $todayYmd) || $a['status'] === 'Ongoing') {
        $todayBars[] = $a;
    }
    if ($startYmd <= $tomorrowYmd && $endYmd >= $tomorrowYmd) {
        $tomorrowBars[] = $a;
    }
    if ($nextScheduled === null && $a['announcement_type'] === 'Scheduled') {
        $nextScheduled = $a;
    }
}

// Compute left% and width% on a 6:00 AM (360m) to 8:00 PM (1200m) scale (span = 840m) without overflowing 100%
function timeline_bar_bounds(string $startDt, string $endDt, string $rowYmd): array
{
    $minStart = 6 * 60;  // 6:00 AM
    $maxEnd = 20 * 60;   // 8:00 PM
    $span = $maxEnd - $minStart;

    $sTs = strtotime($startDt);
    $eTs = strtotime($endDt);
    $sYmd = date('Y-m-d', $sTs);
    $eYmd = date('Y-m-d', $eTs);

    $sMin = $sYmd < $rowYmd ? $minStart : (((int) date('G', $sTs)) * 60 + (int) date('i', $sTs));
    $eMin = $eYmd > $rowYmd ? $maxEnd : (((int) date('G', $eTs)) * 60 + (int) date('i', $eTs));
    if ($eMin <= $sMin) {
        $eMin = min($maxEnd, $sMin + 120);
    }

    $clampedS = max($minStart, min($maxEnd - 60, $sMin));
    $clampedE = max($clampedS + 60, min($maxEnd, $eMin));

    $widthPct = max(14.0, (($clampedE - $clampedS) / $span) * 100);
    $leftPct = min((($clampedS - $minStart) / $span) * 100, 100.0 - $widthPct);

    return [round(max(0.0, $leftPct), 2), round(min(100.0, $widthPct), 2)];
}

function format_bar_range(string $startDt, string $endDt): string
{
    $sTs = strtotime($startDt);
    $eTs = strtotime($endDt);
    if (date('Y-m-d', $sTs) === date('Y-m-d', $eTs)) {
        return date('g:i A', $sTs) . ' – ' . date('g:i A', $eTs);
    }
    return date('M j, g:i A', $sTs) . ' – ' . date('M j, g:i A', $eTs);
}

$nowMin = ((int) date('G')) * 60 + (int) date('i');
$showNowLine = ($nowMin >= 360 && $nowMin <= 1200);
$nowLeftPct = $showNowLine ? round((($nowMin - 360) / 840) * 100, 2) : null;
$nowLabel = 'Now ' . date('g:i');

// Latest outage report for this resident
$repStmt = $conn->prepare(
    'SELECT r.*, b.barangay_name
     FROM outage_reports r
     INNER JOIN barangays b ON b.id = r.barangay_id
     WHERE r.user_id = :uid
     ORDER BY r.created_at DESC
     LIMIT 1'
);
$repStmt->execute([':uid' => $user['id']]);
$latestReport = $repStmt->fetch() ?: null;

$unplugSub = $nextScheduled
    ? 'Before ' . date('g:i A', strtotime($nextScheduled['start_datetime'])) . (date('Y-m-d', strtotime($nextScheduled['start_datetime'])) === $tomorrowYmd ? ' tomorrow' : ' on ' . date('M j', strtotime($nextScheduled['start_datetime'])))
    : 'Before the next scheduled maintenance';

require __DIR__ . '/../includes/header.php';
?>

<div class="res-dash-stack">
    <!-- Hero Live Outage Countdown Banner -->
    <section class="outage-hero <?= $heroMode === 'scheduled' ? 'is-scheduled' : ($heroMode === 'clear' ? 'is-clear' : '') ?>"
             data-countdown-target="<?= $heroTargetTs ? (int) $heroTargetTs : '' ?>"
             data-countdown-ongoing="<?= ($heroAdvisory && $heroAdvisory['status'] === 'Ongoing') ? '1' : '0' ?>">
        <div>
            <div class="hero-status-pill">
                <span class="status-dot" aria-hidden="true"></span>
                <span><?= e($heroStatusText) ?></span>
            </div>

            <?php if ($heroAdvisory && $heroTargetTs): ?>
                <div class="hero-countdown" id="heroCountdown" aria-live="polite">
                    <?php if ($diffSec > 0): ?>
                        <span><span id="cdHours"><?= $initHours ?></span><span class="hero-countdown-unit">h</span></span>
                        <span><span id="cdMins"><?= str_pad((string) $initMins, 2, '0', STR_PAD_LEFT) ?></span><span class="hero-countdown-unit">m</span></span>
                    <?php else: ?>
                        <?= $heroAdvisory['status'] === 'Ongoing' ? 'In progress' : 'Starting now' ?>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <div class="hero-countdown">All Clear</div>
            <?php endif; ?>

            <div class="hero-countdown-sub"><?= e($heroSubText) ?></div>
        </div>

        <div>
            <?php if ($heroAdvisory): ?>
                <h2 class="hero-detail-title"><?= e($heroAdvisory['title']) ?></h2>
                <p class="hero-detail-desc"><?= e(mb_strimwidth($heroAdvisory['description'], 0, 155, '...')) ?></p>
                <div class="hero-btn-row">
                    <a href="<?= e(base_url('resident/announcement-details.php?id=' . $heroAdvisory['id'])) ?>" class="btn-rect-accent">
                        View details
                    </a>
                    <a href="<?= e(base_url('resident/report-outage.php')) ?>" class="btn-rect-ghost">
                        Report another outage
                    </a>
                </div>
            <?php else: ?>
                <h2 class="hero-detail-title">No Active Power Advisories</h2>
                <p class="hero-detail-desc">
                    <?= $subscription
                        ? 'Electricity supply in ' . e($subscription['barangay_name']) . ' has no active advisories. Experiencing an unexpected blackout?'
                        : 'Subscribe to your barangay to get live outage countdowns and alerts straight on your dashboard.' ?>
                </p>
                <div class="hero-btn-row">
                    <a href="<?= e(base_url($subscription ? 'resident/report-outage.php' : 'resident/subscriptions.php')) ?>" class="btn-rect-accent">
                        <?= $subscription ? 'Report an outage' : 'Choose Barangay' ?>
                    </a>
                    <a href="<?= e(base_url('resident/announcements.php')) ?>" class="btn-rect-ghost">
                        View all announcements
                    </a>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <!-- Power Timeline Card (Today + Tomorrow) -->
    <section class="timeline-card" aria-label="Power timeline">
        <div class="timeline-head">
            <h2>Power timeline</h2>
            <div class="timeline-legend">
                <span><i class="tl-swatch" style="background: #E01A4F;"></i> Emergency</span>
                <span><i class="tl-swatch" style="background: #4C8DF1;"></i> Scheduled</span>
                <a href="<?= e(base_url('resident/announcements.php')) ?>">All announcements</a>
            </div>
        </div>

        <div class="tl-grid">
            <!-- Today Row -->
            <div class="tl-row">
                <div class="tl-day-label">
                    <strong>Today</strong>
                    <small><?= e(date('D, M j')) ?></small>
                </div>
                <div class="tl-track">
                    <?php if ($todayBars): ?>
                        <?php foreach ($todayBars as $bar): ?>
                            <?php
                            [$leftPct, $widthPct] = timeline_bar_bounds($bar['start_datetime'], $bar['end_datetime'], $todayYmd);
                            $barCls = $bar['announcement_type'] === 'Emergency' ? 'tl-bar-em' : 'tl-bar-sch';
                            $timeRange = format_bar_range($bar['start_datetime'], $bar['end_datetime']);
                            ?>
                            <a href="<?= e(base_url('resident/announcement-details.php?id=' . $bar['id'])) ?>"
                               class="tl-bar <?= $barCls ?>"
                               style="left: <?= $leftPct ?>%; width: <?= $widthPct ?>%;"
                               title="<?= e($bar['title'] . ' (' . $timeRange . ')') ?>">
                                <strong><?= e($bar['title']) ?></strong>
                                <small><?= e($timeRange) ?></small>
                            </a>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div class="tl-empty-track">No power interruptions scheduled today</div>
                    <?php endif; ?>

                    <?php if ($showNowLine): ?>
                        <div class="tl-now-line" style="left: <?= $nowLeftPct ?>%;">
                            <span class="tl-now-tag"><?= e($nowLabel) ?></span>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Tomorrow Row -->
            <div class="tl-row">
                <div class="tl-day-label">
                    <strong>Tomorrow</strong>
                    <small><?= e(date('D, M j', strtotime('+1 day'))) ?></small>
                </div>
                <div class="tl-track">
                    <?php if ($tomorrowBars): ?>
                        <?php foreach ($tomorrowBars as $bar): ?>
                            <?php
                            [$leftPct, $widthPct] = timeline_bar_bounds($bar['start_datetime'], $bar['end_datetime'], $tomorrowYmd);
                            $barCls = $bar['announcement_type'] === 'Emergency' ? 'tl-bar-em' : 'tl-bar-sch';
                            $timeRange = format_bar_range($bar['start_datetime'], $bar['end_datetime']);
                            ?>
                            <a href="<?= e(base_url('resident/announcement-details.php?id=' . $bar['id'])) ?>"
                               class="tl-bar <?= $barCls ?>"
                               style="left: <?= $leftPct ?>%; width: <?= $widthPct ?>%;"
                               title="<?= e($bar['title'] . ' (' . $timeRange . ')') ?>">
                                <strong><?= e($bar['title']) ?></strong>
                                <small><?= e($timeRange) ?></small>
                            </a>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div class="tl-empty-track">No power interruptions scheduled tomorrow</div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="tl-axis" aria-hidden="true">
            <div></div>
            <div class="tl-axis-labels">
                <span>6 AM</span><span>8 AM</span><span>10 AM</span><span>12 PM</span>
                <span>2 PM</span><span>4 PM</span><span>6 PM</span><span>8 PM</span>
            </div>
        </div>
    </section>

    <!-- Bottom 2-Column Row: Preparedness Checklist + Latest Report -->
    <div class="dash-bottom-grid">
        <section class="bottom-card" aria-label="Outage preparedness checklist">
            <div class="bottom-card-head">
                <h2>Get ready for tomorrow</h2>
                <span class="text-secondary" style="font-size: 13px; font-weight: 500;" id="prepCounter">0 of 3 done</span>
            </div>

            <div class="prep-progress-track">
                <div class="prep-progress-fill" id="prepProgressFill"></div>
            </div>

            <div class="prep-list" id="prepList">
                <label class="prep-item">
                    <input type="checkbox" data-prep-key="charge">
                    <span class="chip-i chip-b"><?= icon('bolt', 18) ?></span>
                    <div>
                        <div class="prep-title">Charge phones and power banks</div>
                        <div class="prep-sub">Tonight</div>
                    </div>
                </label>

                <label class="prep-item">
                    <input type="checkbox" data-prep-key="unplug">
                    <span class="chip-i chip-b"><?= icon('alert', 18) ?></span>
                    <div>
                        <div class="prep-title">Unplug sensitive appliances</div>
                        <div class="prep-sub"><?= e($unplugSub) ?></div>
                    </div>
                </label>

                <label class="prep-item">
                    <input type="checkbox" data-prep-key="tasks">
                    <span class="chip-i chip-b"><?= icon('clock', 18) ?></span>
                    <div>
                        <div class="prep-title">Finish tasks that need electricity</div>
                        <div class="prep-sub">Tomorrow morning</div>
                    </div>
                </label>
            </div>
        </section>

        <section class="bottom-card" aria-label="Latest outage report status">
            <div class="bottom-card-head">
                <h2>Your latest report</h2>
                <?php if ($latestReport): ?>
                    <?php
                    $rStatus = $latestReport['status'];
                    $rBadge = $rStatus === 'Verified' ? 'badge-scheduled'
                        : ($rStatus === 'Resolved' ? 'badge-success'
                        : ($rStatus === 'Rejected' ? 'badge-emergency' : 'badge-warning'));
                    ?>
                    <span class="badge <?= $rBadge ?>"><?= e($rStatus) ?></span>
                <?php else: ?>
                    <span class="badge badge-muted">None yet</span>
                <?php endif; ?>
            </div>

            <?php if ($latestReport): ?>
                <?php
                $st = $latestReport['status'];
                $step2Done = in_array($st, ['Verified', 'Resolved', 'Rejected'], true);
                $step3Done = in_array($st, ['Verified', 'Resolved'], true);
                $step3Rejected = ($st === 'Rejected');
                ?>
                <div class="report-loc-row">
                    <span class="chip-i chip-b"><?= icon('map-pin', 18) ?></span>
                    <div>
                        <h3><?= e($latestReport['location']) ?></h3>
                        <small>Report #<?= (int) $latestReport['id'] ?> · <?= e($latestReport['barangay_name']) ?></small>
                    </div>
                </div>

                <div class="report-stepper">
                    <div class="step-col is-done">
                        <div class="step-bar"></div>
                        <strong>Submitted</strong>
                        <small><?= e(date('M j, g:i A', strtotime($latestReport['created_at']))) ?></small>
                    </div>
                    <div class="step-col <?= $step2Done ? 'is-done' : '' ?>">
                        <div class="step-bar"></div>
                        <strong>Reviewed</strong>
                        <small><?= $step2Done ? 'By an administrator' : 'Awaiting review' ?></small>
                    </div>
                    <div class="step-col <?= $step3Rejected ? 'is-rejected' : ($step3Done ? 'is-done' : '') ?>">
                        <div class="step-bar"></div>
                        <strong><?= e($step3Rejected ? 'Rejected' : ($st === 'Resolved' ? 'Resolved' : 'Verified')) ?></strong>
                        <small><?= $step2Done ? 'Current status' : 'Pending' ?></small>
                    </div>
                </div>

                <div class="report-meta-box">
                    <div>
                        <small>Observed</small>
                        <strong><?= e(date('M j, g:i A', strtotime($latestReport['observed_datetime']))) ?></strong>
                    </div>
                    <div>
                        <small>Submitted by</small>
                        <strong><?= e($user['full_name']) ?></strong>
                    </div>
                </div>

                <a href="<?= e(base_url('resident/my-reports.php')) ?>" class="btn-dark-rect">
                    View all my reports
                </a>
            <?php else: ?>
                <div class="empty-state" style="padding: 1.5rem 0.5rem;">
                    <h3>No outage reports yet</h3>
                    <p>When you report an unexpected blackout, you can track its verification progress right here.</p>
                </div>
                <a href="<?= e(base_url('resident/report-outage.php')) ?>" class="btn-dark-rect">
                    Report a power outage
                </a>
            <?php endif; ?>
        </section>
    </div>
</div>

<?php
$prepScopeKey = 'abiso_prep_checklist_u' . (int) $user['id'] . '_' . $todayYmd;
$prepScopeJson = json_encode($prepScopeKey);
$extraScript = <<<HTML
<script>
(function () {
    // 1. Live ticking hero countdown
    const hero = document.querySelector('.outage-hero[data-countdown-target]');
    const targetSec = Number(hero?.dataset.countdownTarget || 0);
    const isOngoingHero = hero?.dataset.countdownOngoing === '1';
    const countdownEl = document.getElementById('heroCountdown');
    const hoursEl = document.getElementById('cdHours');
    const minsEl = document.getElementById('cdMins');

    function updateCountdown() {
        if (!targetSec || !countdownEl) return;
        const nowSec = Math.floor(Date.now() / 1000);
        const diff = targetSec - nowSec;
        if (diff <= 0) {
            countdownEl.textContent = isOngoingHero ? 'In progress' : 'Starting now';
            return;
        }
        if (!hoursEl || !minsEl) return;
        const hrs = Math.floor(diff / 3600);
        const mins = Math.floor((diff % 3600) / 60);
        hoursEl.textContent = String(hrs);
        minsEl.textContent = String(mins).padStart(2, '0');
    }
    if (targetSec > 0) {
        updateCountdown();
        setInterval(updateCountdown, 15000);
    }

    // 2. Interactive preparedness checklist scoped per user & day
    const STORAGE_KEY = {$prepScopeJson};
    const checks = Array.from(document.querySelectorAll('#prepList input[type="checkbox"]'));
    const counterEl = document.getElementById('prepCounter');
    const fillEl = document.getElementById('prepProgressFill');

    let saved = {};
    try {
        saved = JSON.parse(localStorage.getItem(STORAGE_KEY) || '{}') || {};
    } catch (_) {
        saved = {};
    }

    function syncChecklist() {
        let done = 0;
        checks.forEach((cb) => {
            const row = cb.closest('.prep-item');
            if (cb.checked) {
                done += 1;
                row?.classList.add('is-checked');
            } else {
                row?.classList.remove('is-checked');
            }
            saved[cb.dataset.prepKey] = cb.checked;
        });
        if (counterEl) counterEl.textContent = `\${done} of \${checks.length} done`;
        if (fillEl) fillEl.style.width = `\${checks.length ? (done / checks.length) * 100 : 0}%`;
        try {
            localStorage.setItem(STORAGE_KEY, JSON.stringify(saved));
        } catch (_) {}
    }

    checks.forEach((cb) => {
        if (saved[cb.dataset.prepKey]) cb.checked = true;
        cb.addEventListener('change', syncChecklist);
    });
    syncChecklist();
})();
</script>
HTML;

require __DIR__ . '/../includes/footer.php';
?>
