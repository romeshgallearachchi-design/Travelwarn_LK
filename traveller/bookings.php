<?php
require_once '../includes/auth.php';
require_once '../includes/booking_functions.php';
require_role('traveller');
$uid = (int)$_SESSION['user_id'];
$tabs = booking_tabs();
$t = $_GET['tab'] ?? ($_POST['tab'] ?? '');
$tab = (is_string($t) && isset($tabs[$t])) ? $t : 'all';
$back = 'traveller/bookings.php?tab=' . $tab;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) { set_flash('danger', 'Invalid request. Please try again.'); redirect($back); }
    $bid = (int)($_POST['booking_id'] ?? 0);
    $reason = str_param($_POST, 'reason');

    $st = $pdo->prepare("SELECT b.*, p.name AS property_name, p.owner_id FROM bookings b JOIN properties p ON p.property_id = b.property_id
                         WHERE b.booking_id = ? AND b.traveller_id = ?");
    $st->execute([$bid, $uid]);
    $b = $st->fetch();

    if (!$b) { set_flash('danger', 'Booking not found.'); }
    elseif (($_POST['action'] ?? '') !== 'cancel') { set_flash('danger', 'That action is not allowed.'); }
    elseif (!in_array($b['booking_status'], ['pending', 'confirmed'], true)) { set_flash('warning', 'This booking can no longer be cancelled.'); }
    elseif ($b['check_in_date'] <= date('Y-m-d')) { set_flash('warning', 'The check-in date has arrived, so this booking cannot be cancelled online. Please contact the owner.'); }
    elseif (mb_strlen($reason) > 200) { set_flash('danger', 'The reason must be 200 characters or fewer.'); }
    else {
        $note = 'Cancelled by the traveller' . ($reason !== '' ? ': ' . $reason : '.');
        $u = $pdo->prepare("UPDATE bookings SET booking_status = 'cancelled', status_note = ? WHERE booking_id = ? AND traveller_id = ? AND booking_status IN ('pending','confirmed')");
        $u->execute([$note, $bid, $uid]);
        if ($u->rowCount() === 1) {
            $ref = booking_ref($bid);
            add_notification($pdo, (int)$b['owner_id'], "Booking $ref at {$b['property_name']} was cancelled by the traveller.", 'owner/bookings.php?tab=closed');
            add_notification($pdo, $uid, "Your booking $ref at {$b['property_name']} has been cancelled.", 'traveller/bookings.php');
            set_flash('success', "Booking $ref has been cancelled.");
        } else {
            set_flash('warning', 'The booking status has changed. Please refresh the page.');
        }
    }
    redirect($back);
}

$counts = [];
foreach ($tabs as $k => $_) {
    list($fs, $fp) = booking_tab_filter($k);
    $counts[$k] = db_count($pdo, 'SELECT COUNT(*) FROM bookings b WHERE b.traveller_id = ?' . $fs, array_merge([$uid], $fp));
}
list($fs, $fp) = booking_tab_filter($tab);
$st = $pdo->prepare("SELECT b.*, p.name AS property_name, p.district, p.main_image, r.type_name, rv.review_id
                     FROM bookings b JOIN properties p ON p.property_id = b.property_id
                     JOIN room_types r ON r.room_type_id = b.room_type_id
                     LEFT JOIN reviews rv ON rv.booking_id = b.booking_id
                     WHERE b.traveller_id = ?" . $fs . " ORDER BY b.created_at DESC, b.booking_id DESC");
$st->execute(array_merge([$uid], $fp));
$list = $st->fetchAll();
$today = date('Y-m-d');

$page_title = 'My bookings';
require_once '../includes/header.php';
?>
<h1 class="h3 mb-3">My bookings</h1>
<ul class="nav nav-pills mb-3">
  <?php foreach ($tabs as $k => $tb): ?>
    <li class="nav-item"><a class="nav-link <?= $tab === $k ? 'active' : '' ?>" href="<?= BASE_URL ?>traveller/bookings.php?tab=<?= e($k) ?>"><?= e($tb[0]) ?> (<?= (int)$counts[$k] ?>)</a></li>
  <?php endforeach; ?>
</ul>

<?php if (!$list): ?><div class="alert alert-info">No bookings here. <a href="<?= BASE_URL ?>index.php">Find a place to stay</a>.</div><?php endif; ?>

<?php foreach ($list as $b): $bd = booking_badge($b['booking_status']); $nights = (new DateTime($b['check_in_date']))->diff(new DateTime($b['check_out_date']))->days; ?>
  <div class="card mb-3"><div class="card-body"><div class="row g-3">
    <div class="col-md-2"><?php if ($b['main_image']): ?><img src="<?= BASE_URL . e($b['main_image']) ?>" class="gallery-thumb rounded" alt="Building photo"><?php endif; ?></div>
    <div class="col-md-6">
      <div class="small text-muted"><?= e(booking_ref($b['booking_id'])) ?> &middot; requested <?= e(substr($b['created_at'], 0, 10)) ?></div>
      <h2 class="h5 mb-1"><a href="<?= BASE_URL ?>property.php?id=<?= (int)$b['property_id'] ?>" class="text-decoration-none"><?= e($b['property_name']) ?></a></h2>
      <div class="small text-muted mb-2"><?= e($b['district']) ?> &middot; <?= e($b['type_name']) ?></div>
      <div class="small">
        <?= e(fmt_date($b['check_in_date'])) ?> to <?= e(fmt_date($b['check_out_date'])) ?> (<?= (int)$nights ?> night<?= $nights > 1 ? 's' : '' ?>)<br>
        <?= (int)$b['adults'] ?> adult(s), <?= (int)$b['children'] ?> child(ren), <?= (int)$b['rooms_booked'] ?> room(s)<br>
        <strong>Total: <?= e(fmt_money($b['total_price'])) ?></strong> (pay at the property)
      </div>
      <?php if ($b['special_requests']): ?><div class="small mt-1">Your request: <?= e($b['special_requests']) ?></div><?php endif; ?>
    </div>
    <div class="col-md-4">
      <span class="badge text-bg-<?= e($bd[0]) ?> mb-2"><?= e($bd[1]) ?></span>
      <?php if ($b['status_note']): ?><div class="small text-muted mb-2">Note: <?= e($b['status_note']) ?></div><?php endif; ?>

      <?php if (in_array($b['booking_status'], ['pending', 'confirmed'], true) && $b['check_in_date'] > $today): ?>
        <form method="post" onsubmit="return confirm('Cancel this booking?');">
          <?= csrf_field() ?>
          <input type="hidden" name="booking_id" value="<?= (int)$b['booking_id'] ?>">
          <input type="hidden" name="tab" value="<?= e($tab) ?>">
          <input type="hidden" name="action" value="cancel">
          <input type="text" class="form-control form-control-sm mb-2" name="reason" maxlength="200" placeholder="Reason (optional)">
          <button class="btn btn-outline-danger btn-sm">Cancel booking</button>
        </form>
      <?php endif; ?>

      <?php if ($b['booking_status'] === 'completed'): ?>
        <?php if ($b['review_id']): ?><span class="small text-muted">Review submitted</span>
        <?php else: ?><a class="btn btn-primary btn-sm" href="<?= BASE_URL ?>traveller/write_review.php?booking_id=<?= (int)$b['booking_id'] ?>">Write a review</a><?php endif; ?>
      <?php endif; ?>
    </div>
  </div></div></div>
<?php endforeach; ?>
<?php require_once '../includes/footer.php'; ?>