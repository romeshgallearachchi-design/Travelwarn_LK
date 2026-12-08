<?php
require_once '../includes/auth.php';
require_once '../includes/lists.php';
require_once '../includes/property_helpers.php';
require_role('owner');
$uid = (int)$_SESSION['user_id'];

$p = ['name'=>'','district'=>'','property_type'=>'','address'=>'','description'=>'',
      'surroundings'=>'','checkin_time'=>'','checkout_time'=>'','facilities'=>[]];
$errors = []; $img_errors = [];
$facility_list = $pdo->query('SELECT facility_id, facility_name FROM facilities ORDER BY facility_name')->fetchAll();
$new_id = 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) {
        $errors['form'] = 'Invalid request, or the photos were too large. Please try again.';
    } else {
        $p = read_property_input();
        $errors = validate_property($p, $DISTRICTS, $PROPERTY_TYPES, $pdo);
        list($img_errors, $valid) = validate_images('images', MAX_IMAGES);
        if (!$valid && !$img_errors) $img_errors[] = 'Upload at least one photo. The first photo is the building photo.';

        if (!$errors && !$img_errors) {
            $paths = [];
            try {
                $pdo->beginTransaction();
                $st = $pdo->prepare("INSERT INTO properties
                    (owner_id, name, district, property_type, address, description, surroundings, checkin_time, checkout_time, listing_status, open_status)
                    VALUES (?,?,?,?,?,?,?,?,?, 'pending', 'available')");
                $st->execute([$uid, $p['name'], $p['district'], $p['property_type'], $p['address'], $p['description'],
                              $p['surroundings'] !== '' ? $p['surroundings'] : null,
                              $p['checkin_time'] !== '' ? $p['checkin_time'] : null,
                              $p['checkout_time'] !== '' ? $p['checkout_time'] : null]);
                $new_id = (int)$pdo->lastInsertId();

                $sf = $pdo->prepare('INSERT INTO property_facilities (property_id, facility_id) VALUES (?, ?)');
                foreach ($p['facilities'] as $fid) { $sf->execute([$new_id, $fid]); }

                $paths = store_images($valid, $new_id);
                if (count($paths) !== count($valid)) throw new Exception('Photo upload failed');
                $si = $pdo->prepare('INSERT INTO property_images (property_id, image_path) VALUES (?, ?)');
                foreach ($paths as $path) { $si->execute([$new_id, $path]); }
                $pdo->prepare('UPDATE properties SET main_image = ? WHERE property_id = ?')->execute([$paths[0], $new_id]);

                $pdo->commit();
            } catch (Throwable $ex) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                foreach ($paths as $path) { delete_image_file($path); }
                error_log($ex->getMessage());
                $errors['form'] = 'Something went wrong while saving. Please try again.';
                $new_id = 0;
            }
            if ($new_id) {
                notify_admins($pdo, 'New property "' . $p['name'] . '" is waiting for approval.', 'admin/properties.php');
                set_flash('success', 'Property added. Now add at least one room type. It will be visible after the admin approves it.');
                redirect('owner/rooms.php?property_id=' . $new_id);
            }
        }
    }
}

$is_edit = false;
$page_title = 'Add property';
require_once '../includes/header.php';
?>
<h1 class="h3 mb-3">Add a property</h1>
<?php if (isset($errors['form'])): ?><div class="alert alert-danger"><?= e($errors['form']) ?></div>
<?php elseif ($errors || $img_errors): ?><div class="alert alert-danger">Please fix the problems below.</div><?php endif; ?>
<?php require '../includes/property_form.php'; ?>
<?php require_once '../includes/footer.php'; ?>