<?php
require_once '../includes/auth.php';
require_role('owner');
$uid = (int)$_SESSION['user_id'];
$page_title = 'Owner dashboard';

$total   = db_count($pdo, "SELECT COUNT(*) FROM properties WHERE owner_id = ? AND listing_status <> 'removed'", [$uid]);
$pending = db_count($pdo, "SELECT COUNT(*) FROM properties WHERE owner_id = ? AND listing_status = 'pending'", [$uid]);
$approved= db_count($pdo, "SELECT COUNT(*) FROM properties WHERE owner_id = ? AND listing_status = 'approved'", [$uid]);
$req     = db_count($pdo, "SELECT COUNT(*) FROM bookings b JOIN properties p ON p.property_id = b.property_id WHERE p.owner_id = ? AND b.booking_status = 'pending'", [$uid]);
$upcoming= db_count($pdo, "SELECT COUNT(*) FROM bookings b JOIN properties p ON p.property_id = b.property_id WHERE p.owner_id = ? AND b.booking_status = 'confirmed' AND b.check_out_date >= ?", [$uid, date('Y-m-d')]);
$noreply = db_count($pdo, "SELECT COUNT(*) FROM reviews rv JOIN properties p ON p.property_id = rv.property_id WHERE p.owner_id = ? AND rv.review_status = 'visible' AND rv.owner_reply IS NULL", [$uid]);
require_once '../includes/header.php';
?>
<h1 class="h3 mb-4">Owner dashboard</h1>
<div class="row g-3 mb-4">
  <div class="col-6 col-lg-3"><div class="card"><div class="card-body"><div class="text-muted small">My properties</div><div class="stat-number"><?= $total ?></div></div></div></div>
  <div class="col-6 col-lg-3"><div class="card"><div class="card-body"><div class="text-muted small">Approved</div><div class="stat-number"><?= $approved ?></div></div></div></div>
  <div class="col-6 col-lg-3"><div class="card"><div class="card-body"><div class="text-muted small">Pending booking requests</div><div class="stat-number"><?= $req ?></div></div></div></div>
  <div class="col-6 col-lg-3"><div class="card"><div class="card-body"><div class="text-muted small">Confirmed, current and upcoming</div><div class="stat-number"><?= $upcoming ?></div></div></div></div>
  <div class="col-6 col-lg-3"><div class="card"><div class="card-body"><div class="text-muted small">Reviews waiting for a reply</div><div class="stat-number"><?= $noreply ?></div></div></div></div>
</div>
<?php if ($pending > 0): ?><div class="alert alert-warning">You have <?= $pending ?> property(ies) waiting for admin approval.</div><?php endif; ?>
<div class="d-flex flex-wrap gap-2">
  <a class="btn btn-primary" href="<?= BASE_URL ?>owner/bookings.php?tab=pending">View booking requests</a>
  <a class="btn btn-outline-primary" href="<?= BASE_URL ?>owner/reviews.php">Guest reviews</a>
  <a class="btn btn-outline-primary" href="<?= BASE_URL ?>owner/add_property.php">Add property</a>
  <a class="btn btn-outline-primary" href="<?= BASE_URL ?>owner/properties.php">Manage properties and rooms</a>
</div>
<p class="text-muted small mt-3">Reports and messages will be added in later steps.</p>
<?php require_once '../includes/footer.php'; ?>