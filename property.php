<?php
require_once 'includes/auth.php';
require_once 'includes/lists.php';
require_once 'includes/booking_functions.php';

$pid = (int)($_GET['id'] ?? 0);
$st = $pdo->prepare("SELECT p.*, u.account_status AS owner_status FROM properties p
                     JOIN users u ON u.user_id = p.owner_id
                     WHERE p.property_id = ? AND p.listing_status <> 'removed'");
$st->execute([$pid]);
$prop = $st->fetch();

$public = $prop && $prop['listing_status'] === 'approved' && $prop['owner_status'] === 'active';
$preview = false;
if ($prop && !$public && is_logged_in()
    && ($_SESSION['role'] === 'admin' || ($_SESSION['role'] === 'owner' && (int)$prop['owner_id'] === (int)$_SESSION['user_id']))) {
    $preview = true;
}
if (!$prop || (!$public && !$preview)) {
    set_flash('warning', 'This property is not available.');
    redirect('index.php');
}

$role = is_logged_in() ? $_SESSION['role'] : 'guest';

$st = $pdo->prepare('SELECT * FROM property_images WHERE property_id = ? ORDER BY image_id');
$st->execute([$pid]);
$images = $st->fetchAll();
usort($images, function ($a, $b) use ($prop) {          // building photo first
    return (int)($b['image_path'] === $prop['main_image']) <=> (int)($a['image_path'] === $prop['main_image']);
});

$st = $pdo->prepare('SELECT f.facility_name FROM property_facilities pf JOIN facilities f ON f.facility_id = pf.facility_id
                     WHERE pf.property_id = ? ORDER BY f.facility_name');
$st->execute([$pid]);
$facilities = $st->fetchAll(PDO::FETCH_COLUMN);

$st = $pdo->prepare('SELECT * FROM room_types WHERE property_id = ? ORDER BY price_per_night');
$st->execute([$pid]);
$rooms = $st->fetchAll();

$st = $pdo->prepare("SELECT AVG(star_rating) AS avg_rating, COUNT(*) AS cnt FROM reviews WHERE property_id = ? AND review_status = 'visible'");
$st->execute([$pid]);
$rate = $st->fetch();
$st = $pdo->prepare("SELECT r.*, u.full_name FROM reviews r JOIN users u ON u.user_id = r.traveller_id
                     WHERE r.property_id = ? AND r.review_status = 'visible' ORDER BY r.created_at DESC LIMIT 10");
$st->execute([$pid]);
$reviews = $st->fetchAll();

list($stay, $stay_errors) = read_stay_params($_GET);
$booked = $stay['has_dates'] ? max_booked_map($pdo, array_column($rooms, 'room_type_id'), $stay['check_in'], $stay['check_out']) : [];
$closed = ($prop['open_status'] === 'temporarily_closed');

$rows = [];
foreach ($rooms as $r) {
    if ($r['room_status'] === 'sold_out')   { $state = 'sold_out'; $free = 0; }
    elseif ($closed)                         { $state = 'closed'; $free = 0; }
    elseif (!$stay['has_dates'])             { $state = 'select_dates'; $free = 0; }
    else { list($state, $free) = room_check($r, $booked[$r['room_type_id']] ?? 0, $stay); }
    $rows[] = ['room' => $r, 'state' => $state, 'free' => $free];
}

$today = date('Y-m-d');
$page_title = $prop['name'];
require_once 'includes/header.php';
?>
<?php if ($preview): ?>
  <div class="alert alert-info">Preview only. This property is not public yet (status: <?= e($prop['listing_status']) ?>), so it cannot be booked.</div>
<?php elseif ($closed): ?>
  <div class="alert alert-secondary">This property is temporarily closed and cannot be booked right now.</div>
<?php endif; ?>

<a href="<?= BASE_URL ?>index.php" class="small">&larr; Back to search</a>
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 my-2">
  <div>
    <h1 class="h3 mb-1"><?= e($prop['name']) ?></h1>
    <div class="text-muted"><?= e($PROPERTY_TYPES[$prop['property_type']]) ?> &middot; <?= e($prop['district']) ?> &middot; <?= e($prop['address']) ?></div>
  </div>
  <div class="text-end">
    <?php if ((int)$rate['cnt'] > 0): ?>
      <span class="score-box"><?= number_format((float)$rate['avg_rating'], 1) ?></span> <span class="small text-muted">/ 5 &middot; <?= (int)$rate['cnt'] ?> review<?= (int)$rate['cnt'] === 1 ? '' : 's' ?></span>
    <?php else: ?><span class="small text-muted">No reviews yet</span><?php endif; ?>
  </div>
</div>

<div class="row g-3 mb-4">
  <div class="col-lg-8">
    <?php if ($images): ?>
      <div id="gallery" class="carousel slide mb-3" data-bs-ride="false">
        <?php if (count($images) > 1): ?>
          <div class="carousel-indicators">
            <?php foreach ($images as $i => $im): ?>
              <button type="button" data-bs-target="#gallery" data-bs-slide-to="<?= $i ?>" <?= $i === 0 ? 'class="active" aria-current="true"' : '' ?> aria-label="Photo <?= $i + 1 ?>"></button>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
        <div class="carousel-inner rounded">
          <?php foreach ($images as $i => $im): ?>
            <div class="carousel-item <?= $i === 0 ? 'active' : '' ?>">
              <img src="<?= BASE_URL . e($im['image_path']) ?>" class="d-block w-100 gallery-main" alt="<?= e($prop['name']) ?> photo <?= $i + 1 ?>">
            </div>
          <?php endforeach; ?>
        </div>
        <?php if (count($images) > 1): ?>
          <button class="carousel-control-prev" type="button" data-bs-target="#gallery" data-bs-slide="prev"><span class="carousel-control-prev-icon" aria-hidden="true"></span><span class="visually-hidden">Previous</span></button>
          <button class="carousel-control-next" type="button" data-bs-target="#gallery" data-bs-slide="next"><span class="carousel-control-next-icon" aria-hidden="true"></span><span class="visually-hidden">Next</span></button>
        <?php endif; ?>
      </div>
    <?php endif; ?>
    <div class="card"><div class="card-body">
      <h2 class="h5">About this property</h2>
      <p class="mb-0"><?= nl2br(e($prop['description'])) ?></p>
    </div></div>
  </div>
  <div class="col-lg-4">
    <div class="card mb-3"><div class="card-body">
      <h2 class="h6">Facilities</h2>
      <?php if ($facilities): foreach ($facilities as $f): ?><span class="badge text-bg-light border me-1 mb-1"><?= e($f) ?></span><?php endforeach;
      else: ?><span class="text-muted small">Not listed</span><?php endif; ?>
    </div></div>
    <div class="card mb-3"><div class="card-body">
      <h2 class="h6">Property surroundings</h2>
      <p class="small mb-0"><?= $prop['surroundings'] ? nl2br(e($prop['surroundings'])) : '<span class="text-muted">Not provided</span>' ?></p>
    </div></div>
    <?php if ($prop['checkin_time'] || $prop['checkout_time']): ?>
      <div class="card"><div class="card-body small">
        <?php if ($prop['checkin_time']): ?><div><strong>Check-in from:</strong> <?= e(substr($prop['checkin_time'], 0, 5)) ?></div><?php endif; ?>
        <?php if ($prop['checkout_time']): ?><div><strong>Check-out until:</strong> <?= e(substr($prop['checkout_time'], 0, 5)) ?></div><?php endif; ?>
      </div></div>
    <?php endif; ?>
  </div>
</div>

<div class="card mb-4" id="availability"><div class="card-body">
  <h2 class="h5 mb-3">Availability</h2>
  <?php foreach ($stay_errors as $er): ?><div class="alert alert-warning py-2"><?= e($er) ?></div><?php endforeach; ?>
  <form method="get" action="<?= BASE_URL ?>property.php#availability" class="row g-2 align-items-end mb-3">
    <input type="hidden" name="id" value="<?= $pid ?>">
    <div class="col-6 col-lg-3"><label class="form-label small mb-1" for="check_in">Check-in</label>
      <input type="date" class="form-control" id="check_in" name="check_in" min="<?= $today ?>" value="<?= e($stay['check_in']) ?>"></div>
    <div class="col-6 col-lg-3"><label class="form-label small mb-1" for="check_out">Check-out</label>
      <input type="date" class="form-control" id="check_out" name="check_out" min="<?= $today ?>" value="<?= e($stay['check_out']) ?>"></div>
    <div class="col-4 col-lg-1"><label class="form-label small mb-1" for="adults">Adults</label>
      <input type="number" class="form-control" id="adults" name="adults" min="1" max="30" value="<?= (int)$stay['adults'] ?>"></div>
    <div class="col-4 col-lg-2"><label class="form-label small mb-1" for="children">Children</label>
      <input type="number" class="form-control" id="children" name="children" min="0" max="10" value="<?= (int)$stay['children'] ?>"></div>
    <div class="col-4 col-lg-1"><label class="form-label small mb-1" for="rooms">Rooms</label>
      <input type="number" class="form-control" id="rooms" name="rooms" min="1" max="10" value="<?= (int)$stay['rooms'] ?>"></div>
    <div class="col-12 col-lg-2 d-grid"><button class="btn btn-primary">Check availability</button></div>
  </form>

  <?php if ($stay['has_dates']): ?>
    <p class="small text-muted"><?= (int)$stay['nights'] ?> night<?= $stay['nights'] > 1 ? 's' : '' ?>: <?= e($stay['check_in']) ?> to <?= e($stay['check_out']) ?>
      &middot; <?= (int)$stay['adults'] ?> adult(s), <?= (int)$stay['children'] ?> child(ren), <?= (int)$stay['rooms'] ?> room(s)</p>
  <?php endif; ?>

  <?php if (!$rows): ?><div class="alert alert-info mb-0">The owner has not added room types yet.</div><?php else: ?>
  <div class="table-responsive">
  <table class="table table-bordered align-middle mb-0">
    <thead class="table-light"><tr><th>Room type</th><th>Sleeps (per room)</th><th>Price</th><th>Availability</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $row):
      $r = $row['room']; $state = $row['state']; $info = room_state_info($state, $row['free']);
      $book_q = http_build_query(['room_type_id' => $r['room_type_id'], 'check_in' => $stay['check_in'], 'check_out' => $stay['check_out'],
                                   'adults' => $stay['adults'], 'children' => $stay['children'], 'rooms' => $stay['rooms']]);
      $book_url = 'book.php?' . $book_q;
    ?>
      <tr>
        <td><strong><?= e($r['type_name']) ?></strong><?php if ($r['bed_info']): ?><div class="small text-muted"><?= e($r['bed_info']) ?></div><?php endif; ?></td>
        <td class="small"><?= (int)$r['max_adults'] ?> adult(s), <?= (int)$r['max_children'] ?> child(ren)</td>
        <td>
          <div><?= e(fmt_money($r['price_per_night'])) ?> <span class="small text-muted">per night</span></div>
          <?php if ($stay['has_dates']): ?><div class="small fw-bold">Total: <?= e(fmt_money($r['price_per_night'] * $stay['nights'] * $stay['rooms'])) ?></div><?php endif; ?>
        </td>
        <td>
          <span class="badge text-bg-<?= e($info[0]) ?>"><?= e($info[1]) ?></span>
          <?php if ($state === 'ok' && $row['free'] <= 3): ?><div class="room-state-low">Only <?= (int)$row['free'] ?> left</div><?php endif; ?>
        </td>
        <td class="text-nowrap">
          <?php if ($state === 'ok' && $public && !$closed): ?>
            <?php if ($role === 'traveller'): ?>
              <a class="btn btn-primary btn-sm" href="<?= BASE_URL . e($book_url) ?>">Reserve</a>
            <?php elseif ($role === 'guest'): ?>
              <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#loginModal" data-next="<?= e($book_url) ?>">Reserve</button>
            <?php else: ?><span class="small text-muted">Only travellers can book</span><?php endif; ?>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <?php endif; ?>
</div></div>

<div class="card mb-4"><div class="card-body">
  <h2 class="h5">Know before you go</h2>
  <p class="mb-2 text-muted">Practical warnings found in traveller reviews will appear here once guests have reviewed this property.</p>
  <p class="small text-muted mb-0">Warnings represent traveller-reported experiences, not independently verified facts.</p>
</div></div>

<div class="card mb-4"><div class="card-body">
  <h2 class="h5">Guest reviews</h2>
  <?php if (!$reviews): ?><p class="text-muted mb-0">No reviews yet.</p><?php endif; ?>
  <?php foreach ($reviews as $rv):
    $first = explode(' ', trim($rv['full_name']))[0]; ?>
    <div class="border-bottom pb-3 mb-3">
      <div class="d-flex justify-content-between">
        <div><span class="score-box"><?= (int)$rv['star_rating'] ?></span> <strong class="ms-1"><?= e($first) ?></strong>
          <span class="badge text-bg-success ms-1">Verified stay</span></div>
        <small class="text-muted"><?= e(substr($rv['created_at'], 0, 10)) ?></small>
      </div>
      <p class="mb-1 mt-2"><?= nl2br(e($rv['review_text'])) ?></p>
      <?php if ($rv['owner_reply']): ?>
        <div class="bg-light rounded p-2 small"><strong>Reply from the owner:</strong> <?= nl2br(e($rv['owner_reply'])) ?></div>
      <?php endif; ?>
    </div>
  <?php endforeach; ?>
</div></div>

<?php if ($role === 'guest'): ?>
<div class="modal fade" id="loginModal" tabindex="-1" aria-labelledby="loginModalLabel" aria-hidden="true">
  <div class="modal-dialog"><div class="modal-content">
    <div class="modal-header">
      <h2 class="modal-title h5" id="loginModalLabel">Please log in to book</h2>
      <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
    </div>
    <div class="modal-body">You need to log in or register as a traveller to make a booking. Your search will be kept.</div>
    <div class="modal-footer">
      <a class="btn btn-primary" data-base="<?= BASE_URL ?>login.php" href="<?= BASE_URL ?>login.php">Login</a>
      <a class="btn btn-outline-primary" data-base="<?= BASE_URL ?>register.php" href="<?= BASE_URL ?>register.php">Register</a>
    </div>
  </div></div>
</div>
<?php endif; ?>
<?php require_once 'includes/footer.php'; ?>