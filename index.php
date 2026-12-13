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

try {
    $conn = Database::getInstance()->getConnection();
    $stats['barangays'] = (int) $conn->query('SELECT COUNT(*) FROM barangays')->fetchColumn();
    $stats['residents'] = (int) $conn->query("SELECT COUNT(*) FROM users WHERE role = 'resident'")->fetchColumn();
    $stats['active'] = (int) $conn->query("SELECT COUNT(*) FROM announcements WHERE status IN ('Upcoming','Ongoing')")->fetchColumn();
    $barangays = get_all_barangays();

    $liveAnnouncements = $conn->query(
        "SELECT a.id, a.title, a.description, a.announcement_type,
                a.start_datetime, a.end_datetime, a.status, b.barangay_name
         FROM announcements a
         INNER JOIN barangays b ON b.id = a.barangay_id
         ORDER BY CASE WHEN a.announcement_type = 'Emergency' AND a.status IN ('Ongoing','Upcoming') THEN 0 ELSE 1 END,
                  a.created_at DESC
         LIMIT 6"
    )->fetchAll();
} catch (Throwable $e) {
    error_log('Landing page DB error: ' . $e->getMessage());
}

require __DIR__ . '/includes/header.php';
?>

<header class="pub-header" id="home">
    <div class="container pub-nav">
        <a href="<?= e(base_url('index.php')) ?>" class="auth-brand">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#e01a4f" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"></path>
                <path d="M10.3 21a2 2 0 0 0 3.4 0"></path>
            </svg>
            <span>Abiso</span>
        </a>

        <nav class="pub-links" id="pubLinks" aria-label="Main navigation">
            <a href="#home">Home</a>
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
                <a href="<?= e(base_url('login.php')) ?>" class="btn btn-secondary btn-sm">Login</a>
                <a href="<?= e(base_url('register.php')) ?>" class="btn btn-accent btn-sm">Get Started</a>
            <?php endif; ?>
            <button type="button" class="icon-btn pub-mobile-toggle" id="pubMobileToggle" aria-label="Toggle menu">
                <?= icon('menu', 20) ?>
            </button>
        </div>
    </div>
</header>

<section class="hero">
    <div class="container hero-grid">
        <div>
            <div class="hero-eyebrow">
                <?= icon('bolt', 14) ?>
                <span>Stay Informed. Be Prepared.</span>
            </div>
            <h1>Never Miss a Power Interruption Announcement Again.</h1>
            <p class="hero-desc">
                Abiso is a centralized Power Interruption Alert System that keeps residents informed about
                scheduled maintenance and emergency power outages in their exact barangay—and makes
                reporting unexpected blackouts simple and verified.
            </p>
            <div class="hero-cta">
                <a href="<?= e($user ? dashboard_url_for_role($user['role']) : base_url('register.php')) ?>" class="btn btn-accent btn-lg">
                    Get Started <?= icon('arrow-right', 16) ?>
                </a>
                <a href="#announcements" class="btn btn-hero-outline btn-lg">
                    View Power Announcements
                </a>
            </div>
            <div class="hero-metrics">
                <div>
                    <div class="hero-metric-val"><?= $stats['barangays'] ?></div>
                    <div class="hero-metric-lbl">Covered Barangays</div>
                </div>
                <div>
                    <div class="hero-metric-val"><?= $stats['active'] ?></div>
                    <div class="hero-metric-lbl">Active Power Advisories</div>
                </div>
                <div>
                    <div class="hero-metric-val"><?= $stats['residents'] ?>+</div>
                    <div class="hero-metric-lbl">Registered Residents</div>
                </div>
            </div>
        </div>

        <div class="hero-mockup" aria-label="Abiso power notification dashboard preview">
            <div class="mockup-bar">
                <div>
                    <strong style="font-size: 0.95rem; color: var(--navy-800);">Live Power Advisory Feed</strong>
                    <div class="text-muted" style="font-size: 0.76rem;">Centralized Barangay Power Interruption Notices</div>
                </div>
                <span class="badge badge-scheduled">Verified Alerts</span>
            </div>
            <div class="mockup-feed">
                <?php if ($liveAnnouncements): ?>
                    <?php foreach (array_slice($liveAnnouncements, 0, 3) as $item): ?>
                        <div class="mockup-alert <?= $item['announcement_type'] === 'Emergency' ? 'is-emergency' : '' ?>">
                            <div class="badge-row">
                                <?= render_badge($item['announcement_type']) ?>
                                <?= render_badge($item['status']) ?>
                            </div>
                            <div class="mockup-alert-title"><?= e($item['title']) ?></div>
                            <div class="mockup-alert-meta">
                                <?= e($item['barangay_name']) ?> · <?= e(format_datetime($item['start_datetime'])) ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="empty-state" style="padding: 1.5rem 0.5rem;">
                        <p>No power advisories published yet. Sign in as administrator to issue the first alert.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</section>

