<?php
require_once __DIR__ . '/auth.php';
require_login();
$uid = (int)$_SESSION['user_id'];

$st = $pdo->prepare('SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC, notification_id DESC LIMIT 50');
$st->execute([$uid]);
$items = $st->fetchAll();
$pdo->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = ?')->execute([$uid]);   // seen now

$page_title = 'Notifications';
require_once __DIR__ . '/header.php';
?>
<h1 class="h3 mb-3">Notifications</h1>
<?php if (!$items): ?><div class="alert alert-info">You have no notifications.</div><?php endif; ?>
<div class="list-group">
<?php foreach ($items as $n): ?>
  <div class="list-group-item <?= $n['is_read'] ? '' : 'list-group-item-primary' ?>">
    <div class="d-flex justify-content-between">
      <div>
        <?php if ($n['link']): ?><a href="<?= BASE_URL . e($n['link']) ?>"><?= e($n['message']) ?></a>
        <?php else: ?><?= e($n['message']) ?><?php endif; ?>
      </div>
      <small class="text-muted ms-3 text-nowrap"><?= e(substr($n['created_at'], 0, 16)) ?></small>
    </div>
  </div>
<?php endforeach; ?>
</div>
<?php require_once __DIR__ . '/footer.php'; ?>