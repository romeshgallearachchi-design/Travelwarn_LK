<?php
require_once '../includes/auth.php';
require_once '../includes/booking_functions.php';
require_role('owner');
$uid = (int)$_SESSION['user_id'];
$tabs = booking_tabs();
$t = $_GET['tab'] ?? ($_POST['tab'] ?? '');
$tab = (is_string($t) && isset($tabs[$t])) ? $t : 'all';
$back = 'owner/bookings.php?tab=' . $tab;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) { set_flash('danger', 'Invalid request. Please try again.'); redirect($back); }
    $bid = (int)($_POST['booking_id'] ?? 0);
    $action = $_POST['action'] ?? '';
    $note = str_param($_POST, 'note');
    $today = date('Y-m-d');

    $st = $pdo->prepare("SELECT b.*, p.name AS property_name FROM bookings b JOIN properties p ON p.property_id = b.property_id
                         WHERE b.booking_id = ? AND p.owner_id = ?");
    $st->execute([$bid, $uid]);
    $b = $st->fetch();
    if (!$b) { set_flash('danger', 'Booking not found.'); redirect($back); }

    $ref = booking_ref($bid);
    $trav = (int)$b['traveller_id'];
    $pn = $b['property_name'];
    $note_ok = mb_strlen($note) >= 5 && mb_strlen($note) <= 200;
    $status = $b['booking_status'];

    // Changes the status only if it is still what we expect (stops double clicks)
    $change = function ($from, $to, $text) use ($pdo, $bid) {
        $u = $pdo->prepare('UPDATE bookings SET booking_status = ?, status_note = ? WHERE booking_id = ? AND booking_status = ?');
        $u->execute([$to, $text, $bid, $from]);
        return $u->rowCount() === 1;
    };

    if ($action === 'confirm') {
        if ($status !== 'pending') { set_flash('warning', 'This request is no longer pending.'); }
        elseif ($b['check_in_date'] < $today) { set_flash('warning', 'The check-in date has passed.'); }
        else {
            $result = 'error';
            try {
                $pdo->beginTransaction();
                $lock = $pdo->prepare('SELECT total_rooms FROM room_types WHERE room_type_id = ? FOR UPDATE');
                $lock->execute([$b['room_type_id']]);
                $total_rooms = (int)$lock->fetchColumn();
                $cur = $pdo->prepare('SELECT booking_status FROM bookings WHERE booking_id = ? FOR UPDATE');
                $cur->execute([$bid]);
                if ($cur->fetchColumn() !== 'pending') {
                    $pdo->rollBack(); $result = 'changed';
                } else {
                    $booked = max_booked_map($pdo, [(int)$b['room_type_id']], $b['check_in_date'], $b['check_out_date'], $bid)[(int)$b['room_type_id']] ?? 0;
                    if ($total_rooms - $booked < (int)$b['rooms_booked']) {
                        $pdo->rollBack(); $result = 'full';
                    } else {
                        $pdo->prepare("UPDATE bookings SET booking_status = 'confirmed', confirmed_at = NOW(), status_note = NULL WHERE booking_id = ?")->execute([$bid]);
                        $pdo->commit(); $result = 'ok';
                    }
                }
            } catch (Throwable $ex) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                error_log($ex->getMessage());
            }
            if ($result === 'ok') {
                add_notification($pdo, $trav, "Good news! Your booking $ref at $pn is confirmed (" . fmt_date($b['check_in_date']) . ' to ' . fmt_date($b['check_out_date']) . ').', 'traveller/bookings.php?tab=confirmed');
                set_flash('success', "Booking $ref confirmed. The traveller has been notified.");
            } elseif ($result === 'full') {
                set_flash('warning', "Cannot confirm $ref: not enough rooms are left for these dates. You can decline it with a reason.");
            } elseif ($result === 'changed') {
                set_flash('warning', 'This request is no longer pending.');
            } else {
                set_flash('danger', 'Something went wrong. Please try again.');
            }
        }

    } elseif ($action === 'decline') {
        if ($status !== 'pending') set_flash('warning', 'This request is no longer pending.');
        elseif (!$note_ok) set_flash('danger', 'Write a reason of 5 to 200 characters.');
        elseif ($change('pending', 'declined', $note)) {
            add_notification($pdo, $trav, "Your booking request $ref at $pn was declined: $note", 'traveller/bookings.php?tab=closed');
            set_flash('success', "Booking $ref declined and the traveller has been notified.");
        } else set_flash('warning', 'The booking status has changed. Please refresh.');

    } elseif ($action === 'cancel') {
        if ($status !== 'confirmed') set_flash('warning', 'Only confirmed bookings can be cancelled here.');
        elseif ($b['check_in_date'] <= $today) set_flash('warning', 'The check-in date has arrived. Use "Mark no-show" or "Mark completed" instead.');
        elseif (!$note_ok) set_flash('danger', 'Write a reason of 5 to 200 characters.');
        elseif ($change('confirmed', 'cancelled', 'Cancelled by the owner: ' . $note)) {
            add_notification($pdo, $trav, "Your booking $ref at $pn was cancelled by the owner: $note", 'traveller/bookings.php?tab=closed');
            set_flash('success', "Booking $ref cancelled and the traveller has been notified.");
        } else set_flash('warning', 'The booking status has changed. Please refresh.');

    } elseif ($action === 'no_show') {
        if ($status !== 'confirmed') set_flash('warning', 'Only confirmed bookings can be flagged.');
        elseif ($b['check_in_date'] > $today) set_flash('warning', 'You can flag a no-show from the check-in date.');
        elseif ($change('confirmed', 'no_show', 'Marked as no-show by the owner.')) {
            add_notification($pdo, $trav, "Your booking $ref at $pn was marked as a no-show by the owner.", 'traveller/bookings.php?tab=no_show');
            set_flash('success', "Booking $ref marked as no-show.");
        } else set_flash('warning', 'The booking status has changed. Please refresh.');

    } elseif ($action === 'complete') {
        if ($status !== 'confirmed') set_flash('warning', 'Only confirmed bookings can be completed.');
        elseif ($b['check_out_date'] > $today) set_flash('warning', 'You can mark a stay as completed from the check-out date.');
        elseif ($change('confirmed', 'completed', null)) {
            completed_notification($pdo, $bid, $trav, $pn);
            set_flash('success', "Booking $ref marked as completed. The traveller can now write a review.");
        } else set_flash('warning', 'The booking status has changed. Please refresh.');
    } else {
        set_flash('danger', 'That action is not allowed.');
    }
    redirect($back);
}

