<?php
require_once '../includes/auth.php';
require_once '../includes/lists.php';
require_role('admin');

$tabs = ['pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected', 'suspended' => 'Suspended', 'all' => 'All'];
$status = array_key_exists($_GET['status'] ?? '', $tabs) ? $_GET['status'] : 'pending';

$counts = [];
foreach (['pending','approved','rejected','suspended'] as $s) {
    $counts[$s] = db_count($pdo, 'SELECT COUNT(*) FROM properties WHERE listing_status = ?', [$s]);
}
$counts['all'] = array_sum($counts);

$sql = "SELECT p.*, u.full_name AS owner_name, u.email AS owner_email,
               (SELECT COUNT(*) FROM room_types r WHERE r.property_id = p.property_id) AS room_count
        FROM properties p JOIN users u ON u.user_id = p.owner_id
        WHERE p.listing_status <> 'removed'";
$params = [];
if ($status !== 'all') { $sql .= ' AND p.listing_status = ?'; $params[] = $status; }
$sql .= ' ORDER BY p.created_at DESC';
$st = $pdo->prepare($sql);
$st->execute($params);
$props = $st->fetchAll();

$badge = ['pending'=>'warning','approved'=>'success','rejected'=>'danger','suspended'=>'dark'];
$page_title = 'Properties';
require_once '../includes/header.php';
?>
<h1 class="h3 mb-3">Properties</h1>
<ul class="nav nav-pills mb-3">
  <?php foreach ($tabs as $k => $label): ?>
    <li class="nav-item"><a class="nav-link <?= $status === $k ? 'active' : '' ?>" href="<?= BASE_URL ?>admin/properties.php?status=<?= $k ?>">
      <?= $label ?> (<?= (int)$counts[$k] ?>)</a></li>
  <?php endforeach; ?>
</ul>

<div class="table-responsive">
<table class="table table-bordered align-middle bg-white">
  <thead class="table-light"><tr><th>Photo</th><th>Property</th><th>Owner</th><th>District / type</th><th>Room types</th><th>Added</th><th>Status</th><th></th></tr></thead>
  <tbody>
  <?php if (!$props): ?><tr><td colspan="8" class="text-center text-muted">No properties in this list.</td></tr><?php endif; ?>
  <?php foreach ($props as $p): ?>
    <tr>
      <td style="width:110px"><?php if ($p['main_image']): ?><img src="<?= BASE_URL . e($p['main_image']) ?>" class="gallery-thumb rounded" alt="Building photo"><?php endif; ?></td>
      <td><?= e($p['name']) ?></td>
      <td><?= e($p['owner_name']) ?><div class="small text-muted"><?= e($p['owner_email']) ?></div></td>
      <td><?= e($p['district']) ?><div class="small text-muted"><?= e($PROPERTY_TYPES[$p['property_type']]) ?></div></td>
      <td><?= (int)$p['room_count'] ?></td>
      <td><?= e(substr($p['created_at'], 0, 10)) ?></td>
      <td><span class="badge text-bg-<?= $badge[$p['listing_status']] ?>"><?= e(ucfirst($p['listing_status'])) ?></span></td>
      <td><a class="btn btn-primary btn-sm" href="<?= BASE_URL ?>admin/property_view.php?id=<?= (int)$p['property_id'] ?>">Review</a></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<?php require_once '../includes/footer.php'; ?>