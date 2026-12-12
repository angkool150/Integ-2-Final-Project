<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (verify_csrf_token($_POST['csrf_token'] ?? null)) {
        logout_user();
    }
} else {
    logout_user();
}

header('Location: ' . base_url('login.php'));
exit;
