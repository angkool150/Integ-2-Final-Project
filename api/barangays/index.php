<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/api.php';

$method = $_SERVER['REQUEST_METHOD'];

try {
    $conn = Database::getInstance()->getConnection();
    if ($method === 'GET') {
        $id = isset($_GET['id']) ? (int) $_GET['id'] : 0;

        if ($id > 0 && !empty($_GET['include_residents'])) {
            api_require_role('admin');
            $stmt = $conn->prepare(
                "SELECT u.id, u.full_name, u.email, s.subscribed_at
                 FROM subscriptions s
                 INNER JOIN users u ON u.id = s.user_id
                 WHERE s.barangay_id = :id AND u.role = 'resident'
                 ORDER BY u.full_name ASC"
            );
            $stmt->execute([':id' => $id]);
            json_response(['success' => true, 'data' => $stmt->fetchAll()]);
        }

        $sql = "SELECT b.id, b.barangay_name, b.created_at,
                       (SELECT COUNT(*) FROM subscriptions s WHERE s.barangay_id = b.id) AS resident_count,
                       (SELECT COUNT(*) FROM announcements a WHERE a.barangay_id = b.id AND a.status IN ('Upcoming', 'Ongoing')) AS active_announcements,
                       (SELECT COUNT(*) FROM announcements a2 WHERE a2.barangay_id = b.id) AS total_announcements,
                       (SELECT COUNT(*) FROM outage_reports r WHERE r.barangay_id = b.id) AS total_reports
                FROM barangays b";

        if ($id > 0) {
            $stmt = $conn->prepare($sql . ' WHERE b.id = :id LIMIT 1');
            $stmt->execute([':id' => $id]);
            $row = $stmt->fetch();
            if (!$row) {
                json_error('Barangay not found.', 404);
            }
            json_response(['success' => true, 'data' => $row]);
        }

        $rows = $conn->query($sql . ' ORDER BY b.barangay_name ASC')->fetchAll();
        json_response(['success' => true, 'data' => $rows]);
    }

    if ($method === 'POST') {
        api_require_role('admin');
        $body = read_json_body();
        api_verify_csrf($body);

        $name = clean_string($body['barangay_name'] ?? '', 120);
        if (mb_strlen($name) < 2) {
            json_error('Barangay name must be at least 2 characters.', 400);
        }

        $dup = $conn->prepare('SELECT id FROM barangays WHERE LOWER(barangay_name) = LOWER(:name) LIMIT 1');
        $dup->execute([':name' => $name]);
        if ($dup->fetch()) {
            json_error('A barangay with that name already exists.', 409);
        }

        $insert = $conn->prepare('INSERT INTO barangays (barangay_name) VALUES (:name)');
        $insert->execute([':name' => $name]);

        json_response([
            'success' => true,
            'message' => 'Barangay added successfully.',
            'data' => [
                'id' => (int) $conn->lastInsertId(),
                'barangay_name' => $name,
            ],
        ], 201);
    }

    if ($method === 'PUT') {
        api_require_role('admin');
        $body = read_json_body();
        api_verify_csrf($body);

        $id = (int) ($body['id'] ?? ($_GET['id'] ?? 0));
        $name = clean_string($body['barangay_name'] ?? '', 120);

        if ($id <= 0 || mb_strlen($name) < 2) {
            json_error('Provide a valid barangay ID and name.', 400);
        }

        $dup = $conn->prepare('SELECT id FROM barangays WHERE LOWER(barangay_name) = LOWER(:name) AND id <> :id LIMIT 1');
        $dup->execute([':name' => $name, ':id' => $id]);
        if ($dup->fetch()) {
            json_error('Another barangay already uses that name.', 409);
        }

        $update = $conn->prepare('UPDATE barangays SET barangay_name = :name WHERE id = :id');
        $update->execute([':name' => $name, ':id' => $id]);

        if ($update->rowCount() === 0) {
            $check = $conn->prepare('SELECT id FROM barangays WHERE id = :id');
            $check->execute([':id' => $id]);
            if (!$check->fetch()) {
                json_error('Barangay not found.', 404);
            }
        }

        json_response([
            'success' => true,
            'message' => 'Barangay updated successfully.',
            'data' => ['id' => $id, 'barangay_name' => $name],
        ]);
    }

    if ($method === 'DELETE') {
        api_require_role('admin');
        $body = read_json_body();
        api_verify_csrf($body);

        $id = (int) ($_GET['id'] ?? ($body['id'] ?? 0));
        if ($id <= 0) {
            json_error('Barangay ID is required.', 400);
        }

        $check = $conn->prepare(
            'SELECT
                (SELECT COUNT(*) FROM subscriptions WHERE barangay_id = :id1) AS subs,
                (SELECT COUNT(*) FROM announcements WHERE barangay_id = :id2) AS anns,
                (SELECT COUNT(*) FROM outage_reports WHERE barangay_id = :id3) AS reps'
        );
        $check->execute([':id1' => $id, ':id2' => $id, ':id3' => $id]);
        $refs = $check->fetch();

        if ($refs && ((int) $refs['subs'] > 0 || (int) $refs['anns'] > 0 || (int) $refs['reps'] > 0)) {
            json_error(
                sprintf(
                    'Cannot delete barangay: %d subscriber(s), %d announcement(s), and %d outage report(s) are still linked to it.',
                    (int) $refs['subs'],
                    (int) $refs['anns'],
                    (int) $refs['reps']
                ),
                409
            );
        }

        $delete = $conn->prepare('DELETE FROM barangays WHERE id = :id');
        $delete->execute([':id' => $id]);

        if ($delete->rowCount() === 0) {
            json_error('Barangay not found.', 404);
        }

        json_response([
            'success' => true,
            'message' => 'Barangay deleted successfully.',
        ]);
    }

    json_error('Method not allowed. Use GET, POST, PUT, or DELETE.', 405);
} catch (Throwable $e) {
    error_log('Barangays API error: ' . $e->getMessage());
    json_error('Unable to process barangay request.', 500);
}
