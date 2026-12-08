<?php

?>
<form method="post" enctype="multipart/form-data" novalidate>
  <?= csrf_field() ?>
  <?php if ($is_edit): ?><input type="hidden" name="id" value="<?= (int)$prop['property_id'] ?>"><?php endif; ?>

  <div class="card mb-4"><div class="card-body">
    <h2 class="h5 mb-3">Basic information</h2>
    <div class="mb-3">
      <label class="form-label" for="name">Property name</label>
      <input type="text" class="form-control<?= pinv($errors,'name') ?>" id="name" name="name" maxlength="150" value="<?= e($p['name']) ?>" required>
      <?= pmsg($errors,'name') ?>
    </div>
    <div class="row">
      <div class="col-md-6 mb-3">
        <label class="form-label" for="district">District</label>
        <select class="form-select<?= pinv($errors,'district') ?>" id="district" name="district" required>
          <option value="">Choose...</option>
          <?php foreach ($DISTRICTS as $d): ?>
            <option value="<?= e($d) ?>" <?= $p['district'] === $d ? 'selected' : '' ?>><?= e($d) ?></option>
          <?php endforeach; ?>
        </select>
        <?= pmsg($errors,'district') ?>
      </div>
      <div class="col-md-6 mb-3">
        <label class="form-label" for="property_type">Property type</label>
        <select class="form-select<?= pinv($errors,'property_type') ?>" id="property_type" name="property_type" required>
          <option value="">Choose...</option>
          <?php foreach ($PROPERTY_TYPES as $k => $label): ?>
            <option value="<?= e($k) ?>" <?= $p['property_type'] === $k ? 'selected' : '' ?>><?= e($label) ?></option>
          <?php endforeach; ?>
        </select>
        <?= pmsg($errors,'property_type') ?>
      </div>
    </div>
    <div class="mb-3">
      <label class="form-label" for="address">Address</label>
      <input type="text" class="form-control<?= pinv($errors,'address') ?>" id="address" name="address" maxlength="255" value="<?= e($p['address']) ?>" required>
      <?= pmsg($errors,'address') ?>
    </div>
    <div class="mb-3">
      <label class="form-label" for="description">Description</label>
      <textarea class="form-control<?= pinv($errors,'description') ?>" id="description" name="description" rows="6" maxlength="3000" required><?= e($p['description']) ?></textarea>
      <?= pmsg($errors,'description') ?>
    </div>
    <div class="mb-3">
      <label class="form-label" for="surroundings">Property surroundings (optional)</label>
      <textarea class="form-control<?= pinv($errors,'surroundings') ?>" id="surroundings" name="surroundings" rows="3" maxlength="1000"
        placeholder="Example: 300 m to the beach, 1 km to the bus stand, 5 minutes' walk to the market"><?= e($p['surroundings']) ?></textarea>
      <?= pmsg($errors,'surroundings') ?>
    </div>
    <div class="row">
      <div class="col-md-6 mb-3">
        <label class="form-label" for="checkin_time">Check-in time (optional)</label>
        <input type="time" class="form-control<?= pinv($errors,'checkin_time') ?>" id="checkin_time" name="checkin_time" value="<?= e($p['checkin_time']) ?>">
        <?= pmsg($errors,'checkin_time') ?>
      </div>
      <div class="col-md-6 mb-3">
        <label class="form-label" for="checkout_time">Check-out time (optional)</label>
        <input type="time" class="form-control<?= pinv($errors,'checkout_time') ?>" id="checkout_time" name="checkout_time" value="<?= e($p['checkout_time']) ?>">
        <?= pmsg($errors,'checkout_time') ?>
      </div>
    </div>
  </div></div>

  <div class="card mb-4"><div class="card-body">
    <h2 class="h5 mb-3">Facilities</h2>
    <?php if (isset($errors['facilities'])): ?><div class="text-danger small mb-2"><?= e($errors['facilities']) ?></div><?php endif; ?>
    <div class="row">
      <?php foreach ($facility_list as $f): ?>
        <div class="col-6 col-md-4">
          <div class="form-check">
            <input class="form-check-input" type="checkbox" name="facilities[]" id="fac<?= (int)$f['facility_id'] ?>"
                   value="<?= (int)$f['facility_id'] ?>" <?= in_array((int)$f['facility_id'], $p['facilities'], true) ? 'checked' : '' ?>>
            <label class="form-check-label" for="fac<?= (int)$f['facility_id'] ?>"><?= e($f['facility_name']) ?></label>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </div></div>

  <div class="card mb-4"><div class="card-body">
    <h2 class="h5 mb-3">Photos</h2>
    <?php foreach ($img_errors as $ie): ?><div class="alert alert-danger py-2"><?= e($ie) ?></div><?php endforeach; ?>

    <?php if ($is_edit && $images): ?>
      <p class="small text-muted">Choose the building photo (shown on the main page) and tick any photo you want to delete.</p>
      <div class="row g-3 mb-3">
        <?php foreach ($images as $im): ?>
          <div class="col-6 col-md-3">
            <img src="<?= BASE_URL . e($im['image_path']) ?>" class="img-fluid rounded mb-1 gallery-thumb" alt="Property photo">
            <div class="form-check">
              <input class="form-check-input" type="radio" name="main_image" id="main<?= (int)$im['image_id'] ?>"
                     value="<?= (int)$im['image_id'] ?>" <?= $im['image_path'] === $prop['main_image'] ? 'checked' : '' ?>>
              <label class="form-check-label small" for="main<?= (int)$im['image_id'] ?>">Building photo</label>
            </div>
            <div class="form-check">
              <input class="form-check-input" type="checkbox" name="delete_images[]" id="del<?= (int)$im['image_id'] ?>" value="<?= (int)$im['image_id'] ?>">
              <label class="form-check-label small" for="del<?= (int)$im['image_id'] ?>">Delete</label>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <label class="form-label" for="images"><?= $is_edit ? 'Add more photos' : 'Upload photos (the first one is the building photo)' ?></label>
    <input type="file" class="form-control" id="images" name="images[]" accept="image/jpeg,image/png" multiple>
    <div class="form-text">JPG or PNG, up to 2 MB each, maximum 10 photos per property.</div>
  </div></div>

  <button type="submit" class="btn btn-primary"><?= $is_edit ? 'Save changes' : 'Add property' ?></button>
  <a href="<?= BASE_URL ?>owner/properties.php" class="btn btn-outline-secondary">Cancel</a>
</form>