<section class="section section-alt" id="about">
    <div class="container">
        <div class="section-head">
            <div class="section-eyebrow">Problem &amp; Solution</div>
            <h2>Why Social Media Feeds Aren't Reliable for Power Advisories</h2>
            <p>Important electricity maintenance and outage notices get buried in cluttered feeds. Abiso organizes every power advisory by barangay so households can prepare ahead.</p>
        </div>

        <div class="compare-grid">
            <div class="compare-card">
                <span class="badge badge-muted mb-2">The Problem</span>
                <h3>Relying Only on Facebook Posts</h3>
                <ul class="compare-list">
                    <li><span class="text-danger">&times;</span><span>Algorithmic feeds hide scheduled power maintenance notices until electricity is already out.</span></li>
                    <li><span class="text-danger">&times;</span><span>Updates are scattered across cooperative pages, barangay pages, and group chats with no single source of truth.</span></li>
                    <li><span class="text-danger">&times;</span><span>Residents struggle to confirm whether a sudden blackout is already being repaired or unverified rumor.</span></li>
                    <li><span class="text-danger">&times;</span><span>No structured way for residents to log exact affected streets and observation times for administrators.</span></li>
                </ul>
            </div>

            <div class="compare-card is-solution">
                <span class="badge badge-scheduled mb-2">The Abiso Solution</span>
                <h3>Centralized, Barangay-Targeted Power Alerts</h3>
                <ul class="compare-list">
                    <li><span class="text-success">&#10003;</span><span>One dedicated bulletin for all scheduled and emergency power advisories with clear schedules and live status.</span></li>
                    <li><span class="text-success">&#10003;</span><span>Subscribe once to your barangay and receive targeted in-app notifications automatically when power advisories are posted.</span></li>
                    <li><span class="text-success">&#10003;</span><span>Submit unexpected power outage reports directly to administrators for verification before emergency advisories go out.</span></li>
                    <li><span class="text-success">&#10003;</span><span>Filter by Barangay or Category (Scheduled / Emergency)—accessible on desktop, tablet, and mobile.</span></li>
                </ul>
            </div>
        </div>
    </div>
</section>

