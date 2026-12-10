<?php
function fmt_money($v) { return 'LKR ' . number_format((float)$v, 2); }

function str_param($src, $k) { return (isset($src[$k]) && is_string($src[$k])) ? trim($src[$k]) : ''; }

function read_stay_params($src) {
    $p = ['check_in' => '', 'check_out' => '', 'adults' => 2, 'children' => 0, 'rooms' => 1, 'nights' => 0, 'has_dates' => false];
    $err = [];

    foreach (['adults' => [1, 30], 'children' => [0, 10], 'rooms' => [1, 10]] as $k => $r) {
        $raw = str_param($src, $k);
        if ($raw !== '') {
            $v = filter_var($raw, FILTER_VALIDATE_INT);
            if ($v === false || $v < $r[0] || $v > $r[1]) $err[] = ucfirst($k) . " must be a number from {$r[0]} to {$r[1]}.";
            else $p[$k] = $v;
        }
    }
    if ($p['rooms'] > $p['adults']) $err[] = 'The number of rooms cannot be more than the number of adults.';

    $ci = str_param($src, 'check_in');
    $co = str_param($src, 'check_out');
    if ($ci !== '' || $co !== '') {
        $d1 = DateTime::createFromFormat('!Y-m-d', $ci);
        $d2 = DateTime::createFromFormat('!Y-m-d', $co);
        if (!$d1 || $d1->format('Y-m-d') !== $ci || !$d2 || $d2->format('Y-m-d') !== $co) {
            $err[] = 'Choose both a check-in date and a check-out date.';
        } else {
            $today = new DateTime('today');
            if ($d1 < $today)                                   $err[] = 'Check-in cannot be in the past.';
            elseif ($d2 <= $d1)                                  $err[] = 'Check-out must be after check-in.';
            elseif ($d1->diff($d2)->days > 30)                   $err[] = 'You can search for a maximum of 30 nights.';
            elseif ($d1 > (new DateTime('today'))->modify('+365 days')) $err[] = 'Check-in is too far ahead. Choose a date within one year.';
            else {
                $p['check_in'] = $ci; $p['check_out'] = $co;
                $p['nights'] = $d1->diff($d2)->days;
                $p['has_dates'] = true;
            }
        }
    }
    if ($err) $p['has_dates'] = false;   // ignore the dates until everything is valid
    return [$p, $err];
}

