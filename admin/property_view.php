<?php
require_once '../includes/auth.php';
require_once '../includes/lists.php';
require_role('admin');
$pid = (int)($_GET['id'] ?? $_POST['id'] ?? 0);

$st = $pdo->prepare("SELECT p.*, u.full_name AS owner_name, u.email AS owner_email, u.phone AS owner_phone
                     FROM properties p JOIN users u ON u.user_id = p.owner_id
                     WHERE p.property_id = ? AND p.listing_status <> 'removed'");
$st->execute([$pid]);
$prop = $st->fetch();
if (!$prop) { set_flash('danger', 'Property not found.'); redirect('admin/properties.php'); }

$st = $pdo->prepare('SELECT * FROM room_types WHERE property_id = ? ORDER BY price_per_night');
$st->execute([$pid]); $rooms = $st->fetchAll();
$st = $pdo->prepare('SELECT * FROM property_images WHERE property_id = ? ORDER BY image_id');
$st->execute([$pid]); $images = $st->fetchAll();
$st = $pdo->prepare('SELECT f.facility_name FROM property_facilities pf JOIN facilities f ON f.facility_id = pf.facility_id
                     WHERE pf.property_id = ? ORDER BY f.facility_name');
$st->execute([$pid]); $facilities = $st->fetchAll(PDO::FETCH_COLUMN);

function set_listing($pdo, $pid, $status, $note) {
    $pdo->prepare('UPDATE properties SET listing_status = ?, admin_note = ? WHERE property_id = ?')->execute([$status, $note, $pid]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $back = 'admin/property_view.php?id=' . $pid;
    if (!csrf_check()) { set_flash('danger', 'Invalid request. Please try again.'); redirect($back); }
    $action = $_POST['action'] ?? '';
    $note = trim($_POST['note'] ?? '');
    $from = $prop['listing_status'];
    $oid = (int)$prop['owner_id'];
    $nm = $prop['name'];
    $note_ok = mb_strlen($note) >= 5 && mb_strlen($note) <= 200;

    if ($action === 'approve' && $from === 'pending') {
        if (!$rooms) { set_flash('warning', 'Cannot approve: the property has no room types.'); }
        elseif (!$images) { set_flash('warning', 'Cannot approve: the property has no photos.'); }
        else {
            set_listing($pdo, $pid, 'approved', null);
            add_notification($pdo, $oid, "Your property \"$nm\" has been approved and is now visible to travellers.", 'owner/properties.php');
            set_flash('success', 'Property approved. It is now public.');
        }
    } elseif ($action === 'reject' && $from === 'pending') {
        if (!$note_ok) { set_flash('danger', 'Write a reason of 5 to 200 characters.'); }
        else {
            set_listing($pdo, $pid, 'rejected', $note);
            add_notification($pdo, $oid, "Your property \"$nm\" was rejected: $note. Edit it and it will be reviewed again.", 'owner/properties.php');
            set_flash('success', 'Property rejected and the owner has been notified.');
        }
    } elseif ($action === 'suspend' && $from === 'approved') {
        if (!$note_ok) { set_flash('danger', 'Write a reason of 5 to 200 characters.'); }
        else {
            set_listing($pdo, $pid, 'suspended', $note);
            add_notification($pdo, $oid, "Your property \"$nm\" has been suspended: $note", 'owner/properties.php');
            set_flash('success', 'Property suspended. It is no longer public.');
        }
    } elseif ($action === 'reinstate' && $from === 'suspended') {
        set_listing($pdo, $pid, 'approved', null);
        add_notification($pdo, $oid, "Your property \"$nm\" is active again.", 'owner/properties.php');
        set_flash('success', 'Property reinstated.');
    } else {
        set_flash('danger', 'That action is not allowed for the current status.');
    }
    redirect($back);
}

$badge = ['pending'=>'warning','approved'=>'success','rejected'=>'danger','suspended'=>'dark'];
$page_title = 'Review: ' . $prop['name'];
require_once '../includes/header.php';
?>
<a href="<?= BASE_URL ?>admin/properties.php" class="small">&larr; Back to properties</a>
<div class="d-flex flex-wrap align-items-center gap-2 my-2">
  <h1 class="h3 mb-0"><?= e($prop['name']) ?></h1>
  <span class="badge text-bg-<?= $badge[$prop['listing_status']] ?>"><?= e(ucfirst($prop['listing_status'])) ?></span>
</div>
<?php if ($prop['admin_note']): ?><div class="alert alert-secondary py-2">Admin note: <?= e($prop['admin_note']) ?></div><?php endif; ?>

<div class="card mb-3"><div class="card-body">
  <div class="row">
    <div class="col-md-6"><strong>Owner:</strong> <?= e($prop['owner_name']) ?><br>
      <?= e($prop['owner_email']) ?> | <?= e($prop['owner_phone']) ?></div>
    <div class="col-md-6"><strong><?= e($PROPERTY_TYPES[$prop['property_type']]) ?></strong> in <?= e($prop['district']) ?><br>
      <?= e($prop['address']) ?></div>
  </div>
  <?php if ($prop['checkin_time'] || $prop['checkout_time']): ?>
    <div class="small text-muted mt-2">Check-in: <?= e($prop['checkin_time'] ? substr($prop['checkin_time'], 0, 5) : '-') ?> | Check-out: <?= e($prop['checkout_time'] ? substr($prop['checkout_time'], 0, 5) : '-') ?></div>
  <?php endif; ?>
</div></div>

<div class="card mb-3"><div class="card-body">
  <h2 class="h5">Photos (<?= count($images) ?>)</h2>
  <div class="row g-2">
    <?php foreach ($images as $im): ?>
      <div class="col-6 col-md-3">
        <img src="<?= BASE_URL . e($im['image_path']) ?>" class="gallery-thumb rounded" alt="Property photo">
        <?php if ($im['image_path'] === $prop['main_image']): ?><div class="small text-muted">Building photo</div><?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div>
</div></div>

<div class="card mb-3"><div class="card-body">
  <h2 class="h5">Description</h2><p><?= nl2br(e($prop['description'])) ?></p>
  <h2 class="h5">Surroundings</h2><p><?= $prop['surroundings'] ? nl2br(e($prop['surroundings'])) : '<span class="text-muted">Not provided</span>' ?></p>
  <h2 class="h5">Facilities</h2>
  <?php if ($facilities): foreach ($facilities as $f): ?><span class="badge text-bg-light border me-1"><?= e($f) ?></span><?php endforeach;
  else: ?><span class="text-muted">None selected</span><?php endif; ?>
</div></div>

<div class="card mb-3"><div class="card-body">
  <h2 class="h5">Room types (<?= count($rooms) ?>)</h2>
  <?php if (!$rooms): ?><div class="alert alert-warning py-2 mb-0">No room types. The property cannot be approved yet.</div><?php else: ?>
  <div class="table-responsive"><table class="table table-sm table-bordered mb-0">
    <thead class="table-light"><tr><th>Room type</th><th>Beds</th><th>Price / night</th><th>Rooms</th><th>Max per room</th><th>Status</th></tr></thead>
    <?php foreach ($rooms as $r): ?>
      <tr><td><?= e($r['type_name']) ?></td><td><?= e($r['bed_info'] ?? '-') ?></td><td>LKR <?= number_format((float)$r['price_per_night'], 2) ?></td>
          <td><?= (int)$r['total_rooms'] ?></td><td><?= (int)$r['max_adults'] ?> adults, <?= (int)$r['max_children'] ?> children</td>
          <td><?= e($r['room_status'] === 'available' ? 'Available' : 'Sold out') ?></td></tr>
    <?php endforeach; ?>
  </table></div>
  <?php endif; ?>
</div></div>

<div class="card mb-4"><div class="card-body">
  <h2 class="h5">Decision</h2>
  <?php if ($prop['listing_status'] === 'pending'): ?>
    <form method="post" class="mb-3">
      <?= csrf_field() ?><input type="hidden" name="id" value="<?= $pid ?>"><input type="hidden" name="action" value="approve">
      <button class="btn btn-success">Approve property</button>
    </form>
    <form method="post">
      <?= csrf_field() ?><input type="hidden" name="id" value="<?= $pid ?>"><input type="hidden" name="action" value="reject">
      <label class="form-label" for="note_r">Reason for rejection (sent to the owner)</label>
      <textarea class="form-control mb-2" id="note_r" name="note" rows="2" maxlength="200" required></textarea>
      <button class="btn btn-outline-danger">Reject property</button>
    </form>
  <?php elseif ($prop['listing_status'] === 'approved'): ?>
    <form method="post">
      <?= csrf_field() ?><input type="hidden" name="id" value="<?= $pid ?>"><input type="hidden" name="action" value="suspend">
      <label class="form-label" for="note_s">Reason for suspension (sent to the owner)</label>
      <textarea class="form-control mb-2" id="note_s" name="note" rows="2" maxlength="200" required></textarea>
      <button class="btn btn-outline-warning" onclick="return confirm('Suspend this property?');">Suspend property</button>
    </form>
  <?php elseif ($prop['listing_status'] === 'suspended'): ?>
    <form method="post">
      <?= csrf_field() ?><input type="hidden" name="id" value="<?= $pid ?>"><input type="hidden" name="action" value="reinstate">
      <button class="btn btn-success">Reinstate property</button>
    </form>
  <?php else: ?>
    <p class="mb-0 text-muted">Rejected. The owner must edit the property, which sends it back to pending.</p>
  <?php endif; ?>
</div></div>
<?php require_once '../includes/footer.php'; ?>