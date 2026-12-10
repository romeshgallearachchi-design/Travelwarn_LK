<?php
require_once 'includes/auth.php';
require_once 'includes/lists.php';
require_once 'includes/booking_functions.php';

if (!is_logged_in()) {
    $self = 'book.php' . (!empty($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : '');
    $n = safe_next($self);
    set_flash('warning', 'Please log in or register as a traveller to book.');
    redirect('login.php' . ($n !== '' ? '?next=' . urlencode($n) : ''));
}
require_role('traveller');
$uid = (int)$_SESSION['user_id'];
$is_post = ($_SERVER['REQUEST_METHOD'] === 'POST');
$src = $is_post ? $_POST : $_GET;
$rid = (int)($src['room_type_id'] ?? 0);

$st = $pdo->prepare("SELECT r.*, p.name AS property_name, p.district, p.property_type, p.main_image, p.listing_status, p.open_status,
                            p.checkin_time, p.checkout_time, p.owner_id, u.account_status AS owner_status
                     FROM room_types r JOIN properties p ON p.property_id = r.property_id
                     JOIN users u ON u.user_id = p.owner_id WHERE r.room_type_id = ?");
$st->execute([$rid]);
$room = $st->fetch();
if (!$room || $room['listing_status'] !== 'approved' || $room['open_status'] !== 'available' || $room['owner_status'] !== 'active') {
    set_flash('warning', 'This room cannot be booked right now.');
    redirect('index.php');
}
$pid = (int)$room['property_id'];

list($stay, $stay_errors) = read_stay_params($src);
if (!$stay['has_dates']) {
    set_flash('warning', $stay_errors ? $stay_errors[0] : 'Choose your dates first.');
    redirect('property.php?id=' . $pid . '#availability');
}

$booked = max_booked_map($pdo, [$rid], $stay['check_in'], $stay['check_out'])[$rid] ?? 0;
list($state, $free) = room_check($room, $booked, $stay);
$problems = ['sold_out' => 'This room type is sold out.', 'full' => 'No rooms are left for these dates.',
             'not_enough' => "Only $free room(s) are left for these dates.", 'too_many_guests' => 'Too many guests for the number of rooms selected.'];
$problem = $problems[$state] ?? '';

$nights = (int)$stay['nights'];
$total = round((float)$room['price_per_night'] * $nights * $stay['rooms'], 2);

$st = $pdo->prepare('SELECT full_name, phone FROM users WHERE user_id = ?');
$st->execute([$uid]);
$me = $st->fetch();
$old = ['guest_name' => $me['full_name'], 'guest_phone' => $me['phone'], 'special_requests' => ''];
$errors = [];

if ($is_post) {
    if (!csrf_check()) {
        $errors['form'] = 'Invalid request. Please try again.';
    } else {
        foreach ($old as $k => $v) { $old[$k] = str_param($_POST, $k); }

        $l = mb_strlen($old['guest_name']);
        if ($l < 2 || $l > 100) $errors['guest_name'] = 'Enter the guest name (2 to 100 characters).';
        elseif (!preg_match("/^[\p{L}][\p{L} .'\-]*$/u", $old['guest_name'])) $errors['guest_name'] = 'Use letters, spaces, dots, hyphens and apostrophes only.';

        $digits = preg_replace('/\D/', '', $old['guest_phone']);
        if (!preg_match('/^\+?[0-9 \-]{7,20}$/', $old['guest_phone']) || strlen($digits) < 9 || strlen($digits) > 15) {
            $errors['guest_phone'] = 'Enter a valid contact number (9 to 15 digits).';
        }
        if (mb_strlen($old['special_requests']) > 500) $errors['special_requests'] = 'Special requests must be 500 characters or fewer.';

        if ($problem) $errors['form'] = $problem;

        if (!$errors) {
            $dup = db_count($pdo, "SELECT COUNT(*) FROM bookings WHERE traveller_id = ? AND room_type_id = ?
                                   AND booking_status IN ('pending','confirmed') AND check_in_date < ? AND check_out_date > ?",
                            [$uid, $rid, $stay['check_out'], $stay['check_in']]);
            if ($dup > 0) $errors['form'] = 'You already have a booking request or booking for this room type on overlapping dates.';
            elseif (db_count($pdo, "SELECT COUNT(*) FROM bookings WHERE traveller_id = ? AND booking_status = 'pending'", [$uid]) >= 5) {
                $errors['form'] = 'You already have 5 pending requests. Please wait for the owners to respond.';
            }
        }

        if (!$errors) {
            try {
                $pdo->prepare("INSERT INTO bookings (traveller_id, property_id, room_type_id, check_in_date, check_out_date, adults, children,
                               rooms_booked, guest_name, guest_phone, special_requests, price_per_night, total_price, booking_status)
                               VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?, 'pending')")
                    ->execute([$uid, $pid, $rid, $stay['check_in'], $stay['check_out'], $stay['adults'], $stay['children'], $stay['rooms'],
                               $old['guest_name'], $old['guest_phone'], $old['special_requests'] !== '' ? $old['special_requests'] : null,
                               $room['price_per_night'], $total]);
                $bid = (int)$pdo->lastInsertId();
                $ref = booking_ref($bid);
                add_notification($pdo, (int)$room['owner_id'], "New booking request $ref for {$room['property_name']} (" . fmt_date($stay['check_in']) . ' to ' . fmt_date($stay['check_out']) . '). Please confirm or decline.', 'owner/bookings.php?tab=pending');
                add_notification($pdo, $uid, "Your booking request $ref was sent to {$room['property_name']}. You will be notified when the owner responds.", 'traveller/bookings.php');
                set_flash('success', "Booking request $ref sent. The owner will confirm or decline it.");
                redirect('traveller/bookings.php');
            } catch (PDOException $ex) {
                error_log($ex->getMessage());
                $errors['form'] = 'Something went wrong. Please try again.';
            }
        }
    }
}

function binv($errors, $k) { return isset($errors[$k]) ? ' is-invalid' : ''; }
function bmsg($errors, $k) { return isset($errors[$k]) ? '<div class="invalid-feedback">' . e($errors[$k]) . '</div>' : ''; }

$page_title = 'Book ' . $room['property_name'];
require_once 'includes/header.php';
?>
<a href="<?= BASE_URL ?>property.php?id=<?= $pid ?>#availability" class="small">&larr; Back to the property</a>
<h1 class="h3 my-3">Confirm your booking request</h1>

<?php if (isset($errors['form'])): ?><div class="alert alert-danger"><?= e($errors['form']) ?></div>
<?php elseif ($problem): ?><div class="alert alert-danger"><?= e($problem) ?></div>
<?php elseif ($errors): ?><div class="alert alert-danger">Please fix the highlighted fields.</div><?php endif; ?>

<div class="row g-4">
  <div class="col-lg-7">
    <form method="post" novalidate>
      <?= csrf_field() ?>
      <input type="hidden" name="room_type_id" value="<?= $rid ?>">
      <input type="hidden" name="check_in" value="<?= e($stay['check_in']) ?>">
      <input type="hidden" name="check_out" value="<?= e($stay['check_out']) ?>">
      <input type="hidden" name="adults" value="<?= (int)$stay['adults'] ?>">
      <input type="hidden" name="children" value="<?= (int)$stay['children'] ?>">
      <input type="hidden" name="rooms" value="<?= (int)$stay['rooms'] ?>">
      <div class="card mb-3"><div class="card-body">
        <h2 class="h5 mb-3">Guest details</h2>
        <div class="mb-3">
          <label class="form-label" for="guest_name">Guest full name</label>
          <input type="text" class="form-control<?= binv($errors,'guest_name') ?>" id="guest_name" name="guest_name" maxlength="100" value="<?= e($old['guest_name']) ?>" required>
          <?= bmsg($errors,'guest_name') ?>
        </div>
        <div class="mb-3">
          <label class="form-label" for="guest_phone">Contact number</label>
          <input type="tel" class="form-control<?= binv($errors,'guest_phone') ?>" id="guest_phone" name="guest_phone" value="<?= e($old['guest_phone']) ?>" required>
          <?= bmsg($errors,'guest_phone') ?>
        </div>
        <div class="mb-3">
          <label class="form-label" for="special_requests">Special requests (optional)</label>
          <textarea class="form-control<?= binv($errors,'special_requests') ?>" id="special_requests" name="special_requests" rows="3" maxlength="500"><?= e($old['special_requests']) ?></textarea>
          <?= bmsg($errors,'special_requests') ?>
        </div>
      </div></div>
      <div class="alert alert-info small">
        No payment is taken on this website. The owner reviews your request and confirms or declines it. Your rooms are guaranteed only after the owner confirms.
      </div>
      <button class="btn btn-primary" <?= $problem ? 'disabled' : '' ?>>Send booking request</button>
      <a class="btn btn-outline-secondary" href="<?= BASE_URL ?>property.php?id=<?= $pid ?>#availability">Cancel</a>
    </form>
  </div>

  <div class="col-lg-5">
    <div class="card"><div class="card-body">
      <?php if ($room['main_image']): ?><img src="<?= BASE_URL . e($room['main_image']) ?>" class="img-fluid rounded mb-3 gallery-thumb" style="height:160px" alt="Building photo"><?php endif; ?>
      <h2 class="h5 mb-0"><?= e($room['property_name']) ?></h2>
      <div class="small text-muted mb-3"><?= e($PROPERTY_TYPES[$room['property_type']]) ?> &middot; <?= e($room['district']) ?></div>
      <div class="mb-1"><strong><?= e($room['type_name']) ?></strong></div>
      <?php if ($room['bed_info']): ?><div class="small text-muted mb-2"><?= e($room['bed_info']) ?></div><?php endif; ?>
      <table class="table table-sm mb-3">
        <tr><td>Check-in</td><td class="text-end"><?= e(fmt_date($stay['check_in'])) ?><?= $room['checkin_time'] ? ' (from ' . e(substr($room['checkin_time'], 0, 5)) . ')' : '' ?></td></tr>
        <tr><td>Check-out</td><td class="text-end"><?= e(fmt_date($stay['check_out'])) ?><?= $room['checkout_time'] ? ' (until ' . e(substr($room['checkout_time'], 0, 5)) . ')' : '' ?></td></tr>
        <tr><td>Nights</td><td class="text-end"><?= $nights ?></td></tr>
        <tr><td>Guests</td><td class="text-end"><?= (int)$stay['adults'] ?> adult(s), <?= (int)$stay['children'] ?> child(ren)</td></tr>
        <tr><td>Rooms</td><td class="text-end"><?= (int)$stay['rooms'] ?></td></tr>
        <tr><td>Price per night</td><td class="text-end"><?= e(fmt_money($room['price_per_night'])) ?></td></tr>
      </table>
      <div class="d-flex justify-content-between align-items-center">
        <span class="fw-bold">Total price</span><span class="price-text"><?= e(fmt_money($total)) ?></span>
      </div>
      <div class="small text-muted"><?= $nights ?> night(s) &times; <?= (int)$stay['rooms'] ?> room(s). Pay the owner directly at the property.</div>
    </div></div>
  </div>
</div>
<?php require_once 'includes/footer.php'; ?>