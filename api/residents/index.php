<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/api.php';

$method = $_SERVER['REQUEST_METHOD'];
api_require_role('admin');

try {
    $conn = Database::getInstance()->getConnection();
    if ($method === 'GET') {
        $sql = "SELECT u.id, u.full_name, u.email, u.created_at,
                       b.id AS barangay_id, b.barangay_name,
                       (SELECT COUNT(*) FROM outage_reports r WHERE r.user_id = u.id) AS report_count,
                       (SELECT COUNT(*) FROM notifications n WHERE n.user_id = u.id) AS notification_count
                FROM users u
                LEFT JOIN subscriptions s ON s.user_id = u.id
                LEFT JOIN barangays b ON b.id = s.barangay_id
                WHERE u.role = 'resident'";

        $params = [];
        if (!empty($_GET['barangay_id'])) {
            $sql .= ' AND b.id = :barangay_id';
            $params[':barangay_id'] = (int) $_GET['barangay_id'];
        }
        if (!empty($_GET['search'])) {
            $sql .= " AND (u.full_name LIKE :s1 ESCAPE '\\\\' OR u.email LIKE :s2 ESCAPE '\\\\')";
            $term = '%' . escape_like(clean_string($_GET['search'], 100)) . '%';
            $params[':s1'] = $term;
            $params[':s2'] = $term;
        }
        $sql .= ' ORDER BY u.created_at DESC';

        $stmt = $conn->prepare($sql);
        $stmt->execute($params);
        json_response(['success' => true, 'data' => $stmt->fetchAll()]);
    }

    if ($method === 'PUT') {
        $body = read_json_body();
        api_verify_csrf($body);

        $id = (int) ($body['id'] ?? ($_GET['id'] ?? 0));
        $fullName = clean_string($body['full_name'] ?? '', 120);
        $email = strtolower(clean_string($body['email'] ?? '', 160));
        $newPassword = (string) ($body['new_password'] ?? '');

        if ($id <= 0 || mb_strlen($fullName) < 2 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            json_error('Provide valid resident ID, full name, and email.', 400);
        }

        $target = $conn->prepare("SELECT id FROM users WHERE id = :id AND role = 'resident' LIMIT 1");
        $target->execute([':id' => $id]);
        if (!$target->fetch()) {
            json_error('Resident account not found.', 404);
        }

        $dup = $conn->prepare('SELECT id FROM users WHERE email = :email AND id <> :id LIMIT 1');
        $dup->execute([':email' => $email, ':id' => $id]);
        if ($dup->fetch()) {
            json_error('Email is already registered to another user.', 409);
        }

        if ($newPassword !== '') {
            if (strlen($newPassword) < 8) {
                json_error('New password must be at least 8 characters.', 400);
            }
            $stmt = $conn->prepare("UPDATE users SET full_name = :name, email = :email, password = :pass WHERE id = :id AND role = 'resident'");
            $stmt->execute([
                ':name' => $fullName,
                ':email' => $email,
                ':pass' => password_hash($newPassword, PASSWORD_BCRYPT),
                ':id' => $id,
            ]);
        } else {
            $stmt = $conn->prepare("UPDATE users SET full_name = :name, email = :email WHERE id = :id AND role = 'resident'");
            $stmt->execute([
                ':name' => $fullName,
                ':email' => $email,
                ':id' => $id,
            ]);
        }

        json_response([
            'success' => true,
            'message' => 'Resident account updated successfully.',
        ]);
    }

    if ($method === 'DELETE') {
        $body = read_json_body();
        api_verify_csrf($body);

        $id = (int) ($_GET['id'] ?? ($body['id'] ?? 0));
        if ($id <= 0) {
            json_error('Resident ID is required.', 400);
        }

        $stmt = $conn->prepare("DELETE FROM users WHERE id = :id AND role = 'resident'");
        $stmt->execute([':id' => $id]);

        if ($stmt->rowCount() === 0) {
            json_error('Resident account not found.', 404);
        }

        json_response([
            'success' => true,
            'message' => 'Resident account removed.',
        ]);
    }

    json_error('Method not allowed. Use GET, PUT, or DELETE.', 405);
} catch (Throwable $e) {
    error_log('Residents API error: ' . $e->getMessage());
    json_error('Unable to process resident request.', 500);
}
