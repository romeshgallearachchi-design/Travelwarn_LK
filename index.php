<?php
require_once 'includes/auth.php';
require_once 'includes/lists.php';
require_once 'includes/booking_functions.php';

list($stay, $stay_errors) = read_stay_params($_GET);

function num_or_null($v) {
    if (!is_string($v) || trim($v) === '') return null;
    $f = filter_var(trim($v), FILTER_VALIDATE_FLOAT);
    return ($f === false || $f < 0 || $f > 10000000) ? null : (float)$f;
}

// ----- Filters -----
$district = (isset($_GET['district']) && is_string($_GET['district']) && in_array($_GET['district'], $DISTRICTS, true)) ? $_GET['district'] : '';
$types = array_values(array_intersect(array_keys($PROPERTY_TYPES), array_filter((array)($_GET['type'] ?? []), 'is_string')));
$min_price = num_or_null($_GET['min_price'] ?? null);
$max_price = num_or_null($_GET['max_price'] ?? null);
$filter_errors = [];
if ($min_price !== null && $max_price !== null && $min_price > $max_price) {
    $filter_errors[] = 'The minimum price cannot be more than the maximum price.';
    $min_price = $max_price = null;
}
$rating_opts = ['0' => 'Any rating', '3' => '3 and above', '4' => '4 and above', '4.5' => '4.5 and above'];
$rv = $_GET['rating'] ?? '0';
if (!is_string($rv) || !array_key_exists($rv, $rating_opts)) $rv = '0';
$min_rating = (float)$rv;
$sort_opts = ['recommended' => 'Newest first', 'price_asc' => 'Price: low to high', 'price_desc' => 'Price: high to low', 'rating' => 'Best rated'];
$sort = (isset($_GET['sort']) && is_string($_GET['sort']) && isset($sort_opts[$_GET['sort']])) ? $_GET['sort'] : 'recommended';

$sql = "SELECT p.property_id, p.name, p.district, p.property_type, p.address, p.main_image, p.created_at,
               (SELECT AVG(r.star_rating) FROM reviews r WHERE r.property_id = p.property_id AND r.review_status = 'visible') AS avg_rating,
               (SELECT COUNT(*) FROM reviews r WHERE r.property_id = p.property_id AND r.review_status = 'visible') AS review_count
        FROM properties p JOIN users u ON u.user_id = p.owner_id
        WHERE p.listing_status = 'approved' AND p.open_status = 'available' AND u.account_status = 'active'";
$params = [];
if ($district !== '') { $sql .= ' AND p.district = ?'; $params[] = $district; }
if ($types) {
    $sql .= ' AND p.property_type IN (' . implode(',', array_fill(0, count($types), '?')) . ')';
    $params = array_merge($params, $types);
}
$sql .= ' ORDER BY p.created_at DESC, p.property_id DESC';
$st = $pdo->prepare($sql);
$st->execute($params);
$props = $st->fetchAll();

// ----- Rooms and availability -----
$rooms_by_prop = [];
$booked = [];
if ($props) {
    $ids = array_column($props, 'property_id');
    $st = $pdo->prepare('SELECT * FROM room_types WHERE property_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')');
    $st->execute($ids);
    $all_rooms = $st->fetchAll();
    foreach ($all_rooms as $r) { $rooms_by_prop[$r['property_id']][] = $r; }
    if ($stay['has_dates']) {
        $booked = max_booked_map($pdo, array_column($all_rooms, 'room_type_id'), $stay['check_in'], $stay['check_out']);
    }
}

$results = [];
foreach ($props as $p) {
    $rooms = $rooms_by_prop[$p['property_id']] ?? [];
    if (!$rooms) continue;                       // nothing to book
    $best = null;
    foreach ($rooms as $r) {
        if ($r['room_status'] !== 'available') continue;
        if ($stay['has_dates'] && room_check($r, $booked[$r['room_type_id']] ?? 0, $stay)[0] !== 'ok') continue;
        if ($best === null || (float)$r['price_per_night'] < $best) $best = (float)$r['price_per_night'];
    }
    if ($stay['has_dates'] && $best === null) continue;      // no availability for these dates
    if ($min_price !== null || $max_price !== null) {
        if ($best === null) continue;
        if ($min_price !== null && $best < $min_price) continue;
        if ($max_price !== null && $best > $max_price) continue;
    }
    if ($min_rating > 0 && ($p['avg_rating'] === null || (float)$p['avg_rating'] < $min_rating)) continue;
    $p['best'] = $best;
    $results[] = $p;
}

