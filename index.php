<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

$pageTitle = 'Stay Informed. Be Prepared.';
$layout = 'public';
$user = current_user();

$stats = ['barangays' => 0, 'residents' => 0, 'active' => 0];
$liveAnnouncements = [];
$barangays = [];
$activeByBarangay = [];
$dbAvailable = false;

try {
    $conn = Database::getInstance()->getConnection();
    $dbAvailable = true;
    $stats['barangays'] = (int) $conn->query('SELECT COUNT(*) FROM barangays')->fetchColumn();
    $stats['residents'] = (int) $conn->query("SELECT COUNT(*) FROM users WHERE role = 'resident'")->fetchColumn();
    $stats['active'] = (int) $conn->query("SELECT COUNT(*) FROM announcements WHERE status IN ('Upcoming','Ongoing')")->fetchColumn();
    $barangays = get_all_barangays();

    $liveAnnouncements = $conn->query(
        "SELECT a.id, a.barangay_id, a.title, a.description, a.announcement_type,
                a.start_datetime, a.end_datetime, a.status, b.barangay_name
         FROM announcements a
         INNER JOIN barangays b ON b.id = a.barangay_id
         ORDER BY CASE WHEN a.announcement_type = 'Emergency' AND a.status IN ('Ongoing','Upcoming') THEN 0 ELSE 1 END,
                  a.created_at DESC
         LIMIT 6"
    )->fetchAll();

    $activeRows = $conn->query(
        "SELECT a.id, a.barangay_id, a.title, a.announcement_type, a.status,
                a.start_datetime, a.end_datetime, b.barangay_name
         FROM announcements a
         INNER JOIN barangays b ON b.id = a.barangay_id
         WHERE a.status IN ('Ongoing', 'Upcoming')
         ORDER BY CASE WHEN a.status = 'Ongoing' AND a.announcement_type = 'Emergency' THEN 0
                       WHEN a.status = 'Ongoing' THEN 1 ELSE 2 END,
                  a.start_datetime ASC"
    )->fetchAll();

    $todayYmd = date('Y-m-d');
    $tomorrowYmd = date('Y-m-d', strtotime('+1 day'));

    foreach ($activeRows as $row) {
        $bid = (int) $row['barangay_id'];
        if (!isset($activeByBarangay[$bid])) {
            $sTs = strtotime($row['start_datetime']);
            $eTs = strtotime($row['end_datetime']);
            $sYmd = date('Y-m-d', $sTs);
            if ($row['status'] === 'Ongoing') {
                $headline = $row['announcement_type'] === 'Emergency' ? 'Emergency outage ongoing' : 'Maintenance ongoing';
            } elseif ($sYmd === $todayYmd) {
                $headline = 'Interruption today';
            } elseif ($sYmd === $tomorrowYmd) {
                $headline = 'Interruption tomorrow';
            } else {
                $headline = 'Upcoming on ' . date('M j', $sTs);
            }
            $endLabel = ($sYmd === date('Y-m-d', $eTs))
                ? date('g:i A', $eTs)
                : date('M j, g:i A', $eTs);
            $activeByBarangay[$bid] = [
                'headline' => $headline,
                'detail' => date('M j, g:i A', $sTs) . ' – ' . $endLabel . ' · ' . $row['title'],
                'is_emergency' => ($row['announcement_type'] === 'Emergency'),
            ];
        }
    }
} catch (Throwable $e) {
    error_log('Landing page DB error: ' . $e->getMessage());
}

$defaultCheckBid = 0;
foreach ($barangays as $b) {
    if (isset($activeByBarangay[(int) $b['id']])) {
        $defaultCheckBid = (int) $b['id'];
        break;
    }
}
if ($defaultCheckBid === 0 && !empty($barangays)) {
    $defaultCheckBid = (int) $barangays[0]['id'];
}

