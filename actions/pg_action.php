<?php
session_start();
require __DIR__ . '/../db.php';
require_once __DIR__ . '/../owner/owner_module_helpers.php';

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

$ownerId = intval($_SESSION['owner_id'] ?? 0);
if ($ownerId <= 0 || $ownerId !== intval($owner['id'])) {
    $ownerId = intval($owner['id']);
    $_SESSION['owner_id'] = $ownerId;
}

/* ---------------- HELPERS (UNCHANGED) ---------------- */

function ownerPgFacilitiesFromInput(array $input): string
{
    $facilityMap = [
        'wifi' => 'WiFi',
        'ac' => 'AC',
        'cctv' => 'CCTV',
        'food' => 'Food',
        'parking' => 'Parking',
        'laundry' => 'Laundry',
        'security' => 'Security',
        'lift' => 'Lift',
        'power_backup' => 'Power Backup'
    ];

    $facilities = [];
    foreach ($input as $facility) {
        $key = strtolower(trim((string) $facility));
        if (isset($facilityMap[$key])) {
            $facilities[] = $facilityMap[$key];
        }
    }

    return implode(',', array_values(array_unique($facilities)));
}

function ownerPgGenderMap(string $gender): array
{
    $gender = ucfirst(strtolower(trim($gender)));
    if ($gender === 'Male') return ['gender'=>'Male','gender_allowed'=>'Male','pg_type'=>'Male'];
    if ($gender === 'Female') return ['gender'=>'Female','gender_allowed'=>'Female','pg_type'=>'Female'];
    return ['gender'=>'Other','gender_allowed'=>'Both','pg_type'=>'Both'];
}

function ownerPgCoordinateValue(?string $value): ?string
{
    $value = trim((string) $value);
    return ($value === '' || !is_numeric($value)) ? null : number_format((float)$value, 8, '.', '');
}

function ownerPgTextOrNull(?string $value): ?string
{
    $value = trim((string) $value);
    return $value === '' ? null : $value;
}

function ownerPgLocationText(string $city, string $area, string $areaName, string $fallbackAddress = ''): string
{
    return trim($areaName . ', ' . $area . ', ' . $city, ', ');
}

/* =========================================================
   ADD PG
========================================================= */

if (isset($_POST['add_pg'])) {

    $pgName = trim($_POST['pg_name'] ?? '');
    $city = trim($_POST['city'] ?? '');
    $area = trim($_POST['area'] ?? '');
    $areaName = trim($_POST['area_name'] ?? '');
    $address = trim($_POST['address'] ?? '');
    $price = floatval($_POST['price'] ?? 0);

    $landmark = $_POST['landmark'] ?? null;
    $googleLocation = $_POST['google_location'] ?? '';
    $latitude = ownerPgCoordinateValue($_POST['latitude'] ?? null);
    $longitude = ownerPgCoordinateValue($_POST['longitude'] ?? null);
    $formattedAddress = ownerPgTextOrNull($_POST['formatted_address'] ?? null);
    
    $genderMap = ownerPgGenderMap($_POST['gender'] ?? 'Other');
    $facilitiesText = ownerPgFacilitiesFromInput((array)($_POST['facilities'] ?? []));

    /* 🔥 FIX: FOOD FIELDS (MAIN ERROR FIX) */
    $food_available = $_POST['food_available'] ?? 'No';
    $meal_type = $_POST['meal_type'] ?? '';
    $gate_time = $_POST['gate_time'] ?? '';
    $visitors_allowed = $_POST['visitors_allowed'] ?? 'No';

    $contact_number = trim($_POST['contact_number'] ?? '');

    $image = ownerUploadSingleImage($_FILES, 'pg_image');
    $pg_images = $image;

    if ($pgName === '' || $city === '' || $area === '' || $address === '' || $price <= 0) {
        ownerSetFlash('Please complete required fields', 'warning');
        header("Location: ../owner/dashboard.php");
        exit();
    }

    $stmt = $conn->prepare("
        INSERT INTO pg_listings (
            owner_id, pg_name, contact_number,
            city, area, landmark, google_location, address,
            map_location, latitude, longitude, formatted_address,
            price, deposit, gender,
            facilities, food_available, meal_type, gate_time, visitors_allowed,
            pg_image, pg_images
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");

    if (!$stmt) die($conn->error);

    $deposit = max(0, floatval($_POST['deposit'] ?? 0));
    $map_location = $address;

    $stmt->bind_param(
        "isssssssssddddssssssss",
        $ownerId,
        $pgName,
        $contact_number,
        $city,
        $area,
        $landmark,
        $googleLocation,
        $address,
        $map_location,
        $latitude,
        $longitude,
        $formattedAddress,
        $price,
        $deposit,
        $genderMap['gender'],
        $facilitiesText,
        $food_available,
        $meal_type,
        $gate_time,
        $visitors_allowed,
        $image,
        $pg_images
    );

    $stmt->execute();
    ownerSetFlash('PG added successfully.');
    header("Location: ../owner/dashboard.php");
    exit();
}

/* =========================================================
   UPDATE PG (unchanged logic but safe)
========================================================= */

if (isset($_POST['update_pg'])) {

    $pgId = intval($_POST['pg_id'] ?? 0);
    $pgName = trim($_POST['pg_name'] ?? '');
    $city = trim($_POST['city'] ?? '');
    $area = trim($_POST['area'] ?? '');
    $address = trim($_POST['address'] ?? '');
    $price = floatval($_POST['price'] ?? 0);

    $genderMap = ownerPgGenderMap($_POST['gender'] ?? 'Other');
    $facilitiesText = ownerPgFacilitiesFromInput((array)($_POST['facilities'] ?? []));

    $food_available = $_POST['food_available'] ?? 'No';
    $meal_type = $_POST['meal_type'] ?? '';
    $gate_time = $_POST['gate_time'] ?? '';
    $visitors_allowed = $_POST['visitors_allowed'] ?? 'No';
    //$deposit = max(0, floatval($_POST['deposit'] ?? 0));
    $newImage = ownerUploadSingleImage($_FILES, 'pg_image');
    $deposit = max(0, floatval($_POST['deposit'] ?? 0));

$stmt = $conn->prepare("
    UPDATE pg_listings
    SET 
        pg_name = ?,
        city = ?,
        area = ?,
        address = ?,
        price = ?,
        deposit = ?,
		gender = ?,
        food_available = ?,
        meal_type = ?,
        gate_time = ?,
        visitors_allowed = ?
    WHERE id = ? AND owner_id = ?
");

$stmt->bind_param(
   "ssssddsssssii",
    $pgName,
    $city,
    $area,
    $address,
    $price,
    $deposit,
	$genderMap['gender'],
    $food_available,
    $meal_type,
    $gate_time,
    $visitors_allowed,
    $pgId,
    $ownerId
);
   
    $stmt->execute();

    ownerSetFlash('PG updated successfully.');
    header("Location: ../owner/dashboard.php");
    exit();
}

header("Location: ../owner/dashboard.php");
exit();
?>