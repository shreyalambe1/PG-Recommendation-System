
<?php
session_start();
require_once __DIR__ . "/../config/db.php";
require "owner_module_helpers.php";

if (!isset($_SESSION['owner'])) {
    header("Location: owner_login.php");
    exit();
}

ownerEnsureOwnerModuleSchema($conn);

$owner = ownerGetLoggedInOwner($conn, $_SESSION['owner']);
if (!$owner) {
    header("Location: owner_login.php");
    exit();
}

$ownerId = intval($owner['id']);
$_SESSION['owner_id'] = $ownerId;
$flash = ownerPullFlash();
$roomId = intval($_GET['id'] ?? $_POST['room_id'] ?? 0);

$stmt = $conn->prepare("
    SELECT r.*, p.pg_name,
           COALESCE(NULLIF(r.room_number, ''), NULLIF(r.room_no, ''), NULLIF(r.room_name, ''), CONCAT('Room ', r.id)) AS room_no_display,
           COALESCE(r.total_beds, r.beds, 0) AS total_beds_display
    FROM rooms r
    JOIN pg_listings p ON p.id = r.pg_id
    WHERE r.id = ? AND p.owner_id = ?
    LIMIT 1
");
$stmt->bind_param("ii", $roomId, $ownerId);
$stmt->execute();
$room = $stmt->get_result()->fetch_assoc();

if (!$room) {
    header("Location: owner/rooms.php");
    exit();
}

$roomFacilities = array_filter(array_map('trim', explode(',', (string) ($room['room_facilities'] ?? $room['facilities'] ?? ''))));
$roomFacilityOptions = ['WiFi', 'AC', 'Non-AC', 'Attached Bathroom', 'Laundry', 'Food Included', 'Parking', 'Study Table', 'Cupboard', 'Balcony', 'Geyser', 'CCTV', 'Water', 'Electricity', 'Floor', 'Bed', 'Mattresses', 'Hot Water', 'Drinking Water'];

$roomTypeOptions = ['Single', 'Sharing'];
$roomGenderOptions = ['Male', 'Female', 'Other'];
$roomImages = ownerDecodeStoredList((string) ($room['room_images'] ?? ''));
if (!$roomImages && trim((string) ($room['image'] ?? '')) !== '') {
    $roomImages[] = trim((string) ($room['image'] ?? ''));
}
$currentImage = trim((string) ($room['image'] ?? ''));
$roomNumberValue = trim((string) ($room['room_number'] ?? $room['room_no_display'] ?? ''));
$roomTypeValue = trim((string) ($room['room_type'] ?? $room['type'] ?? 'Sharing'));
$pricePerRoomValue = floatval($room['price_per_room'] ?? ($room['price'] ?? 0));
$pricePerBedValue = floatval($room['price_per_bed'] ?? (($room['total_beds_display'] ?? 0) > 0 ? ($pricePerRoomValue / max(1, intval($room['total_beds_display']))) : 0));
$roomGenderValue = trim((string) ($room['gender'] ?? 'Other'));

$pageTitle = 'Edit Room';
$ownerActivePage = 'rooms';
$ownerTopbarLeftHtml = '<button class="hamburger" type="button"><i class="fas fa-bars"></i></button><div class="fw-semibold fs-5">Edit Room</div>';
$ownerPageStyles = <<<CSS
.edit-shell{max-width:980px;margin:0 auto}
.edit-card{background:#fff;border:1px solid var(--border);border-radius:18px;box-shadow:var(--shadow);padding:24px}
.section-box{border:1px solid var(--border);border-radius:18px;padding:20px;margin-bottom:18px;background:#fff}
.section-caption{font-size:.92rem;color:var(--muted);margin:-4px 0 16px}
.form-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px}
.form-grid-3{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:16px}
.check-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px}
.facility-check{display:flex;align-items:center;gap:10px;padding:12px 14px;border:1px solid #dbe4f0;border-radius:14px;background:#fbfdff}
.facility-check input{margin:0}
.readonly-field{background:#f8fafc}
.thumb-row{display:flex;flex-wrap:wrap;gap:12px;margin-bottom:14px}
.thumb-row img{width:92px;height:92px;object-fit:cover;border-radius:14px;border:1px solid var(--border);background:#eef2f7}
.upload-hint{color:var(--muted);font-size:.88rem;margin-top:8px}
.preview-img{width:100%;max-width:260px;height:170px;object-fit:cover;border-radius:16px;border:1px solid var(--border);background:#eef2f7}
@media (max-width:992px){.form-grid,.form-grid-3,.check-grid{grid-template-columns:1fr}}
CSS;

include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/sidebar.php';
?>
      <div class="container-shell edit-shell">
        <?php if ($flash): ?>
          <div class="flash-banner <?php echo ($flash['type'] ?? 'success') === 'warning' ? 'flash-warning' : 'flash-success'; ?>">
            <?php echo htmlspecialchars($flash['message'] ?? ''); ?>
          </div>
        <?php endif; ?>

        <div class="edit-card">
          <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
            <div>
              <h2 class="h3 mb-1">Edit Room</h2>
              <div class="text-muted"><?php echo htmlspecialchars($room['pg_name']); ?> - update room details, pricing, facilities, and image.</div>
            </div>
            <a href="owner_rooms.php" class="btn btn-outline-secondary">Back to Rooms</a>
          </div>

          <form action="../actions/room_action.php" method="POST" enctype="multipart/form-data">
            <input type="hidden" name="update_room" value="1">
            <input type="hidden" name="room_id" value="<?php echo intval($room['id']); ?>">
            <input type="hidden" name="pg_id" value="<?php echo intval($room['pg_id']); ?>">

            <div class="section-box">
              <h5 class="mb-3">Basic Info</h5>
              <div class="section-caption">Update the room identity and guest-facing filters without losing live occupancy tracking.</div>
              <div class="form-grid">
                <div>
                  <label class="form-label">Room Number</label>
                  <input type="text" name="room_number" class="form-control" value="<?php echo htmlspecialchars($roomNumberValue); ?>" required>
                </div>
                <div>
                  <label class="form-label">Room Type</label>
                  <select name="room_type" class="form-select">
                    <?php foreach ($roomTypeOptions as $type): ?>
                      <option value="<?php echo $type; ?>" <?php if ($roomTypeValue === $type) echo 'selected'; ?>><?php echo $type; ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <div>
                  <label class="form-label">Gender</label>
                  <select name="gender" class="form-select">
                    <?php foreach ($roomGenderOptions as $gender): ?>
                      <option value="<?php echo $gender; ?>" <?php if ($roomGenderValue === $gender) echo 'selected'; ?>><?php echo $gender; ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
              </div>
            </div>

            <div class="section-box">
              <h5 class="mb-3">Beds</h5>
              <div class="section-caption">Room capacity stays aligned with your bed-based booking system.</div>
              <div class="form-grid">
                <div>
                  <label class="form-label">Total Beds</label>
                  <input type="number" name="total_beds" min="1" class="form-control" value="<?php echo intval($room['total_beds_display']); ?>" required data-total-beds>
                </div>
              </div>
            </div>

            <div class="section-box">
              <h5 class="mb-3">Pricing</h5>
              <div class="section-caption">Room pricing is the source of truth. Per-bed pricing is calculated automatically.</div>
              <div class="form-grid">
                <div>
                  <label class="form-label">Price Per Room</label>
                  <input type="number" name="price_per_room" min="0" step="0.01" class="form-control" value="<?php echo htmlspecialchars((string) $pricePerRoomValue); ?>" required data-price-per-room>
                </div>
                <div>
                  <label class="form-label">Price Per Bed</label>
                  <input type="text" class="form-control readonly-field" value="<?php echo htmlspecialchars(number_format($pricePerBedValue, 2, '.', '')); ?>" readonly data-price-per-bed>
                </div>
              </div>
            </div>

            <div class="section-box">
              <h5 class="mb-3">Facilities</h5>
              <div class="check-grid">
                <?php foreach ($roomFacilityOptions as $facilityLabel): ?>
                  <?php $facilityId = 'room_edit_' . preg_replace('/[^a-z0-9]+/i', '_', strtolower($facilityLabel)); ?>
                  <label class="facility-check">
                    <input class="form-check-input" type="checkbox" name="facilities[]" value="<?php echo htmlspecialchars($facilityLabel); ?>" id="<?php echo htmlspecialchars($facilityId); ?>" <?php if (in_array($facilityLabel, $roomFacilities, true)) echo 'checked'; ?>>
                    <span><?php echo htmlspecialchars($facilityLabel); ?></span>
                  </label>
                <?php endforeach; ?>
              </div>
            </div>

           <div class="section-box">
    <h5 class="mb-3">Images</h5>

    <?php if (!empty($roomImages)): ?>
        <div class="thumb-row">
            <?php foreach ($roomImages as $storedImage): ?>
                <img
                    src="../uploads/<?php echo htmlspecialchars($storedImage); ?>"
                    alt="Current room image"
                    class="preview-img"
                >
            <?php endforeach; ?>
        </div>

    <?php elseif (!empty($currentImage)): ?>
        <div class="mb-3">
            <img
                src="../uploads/<?php echo htmlspecialchars($currentImage); ?>"
                alt="Current room image"
                class="preview-img"
            >
        </div>
    <?php endif; ?>

    <input
        type="file"
        name="room_images[]"
        class="form-control"
        accept="image/*"
        multiple
    >

    <div class="upload-hint">
        Leave empty to keep existing images. New uploads are appended to the room gallery.
    </div>
</div>

            <div class="d-flex gap-2">
              <button type="submit" class="btn btn-primary">Save Changes</button>
              <a href="owner/rooms.php" class="btn btn-outline-secondary">Cancel</a>
            </div>
          </form>
        </div>
      </div>
    </main>
  </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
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
</script>
</body>
</html>