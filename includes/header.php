<?php
declare(strict_types=1);

/**
 * Shared HTML head and responsive application shell (floating dark sidebar + topbar).
 *
 * Expected variables before including:
 *   $pageTitle   (string) Page title
 *   $activeNav   (string) Current nav key
 *   $layout      (string) 'app' (default for admin/resident) or 'public' or 'auth'
 */

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/functions.php';

$pageTitle = $pageTitle ?? 'Abiso';
$activeNav = $activeNav ?? '';
$layout = $layout ?? 'app';
$user = current_user();
$isAppLayout = ($layout === 'app' && $user !== null);

$navItems = [];
$unreadCount = 0;
$topbarSubtext = '';

if ($isAppLayout && $user['role'] === 'admin') {
    $topbarSubtext = 'Admin Console';
    $navItems = [
        ['key' => 'dashboard', 'label' => 'Dashboard', 'href' => 'admin/dashboard.php', 'icon' => 'dashboard'],
        ['key' => 'announcements', 'label' => 'Power Announcements', 'href' => 'admin/announcements.php', 'icon' => 'bolt'],
        ['key' => 'reports', 'label' => 'Outage Reports', 'href' => 'admin/reports.php', 'icon' => 'alert'],
        ['key' => 'barangays', 'label' => 'Barangays', 'href' => 'admin/barangays.php', 'icon' => 'map-pin'],
        ['key' => 'residents', 'label' => 'Residents', 'href' => 'admin/residents.php', 'icon' => 'users'],
        ['key' => 'notifications', 'label' => 'Notifications', 'href' => 'admin/notifications.php', 'icon' => 'bell'],
        ['key' => 'profile', 'label' => 'Admin Profile', 'href' => 'admin/profile.php', 'icon' => 'user'],
    ];
} elseif ($isAppLayout && $user['role'] === 'resident') {
    $unreadCount = get_unread_notification_count((int) $user['id']);
    $headerSub = get_user_subscription((int) $user['id']);
    $topbarSubtext = $headerSub ? $headerSub['barangay_name'] : 'No barangay selected';
    $navItems = [
        ['key' => 'dashboard', 'label' => 'Dashboard', 'href' => 'resident/dashboard.php', 'icon' => 'dashboard'],
        ['key' => 'announcements', 'label' => 'Power Announcements', 'href' => 'resident/announcements.php', 'icon' => 'bolt'],
        ['key' => 'notifications', 'label' => 'Notifications', 'href' => 'resident/notifications.php', 'icon' => 'bell', 'badge' => $unreadCount],
        ['key' => 'subscriptions', 'label' => 'Barangay Subscription', 'href' => 'resident/subscriptions.php', 'icon' => 'map-pin'],
        ['key' => 'report-outage', 'label' => 'Report an Outage', 'href' => 'resident/report-outage.php', 'icon' => 'alert'],
        ['key' => 'my-reports', 'label' => 'My Reports', 'href' => 'resident/my-reports.php', 'icon' => 'file-text'],
        ['key' => 'profile', 'label' => 'My Profile', 'href' => 'resident/profile.php', 'icon' => 'user'],
    ];
}

$todayLabel = date('l, F j');
$hourNow = (int) date('G');
$timeGreeting = $hourNow < 12 ? 'Good morning' : ($hourNow < 18 ? 'Good afternoon' : 'Good evening');
$firstName = $user ? explode(' ', trim($user['full_name']))[0] : '';
$headerHeading = ($activeNav === 'dashboard' && $firstName !== '')
    ? $timeGreeting . ', ' . $firstName
    : $pageTitle;
$headerMeta = ($activeNav === 'dashboard' && $topbarSubtext !== '')
    ? $todayLabel . ' · ' . $topbarSubtext
    : $todayLabel;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <title><?= e($pageTitle) ?> | Abiso</title>
    <link rel="icon" type="image/svg+xml" href="<?= e(base_url('assets/images/logo.svg')) ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= e(base_url('assets/css/style.css')) ?>?v=<?= (int) @filemtime(__DIR__ . '/../assets/css/style.css') ?>">
    <script>
        window.ABISO_CONFIG = {
            baseUrl: <?= json_encode(base_url()) ?>,
            csrfToken: <?= json_encode(csrf_token()) ?>,
            role: <?= json_encode($user['role'] ?? null) ?>,
            isLoggedIn: <?= $user ? 'true' : 'false' ?>
        };
    </script>
