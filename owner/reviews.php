<?php
require_once '../includes/auth.php';
require_once '../includes/booking_functions.php';
require_role('owner');
$uid = (int)$_SESSION['user_id'];

$st = $pdo->prepare("SELECT property_id, name FROM properties WHERE owner_id = ? AND listing_status <> 'removed' ORDER BY name");
$st->execute([$uid]);
$props = $st->fetchAll();
$prop_ids = array_map('intval', array_column($props, 'property_id'));

$fp = (int)($_GET['property_id'] ?? $_POST['property_id'] ?? 0);
if ($fp && !in_array($fp, $prop_ids, true)) $fp = 0;
$only_new = !empty($_GET['unanswered']) || !empty($_POST['unanswered']);
$back = 'owner/reviews.php?' . http_build_query(array_filter(['property_id' => $fp, 'unanswered' => $only_new ? 1 : 0]));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) { set_flash('danger', 'Invalid request. Please try again.'); redirect($back); }
    $rid = (int)($_POST['review_id'] ?? 0);
    $reply = str_param($_POST, 'reply');
    $reply = preg_replace("/\r\n?/", "\n", $reply);

    $st = $pdo->prepare("SELECT rv.*, p.name AS property_name FROM reviews rv JOIN properties p ON p.property_id = rv.property_id
                         WHERE rv.review_id = ? AND p.owner_id = ? AND rv.review_status = 'visible'");
    $st->execute([$rid, $uid]);
    $rv = $st->fetch();

    if (!$rv) set_flash('danger', 'Review not found.');
    elseif ($rv['owner_reply'] !== null) set_flash('warning', 'You have already replied to this review. Replies cannot be edited.');
    elseif (mb_strlen($reply) < 5 || mb_strlen($reply) > 500) set_flash('danger', 'The reply must be 5 to 500 characters.');
    else {
        $u = $pdo->prepare('UPDATE reviews SET owner_reply = ?, owner_reply_at = NOW() WHERE review_id = ? AND owner_reply IS NULL');
        $u->execute([$reply, $rid]);
        if ($u->rowCount() === 1) {
            add_notification($pdo, (int)$rv['traveller_id'], "The owner of {$rv['property_name']} replied to your review.", 'traveller/my_reviews.php');
            set_flash('success', 'Your reply has been published.');
        } else set_flash('warning', 'You have already replied to this review.');
    }
    redirect($back);
}

$summary = [];
if ($prop_ids) {
    $st = $pdo->prepare("SELECT property_id, AVG(star_rating) AS avg_rating, COUNT(*) AS cnt FROM reviews
                         WHERE review_status = 'visible' AND property_id IN (" . implode(',', array_fill(0, count($prop_ids), '?')) . ") GROUP BY property_id");
    $st->execute($prop_ids);
    foreach ($st->fetchAll() as $s) { $summary[(int)$s['property_id']] = $s; }
}

$sql = "SELECT rv.*, p.name AS property_name, u.full_name AS traveller_name, b.check_in_date, b.check_out_date, r.type_name
        FROM reviews rv JOIN properties p ON p.property_id = rv.property_id
        JOIN users u ON u.user_id = rv.traveller_id
        JOIN bookings b ON b.booking_id = rv.booking_id
        JOIN room_types r ON r.room_type_id = b.room_type_id
        WHERE p.owner_id = ? AND rv.review_status = 'visible'";
$params = [$uid];
if ($fp) { $sql .= ' AND rv.property_id = ?'; $params[] = $fp; }
if ($only_new) { $sql .= ' AND rv.owner_reply IS NULL'; }
$sql .= ' ORDER BY rv.created_at DESC, rv.review_id DESC';
$st = $pdo->prepare($sql);
$st->execute($params);
$list = $st->fetchAll();

$page_title = 'Guest reviews';
require_once '../includes/header.php';
?>
<h1 class="h3 mb-3">Guest reviews</h1>

<?php if ($summary): ?>
<div class="row g-3 mb-3">
  <?php foreach ($props as $p): $s = $summary[(int)$p['property_id']] ?? null; ?>
    <div class="col-md-4"><div class="card"><div class="card-body">
      <div class="small text-muted"><?= e($p['name']) ?></div>
      <?php if ($s): ?><span class="score-box"><?= number_format((float)$s['avg_rating'], 1) ?></span> <span class="small text-muted"><?= (int)$s['cnt'] ?> review(s)</span>
      <?php else: ?><span class="small text-muted">No reviews yet</span><?php endif; ?>
    </div></div></div>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<form method="get" class="row g-2 mb-3">
  <div class="col-md-5">
    <select class="form-select" name="property_id" aria-label="Property">
      <option value="0">All my properties</option>
      <?php foreach ($props as $p): ?><option value="<?= (int)$p['property_id'] ?>" <?= $fp === (int)$p['property_id'] ? 'selected' : '' ?>><?= e($p['name']) ?></option><?php endforeach; ?>
    </select>
  </div>
  <div class="col-md-4 d-flex align-items-center">
    <div class="form-check"><input class="form-check-input" type="checkbox" name="unanswered" id="unanswered" value="1" <?= $only_new ? 'checked' : '' ?>>
      <label class="form-check-label" for="unanswered">Waiting for my reply only</label></div>
  </div>
  <div class="col-md-3"><button class="btn btn-primary">Filter</button> <a class="btn btn-outline-secondary" href="<?= BASE_URL ?>owner/reviews.php">Reset</a></div>
</form>

<?php if (!$list): ?><div class="alert alert-info">No reviews found.</div><?php endif; ?>

<?php foreach ($list as $rv): $first = explode(' ', trim($rv['traveller_name']))[0]; ?>
  <div class="card mb-3"><div class="card-body">
    <div class="d-flex justify-content-between flex-wrap gap-2">
      <div>
        <strong><?= e($rv['property_name']) ?></strong>
        <div class="small text-muted"><?= e($first) ?> &middot; <?= e($rv['type_name']) ?> &middot; stayed <?= e(fmt_date($rv['check_in_date'])) ?> to <?= e(fmt_date($rv['check_out_date'])) ?> &middot; reviewed <?= e(substr($rv['created_at'], 0, 10)) ?></div>
      </div>
      <div><span class="score-box"><?= (int)$rv['star_rating'] ?></span> <span class="small text-muted">/ 5</span></div>
    </div>
    <p class="mt-2 mb-2"><?= nl2br(e($rv['review_text'])) ?></p>
    <?php if ($rv['owner_reply']): ?>
      <div class="bg-light rounded p-2 small"><strong>Your reply</strong> (<?= e(substr($rv['owner_reply_at'], 0, 10)) ?>):<br><?= nl2br(e($rv['owner_reply'])) ?></div>
    <?php else: ?>
      <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="review_id" value="<?= (int)$rv['review_id'] ?>">
        <input type="hidden" name="property_id" value="<?= (int)$fp ?>">
        <?php if ($only_new): ?><input type="hidden" name="unanswered" value="1"><?php endif; ?>
        <label class="form-label small" for="reply<?= (int)$rv['review_id'] ?>">Reply (one reply only, it cannot be edited)</label>
        <textarea class="form-control mb-2" id="reply<?= (int)$rv['review_id'] ?>" name="reply" rows="2" minlength="5" maxlength="500" required></textarea>
        <button class="btn btn-primary btn-sm">Publish reply</button>
      </form>
    <?php endif; ?>
  </div></div>
<?php endforeach; ?>
<?php require_once '../includes/footer.php'; ?>