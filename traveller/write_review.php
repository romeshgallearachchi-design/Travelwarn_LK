<?php
require_once '../includes/auth.php';
require_once '../includes/booking_functions.php';
require_role('traveller');
$uid = (int)$_SESSION['user_id'];
$bid = (int)($_GET['booking_id'] ?? $_POST['booking_id'] ?? 0);

$st = $pdo->prepare("SELECT b.*, p.name AS property_name, p.district, p.owner_id, p.listing_status, r.type_name, rv.review_id
                     FROM bookings b JOIN properties p ON p.property_id = b.property_id
                     JOIN room_types r ON r.room_type_id = b.room_type_id
                     LEFT JOIN reviews rv ON rv.booking_id = b.booking_id
                     WHERE b.booking_id = ? AND b.traveller_id = ?");
$st->execute([$bid, $uid]);
$b = $st->fetch();

if (!$b) { set_flash('danger', 'Booking not found.'); redirect('traveller/bookings.php'); }
if ($b['booking_status'] !== 'completed') {
    set_flash('warning', 'You can write a review only for a completed stay.');
    redirect('traveller/bookings.php');
}
if ($b['review_id']) {
    set_flash('info', 'You have already reviewed this stay. Reviews cannot be edited.');
    redirect('traveller/my_reviews.php');
}
if ($b['listing_status'] === 'removed') {
    set_flash('warning', 'This property is no longer on TravelWarn LK, so it cannot be reviewed.');
    redirect('traveller/bookings.php');
}

$stars = 0; $text = ''; $errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) {
        $errors['form'] = 'Invalid request. Please try again.';
    } else {
        $v = filter_var($_POST['star_rating'] ?? '', FILTER_VALIDATE_INT);
        if ($v === false || $v < 1 || $v > 5) $errors['star_rating'] = 'Choose a star rating from 1 to 5.';
        else $stars = $v;

        $text = str_param($_POST, 'review_text');
        $text = preg_replace("/\r\n?/", "\n", $text);
        $text = preg_replace("/\n{3,}/", "\n\n", $text);
        $len = mb_strlen($text);
        $words = count(preg_split('/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY));
        if ($len < 20 || $words < 4) $errors['review_text'] = 'Please write at least 20 characters and 4 words about your stay.';
        elseif ($len > 1000) $errors['review_text'] = 'The review must be 1000 characters or fewer.';
    }

    if (!$errors) {
        try {
            $pdo->prepare("INSERT INTO reviews (booking_id, traveller_id, property_id, star_rating, review_text, review_status, ai_status)
                           VALUES (?, ?, ?, ?, ?, 'visible', 'pending')")
                ->execute([$bid, $uid, $b['property_id'], $stars, $text]);
            $review_id = (int)$pdo->lastInsertId();
            add_notification($pdo, (int)$b['owner_id'], "New $stars-star review for {$b['property_name']}. You can reply to it.", 'owner/reviews.php');
            set_flash('success', 'Thank you! Your review has been published.');
            redirect('traveller/my_reviews.php');
        } catch (PDOException $ex) {
            if ($ex->getCode() === '23000') {
                set_flash('info', 'You have already reviewed this stay. Reviews cannot be edited.');
                redirect('traveller/my_reviews.php');
            }
            error_log($ex->getMessage());
            $errors['form'] = 'Something went wrong. Please try again.';
        }
    }
}

$labels = [1 => 'Very poor', 2 => 'Poor', 3 => 'Average', 4 => 'Good', 5 => 'Excellent'];
$page_title = 'Write a review';
require_once '../includes/header.php';
?>
<a href="<?= BASE_URL ?>traveller/bookings.php?tab=completed" class="small">&larr; Back to my bookings</a>
<h1 class="h3 my-3">Write a review</h1>

<div class="card mb-3"><div class="card-body">
  <strong><?= e($b['property_name']) ?></strong> &middot; <?= e($b['district']) ?><br>
  <span class="small text-muted"><?= e($b['type_name']) ?> &middot; <?= e(fmt_date($b['check_in_date'])) ?> to <?= e(fmt_date($b['check_out_date'])) ?> &middot; <?= e(booking_ref($b['booking_id'])) ?></span>
</div></div>

<?php if (isset($errors['form'])): ?><div class="alert alert-danger"><?= e($errors['form']) ?></div>
<?php elseif ($errors): ?><div class="alert alert-danger">Please fix the problems below.</div><?php endif; ?>

<form method="post" novalidate>
  <?= csrf_field() ?>
  <input type="hidden" name="booking_id" value="<?= (int)$bid ?>">
  <div class="card mb-3"><div class="card-body">
    <div class="mb-4">
      <div class="form-label fw-bold">Your rating</div>
      <div class="btn-group flex-wrap" role="group" aria-label="Star rating">
        <?php foreach ($labels as $n => $lbl): ?>
          <input type="radio" class="btn-check" name="star_rating" id="star<?= $n ?>" value="<?= $n ?>" <?= $stars === $n ? 'checked' : '' ?> required>
          <label class="btn btn-outline-primary" for="star<?= $n ?>"><strong><?= $n ?></strong><br><small><?= e($lbl) ?></small></label>
        <?php endforeach; ?>
      </div>
      <?php if (isset($errors['star_rating'])): ?><div class="text-danger small mt-1"><?= e($errors['star_rating']) ?></div><?php endif; ?>
    </div>
    <div class="mb-3">
      <label class="form-label fw-bold" for="review_text">Your experience</label>
      <textarea class="form-control<?= isset($errors['review_text']) ? ' is-invalid' : '' ?>" id="review_text" name="review_text" rows="7"
                maxlength="1000" data-counter="rcount" required
                placeholder="Tell other travellers what to expect: the room, the price and any extra charges, noise, safety, access to the property, cleanliness..."><?= e($text) ?></textarea>
      <?php if (isset($errors['review_text'])): ?><div class="invalid-feedback"><?= e($errors['review_text']) ?></div><?php endif; ?>
      <div class="form-text"><span id="rcount">0</span> / 1000 characters</div>
    </div>
  </div></div>
  <div class="alert alert-info small">
    Your review will be published with a <strong>Verified stay</strong> badge and cannot be edited after you submit it.
    Practical issues mentioned in reviews are shown to other travellers as warnings, together with your original sentence.
  </div>
  <button class="btn btn-primary">Submit review</button>
  <a class="btn btn-outline-secondary" href="<?= BASE_URL ?>traveller/bookings.php?tab=completed">Cancel</a>
</form>
<?php require_once '../includes/footer.php'; ?>