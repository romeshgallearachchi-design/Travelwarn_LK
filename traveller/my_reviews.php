<?php
require_once '../includes/auth.php';
require_once '../includes/booking_functions.php';
require_role('traveller');
$uid = (int)$_SESSION['user_id'];

$st = $pdo->prepare("SELECT b.booking_id, b.check_in_date, b.check_out_date, p.name AS property_name, p.property_id
                     FROM bookings b JOIN properties p ON p.property_id = b.property_id
                     LEFT JOIN reviews rv ON rv.booking_id = b.booking_id
                     WHERE b.traveller_id = ? AND b.booking_status = 'completed' AND rv.review_id IS NULL AND p.listing_status <> 'removed'
                     ORDER BY b.check_out_date DESC");
$st->execute([$uid]);
$waiting = $st->fetchAll();

$st = $pdo->prepare("SELECT rv.*, p.name AS property_name, b.check_in_date, b.check_out_date
                     FROM reviews rv JOIN properties p ON p.property_id = rv.property_id
                     JOIN bookings b ON b.booking_id = rv.booking_id
                     WHERE rv.traveller_id = ? AND rv.review_status <> 'removed'
                     ORDER BY rv.created_at DESC, rv.review_id DESC");
$st->execute([$uid]);
$reviews = $st->fetchAll();

$page_title = 'My reviews';
require_once '../includes/header.php';
?>
<h1 class="h3 mb-3">My reviews</h1>

<?php if ($waiting): ?>
  <div class="card mb-4 border-primary"><div class="card-body">
    <h2 class="h5">Stays waiting for your review</h2>
    <?php foreach ($waiting as $w): ?>
      <div class="d-flex flex-wrap justify-content-between align-items-center border-top pt-2 mt-2">
        <div><strong><?= e($w['property_name']) ?></strong>
          <span class="small text-muted">&middot; <?= e(fmt_date($w['check_in_date'])) ?> to <?= e(fmt_date($w['check_out_date'])) ?></span></div>
        <a class="btn btn-primary btn-sm" href="<?= BASE_URL ?>traveller/write_review.php?booking_id=<?= (int)$w['booking_id'] ?>">Write a review</a>
      </div>
    <?php endforeach; ?>
  </div></div>
<?php endif; ?>

<?php if (!$reviews): ?><div class="alert alert-info">You have not written any reviews yet.</div><?php endif; ?>

<?php foreach ($reviews as $rv): ?>
  <div class="card mb-3"><div class="card-body">
    <div class="d-flex justify-content-between flex-wrap gap-2">
      <div>
        <a href="<?= BASE_URL ?>property.php?id=<?= (int)$rv['property_id'] ?>" class="h5 text-decoration-none"><?= e($rv['property_name']) ?></a>
        <div class="small text-muted">Stay: <?= e(fmt_date($rv['check_in_date'])) ?> to <?= e(fmt_date($rv['check_out_date'])) ?> &middot; reviewed <?= e(substr($rv['created_at'], 0, 10)) ?></div>
      </div>
      <div><span class="score-box"><?= (int)$rv['star_rating'] ?></span> <span class="small text-muted">/ 5</span>
        <span class="badge text-bg-success ms-1">Verified stay</span></div>
    </div>
    <?php if ($rv['review_status'] === 'hidden'): ?>
      <div class="alert alert-warning py-2 small mt-2 mb-2">This review is hidden from other travellers after a report was checked by the admin.</div>
    <?php endif; ?>
    <p class="mt-2 mb-2"><?= nl2br(e($rv['review_text'])) ?></p>
    <?php if ($rv['owner_reply']): ?>
      <div class="bg-light rounded p-2 small">
        <strong>Reply from the owner</strong> (<?= e(substr($rv['owner_reply_at'], 0, 10)) ?>):<br><?= nl2br(e($rv['owner_reply'])) ?>
      </div>
    <?php else: ?>
      <div class="small text-muted">The owner has not replied yet.</div>
    <?php endif; ?>
  </div></div>
<?php endforeach; ?>
<?php require_once '../includes/footer.php'; ?>