<section class="section" id="features">
    <div class="container">
        <div class="section-head">
            <div class="section-eyebrow">Core Capabilities</div>
            <h2>Built for Clear Community Power Communication</h2>
            <p>Simple, purposeful tools for both local administrators and barangay residents.</p>
        </div>

        <div class="feature-grid">
            <div class="feature-card">
                <div class="stat-icon stat-icon-blue"><?= icon('clock', 20) ?></div>
                <h3>Scheduled Power Alerts</h3>
                <p>Publish maintenance dates, time windows, and affected feeder areas ahead of time so households can charge devices and unplug appliances.</p>
            </div>
            <div class="feature-card">
                <div class="stat-icon stat-icon-red"><?= icon('alert', 20) ?></div>
                <h3>Emergency Advisories</h3>
                <p>Highlight urgent power line failures or transformer trips clearly with live status updates from Ongoing to Resolved.</p>
            </div>
            <div class="feature-card">
                <div class="stat-icon stat-icon-amber"><?= icon('bell', 20) ?></div>
                <h3>Barangay-Based Notifications</h3>
                <p>Only residents subscribed to the affected barangay are notified—eliminating alert fatigue while ensuring no neighbor is missed.</p>
            </div>
            <div class="feature-card">
                <div class="stat-icon stat-icon-navy"><?= icon('shield', 20) ?></div>
                <h3>Community Outage Reporting</h3>
                <p>Residents report unexpected blackouts with street-level details and time observed. Administrators verify reports before publishing advisories.</p>
            </div>
        </div>
    </div>
</section>

<section class="section section-alt" id="how-it-works">
    <div class="container">
        <div class="section-head">
            <div class="section-eyebrow">How It Works</div>
            <h2>Stay Prepared in Three Simple Steps</h2>
        </div>

        <div class="steps-grid">
            <div class="step-card">
                <div class="step-num">1</div>
                <h3>Subscribe to Your Barangay</h3>
                <p>Create a free resident account and select your barangay. You can switch your subscribed barangay anytime from your portal.</p>
            </div>
            <div class="step-card">
                <div class="step-num">2</div>
                <h3>Receive Power Notifications</h3>
                <p>Whenever an administrator publishes a scheduled or emergency power advisory for your barangay, an in-app alert is delivered straight to your dashboard.</p>
            </div>
            <div class="step-card">
                <div class="step-num">3</div>
                <h3>Report Unexpected Power Outages</h3>
                <p>Experiencing an unannounced blackout? Submit a power outage report so administrators can verify and alert affected neighbors.</p>
            </div>
        </div>
    </div>
</section>

<section class="section" id="announcements">
    <div class="container">
        <div class="section-head">
            <div class="section-eyebrow">Public Bulletin</div>
            <h2>Latest Power Interruption Advisories</h2>
            <p>Browse current and upcoming electricity interruptions across participating barangays.</p>
        </div>

        <div class="filter-bar">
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

        <div id="pubAnnouncementList" class="announcement-list">
            <?php if ($liveAnnouncements): ?>
                <?php foreach ($liveAnnouncements as $a): ?>
                    <article class="announcement-card <?= $a['announcement_type'] === 'Emergency' ? 'is-emergency' : '' ?>">
                        <div class="announcement-top">
                            <div class="badge-row">
                                <?= render_badge($a['announcement_type']) ?>
                                <?= render_badge($a['status']) ?>
                            </div>
                            <span class="meta-item text-muted" style="font-size: 0.82rem;">
                                <?= icon('map-pin', 14) ?> <?= e($a['barangay_name']) ?>
                            </span>
                        </div>
                        <h3 class="announcement-title"><?= e($a['title']) ?></h3>
                        <p class="announcement-desc"><?= e($a['description']) ?></p>
                        <div class="announcement-meta">
                            <span class="meta-item"><?= icon('clock', 14) ?> Start: <?= e(format_datetime($a['start_datetime'])) ?></span>
                            <span class="meta-item">Expected End: <?= e(format_datetime($a['end_datetime'])) ?></span>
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
    </div>
</section>

<section class="section" style="padding-top: 0;">
    <div class="container">
        <div class="cta-band">
            <h2>Ready to Stay Ahead of Power Interruptions?</h2>
            <p>Register in under a minute, pick your barangay, and get timely alerts before the next scheduled or emergency power interruption happens.</p>
            <a href="<?= e(base_url('register.php')) ?>" class="btn btn-accent btn-lg">Create Resident Account</a>
        </div>
    </div>
</section>

