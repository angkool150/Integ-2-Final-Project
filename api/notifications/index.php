<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/api.php';

$method = $_SERVER['REQUEST_METHOD'];
$user = api_require_auth();

try {
    $conn = Database::getInstance()->getConnection();
    if ($method === 'GET') {
        if ($user['role'] === 'admin') {
            $announcementId = isset($_GET['announcement_id']) ? (int) $_GET['announcement_id'] : 0;

            if ($announcementId > 0) {
                $stmt = $conn->prepare(
                    'SELECT n.id, n.message, n.is_read, n.created_at, u.full_name, u.email
                     FROM notifications n
                     INNER JOIN users u ON u.id = n.user_id
                     WHERE n.announcement_id = :aid
                     ORDER BY n.created_at DESC'
                );
                $stmt->execute([':aid' => $announcementId]);
                json_response(['success' => true, 'data' => $stmt->fetchAll()]);
            }

            $summary = $conn->query(
                'SELECT a.id AS announcement_id, a.title, a.announcement_type,
                        a.status, a.created_at, b.barangay_name,
                        COUNT(n.id) AS total_notified,
                        COALESCE(SUM(n.is_read), 0) AS read_count
                 FROM announcements a
                 INNER JOIN barangays b ON b.id = a.barangay_id
                 LEFT JOIN notifications n ON n.announcement_id = a.id
                 GROUP BY a.id, a.title, a.announcement_type, a.status, a.created_at, b.barangay_name
                 ORDER BY a.created_at DESC'
            )->fetchAll();

            json_response(['success' => true, 'data' => $summary]);
        }

        // Resident: strictly return ONLY the logged-in resident's own notifications.
        $limit = isset($_GET['limit']) ? max(1, min(100, (int) $_GET['limit'])) : 50;
        $unreadOnly = !empty($_GET['unread_only']);

        $sql = 'SELECT n.id, n.announcement_id, n.message, n.is_read, n.created_at,
                       a.title, a.description, a.announcement_type, a.status,
                       a.start_datetime, a.end_datetime, b.barangay_name
                FROM notifications n
                INNER JOIN announcements a ON a.id = n.announcement_id
                INNER JOIN barangays b ON b.id = a.barangay_id
                WHERE n.user_id = :uid';

        if ($unreadOnly) {
            $sql .= ' AND n.is_read = 0';
        }
        $sql .= ' ORDER BY n.created_at DESC LIMIT ' . $limit;

        $stmt = $conn->prepare($sql);
        $stmt->execute([':uid' => $user['id']]);
        $items = $stmt->fetchAll();

        $unreadCount = get_unread_notification_count((int) $user['id']);

        json_response([
            'success' => true,
            'unread_count' => $unreadCount,
            'data' => $items,
        ]);
    }

    if ($method === 'PUT') {
        api_require_role('resident');
        $body = read_json_body();
        api_verify_csrf($body);

        if (!empty($body['mark_all'])) {
            $stmt = $conn->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = :uid AND is_read = 0');
            $stmt->execute([':uid' => $user['id']]);

            json_response([
                'success' => true,
                'message' => 'All notifications marked as read.',
                'unread_count' => 0,
            ]);
        }

        $id = (int) ($body['id'] ?? ($_GET['id'] ?? 0));
        if ($id <= 0) {
            json_error('Notification ID is required.', 400);
        }

        // Ownership enforced: only update if notification belongs to the logged-in resident.
        $stmt = $conn->prepare('UPDATE notifications SET is_read = 1 WHERE id = :id AND user_id = :uid');
        $stmt->execute([':id' => $id, ':uid' => $user['id']]);

        if ($stmt->rowCount() === 0) {
            $exists = $conn->prepare('SELECT id FROM notifications WHERE id = :id AND user_id = :uid LIMIT 1');
            $exists->execute([':id' => $id, ':uid' => $user['id']]);
            if (!$exists->fetch()) {
                json_error('Notification not found.', 404);
            }
        }

        json_response([
            'success' => true,
            'message' => 'Notification marked as read.',
            'unread_count' => get_unread_notification_count((int) $user['id']),
        ]);
    }

    json_error('Method not allowed. Use GET or PUT.', 405);
} catch (Throwable $e) {
    error_log('Notifications API error: ' . $e->getMessage());
    json_error('Unable to process notification request.', 500);
}
