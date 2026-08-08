<?php
session_start();
require_once __DIR__ . '/../db.php';

$roomId = intval($_GET['room_id'] ?? 0);

if ($roomId <= 0) {
    header("Location: index.php");
    exit();
}

$roomTypeExpr = "COALESCE(NULLIF(rooms.type, ''), CASE
    WHEN COALESCE(rooms.total_beds, rooms.beds, 0) <= 1 THEN 'Single'
    WHEN COALESCE(rooms.total_beds, rooms.beds, 0) = 2 THEN 'Double'
    WHEN COALESCE(rooms.total_beds, rooms.beds, 0) = 3 THEN 'Triple'
    WHEN COALESCE(rooms.total_beds, rooms.beds, 0) = 4 THEN 'Quad'
    ELSE 'Sharing'
END)";
$roomNoExpr = "COALESCE(NULLIF(rooms.room_no, ''), NULLIF(rooms.room_name, ''), CONCAT('Room ', rooms.id))";
$totalBedsExpr = "COALESCE(rooms.total_beds, rooms.beds)";

$stmt = $conn->prepare("
    SELECT
        rooms.*,
        pg_listings.pg_name,
        pg_listings.location,
        pg_listings.address,
        pg_listings.gender_allowed,
        pg_listings.pg_images,
        $roomNoExpr AS room_no,
        $roomTypeExpr AS room_type,
        $totalBedsExpr AS total_beds
    FROM rooms
    JOIN pg_listings ON rooms.pg_id = pg_listings.id
    WHERE rooms.id = ?
    LIMIT 1
");
$stmt->bind_param("i", $roomId);
$stmt->execute();
$room = $stmt->get_result()->fetch_assoc();

if (!$room) {
    header("Location: index.php");
    exit();
}

$backLink = 'index.php';
if (isset($_SESSION['owner'])) {
    $backLink = 'owner_dashboard.php#bookings';
} elseif (isset($_SESSION['guest'])) {
    $backLink = 'guest_dashboard.php';
}

$availableBeds = max(0, intval($room['available_beds'] ?? 0));
$totalBeds = max(0, intval($room['total_beds'] ?? 0));
$occupiedBeds = max($totalBeds - $availableBeds, 0);
$statusText = $availableBeds > 0 ? 'Available' : 'Full';
$facilityText = (string) ($room['room_facilities'] ?? $room['facilities'] ?? '');
$facilitiesArray = array_filter(array_map('trim', explode(',', $facilityText)));

$image = 'https://via.placeholder.com/720x420?text=Room+Image';

if (!empty($room['image'])) {

    $roomImage = trim($room['image']);

    if (strpos($roomImage, 'uploads/') === 0) {
        $image = '../' . $roomImage;
    } else {
        $image = '../uploads/' . $roomImage;
    }

} elseif (!empty($room['pg_images'])) {

    $images = array_filter(array_map('trim', explode(',', $room['pg_images'])));

    if (count($images)) {

        $pgImage = $images[0];

        if (strpos($pgImage, 'uploads/') === 0) {
            $image = '../' . $pgImage;
        } else {
            $image = '../uploads/' . $pgImage;
        }
    }
}
?>
<!DOCTYPE html>
<html>
<head>
<title>View Room</title>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<style>
body{margin:0;background:#eef2f7;font-family:'Inter',sans-serif;color:#0f172a}
.wrap{max-width:980px;margin:40px auto;padding:20px}
.back-link{display:inline-block;margin-bottom:18px;color:#2563eb;text-decoration:none;font-weight:600}
.card{background:#fff;border-radius:24px;box-shadow:0 20px 60px rgba(15,23,42,.10);padding:28px}
.hero{display:grid;grid-template-columns:1.1fr .9fr;gap:24px;align-items:start}
.hero-image{width:100%;height:320px;border-radius:22px;object-fit:cover;background:#dbe4f0}
.meta-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px;margin-top:18px}
.meta-box{background:#f8fafc;border-radius:16px;padding:14px 16px}
.meta-box .label{font-size:.82rem;color:#64748b;margin-bottom:6px}
.meta-box .value{font-weight:700}
.badge-pill{display:inline-flex;align-items:center;padding:8px 12px;border-radius:999px;font-weight:700;font-size:.84rem}
.badge-available{background:#dcfce7;color:#166534}
.badge-full{background:#fee2e2;color:#991b1b}
.facility-row{display:flex;flex-wrap:wrap;gap:8px;margin-top:12px}
.facility-chip{display:inline-flex;align-items:center;padding:7px 11px;border-radius:999px;background:#eef3ff;color:#334155;font-size:.82rem;font-weight:700}
@media(max-width:840px){.hero{grid-template-columns:1fr}.meta-grid{grid-template-columns:1fr}}
</style>
</head>
<body>
<div class="wrap">
  <a class="back-link" href="<?php echo htmlspecialchars($backLink); ?>">← Back</a>
  <div class="card">
    <div class="hero">
      <div>
        <img src="<?php echo htmlspecialchars($image); ?>" alt="Room image" class="hero-image">
      </div>
      <div>
        <div class="d-flex justify-content-between align-items-start gap-3 flex-wrap">
          <div>
            <h2 class="mb-1"><?php echo htmlspecialchars($room['room_no']); ?></h2>
            <div class="text-muted"><?php echo htmlspecialchars($room['pg_name']); ?></div>
          </div>
          <span class="badge-pill <?php echo $availableBeds > 0 ? 'badge-available' : 'badge-full'; ?>"><?php echo htmlspecialchars($statusText); ?></span>
        </div>

        <div class="meta-grid">
          <div class="meta-box">
            <div class="label">Room No</div>
            <div class="value"><?php echo htmlspecialchars($room['room_no']); ?></div>
          </div>
          <div class="meta-box">
            <div class="label">Type</div>
            <div class="value"><?php echo htmlspecialchars($room['room_type']); ?></div>
          </div>
          <div class="meta-box">
            <div class="label">Total Beds</div>
            <div class="value"><?php echo $totalBeds; ?></div>
          </div>
          <div class="meta-box">
            <div class="label">Occupied Beds</div>
            <div class="value"><?php echo $occupiedBeds; ?></div>
          </div>
          <div class="meta-box">
            <div class="label">Available Beds</div>
            <div class="value"><?php echo $availableBeds; ?></div>
          </div>
          <div class="meta-box">
            <div class="label">Price</div>
            <div class="value">₹ <?php echo number_format($room['price']); ?></div>
          </div>
          <div class="meta-box">
            <div class="label">PG Name</div>
            <div class="value"><?php echo htmlspecialchars($room['pg_name']); ?></div>
          </div>
          <div class="meta-box">
            <div class="label">Location</div>
            <div class="value"><?php echo htmlspecialchars($room['location']); ?></div>
          </div>
          <div class="meta-box">
            <div class="label">Gender</div>
            <div class="value"><?php echo htmlspecialchars($room['gender_allowed']); ?></div>
          </div>
        </div>

        <div class="mt-4">
          <div class="label text-muted mb-2">PG Address</div>
          <div><?php echo htmlspecialchars($room['address']); ?></div>
        </div>
        <div class="mt-4">
          <div class="label text-muted mb-2">Room Facilities</div>
          <div class="facility-row">
            <?php if ($facilitiesArray): ?>
              <?php foreach ($facilitiesArray as $facility): ?>
                <span class="facility-chip"><?php echo htmlspecialchars($facility); ?></span>
              <?php endforeach; ?>
            <?php else: ?>
              <span class="facility-chip">Facilities not listed</span>
            <?php endif; ?>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>
</body>
</html>