<footer class="pub-footer">
    <div class="container">
        <div class="footer-grid">
            <div>
                <div class="brand-link mb-2" style="justify-content: flex-start;">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#e01a4f" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"></path>
                        <path d="M10.3 21a2 2 0 0 0 3.4 0"></path>
                    </svg>
                    <span class="brand-name" style="color: #FFFFFF;">Abiso</span>
                </div>
                <p>Community Power Interruption Alert System. Stay Informed. Be Prepared.</p>
            </div>
            <div>
                <h4>Features</h4>
                <ul class="footer-links">
                    <li><a href="#features">Scheduled Power Alerts</a></li>
                    <li><a href="#features">Emergency Advisories</a></li>
                    <li><a href="#features">Barangay Subscriptions</a></li>
                    <li><a href="#features">Power Outage Reporting</a></li>
                </ul>
            </div>
            <div>
                <h4>Contact &amp; Access</h4>
                <ul class="footer-links">
                    <li>Power Advisory Helpdesk: support@abiso.local</li>
                    <li>Community Hotline: (02) 8555-0194</li>
                    <li><a href="<?= e(base_url('login.php')) ?>">Resident / Admin Login</a></li>
                    <li><a href="<?= e(base_url('register.php')) ?>">Resident Registration</a></li>
                </ul>
            </div>
        </div>
        <div class="footer-bottom">
            <span>&copy; <?= date('Y') ?> ABISO — Community Power Interruption Alert System.</span>
            <span>Built with PHP, MySQL, HTML5, CSS3 &amp; Vanilla JavaScript.</span>
        </div>
    </div>
</footer>

<?php
$extraScript = <<<'HTML'
<script>
(function () {
    const brgy = document.getElementById('pubFilterBarangay');
    const type = document.getElementById('pubFilterType');
    const list = document.getElementById('pubAnnouncementList');

    async function loadPublicAnnouncements() {
        const params = new URLSearchParams({ limit: '12' });
        if (brgy.value) params.set('barangay_id', brgy.value);
        if (type.value) params.set('announcement_type', type.value);

        list.innerHTML = '<div class="card empty-state"><span class="spinner"></span> Loading power announcements...</div>';
        try {
            const res = await Abiso.api('api/announcements/index.php?' + params.toString());
            if (!res.data.length) {
                list.innerHTML = '<div class="card empty-state"><h3>No matching power announcements</h3><p>Try adjusting your barangay or category filters.</p></div>';
                return;
            }
            list.innerHTML = res.data.map((a) => `
                <article class="announcement-card ${a.announcement_type === 'Emergency' ? 'is-emergency' : ''}">
                    <div class="announcement-top">
                        <div class="badge-row">
                            <span class="badge badge-${a.announcement_type.toLowerCase()}">${Abiso.escapeHtml(a.announcement_type)}</span>
                            <span class="badge badge-${a.status === 'Resolved' ? 'success' : a.status === 'Cancelled' ? 'muted' : a.status.toLowerCase()}">${Abiso.escapeHtml(a.status)}</span>
                        </div>
                        <span class="text-muted" style="font-size: 0.82rem;">${Abiso.escapeHtml(a.barangay_name)}</span>
                    </div>
                    <h3 class="announcement-title">${Abiso.escapeHtml(a.title)}</h3>
                    <p class="announcement-desc">${Abiso.escapeHtml(a.description)}</p>
                    <div class="announcement-meta">
                        <span>Start: ${Abiso.escapeHtml(Abiso.formatDate(a.start_datetime))}</span>
                        <span>Expected End: ${Abiso.escapeHtml(Abiso.formatDate(a.end_datetime))}</span>
                    </div>
                </article>
            `).join('');
        } catch (err) {
            list.innerHTML = `<div class="card empty-state"><p class="text-danger">${Abiso.escapeHtml(err.message)}</p></div>`;
        }
    }

    [brgy, type].forEach((el) => el?.addEventListener('change', loadPublicAnnouncements));
})();
</script>
HTML;

require __DIR__ . '/includes/footer.php';
