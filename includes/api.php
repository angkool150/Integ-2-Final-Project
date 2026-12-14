<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/functions.php';

/**
 * Shared JSON REST API response, parsing, validation, and guard helpers.
 */

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function json_response(array $payload, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function json_error(string $message, int $status = 400, array $errors = []): never
{
    $payload = ['success' => false, 'message' => $message];
    if ($errors) {
        $payload['errors'] = $errors;
    }
    json_response($payload, $status);
}

function read_json_body(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return $_POST ?: [];
    }
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        json_error('Invalid JSON request payload.', 400);
    }
    return $decoded;
}

function api_require_auth(): array
{
    $user = current_user();
    if ($user === null) {
        json_error('Authentication required. Please sign in.', 401);
    }
    return $user;
}

function api_require_role(string $role): array
{
    $user = api_require_auth();
    if ($user['role'] !== $role) {
        json_error('Forbidden: insufficient permissions.', 403);
    }
    return $user;
}

function api_verify_csrf(array $body = []): void
{
    $token = $_SERVER['HTTP_X_CSRF_TOKEN']
        ?? ($body['csrf_token'] ?? ($_POST['csrf_token'] ?? null));
    if (!verify_csrf_token(is_string($token) ? $token : null)) {
        json_error('Invalid or missing CSRF token. Refresh the page and try again.', 403);
    }
}

function escape_like(string $value): string
{
    return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
}

function validate_datetime(string $value): ?string
{
    $normalized = str_replace('T', ' ', trim($value));
    if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $normalized)) {
        $normalized .= ':00';
    }
    $dt = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $normalized);
    if (!$dt || $dt->format('Y-m-d H:i:s') !== $normalized) {
        return null;
    }
    return $normalized;
}
