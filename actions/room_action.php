<?php
session_start();
require __DIR__ . '/../db.php';
require_once __DIR__ . "/../owner/owner_module_helpers.php";

if (!isset($_SESSION['owner'])) {
    header("Location: ../owner/owner_login.php");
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

function ownerRoomListUrl(int $pgId = 0, bool $showAdd = false): string
{
    $params = [];
    if ($pgId > 0) {
        $params['pg_id'] = $pgId;
    }
    if ($showAdd) {
        $params['show_add'] = 1;
    }

    return '../owner/owner_rooms.php' . ($params ? '?' . http_build_query($params) : '');
}

function ownerRoomFacilitiesFromInput(array $input): string
{
    $allowedFacilities = [
        'WiFi',
        'AC',
        'Non-AC',
        'Attached Bathroom',
        'Laundry',
        'Food Included',
        'Parking',
        'Study Table',
        'Cupboard',
        'Balcony',
        'Geyser',
        'CCTV',
        'Water',
        'Electricity',
        'Floor',
        'Bed',
        'Mattresses',
        'Hot Water',
        'Drinking Water'
    ];
    $facilities = [];
    foreach ($input as $facility) {
        $value = trim((string) $facility);
        if (in_array($value, $allowedFacilities, true)) {
            $facilities[] = $value;
        }
    }
    return implode(",", array_values(array_unique($facilities)));
}

function ownerRoomImagesPayload(array $files, array $existingImages = []): array
{
    $uploadedImages = ownerUploadImages($files, 'room_images');
    if (!$uploadedImages) {
        $singleImage = ownerUploadSingleImage($files, 'room_image');
        if ($singleImage !== '') {
            $uploadedImages[] = $singleImage;
        }
    }

    $mergedImages = array_values(array_unique(array_filter(array_merge($uploadedImages, $existingImages), static function ($value) {
        return trim((string) $value) !== '';
    })));

    return [
        'primary' => $mergedImages[0] ?? '',
        'all' => $mergedImages,
        'json' => json_encode($mergedImages, JSON_UNESCAPED_SLASHES),
    ];
}

function ownerRoomPersist(mysqli $conn, array $data, ?int $roomId = null): bool
{
    $columns = [];
    $types = '';
    $values = [];

    foreach ($data as $column => $value) {
        if (!ownerColumnExists($conn, 'rooms', $column)) {
            continue;
        }

        $columns[] = $column;
        if (is_int($value)) {
            $types .= 'i';
        } elseif (is_float($value)) {
            $types .= 'd';
        } else {
            $types .= 's';
        }
        $values[] = $value;
    }

    if (!$columns) {
        return false;
    }

    if ($roomId === null) {
        $placeholders = implode(', ', array_fill(0, count($columns), '?'));
        $sql = "INSERT INTO rooms (" . implode(', ', $columns) . ") VALUES ($placeholders)";
    } else {
        $assignments = implode(', ', array_map(static function ($column) {
            return $column . ' = ?';
        }, $columns));
        $sql = "UPDATE rooms SET $assignments WHERE id = ?";
        $types .= 'i';
        $values[] = $roomId;
    }

    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return false;
    }

    $stmt->bind_param($types, ...$values);
    return $stmt->execute();
}

if (isset($_POST['add_room'])) {
    $pgId = intval($_POST['pg_id'] ?? 0);
    $roomNumber = trim($_POST['room_number'] ?? ($_POST['room_no'] ?? ''));
	$floor = intval($_POST['floor'] ?? 0);
    $totalBeds = max(1, intval($_POST['total_beds'] ?? 1));
    $roomType = ownerNormalizeRoomType($_POST['room_type'] ?? '', $totalBeds);
    $availableBeds = $totalBeds;
    $pricePerRoom = max(0, floatval($_POST['price_per_room'] ?? ($_POST['price'] ?? 0)));
    $pricePerBed = $totalBeds > 0 ? round($pricePerRoom / $totalBeds, 2) : 0;
    $gender = ucfirst(strtolower(trim((string) ($_POST['gender'] ?? 'Other'))));
    if (!in_array($gender, ['Male', 'Female', 'Other'], true)) {
        $gender = 'Other';
    }
    $facilitiesText = ownerRoomFacilitiesFromInput((array) ($_POST['facilities'] ?? $_POST['room_facilities'] ?? []));
    $imagePayload = ownerRoomImagesPayload($_FILES);

    if ($pgId <= 0 || $roomNumber === '' || $pricePerRoom <= 0) {
        ownerSetFlash('Please complete all required room fields.', 'warning');
        header("Location: " . ownerRoomListUrl($pgId, true));
        exit();
    }
    $status = ownerRoomStatusFromAvailableBeds($availableBeds);

    $ownershipStmt = $conn->prepare("SELECT id FROM pg_listings WHERE id = ? AND owner_id = ? LIMIT 1");
    $ownershipStmt->bind_param("ii", $pgId, $ownerId);
    $ownershipStmt->execute();
    $ownedPg = $ownershipStmt->get_result()->fetch_assoc();

    if (!$ownedPg) {
        ownerSetFlash('PG not found for this owner.', 'warning');
        header("Location: " . ownerRoomListUrl($pgId, true));
        exit();
    }

    $roomData = [
        'pg_id' => $pgId,
        'room_number' => $roomNumber,
        'room_no' => $roomNumber,
		'floor' => $floor,
        'room_name' => $roomNumber,
        'room_type' => $roomType,
        'type' => $roomType,
        'beds' => $totalBeds,
        'total_beds' => $totalBeds,
        'available_beds' => $availableBeds,
        'price_per_room' => $pricePerRoom,
        'price_per_bed' => $pricePerBed,
        'price' => $pricePerRoom,
        'gender' => $gender,
        'facilities' => $facilitiesText,
        'room_facilities' => $facilitiesText,
        'image' => $imagePayload['primary'],
        'room_images' => $imagePayload['json'],
        'status' => $status,
        'bathroom_type' => 'Attached',
    ];

    if (ownerRoomPersist($conn, $roomData)) {
        ownerSyncPgInventory($conn, $pgId);
        ownerSetFlash('Room added successfully.');
    } else {
        ownerSetFlash('Unable to add room right now.', 'warning');
    }

    header("Location: " . ownerRoomListUrl($pgId));
    exit();
}

