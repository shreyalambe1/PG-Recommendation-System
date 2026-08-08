<?php
session_start();
require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/owner_module_helpers.php";

if (!isset($_SESSION['owner'])) {
    header("Location: owner_login.php");
    exit();
}

ownerEnsureOwnerModuleSchema($conn);
ownerExpirePastBookings($conn);

$owner = ownerGetLoggedInOwner($conn, $_SESSION['owner']);
if (!$owner) {
    header("Location: owner_login.php");
    exit();
}

$ownerId = intval($owner['id']);
$_SESSION['owner_id'] = $ownerId;
$flash = ownerPullFlash();
$selectedPgId = intval($_GET['pg_id'] ?? $_POST['pg_id'] ?? 0);
$showAdd = intval($_GET['show_add'] ?? 0) === 1;
$editRoomId = intval($_GET['edit_room'] ?? 0);
$search = trim($_GET['search'] ?? '');
$statusFilter = trim($_GET['availability'] ?? '');
$viewTab = strtolower(trim($_GET['tab'] ?? 'all'));
if (!in_array($viewTab, ['all', 'available', 'full'], true)) {
    $viewTab = 'all';
}
$roomFacilityOptions = ['WiFi', 'AC', 'Non-AC', 'Attached Bathroom', 'Laundry', 'Food Included', 'Parking', 'Study Table', 'Cupboard', 'Balcony', 'Geyser', 'CCTV', 'Water', 'Electricity', 'Bed', 'Mattresses', 'Hot Water', 'Drinking Water'];

$roomTypeOptions = ['Single', 'Sharing'];
$roomGenderOptions = ['Male', 'Female', 'Other'];

