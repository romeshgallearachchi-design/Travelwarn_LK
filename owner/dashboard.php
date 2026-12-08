<?php
require_once '../includes/auth.php';
require_role('owner');
$uid = (int)$_SESSION['user_id'];
$page_title = 'Owner dashboard';

$total   = db_count($pdo, "SELECT COUNT(*) FROM properties WHERE owner_id = ? AND listing_status <> 'removed'", [$uid]);
$pending = db_count($pdo, "SELECT COUNT(*) FROM properties WHERE owner_id = ? AND listing_status = 'pending'", [$uid]);
$approved= db_count($pdo, "SELECT COUNT(*) FROM properties WHERE owner_id = ? AND listing_status = 'approved'", [$uid]);
require_once '../includes/header.php';
?>
<h1 class="h3 mb-4">Owner dashboard</h1>
<div class="row g-3 mb-4">
  <div class="col-md-4"><div class="card"><div class="card-body"><div class="text-muted small">My properties</div><div class="stat-number"><?= $total ?></div></div></div></div>
  <div class="col-md-4"><div class="card"><div class="card-body"><div class="text-muted small">Approved</div><div class="stat-number"><?= $approved ?></div></div></div></div>
  <div class="col-md-4"><div class="card"><div class="card-body"><div class="text-muted small">Waiting for approval</div><div class="stat-number"><?= $pending ?></div></div></div></div>
</div>
<div class="d-flex flex-wrap gap-2">
  <a class="btn btn-primary" href="<?= BASE_URL ?>owner/add_property.php">Add property</a>
  <a class="btn btn-outline-primary" href="<?= BASE_URL ?>owner/properties.php">Manage properties and rooms</a>
</div>
<p class="text-muted small mt-3">Bookings, reviews, reports and messages will be added in later steps.</p>
<?php require_once '../includes/footer.php'; ?>