if (isset($_POST['update_room'])) {
    $roomId = intval($_POST['room_id'] ?? 0);
    $pgId = intval($_POST['pg_id'] ?? 0);
    $roomNumber = trim($_POST['room_number'] ?? ($_POST['room_no'] ?? ''));
	$floor = intval($_POST['floor'] ?? 0);
    $totalBeds = max(1, intval($_POST['total_beds'] ?? 1));
    $roomType = ownerNormalizeRoomType($_POST['room_type'] ?? '', $totalBeds);
    $pricePerRoom = max(0, floatval($_POST['price_per_room'] ?? ($_POST['price'] ?? 0)));
    $pricePerBed = $totalBeds > 0 ? round($pricePerRoom / $totalBeds, 2) : 0;
    $gender = ucfirst(strtolower(trim((string) ($_POST['gender'] ?? 'Other'))));
    if (!in_array($gender, ['Male', 'Female', 'Other'], true)) {
        $gender = 'Other';
    }
    $facilitiesText = ownerRoomFacilitiesFromInput((array) ($_POST['facilities'] ?? $_POST['room_facilities'] ?? []));

    if ($roomId <= 0 || $roomNumber === '' || $pricePerRoom <= 0) {
        ownerSetFlash('Please complete all required room fields.', 'warning');
        header("Location: ../owner/edit_room.php?id=" . max($roomId, 0));
        exit();
    }

    $roomOwnerStmt = $conn->prepare("
        SELECT r.id, r.pg_id, r.room_images
        FROM rooms r
        JOIN pg_listings p ON p.id = r.pg_id
        WHERE r.id = ? AND p.owner_id = ?
        LIMIT 1
    ");
    $roomOwnerStmt->bind_param("ii", $roomId, $ownerId);
    $roomOwnerStmt->execute();
    $ownedRoom = $roomOwnerStmt->get_result()->fetch_assoc();

    if (!$ownedRoom) {
        ownerSetFlash('Room not found.', 'warning');
        header("Location: " . ownerRoomListUrl($pgId));
        exit();
    }

    $acceptedBookings = ownerCountAcceptedBookings($conn, $roomId);
    $availableBeds = max($totalBeds - $acceptedBookings, 0);
    $status = ownerRoomStatusFromAvailableBeds($availableBeds);

    $existingImages = ownerDecodeStoredList((string) ($ownedRoom['room_images'] ?? ''));
    if (!$existingImages && trim((string) ($ownedRoom['image'] ?? '')) !== '') {
        $existingImages[] = trim((string) ($ownedRoom['image'] ?? ''));
    }
    $imagePayload = ownerRoomImagesPayload($_FILES, $existingImages);

    $roomData = [
        'room_number' => $roomNumber,
        'room_no' => $roomNumber,
		'floor' => $floor,
        'room_name' => $roomNumber,
        'room_type' => $roomType,
        'type' => $roomType,
        'beds' => $totalBeds,
        'total_beds' => $totalBeds,
        'available_beds' => $availableBeds,
        'price_per_room' => $pricePerRoom,
        'price_per_bed' => $pricePerBed,
        'price' => $pricePerRoom,
        'gender' => $gender,
        'facilities' => $facilitiesText,
        'room_facilities' => $facilitiesText,
        'image' => $imagePayload['primary'],
        'room_images' => $imagePayload['json'],
        'status' => $status,
        'bathroom_type' => 'Attached',
    ];

    if (ownerRoomPersist($conn, $roomData, $roomId)) {
        ownerSyncPgInventory($conn, intval($ownedRoom['pg_id']));
        ownerSetFlash('Room updated successfully.');
    } else {
        ownerSetFlash('Unable to update room right now.', 'warning');
    }

    header("Location: " . ownerRoomListUrl(intval($ownedRoom['pg_id'] ?? $pgId)));
    exit();
}

header("Location: " . ownerRoomListUrl());
exit();
?>
