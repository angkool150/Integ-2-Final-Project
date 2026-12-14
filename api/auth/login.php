<?php

declare(strict_types=1);

require_once __DIR__ . '/../../includes/api.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_error('Method not allowed. Use POST.', 405);
}

$body = read_json_body();
$email = strtolower(clean_string($body['email'] ?? '', 160));
$password = (string) ($body['password'] ?? '');
$rememberEmail = !empty($body['remember_email']);

try {
    $retryAfter = login_rate_limit_remaining();
    if ($retryAfter > 0) {
        header('Retry-After: ' . $retryAfter);
        json_response([
            'success' => false,
            'message' => "Too many failed login attempts. Please wait {$retryAfter} seconds before trying again.",
            'retry_after' => $retryAfter,
        ], 429);
    }

    if ($email === '' || $password === '') {
        json_error('Please enter your email address and password.', 400);
    }

    $user = false;
    if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $conn = Database::getInstance()->getConnection();
        $stmt = $conn->prepare('SELECT id, full_name, email, password, role FROM users WHERE email = :email LIMIT 1');
        $stmt->execute([':email' => $email]);
        $user = $stmt->fetch();
    }

    if (!$user || !password_verify($password, (string) $user['password'])) {
        $state = login_rate_limit_record_failure();
        if ($state['retry_after'] > 0) {
            header('Retry-After: ' . $state['retry_after']);
            json_response([
                'success' => false,
                'message' => "Too many failed login attempts. Please wait {$state['retry_after']} seconds before trying again.",
                'retry_after' => $state['retry_after'],
            ], 429);
        }

        $unit = $state['remaining_attempts'] === 1 ? 'attempt' : 'attempts';
        json_response([
            'success' => false,
            'message' => "Invalid email or password. {$state['remaining_attempts']} {$unit} remaining.",
            'remaining_attempts' => $state['remaining_attempts'],
        ], 401);
    }

    login_rate_limit_reset();
    login_user($user);
    set_remember_email_cookie($rememberEmail ? (string) $user['email'] : null);

    json_response([
        'success' => true,
        'message' => 'Login successful.',
        'user' => current_user(),
        'csrf_token' => csrf_token(),
        'redirect' => dashboard_url_for_role((string) $user['role']),
    ]);
} catch (Throwable $e) {
    error_log('Login error: ' . $e->getMessage());
    json_error('Unable to sign in right now. Please try again.', 500);
}