function max_booked_map($pdo, array $room_ids, $in, $out, $exclude_booking = 0) {
    $map = [];
    if (!$room_ids) return $map;
    $ph = implode(',', array_fill(0, count($room_ids), '?'));
    $st = $pdo->prepare("SELECT room_type_id, check_in_date, check_out_date, rooms_booked FROM bookings
                         WHERE booking_status = 'confirmed' AND room_type_id IN ($ph)
                         AND check_in_date < ? AND check_out_date > ? AND booking_id <> ?");
    $st->execute(array_merge($room_ids, [$out, $in, (int)$exclude_booking]));

    $per_night = [];
    foreach ($st->fetchAll() as $b) {
        $d = new DateTime(max($b['check_in_date'], $in));
        $end = new DateTime(min($b['check_out_date'], $out));
        for (; $d < $end; $d->modify('+1 day')) {
            $key = $d->format('Y-m-d');
            $per_night[$b['room_type_id']][$key] = ($per_night[$b['room_type_id']][$key] ?? 0) + (int)$b['rooms_booked'];
        }
    }
    foreach ($room_ids as $id) { $map[$id] = isset($per_night[$id]) ? max($per_night[$id]) : 0; }
    return $map;
}

function room_check($room, $booked, $stay) {
    if ($room['room_status'] === 'sold_out') return ['sold_out', 0];
    $free = max(0, (int)$room['total_rooms'] - (int)$booked);
    if ($free < 1) return ['full', 0];
    if ($free < $stay['rooms']) return ['not_enough', $free];
    if ($stay['adults'] > $stay['rooms'] * (int)$room['max_adults']
        || $stay['children'] > $stay['rooms'] * (int)$room['max_children']) return ['too_many_guests', $free];
    return ['ok', $free];
}

function room_state_info($state, $free) {
    switch ($state) {
        case 'sold_out':        return ['danger', 'Sold out'];
        case 'closed':          return ['secondary', 'Property temporarily closed'];
        case 'select_dates':    return ['light border text-dark', 'Choose dates to check availability'];
        case 'full':            return ['danger', 'No rooms left for these dates'];
        case 'not_enough':      return ['warning text-dark', "Only $free room(s) left for these dates"];
        case 'too_many_guests': return ['warning text-dark', 'Too many guests for the rooms selected'];
        default:                return ['success', 'Available'];
    }
}

function fmt_date($d) { return date('d M Y', strtotime($d)); }
function booking_ref($id) { return 'TW-' . str_pad((string)(int)$id, 5, '0', STR_PAD_LEFT); }

function booking_badge($s) {
    $m = ['pending' => ['warning text-dark', 'Pending'], 'confirmed' => ['success', 'Confirmed'],
          'declined' => ['danger', 'Declined'], 'cancelled' => ['secondary', 'Cancelled'],
          'completed' => ['primary', 'Completed'], 'no_show' => ['dark', 'No-show']];
    return $m[$s] ?? ['light text-dark', 'Unknown'];
}

function booking_tabs() {
    return ['all' => ['All', null], 'pending' => ['Pending', ['pending']], 'confirmed' => ['Confirmed', ['confirmed']],
            'completed' => ['Completed', ['completed']], 'closed' => ['Declined or cancelled', ['declined', 'cancelled']],
            'no_show' => ['No-show', ['no_show']]];
}
function booking_tab_filter($tab) {
    $tabs = booking_tabs();
    $statuses = $tabs[$tab][1] ?? null;
    if (!$statuses) return ['', []];
    return [' AND b.booking_status IN (' . implode(',', array_fill(0, count($statuses), '?')) . ')', $statuses];
}

function completed_notification($pdo, $booking_id, $traveller_id, $property_name) {
    add_notification($pdo, $traveller_id,
        'Thank you for staying at ' . $property_name . '! Share your experience by writing a review.',
        'traveller/write_review.php?booking_id=' . (int)$booking_id);
}

function run_booking_maintenance($pdo) {
    try {
        $today = date('Y-m-d');

        $st = $pdo->prepare("SELECT b.booking_id, b.traveller_id, p.name FROM bookings b
                             JOIN properties p ON p.property_id = b.property_id
                             WHERE b.booking_status = 'pending' AND b.check_in_date < ?");
        $st->execute([$today]);
        foreach ($st->fetchAll() as $b) {
            $u = $pdo->prepare("UPDATE bookings SET booking_status = 'declined', status_note = ?
                                WHERE booking_id = ? AND booking_status = 'pending'");
            $u->execute(['Expired: the owner did not respond before the check-in date.', $b['booking_id']]);
            if ($u->rowCount() === 1) {
                add_notification($pdo, $b['traveller_id'], 'Your booking request ' . booking_ref($b['booking_id']) . ' at ' . $b['name'] . ' expired because the owner did not respond.', 'traveller/bookings.php');
            }
        }

        $limit = date('Y-m-d', strtotime('-2 days'));
        $st = $pdo->prepare("SELECT b.booking_id, b.traveller_id, p.name FROM bookings b
                             JOIN properties p ON p.property_id = b.property_id
                             WHERE b.booking_status = 'confirmed' AND b.check_out_date <= ?");
        $st->execute([$limit]);
        foreach ($st->fetchAll() as $b) {
            $u = $pdo->prepare("UPDATE bookings SET booking_status = 'completed' WHERE booking_id = ? AND booking_status = 'confirmed'");
            $u->execute([$b['booking_id']]);
            if ($u->rowCount() === 1) completed_notification($pdo, $b['booking_id'], $b['traveller_id'], $b['name']);
        }
    } catch (Throwable $ex) {
        error_log('Booking maintenance: ' . $ex->getMessage());
    }
}