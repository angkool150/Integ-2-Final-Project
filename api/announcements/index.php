<?php

declare(strict_types=1);

require_once __DIR__ . '/../../includes/api.php';
require_once __DIR__ . '/../../services/NotificationService.php';

$method = $_SERVER['REQUEST_METHOD'];

$validAnnouncementTypes = ['Scheduled', 'Emergency'];
$validStatuses = ['Upcoming', 'Ongoing', 'Resolved', 'Cancelled'];

try {
    $conn = Database::getInstance()->getConnection();

    if ($method === 'GET') {
        $id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
        $isAdminViewer = is_admin();

        $adminCols = $isAdminViewer
            ? ", a.admin_id, u.full_name AS admin_name,
               (SELECT COUNT(*) FROM notifications n WHERE n.announcement_id = a.id) AS notified_count"
            : '';
        $adminJoin = $isAdminViewer ? ' INNER JOIN users u ON u.id = a.admin_id' : '';

        $baseSql = "SELECT a.id, a.barangay_id, a.title, a.description,
                           a.announcement_type,
                           a.start_datetime, a.end_datetime, a.status, a.created_at,
                           b.barangay_name{$adminCols}
                    FROM announcements a
                    INNER JOIN barangays b ON b.id = a.barangay_id{$adminJoin}";

        if ($id > 0) {
            $stmt = $conn->prepare($baseSql . ' WHERE a.id = :id LIMIT 1');
            $stmt->execute([':id' => $id]);
            $item = $stmt->fetch();
            if (!$item) {
                json_error('Power announcement not found.', 404);
            }
            json_response(['success' => true, 'data' => $item]);
        }

        $where = [];
        $params = [];

        if (!empty($_GET['barangay_id'])) {
            $where[] = 'a.barangay_id = :barangay_id';
            $params[':barangay_id'] = (int) $_GET['barangay_id'];
        }
        if (!empty($_GET['announcement_type']) && in_array($_GET['announcement_type'], $validAnnouncementTypes, true)) {
            $where[] = 'a.announcement_type = :announcement_type';
            $params[':announcement_type'] = $_GET['announcement_type'];
        }
        if (!empty($_GET['status']) && in_array($_GET['status'], $validStatuses, true)) {
            $where[] = 'a.status = :status';
            $params[':status'] = $_GET['status'];
        }
        if (!empty($_GET['active_only'])) {
            $where[] = "a.status IN ('Upcoming', 'Ongoing')";
        }
        if (!empty($_GET['search'])) {
            $where[] = "(a.title LIKE :search ESCAPE '\\\\' OR a.description LIKE :search2 ESCAPE '\\\\' OR b.barangay_name LIKE :search3 ESCAPE '\\\\')";
            $term = '%' . escape_like(clean_string($_GET['search'], 100)) . '%';
            $params[':search'] = $term;
            $params[':search2'] = $term;
            $params[':search3'] = $term;
        }

        $sql = $baseSql;
        if ($where) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }
        $sql .= " ORDER BY CASE WHEN a.announcement_type = 'Emergency' AND a.status IN ('Ongoing','Upcoming') THEN 0 ELSE 1 END,
                           a.created_at DESC";

        if (!empty($_GET['limit'])) {
            $limit = max(1, min(100, (int) $_GET['limit']));
            $sql .= ' LIMIT ' . $limit;
        }

        $stmt = $conn->prepare($sql);
        $stmt->execute($params);

        json_response([
            'success' => true,
            'data' => $stmt->fetchAll(),
        ]);
    }

    if ($method === 'POST') {
        $admin = api_require_role('admin');
        $body = read_json_body();
        api_verify_csrf($body);

        $barangayId = (int) ($body['barangay_id'] ?? 0);
        $title = clean_string($body['title'] ?? '', 180);
        $description = clean_string($body['description'] ?? '', 5000);
        $announcementType = clean_string($body['announcement_type'] ?? '', 20);
        $startDatetime = validate_datetime((string) ($body['start_datetime'] ?? ''));
        $endDatetime = validate_datetime((string) ($body['end_datetime'] ?? ''));
        $status = clean_string($body['status'] ?? ($announcementType === 'Emergency' ? 'Ongoing' : 'Upcoming'), 20);

        $errors = [];
        if ($barangayId <= 0) {
            $errors['barangay_id'] = 'Select an affected barangay.';
        }
        if (mb_strlen($title) < 4) {
            $errors['title'] = 'Title must be at least 4 characters.';
        }
        if (mb_strlen($description) < 10) {
            $errors['description'] = 'Description must be at least 10 characters.';
        }
        if (!in_array($announcementType, $validAnnouncementTypes, true)) {
            $errors['announcement_type'] = 'Select Scheduled or Emergency.';
        }
        if ($startDatetime === null) {
            $errors['start_datetime'] = 'Provide a valid start date and time.';
        }
        if ($endDatetime === null) {
            $errors['end_datetime'] = 'Provide a valid expected end date and time.';
        }
        if ($startDatetime && $endDatetime && $endDatetime < $startDatetime) {
            $errors['end_datetime'] = 'Expected end date/time must be after start date/time.';
        }
        if (!in_array($status, $validStatuses, true)) {
            $errors['status'] = 'Invalid interruption status.';
        }

        if ($errors) {
            json_error('Please correct the power announcement details.', 400, $errors);
        }

        $brgyStmt = $conn->prepare('SELECT id, barangay_name FROM barangays WHERE id = :id LIMIT 1');
        $brgyStmt->execute([':id' => $barangayId]);
        $barangay = $brgyStmt->fetch();
        if (!$barangay) {
            json_error('Selected barangay does not exist.', 404);
        }

        $conn->beginTransaction();

        $insert = $conn->prepare(
            'INSERT INTO announcements
                (admin_id, barangay_id, title, description, announcement_type, start_datetime, end_datetime, status)
             VALUES
                (:admin_id, :barangay_id, :title, :description, :announcement_type, :start_datetime, :end_datetime, :status)'
        );
        $insert->execute([
            ':admin_id' => $admin['id'],
            ':barangay_id' => $barangayId,
            ':title' => $title,
            ':description' => $description,
            ':announcement_type' => $announcementType,
            ':start_datetime' => $startDatetime,
            ':end_datetime' => $endDatetime,
            ':status' => $status,
        ]);

        $announcementId = (int) $conn->lastInsertId();

        $announcementPayload = [
            'id' => $announcementId,
            'admin_id' => $admin['id'],
            'barangay_id' => $barangayId,
            'barangay_name' => $barangay['barangay_name'],
            'title' => $title,
            'description' => $description,
            'announcement_type' => $announcementType,
            'start_datetime' => $startDatetime,
            'end_datetime' => $endDatetime,
            'status' => $status,
        ];

        // Trigger Observer Pattern to notify all residents subscribed to the affected barangay.
        $notificationService = new NotificationService(); // Create NotificationService (uses shared Singleton DB connection)
        $notifiedCount = $notificationService->notifySubscribedResidents($announcementPayload); // Attach ResidentObservers for barangay & publish alert

        $conn->commit(); // Commit announcement + all Observer-inserted notifications atomically

        json_response([
            'success' => true,
            'message' => sprintf(
                'Power announcement published. %d subscribed %s notified.',
                $notifiedCount,
                $notifiedCount === 1 ? 'resident' : 'residents'
            ),
            'notified_count' => $notifiedCount,
            'data' => $announcementPayload,
        ], 201);
    }

    if ($method === 'PUT') {
        api_require_role('admin');
        $body = read_json_body();
        api_verify_csrf($body);

        $id = (int) ($body['id'] ?? ($_GET['id'] ?? 0));
        if ($id <= 0) {
            json_error('Announcement ID is required.', 400);
        }

        $existingStmt = $conn->prepare('SELECT * FROM announcements WHERE id = :id LIMIT 1');
        $existingStmt->execute([':id' => $id]);
        $existing = $existingStmt->fetch();
        if (!$existing) {
            json_error('Power announcement not found.', 404);
        }

        $barangayId = array_key_exists('barangay_id', $body) ? (int) $body['barangay_id'] : (int) $existing['barangay_id'];
        $title = array_key_exists('title', $body) ? clean_string($body['title'], 180) : (string) $existing['title'];
        $description = array_key_exists('description', $body) ? clean_string($body['description'], 5000) : (string) $existing['description'];
        $announcementType = array_key_exists('announcement_type', $body) ? clean_string($body['announcement_type'], 20) : (string) $existing['announcement_type'];
        $startDatetime = array_key_exists('start_datetime', $body)
            ? validate_datetime((string) $body['start_datetime'])
            : (string) $existing['start_datetime'];
        $endDatetime = array_key_exists('end_datetime', $body)
            ? validate_datetime((string) $body['end_datetime'])
            : (string) $existing['end_datetime'];
        $status = array_key_exists('status', $body) ? clean_string($body['status'], 20) : (string) $existing['status'];

        $errors = [];
        if ($barangayId <= 0) {
            $errors['barangay_id'] = 'Select an affected barangay.';
        }
        if (mb_strlen($title) < 4) {
            $errors['title'] = 'Title must be at least 4 characters.';
        }
        if (mb_strlen($description) < 10) {
            $errors['description'] = 'Description must be at least 10 characters.';
        }
        if (!in_array($announcementType, $validAnnouncementTypes, true)) {
            $errors['announcement_type'] = 'Select Scheduled or Emergency.';
        }
        if (!$startDatetime) {
            $errors['start_datetime'] = 'Provide a valid start date and time.';
        }
        if (!$endDatetime) {
            $errors['end_datetime'] = 'Provide a valid expected end date and time.';
        }
        if ($startDatetime && $endDatetime && $endDatetime < $startDatetime) {
            $errors['end_datetime'] = 'Expected end date/time must be after start date/time.';
        }
        if (!in_array($status, $validStatuses, true)) {
            $errors['status'] = 'Invalid interruption status.';
        }

        if ($errors) {
            json_error('Please correct the highlighted announcement fields.', 400, $errors);
        }

        $brgyCheck = $conn->prepare('SELECT id FROM barangays WHERE id = :id LIMIT 1');
        $brgyCheck->execute([':id' => $barangayId]);
        if (!$brgyCheck->fetch()) {
            json_error('Selected barangay does not exist.', 404);
        }

        $update = $conn->prepare(
            'UPDATE announcements
             SET barangay_id = :barangay_id,
                 title = :title,
                 description = :description,
                 announcement_type = :announcement_type,
                 start_datetime = :start_datetime,
                 end_datetime = :end_datetime,
                 status = :status
             WHERE id = :id'
        );
        $update->execute([
            ':barangay_id' => $barangayId,
            ':title' => $title,
            ':description' => $description,
            ':announcement_type' => $announcementType,
            ':start_datetime' => $startDatetime,
            ':end_datetime' => $endDatetime,
            ':status' => $status,
            ':id' => $id,
        ]);

        json_response([
            'success' => true,
            'message' => 'Power announcement updated successfully.',
            'data' => [
                'id' => $id,
                'barangay_id' => $barangayId,
                'title' => $title,
                'description' => $description,
                'announcement_type' => $announcementType,
                'start_datetime' => $startDatetime,
                'end_datetime' => $endDatetime,
                'status' => $status,
            ],
        ]);
    }

    if ($method === 'DELETE') {
        api_require_role('admin');
        $body = read_json_body();
        api_verify_csrf($body);

        $id = (int) ($_GET['id'] ?? ($body['id'] ?? 0));
        if ($id <= 0) {
            json_error('Announcement ID is required.', 400);
        }

        $delete = $conn->prepare('DELETE FROM announcements WHERE id = :id');
        $delete->execute([':id' => $id]);

        if ($delete->rowCount() === 0) {
            json_error('Power announcement not found.', 404);
        }

        json_response([
            'success' => true,
            'message' => 'Power announcement deleted successfully.',
        ]);
    }

    json_error('Method not allowed. Use GET, POST, PUT, or DELETE.', 405);
} catch (Throwable $e) {
    if (isset($conn) && $conn->inTransaction()) {
        $conn->rollBack();
    }
    error_log('Announcements API error: ' . $e->getMessage());
    json_error('Unable to process power announcement request.', 500);
}