if ($sort === 'price_asc' || $sort === 'price_desc') {
    usort($results, function ($a, $b) use ($sort) {
        if ($a['best'] === null && $b['best'] === null) return 0;
        if ($a['best'] === null) return 1;
        if ($b['best'] === null) return -1;
        return $sort === 'price_asc' ? $a['best'] <=> $b['best'] : $b['best'] <=> $a['best'];
    });
} elseif ($sort === 'rating') {
    usort($results, function ($a, $b) {
        $x = $a['avg_rating'] === null ? -1 : (float)$a['avg_rating'];
        $y = $b['avg_rating'] === null ? -1 : (float)$b['avg_rating'];
        return $y <=> $x;
    });
}

// ----- Pages (10 per page) -----
$per_page = 10;
$total = count($results);
$pages = max(1, (int)ceil($total / $per_page));
$page = min(max(1, (int)($_GET['page'] ?? 1)), $pages);
$show = array_slice($results, ($page - 1) * $per_page, $per_page);
$qs_base = $_GET; unset($qs_base['page']);
function page_url($qs_base, $n) { return BASE_URL . 'index.php?' . http_build_query($qs_base + ['page' => $n]); }

$today = date('Y-m-d');
$page_title = 'Find your stay in Sri Lanka';
require_once 'includes/header.php';
?>
<form method="get" action="<?= BASE_URL ?>index.php">
  <div class="search-hero p-3 mb-4">
    <h1 class="h4 text-white mb-3">Find your stay in Sri Lanka</h1>
    <div class="row g-2 align-items-end">
      <div class="col-12 col-lg-3">
        <label for="district">Destination</label>
        <select class="form-select" id="district" name="district">
          <option value="">Anywhere in Sri Lanka</option>
          <?php foreach ($DISTRICTS as $d): ?><option value="<?= e($d) ?>" <?= $district === $d ? 'selected' : '' ?>><?= e($d) ?></option><?php endforeach; ?>
        </select>
      </div>
      <div class="col-6 col-lg-2"><label for="check_in">Check-in</label>
        <input type="date" class="form-control" id="check_in" name="check_in" min="<?= $today ?>" value="<?= e($stay['check_in']) ?>"></div>
      <div class="col-6 col-lg-2"><label for="check_out">Check-out</label>
        <input type="date" class="form-control" id="check_out" name="check_out" min="<?= $today ?>" value="<?= e($stay['check_out']) ?>"></div>
      <div class="col-4 col-lg-1"><label for="adults">Adults</label>
        <input type="number" class="form-control" id="adults" name="adults" min="1" max="30" value="<?= (int)$stay['adults'] ?>"></div>
      <div class="col-4 col-lg-1"><label for="children">Children</label>
        <input type="number" class="form-control" id="children" name="children" min="0" max="10" value="<?= (int)$stay['children'] ?>"></div>
      <div class="col-4 col-lg-1"><label for="rooms">Rooms</label>
        <input type="number" class="form-control" id="rooms" name="rooms" min="1" max="10" value="<?= (int)$stay['rooms'] ?>"></div>
      <div class="col-12 col-lg-2 d-grid"><button class="btn btn-primary">Search</button></div>
    </div>
  </div>

  <?php foreach (array_merge($stay_errors, $filter_errors) as $er): ?><div class="alert alert-warning py-2"><?= e($er) ?></div><?php endforeach; ?>

  <div class="row">
    <div class="col-lg-3 mb-3">
      <div class="card"><div class="card-body">
        <h2 class="h6">Filter by</h2>
        <div class="mb-3">
          <div class="small fw-bold mb-1">Property type</div>
          <?php foreach ($PROPERTY_TYPES as $k => $label): ?>
            <div class="form-check">
              <input class="form-check-input" type="checkbox" name="type[]" id="type_<?= e($k) ?>" value="<?= e($k) ?>" <?= in_array($k, $types, true) ? 'checked' : '' ?>>
              <label class="form-check-label" for="type_<?= e($k) ?>"><?= e($label) ?></label>
            </div>
          <?php endforeach; ?>
        </div>
        <div class="mb-3">
          <div class="small fw-bold mb-1">Price per night (LKR)</div>
          <div class="row g-2">
            <div class="col-6"><input type="number" class="form-control form-control-sm" name="min_price" min="0" placeholder="Min" value="<?= $min_price !== null ? e($min_price) : '' ?>"></div>
            <div class="col-6"><input type="number" class="form-control form-control-sm" name="max_price" min="0" placeholder="Max" value="<?= $max_price !== null ? e($max_price) : '' ?>"></div>
          </div>
        </div>
        <div class="mb-3">
          <div class="small fw-bold mb-1">Guest rating</div>
          <?php foreach ($rating_opts as $k => $label): ?>
            <div class="form-check">
              <input class="form-check-input" type="radio" name="rating" id="rate_<?= e($k) ?>" value="<?= e($k) ?>" <?= (string)$rv === (string)$k ? 'checked' : '' ?>>
              <label class="form-check-label" for="rate_<?= e($k) ?>"><?= e($label) ?></label>
            </div>
          <?php endforeach; ?>
        </div>
        <button class="btn btn-primary btn-sm">Apply filters</button>
        <a class="btn btn-outline-secondary btn-sm" href="<?= BASE_URL ?>index.php">Reset</a>
      </div></div>
    </div>

    <div class="col-lg-9">
      <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
        <div class="fw-bold"><?= $total ?> propert<?= $total === 1 ? 'y' : 'ies' ?> found<?= $district !== '' ? ' in ' . e($district) : '' ?></div>
        <div class="d-flex align-items-center gap-2">
          <label class="small mb-0" for="sort">Sort by</label>
          <select class="form-select form-select-sm" id="sort" name="sort" data-autosubmit>
            <?php foreach ($sort_opts as $k => $label): ?><option value="<?= e($k) ?>" <?= $sort === $k ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
          </select>
        </div>
      </div>

      <?php if (!$show): ?>
        <div class="alert alert-info">No properties match your search. Try different dates or fewer filters.</div>
      <?php endif; ?>

      <?php foreach ($show as $p):
        $link = ['id' => $p['property_id']];
        if ($stay['has_dates']) $link += ['check_in' => $stay['check_in'], 'check_out' => $stay['check_out'],
                                          'adults' => $stay['adults'], 'children' => $stay['children'], 'rooms' => $stay['rooms']];
        $url = BASE_URL . 'property.php?' . http_build_query($link);
      ?>
        <div class="card mb-3 property-card"><div class="row g-0">
          <div class="col-md-4">
            <a href="<?= $url ?>">
              <?php if ($p['main_image']): ?><img src="<?= BASE_URL . e($p['main_image']) ?>" class="property-card-img" alt="<?= e($p['name']) ?>">
              <?php else: ?><div class="property-card-noimg"></div><?php endif; ?>
            </a>
          </div>
          <div class="col-md-8"><div class="card-body d-flex flex-column h-100">
            <div class="d-flex justify-content-between gap-2">
              <div>
                <h2 class="h5 mb-1"><a href="<?= $url ?>" class="text-decoration-none"><?= e($p['name']) ?></a></h2>
                <div class="small text-muted"><?= e($PROPERTY_TYPES[$p['property_type']]) ?> &middot; <?= e($p['district']) ?></div>
                <div class="small text-muted"><?= e($p['address']) ?></div>
              </div>
              <div class="text-end text-nowrap">
                <?php if ((int)$p['review_count'] > 0): ?>
                  <span class="score-box"><?= number_format((float)$p['avg_rating'], 1) ?></span>
                  <div class="small text-muted"><?= (int)$p['review_count'] ?> review<?= (int)$p['review_count'] === 1 ? '' : 's' ?></div>
                <?php else: ?><div class="small text-muted">No reviews yet</div><?php endif; ?>
              </div>
            </div>
            <div class="mt-auto d-flex justify-content-between align-items-end pt-3">
              <div>
                <?php if ($p['best'] === null): ?>
                  <span class="badge text-bg-danger">Sold out</span>
                <?php elseif ($stay['has_dates']): ?>
                  <div class="small text-muted"><?= (int)$stay['nights'] ?> night<?= $stay['nights'] > 1 ? 's' : '' ?>, <?= (int)$stay['rooms'] ?> room<?= $stay['rooms'] > 1 ? 's' : '' ?>, <?= (int)$stay['adults'] ?> adult<?= $stay['adults'] > 1 ? 's' : '' ?></div>
                  <div class="price-text"><?= e(fmt_money($p['best'] * $stay['nights'] * $stay['rooms'])) ?></div>
                  <div class="small text-muted">from <?= e(fmt_money($p['best'])) ?> per night</div>
                <?php else: ?>
                  <div class="small text-muted">From</div>
                  <div class="price-text"><?= e(fmt_money($p['best'])) ?></div>
                  <div class="small text-muted">per night</div>
                <?php endif; ?>
              </div>
              <a class="btn btn-primary" href="<?= $url ?>">See availability</a>
            </div>
          </div></div>
        </div></div>
      <?php endforeach; ?>

      <?php if ($pages > 1): ?>
        <nav aria-label="Pages"><ul class="pagination">
          <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>"><a class="page-link" href="<?= e(page_url($qs_base, max(1, $page - 1))) ?>">Previous</a></li>
          <?php for ($i = 1; $i <= $pages; $i++): ?>
            <li class="page-item <?= $i === $page ? 'active' : '' ?>"><a class="page-link" href="<?= e(page_url($qs_base, $i)) ?>"><?= $i ?></a></li>
          <?php endfor; ?>
          <li class="page-item <?= $page >= $pages ? 'disabled' : '' ?>"><a class="page-link" href="<?= e(page_url($qs_base, min($pages, $page + 1))) ?>">Next</a></li>
        </ul></nav>
      <?php endif; ?>
    </div>
  </div>
</form>
<?php require_once 'includes/footer.php'; ?>