$pgOptionsStmt = $conn->prepare("SELECT id, pg_name FROM pg_listings WHERE owner_id = ? ORDER BY pg_name ASC");
$pgOptionsStmt->bind_param("i", $ownerId);
$pgOptionsStmt->execute();
$pgOptions = $pgOptionsStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$selectedPgName = '';
foreach ($pgOptions as $pgOption) {
    if ($selectedPgId === intval($pgOption['id'])) {
        $selectedPgName = (string) $pgOption['pg_name'];
        break;
    }
}
$summaryStmt = $conn->prepare("
    SELECT
        COUNT(DISTINCT p.id) AS total_pgs,
        COUNT(DISTINCT r.id) AS total_rooms,
        COALESCE(SUM(GREATEST(COALESCE(r.available_beds, 0), 0)), 0) AS available_beds,
        COUNT(DISTINCT CASE WHEN LOWER(COALESCE(b.status, '')) = 'pending' THEN b.id END) AS pending_requests,
        COUNT(DISTINCT CASE WHEN LOWER(COALESCE(b.status, '')) IN ('rejected', 'cancelled', 'canceled') THEN b.id END) AS rejected_requests
    FROM pg_listings p
    LEFT JOIN rooms r ON r.pg_id = p.id
    LEFT JOIN bookings b ON b.room_id = r.id
    WHERE p.owner_id = ?
");
$summaryStmt->bind_param("i", $ownerId);
$summaryStmt->execute();
$roomsSummary = $summaryStmt->get_result()->fetch_assoc() ?: [
    'total_pgs' => 0,
    'total_rooms' => 0,
    'available_beds' => 0,
    'pending_requests' => 0,
    'rejected_requests' => 0,
];
$pendingCount = intval($roomsSummary['pending_requests'] ?? 0);

$availabilityMode = '';
if (in_array(strtolower($statusFilter), ['available', 'full'], true)) {
    $availabilityMode = strtolower($statusFilter);
} elseif ($viewTab !== 'all') {
    $availabilityMode = $viewTab;
}

$pgCardsSql = "
    SELECT
        p.*,
        COUNT(DISTINCT r.id) AS total_rooms_count,
        COALESCE(SUM(COALESCE(r.total_beds, r.beds, 0)), 0) AS total_beds_sum,
        COALESCE(SUM(GREATEST(COALESCE(r.available_beds, 0), 0)), 0) AS available_beds_sum
    FROM pg_listings p
    LEFT JOIN rooms r ON r.pg_id = p.id
    WHERE p.owner_id = ?
";
$pgCardParams = [$ownerId];
$pgCardTypes = 'i';
if ($selectedPgId > 0) {
    $pgCardsSql .= " AND p.id = ?";
    $pgCardParams[] = $selectedPgId;
    $pgCardTypes .= 'i';
}
if ($search !== '') {
    $pgCardsSql .= " AND p.pg_name LIKE ?";
    $pgCardParams[] = '%' . $search . '%';
    $pgCardTypes .= 's';
}
$pgCardsSql .= " GROUP BY p.id";
if ($availabilityMode === 'available') {
    $pgCardsSql .= " HAVING available_beds_sum > 0";
} elseif ($availabilityMode === 'full') {
    $pgCardsSql .= " HAVING total_rooms_count > 0 AND available_beds_sum = 0";
}
$pgCardsSql .= " ORDER BY p.pg_name ASC";
$pgCardsStmt = $conn->prepare($pgCardsSql);
$pgCardsStmt->bind_param($pgCardTypes, ...$pgCardParams);
$pgCardsStmt->execute();
$pgCardsRaw = $pgCardsStmt->get_result()->fetch_all(MYSQLI_ASSOC);

$pgCards = [];
$visiblePgIds = [];
foreach ($pgCardsRaw as $pgCard) {
    $pgId = intval($pgCard['id']);
    $totalRoomsCount = intval($pgCard['total_rooms_count'] ?? 0);
    $totalBedsSum = intval($pgCard['total_beds_sum'] ?? 0);
    $availableBedsSum = intval($pgCard['available_beds_sum'] ?? 0);
    $occupiedBedsSum = max($totalBedsSum - $availableBedsSum, 0);
    $pgCard['listing_status'] = $totalRoomsCount > 0 ? 'Active' : 'Inactive';
    $pgCard['total_rooms_count'] = $totalRoomsCount;
    $pgCard['total_beds_sum'] = $totalBedsSum;
    $pgCard['available_beds_sum'] = $availableBedsSum;
    $pgCard['occupied_beds_sum'] = $occupiedBedsSum;
    $pgCards[$pgId] = $pgCard;
    $visiblePgIds[] = $pgId;
}

$roomRows = [];
if ($visiblePgIds) {
    $roomsSql = "
        SELECT
            r.*,
            p.pg_name,
            COALESCE(NULLIF(r.room_number, ''), NULLIF(r.room_no, ''), NULLIF(r.room_name, ''), CONCAT('Room ', r.id)) AS room_no_display,
            COALESCE(NULLIF(r.room_type, ''), NULLIF(r.type, ''), CASE
                WHEN COALESCE(r.total_beds, r.beds, 0) <= 1 THEN 'Single'
                ELSE 'Sharing'
            END) AS room_type_display,
            COALESCE(r.total_beds, r.beds, 0) AS total_beds_display,
            GREATEST(COALESCE(r.available_beds, 0), 0) AS available_beds_display,
            GREATEST(COALESCE(r.total_beds, r.beds, 0) - GREATEST(COALESCE(r.available_beds, 0), 0), 0) AS occupied_beds_display,
            COALESCE(NULLIF(r.price_per_room, 0), NULLIF(r.price, 0), 0) AS price_per_room_display,
            COALESCE(NULLIF(r.price_per_bed, 0), CASE
                WHEN COALESCE(r.total_beds, r.beds, 0) > 0 THEN COALESCE(NULLIF(r.price_per_room, 0), NULLIF(r.price, 0), 0) / COALESCE(r.total_beds, r.beds, 1)
                ELSE 0
            END) AS price_per_bed_display
        FROM rooms r
        JOIN pg_listings p ON p.id = r.pg_id
        WHERE p.owner_id = ?
    ";
    $roomParams = [$ownerId];
    $roomTypes = 'i';
    if ($selectedPgId > 0) {
        $roomsSql .= " AND p.id = ?";
        $roomParams[] = $selectedPgId;
        $roomTypes .= 'i';
    }
    if ($search !== '') {
        $roomsSql .= " AND p.pg_name LIKE ?";
        $roomParams[] = '%' . $search . '%';
        $roomTypes .= 's';
    }
    $roomsSql .= " ORDER BY p.pg_name ASC, r.id ASC";
    $roomsStmt = $conn->prepare($roomsSql);
    $roomsStmt->bind_param($roomTypes, ...$roomParams);
    $roomsStmt->execute();
    $roomRows = $roomsStmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

$groupedRooms = [];
foreach ($roomRows as $roomRow) {
    $pgId = intval($roomRow['pg_id']);
    if (!isset($pgCards[$pgId])) {
        continue;
    }
    $groupedRooms[$pgId][] = $roomRow;
}

$editingRoom = null;
if ($editRoomId > 0) {
    $editStmt = $conn->prepare("
        SELECT
            r.*,
            COALESCE(NULLIF(r.room_number, ''), NULLIF(r.room_no, ''), NULLIF(r.room_name, ''), CONCAT('Room ', r.id)) AS room_no_display,
            COALESCE(r.total_beds, r.beds, 0) AS total_beds_display
        FROM rooms r
        JOIN pg_listings p ON p.id = r.pg_id
        WHERE r.id = ? AND p.owner_id = ?
        LIMIT 1
    ");
    $editStmt->bind_param("ii", $editRoomId, $ownerId);
    $editStmt->execute();
    $editingRoom = $editStmt->get_result()->fetch_assoc() ?: null;
}

$ownerImage = !empty($owner['profile_image'] ?? '') ? 'uploads/' . $owner['profile_image'] : 'uploads/default.png';
if (!file_exists(__DIR__ . '/' . $ownerImage)) {
    $ownerImage = 'uploads/default.png';
}

$pageTitle = 'Owner Rooms';
$ownerActivePage = 'rooms';
$ownerTopbarLeftHtml = '<button class="hamburger" type="button"><i class="fas fa-bars"></i></button><div class="fw-semibold fs-5">Owner Room Management</div>';
$ownerPageStyles = <<<CSS
.card-panel{background:#fff;border:1px solid var(--border);border-radius:18px;box-shadow:0 16px 38px rgba(15,23,42,.06);padding:24px}
.form-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px 18px}
.form-grid-3{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:16px 18px}
.check-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px}
.section-box{border:1px solid var(--border);border-radius:18px;padding:20px;margin-bottom:18px;background:#fff}
.section-box h6{margin-bottom:14px}
.section-caption{font-size:.92rem;color:var(--muted);margin:-4px 0 16px}
.facility-check{display:flex;align-items:center;gap:10px;padding:12px 14px;border:1px solid #dbe4f0;border-radius:14px;background:#fbfdff}
.facility-check input{margin:0}
.readonly-field{background:#f8fafc}
.upload-hint{color:var(--muted);font-size:.88rem;margin-top:8px}
.thumb-row{display:flex;flex-wrap:wrap;gap:12px}
.thumb-row img{width:88px;height:88px;object-fit:cover;border-radius:14px;border:1px solid #dbe4f0;background:#f8fafc}
.summary-grid{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:18px;margin-bottom:24px}
.summary-card{border-radius:18px;color:#fff;padding:20px 22px;display:flex;justify-content:space-between;align-items:flex-start;box-shadow:0 16px 38px rgba(15,23,42,.09)}
.summary-card .label{font-size:.9rem;opacity:.86}
.summary-card .value{font-size:2rem;font-weight:700;line-height:1.1;margin-top:6px}
.summary-card i{font-size:1.8rem;opacity:.92}
.summary-blue{background:linear-gradient(135deg,#2563eb,#3b82f6)}
.summary-green{background:linear-gradient(135deg,#059669,#10b981)}
.summary-orange{background:linear-gradient(135deg,#ea580c,#f59e0b)}
.summary-purple{background:linear-gradient(135deg,#7c3aed,#8b5cf6)}
.summary-red{background:linear-gradient(135deg,#dc2626,#ef4444)}
.rooms-toolbar{display:flex;justify-content:space-between;align-items:flex-start;gap:16px;flex-wrap:wrap;margin-bottom:22px}
.rooms-lead h2{margin:0;font-size:1.45rem}
.rooms-lead p{margin:.45rem 0 0;color:var(--muted)}
.live-status{font-size:.9rem;color:var(--muted);padding-top:6px}
.tab-row{display:flex;gap:10px;flex-wrap:wrap;margin-bottom:18px}
.tab-pill{display:inline-flex;align-items:center;gap:8px;padding:11px 16px;border-radius:999px;background:#fff;border:1px solid #dbe4f0;color:#334155;font-weight:700;text-decoration:none}
.tab-pill.active{background:#0f172a;color:#fff;border-color:#0f172a;box-shadow:0 12px 26px rgba(15,23,42,.16)}
.filter-grid{display:grid;grid-template-columns:minmax(240px,1.35fr) minmax(180px,.8fr) auto;gap:14px;margin-bottom:22px}
.filter-actions{display:flex;gap:10px}
.pg-group{background:#fff;border:1px solid #e7edf5;border-radius:22px;box-shadow:0 16px 44px rgba(15,23,42,.06);padding:24px;margin-bottom:22px}
.pg-group-header{display:flex;justify-content:space-between;align-items:flex-start;gap:18px;flex-wrap:wrap;margin-bottom:18px}
.pg-title{margin:0;font-size:1.25rem;font-weight:700;color:#0f172a}
.pg-address{margin:8px 0 0;color:var(--muted);max-width:720px}
.listing-badge{display:inline-flex;align-items:center;padding:7px 12px;border-radius:999px;font-size:.8rem;font-weight:700}
.listing-active{background:#dcfce7;color:#166534}
.listing-inactive{background:#e2e8f0;color:#475569}
.header-actions{display:flex;gap:10px;flex-wrap:wrap;justify-content:flex-end}
.header-actions .btn{border-radius:999px;padding:.5rem .95rem}
.stats-strip{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:14px;margin-bottom:18px}
.stat-box{background:#f8fafc;border:1px solid #e2e8f0;border-radius:16px;padding:16px}
.stat-label{font-size:.85rem;color:var(--muted)}
.stat-value{margin-top:8px;font-size:1.35rem;font-weight:700;color:#0f172a}
.rooms-table-wrap{overflow:auto;border:1px solid #edf2f7;border-radius:18px}
.rooms-table{width:100%;min-width:860px;border-collapse:separate;border-spacing:0}
.rooms-table thead th{background:#f8fafc;color:#475569;font-size:.82rem;font-weight:700;letter-spacing:.01em;padding:15px 16px;border-bottom:1px solid #e5e7eb}
.rooms-table tbody td{padding:16px;border-bottom:1px solid #eef2f7;color:#0f172a;vertical-align:middle}
.rooms-table tbody tr:last-child td{border-bottom:none}
.room-main{font-weight:700}
.room-sub{font-size:.88rem;color:var(--muted);margin-top:4px}
.facility-inline{display:flex;flex-wrap:wrap;gap:8px;margin-top:10px}
.facility-badge{display:inline-flex;align-items:center;padding:6px 10px;border-radius:999px;background:#eef4ff;color:#35518a;font-size:.76rem;font-weight:700}
.bed-pill{display:inline-flex;align-items:center;padding:7px 12px;border-radius:999px;font-weight:700;font-size:.82rem}
.bed-green{background:#dcfce7;color:#166534}
.bed-slate{background:#e2e8f0;color:#334155}
.status-badge{display:inline-flex;align-items:center;padding:7px 12px;border-radius:999px;font-size:.8rem;font-weight:700}
.status-available{background:#dcfce7;color:#166534}
.status-full{background:#fee2e2;color:#991b1b}
.empty-state{padding:32px;border:1px dashed #d8e1ed;border-radius:18px;text-align:center;color:var(--muted);background:#fcfdff}
@media (max-width:1200px){.summary-grid{grid-template-columns:repeat(3,minmax(0,1fr))}}
@media (max-width:992px){.form-grid,.form-grid-3,.filter-grid,.check-grid,.stats-strip,.summary-grid{grid-template-columns:1fr}}
CSS;

include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/sidebar.php';
?>
      <div class="container-shell">
        <?php if ($flash): ?>
          <div class="flash-banner <?php echo ($flash['type'] ?? 'success') === 'warning' ? 'flash-warning' : 'flash-success'; ?>">
            <?php echo htmlspecialchars($flash['message'] ?? ''); ?>
          </div>
        <?php endif; ?>

        <?php if ($showAdd && $selectedPgId > 0): ?>
          <section class="card-panel mb-4">
            <h5 class="mb-3">Add Room</h5>
            <form method="post" action="../actions/room_action.php" enctype="multipart/form-data" data-room-calculator>
              <input type="hidden" name="add_room" value="1">
              <input type="hidden" name="pg_id" value="<?php echo $selectedPgId; ?>">
              <div class="section-box">
                <h6>Basic Info</h6>
                <div class="section-caption">Create a room that is ready for bed-based availability and future bookings.</div>
                <div class="form-grid">
                  <div>
                    <label class="form-label">Room Number</label>
                    <input type="text" name="room_number" class="form-control" required>
                  </div>
                  <div>
                    <label class="form-label">Room Type</label>
                    <select name="room_type" class="form-select">
                      <?php foreach ($roomTypeOptions as $type): ?>
                        <option value="<?php echo $type; ?>"><?php echo $type; ?></option>
                      <?php endforeach; ?>
                    </select>
                  </div>
				  <div>
                    <label class="form-label">Floor Number</label>
                    <input type="text" name="floor" class="form-control" required>
                  </div>
                  <div>
                    <label class="form-label">Gender</label>
                    <select name="gender" class="form-select">
                      <?php foreach ($roomGenderOptions as $gender): ?>
                        <option value="<?php echo $gender; ?>"><?php echo $gender; ?></option>
                      <?php endforeach; ?>
                    </select>
                  </div>
                </div>
              </div>
              <div class="section-box">
                <h6>Beds</h6>
                <div class="section-caption">Available beds are automatically set from total beds when the room is created.</div>
                <div class="form-grid">
                  <div>
                    <label class="form-label">Total Beds</label>
                    <input type="number" min="1" name="total_beds" class="form-control" value="1" required data-total-beds>
                  </div>
                </div>
              </div>
              <div class="section-box">
                <h6>Pricing</h6>
                <div class="section-caption">Enter room pricing once. Per-bed pricing is calculated automatically from total beds.</div>
                <div class="form-grid">
                  <div>
                    <label class="form-label">Price Per Room</label>
                    <input type="number" min="0" step="0.01" name="price_per_room" class="form-control" required data-price-per-room>
                  </div>
                  <div>
                    <label class="form-label">Price Per Bed</label>
                    <input type="text" class="form-control readonly-field" value="0.00" readonly data-price-per-bed>
                  </div>
                </div>
              </div>
              <div class="section-box">
                <h6>Facilities</h6>
                <div class="check-grid">
                  <?php foreach ($roomFacilityOptions as $facilityLabel): ?>
                    <?php $facilityId = 'room_add_' . preg_replace('/[^a-z0-9]+/i', '_', strtolower($facilityLabel)); ?>
                    <label class="facility-check" for="<?php echo htmlspecialchars($facilityId); ?>">
                      <input class="form-check-input" type="checkbox" name="facilities[]" value="<?php echo htmlspecialchars($facilityLabel); ?>" id="<?php echo htmlspecialchars($facilityId); ?>">
                      <span><?php echo htmlspecialchars($facilityLabel); ?></span>
                    </label>
                  <?php endforeach; ?>
                </div>
              </div>
              <div class="section-box">
                <h6>Images Upload</h6>
                <input type="file" name="room_images[]" class="form-control" accept="image/*" multiple>
                <div class="upload-hint">You can upload multiple room photos. The first uploaded image becomes the primary room image.</div>
              </div>
              <div class="d-flex gap-2 mt-3">
                <button type="submit" class="btn btn-primary">Add Room</button>
                <a href="owner/owner_rooms.php?pg_id=<?php echo $selectedPgId; ?>" class="btn btn-outline-secondary">Cancel</a>
              </div>
            </form>
          </section>
        <?php endif; ?>

        <?php if ($editingRoom): ?>
          <section class="card-panel mb-4">
            <h5 class="mb-3">Edit Room</h5>
            <form method="post" action="actions/room_action.php" enctype="multipart/form-data" data-room-calculator>
              <input type="hidden" name="update_room" value="1">
              <input type="hidden" name="room_id" value="<?php echo intval($editingRoom['id']); ?>">
              <input type="hidden" name="pg_id" value="<?php echo intval($editingRoom['pg_id']); ?>">
              <?php $roomFacilityValues = array_filter(array_map('trim', explode(',', (string) ($editingRoom['facilities'] ?? $editingRoom['room_facilities'] ?? '')))); ?>
              <?php $editingRoomImages = ownerDecodeStoredList((string) ($editingRoom['room_images'] ?? '')); ?>
              <?php if (!$editingRoomImages && !empty($editingRoom['image'])) { $editingRoomImages = [trim((string) $editingRoom['image'])]; } ?>
              <div class="section-box">
                <h6>Basic Info</h6>
                <div class="section-caption">Keep the room record aligned with live bed inventory and guest filters.</div>
                <div class="form-grid">
                  <div>
                    <label class="form-label">Room Number</label>
                    <input type="text" name="room_number" class="form-control" value="<?php echo htmlspecialchars($editingRoom['room_number'] ?? $editingRoom['room_no_display']); ?>" required>
                  </div>
                  <div>
                    <label class="form-label">Room Type</label>
                    <select name="room_type" class="form-select">
                      <?php foreach ($roomTypeOptions as $type): ?>
                        <option value="<?php echo $type; ?>" <?php if ((($editingRoom['room_type'] ?? $editingRoom['type'] ?? '') === $type)) echo 'selected'; ?>><?php echo $type; ?></option>
                      <?php endforeach; ?>
                    </select>
                  </div>
                  <div>
                    <label class="form-label">Gender</label>
                    <select name="gender" class="form-select">
                      <?php foreach ($roomGenderOptions as $gender): ?>
                        <option value="<?php echo $gender; ?>" <?php if ((($editingRoom['gender'] ?? 'Other') === $gender)) echo 'selected'; ?>><?php echo $gender; ?></option>
                      <?php endforeach; ?>
                    </select>
                  </div>
                </div>
              </div>
              <div class="section-box">
                <h6>Beds</h6>
                <div class="section-caption">Available beds stay aligned with accepted bookings and total room capacity.</div>
                <div class="form-grid">
                  <div>
                    <label class="form-label">Total Beds</label>
                    <input type="number" min="1" name="total_beds" class="form-control" value="<?php echo intval($editingRoom['total_beds_display']); ?>" required data-total-beds>
                  </div>
                </div>
              </div>
              <div class="section-box">
                <h6>Pricing</h6>
                <div class="section-caption">Room pricing is the source of truth. Per-bed pricing updates automatically.</div>
                <div class="form-grid">
                  <div>
                    <label class="form-label">Price Per Room</label>
                    <input type="number" min="0" step="0.01" name="price_per_room" class="form-control" value="<?php echo htmlspecialchars((string) floatval($editingRoom['price_per_room'] ?? $editingRoom['price'] ?? 0)); ?>" required data-price-per-room>
                  </div>
                  <div>
                    <label class="form-label">Price Per Bed</label>
                    <input type="text" class="form-control readonly-field" value="<?php echo htmlspecialchars(number_format(floatval($editingRoom['price_per_bed'] ?? 0), 2, '.', '')); ?>" readonly data-price-per-bed>
                  </div>
                </div>
              </div>
              <div class="section-box">
                <h6>Facilities</h6>
                <div class="check-grid">
                  <?php foreach ($roomFacilityOptions as $facilityLabel): ?>
                    <?php $facilityId = 'room_edit_' . preg_replace('/[^a-z0-9]+/i', '_', strtolower($facilityLabel)); ?>
                    <label class="facility-check" for="<?php echo htmlspecialchars($facilityId); ?>">
                      <input class="form-check-input" type="checkbox" name="facilities[]" value="<?php echo htmlspecialchars($facilityLabel); ?>" id="<?php echo htmlspecialchars($facilityId); ?>" <?php if (in_array($facilityLabel, $roomFacilityValues, true)) echo 'checked'; ?>>
                      <span><?php echo htmlspecialchars($facilityLabel); ?></span>
                    </label>
                  <?php endforeach; ?>
                </div>
              </div>
              <div class="section-box">
                <h6>Images Upload</h6>
                <?php if ($editingRoomImages): ?>
                  <div class="thumb-row mb-3">
                    <?php foreach ($editingRoomImages as $storedImage): ?>
                      <img src="uploads/<?php echo htmlspecialchars($storedImage); ?>" alt="Room image">
                    <?php endforeach; ?>
                  </div>
                <?php endif; ?>
                <input type="file" name="room_images[]" class="form-control" accept="image/*" multiple>
                <div class="upload-hint">New uploads are added to the room gallery and the first image stays the cover image.</div>
              </div>
              <div class="d-flex gap-2 mt-3">
                <button type="submit" class="btn btn-primary">Save Changes</button>
                <a href="owner/owner_rooms.php" class="btn btn-outline-secondary">Cancel</a>
              </div>
            </form>
          </section>
        <?php endif; ?>

        <section class="summary-grid">
          <div class="summary-card summary-blue">
            <div><div class="label">Total PGs</div><div class="value"><?php echo intval($roomsSummary['total_pgs']); ?></div></div>
            <i class="fas fa-building"></i>
          </div>
          <div class="summary-card summary-green">
            <div><div class="label">Total Rooms</div><div class="value"><?php echo intval($roomsSummary['total_rooms']); ?></div></div>
            <i class="fas fa-door-open"></i>
          </div>
          <div class="summary-card summary-orange">
            <div><div class="label">Available Beds</div><div class="value" id="summary_available_beds"><?php echo intval($roomsSummary['available_beds']); ?></div></div>
            <i class="fas fa-bed"></i>
          </div>
          <div class="summary-card summary-purple">
            <div><div class="label">Pending Requests</div><div class="value"><?php echo intval($roomsSummary['pending_requests']); ?></div></div>
            <i class="fas fa-hourglass-half"></i>
          </div>
          <div class="summary-card summary-red">
            <div><div class="label">Rejected Requests</div><div class="value"><?php echo intval($roomsSummary['rejected_requests']); ?></div></div>
            <i class="fas fa-ban"></i>
          </div>
        </section>

        <section class="card-panel">
          <div class="rooms-toolbar">
            <div class="rooms-lead">
              <h2>Rooms</h2>
              <p>
                <?php if ($selectedPgName !== ''): ?>
                  Grouped room inventory for <?php echo htmlspecialchars($selectedPgName); ?>.
                <?php else: ?>
                  Grouped PG view with live bed availability across your entire portfolio.
                <?php endif; ?>
              </p>
            </div>
            <div id="rooms-live-status" class="live-status">Live updates every 5 seconds</div>
          </div>

          <?php
            $tabBaseParams = ['search' => $search];
            if ($selectedPgId > 0) {
                $tabBaseParams['pg_id'] = $selectedPgId;
            }
            if ($statusFilter !== '') {
                $tabBaseParams['availability'] = $statusFilter;
            }
          ?>
          <div class="tab-row">
            <a class="tab-pill <?php echo $viewTab === 'all' ? 'active' : ''; ?>" href="owner/owner_rooms.php?<?php echo htmlspecialchars(http_build_query(array_merge($tabBaseParams, ['tab' => 'all']))); ?>">All PGs</a>
            <a class="tab-pill <?php echo $viewTab === 'available' ? 'active' : ''; ?>" href="owner/owner_rooms.php?<?php echo htmlspecialchars(http_build_query(array_merge($tabBaseParams, ['tab' => 'available']))); ?>">Available Beds</a>
            <a class="tab-pill <?php echo $viewTab === 'full' ? 'active' : ''; ?>" href="owner/owner_rooms.php?<?php echo htmlspecialchars(http_build_query(array_merge($tabBaseParams, ['tab' => 'full']))); ?>">Fully Occupied</a>
          </div>

          <form method="get" class="filter-grid">
            <input type="hidden" name="tab" value="<?php echo htmlspecialchars($viewTab); ?>">
            <?php if ($selectedPgId > 0): ?>
              <input type="hidden" name="pg_id" value="<?php echo intval($selectedPgId); ?>">
            <?php endif; ?>
            <input type="text" name="search" class="form-control" placeholder="Search by PG name" value="<?php echo htmlspecialchars($search); ?>">
            <select name="availability" class="form-select">
              <option value="">All Availability</option>
              <option value="available" <?php if ($statusFilter === 'available') echo 'selected'; ?>>Available</option>
              <option value="full" <?php if ($statusFilter === 'full') echo 'selected'; ?>>Full</option>
            </select>
            <div class="filter-actions">
              <button class="btn btn-primary" type="submit">Apply</button>
              <a href="owner/owner_rooms.php<?php echo $selectedPgId > 0 ? '?pg_id=' . $selectedPgId : ''; ?>" class="btn btn-outline-secondary">Clear</a>
            </div>
          </form>

          <div class="mt-4">
            <?php if (!$pgCards): ?>
              <div class="empty-state">
                <div class="fw-semibold mb-1">No PG groups match your current filters.</div>
                <div>Try another PG name or switch the availability tab.</div>
              </div>
            <?php endif; ?>

            <?php foreach ($pgCards as $pgId => $pg): ?>
              <?php
                $pgAddress = trim(implode(', ', array_filter([
                    $pg['address'] ?? '',
                    $pg['area'] ?? '',
                    $pg['city'] ?? '',
                    $pg['location'] ?? ''
                ])));
                $listingStatusClass = ($pg['listing_status'] ?? 'Inactive') === 'Active' ? 'listing-active' : 'listing-inactive';
                $pgRooms = $groupedRooms[$pgId] ?? [];
              ?>
              <article class="pg-group" data-pg-card="<?php echo intval($pgId); ?>">
                <div class="pg-group-header">
                  <div>
                    <div class="d-flex align-items-center gap-3 flex-wrap">
                      <h3 class="pg-title"><?php echo htmlspecialchars($pg['pg_name']); ?></h3>
                      <span id="pg_status_<?php echo intval($pgId); ?>" class="listing-badge <?php echo $listingStatusClass; ?>"><?php echo htmlspecialchars($pg['listing_status']); ?></span>
                    </div>
                    <div class="pg-address"><?php echo htmlspecialchars($pgAddress !== '' ? $pgAddress : 'Address not added yet'); ?></div>
                  </div>
                  <div class="header-actions">
                    <a href="../public/pg_details.php?id=<?php echo intval($pgId); ?>"
   class="btn btn-outline-primary btn-sm">
    View PG
</a>
                     <a href="add_room.php?pg_id=<?php echo intval($pgId); ?>" class="btn btn-primary btn-sm">Add Room</a>
                    <a href="edit_pg.php?id=<?php echo intval($pgId); ?>" class="btn btn-outline-secondary btn-sm">Edit PG</a>
<form method="post" action="delete_pg.php" class="d-inline" onsubmit="return confirm('Delete this PG? This will remove only your own PG listing.');">
                      <input type="hidden" name="id" value="<?php echo intval($pgId); ?>">
                      <button type="submit" class="btn btn-outline-danger btn-sm">Delete PG</button>
                    </form>
                  </div>
                </div>

                <div class="stats-strip">
                  <div class="stat-box">
                    <div class="stat-label">Total Rooms</div>
                    <div class="stat-value" id="pg_rooms_<?php echo intval($pgId); ?>"><?php echo intval($pg['total_rooms_count']); ?></div>
                  </div>
                  <div class="stat-box">
                    <div class="stat-label">Total Beds</div>
                    <div class="stat-value" id="pg_totalbeds_<?php echo intval($pgId); ?>"><?php echo intval($pg['total_beds_sum']); ?></div>
                  </div>
                  <div class="stat-box">
                    <div class="stat-label">Available Beds</div>
                    <div class="stat-value" id="pg_available_<?php echo intval($pgId); ?>" style="color:#166534;"><?php echo intval($pg['available_beds_sum']); ?></div>
                  </div>
                  <div class="stat-box">
                    <div class="stat-label">Occupied Beds</div>
                    <div class="stat-value" id="pg_occupied_<?php echo intval($pgId); ?>"><?php echo intval($pg['occupied_beds_sum']); ?></div>
                  </div>
                </div>

                <div class="rooms-table-wrap">
                  <table class="rooms-table">
                    <thead>
                      <tr>
                        <th>Room No</th>
                        <th>Room Type</th>
                        <th>Total Beds</th>
                        <th>Available Beds</th>
                        <th>Occupied Beds</th>
                        <th>Pricing</th>
                        <th>Status</th>
                        <th>Action</th>
                      </tr>
                    </thead>
                    <tbody>
                      <?php if (!$pgRooms): ?>
                        <tr>
                          <td colspan="8">
                            <div class="empty-state">No rooms added for this PG yet.</div>
                          </td>
                        </tr>
                      <?php endif; ?>
                      <?php foreach ($pgRooms as $room): ?>
                        <?php
                          $roomIsAvailable = intval($room['available_beds_display']) > 0;
                          $facilitiesArray = array_filter(array_map('trim', explode(",", (string) ($room['room_facilities'] ?? $room['facilities'] ?? ''))));
                        ?>
                        <tr data-room-row="<?php echo intval($room['id']); ?>" data-room-pg="<?php echo intval($pgId); ?>">
                          <td>
                            <div class="room-main"><?php echo htmlspecialchars($room['room_no_display']); ?></div>
                            <div class="room-sub">Floor <?php echo intval($room['floor'] ?? 0); ?></div>
                            <?php if ($facilitiesArray): ?>
                              <div class="facility-inline">
                                <?php foreach ($facilitiesArray as $f): ?>
                                  <span class="facility-badge"><?php echo htmlspecialchars($f); ?></span>
                                <?php endforeach; ?>
                              </div>
                            <?php endif; ?>
                          </td>
                          <td><?php echo htmlspecialchars($room['room_type_display']); ?></td>
                          <td id="total_<?php echo intval($room['id']); ?>"><?php echo intval($room['total_beds_display']); ?></td>
                          <td><span class="bed-pill bed-green" id="avail_<?php echo intval($room['id']); ?>"><?php echo intval($room['available_beds_display']); ?></span></td>
                          <td><span class="bed-pill bed-slate" id="occ_<?php echo intval($room['id']); ?>"><?php echo intval($room['occupied_beds_display']); ?></span></td>
                          <td>
                            <div class="room-main">₹ <?php echo number_format(floatval($room['price_per_room_display']), 2); ?> / Room</div>
                            <div class="room-sub">₹ <?php echo number_format(floatval($room['price_per_bed_display']), 2); ?> / Bed</div>
                          </td>
                          <td><span class="status-badge <?php echo $roomIsAvailable ? 'status-available' : 'status-full'; ?>" id="status_<?php echo intval($room['id']); ?>"><?php echo $roomIsAvailable ? 'Available' : 'Full'; ?></span></td>
                          <td>
                            <a href="room_details.php?id=<?php echo intval($room['id']); ?>" class="btn btn-outline-primary btn-sm">View Details</a>
                          </td>
                        </tr>
                      <?php endforeach; ?>
                    </tbody>
                  </table>
                </div>
              </article>
            <?php endforeach; ?>
          </div>
        </section>
      </div>
    </main>
  </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
function bindRoomCalculators() {
  document.querySelectorAll('[data-room-calculator]').forEach((section) => {
    const totalBedsInput = section.querySelector('[data-total-beds]');
    const pricePerRoomInput = section.querySelector('[data-price-per-room]');
    const pricePerBedInput = section.querySelector('[data-price-per-bed]');

    const syncSection = () => {
      const totalBeds = Math.max(parseInt(totalBedsInput?.value || '1', 10) || 1, 1);
      const pricePerRoom = Math.max(parseFloat(pricePerRoomInput?.value || '0') || 0, 0);
      const pricePerBed = totalBeds > 0 ? (pricePerRoom / totalBeds) : 0;

      if (totalBedsInput) {
        totalBedsInput.value = totalBeds;
      }
      if (pricePerBedInput) {
        pricePerBedInput.value = pricePerBed.toFixed(2);
      }
    };

    if (totalBedsInput) {
      totalBedsInput.addEventListener('input', syncSection);
      totalBedsInput.addEventListener('change', syncSection);
    }
    if (pricePerRoomInput) {
      pricePerRoomInput.addEventListener('input', syncSection);
      pricePerRoomInput.addEventListener('change', syncSection);
    }

    syncSection();
  });
}

const ownerRoomsPgId = <?php echo intval($selectedPgId); ?>;
const visiblePgIds = <?php echo json_encode(array_values($visiblePgIds)); ?>;
const ownerRoomsApiUrl = 'owner/api/get_rooms_live.php' + (ownerRoomsPgId > 0 ? '?pg_id=' + ownerRoomsPgId : '');

function setRoomStatus(roomId, availableBeds) {
  const statusEl = document.getElementById('status_' + roomId);
  if (!statusEl) {
    return;
  }
  const isAvailable = Number(availableBeds || 0) > 0;
  statusEl.innerText = isAvailable ? 'Available' : 'Full';
  statusEl.classList.toggle('status-available', isAvailable);
  statusEl.classList.toggle('status-full', !isAvailable);
}

function updateOwnerRoomsUI(rooms) {
  const pgStats = {};

  rooms.forEach((room) => {
    const roomId = Number(room.id || 0);
    const pgId = Number(room.pg_id || 0);
    const availableBeds = Number(room.available_beds || 0);
    const totalBeds = Number(room.total_beds || 0);
    const occupiedBeds = Math.max(totalBeds - availableBeds, 0);

    const availEl = document.getElementById('avail_' + roomId);
    const occEl = document.getElementById('occ_' + roomId);
    const totalEl = document.getElementById('total_' + roomId);
    if (availEl) {
      availEl.innerText = availableBeds;
    }
    if (occEl) {
      occEl.innerText = occupiedBeds;
    }
    if (totalEl) {
      totalEl.innerText = totalBeds;
    }
    setRoomStatus(roomId, availableBeds);

    if (!visiblePgIds.includes(pgId)) {
      return;
    }

    if (!pgStats[pgId]) {
      pgStats[pgId] = { rooms: 0, total: 0, available: 0, occupied: 0 };
    }
    pgStats[pgId].rooms += 1;
    pgStats[pgId].total += totalBeds;
    pgStats[pgId].available += availableBeds;
    pgStats[pgId].occupied += occupiedBeds;
  });

  let visibleAvailableBeds = 0;
  visiblePgIds.forEach((pgId) => {
    const stats = pgStats[pgId] || { rooms: 0, total: 0, available: 0, occupied: 0 };
    visibleAvailableBeds += stats.available;

    const roomsEl = document.getElementById('pg_rooms_' + pgId);
    const totalEl = document.getElementById('pg_totalbeds_' + pgId);
    const availableEl = document.getElementById('pg_available_' + pgId);
    const occupiedEl = document.getElementById('pg_occupied_' + pgId);
    const statusEl = document.getElementById('pg_status_' + pgId);

    if (roomsEl) {
      roomsEl.innerText = stats.rooms;
    }
    if (totalEl) {
      totalEl.innerText = stats.total;
    }
    if (availableEl) {
      availableEl.innerText = stats.available;
    }
    if (occupiedEl) {
      occupiedEl.innerText = stats.occupied;
    }
    if (statusEl) {
      const isActive = stats.rooms > 0;
      statusEl.innerText = isActive ? 'Active' : 'Inactive';
      statusEl.classList.toggle('listing-active', isActive);
      statusEl.classList.toggle('listing-inactive', !isActive);
    }
  });

  const summaryAvailableEl = document.getElementById('summary_available_beds');
  if (summaryAvailableEl && visiblePgIds.length > 0) {
    summaryAvailableEl.innerText = visibleAvailableBeds;
  }
}

function refreshOwnerRooms() {
  const liveStatus = document.getElementById('rooms-live-status');
  if (liveStatus) {
    liveStatus.innerText = 'Updating...';
  }

  fetch(ownerRoomsApiUrl, { cache: 'no-store' })
    .then((res) => res.json())
    .then((payload) => {
      if (!payload.ok || !Array.isArray(payload.rooms)) {
        throw new Error('Invalid live response');
      }
      updateOwnerRoomsUI(payload.rooms);
      if (liveStatus) {
        liveStatus.innerText = 'Updated just now';
      }
    })
    .catch(() => {
      if (liveStatus) {
        liveStatus.innerText = 'Live update unavailable';
      }
    });
}

bindRoomCalculators();
refreshOwnerRooms();
setInterval(refreshOwnerRooms, 5000);
</script>
</body>
</html>
