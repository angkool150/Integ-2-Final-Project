<?php

declare(strict_types=1);

date_default_timezone_set('Asia/Manila');

/**
 * Security, session initialization, CSRF protection, and escaping utilities.
 */

function init_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? null) === '443');

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    if (isset($_COOKIE['ABISO_SESSID']) && !headers_sent()) {
        foreach ([base_url() . '/', '/'] as $legacyPath) {
            setcookie('ABISO_SESSID', '', time() - 42000, $legacyPath, '', $isHttps, true);
        }
    }

    session_name('ABISO_SESSION');
    session_start();
}

/**
 * Auto-detect base URL path so the app works under /Integ-2-Final-Project, /ABISO, or /.
 */
function base_url(string $path = ''): string
{
    static $base = null;
    if ($base === null) {
        $docRoot = str_replace('\\', '/', realpath((string) ($_SERVER['DOCUMENT_ROOT'] ?? '')) ?: '');
        $appRoot = str_replace('\\', '/', realpath(__DIR__ . '/..') ?: '');
        if ($docRoot !== '' && str_starts_with(strtolower($appRoot), strtolower($docRoot))) {
            $relative = substr($appRoot, strlen($docRoot));
            $base = rtrim($relative, '/');
        } else {
            $base = '';
        }
    }

    if ($path === '') {
        return $base;
    }
    return $base . '/' . ltrim($path, '/');
}

function csrf_token(): string
{
    init_session();
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verify_csrf_token(?string $token): bool
{
    init_session();
    if (empty($_SESSION['csrf_token']) || !is_string($token) || $token === '') {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function e(mixed $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function clean_string(mixed $value, int $maxLength = 255): string
{
    $str = trim((string) ($value ?? ''));
    if (mb_strlen($str) > $maxLength) {
        $str = mb_substr($str, 0, $maxLength);
    }
    return $str;
}

const REMEMBER_EMAIL_COOKIE = 'abiso_remember_email';

function is_https_request(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? null) === '443');
}

function set_remember_email_cookie(?string $email): void
{
    if (headers_sent()) {
        return;
    }

    $valid = ($email !== null && filter_var($email, FILTER_VALIDATE_EMAIL)) ? $email : '';
    setcookie(REMEMBER_EMAIL_COOKIE, $valid, [
        'expires' => $valid !== '' ? time() + (60 * 60 * 24 * 30) : time() - 3600,
        'path' => '/',
        'domain' => '',
        'secure' => is_https_request(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

function get_remembered_email(): string
{
    $raw = strtolower(clean_string($_COOKIE[REMEMBER_EMAIL_COOKIE] ?? '', 160));
    return filter_var($raw, FILTER_VALIDATE_EMAIL) ? $raw : '';
}

function set_security_headers(): void
{
    if (headers_sent()) {
        return;
    }
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
}

init_session();
set_security_headers();