</head>
<body class="<?= e('layout-' . $layout) ?>">
<?php if ($isAppLayout): ?>
<div class="app-outer">
<div class="app-shell">
    <div class="sidebar-backdrop" id="sidebarBackdrop" aria-hidden="true"></div>

    <aside class="sidebar" id="appSidebar" aria-label="Primary navigation">
        <div class="sidebar-brand">
            <a href="<?= e(dashboard_url_for_role($user['role'])) ?>" class="brand-link">
                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#E01A4F" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9M10 21h4"/>
                </svg>
                <span class="brand-name">Abiso</span>
            </a>
        </div>

        <nav class="sidebar-nav">
            <?php foreach ($navItems as $item): ?>
                <a href="<?= e(base_url($item['href'])) ?>"
                   class="nav-item <?= $activeNav === $item['key'] ? 'is-active' : '' ?>">
                    <?= icon($item['icon'], 18) ?>
                    <span><?= e($item['label']) ?></span>
                    <?php if (!empty($item['badge']) && $item['key'] === 'notifications'): ?>
                        <span class="nav-badge" data-unread-badge><?= (int) $item['badge'] ?></span>
                    <?php elseif ($item['key'] === 'notifications' && $user['role'] === 'resident'): ?>
                        <span class="nav-badge is-hidden" data-unread-badge>0</span>
                    <?php endif; ?>
                </a>
            <?php endforeach; ?>
        </nav>

        <div class="sidebar-footer">
            <form method="post" action="<?= e(base_url('logout.php')) ?>" class="sidebar-logout-form">
                <?= csrf_field() ?>
                <button type="submit" class="btn-sidebar-logout">
                    <?= icon('logout', 18) ?>
                    <span>Log Out</span>
                </button>
            </form>
        </div>
    </aside>

    <div class="app-main">
        <header class="topbar">
            <div class="topbar-left">
                <button type="button" class="icon-btn mobile-menu-btn" id="mobileMenuBtn" aria-label="Open menu">
                    <?= icon('menu', 20) ?>
                </button>
                <div class="topbar-heading">
                    <h1 class="topbar-title"><?= e($headerHeading) ?></h1>
                    <div class="topbar-date"><?= e($headerMeta) ?></div>
                </div>
            </div>

            <div class="topbar-right">
                <?php if ($user['role'] === 'resident'): ?>
                    <div class="notif-menu" id="notifMenu">
                        <button type="button" class="notif-icon-btn notif-trigger" id="notifTrigger" aria-label="Notifications" aria-expanded="false">
                            <?= icon('bell', 19) ?>
                            <span class="notif-dot <?= $unreadCount > 0 ? '' : 'is-hidden' ?>" data-unread-badge><?= $unreadCount ?></span>
                        </button>
                        <div class="notif-dropdown is-hidden" id="notifDropdown" role="menu">
                            <div class="notif-dropdown-head">
                                <strong>Notifications</strong>
                                <button type="button" class="link-btn" id="markAllDropdownBtn">Mark all read</button>
                            </div>
                            <div class="notif-dropdown-list" id="notifDropdownList">
                                <div class="notif-empty">Loading notifications...</div>
                            </div>
                            <div class="notif-dropdown-foot">
                                <a href="<?= e(base_url('resident/notifications.php')) ?>">View all notifications</a>
                            </div>
                        </div>
                    </div>
                <?php else: ?>
                    <a href="<?= e(base_url('admin/create-announcement.php')) ?>" class="btn btn-accent btn-sm">
                        <?= icon('plus', 16) ?>
                        <span>New Announcement</span>
                    </a>
                <?php endif; ?>

                <a href="<?= e(base_url($user['role'] === 'admin' ? 'admin/profile.php' : 'resident/profile.php')) ?>" class="topbar-user-pill" title="<?= e($user['full_name'] . ' · ' . $topbarSubtext) ?>">
                    <span class="avatar avatar-md"><?= e(user_initials($user['full_name'])) ?></span>
                    <span class="topbar-user-info">
                        <span class="topbar-user-name"><?= e($user['full_name']) ?></span>
                        <span class="topbar-user-sub"><?= e($topbarSubtext) ?></span>
                    </span>
                </a>
            </div>
        </header>

        <main class="page-content">
<?php endif; ?>
