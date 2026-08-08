<?php
session_start();
require "db.php";
require "owner_module_helpers.php";

if (!isset($_SESSION['owner'])) {
    echo "<script>alert('Please login first'); window.location='owner_login.php';</script>";
    exit();
}

ownerEnsureOwnerModuleSchema($conn);

$owner = ownerGetLoggedInOwner($conn, $_SESSION['owner']);
if (!$owner) {
    echo "<script>alert('Please login first'); window.location='owner_login.php';</script>";
    exit();
}

$ownerId = intval($owner['id']);
$errors = [];

if (isset($_POST['add_pg'])) {
    $pgName = trim($_POST['pg_name'] ?? '');
    $contactNumber = trim($_POST['contact_number'] ?? '');
    $city = trim($_POST['city'] ?? '');
    $area = trim($_POST['area'] ?? '');
    $areaName = trim($_POST['area_name'] ?? '');
    $mapLocation = trim($_POST['map_location'] ?? '');
    $googleLocation = trim($_POST['google_location'] ?? '');
    $latitude = trim((string) ($_POST['latitude'] ?? ''));
    $longitude = trim((string) ($_POST['longitude'] ?? ''));
    $formattedAddress = trim((string) ($_POST['formatted_address'] ?? ''));
    $address = trim($_POST['address'] ?? '');
    $landmark = trim($_POST['landmark'] ?? '');
    $price = max(0, floatval($_POST['price'] ?? 0));
    $deposit = max(0, floatval($_POST['deposit'] ?? 0));
    $pgType = trim($_POST['pg_type'] ?? 'Both');
    $foodAvailable = trim($_POST['food_available'] ?? 'No');
    $mealType = trim($_POST['meal_type'] ?? '');
    $gateTime = trim($_POST['gate_time'] ?? '');
    $visitorsAllowed = trim($_POST['visitors_allowed'] ?? 'No');
    $description = trim($_POST['description'] ?? '');

    $allowedPgTypes = ['Male', 'Female', 'Both'];
    if (!in_array($pgType, $allowedPgTypes, true)) {
        $pgType = 'Both';
    }

    $foodAvailable = $foodAvailable === 'Yes' ? 'Yes' : 'No';
    $visitorsAllowed = $visitorsAllowed === 'Yes' ? 'Yes' : 'No';

    $allowedMealTypes = ['Veg', 'Non-Veg'];
    if ($foodAvailable === 'No') {
        $mealType = '';
    } elseif (!in_array($mealType, $allowedMealTypes, true)) {
        $mealType = 'Veg';
    }

    $facilityLabelMap = [
        'wifi' => 'WiFi',
        'ac' => 'AC',
        'laundry' => 'Laundry',
        'parking' => 'Parking',
        'cctv' => 'CCTV',
        'security' => 'Security',
        'lift' => 'Lift',
        'power_backup' => 'Power Backup'
    ];

    $selectedFacilities = $_POST['facilities'] ?? [];
    $facilities = [];
    foreach ($selectedFacilities as $facilityKey) {
        if (isset($facilityLabelMap[$facilityKey])) {
            $facilities[] = $facilityLabelMap[$facilityKey];
        }
    }
    $facilities = array_values(array_unique($facilities));
    $facilitiesText = implode(', ', $facilities);

    if ($areaName === '') {
        $areaName = $area;
    }

    if ($latitude !== '' && !is_numeric($latitude)) {
        $errors[] = 'Latitude must be numeric.';
    }
    if ($longitude !== '' && !is_numeric($longitude)) {
        $errors[] = 'Longitude must be numeric.';
    }

    $latitude = $latitude !== '' && is_numeric($latitude) ? number_format((float) $latitude, 8, '.', '') : null;
    $longitude = $longitude !== '' && is_numeric($longitude) ? number_format((float) $longitude, 8, '.', '') : null;
    $formattedAddress = $formattedAddress !== '' ? $formattedAddress : ($googleLocation !== '' ? $googleLocation : null);
    if ($mapLocation === '') {
        $mapLocation = $formattedAddress ?? ($landmark !== '' ? $landmark : $address);
    }
    if ($address === '' && $formattedAddress !== null) {
        $address = $formattedAddress;
    }

    $location = trim(implode(', ', array_unique(array_filter([$areaName, $area, $city]))));
    if ($location === '') {
        $location = $address;
    }

    $pgImages = ownerUploadImages($_FILES, 'pg_images');
    $pgImagesText = implode(',', $pgImages);

    if ($pgName === '') {
        $errors[] = 'PG name is required.';
    }
    if ($contactNumber === '') {
        $errors[] = 'Contact number is required.';
    }
    if ($city === '') {
        $errors[] = 'City is required.';
    }
    if ($area === '') {
        $errors[] = 'Area is required.';
    }
    if ($address === '') {
        $errors[] = 'Address is required.';
    }
    if ($price <= 0) {
        $errors[] = 'Price must be greater than zero.';
    }

    if (!$errors) {
        $rent = $price;
        $pricePerBed = $price;
        $genderAllowed = $pgType;
        $electricity = 'Included';
        $totalRooms = 0;
        $totalBeds = 0;
        $availableBeds = 0;

        $stmt = $conn->prepare("
            INSERT INTO pg_listings (
                owner_id, pg_name, location, address, gender_allowed, description,
                rent, price_per_bed, deposit, electricity, total_rooms, total_beds,
                available_beds, facilities, pg_images, contact_number, city, area,
                area_name, map_location, latitude, longitude, formatted_address,
                landmark, price, pg_type, food_available, meal_type, gate_time, visitors_allowed
            ) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)
        ");

        if ($stmt) {
            $stmt->bind_param(
                "isssssdddsiiisssssssssssdsssss",
                $ownerId,
                $pgName,
                $location,
                $address,
                $genderAllowed,
                $description,
                $rent,
                $pricePerBed,
                $deposit,
                $electricity,
                $totalRooms,
                $totalBeds,
                $availableBeds,
                $facilitiesText,
                $pgImagesText,
                $contactNumber,
                $city,
                $area,
                $areaName,
                $mapLocation,
                $latitude,
                $longitude,
                $formattedAddress,
                $landmark,
                $price,
                $pgType,
                $foodAvailable,
                $mealType,
                $gateTime,
                $visitorsAllowed
            );

            if ($stmt->execute()) {
                echo "<script>alert('PG Added Successfully'); window.location='owner_dashboard.php#pgs';</script>";
                exit();
            }

            $errors[] = "Error: " . $conn->error;
        } else {
            $errors[] = "Unable to prepare PG insert query.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Add PG</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<style>
body{background:#eef2f7;font-family:'Segoe UI',sans-serif;padding:20px;}
.add-pg-card{max-width:1080px;margin:0 auto;background:#fff;border-radius:16px;box-shadow:0 12px 30px rgba(0,0,0,.08);overflow:hidden;}
.add-pg-header{background:linear-gradient(90deg,#2f80ed,#56ccf2);color:#fff;padding:28px;text-align:center;}
.add-pg-header h1{margin:0;font-size:1.9rem;letter-spacing:.4px;}
.add-pg-body{padding:30px;}
.form-section{border:1px solid #e9ecef;border-radius:14px;padding:22px;margin-bottom:22px;background:#fff;}
.section-title{font-weight:700;margin-bottom:18px;color:#1f2937;}
.form-grid{display:grid;gap:16px;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));}
.check-grid{display:grid;gap:12px;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));}
.btn-group-actions{display:flex;gap:12px;flex-wrap:wrap;}
.btn-cancel{border:1px solid #ced4da;background:#fff;color:#333;}
textarea.form-control{min-height:120px;}
</style>
</head>
<body>
<div class="add-pg-card">
  <div class="add-pg-header">
    <h1>Add PG</h1>
  </div>
  <div class="add-pg-body">
    <?php if ($errors): ?>
      <div class="alert alert-danger">
        <?php foreach ($errors as $error): ?>
          <div><?php echo htmlspecialchars($error); ?></div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <form method="post" enctype="multipart/form-data">
      <div class="form-section">
        <div class="section-title">Basic Details</div>
        <div class="form-grid">
          <div>
            <label class="form-label">PG Name</label>
            <input type="text" name="pg_name" class="form-control" value="<?php echo htmlspecialchars($_POST['pg_name'] ?? ''); ?>" required>
          </div>
          <div>
            <label class="form-label">Contact Number</label>
            <input type="tel" name="contact_number" class="form-control" value="<?php echo htmlspecialchars($_POST['contact_number'] ?? ''); ?>" required>
          </div>
          <div>
            <label class="form-label">PG Type</label>
            <select name="pg_type" class="form-select" required>
              <?php foreach (['Male', 'Female', 'Both'] as $type): ?>
                <option value="<?php echo $type; ?>" <?php if (($_POST['pg_type'] ?? 'Both') === $type) echo 'selected'; ?>><?php echo $type; ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div>
            <label class="form-label">Price</label>
            <input type="number" step="0.01" min="0" name="price" class="form-control" value="<?php echo htmlspecialchars($_POST['price'] ?? ''); ?>" required>
          </div>
          <div>
            <label class="form-label">Deposit</label>
            <input type="number" step="0.01" min="0" name="deposit" class="form-control" value="<?php echo htmlspecialchars($_POST['deposit'] ?? ''); ?>">
          </div>
        </div>
      </div>

      <div class="form-section">
        <div class="section-title">Location</div>
        <div class="form-grid">
          <div class="location-card" style="grid-column:1/-1">
            <div class="section-title" style="margin-bottom:8px;">PG Location</div>
            <div class="text-muted" style="margin-bottom:16px;">Search a real place and let the system capture city, area, landmark, address, and live coordinates.</div>
            <div class="form-grid">
              <div>
                <label class="form-label">City</label>
                <input type="text" id="pg_city" name="city" class="form-control" value="<?php echo htmlspecialchars($_POST['city'] ?? ''); ?>" required>
              </div>
              <div>
                <label class="form-label">Area</label>
                <input type="text" id="pg_area" name="area" class="form-control" value="<?php echo htmlspecialchars($_POST['area'] ?? ''); ?>" required>
              </div>
              <div>
                <label class="form-label">Area Name</label>
                <input type="text" id="pg_area_name" name="area_name" class="form-control" value="<?php echo htmlspecialchars($_POST['area_name'] ?? ''); ?>" placeholder="Area name like Hinjewadi Phase 1">
              </div>
              <div>
                <label class="form-label">Landmark</label>
                <input type="text" id="pg_landmark" name="landmark" class="form-control" value="<?php echo htmlspecialchars($_POST['landmark'] ?? ''); ?>" placeholder="Nearby landmark">
              </div>
              <div>
                <label class="form-label">Search Location</label>
                <input type="text" id="autocomplete_location" name="google_location" class="form-control" value="<?php echo htmlspecialchars((string) (($_POST['formatted_address'] ?? '') ?: ($_POST['map_location'] ?? ''))); ?>" placeholder="Search PG location" autocomplete="off" required>
                <div id="autocomplete_location_status" class="google-location-status d-none" role="status" aria-live="polite"></div>
              </div>
            </div>
            <div class="mt-3">
              <label class="form-label">Full Address</label>
              <textarea name="address" class="form-control" required><?php echo htmlspecialchars($_POST['address'] ?? ''); ?></textarea>
            </div>
          </div>
        </div>
        <div class="form-grid mt-3">
          <input type="hidden" name="map_location" id="map_location" value="<?php echo htmlspecialchars((string) (($_POST['map_location'] ?? '') ?: ($_POST['formatted_address'] ?? ''))); ?>">
          <input type="hidden" name="latitude" id="latitude" value="<?php echo htmlspecialchars($_POST['latitude'] ?? ''); ?>">
          <input type="hidden" name="longitude" id="longitude" value="<?php echo htmlspecialchars($_POST['longitude'] ?? ''); ?>">
          <input type="hidden" name="formatted_address" id="formatted_address" value="<?php echo htmlspecialchars($_POST['formatted_address'] ?? ''); ?>">
        </div>
      </div>

      <div class="form-section">
        <div class="section-title">Facilities</div>
        <div class="check-grid">
          <?php
          $facilityOptions = [
              'wifi' => 'WiFi',
              'ac' => 'AC',
              'laundry' => 'Laundry',
              'parking' => 'Parking',
              'cctv' => 'CCTV',
              'security' => 'Security',
              'lift' => 'Lift',
              'power_backup' => 'Power Backup'
          ];
          $postedFacilities = $_POST['facilities'] ?? [];
          foreach ($facilityOptions as $key => $label):
          ?>
            <div class="form-check">
              <input class="form-check-input" type="checkbox" name="facilities[]" value="<?php echo $key; ?>" id="facility_<?php echo $key; ?>" <?php if (in_array($key, $postedFacilities, true)) echo 'checked'; ?>>
              <label class="form-check-label" for="facility_<?php echo $key; ?>"><?php echo $label; ?></label>
            </div>
          <?php endforeach; ?>
        </div>
      </div>

      <div class="form-section">
        <div class="section-title">Food & Rules</div>
        <div class="form-grid">
          <div>
            <label class="form-label">Food Available</label>
            <select name="food_available" class="form-select">
              <option value="Yes" <?php if (($_POST['food_available'] ?? '') === 'Yes') echo 'selected'; ?>>Yes</option>
              <option value="No" <?php if (($_POST['food_available'] ?? 'No') === 'No') echo 'selected'; ?>>No</option>
            </select>
          </div>
          <div>
            <label class="form-label">Meal Type</label>
            <select name="meal_type" class="form-select">
              <option value="">Select meal type</option>
              <option value="Veg" <?php if (($_POST['meal_type'] ?? '') === 'Veg') echo 'selected'; ?>>Veg</option>
              <option value="Non-Veg" <?php if (($_POST['meal_type'] ?? '') === 'Non-Veg') echo 'selected'; ?>>Non-Veg</option>
            </select>
          </div>
          <div>
            <label class="form-label">Gate Time</label>
            <input type="time" name="gate_time" class="form-control" value="<?php echo htmlspecialchars($_POST['gate_time'] ?? ''); ?>">
          </div>
          <div>
            <label class="form-label">Visitors Allowed</label>
            <select name="visitors_allowed" class="form-select">
              <option value="Yes" <?php if (($_POST['visitors_allowed'] ?? '') === 'Yes') echo 'selected'; ?>>Yes</option>
              <option value="No" <?php if (($_POST['visitors_allowed'] ?? 'No') === 'No') echo 'selected'; ?>>No</option>
            </select>
          </div>
        </div>
      </div>

      <div class="form-section">
        <div class="section-title">Description & Images</div>
        <div class="mb-3">
          <label class="form-label">Description</label>
          <textarea name="description" class="form-control" placeholder="Write property details, nearby access, room vibe, food schedule, house rules..."><?php echo htmlspecialchars($_POST['description'] ?? ''); ?></textarea>
        </div>
        <div>
          <label class="form-label">Upload Images</label>
          <input type="file" name="pg_images[]" class="form-control" accept="image/*" multiple>
        </div>
      </div>

      <div class="btn-group-actions">
        <button type="submit" name="add_pg" class="btn btn-primary">Save PG</button>
        <a href="owner_dashboard.php#pgs" class="btn btn-cancel">Cancel</a>
      </div>
    </form>
  </div>
</div>
<?php
$googlePlacesMode = 'owner';
$googlePlacesCityId = 'pg_city';
$googlePlacesAreaFieldId = 'pg_area';
$googlePlacesAreaId = 'pg_area_name';
$googlePlacesLandmarkId = 'pg_landmark';
$googlePlacesUnavailableMessage = 'Location suggestions unavailable';
include __DIR__ . '/includes/google_places_autocomplete.php';
?>
</body>
</html>
