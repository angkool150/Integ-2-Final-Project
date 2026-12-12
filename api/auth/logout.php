<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/api.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_error('Method not allowed. Use POST.', 405);
}

$body = read_json_body();
api_verify_csrf($body);

logout_user();

json_response([
    'success' => true,
    'message' => 'Signed out successfully.',
    'redirect' => base_url('login.php'),
]);
