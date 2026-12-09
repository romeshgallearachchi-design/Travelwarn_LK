<?php
// The page must set $list_role ('traveller' or 'owner') before including this file
require_once __DIR__ . '/auth.php';
require_role('admin');

$is_owner     = ($list_role === 'owner');
$self         = $is_owner ? 'owners.php' : 'travellers.php';
$noun         = $is_owner ? 'owner' : 'traveller';
$report_page  = $is_owner ? 'owner/reports.php' : 'traveller/reports.php';
$extra_label  = $is_owner ? 'Properties' : 'Bookings';

function load_user($pdo, $id, $role) {
    $st = $pdo->prepare("SELECT * FROM users WHERE user_id = ? AND role = ? AND account_status <> 'removed'");
    $st->execute([$id, $role]);
    return $st->fetch();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $qs   = preg_replace('/[^a-zA-Z0-9=&%+_.\-]/', '', $_POST['back'] ?? '');
    $back = 'admin/' . $self . ($qs !== '' ? '?' . $qs : '');

    if (!csrf_check()) { set_flash('danger', 'Invalid request. Please try again.'); redirect($back); }
    $action = $_POST['action'] ?? '';
    $u = load_user($pdo, (int)($_POST['user_id'] ?? 0), $list_role);
    if (!$u) { set_flash('danger', 'User not found.'); redirect($back); }

    if ($action === 'suspend' && $u['account_status'] === 'active') {
        $pdo->prepare("UPDATE users SET account_status = 'suspended' WHERE user_id = ?")->execute([$u['user_id']]);
        set_flash('success', $u['full_name'] . ' has been suspended and can no longer log in.');

    } elseif ($action === 'activate' && $u['account_status'] === 'suspended') {
        $pdo->prepare("UPDATE users SET account_status = 'active' WHERE user_id = ?")->execute([$u['user_id']]);
        add_notification($pdo, $u['user_id'], 'Your account has been activated again by the admin.');
        set_flash('success', $u['full_name'] . ' is active again.');

    } elseif ($action === 'remove') {
        $today = date('Y-m-d');
        if ($is_owner) {
            $n = db_count($pdo, "SELECT COUNT(*) FROM bookings b JOIN properties p ON p.property_id = b.property_id
                                 WHERE p.owner_id = ? AND b.booking_status IN ('pending','confirmed') AND b.check_out_date >= ?",
                          [$u['user_id'], $today]);
        } else {
            $n = db_count($pdo, "SELECT COUNT(*) FROM bookings WHERE traveller_id = ?
                                 AND booking_status IN ('pending','confirmed') AND check_out_date >= ?", [$u['user_id'], $today]);
        }
        if ($n > 0) {
            set_flash('warning', "{$u['full_name']} has $n active booking(s) and cannot be removed yet. Suspend the account instead.");
        } else {
            try {
                $pdo->beginTransaction();
                $pdo->prepare("UPDATE users SET account_status = 'removed' WHERE user_id = ?")->execute([$u['user_id']]);
                if ($is_owner) {
                    $pdo->prepare("UPDATE properties SET listing_status = 'removed' WHERE owner_id = ?")->execute([$u['user_id']]);
                }
                $pdo->commit();
                set_flash('success', 'The account of ' . $u['full_name'] . ' has been removed.');
            } catch (Throwable $ex) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                error_log($ex->getMessage());
                set_flash('danger', 'Could not remove the account. Please try again.');
            }
        }

    } elseif ($action === 'send_report') {
        $subject = trim($_POST['subject'] ?? '');
        $text    = trim($_POST['message_text'] ?? '');
        if (mb_strlen($subject) < 3 || mb_strlen($subject) > 150) {
            set_flash('danger', 'The subject must be 3 to 150 characters.');
        } elseif (mb_strlen($text) < 10 || mb_strlen($text) > 2000) {
            set_flash('danger', 'The message must be 10 to 2000 characters.');
        } else {
            $pdo->prepare("INSERT INTO messages (sender_id, receiver_id, message_type, subject, message_text) VALUES (?, ?, 'report', ?, ?)")
                ->execute([$_SESSION['user_id'], $u['user_id'], $subject, $text]);
            add_notification($pdo, $u['user_id'], 'You received a report message from the admin: ' . $subject, $report_page);
            set_flash('success', 'Report message sent to ' . $u['full_name'] . '.');
        }
    } else {
        set_flash('danger', 'That action is not allowed.');
    }
    redirect($back);
}

// ----- Counts and list -----
$total  = db_count($pdo, "SELECT COUNT(*) FROM users WHERE role = ? AND account_status <> 'removed'", [$list_role]);
$active = db_count($pdo, "SELECT COUNT(*) FROM users WHERE role = ? AND account_status = 'active'", [$list_role]);
$susp   = db_count($pdo, "SELECT COUNT(*) FROM users WHERE role = ? AND account_status = 'suspended'", [$list_role]);

$status = in_array($_GET['status'] ?? '', ['active', 'suspended'], true) ? $_GET['status'] : 'all';
$q = trim($_GET['q'] ?? '');

$extra = $is_owner
    ? "(SELECT COUNT(*) FROM properties p WHERE p.owner_id = u.user_id AND p.listing_status <> 'removed')"
    : "(SELECT COUNT(*) FROM bookings b WHERE b.traveller_id = u.user_id)";
