<?php
require_once __DIR__ . '/auth.php';
require_login();
$uid = (int)$_SESSION['user_id'];

$st = $pdo->prepare("SELECT m.* FROM messages m WHERE m.receiver_id = ? AND m.message_type = 'report'
                     ORDER BY m.created_at DESC, m.message_id DESC");
$st->execute([$uid]);
$items = $st->fetchAll();
$pdo->prepare("UPDATE messages SET is_read = 1 WHERE receiver_id = ? AND message_type = 'report'")->execute([$uid]);

$page_title = 'Reports from admin';
require_once __DIR__ . '/header.php';
?>
<h1 class="h3 mb-3">Reports from admin</h1>
<?php if (!$items): ?><div class="alert alert-info">You have no reports.</div><?php endif; ?>
<?php foreach ($items as $m): ?>
  <div class="card mb-3"><div class="card-body">
    <div class="d-flex justify-content-between">
      <h2 class="h6 mb-1"><?= e($m['subject']) ?> <?php if (!$m['is_read']): ?><span class="badge text-bg-primary">New</span><?php endif; ?></h2>
      <small class="text-muted"><?= e(substr($m['created_at'], 0, 16)) ?></small>
    </div>
    <div class="small text-muted mb-2">From: TravelWarn LK admin</div>
    <p class="mb-0"><?= nl2br(e($m['message_text'])) ?></p>
  </div></div>
<?php endforeach; ?>
<?php require_once __DIR__ . '/footer.php'; ?>