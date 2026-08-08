<?php
session_start();
require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/owner_module_helpers.php";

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
$flash = ownerPullFlash();
$pgId = intval($_GET['id'] ?? $_POST['pg_id'] ?? 0);

$stmt = $conn->prepare("SELECT * FROM pg_listings WHERE id = ? AND owner_id = ? LIMIT 1");
$stmt->bind_param("ii", $pgId, $ownerId);
$stmt->execute();
$pg = $stmt->get_result()->fetch_assoc();

if (!$pg) {
    header("Location: owner/dashboard.php");
    exit();
}

$selectedFacilities = array_filter(array_map('trim', explode(',', (string) ($pg['facilities'] ?? ''))));
$galleryValues = array_filter(array_map('trim', explode(',', (string) ($pg['pg_images'] ?? ''))));
$currentImage = trim((string) (($pg['image'] ?? '') ?: ($pg['pg_image'] ?? '') ?: ($galleryValues[0] ?? '')));

$pageTitle = 'Edit PG';
$ownerActivePage = 'pgs';
$ownerTopbarLeftHtml = '<button class="hamburger" type="button"><i class="fas fa-bars"></i></button><div class="fw-semibold fs-5">Edit PG</div>';
$ownerPageStyles = <<<CSS
.edit-shell{max-width:980px;margin:0 auto}
.edit-card{background:#fff;border:1px solid var(--border);border-radius:18px;box-shadow:var(--shadow);padding:24px}
.section-box{border:1px solid var(--border);border-radius:16px;padding:18px;margin-bottom:18px;background:#fff}
.form-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px}
.check-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}
.preview-img{width:100%;max-width:260px;height:170px;object-fit:cover;border-radius:16px;border:1px solid var(--border);background:#eef2f7}
@media (max-width:992px){.form-grid,.check-grid{grid-template-columns:1fr}}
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
              <h2 class="h3 mb-1">Edit PG</h2>
              <div class="text-muted">Update property details, facilities, pricing, and image.</div>
            </div>
            <a href="owner/dashboard.php" class="btn btn-outline-secondary">Back to Dashboard</a>
          </div>

          <form method="POST" action="../actions/pg_action.php" enctype="multipart/form-data">
            <input type="hidden" name="update_pg" value="1">
            <input type="hidden" name="pg_id" value="<?php echo intval($pg['id']); ?>">

            <div class="section-box">
              <h5 class="mb-3">Basic Details</h5>
              <div class="form-grid">
                <div>
                  <label class="form-label">PG Name</label>
                  <input type="text" name="pg_name" class="form-control" value="<?php echo htmlspecialchars($pg['pg_name']); ?>" required>
                </div>
                <div>
                  <label class="form-label">Price</label>
                  <input type="number" name="price" min="0" step="0.01" class="form-control" value="<?php echo htmlspecialchars((string) floatval($pg['price'] ?: $pg['price_per_bed'] ?: $pg['rent'])); ?>" required>
                </div>
				<div>
            <label class="form-label">Deposit</label>
            <input type="number" step="0.01" min="0" name="deposit" class="form-control" value="<?php echo htmlspecialchars($pg['deposit'] ?? ''); ?>">
          </div>
                <div>
                  <label class="form-label">City</label>
                  <input type="text" name="city" class="form-control" value="<?php echo htmlspecialchars((string) ($pg['city'] ?? '')); ?>" required>
                </div>
                <div>
                  <label class="form-label">Area</label>
                  <input type="text" name="area" class="form-control" value="<?php echo htmlspecialchars((string) ($pg['area'] ?? '')); ?>" required>
                </div>
                <div>
                  <label class="form-label">Area Name</label>
                  <input type="text" name="area_name" class="form-control" value="<?php echo htmlspecialchars((string) ($pg['area_name'] ?? '')); ?>" placeholder="Area name like Hinjewadi Phase 1">
                </div>
                <div>
                  <label class="form-label">Google Map Location</label>
                  <input type="text" name="map_location" class="form-control" value="<?php echo htmlspecialchars((string) ($pg['map_location'] ?? '')); ?>" placeholder="Map pin, landmark, or share link text">
                </div>
                <div class="form-grid" style="grid-column:1/-1">
                  <div>
                    <label class="form-label">Address</label>
                    <input type="text" name="address" class="form-control" value="<?php echo htmlspecialchars((string) ($pg['address'] ?? '')); ?>" required>
                  </div>
                  <div>
                    <label class="form-label">Gender</label>
                    <?php $selectedGender = $pg['gender'] ?? ((strtolower((string) ($pg['gender_allowed'] ?? '')) === 'male') ? 'Male' : ((strtolower((string) ($pg['gender_allowed'] ?? '')) === 'female') ? 'Female' : 'Other')); ?>
                    <select name="gender" class="form-select">
                      <?php foreach (['Male', 'Female', 'Other'] as $gender): ?>
                        <option value="<?php echo $gender; ?>" <?php if ($selectedGender === $gender) echo 'selected'; ?>><?php echo $gender; ?></option>
                      <?php endforeach; ?>
                    </select>
                  </div>
                </div>
                <div>
                  <label class="form-label">Latitude</label>
                  <input type="text" name="latitude" class="form-control" value="<?php echo htmlspecialchars((string) ($pg['latitude'] ?? '')); ?>" placeholder="18.5913">
                </div>
                <div>
                  <label class="form-label">Longitude</label>
                  <input type="text" name="longitude" class="form-control" value="<?php echo htmlspecialchars((string) ($pg['longitude'] ?? '')); ?>" placeholder="73.7389">
                </div>
              </div>
            </div>

            <div class="section-box">
              <h5 class="mb-3">Facilities</h5>
              <div class="check-grid">
                <?php foreach (['wifi' => 'WiFi', 'ac' => 'AC', 'cctv' => 'CCTV', 'food' => 'Food', 'parking' => 'Parking', 'laundry' => 'Laundry'] as $value => $label): ?>
                  <?php
                  $checked = false;
                  foreach ($selectedFacilities as $existingFacility) {
                      if (strtolower($existingFacility) === strtolower($label) || strtolower($existingFacility) === strtolower($value)) {
                          $checked = true;
                          break;
                      }
                  }
                  ?>
                  <label class="form-check">
                    <input class="form-check-input" type="checkbox" name="facilities[]" value="<?php echo $value; ?>" <?php if ($checked) echo 'checked'; ?>>
                    <span class="form-check-label"><?php echo $label; ?></span>
                  </label>
                <?php endforeach; ?>
              </div>
            </div>

            <div class="section-box">
              <h5 class="mb-3">Image</h5>
              <?php if ($currentImage !== ''): ?>
                <div class="mb-3">
                  <img src="uploads/<?php echo htmlspecialchars($currentImage); ?>" alt="Current PG image" class="preview-img">
                </div>
              <?php endif; ?>
              <input type="file" name="pg_image" class="form-control" accept="image/*">
              <div class="form-text">Leave empty to keep the current image.</div>
            </div>

            <div class="d-flex gap-2">
              <button type="submit" class="btn btn-primary">Save Changes</button>
              <a href="owner/dashboard.php" class="btn btn-outline-secondary">Cancel</a>
            </div>
          </form>
        </div>
      </div>
    </main>
  </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
