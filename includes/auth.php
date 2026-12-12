<?php
declare(strict_types=1);

require_once __DIR__ . '/security.php';
require_once __DIR__ . '/../config/Database.php';

/**
 * Session-based authentication and role-based access control.
 */

function current_user(): ?array
{
    init_session();
    if (empty($_SESSION['user']['id'])) {
        return null;
    }
    return $_SESSION['user'];
}

function is_logged_in(): bool
{
    return current_user() !== null;
}

function is_admin(): bool
{
    $user = current_user();
    return $user !== null && $user['role'] === 'admin';
}

function is_resident(): bool
{
    $user = current_user();
    return $user !== null && $user['role'] === 'resident';
}

function login_user(array $user): void
{
    init_session();
    session_regenerate_id(true);
    $_SESSION['user'] = [
        'id' => (int) $user['id'],
        'full_name' => (string) $user['full_name'],
        'email' => (string) $user['email'],
        'role' => (string) $user['role'],
    ];
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function refresh_session_user(array $fields): void
{
    init_session();
    if (!empty($_SESSION['user'])) {
        foreach (['full_name', 'email'] as $key) {
            if (isset($fields[$key])) {
                $_SESSION['user'][$key] = (string) $fields[$key];
            }
        }
    }
}

function logout_user(): void
{
    init_session();
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }
    session_destroy();
}

function dashboard_url_for_role(string $role): string
{
    return $role === 'admin'
        ? base_url('admin/dashboard.php')
        : base_url('resident/dashboard.php');
}

function require_login(): array
{
    $user = current_user();
    if ($user === null) {
        header('Location: ' . base_url('login.php'));
        exit;
    }
    return $user;
}

function require_role(string $role): array
{
    $user = require_login();
    if ($user['role'] !== $role) {
        header('Location: ' . dashboard_url_for_role($user['role']));
        exit;
    }
    return $user;
}

function require_guest(): void
{
    $user = current_user();
    if ($user !== null) {
        header('Location: ' . dashboard_url_for_role($user['role']));
        exit;
    }
}

const LOGIN_MAX_ATTEMPTS = 5;
const LOGIN_LOCKOUT_SECONDS = 60;

// shortcut: session-scoped rate limit resets if cookies are cleared; swap to DB/IP store for multi-session enforcement.
function login_rate_limit_remaining(): int
{
    init_session();
    $state = $_SESSION['login_rate_limit'] ?? null;
    if (!is_array($state) || !isset($state['locked_until'])) {
        return 0;
    }
    $remaining = (int) $state['locked_until'] - time();
    if ($remaining <= 0) {
        unset($_SESSION['login_rate_limit']);
        return 0;
    }
    return $remaining;
}

function login_rate_limit_record_failure(): array
{
    init_session();
    $attempts = (int) ($_SESSION['login_rate_limit']['attempts'] ?? 0) + 1;
    if ($attempts >= LOGIN_MAX_ATTEMPTS) {
        $_SESSION['login_rate_limit'] = [
            'attempts' => LOGIN_MAX_ATTEMPTS,
            'locked_until' => time() + LOGIN_LOCKOUT_SECONDS,
        ];
        return [
            'attempts' => LOGIN_MAX_ATTEMPTS,
            'remaining_attempts' => 0,
            'retry_after' => LOGIN_LOCKOUT_SECONDS,
        ];
    }

    $_SESSION['login_rate_limit'] = ['attempts' => $attempts];
    return [
        'attempts' => $attempts,
        'remaining_attempts' => LOGIN_MAX_ATTEMPTS - $attempts,
        'retry_after' => 0,
    ];
}

function login_rate_limit_reset(): void
{
    init_session();
    unset($_SESSION['login_rate_limit']);
}
