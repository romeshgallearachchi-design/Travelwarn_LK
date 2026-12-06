<?php
require_once '../includes/auth.php';
require_role('admin');
$page_title = 'Admin dashboard';

$trav_total  = db_count($pdo, "SELECT COUNT(*) FROM users WHERE role='traveller' AND account_status<>'removed'");
$trav_active = db_count($pdo, "SELECT COUNT(*) FROM users WHERE role='traveller' AND account_status='active'");
$trav_susp   = db_count($pdo, "SELECT COUNT(*) FROM users WHERE role='traveller' AND account_status='suspended'");
$own_total   = db_count($pdo, "SELECT COUNT(*) FROM users WHERE role='owner' AND account_status<>'removed'");
$own_active  = db_count($pdo, "SELECT COUNT(*) FROM users WHERE role='owner' AND account_status='active'");
$own_susp    = db_count($pdo, "SELECT COUNT(*) FROM users WHERE role='owner' AND account_status='suspended'");
$pending     = db_count($pdo, "SELECT COUNT(*) FROM properties WHERE listing_status='pending'");
$rev_reports = db_count($pdo, "SELECT COUNT(*) FROM review_reports WHERE report_status='open'");
$prop_reports= db_count($pdo, "SELECT COUNT(*) FROM property_reports WHERE report_status='open'");
$to_verify   = db_count($pdo, "SELECT COUNT(*) FROM review_sentences WHERE check_status='needs_check'");

$cards = [
    ['Traveller accounts', $trav_total, "Active: $trav_active | Suspended: $trav_susp"],
    ['Owner accounts', $own_total, "Active: $own_active | Suspended: $own_susp"],
    ['Properties waiting for approval', $pending, 'Pending admin review'],
    ['Open reports', $rev_reports + $prop_reports, "Reviews: $rev_reports | Properties: $prop_reports"],
    ['AI sentences to verify', $to_verify, 'Low-confidence predictions'],
];
$links = [
    'travellers.php' => 'Travellers', 'owners.php' => 'Owners', 'properties.php' => 'Properties',
    'reported_reviews.php' => 'Reported reviews', 'reported_properties.php' => 'Reported properties',
    'ai_verification.php' => 'AI verification', 'messages.php' => 'Messages',
];
require_once '../includes/header.php';
?>
<h1 class="h3 mb-4">Admin dashboard</h1>

<div class="row g-3 mb-4">
    <?php foreach ($cards as $c): ?>
        <div class="col-12 col-md-6 col-lg-4">
            <div class="card h-100">
                <div class="card-body">
                    <div class="text-muted small"><?= e($c[0]) ?></div>
                    <div class="stat-number"><?= (int)$c[1] ?></div>
                    <div class="small"><?= e($c[2]) ?></div>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<h2 class="h5 mb-3">Manage</h2>
<div class="d-flex flex-wrap gap-2">
    <?php foreach ($links as $file => $label): ?>
        <a class="btn btn-outline-primary" href="<?= BASE_URL ?>admin/<?= e($file) ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
</div>
<?php require_once '../includes/footer.php'; ?>