$checkerJson = json_encode($activeByBarangay, JSON_FORCE_OBJECT | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

require __DIR__ . '/includes/header.php';
?>

<header class="land-header" id="home">
    <div class="land-wrap land-nav">
        <a href="<?= e(base_url('index.php')) ?>" class="auth-brand">
            <img src="<?= e(base_url('assets/images/logo-mark.png')) ?>" alt="" class="brand-logo" aria-hidden="true">
            <span>Abiso</span>
        </a>

        <nav class="pub-links" id="pubLinks" aria-label="Main navigation">
            <a href="#about">About</a>
            <a href="#features">Features</a>
            <a href="#how-it-works">How It Works</a>
            <a href="#announcements">Announcements</a>
        </nav>

        <div class="pub-actions">
            <?php if ($user): ?>
                <a href="<?= e(dashboard_url_for_role($user['role'])) ?>" class="btn btn-accent btn-sm">
                    Go to Dashboard
                </a>
            <?php else: ?>
                <a href="<?= e(base_url('login.php')) ?>" class="btn btn-white btn-sm" style="box-shadow: var(--shadow-sm);">Login</a>
                <a href="<?= e(base_url('register.php')) ?>" class="btn btn-accent btn-sm">Get Started</a>
            <?php endif; ?>
            <button type="button" class="icon-btn pub-mobile-toggle" id="pubMobileToggle" aria-label="Toggle menu">
                <?= icon('menu', 20) ?>
            </button>
        </div>
    </div>
</header>

<div class="land-wrap">
    <!-- Dark Rounded Hero + Live Barangay Checker -->
    <section class="land-hero">
        <div>
            <span class="land-eyebrow">Stay informed. Be prepared.</span>
            <h1>Never miss a power interruption <span class="accent-word">again.</span></h1>
            <p class="land-hero-desc">
                Abiso tells residents about scheduled maintenance and emergency outages in their exact barangay,
                and makes reporting unexpected blackouts simple and verified.
            </p>
            <div class="hero-btn-row">
                <a href="<?= e($user ? dashboard_url_for_role($user['role']) : base_url('register.php')) ?>" class="btn btn-accent">
                    Get Started
                </a>
                <a href="#announcements" class="btn-rect-ghost" style="border-radius: 999px;">
                    View Power Announcements
                </a>
            </div>
        </div>

        <div class="land-checker" aria-label="Check your barangay status">
            <h3>Check your barangay</h3>
            <select id="heroBarangayCheck" class="form-control" aria-label="Select barangay to check" <?= (!$dbAvailable || empty($barangays)) ? 'disabled' : '' ?>>
                <?php if ($dbAvailable && $barangays): ?>
                    <?php foreach ($barangays as $b): ?>
                        <?php $shortB = preg_replace('/^Barangay\s+/i', '', $b['barangay_name']); ?>
                        <option value="<?= (int) $b['id'] ?>" <?= (int) $b['id'] === $defaultCheckBid ? 'selected' : '' ?>>
                            <?= e($shortB) ?>
                        </option>
                    <?php endforeach; ?>
                <?php else: ?>
                    <option value="">Unavailable</option>
                <?php endif; ?>
            </select>
            <div id="heroCheckerResult" class="land-checker-result">
                <strong>Checking status...</strong>
                <small>Select a barangay above</small>
            </div>
        </div>
    </section>

    <!-- 3 Floating Metric Cards -->
    <section class="land-metrics" aria-label="Coverage statistics">
        <div class="land-metric-card">
            <strong><?= $stats['barangays'] ?></strong>
            <small>Covered barangays</small>
        </div>
        <div class="land-metric-card">
            <strong><?= $stats['active'] ?></strong>
            <small>Active advisories</small>
        </div>
        <div class="land-metric-card">
            <strong><?= $stats['residents'] ?>+</strong>
            <small>Registered residents</small>
        </div>
    </section>

    <!-- Problem vs Solution -->
    <section class="land-section" id="about">
        <div class="land-section-head">
            <h2>Social media feeds aren't reliable for power advisories</h2>
            <p>Important outage notices get buried. Abiso organizes every advisory by barangay.</p>
        </div>

        <div class="land-compare">
            <div class="land-compare-light">
                <h3>Relying only on Facebook posts</h3>
                <ul class="land-compare-list">
                    <li><span style="color: #E01A4F; font-weight: 700;">&times;</span><span>Algorithms hide maintenance notices until the power is already out</span></li>
                    <li><span style="color: #E01A4F; font-weight: 700;">&times;</span><span>Updates are scattered across pages and group chats</span></li>
                    <li><span style="color: #E01A4F; font-weight: 700;">&times;</span><span>Residents can't tell a confirmed blackout from a rumor</span></li>
                    <li><span style="color: #E01A4F; font-weight: 700;">&times;</span><span>No structured way to report streets and times</span></li>
                </ul>
            </div>

            <div class="land-compare-dark">
                <h3>With Abiso</h3>
                <ul class="land-compare-list">
                    <li><span style="color: #4C8DF1; font-weight: 700;">&#10003;</span><span>One bulletin for scheduled and emergency advisories</span></li>
                    <li><span style="color: #4C8DF1; font-weight: 700;">&#10003;</span><span>Subscribe once and get alerts for your barangay</span></li>
                    <li><span style="color: #4C8DF1; font-weight: 700;">&#10003;</span><span>Reports are verified before advisories go out</span></li>
                    <li><span style="color: #4C8DF1; font-weight: 700;">&#10003;</span><span>Filter by barangay or type on any device</span></li>
                </ul>
            </div>
        </div>
    </section>

    <!-- Asymmetric Bento Features -->
    <section class="land-section" id="features">
        <div class="land-section-head">
            <h2>Built for clear community power communication</h2>
        </div>

        <div class="land-bento-stack">
            <div class="land-bento-r1">
                <div class="land-bento-card land-bento-blue">
                    <span class="land-bento-icon"><?= icon('clock', 20) ?></span>
                    <h3>Scheduled Power Alerts</h3>
                    <p>Maintenance dates, time windows, and affected feeder areas ahead of time, so households can charge devices and unplug appliances.</p>
                </div>
                <div class="land-bento-card land-bento-crimson">
                    <span class="land-bento-icon"><?= icon('alert', 20) ?></span>
                    <h3>Emergency Advisories</h3>
                    <p>Urgent line failures and transformer trips, with status updates from Ongoing to Resolved.</p>
                </div>
            </div>

            <div class="land-bento-r2">
                <div class="land-bento-card land-bento-white">
                    <span class="land-bento-icon"><?= icon('bell', 20) ?></span>
                    <h3>Barangay Notifications</h3>
                    <p>Only residents of the affected barangay are notified, so there's less alert fatigue.</p>
                </div>
                <div class="land-bento-card land-bento-dark">
                    <span class="land-bento-icon"><?= icon('file-text', 20) ?></span>
                    <h3>Community Outage Reporting</h3>
                    <p>Report blackouts with street and time. Administrators verify before publishing.</p>
                </div>
            </div>
        </div>
    </section>

    <!-- 3-Step Horizontal Rule -->
    <section class="land-section" id="how-it-works">
        <div class="land-section-head">
            <h2>Stay prepared in three steps</h2>
        </div>

        <div class="land-steps">
            <div class="land-step">
                <div class="land-step-num">1</div>
                <h3>Subscribe to your barangay</h3>
                <p>Create a free resident account. You can switch barangays anytime.</p>
            </div>
            <div class="land-step">
                <div class="land-step-num">2</div>
                <h3>Receive notifications</h3>
                <p>Get an in-app alert when an advisory is published for your area.</p>
            </div>
            <div class="land-step">
                <div class="land-step-num">3</div>
                <h3>Report outages</h3>
                <p>Submit unannounced blackouts so administrators can verify them.</p>
            </div>
        </div>
    </section>

    <!-- Latest Advisories -->
    <section class="land-section" id="announcements">
        <div class="land-section-head">
            <h2>Latest advisories</h2>
        </div>

        <div class="filter-bar" style="justify-content: center;">
            <select id="pubFilterBarangay" class="form-control" aria-label="Filter by barangay">
                <option value="">All Barangays</option>
                <?php foreach ($barangays as $b): ?>
                    <option value="<?= (int) $b['id'] ?>"><?= e($b['barangay_name']) ?></option>
                <?php endforeach; ?>
            </select>
            <select id="pubFilterType" class="form-control" aria-label="Filter by category">
                <option value="">Scheduled &amp; Emergency</option>
                <option value="Scheduled">Scheduled</option>
                <option value="Emergency">Emergency</option>
            </select>
        </div>

        <div id="pubAnnouncementList" class="advisory-stack">
            <?php if ($liveAnnouncements): ?>
                <?php foreach ($liveAnnouncements as $a): ?>
                    <?php
                    $isEm = ($a['announcement_type'] === 'Emergency');
                    $isResolved = in_array($a['status'], ['Resolved', 'Cancelled'], true);
                    $chipCls = $isResolved ? 'chip-g' : ($isEm ? 'chip-r' : 'chip-b');
                    $pillCls = $isEm ? 'badge-emergency' : 'badge-scheduled';
                    ?>
                    <article class="advisory-row">
                        <span class="chip-i <?= $chipCls ?>">
                            <?= icon($isResolved ? 'bolt' : ($isEm ? 'alert' : 'clock'), 20) ?>
                        </span>
                        <div class="advisory-grow">
                            <div class="badge-row" style="margin-bottom: 4px;">
                                <span class="badge <?= $pillCls ?>" style="padding: 2px 10px; font-size: 11.5px;">
                                    <?= e($a['announcement_type']) ?> · <?= e($a['status']) ?>
                                </span>
                            </div>
                            <h4><?= e($a['title']) ?></h4>
                            <small><?= e(mb_strimwidth($a['description'], 0, 120, '...')) ?></small>
                        </div>
                        <div class="advisory-time">
                            <strong><?= e(date('M j, g:i A', strtotime($a['start_datetime']))) ?></strong>
                            <small><?= e($a['barangay_name']) ?></small>
                        </div>
                    </article>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="card empty-state">
                    <h3>No active power announcements</h3>
                    <p>Power supply is currently operating normally across all barangays.</p>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <!-- Full-Width Crimson CTA -->
    <section class="land-cta-crimson">
        <h2>Ready to stay ahead of power interruptions?</h2>
        <p>Register in under a minute and pick your barangay.</p>
        <a href="<?= e($user ? dashboard_url_for_role($user['role']) : base_url('register.php')) ?>" class="btn btn-white btn-lg" style="border-radius: 12px;">
            <?= $user ? 'Go to Dashboard' : 'Create Resident Account' ?>
        </a>
    </section>
</div>

<footer class="pub-footer">
    <div class="land-wrap">
        <div class="footer-grid">
            <div>
                <div class="brand-link mb-2" style="justify-content: flex-start;">
                    <img src="<?= e(base_url('assets/images/logo-mark.png')) ?>" alt="" class="brand-logo brand-logo-sm" aria-hidden="true">
                    <span class="brand-name" style="color: #FFFFFF; font-size: 20px;">Abiso</span>
                </div>
                <p>Community Power Interruption Alert System.</p>
            </div>
            <div>
                <h4>Contact</h4>
                <ul class="footer-links">
                    <li>support@abiso.local</li>
                    <li>(02) 8555-0194</li>
                </ul>
            </div>
            <div>
                <h4>Access</h4>
                <ul class="footer-links">
                    <li><a href="<?= e(base_url('login.php')) ?>">Resident / Admin Login</a></li>
                    <li><a href="<?= e(base_url('register.php')) ?>">Resident Registration</a></li>
                </ul>
            </div>
        </div>
        <div class="footer-bottom">
            <span>&copy; <?= date('Y') ?> Abiso — Built with PHP, MySQL, HTML5, CSS3 &amp; Vanilla JavaScript.</span>
        </div>
    </div>
</footer>

<?php
$extraScript = <<<HTML
<script>
(function () {
    // 1. Hero interactive "Check your barangay" widget
    const activeMap = {$checkerJson};
    const checkerSel = document.getElementById('heroBarangayCheck');
    const checkerRes = document.getElementById('heroCheckerResult');

    function updateChecker() {
        if (!checkerSel || !checkerRes) return;
        const bid = Number(checkerSel.value || 0);
        checkerRes.classList.remove('is-em', 'is-clear');
        if (bid <= 0) {
            checkerRes.innerHTML = '<strong>Status unavailable</strong><small>Live advisory status could not be loaded right now.</small>';
            return;
        }
        const info = activeMap[bid];
        if (!info) {
            checkerRes.classList.add('is-clear');
            checkerRes.innerHTML = '<strong>All clear</strong><small>No ongoing or upcoming interruptions listed.</small>';
            return;
        }
        if (info.is_emergency) checkerRes.classList.add('is-em');
        checkerRes.innerHTML = `<strong>\${Abiso.escapeHtml(info.headline)}</strong><small>\${Abiso.escapeHtml(info.detail)}</small>`;
    }
    checkerSel?.addEventListener('change', updateChecker);
    updateChecker();

    // 2. Public advisories filter
    const brgy = document.getElementById('pubFilterBarangay');
    const type = document.getElementById('pubFilterType');
    const list = document.getElementById('pubAnnouncementList');

    function formatShortStart(isoString) {
        if (!isoString) return '—';
        const d = new Date(String(isoString).replace(' ', 'T'));
        if (Number.isNaN(d.getTime())) return isoString;
        return d.toLocaleString('en-US', { month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' });
    }

    function truncateDesc(str) {
        const s = String(str || '');
        return s.length > 120 ? s.slice(0, 117) + '...' : s;
    }

    async function loadPublicAnnouncements() {
        const params = new URLSearchParams({ limit: '6' });
        if (brgy.value) params.set('barangay_id', brgy.value);
        if (type.value) params.set('announcement_type', type.value);

        list.innerHTML = '<div class="card empty-state"><span class="spinner"></span> Loading power announcements...</div>';
        try {
            const res = await Abiso.api('api/announcements/index.php?' + params.toString());
            if (!res.data.length) {
                list.innerHTML = '<div class="card empty-state"><h3>No matching power announcements</h3><p>Try adjusting your barangay or category filters.</p></div>';
                return;
            }
            list.innerHTML = res.data.map((a) => {
                const isEm = a.announcement_type === 'Emergency';
                const isRes = a.status === 'Resolved' || a.status === 'Cancelled';
                const chipCls = isRes ? 'chip-g' : (isEm ? 'chip-r' : 'chip-b');
                const pillCls = isEm ? 'badge-emergency' : 'badge-scheduled';
                const iconSvg = isRes
                    ? '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M13 2 4 14h7l-1 8 9-12h-7z"/></svg>'
                    : (isEm
                        ? '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 3 2 21h20zM12 10v5M12 18h.01"/></svg>'
                        : '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>');
                return `
                    <article class="advisory-row">
                        <span class="chip-i \${chipCls}">\${iconSvg}</span>
                        <div class="advisory-grow">
                            <div class="badge-row" style="margin-bottom: 4px;">
                                <span class="badge \${pillCls}" style="padding: 2px 10px; font-size: 11.5px;">
                                    \${Abiso.escapeHtml(a.announcement_type)} · \${Abiso.escapeHtml(a.status)}
                                </span>
                            </div>
                            <h4>\${Abiso.escapeHtml(a.title)}</h4>
                            <small>\${Abiso.escapeHtml(truncateDesc(a.description))}</small>
                        </div>
                        <div class="advisory-time">
                            <strong>\${Abiso.escapeHtml(formatShortStart(a.start_datetime))}</strong>
                            <small>\${Abiso.escapeHtml(a.barangay_name)}</small>
                        </div>
                    </article>
                `;
            }).join('');
        } catch (err) {
            list.innerHTML = `<div class="card empty-state"><p class="text-danger">\${Abiso.escapeHtml(err.message)}</p></div>`;
        }
    }

    [brgy, type].forEach((el) => el?.addEventListener('change', loadPublicAnnouncements));
})();
</script>
HTML;

require __DIR__ . '/includes/footer.php';