$sql = "SELECT u.*, $extra AS extra_count FROM users u WHERE u.role = ? AND u.account_status <> 'removed'";
$params = [$list_role];
if ($status !== 'all') { $sql .= ' AND u.account_status = ?'; $params[] = $status; }
if ($q !== '') { $sql .= ' AND (u.full_name LIKE ? OR u.email LIKE ?)'; $params[] = "%$q%"; $params[] = "%$q%"; }
$sql .= ' ORDER BY u.created_at DESC';
$st = $pdo->prepare($sql);
$st->execute($params);
$users = $st->fetchAll();
$back_qs = $_SERVER['QUERY_STRING'] ?? '';

$page_title = ucfirst($noun) . ' accounts';
require_once __DIR__ . '/header.php';
?>
<h1 class="h3 mb-3"><?= ucfirst($noun) ?> accounts</h1>

<div class="row g-3 mb-4">
  <div class="col-md-4"><div class="card"><div class="card-body"><div class="text-muted small">Total <?= $noun ?> accounts</div><div class="stat-number"><?= $total ?></div></div></div></div>
  <div class="col-md-4"><div class="card"><div class="card-body"><div class="text-muted small">Active</div><div class="stat-number"><?= $active ?></div></div></div></div>
  <div class="col-md-4"><div class="card"><div class="card-body"><div class="text-muted small">Suspended</div><div class="stat-number"><?= $susp ?></div></div></div></div>
</div>

<form method="get" class="row g-2 mb-3">
  <div class="col-md-5"><input type="text" class="form-control" name="q" placeholder="Search by name or email" value="<?= e($q) ?>"></div>
  <div class="col-md-3">
    <select class="form-select" name="status">
      <option value="all" <?= $status === 'all' ? 'selected' : '' ?>>All accounts</option>
      <option value="active" <?= $status === 'active' ? 'selected' : '' ?>>Active only</option>
      <option value="suspended" <?= $status === 'suspended' ? 'selected' : '' ?>>Suspended only</option>
    </select>
  </div>
  <div class="col-md-4"><button class="btn btn-primary">Filter</button> <a class="btn btn-outline-secondary" href="<?= BASE_URL ?>admin/<?= $self ?>">Reset</a></div>
</form>

<div class="table-responsive">
<table class="table table-bordered table-hover align-middle bg-white">
  <thead class="table-light"><tr>
    <th>ID</th><th>Name</th><th>Email</th><th>Contact</th><th>Country</th><th>Birth date</th><th>Registered</th>
    <th><?= $extra_label ?></th><th>Status</th><th>Actions</th>
  </tr></thead>
  <tbody>
  <?php if (!$users): ?><tr><td colspan="10" class="text-center text-muted">No accounts found.</td></tr><?php endif; ?>
  <?php foreach ($users as $u): ?>
    <tr>
      <td><?= (int)$u['user_id'] ?></td>
      <td><?= e($u['full_name']) ?></td>
      <td><?= e($u['email']) ?></td>
      <td><?= e($u['phone']) ?></td>
      <td><?= e($u['country']) ?></td>
      <td><?= e($u['birth_date']) ?></td>
      <td><?= e(substr($u['created_at'], 0, 10)) ?></td>
      <td><?= (int)$u['extra_count'] ?></td>
      <td><?= $u['account_status'] === 'active' ? '<span class="badge text-bg-success">Active</span>' : '<span class="badge text-bg-warning">Suspended</span>' ?></td>
      <td class="text-nowrap">
        <form method="post" class="d-inline">
          <?= csrf_field() ?>
          <input type="hidden" name="user_id" value="<?= (int)$u['user_id'] ?>">
          <input type="hidden" name="back" value="<?= e($back_qs) ?>">
          <?php if ($u['account_status'] === 'active'): ?>
            <input type="hidden" name="action" value="suspend">
            <button class="btn btn-outline-warning btn-sm" onclick="return confirm('Suspend this account?');">Suspend</button>
          <?php else: ?>
            <input type="hidden" name="action" value="activate">
            <button class="btn btn-outline-success btn-sm">Activate</button>
          <?php endif; ?>
        </form>
        <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#reportModal"
                data-user-id="<?= (int)$u['user_id'] ?>" data-user-name="<?= e($u['full_name']) ?>">Send report</button>
        <form method="post" class="d-inline" onsubmit="return confirm('Remove this account? This cannot be undone from the website.');">
          <?= csrf_field() ?>
          <input type="hidden" name="user_id" value="<?= (int)$u['user_id'] ?>">
          <input type="hidden" name="back" value="<?= e($back_qs) ?>">
          <input type="hidden" name="action" value="remove">
          <button class="btn btn-outline-danger btn-sm">Remove</button>
        </form>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<p class="small text-muted">Removed accounts are hidden from this table and are not counted. Suspending blocks login but keeps the account.</p>

<div class="modal fade" id="reportModal" tabindex="-1" aria-labelledby="reportModalLabel" aria-hidden="true">
  <div class="modal-dialog"><div class="modal-content">
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="send_report">
      <input type="hidden" name="user_id" id="reportUserId" value="">
      <input type="hidden" name="back" value="<?= e($back_qs) ?>">
      <div class="modal-header">
        <h2 class="modal-title h5" id="reportModalLabel">Send report message to <span id="reportUserName"></span></h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3"><label class="form-label" for="subject">Subject</label>
          <input type="text" class="form-control" id="subject" name="subject" maxlength="150" required></div>
        <div class="mb-3"><label class="form-label" for="message_text">Message</label>
          <textarea class="form-control" id="message_text" name="message_text" rows="5" maxlength="2000" required></textarea></div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-primary">Send</button>
      </div>
    </form>
  </div></div>
</div>
<?php require_once __DIR__ . '/footer.php'; ?>