$counts = [];
foreach ($tabs as $k => $_) {
    list($fs, $fp) = booking_tab_filter($k);
    $counts[$k] = db_count($pdo, 'SELECT COUNT(*) FROM bookings b JOIN properties p ON p.property_id = b.property_id WHERE p.owner_id = ?' . $fs, array_merge([$uid], $fp));
}
list($fs, $fp) = booking_tab_filter($tab);
$st = $pdo->prepare("SELECT b.*, p.name AS property_name, r.type_name, u.full_name AS traveller_name, u.phone AS traveller_phone
                     FROM bookings b JOIN properties p ON p.property_id = b.property_id
                     JOIN room_types r ON r.room_type_id = b.room_type_id
                     JOIN users u ON u.user_id = b.traveller_id
                     WHERE p.owner_id = ?" . $fs . " ORDER BY b.created_at DESC, b.booking_id DESC");
$st->execute(array_merge([$uid], $fp));
$list = $st->fetchAll();
$today = date('Y-m-d');

$page_title = 'Bookings';
require_once '../includes/header.php';
?>
<h1 class="h3 mb-3">Bookings</h1>
<ul class="nav nav-pills mb-3">
  <?php foreach ($tabs as $k => $tb): ?>
    <li class="nav-item"><a class="nav-link <?= $tab === $k ? 'active' : '' ?>" href="<?= BASE_URL ?>owner/bookings.php?tab=<?= e($k) ?>"><?= e($tb[0]) ?> (<?= (int)$counts[$k] ?>)</a></li>
  <?php endforeach; ?>
</ul>
<div class="alert alert-secondary small">
  Confirmed bookings are marked <strong>Completed</strong> automatically 24 hours after the end of the check-out day, unless you update them first.
  Only completed bookings let the traveller write a review.
</div>

<?php if (!$list): ?><div class="alert alert-info">No bookings in this list.</div><?php endif; ?>

<?php foreach ($list as $b):
  $bd = booking_badge($b['booking_status']);
  $nights = (new DateTime($b['check_in_date']))->diff(new DateTime($b['check_out_date']))->days;
  $auto_date = date('d M Y', strtotime($b['check_out_date'] . ' +2 days'));
  $s = $b['booking_status'];
?>
  <div class="card mb-3"><div class="card-body"><div class="row g-3">
    <div class="col-md-7">
      <div class="small text-muted"><?= e(booking_ref($b['booking_id'])) ?> &middot; requested <?= e(substr($b['created_at'], 0, 16)) ?></div>
      <h2 class="h5 mb-1"><?= e($b['property_name']) ?> <span class="badge text-bg-<?= e($bd[0]) ?> fs-6 ms-1"><?= e($bd[1]) ?></span></h2>
      <div class="small mb-2"><?= e($b['type_name']) ?></div>
      <div class="small">
        <strong>Guest:</strong> <?= e($b['guest_name']) ?> &middot; <?= e($b['guest_phone']) ?><br>
        <strong>Stay:</strong> <?= e(fmt_date($b['check_in_date'])) ?> to <?= e(fmt_date($b['check_out_date'])) ?> (<?= (int)$nights ?> night<?= $nights > 1 ? 's' : '' ?>)<br>
        <strong>Guests:</strong> <?= (int)$b['adults'] ?> adult(s), <?= (int)$b['children'] ?> child(ren) &middot; <strong>Rooms:</strong> <?= (int)$b['rooms_booked'] ?><br>
        <strong>Total:</strong> <?= e(fmt_money($b['total_price'])) ?>
        <?php if ($b['special_requests']): ?><br><strong>Special requests:</strong> <?= e($b['special_requests']) ?><?php endif; ?>
        <?php if ($b['status_note']): ?><br><strong>Note:</strong> <?= e($b['status_note']) ?><?php endif; ?>
      </div>
    </div>
    <div class="col-md-5">
      <?php $hid = '<input type="hidden" name="booking_id" value="' . (int)$b['booking_id'] . '"><input type="hidden" name="tab" value="' . e($tab) . '">'; ?>

      <?php if ($s === 'pending'): ?>
        <form method="post" class="mb-2"><?= csrf_field() ?><?= $hid ?><input type="hidden" name="action" value="confirm">
          <button class="btn btn-success btn-sm">Confirm booking</button></form>
        <form method="post"><?= csrf_field() ?><?= $hid ?><input type="hidden" name="action" value="decline">
          <input type="text" class="form-control form-control-sm mb-2" name="note" maxlength="200" minlength="5" placeholder="Reason for declining (required)" required>
          <button class="btn btn-outline-danger btn-sm">Decline</button></form>

      <?php elseif ($s === 'confirmed'): ?>
        <?php if ($b['check_out_date'] <= $today): ?>
          <form method="post" class="mb-2 d-inline"><?= csrf_field() ?><?= $hid ?><input type="hidden" name="action" value="complete">
            <button class="btn btn-primary btn-sm">Mark completed</button></form>
        <?php endif; ?>
        <?php if ($b['check_in_date'] <= $today): ?>
          <form method="post" class="mb-2 d-inline" onsubmit="return confirm('Flag this booking as a no-show?');"><?= csrf_field() ?><?= $hid ?><input type="hidden" name="action" value="no_show">
            <button class="btn btn-outline-dark btn-sm">Mark no-show</button></form>
        <?php endif; ?>
        <?php if ($b['check_in_date'] > $today): ?>
          <form method="post"><?= csrf_field() ?><?= $hid ?><input type="hidden" name="action" value="cancel">
            <input type="text" class="form-control form-control-sm mb-2" name="note" maxlength="200" minlength="5" placeholder="Reason for cancelling (required)" required>
            <button class="btn btn-outline-danger btn-sm" onclick="return confirm('Cancel this confirmed booking?');">Cancel booking</button></form>
        <?php endif; ?>
        <div class="small text-muted mt-2">Auto-completes on <?= e($auto_date) ?> if you do not update it.</div>
      <?php endif; ?>
    </div>
  </div></div></div>
<?php endforeach; ?>
<?php require_once '../includes/footer.php'; ?>