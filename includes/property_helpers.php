<?php
function pinv($errors, $k) { return isset($errors[$k]) ? ' is-invalid' : ''; }
function pmsg($errors, $k) { return isset($errors[$k]) ? '<div class="invalid-feedback">' . e($errors[$k]) . '</div>' : ''; }

function read_property_input() {
    $in = [];
    foreach (['name','district','property_type','address','description','surroundings','checkin_time','checkout_time'] as $k) {
        $in[$k] = trim($_POST[$k] ?? '');
    }
    $in['facilities'] = array_values(array_unique(array_map('intval', (array)($_POST['facilities'] ?? []))));
    return $in;
}

function validate_property($in, $DISTRICTS, $PROPERTY_TYPES, $pdo) {
    $err = [];
    $l = mb_strlen($in['name']);
    if ($l < 3 || $l > 150) $err['name'] = 'Enter the property name (3 to 150 characters).';
    if (!in_array($in['district'], $DISTRICTS, true)) $err['district'] = 'Choose a district.';
    if (!isset($PROPERTY_TYPES[$in['property_type']])) $err['property_type'] = 'Choose a property type.';
    $l = mb_strlen($in['address']);
    if ($l < 5 || $l > 255) $err['address'] = 'Enter the address (5 to 255 characters).';
    $l = mb_strlen($in['description']);
    if ($l < 30 || $l > 3000) $err['description'] = 'Write a description of 30 to 3000 characters.';
    if (mb_strlen($in['surroundings']) > 1000) $err['surroundings'] = 'Surroundings must be 1000 characters or fewer.';
    foreach (['checkin_time', 'checkout_time'] as $t) {
        if ($in[$t] !== '' && !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $in[$t])) $err[$t] = 'Enter a valid time.';
    }
    if ($in['facilities']) {
        $ph = implode(',', array_fill(0, count($in['facilities']), '?'));
        $st = $pdo->prepare("SELECT COUNT(*) FROM facilities WHERE facility_id IN ($ph)");
        $st->execute($in['facilities']);
        if ((int)$st->fetchColumn() !== count($in['facilities'])) $err['facilities'] = 'Invalid facility selected.';
    }
    return $err;
}