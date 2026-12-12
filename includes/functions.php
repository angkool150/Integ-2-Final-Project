<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/Database.php';

/**
 * Reusable formatting, UI badge, and common query helpers.
 */

function format_datetime(?string $datetime, string $format = 'M j, Y · g:i A'): string
{
    if (!$datetime) {
        return '—';
    }
    try {
        return (new DateTimeImmutable($datetime))->format($format);
    } catch (Exception) {
        return $datetime;
    }
}

function to_datetime_local(?string $datetime): string
{
    if (!$datetime) {
        return '';
    }
    try {
        return (new DateTimeImmutable($datetime))->format('Y-m-d\TH:i');
    } catch (Exception) {
        return '';
    }
}

function time_ago(?string $datetime): string
{
    if (!$datetime) {
        return '';
    }
    try {
        $dt = new DateTimeImmutable($datetime);
        $diff = time() - $dt->getTimestamp();
        if ($diff < 60) {
            return 'Just now';
        }
        if ($diff < 3600) {
            return (int) floor($diff / 60) . 'm ago';
        }
        if ($diff < 86400) {
            return (int) floor($diff / 3600) . 'h ago';
        }
        if ($diff < 604800) {
            return (int) floor($diff / 86400) . 'd ago';
        }
        return $dt->format('M j, Y');
    } catch (Exception) {
        return $datetime;
    }
}

function badge_class(string $value): string
{
    return match (strtolower($value)) {
        'emergency' => 'badge-emergency',
        'scheduled' => 'badge-scheduled',
        'ongoing' => 'badge-ongoing',
        'upcoming' => 'badge-upcoming',
        'resolved', 'verified' => 'badge-success',
        'rejected', 'cancelled' => 'badge-muted',
        'pending' => 'badge-warning',
        default => 'badge-muted',
    };
}

function render_badge(string $value): string
{
    return '<span class="badge ' . badge_class($value) . '">' . e($value) . '</span>';
}

function get_user_subscription(int $userId): ?array
{
    $conn = Database::getInstance()->getConnection();
    $stmt = $conn->prepare(
        'SELECT s.id, s.barangay_id, s.subscribed_at, b.barangay_name
         FROM subscriptions s
         INNER JOIN barangays b ON b.id = s.barangay_id
         WHERE s.user_id = :user_id
         ORDER BY s.subscribed_at DESC
         LIMIT 1'
    );
    $stmt->execute([':user_id' => $userId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function get_unread_notification_count(int $userId): int
{
    $conn = Database::getInstance()->getConnection();
    $stmt = $conn->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = :user_id AND is_read = 0');
    $stmt->execute([':user_id' => $userId]);
    return (int) $stmt->fetchColumn();
}

function get_all_barangays(): array
{
    $conn = Database::getInstance()->getConnection();
    return $conn->query('SELECT id, barangay_name, created_at FROM barangays ORDER BY barangay_name ASC')->fetchAll();
}

function user_initials(string $fullName): string
{
    $parts = preg_split('/\s+/', trim($fullName)) ?: [];
    if (!$parts || $parts[0] === '') {
        return 'AB';
    }
    $first = mb_substr($parts[0], 0, 1);
    $last = count($parts) > 1 ? mb_substr($parts[count($parts) - 1], 0, 1) : '';
    return mb_strtoupper($first . $last);
}

/**
 * Clean minimal inline SVG icon helper (Feather-inspired, 20x20 stroke).
 */
function icon(string $name, int $size = 18): string
{
    $paths = [
        'dashboard' => '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/>',
        'megaphone' => '<path d="M3 11v2a2 2 0 0 0 2 2h1l2 5h2l-1-5h2l7 3V6l-7 3H5a2 2 0 0 0-2 2z"/>',
        'map-pin' => '<path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/>',
        'users' => '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
        'alert' => '<path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/>',
        'bell' => '<path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/>',
        'bolt' => '<polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/>',
        'file-text' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/>',
        'user' => '<path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
        'logout' => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/>',
        'plus' => '<line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/>',
        'check' => '<polyline points="20 6 9 17 4 12"/>',
        'menu' => '<line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="18" x2="21" y2="18"/>',
        'clock' => '<circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>',
        'shield' => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>',
        'edit' => '<path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/>',
        'trash' => '<polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/>',
        'arrow-right' => '<line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/>',
        'search' => '<circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>',
    ];

    $inner = $paths[$name] ?? $paths['bell'];
    return sprintf(
        '<svg class="icon" width="%d" height="%d" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">%s</svg>',
        $size,
        $size,
        $inner
    );
}
