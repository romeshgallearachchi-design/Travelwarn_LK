<?php
require_once '../includes/auth.php';
require_role('owner');
function pinv_r($errors, $k) { return isset($errors[$k]) ? ' is-invalid' : ''; }
function pmsg_r($errors, $k) { return isset($errors[$k]) ? '<div class="invalid-feedback">' . e($errors[$k]) . '</div>' : ''; }
$uid = (int)$_SESSION['user_id'];
$pid = (int)($_GET['property_id'] ?? $_POST['property_id'] ?? 0);

$st = $pdo->prepare("SELECT * FROM properties WHERE property_id = ? AND owner_id = ? AND listing_status <> 'removed'");
$st->execute([$pid, $uid]);
$prop = $st->fetch();
if (!$prop) { set_flash('danger', 'Property not found.'); redirect('owner/properties.php'); }

function owned_room($pdo, $rid, $pid) {
    $st = $pdo->prepare('SELECT * FROM room_types WHERE room_type_id = ? AND property_id = ?');
    $st->execute([$rid, $pid]);
    return $st->fetch();
}

$errors = [];
$room = ['room_type_id'=>0, 'type_name'=>'', 'bed_info'=>'', 'price_per_night'=>'', 'total_rooms'=>'', 'max_adults'=>'', 'max_children'=>'0'];
if (!empty($_GET['edit'])) {
    $r = owned_room($pdo, (int)$_GET['edit'], $pid);
    if ($r) $room = $r;
}
$back = 'owner/rooms.php?property_id=' . $pid;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) {
        set_flash('danger', 'Invalid request. Please try again.');
        redirect($back);
    }
    $action = $_POST['action'] ?? '';

    if ($action === 'toggle_open') {
        $new = $prop['open_status'] === 'available' ? 'temporarily_closed' : 'available';
        $pdo->prepare('UPDATE properties SET open_status = ? WHERE property_id = ? AND owner_id = ?')->execute([$new, $pid, $uid]);
        set_flash('success', $new === 'available' ? 'The property is open for bookings.' : 'The property is temporarily closed. Travellers cannot book it.');
        redirect($back);
    }

    if ($action === 'toggle_room') {
        $r = owned_room($pdo, (int)($_POST['room_type_id'] ?? 0), $pid);
        if ($r) {
            $new = $r['room_status'] === 'available' ? 'sold_out' : 'available';
            $pdo->prepare('UPDATE room_types SET room_status = ? WHERE room_type_id = ?')->execute([$new, $r['room_type_id']]);
            set_flash('success', $r['type_name'] . ($new === 'sold_out' ? ' is now marked as sold out.' : ' is available again.'));
        }
        redirect($back);
    }

    if ($action === 'delete_room') {
        $r = owned_room($pdo, (int)($_POST['room_type_id'] ?? 0), $pid);
        if ($r) {
            try {
                $pdo->prepare('DELETE FROM room_types WHERE room_type_id = ?')->execute([$r['room_type_id']]);
                set_flash('success', 'Room type deleted.');
            } catch (PDOException $ex) {
                if ($ex->getCode() === '23000') set_flash('warning', 'This room type has bookings and cannot be deleted. Mark it as sold out instead.');
                else { error_log($ex->getMessage()); set_flash('danger', 'Could not delete the room type.'); }
            }
        }
        redirect($back);
    }

    if ($action === 'save_room') {
        $room = ['room_type_id' => (int)($_POST['room_type_id'] ?? 0)];
        foreach (['type_name','bed_info','price_per_night','total_rooms','max_adults','max_children'] as $k) { $room[$k] = trim($_POST[$k] ?? ''); }

        $l = mb_strlen($room['type_name']);
        if ($l < 2 || $l > 100) $errors['type_name'] = 'Enter the room type name (2 to 100 characters).';
        if (mb_strlen($room['bed_info']) > 100) $errors['bed_info'] = 'Bed information must be 100 characters or fewer.';
        $price = filter_var($room['price_per_night'], FILTER_VALIDATE_FLOAT);
        if ($price === false || $price <= 0 || $price > 1000000) $errors['price_per_night'] = 'Enter a price above 0 (up to 1,000,000).';
        foreach (['total_rooms' => [1, 100], 'max_adults' => [1, 10], 'max_children' => [0, 10]] as $k => $range) {
            $v = filter_var($room[$k], FILTER_VALIDATE_INT);
            if ($v === false || $v < $range[0] || $v > $range[1]) $errors[$k] = "Enter a whole number from {$range[0]} to {$range[1]}.";
        }
        if ($room['room_type_id'] && !owned_room($pdo, $room['room_type_id'], $pid)) { $errors['form'] = 'Room type not found.'; }

        if (!$errors) {
            $bed = $room['bed_info'] !== '' ? $room['bed_info'] : null;
            if ($room['room_type_id']) {
                $pdo->prepare('UPDATE room_types SET type_name=?, bed_info=?, price_per_night=?, total_rooms=?, max_adults=?, max_children=?
                               WHERE room_type_id=? AND property_id=?')
                    ->execute([$room['type_name'], $bed, round($price, 2), (int)$room['total_rooms'], (int)$room['max_adults'], (int)$room['max_children'], $room['room_type_id'], $pid]);
                set_flash('success', 'Room type updated.');
            } else {
                $pdo->prepare('INSERT INTO room_types (property_id, type_name, bed_info, price_per_night, total_rooms, max_adults, max_children, room_status)
                               VALUES (?,?,?,?,?,?,?, \'available\')')
                    ->execute([$pid, $room['type_name'], $bed, round($price, 2), (int)$room['total_rooms'], (int)$room['max_adults'], (int)$room['max_children']]);
                set_flash('success', 'Room type added.');
            }
            redirect($back);
        }
    }
}

$st = $pdo->prepare('SELECT * FROM room_types WHERE property_id = ? ORDER BY price_per_night');
$st->execute([$pid]);
$rooms = $st->fetchAll();

$page_title = 'Rooms: ' . $prop['name'];
require_once '../includes/header.php';
?>
<a href="<?= BASE_URL ?>owner/properties.php" class="small">&larr; Back to my properties</a>
<h1 class="h3 my-2"><?= e($prop['name']) ?></h1>

<?php if ($prop['listing_status'] !== 'approved'): ?>
  <div class="alert alert-warning small">This property is not visible to travellers until the admin approves it (status: <?= e($prop['listing_status']) ?>).</div>
<?php endif; ?>

<div class="card mb-4"><div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-2">
  <div>
    <strong>Property status:</strong>
    <?= $prop['open_status'] === 'available' ? '<span class="badge text-bg-success">Open for bookings</span>' : '<span class="badge text-bg-secondary">Temporarily closed</span>' ?>
  </div>
  <form method="post">
    <?= csrf_field() ?>
    <input type="hidden" name="property_id" value="<?= $pid ?>">
    <input type="hidden" name="action" value="toggle_open">
    <button class="btn btn-outline-secondary btn-sm"><?= $prop['open_status'] === 'available' ? 'Temporarily close property' : 'Reopen property' ?></button>
  </form>
</div></div>

<h2 class="h5">Room types</h2>
<?php if (!$rooms): ?><div class="alert alert-info">No room types yet. Add one below.</div><?php else: ?>
<div class="table-responsive mb-4">
  <table class="table table-bordered align-middle bg-white">
    <thead class="table-light"><tr>
      <th>Room type</th><th>Beds</th><th>Price / night</th><th>Rooms</th><th>Max per room</th><th>Status</th><th>Actions</th>
    </tr></thead>
    <tbody>
    <?php foreach ($rooms as $r): ?>
      <tr>
        <td><?= e($r['type_name']) ?></td>
        <td><?= e($r['bed_info'] ?? '-') ?></td>
        <td>LKR <?= number_format((float)$r['price_per_night'], 2) ?></td>
        <td><?= (int)$r['total_rooms'] ?></td>
        <td><?= (int)$r['max_adults'] ?> adults, <?= (int)$r['max_children'] ?> children</td>
        <td><?= $r['room_status'] === 'available' ? '<span class="badge text-bg-success">Available</span>' : '<span class="badge text-bg-danger">Sold out</span>' ?></td>
        <td class="text-nowrap">
          <a class="btn btn-outline-primary btn-sm" href="<?= BASE_URL ?>owner/rooms.php?property_id=<?= $pid ?>&edit=<?= (int)$r['room_type_id'] ?>">Edit</a>
          <form method="post" class="d-inline">
            <?= csrf_field() ?>
            <input type="hidden" name="property_id" value="<?= $pid ?>">
            <input type="hidden" name="room_type_id" value="<?= (int)$r['room_type_id'] ?>">
            <input type="hidden" name="action" value="toggle_room">
            <button class="btn btn-outline-secondary btn-sm"><?= $r['room_status'] === 'available' ? 'Mark sold out' : 'Mark available' ?></button>
          </form>
          <form method="post" class="d-inline" onsubmit="return confirm('Delete this room type?');">
            <?= csrf_field() ?>
            <input type="hidden" name="property_id" value="<?= $pid ?>">
            <input type="hidden" name="room_type_id" value="<?= (int)$r['room_type_id'] ?>">
            <input type="hidden" name="action" value="delete_room">
            <button class="btn btn-outline-danger btn-sm">Delete</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php endif; ?>

<div class="card"><div class="card-body">
  <h2 class="h5 mb-3"><?= $room['room_type_id'] ? 'Edit room type' : 'Add a room type' ?></h2>
  <?php if (isset($errors['form'])): ?><div class="alert alert-danger py-2"><?= e($errors['form']) ?></div><?php endif; ?>
  <form method="post" novalidate>
    <?= csrf_field() ?>
    <input type="hidden" name="property_id" value="<?= $pid ?>">
    <input type="hidden" name="room_type_id" value="<?= (int)$room['room_type_id'] ?>">
    <input type="hidden" name="action" value="save_room">
    <div class="row">
      <div class="col-md-6 mb-3">
        <label class="form-label" for="type_name">Room type name</label>
        <input type="text" class="form-control<?= pinv_r($errors,'type_name') ?>" id="type_name" name="type_name" maxlength="100"
               placeholder="Double room with balcony" value="<?= e($room['type_name']) ?>" required>
        <?= pmsg_r($errors,'type_name') ?>
      </div>
      <div class="col-md-6 mb-3">
        <label class="form-label" for="bed_info">Beds (optional)</label>
        <input type="text" class="form-control<?= pinv_r($errors,'bed_info') ?>" id="bed_info" name="bed_info" maxlength="100"
               placeholder="1 double bed" value="<?= e($room['bed_info'] ?? '') ?>">
        <?= pmsg_r($errors,'bed_info') ?>
      </div>
    </div>
    <div class="row">
      <div class="col-6 col-md-3 mb-3">
        <label class="form-label" for="price_per_night">Price per night (LKR)</label>
        <input type="number" step="0.01" min="0.01" class="form-control<?= pinv_r($errors,'price_per_night') ?>" id="price_per_night" name="price_per_night" value="<?= e($room['price_per_night']) ?>" required>
        <?= pmsg_r($errors,'price_per_night') ?>
      </div>
      <div class="col-6 col-md-3 mb-3">
        <label class="form-label" for="total_rooms">Number of rooms</label>
        <input type="number" min="1" max="100" class="form-control<?= pinv_r($errors,'total_rooms') ?>" id="total_rooms" name="total_rooms" value="<?= e($room['total_rooms']) ?>" required>
        <?= pmsg_r($errors,'total_rooms') ?>
      </div>
      <div class="col-6 col-md-3 mb-3">
        <label class="form-label" for="max_adults">Max adults per room</label>
        <input type="number" min="1" max="10" class="form-control<?= pinv_r($errors,'max_adults') ?>" id="max_adults" name="max_adults" value="<?= e($room['max_adults']) ?>" required>
        <?= pmsg_r($errors,'max_adults') ?>
      </div>
      <div class="col-6 col-md-3 mb-3">
        <label class="form-label" for="max_children">Max children per room</label>
        <input type="number" min="0" max="10" class="form-control<?= pinv_r($errors,'max_children') ?>" id="max_children" name="max_children" value="<?= e($room['max_children']) ?>" required>
        <?= pmsg_r($errors,'max_children') ?>
      </div>
    </div>
    <button class="btn btn-primary"><?= $room['room_type_id'] ? 'Save room type' : 'Add room type' ?></button>
    <?php if ($room['room_type_id']): ?><a class="btn btn-outline-secondary" href="<?= BASE_URL ?>owner/rooms.php?property_id=<?= $pid ?>">Cancel</a><?php endif; ?>
  </form>
</div></div>
<?php require_once '../includes/footer.php'; ?>