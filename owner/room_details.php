<?php
session_start();
require __DIR__ . '/../db.php';
require_once __DIR__ . '/owner_module_helpers.php';

if (!isset($_SESSION['owner'])) {
    header("Location: ../owner_login.php");
    exit();
}

ownerEnsureOwnerModuleSchema($conn);

$owner = ownerGetLoggedInOwner($conn, $_SESSION['owner']);
if (!$owner) {
    header("Location: ../owner_login.php");
    exit();
}

$ownerId = intval($owner['id']);
$roomId = intval($_GET['id'] ?? 0);

$stmt = $conn->prepare("
    SELECT
        r.*,
        p.pg_name,
        p.city,
        p.area,
        p.address AS pg_address,
        p.image AS pg_image,
        p.pg_image,
        p.pg_images,
        COALESCE(NULLIF(r.room_number, ''), NULLIF(r.room_no, ''), NULLIF(r.room_name, ''), CONCAT('Room ', r.id)) AS room_no_display,
        COALESCE(NULLIF(r.room_type, ''), NULLIF(r.type, ''), 'Sharing') AS room_type_display,
        COALESCE(r.total_beds, r.beds, 0) AS total_beds_display
    FROM rooms r
    JOIN pg_listings p ON r.pg_id = p.id
    WHERE r.id = ? AND p.owner_id = ?
    LIMIT 1
");
$stmt->bind_param("ii", $roomId, $ownerId);
$stmt->execute();
$room = $stmt->get_result()->fetch_assoc();

if (!$room) {
    header("Location: rooms.php");
    exit();
}

$totalBeds = max(0, intval($room['total_beds_display']));
$availableBeds = max(0, intval($room['available_beds'] ?? 0));
$occupiedBeds = max($totalBeds - $availableBeds, 0);
$statusText = $availableBeds > 0 ? 'Available' : 'Full';
$statusClass = $availableBeds > 0 ? 'status-available' : 'status-full';
$locationText = trim(implode(', ', array_filter([
    trim((string) ($room['area'] ?? '')),
    trim((string) ($room['city'] ?? ''))
])));
if ($locationText === '') {
    $locationText = 'Location not added';
}

$roomFacilities = array_filter(array_map('trim', explode(',', (string) ($room['room_facilities'] ?? $room['facilities'] ?? ''))));
$roomImages = ownerDecodeStoredList((string) ($room['room_images'] ?? ''));
if (!$roomImages && trim((string) ($room['image'] ?? '')) !== '') {
    $roomImages[] = trim((string) ($room['image'] ?? ''));
}
$pricePerBed = floatval($room['price_per_bed'] ?? 0);
if ($pricePerBed <= 0 && $totalBeds > 0) {
    $pricePerBed = round(floatval($room['price_per_room'] ?? ($room['price'] ?? 0)) / max($totalBeds, 1), 2);
}
$pricePerRoom = floatval($room['price_per_room'] ?? ($room['price'] ?? 0));

$roomImage = 'https://via.placeholder.com/960x540?text=Room+Image';
if ($roomImages && file_exists(__DIR__ . '/../uploads/' . $roomImages[0])) {
    $roomImage = '../uploads/' . $roomImages[0];
} elseif (!empty($room['image']) && file_exists(__DIR__ . '/../assets/images/' . $room['image'])) {
    $roomImage = '../assets/images/' . $room['image'];
} elseif (!empty($room['image']) && file_exists(__DIR__ . '/../uploads/' . $room['image'])) {
    $roomImage = '../uploads/' . $room['image'];
} elseif (!empty($room['pg_image']) && file_exists(__DIR__ . '/../uploads/' . $room['pg_image'])) {
    $roomImage = '../uploads/' . trim((string) $room['pg_image']);
} elseif (!empty($room['pg_images'])) {
    $images = array_filter(array_map('trim', explode(',', (string) $room['pg_images'])));
    if ($images) {
        $roomImage = '../uploads/' . $images[0];
    }
} elseif (!empty($room['pg_image'])) {
    $roomImage = '../uploads/' . trim((string) $room['pg_image']);
}

$roomDescription = trim((string) ($room['description'] ?? ''));
if ($roomDescription === '') {
    $roomDescription = 'This room is configured for bed-based bookings with clear capacity, pricing, and live availability tracking for the owner.';
}

$bookingStmt = $conn->prepare("
    SELECT
        b.id,
        b.room_id,
        COALESCE(NULLIF(b.guest_name, ''), CONCAT('Guest #', b.id)) AS guest_name,
        COALESCE(NULLIF(b.phone, ''), '-') AS phone,
        b.check_in,
        b.check_out,
        b.status,
        GREATEST(COALESCE(b.beds_booked, 1), 1) AS beds_booked
    FROM bookings b
    WHERE b.room_id = ?
      AND LOWER(b.status) IN ('approved', 'accepted', 'confirmed')
    ORDER BY COALESCE(b.check_in, CURDATE()) ASC, b.id ASC
");
$bookingStmt->bind_param("i", $roomId);
$bookingStmt->execute();
$bookingRows = $bookingStmt->get_result()->fetch_all(MYSQLI_ASSOC);

$bedAssignments = [];
$bedPointer = 1;
foreach ($bookingRows as $bookingRow) {
    $bedsBooked = max(1, intval($bookingRow['beds_booked'] ?? 1));
    for ($bedIndex = 0; $bedIndex < $bedsBooked && $bedPointer <= $totalBeds; $bedIndex++, $bedPointer++) {
        $bedAssignments[$bedPointer] = [
            'booking_id' => intval($bookingRow['id']),
            'name' => (string) $bookingRow['guest_name'],
            'phone' => (string) $bookingRow['phone'],
            'checkin' => !empty($bookingRow['check_in']) ? date('Y-m-d', strtotime((string) $bookingRow['check_in'])) : '-',
            'checkout' => !empty($bookingRow['check_out']) ? date('Y-m-d', strtotime((string) $bookingRow['check_out'])) : '-',
            'status' => (string) $bookingRow['status'],
        ];
    }
}

$pendingCount = 0;
$pendingStmt = $conn->prepare("
    SELECT COUNT(DISTINCT b.id) AS pending_count
    FROM bookings b
    JOIN rooms r ON r.id = b.room_id
    JOIN pg_listings p ON p.id = r.pg_id
    WHERE p.owner_id = ?
      AND b.status = 'Pending'
");
if ($pendingStmt) {
    $pendingStmt->bind_param("i", $ownerId);
    $pendingStmt->execute();
    $pendingCount = intval($pendingStmt->get_result()->fetch_assoc()['pending_count'] ?? 0);
}

$notificationStmt = $conn->prepare("SELECT COUNT(*) AS total FROM notifications WHERE owner_id = ? AND (status = 'Unread' OR is_read = 0)");
$unreadNotifications = 0;
if ($notificationStmt) {
    $notificationStmt->bind_param("i", $ownerId);
    $notificationStmt->execute();
    $unreadNotifications = intval($notificationStmt->get_result()->fetch_assoc()['total'] ?? 0);
}

$ownerImage = !empty($owner['profile_image'] ?? '') ? '../uploads/' . $owner['profile_image'] : '../uploads/default.png';
if (!file_exists(__DIR__ . '/../' . str_replace('../', '', $ownerImage))) {
    $ownerImage = '../uploads/default.png';
}

$pageTitle = 'Room Details';
$ownerActivePage = 'rooms';
$ownerRouteBase = '';
$ownerAppBase = '../';
$ownerTopbarLeftHtml = '<button class="hamburger" type="button"><i class="fas fa-bars"></i></button><div class="fw-semibold fs-5">Room Details</div>';
$ownerPageStyles = <<<"CSS"
.details-shell{max-width:1240px;margin:0 auto}
.details-card{background:#fff;border:1px solid var(--border);border-radius:18px;box-shadow:var(--shadow);padding:22px}
.hero-grid{display:grid;grid-template-columns:minmax(0,1.5fr) minmax(320px,.7fr);gap:22px}
.room-image{width:100%;height:320px;object-fit:cover;border-radius:18px;background:#eef2f7;border:1px solid var(--border)}
.meta-line{color:var(--muted);font-size:.96rem}
.price-pill,.info-pill{display:inline-flex;align-items:center;gap:8px;padding:10px 14px;border-radius:999px;font-weight:700;font-size:.86rem}
.price-pill{background:#eef4ff;color:#1d4ed8}
.info-pill{background:#f8fafc;border:1px solid #e2e8f0;color:#334155}
.summary-card{background:#f8fbff;border:1px solid var(--border);border-radius:18px;padding:20px}
.bed-badges{display:flex;flex-wrap:wrap;gap:10px;margin-top:14px}
.detail-badge{display:inline-flex;align-items:center;padding:9px 12px;border-radius:999px;font-size:.84rem;font-weight:700}
.status-pill{display:inline-flex;align-items:center;padding:8px 12px;border-radius:999px;font-size:.84rem;font-weight:700}
.status-available{background:#dcfce7;color:#166534}
.status-full{background:#fee2e2;color:#991b1b}
.info-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px;margin-top:18px}
.info-box{background:#f8fafc;border:1px solid var(--border);border-radius:16px;padding:16px}
.info-box .label{font-size:.83rem;color:var(--muted);margin-bottom:6px}
.info-box .value{font-size:1rem;font-weight:700;color:var(--text)}
.section-card{background:#fff;border:1px solid var(--border);border-radius:18px;box-shadow:var(--shadow);padding:22px;margin-top:22px}
.facility-wrap{display:flex;flex-wrap:wrap;gap:10px}
.facility-badge{display:inline-flex;align-items:center;gap:8px;padding:8px 12px;border-radius:999px;background:#eef4ff;color:#334155;font-weight:700;font-size:.82rem}
.gallery-row{display:flex;flex-wrap:wrap;gap:12px;margin-top:16px}
.gallery-thumb{width:110px;height:86px;object-fit:cover;border-radius:14px;border:1px solid var(--border);background:#eef2f7}
.bed-visual-card{background:#fff;border:1px solid var(--border);border-radius:18px;box-shadow:var(--shadow);padding:22px;margin-top:22px}
.bed-container{display:flex;gap:10px;flex-wrap:wrap}
.bed{font-size:30px;line-height:1;cursor:pointer;transition:transform .3s ease}
.bed:hover{transform:scale(1.2)}
.occupied{color:#dc2626}
.available{color:#16a34a}
.bed-label{margin-top:14px;color:var(--muted);font-size:.92rem}
@media (max-width:992px){.hero-grid,.info-grid{grid-template-columns:1fr}}
CSS;

include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/sidebar.php';
?>
      <div class="container-shell details-shell">
        <div class="details-card">
          <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
            <div>
              <h2 class="h3 mb-1"><?php echo htmlspecialchars($room['room_no_display']); ?> Details</h2>
              <div class="text-muted">Bed-based room view for <?php echo htmlspecialchars($room['pg_name']); ?>.</div>
            </div>
            <div class="d-flex gap-2 flex-wrap">
               <a href="owner_pg_details.php?id=<?php echo intval($room['pg_id']); ?>" 
   class="btn btn-secondary">
    Back to PG
</a>
              <a href="edit_room.php?id=<?php echo intval($room['id']); ?>" class="btn btn-primary">Edit Room</a>
              <a href="../owner/delete_room.php?id=<?php echo intval($room['id']); ?>" class="btn btn-danger">
    Delete Room
</a>
            </div>
          </div>

          <div class="hero-grid">
            <div>
              <img src="<?php echo htmlspecialchars($roomImage); ?>" alt="Room image" class="img-fluid rounded room-image">
              <div class="mt-4">
                <div class="d-flex align-items-start justify-content-between flex-wrap gap-3 mb-3">
                  <div>
                    <h1 class="h2 mb-1"><?php echo htmlspecialchars($room['room_no_display']); ?> <span class="text-muted">· <?php echo htmlspecialchars($room['room_type_display']); ?></span></h1>
                    <div class="meta-line"><i class="fas fa-building me-1"></i><?php echo htmlspecialchars($room['pg_name']); ?> · <i class="fas fa-location-dot ms-2 me-1"></i><?php echo htmlspecialchars($locationText); ?></div>
                  </div>
                  <div class="d-flex gap-2 flex-wrap">
                    <span class="price-pill"><i class="fas fa-indian-rupee-sign"></i>₹ <?php echo number_format($pricePerBed, 2); ?> / bed</span>
                    <span class="status-pill <?php echo $statusClass; ?>"><?php echo htmlspecialchars($statusText); ?></span>
                  </div>
                </div>
                <p class="text-muted mb-0" style="line-height:1.8;"><?php echo nl2br(htmlspecialchars($roomDescription)); ?></p>
                <?php if ($roomImages): ?>
                  <div class="gallery-row">
                    <?php foreach ($roomImages as $galleryImage): ?>
                      <img src="../uploads/<?php echo htmlspecialchars($galleryImage); ?>" alt="Room gallery image" class="gallery-thumb">
                    <?php endforeach; ?>
                  </div>
                <?php endif; ?>
              </div>
            </div>

            <aside class="summary-card">
              <h4 class="mb-2">Bed Summary</h4>
              <p class="text-muted mb-3">Current bed occupancy for this room.</p>
              <div class="bed-badges">
                <span class="detail-badge bg-primary text-white">Total: <?php echo $totalBeds; ?></span>
                <span class="detail-badge bg-danger text-white">Occupied: <?php echo $occupiedBeds; ?></span>
                <span class="detail-badge bg-success text-white">Available: <?php echo $availableBeds; ?></span>
              </div>

              <div class="info-grid">
                <div class="info-box">
                  <div class="label">Room No</div>
                  <div class="value"><?php echo htmlspecialchars($room['room_no_display']); ?></div>
                </div>
                <div class="info-box">
                  <div class="label">Room Type</div>
                  <div class="value"><?php echo htmlspecialchars($room['room_type_display']); ?></div>
                </div>
                <div class="info-box">
                  <div class="label">Price Per Bed</div>
                  <div class="value">₹ <?php echo number_format($pricePerBed, 2); ?></div>
                </div>
                <div class="info-box">
                  <div class="label">Room Total</div>
                  <div class="value">₹ <?php echo number_format($pricePerRoom, 2); ?></div>
                </div>
                <div class="info-box">
                  <div class="label">Status</div>
                  <div class="value"><?php echo htmlspecialchars($statusText); ?></div>
                </div>
              </div>
            </aside>
          </div>
        </div>

        <div class="section-card">
          <h4 class="mb-3">Room Information</h4>
          <div class="info-grid">
            <div class="info-box">
              <div class="label">Room No</div>
              <div class="value"><?php echo htmlspecialchars($room['room_no_display']); ?></div>
            </div>
            <div class="info-box">
              <div class="label">Room Type</div>
              <div class="value"><?php echo htmlspecialchars($room['room_type_display']); ?></div>
            </div>
            <div class="info-box">
              <div class="label">PG Name</div>
              <div class="value"><?php echo htmlspecialchars($room['pg_name']); ?></div>
            </div>
            <div class="info-box">
              <div class="label">Location</div>
              <div class="value"><?php echo htmlspecialchars($locationText); ?></div>
            </div>
            <div class="info-box">
              <div class="label">Price Per Bed</div>
              <div class="value">₹ <?php echo number_format($pricePerBed, 2); ?></div>
            </div>
            <div class="info-box">
              <div class="label">Price Per Room</div>
              <div class="value">₹ <?php echo number_format($pricePerRoom, 2); ?></div>
            </div>
            <div class="info-box">
              <div class="label">Bathroom Type</div>
              <div class="value"><?php echo htmlspecialchars($room['bathroom_type'] ?? 'Not specified'); ?></div>
            </div>
          </div>
        </div>

        <div class="section-card">
          <h4 class="mb-3">Facilities</h4>
          <div class="facility-wrap">
            <?php if ($roomFacilities): ?>
              <?php foreach ($roomFacilities as $facility): ?>
                <span class="facility-badge"><i class="fas fa-check-circle"></i><?php echo htmlspecialchars($facility); ?></span>
              <?php endforeach; ?>
            <?php else: ?>
              <span class="facility-badge">No facilities listed</span>
            <?php endif; ?>
          </div>
        </div>

        <div class="bed-visual-card">
          <h4 class="mb-3">Bed Occupancy</h4>
          <p class="text-muted mb-3">
            <span style="color:#16a34a;font-weight:600;">Available</span> |
            <span style="color:#dc2626;font-weight:600;">Occupied</span>
          </p>
          <div class="bed-container">
            <?php for ($i = 1; $i <= $totalBeds; $i++): ?>
              <?php if ($i <= $occupiedBeds): ?>
                <span class="bed occupied" title="Occupied bed" onclick="showBedDetails(<?php echo $i; ?>)">🛏️</span>
              <?php else: ?>
                <span class="bed available" title="Available bed" onclick="showBedDetails(<?php echo $i; ?>)">🛏️</span>
              <?php endif; ?>
            <?php endfor; ?>
          </div>
          <div class="bed-label">Click any bed to view booking or availability details.</div>
        </div>
      </div>
    </main>
  </div>
</div>

<div class="modal fade" id="bedModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">Bed Details</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <div id="bedInfo"></div>
      </div>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
const roomBookings = <?php echo json_encode($bedAssignments, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT); ?>;

function showBedDetails(bedNo) {
  const data = roomBookings[bedNo];
  const bedInfo = document.getElementById('bedInfo');

  if (data) {
    bedInfo.innerHTML =
      '<strong>Bed Number:</strong> ' + bedNo +
      '<br><strong>Guest:</strong> ' + data.name +
      '<br><strong>Phone:</strong> ' + data.phone +
      '<br><strong>Check-in:</strong> ' + data.checkin +
      '<br><strong>Check-out:</strong> ' + data.checkout +
      '<br><strong>Status:</strong> ' + data.status;
  } else {
    bedInfo.innerHTML =
      '<strong>Bed Number:</strong> ' + bedNo +
      '<br><strong>Status:</strong> Available' +
      '<br>This bed is currently open for booking.';
  }

  new bootstrap.Modal(document.getElementById('bedModal')).show();
}
</script>
</body>
</html>
