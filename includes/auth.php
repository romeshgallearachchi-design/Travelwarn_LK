<?php
require_once __DIR__ . '/../config/db.php';

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
    session_start();
}
require_once __DIR__ . '/functions.php';

function is_logged_in() { return !empty($_SESSION['user_id']); }

function require_login() {
    global $pdo;
    if (!is_logged_in()) {
        set_flash('warning', 'Please log in to continue.');
        redirect('login.php');
    }
   
    $st = $pdo->prepare('SELECT account_status FROM users WHERE user_id = ?');
    $st->execute([$_SESSION['user_id']]);
    if ($st->fetchColumn() !== 'active') {
        $_SESSION = [];
        session_destroy();
        session_start();
        set_flash('danger', 'Your account is not active. Please contact the admin.');
        redirect('login.php');
    }
}

function require_role($role) {
    require_login();
    if ($_SESSION['role'] !== $role) {
        set_flash('danger', 'You do not have access to that page.');
        redirect('index.php');
    }
}

require_once __DIR__ . '/booking_functions.php';
run_booking_maintenance($pdo);