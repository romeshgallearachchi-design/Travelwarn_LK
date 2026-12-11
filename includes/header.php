<?php require_once __DIR__ . '/auth.php';
$menu = []; $unread = 0;
if (is_logged_in()) {
    $r = $_SESSION['role'];
    $unread = db_count($pdo, 'SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0', [$_SESSION['user_id']]);
    if ($r === 'owner')        $menu = ['owner/dashboard.php' => 'Dashboard', 'owner/properties.php' => 'My properties', 'owner/bookings.php' => 'Bookings', 'owner/reviews.php' => 'Reviews', 'owner/reports.php' => 'Reports'];
    elseif ($r === 'traveller') $menu = ['traveller/bookings.php' => 'My bookings', 'traveller/my_reviews.php' => 'My reviews', 'traveller/reports.php' => 'Reports'];
    else                        $menu = ['admin/dashboard.php' => 'Dashboard'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($page_title ?? 'TravelWarn LK') ?> | TravelWarn LK</title>
    <link rel="stylesheet" href="<?= BASE_URL ?>assets/css/bootstrap.min.css">
    <link rel="stylesheet" href="<?= BASE_URL ?>assets/css/style.css">
</head>
<body>
<nav class="navbar navbar-expand-lg navbar-dark tw-navbar">
    <div class="container">
        <a class="navbar-brand fw-bold" href="<?= BASE_URL ?>index.php">TravelWarn LK</a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse"
                data-bs-target="#mainNav" aria-controls="mainNav" aria-expanded="false" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="mainNav">
            <ul class="navbar-nav me-auto">
                <li class="nav-item"><a class="nav-link" href="<?= BASE_URL ?>index.php">Home</a></li>
                <?php foreach ($menu as $path => $label): ?>
                    <li class="nav-item"><a class="nav-link" href="<?= BASE_URL . e($path) ?>"><?= e($label) ?></a></li>
                <?php endforeach; ?>
                <li class="nav-item"><a class="nav-link" href="<?= BASE_URL ?>user_guide.php">User guide</a></li>
            </ul>
            <ul class="navbar-nav ms-auto align-items-lg-center">
                <?php if (is_logged_in()): ?>
                    <li class="nav-item">
                        <a class="nav-link" href="<?= BASE_URL . e($_SESSION['role']) ?>/notifications.php">
                            Notifications <?php if ($unread > 0): ?><span class="badge text-bg-danger"><?= (int)$unread ?></span><?php endif; ?>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="<?= BASE_URL . dashboard_path($_SESSION['role']) ?>"><?= e($_SESSION['name']) ?> (<?= e($_SESSION['role']) ?>)</a>
                    </li>
                    <li class="nav-item"><a class="btn btn-outline-light ms-lg-2" href="<?= BASE_URL ?>logout.php">Logout</a></li>
                <?php else: ?>
                    <li class="nav-item"><a class="nav-link" href="<?= BASE_URL ?>register_owner.php">List your property</a></li>
                    <li class="nav-item"><a class="btn btn-outline-light ms-lg-2" href="<?= BASE_URL ?>login.php">Login</a></li>
                <?php endif; ?>
            </ul>
        </div>
    </div>
</nav>
<main class="container my-4">
<?php show_flash(); ?>