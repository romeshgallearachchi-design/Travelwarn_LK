<?php
require_once '../includes/auth.php';
require_once '../includes/lists.php';
require_once '../includes/property_helpers.php';
require_role('owner');
$uid = (int)$_SESSION['user_id'];
$pid = (int)($_GET['id'] ?? $_POST['id'] ?? 0);

$st = $pdo->prepare("SELECT * FROM properties WHERE property_id = ? AND owner_id = ? AND listing_status <> 'removed'");
$st->execute([$pid, $uid]);
$prop = $st->fetch();
if (!$prop) { set_flash('danger', 'Property not found.'); redirect('owner/properties.php'); }
if ($prop['listing_status'] === 'suspended') {
    set_flash('warning', 'This property is suspended by the admin and cannot be edited. Please contact the admin.');
    redirect('owner/properties.php');
}

$st = $pdo->prepare('SELECT * FROM property_images WHERE property_id = ? ORDER BY image_id');
$st->execute([$pid]);
$images = $st->fetchAll();
$st = $pdo->prepare('SELECT facility_id FROM property_facilities WHERE property_id = ?');
$st->execute([$pid]);
$facility_list = $pdo->query('SELECT facility_id, facility_name FROM facilities ORDER BY facility_name')->fetchAll();

$p = ['name'=>$prop['name'], 'district'=>$prop['district'], 'property_type'=>$prop['property_type'],
      'address'=>$prop['address'], 'description'=>$prop['description'], 'surroundings'=>$prop['surroundings'] ?? '',
      'checkin_time'=>$prop['checkin_time'] ? substr($prop['checkin_time'], 0, 5) : '',
      'checkout_time'=>$prop['checkout_time'] ? substr($prop['checkout_time'], 0, 5) : '',
      'facilities'=>array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN))];
$errors = []; $img_errors = []; $saved = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) {
        $errors['form'] = 'Invalid request, or the photos were too large. Please try again.';
    } else {
        $p = read_property_input();
        $errors = validate_property($p, $DISTRICTS, $PROPERTY_TYPES, $pdo);

        $paths_by_id = array_column($images, 'image_path', 'image_id');
        $del = array_values(array_intersect(array_map('intval', (array)($_POST['delete_images'] ?? [])), array_keys($paths_by_id)));
        $remaining = count($images) - count($del);
        list($img_errors, $valid) = validate_images('images', MAX_IMAGES - $remaining);
        if ($remaining + count($valid) < 1) $img_errors[] = 'A property needs at least one photo.';
        $chosen_main = (int)($_POST['main_image'] ?? 0);

        if (!$errors && !$img_errors) {
            $main_changed = $chosen_main && isset($paths_by_id[$chosen_main]) && $paths_by_id[$chosen_main] !== $prop['main_image'];
            $significant = $p['name'] !== $prop['name'] || $p['district'] !== $prop['district']
                || $p['property_type'] !== $prop['property_type'] || $p['description'] !== $prop['description']
                || $del || $valid || $main_changed;

            $new_status = $prop['listing_status'];
            if ($prop['listing_status'] === 'rejected' || ($prop['listing_status'] === 'approved' && $significant)) $new_status = 'pending';
            $note = ($new_status === 'pending' && $prop['listing_status'] !== 'pending') ? null : $prop['admin_note'];

            $main_path = $prop['main_image'];
            if ($chosen_main && isset($paths_by_id[$chosen_main]) && !in_array($chosen_main, $del, true)) $main_path = $paths_by_id[$chosen_main];
            foreach ($del as $d) { if ($paths_by_id[$d] === $main_path) $main_path = null; }

            $new_paths = [];
            try {
                $pdo->beginTransaction();
                $pdo->prepare('UPDATE properties SET name=?, district=?, property_type=?, address=?, description=?, surroundings=?,
                               checkin_time=?, checkout_time=?, listing_status=?, admin_note=? WHERE property_id=? AND owner_id=?')
                    ->execute([$p['name'], $p['district'], $p['property_type'], $p['address'], $p['description'],
                               $p['surroundings'] !== '' ? $p['surroundings'] : null,
                               $p['checkin_time'] !== '' ? $p['checkin_time'] : null,
                               $p['checkout_time'] !== '' ? $p['checkout_time'] : null,
                               $new_status, $note, $pid, $uid]);

                $pdo->prepare('DELETE FROM property_facilities WHERE property_id = ?')->execute([$pid]);
                $sf = $pdo->prepare('INSERT INTO property_facilities (property_id, facility_id) VALUES (?, ?)');
                foreach ($p['facilities'] as $fid) { $sf->execute([$pid, $fid]); }

                $sd = $pdo->prepare('DELETE FROM property_images WHERE image_id = ? AND property_id = ?');
                foreach ($del as $d) { $sd->execute([$d, $pid]); }

                $new_paths = store_images($valid, $pid);
                if (count($new_paths) !== count($valid)) throw new Exception('Photo upload failed');
                $si = $pdo->prepare('INSERT INTO property_images (property_id, image_path) VALUES (?, ?)');
                foreach ($new_paths as $np) { $si->execute([$pid, $np]); }

                if ($main_path === null) {
                    $q = $pdo->prepare('SELECT image_path FROM property_images WHERE property_id = ? ORDER BY image_id LIMIT 1');
                    $q->execute([$pid]);
                    $main_path = $q->fetchColumn() ?: null;
                }
                $pdo->prepare('UPDATE properties SET main_image = ? WHERE property_id = ?')->execute([$main_path, $pid]);
                $pdo->commit();
                $saved = true;
            } catch (Throwable $ex) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                foreach ($new_paths as $np) { delete_image_file($np); }
                error_log($ex->getMessage());
                $errors['form'] = 'Something went wrong while saving. Please try again.';
            }

            if ($saved) {
                foreach ($del as $d) { delete_image_file($paths_by_id[$d]); }
                if ($new_status === 'pending' && $prop['listing_status'] !== 'pending') {
                    notify_admins($pdo, 'Property "' . $p['name'] . '" was updated and needs approval again.', 'admin/properties.php');
                    set_flash('warning', 'Saved. Because of the changes, the property is waiting for admin approval again.');
                } else {
                    set_flash('success', 'Property details saved.');
                }
                redirect('owner/properties.php');
            }
        }
    }
}

$is_edit = true;
$page_title = 'Edit property';
require_once '../includes/header.php';
?>
<h1 class="h3 mb-3">Edit property</h1>
<div class="alert alert-info small">
  Changing the name, district, type, description or photos of an approved property sends it back to the admin for approval.
  Room prices and availability can be changed at any time without approval.
</div>
<?php if (isset($errors['form'])): ?><div class="alert alert-danger"><?= e($errors['form']) ?></div>
<?php elseif ($errors || $img_errors): ?><div class="alert alert-danger">Please fix the problems below.</div><?php endif; ?>
<?php require '../includes/property_form.php'; ?>
<?php require_once '../includes/footer.php'; ?>