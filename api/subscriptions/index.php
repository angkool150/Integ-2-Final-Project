<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/api.php';

$method = $_SERVER['REQUEST_METHOD'];
$user = api_require_auth();

try {
    $conn = Database::getInstance()->getConnection();
    if ($method === 'GET') {
        if ($user['role'] === 'admin') {
            $sql = 'SELECT s.id, s.user_id, s.barangay_id, s.subscribed_at, u.full_name, u.email, b.barangay_name
                    FROM subscriptions s
                    INNER JOIN users u ON u.id = s.user_id
                    INNER JOIN barangays b ON b.id = s.barangay_id';
            $params = [];
            if (!empty($_GET['barangay_id'])) {
                $sql .= ' WHERE s.barangay_id = :barangay_id';
                $params[':barangay_id'] = (int) $_GET['barangay_id'];
            }
            $sql .= ' ORDER BY s.subscribed_at DESC';
            $stmt = $conn->prepare($sql);
            $stmt->execute($params);
            json_response(['success' => true, 'data' => $stmt->fetchAll()]);
        }

        $sub = get_user_subscription((int) $user['id']);
        json_response([
            'success' => true,
            'data' => $sub,
        ]);
    }

    if ($method === 'POST') {
        api_require_role('resident');
        $body = read_json_body();
        api_verify_csrf($body);

        $barangayId = (int) ($body['barangay_id'] ?? 0);
        if ($barangayId <= 0) {
            json_error('Please select a valid barangay.', 400);
        }

        $brgyStmt = $conn->prepare('SELECT id, barangay_name FROM barangays WHERE id = :id LIMIT 1');
        $brgyStmt->execute([':id' => $barangayId]);
        $barangay = $brgyStmt->fetch();
        if (!$barangay) {
            json_error('Selected barangay does not exist.', 404);
        }

        // Prevent duplicate subscription to the exact same barangay.
        $dup = $conn->prepare('SELECT id FROM subscriptions WHERE user_id = :uid AND barangay_id = :bid LIMIT 1');
        $dup->execute([':uid' => $user['id'], ':bid' => $barangayId]);
        if ($dup->fetch()) {
            json_error('You are already subscribed to ' . $barangay['barangay_name'] . '.', 409);
        }

        // Keep one active barangay subscription per resident when switching barangays.
        $conn->beginTransaction();
        $clear = $conn->prepare('DELETE FROM subscriptions WHERE user_id = :uid');
        $clear->execute([':uid' => $user['id']]);

        $insert = $conn->prepare('INSERT INTO subscriptions (user_id, barangay_id) VALUES (:uid, :bid)');
        $insert->execute([':uid' => $user['id'], ':bid' => $barangayId]);
        $subId = (int) $conn->lastInsertId();
        $conn->commit();

        json_response([
            'success' => true,
            'message' => 'Subscribed to ' . $barangay['barangay_name'] . '.',
            'data' => [
                'id' => $subId,
                'user_id' => $user['id'],
                'barangay_id' => $barangayId,
                'barangay_name' => $barangay['barangay_name'],
            ],
        ], 201);
    }

    if ($method === 'DELETE') {
        api_require_role('resident');
        $body = read_json_body();
        api_verify_csrf($body);

        $subId = (int) ($_GET['id'] ?? ($body['id'] ?? 0));
        $barangayId = (int) ($_GET['barangay_id'] ?? ($body['barangay_id'] ?? 0));

        // Always scope deletion to the authenticated resident's own subscriptions.
        if ($subId > 0) {
            $stmt = $conn->prepare('DELETE FROM subscriptions WHERE id = :id AND user_id = :uid');
            $stmt->execute([':id' => $subId, ':uid' => $user['id']]);
        } elseif ($barangayId > 0) {
            $stmt = $conn->prepare('DELETE FROM subscriptions WHERE barangay_id = :bid AND user_id = :uid');
            $stmt->execute([':bid' => $barangayId, ':uid' => $user['id']]);
        } else {
            $stmt = $conn->prepare('DELETE FROM subscriptions WHERE user_id = :uid');
            $stmt->execute([':uid' => $user['id']]);
        }

        if ($stmt->rowCount() === 0) {
            json_error('No active subscription found to remove.', 404);
        }

        json_response([
            'success' => true,
            'message' => 'Barangay subscription removed.',
        ]);
    }

    json_error('Method not allowed. Use GET, POST, or DELETE.', 405);
} catch (Throwable $e) {
    if (isset($conn) && $conn->inTransaction()) {
        $conn->rollBack();
    }
    error_log('Subscriptions API error: ' . $e->getMessage());
    json_error('Unable to process subscription request.', 500);
}
