<?php
session_start();
require "db.php";
require "guest_module_helpers.php";



if(function_exists('guestEnsureBookingSchema')){
    guestEnsureBookingSchema($conn);
}

if(function_exists('guestSyncInventory')){
    guestSyncInventory($conn);
}

//$guest = guestGetLoggedInGuest($conn, $_SESSION['guest']);
$guest = null;

if (isset($_SESSION['guest'])) {
    $guest = guestGetLoggedInGuest($conn, $_SESSION['guest']);
}
$pgId = intval($_GET['pg_id'] ?? 0);

$ownerFound = false;
$pgFound = false;
$record = null;

if ($pgId > 0 && guestTableExists($conn, 'owners')) {
    $stmt = $conn->prepare("
        SELECT
            p.id AS pg_id,
            p.pg_name,
            p.location AS pg_location,
            p.address AS pg_address,
            p.owner_id,
            o.*
        FROM pg_listings p
        LEFT JOIN owners o ON o.id = p.owner_id
        WHERE p.id = ?
        LIMIT 1
    ");

    if ($stmt) {
        $stmt->bind_param("i", $pgId);
        $stmt->execute();
        $record = $stmt->get_result()->fetch_assoc() ?: null;
    }

    if ($record) {
        $pgFound = true;
        $ownerFound = intval($record['owner_id'] ?? 0) > 0;
    }
}

$guestName = 'Guest';

if ($guest && isset($guest['name'])) {
    $guestName = trim((string)$guest['name']);
}

$ownerFieldMap = [
    'name' => 'Owner Name',
    'email' => 'Email',
    'phone' => 'Phone',
    'contact_number' => 'Contact Number',
    'address' => 'Address',
    'location' => 'Location',
    'city' => 'City',
    'area' => 'Area',
];

$ownerDetails = [];
if ($record && $ownerFound) {
    foreach ($ownerFieldMap as $field => $label) {
        if (guestColumnExists($conn, 'owners', $field)) {
            $value = trim((string) ($record[$field] ?? ''));
            if ($value !== '') {
                $ownerDetails[] = [
                    'label' => $label,
                    'value' => $value,
                ];
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<title>Owner Details</title>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<style>
body{
    background:#f4f7fb;
    color:#0f172a;
    font-family:'Inter',Arial,sans-serif;
}
.page-wrap{
    max-width:980px;
    margin:0 auto;
    padding:28px 18px 40px;
}
.topbar{
    display:flex;
    justify-content:space-between;
    align-items:center;
    gap:16px;
    flex-wrap:wrap;
    margin-bottom:22px;
}
.surface-card{
    background:#fff;
    border:1px solid #e2e8f0;
    border-radius:24px;
    box-shadow:0 18px 48px rgba(15,23,42,.08);
    padding:24px;
}
.hero-grid{
    display:grid;
    grid-template-columns:1.2fr .8fr;
    gap:18px;
}
.detail-grid{
    display:grid;
    grid-template-columns:repeat(2,minmax(0,1fr));
    gap:14px;
    margin-top:18px;
}
.detail-item{
    background:#f8fafc;
    border:1px solid #e2e8f0;
    border-radius:18px;
    padding:16px;
}
.detail-label{
    color:#64748b;
    font-size:.9rem;
    margin-bottom:6px;
}
.detail-value{
    font-weight:600;
    word-break:break-word;
}
.property-card{
    background:#f8fbff;
    border:1px solid #dbe7ff;
    border-radius:20px;
    padding:18px;
    height:100%;
}
.empty-card{
    text-align:center;
    padding:42px 24px;
}
@media (max-width:768px){
    .hero-grid,.detail-grid{
        grid-template-columns:1fr;
    }
}
</style>
</head>
<body>
<div class="page-wrap">
    <div class="topbar">
        <a href="explore_pg.php" class="btn btn-outline-primary"><i class="fas fa-arrow-left me-2"></i>Back to Dashboard</a>
        <div class="text-muted">Welcome, <?php echo htmlspecialchars($guestName !== '' ? $guestName : 'Guest'); ?></div>
    </div>

    <?php if (!$pgFound): ?>
        <div class="surface-card empty-card">
            <div class="mb-3"><i class="fas fa-user-slash fa-2x text-secondary"></i></div>
            <h2 class="h4 mb-2">Not found</h2>
            <p class="text-muted mb-0">The PG or owner details you requested could not be found.</p>
        </div>
    <?php else: ?>
        <div class="surface-card">
            <div class="hero-grid">
                <div>
                    <div class="d-flex align-items-center gap-2 flex-wrap mb-3">
                        <span class="badge rounded-pill text-bg-primary">Owner Details</span>
                        <span class="badge rounded-pill text-bg-light">PG ID: <?php echo intval($record['pg_id']); ?></span>
                    </div>
                    <h1 class="h3 mb-2"><?php echo htmlspecialchars($record['pg_name'] ?? 'PG'); ?></h1>
                    <p class="text-muted mb-2"><?php echo htmlspecialchars(trim((string) ($record['pg_location'] ?? ''))); ?></p>
                    <p class="text-muted mb-0"><?php echo htmlspecialchars(trim((string) ($record['pg_address'] ?? ''))); ?></p>
                </div>
                <div class="property-card">
                    <div class="text-muted small mb-2">Registered Owner ID</div>
                    <div class="fs-4 fw-bold mb-3"><?php echo intval($record['owner_id'] ?? 0); ?></div>
                    <a href="public_pg_details.php?pg_id=<?php echo intval($record['pg_id']); ?>" class="btn btn-primary w-100">View PG Details</a>
                </div>
            </div>

            <hr class="my-4">

            <?php if ($ownerFound && $ownerDetails): ?>
                <h2 class="h5 mb-3">Owner Information</h2>
                <div class="detail-grid">
                    <?php foreach ($ownerDetails as $detail): ?>
                        <div class="detail-item">
                            <div class="detail-label"><?php echo htmlspecialchars($detail['label']); ?></div>
                            <div class="detail-value"><?php echo htmlspecialchars($detail['value']); ?></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="empty-card py-4">
                    <div class="mb-3"><i class="fas fa-circle-info fa-2x text-secondary"></i></div>
                    <h2 class="h5 mb-2">Owner details not available</h2>
                    <p class="text-muted mb-0">This PG exists, but no owner profile details are available to display.</p>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>
</body>
</html>
