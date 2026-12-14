<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/api.php';

$method = $_SERVER['REQUEST_METHOD'];
$user = api_require_auth();

try {
    $conn = Database::getInstance()->getConnection();
    if ($method === 'GET') {
        $stmt = $conn->prepare('SELECT id, full_name, email, role, created_at FROM users WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $user['id']]);
        $account = $stmt->fetch();

        if (!$account) {
            json_error('Account not found.', 404);
        }

        $subscription = $account['role'] === 'resident' ? get_user_subscription((int) $account['id']) : null;

        json_response([
            'success' => true,
            'data' => $account,
            'subscription' => $subscription,
            'csrf_token' => csrf_token(),
        ]);
    }

    if ($method === 'PUT') {
        $body = read_json_body();
        api_verify_csrf($body);

        // Explicitly reject role escalation attempts.
        if (isset($body['role']) && $body['role'] !== $user['role']) {
            json_error('Changing account role is not permitted.', 403);
        }

        $action = clean_string($body['action'] ?? 'profile', 30);

        if ($action === 'password') {
            $currentPassword = (string) ($body['current_password'] ?? '');
            $newPassword = (string) ($body['new_password'] ?? '');

            if ($currentPassword === '' || strlen($newPassword) < 8) {
                json_error('Provide your current password and a new password of at least 8 characters.', 400);
            }
            if (array_key_exists('confirm_password', $body) && $newPassword !== (string) $body['confirm_password']) {
                json_error('New passwords do not match.', 400);
            }

            $stmt = $conn->prepare('SELECT password FROM users WHERE id = :id LIMIT 1');
            $stmt->execute([':id' => $user['id']]);
            $hash = (string) $stmt->fetchColumn();

            if (!password_verify($currentPassword, $hash)) {
                json_error('Current password is incorrect.', 400);
            }

            $update = $conn->prepare('UPDATE users SET password = :password WHERE id = :id');
            $update->execute([
                ':password' => password_hash($newPassword, PASSWORD_BCRYPT),
                ':id' => $user['id'],
            ]);

            json_response([
                'success' => true,
                'message' => 'Password updated successfully.',
            ]);
        }

        $fullName = clean_string($body['full_name'] ?? '', 120);
        $email = strtolower(clean_string($body['email'] ?? '', 160));

        if (mb_strlen($fullName) < 2) {
            json_error('Full name must be at least 2 characters.', 400);
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            json_error('Enter a valid email address.', 400);
        }

        $dup = $conn->prepare('SELECT id FROM users WHERE email = :email AND id <> :id LIMIT 1');
        $dup->execute([':email' => $email, ':id' => $user['id']]);
        if ($dup->fetch()) {
            json_error('That email address is already in use.', 409);
        }

        $update = $conn->prepare('UPDATE users SET full_name = :full_name, email = :email WHERE id = :id');
        $update->execute([
            ':full_name' => $fullName,
            ':email' => $email,
            ':id' => $user['id'],
        ]);

        refresh_session_user(['full_name' => $fullName, 'email' => $email]);
        if (get_remembered_email() !== '') {
            set_remember_email_cookie($email);
        }

        json_response([
            'success' => true,
            'message' => 'Profile updated successfully.',
            'user' => current_user(),
        ]);
    }

    json_error('Method not allowed. Use GET or PUT.', 405);
} catch (Throwable $e) {
    error_log('Profile API error: ' . $e->getMessage());
    json_error('Failed to process profile request.', 500);
}
