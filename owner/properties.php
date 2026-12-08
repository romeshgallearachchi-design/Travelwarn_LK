<?php
require_once '../includes/auth.php';
require_once '../includes/lists.php';
require_role('owner');
$uid = (int)$_SESSION['user_id'];

$st = $pdo->prepare("SELECT p.*, (SELECT COUNT(*) FROM room_types r WHERE r.property_id = p.property_id) AS room_count
                     FROM properties p WHERE p.owner_id = ? AND p.listing_status <> 'removed' ORDER BY p.created_at DESC");
$st->execute([$uid]);
$props = $st->fetchAll();
$badge = ['pending'=>['warning','Waiting for approval'], 'approved'=>['success','Approved'],
          'rejected'=>['danger','Rejected'], 'suspended'=>['dark','Suspended']];

$page_title = 'My properties';
require_once '../includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3">
  <h1 class="h3 mb-0">My properties</h1>
  <a class="btn btn-primary" href="<?= BASE_URL ?>owner/add_property.php">Add property</a>
</div>

<?php if (!$props): ?>
  <div class="alert alert-info">You have not added any property yet.</div>
<?php endif; ?>

<?php foreach ($props as $pr): $b = $badge[$pr['listing_status']]; ?>
  <div class="card mb-3"><div class="card-body">
    <div class="row g-3 align-items-center">
      <div class="col-md-2">
        <?php if ($pr['main_image']): ?>
          <img src="<?= BASE_URL . e($pr['main_image']) ?>" class="img-fluid rounded gallery-thumb" alt="Building photo">
        <?php endif; ?>
      </div>
      <div class="col-md-7">
        <h2 class="h5 mb-1"><?= e($pr['name']) ?></h2>
        <div class="small text-muted mb-2"><?= e($PROPERTY_TYPES[$pr['property_type']]) ?> in <?= e($pr['district']) ?></div>
        <span class="badge text-bg-<?= $b[0] ?>"><?= e($b[1]) ?></span>
        <?php if ($pr['open_status'] === 'temporarily_closed'): ?><span class="badge text-bg-secondary">Temporarily closed</span><?php endif; ?>
        <span class="badge text-bg-light border"><?= (int)$pr['room_count'] ?> room type(s)</span>
        <?php if ($pr['admin_note'] && in_array($pr['listing_status'], ['rejected','suspended'], true)): ?>
          <div class="small text-danger mt-2">Admin note: <?= e($pr['admin_note']) ?></div>
        <?php endif; ?>
        <?php if ((int)$pr['room_count'] === 0): ?>
          <div class="small text-warning-emphasis mt-2">Add at least one room type so travellers can book.</div>
        <?php endif; ?>
      </div>
      <div class="col-md-3 d-grid gap-2">
        <a class="btn btn-outline-primary btn-sm" href="<?= BASE_URL ?>owner/rooms.php?property_id=<?= (int)$pr['property_id'] ?>">Rooms and availability</a>
        <a class="btn btn-outline-secondary btn-sm" href="<?= BASE_URL ?>owner/edit_property.php?id=<?= (int)$pr['property_id'] ?>">Edit details</a>
      </div>
    </div>
  </div></div>
<?php endforeach; ?>
<?php require_once '../includes/footer.php'; ?>