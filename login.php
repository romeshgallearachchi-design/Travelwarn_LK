<?php
require_once 'includes/auth.php';

if (is_logged_in()) { redirect(dashboard_path($_SESSION['role'])); }

$next = safe_next($_GET['next'] ?? '');
$next_qs = $next !== '' ? '?next=' . urlencode($next) : '';
$errors = [];
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) {
        $errors[] = 'Invalid request. Please try again.';
    } else {
        $email = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';

        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Enter a valid email address.';
        if ($password === '') $errors[] = 'Enter your password.';

        if (!$errors) {
            $st = $pdo->prepare('SELECT user_id, full_name, password_hash, role, account_status
                                 FROM users WHERE email = ? LIMIT 1');
            $st->execute([$email]);
            $u = $st->fetch();

            if (!$u || $u['account_status'] === 'removed' || !password_verify($password, $u['password_hash'])) {
                $errors[] = 'Incorrect email or password.';
            } elseif ($u['account_status'] === 'suspended') {
                $errors[] = 'Your account is suspended. Please contact the admin.';
            } else {
                session_regenerate_id(true);
                $_SESSION['user_id'] = (int)$u['user_id'];
                $_SESSION['role'] = $u['role'];
                $_SESSION['name'] = $u['full_name'];
                set_flash('success', 'Welcome back, ' . $u['full_name'] . '.');
                if ($u['role'] === 'traveller' && $next !== '') { redirect($next); }
                redirect(dashboard_path($u['role']));
            }
        }
    }
}

$page_title = 'Login';
require_once 'includes/header.php';
?>
<div class="login-box">
    <div class="card shadow-sm">
        <div class="card-body p-4">
            <h1 class="h4 mb-3">Login</h1>
            <?php foreach ($errors as $err): ?>
                <div class="alert alert-danger py-2"><?= e($err) ?></div>
            <?php endforeach; ?>
            <form method="post" novalidate>
                <?= csrf_field() ?>
                <div class="mb-3">
                    <label for="email" class="form-label">Email</label>
                    <input type="email" class="form-control" id="email" name="email" value="<?= e($email) ?>" required>
                </div>
                <div class="mb-3">
                    <label for="password" class="form-label">Password</label>
                    <input type="password" class="form-control" id="password" name="password" required>
                </div>
                <button type="submit" class="btn btn-primary w-100">Login</button>
            </form>
            <hr>
            <p class="small mb-1">New traveller? <a href="<?= BASE_URL ?>register.php<?= e($next_qs) ?>">Create an account</a></p>
            <p class="small mb-0">Own an accommodation? <a href="<?= BASE_URL ?>register_owner.php">Register as an owner</a></p>
        </div>
    </div>
</div>
<?php require_once 'includes/footer.php'; ?>