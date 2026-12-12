<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/api.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_error('Method not allowed. Use POST.', 405);
}

$body = read_json_body();
$fullName = clean_string($body['full_name'] ?? '', 120);
$email = strtolower(clean_string($body['email'] ?? '', 160));
$password = (string) ($body['password'] ?? '');
$confirmPassword = $body['confirm_password'] ?? null;
$barangayId = isset($body['barangay_id']) && $body['barangay_id'] !== '' ? (int) $body['barangay_id'] : null;

$errors = [];
if (mb_strlen($fullName) < 2) {
    $errors['full_name'] = 'Full name must be at least 2 characters.';
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $errors['email'] = 'Enter a valid email address.';
}
if (strlen($password) < 8) {
    $errors['password'] = 'Password must be at least 8 characters.';
}
if ($confirmPassword !== null && $password !== (string) $confirmPassword) {
    $errors['confirm_password'] = 'Passwords do not match.';
}

if ($errors) {
    json_error('Please fix the highlighted registration fields.', 400, $errors);
}

try {
    $conn = Database::getInstance()->getConnection();

    $exists = $conn->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
    $exists->execute([':email' => $email]);
    if ($exists->fetch()) {
        json_error('An account with that email already exists.', 409, ['email' => 'Email is already registered.']);
    }

    if ($barangayId !== null) {
        $brgyCheck = $conn->prepare('SELECT id FROM barangays WHERE id = :id LIMIT 1');
        $brgyCheck->execute([':id' => $barangayId]);
        if (!$brgyCheck->fetch()) {
            json_error('Selected barangay does not exist.', 400, ['barangay_id' => 'Invalid barangay.']);
        }
    }

    $conn->beginTransaction();

    // Always force 'resident' role — never trust client-supplied roles.
    $insertUser = $conn->prepare(
        "INSERT INTO users (full_name, email, password, role)
         VALUES (:full_name, :email, :password, 'resident')"
    );
    $insertUser->execute([
        ':full_name' => $fullName,
        ':email' => $email,
        ':password' => password_hash($password, PASSWORD_BCRYPT),
    ]);
    $userId = (int) $conn->lastInsertId();

    if ($barangayId !== null) {
        $insertSub = $conn->prepare(
            'INSERT INTO subscriptions (user_id, barangay_id) VALUES (:user_id, :barangay_id)'
        );
        $insertSub->execute([
            ':user_id' => $userId,
            ':barangay_id' => $barangayId,
        ]);
    }

    $conn->commit();

    $newUser = [
        'id' => $userId,
        'full_name' => $fullName,
        'email' => $email,
        'role' => 'resident',
    ];
    login_user($newUser);

    json_response([
        'success' => true,
        'message' => 'Account created successfully.',
        'user' => current_user(),
        'csrf_token' => csrf_token(),
        'redirect' => dashboard_url_for_role('resident'),
    ], 201);
} catch (Throwable $e) {
    if (isset($conn) && $conn->inTransaction()) {
        $conn->rollBack();
    }
    error_log('Register error: ' . $e->getMessage());
    json_error('Unable to complete registration. Please try again.', 500);
}
