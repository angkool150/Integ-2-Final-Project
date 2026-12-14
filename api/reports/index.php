<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/api.php';

$method = $_SERVER['REQUEST_METHOD'];
$user = api_require_auth();

$validStatuses = ['Pending', 'Verified', 'Rejected', 'Resolved'];

try {
    $conn = Database::getInstance()->getConnection();
    if ($method === 'GET') {
        $id = isset($_GET['id']) ? (int) $_GET['id'] : 0;

        $sql = 'SELECT r.id, r.user_id, r.barangay_id, r.location,
                       r.description, r.observed_datetime, r.status, r.created_at,
                       b.barangay_name, u.full_name AS reporter_name, u.email AS reporter_email
                FROM outage_reports r
                INNER JOIN barangays b ON b.id = r.barangay_id
                INNER JOIN users u ON u.id = r.user_id';

        $where = [];
        $params = [];

        // Residents may ONLY view their own submitted power outage reports.
        if ($user['role'] === 'resident') {
            $where[] = 'r.user_id = :uid';
            $params[':uid'] = $user['id'];
        }
        if ($id > 0) {
            $where[] = 'r.id = :id';
            $params[':id'] = $id;
        }
        if (!empty($_GET['status']) && in_array($_GET['status'], $validStatuses, true)) {
            $where[] = 'r.status = :status';
            $params[':status'] = $_GET['status'];
        }
        if (!empty($_GET['barangay_id'])) {
            $where[] = 'r.barangay_id = :barangay_id';
            $params[':barangay_id'] = (int) $_GET['barangay_id'];
        }

        if ($where) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }
        $sql .= ' ORDER BY r.created_at DESC';

        $stmt = $conn->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        if ($id > 0) {
            if (!$rows) {
                json_error('Power outage report not found.', 404);
            }
            $historyStmt = $conn->prepare(
                'SELECT rs.id, rs.previous_status, rs.new_status, rs.remarks, rs.created_at, u.full_name AS admin_name
                 FROM report_status rs
                 INNER JOIN users u ON u.id = rs.admin_id
                 WHERE rs.report_id = :rid
                 ORDER BY rs.created_at DESC'
            );
            $historyStmt->execute([':rid' => $id]);
            $report = $rows[0];
            $report['history'] = $historyStmt->fetchAll();
            json_response(['success' => true, 'data' => $report]);
        }

        json_response(['success' => true, 'data' => $rows]);
    }

    if ($method === 'POST') {
        $resident = api_require_role('resident');
        $body = read_json_body();
        api_verify_csrf($body);

        $barangayId = (int) ($body['barangay_id'] ?? 0);
        $location = clean_string($body['location'] ?? '', 200);
        $description = clean_string($body['description'] ?? '', 3000);
        $observedRaw = trim((string) ($body['observed_datetime'] ?? ''));
        $observedDatetime = $observedRaw === ''
            ? date('Y-m-d H:i:s')
            : validate_datetime($observedRaw);

        $errors = [];
        if ($barangayId <= 0) {
            $errors['barangay_id'] = 'Select the affected barangay.';
        }
        if (mb_strlen($location) < 3) {
            $errors['location'] = 'Provide the specific street, purok, or landmark.';
        }
        if (mb_strlen($description) < 10) {
            $errors['description'] = 'Please describe the power outage in at least 10 characters.';
        }
        if ($observedDatetime === null) {
            $errors['observed_datetime'] = 'Provide a valid date and time observed.';
        }

        if ($errors) {
            json_error('Please complete all required power outage report fields.', 400, $errors);
        }

        $brgyCheck = $conn->prepare('SELECT id, barangay_name FROM barangays WHERE id = :id LIMIT 1');
        $brgyCheck->execute([':id' => $barangayId]);
        $barangay = $brgyCheck->fetch();
        if (!$barangay) {
            json_error('Selected barangay does not exist.', 404);
        }

        // Always save as 'Pending' — admin verification is required before publishing any announcement.
        $insert = $conn->prepare(
            "INSERT INTO outage_reports (user_id, barangay_id, location, description, observed_datetime, status)
             VALUES (:user_id, :barangay_id, :location, :description, :observed_datetime, 'Pending')"
        );
        $insert->execute([
            ':user_id' => $resident['id'],
            ':barangay_id' => $barangayId,
            ':location' => $location,
            ':description' => $description,
            ':observed_datetime' => $observedDatetime,
        ]);

        json_response([
            'success' => true,
            'message' => 'Power outage report submitted with Pending status. An administrator will review and verify it.',
            'data' => [
                'id' => (int) $conn->lastInsertId(),
                'barangay_id' => $barangayId,
                'barangay_name' => $barangay['barangay_name'],
                'location' => $location,
                'description' => $description,
                'observed_datetime' => $observedDatetime,
                'status' => 'Pending',
            ],
        ], 201);
    }

    if ($method === 'PUT') {
        $admin = api_require_role('admin');
        $body = read_json_body();
        api_verify_csrf($body);

        $id = (int) ($body['id'] ?? ($_GET['id'] ?? 0));
        $newStatus = clean_string($body['status'] ?? '', 20);
        $remarks = clean_string($body['remarks'] ?? '', 1000);

        if ($id <= 0 || !in_array($newStatus, $validStatuses, true)) {
            json_error('Provide a valid report ID and status (Pending, Verified, Rejected, Resolved).', 400);
        }

        $conn->beginTransaction();

        $existingStmt = $conn->prepare('SELECT id, status FROM outage_reports WHERE id = :id LIMIT 1');
        $existingStmt->execute([':id' => $id]);
        $report = $existingStmt->fetch();

        if (!$report) {
            $conn->rollBack();
            json_error('Power outage report not found.', 404);
        }

        $previousStatus = (string) $report['status'];

        $update = $conn->prepare('UPDATE outage_reports SET status = :status WHERE id = :id');
        $update->execute([':status' => $newStatus, ':id' => $id]);

        $log = $conn->prepare(
            'INSERT INTO report_status (report_id, admin_id, previous_status, new_status, remarks)
             VALUES (:report_id, :admin_id, :previous_status, :new_status, :remarks)'
        );
        $log->execute([
            ':report_id' => $id,
            ':admin_id' => $admin['id'],
            ':previous_status' => $previousStatus,
            ':new_status' => $newStatus,
            ':remarks' => $remarks !== '' ? $remarks : null,
        ]);

        $conn->commit();

        json_response([
            'success' => true,
            'message' => 'Power outage report status updated to ' . $newStatus . '.',
            'data' => [
                'id' => $id,
                'previous_status' => $previousStatus,
                'status' => $newStatus,
                'remarks' => $remarks,
            ],
        ]);
    }

    json_error('Method not allowed. Use GET, POST, or PUT.', 405);
} catch (Throwable $e) {
    if (isset($conn) && $conn->inTransaction()) {
        $conn->rollBack();
    }
    error_log('Reports API error: ' . $e->getMessage());
    json_error('Unable to process power outage report request.', 500);
}
