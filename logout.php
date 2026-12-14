<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf_token($_POST['csrf_token'] ?? null)) {
    logout_user();
    header('Location: ' . base_url('login.php'));
    exit;
}

$user = current_user();
header('Location: ' . ($user ? dashboard_url_for_role($user['role']) : base_url('login.php')));
exit;
