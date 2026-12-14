<?php
declare(strict_types=1);

require_once __DIR__ . '/security.php';
require_once __DIR__ . '/../config/Database.php';

/**
 * Session-based authentication and role-based access control.
 */

function current_user(): ?array
{
    static $verifiedId = null;

    init_session();
    if (empty($_SESSION['user']['id'])) {
        return null;
    }

    $uid = (int) $_SESSION['user']['id'];
    if ($verifiedId !== $uid) {
        try {
            $conn = Database::getInstance()->getConnection();
            $stmt = $conn->prepare('SELECT id, full_name, email, role FROM users WHERE id = :id LIMIT 1');
            $stmt->execute([':id' => $uid]);
            $row = $stmt->fetch();
            if (!$row) {
                logout_user();
                return null;
            }
            $_SESSION['user'] = [
                'id' => (int) $row['id'],
                'full_name' => (string) $row['full_name'],
                'email' => (string) $row['email'],
                'role' => (string) $row['role'],
            ];
            $verifiedId = $uid;
        } catch (Throwable $e) {
            error_log('Session verification DB error: ' . $e->getMessage());
        }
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

function login_client_ip(): string
{
    return substr((string) ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'), 0, 45);
}

function login_rate_limit_remaining(): int
{
    $conn = Database::getInstance()->getConnection();
    $stmt = $conn->prepare('SELECT locked_until FROM login_attempts WHERE ip_address = :ip LIMIT 1');
    $stmt->execute([':ip' => login_client_ip()]);
    $lockedUntil = $stmt->fetchColumn();

    if ($lockedUntil === false || $lockedUntil === null) {
        return 0;
    }

    $remaining = (int) $lockedUntil - time();
    if ($remaining <= 0) {
        login_rate_limit_reset();
        return 0;
    }

    return $remaining;
}

function login_rate_limit_record_failure(): array
{
    $conn = Database::getInstance()->getConnection();
    $ip = login_client_ip();

    $stmt = $conn->prepare('SELECT attempts, locked_until FROM login_attempts WHERE ip_address = :ip LIMIT 1');
    $stmt->execute([':ip' => $ip]);
    $row = $stmt->fetch();

    $attempts = ($row && $row['locked_until'] !== null && (int) $row['locked_until'] <= time())
        ? 0
        : (int) ($row['attempts'] ?? 0);

    $attempts++;
    $isLocked = $attempts >= LOGIN_MAX_ATTEMPTS;
    $lockedUntil = $isLocked ? time() + LOGIN_LOCKOUT_SECONDS : null;
    $storedAttempts = $isLocked ? LOGIN_MAX_ATTEMPTS : $attempts;

    $upsert = $conn->prepare(
        'INSERT INTO login_attempts (ip_address, attempts, locked_until)
         VALUES (:ip, :attempts, :locked_until)
         ON DUPLICATE KEY UPDATE attempts = VALUES(attempts), locked_until = VALUES(locked_until)'
    );
    $upsert->execute([
        ':ip' => $ip,
        ':attempts' => $storedAttempts,
        ':locked_until' => $lockedUntil,
    ]);

    if ($isLocked) {
        return [
            'attempts' => LOGIN_MAX_ATTEMPTS,
            'remaining_attempts' => 0,
            'retry_after' => LOGIN_LOCKOUT_SECONDS,
        ];
    }

    return [
        'attempts' => $attempts,
        'remaining_attempts' => LOGIN_MAX_ATTEMPTS - $attempts,
        'retry_after' => 0,
    ];
}

function login_rate_limit_reset(): void
{
    $conn = Database::getInstance()->getConnection();
    $stmt = $conn->prepare('DELETE FROM login_attempts WHERE ip_address = :ip');
    $stmt->execute([':ip' => login_client_ip()]);
}
