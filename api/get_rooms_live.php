<?php
session_start();
require __DIR__ . '/../db.php';
require __DIR__ . '/../owner_module_helpers.php';
require __DIR__ . '/../guest_module_helpers.php';

header('Content-Type: application/json');

$isOwner = isset($_SESSION['owner']);
$isGuest = isset($_SESSION['guest']);
$pgId = intval($_GET['pg_id'] ?? 0);

if ($isOwner) {
    ownerEnsureOwnerModuleSchema($conn);
    $owner = ownerGetLoggedInOwner($conn, $_SESSION['owner']);
    if (!$owner) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
        exit();
    }
    $ownerId = intval($owner['id']);
} else {
    guestEnsureBookingSchema($conn);
    guestSyncInventory($conn);
}

$isPublicRequest = !$isOwner && !$isGuest;
$statusColumnExists = guestColumnExists($conn, 'pg_listings', 'status');
$whereSql = [];
$params = [];
$types = '';

if ($isOwner) {
    $whereSql[] = 'p.owner_id = ?';
    $params[] = $ownerId;
    $types .= 'i';
}

if ($pgId > 0) {
    $whereSql[] = 'r.pg_id = ?';
    $params[] = $pgId;
    $types .= 'i';
} elseif (!$isOwner) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'message' => 'pg_id is required']);
    exit();
}

if ($isPublicRequest && $statusColumnExists) {
    $whereSql[] = "COALESCE(NULLIF(p.status, ''), 'Active') = 'Active'";
}

$sql = "
    SELECT
        r.id,
        r.pg_id,
        COALESCE(NULLIF(r.room_number, ''), NULLIF(r.room_no, ''), NULLIF(r.room_name, ''), CONCAT('Room ', r.id)) AS room_no,
        COALESCE(r.total_beds, r.beds, 0) AS total_beds,
        GREATEST(COALESCE(r.available_beds, 0), 0) AS available_beds,
        GREATEST(COALESCE(r.total_beds, r.beds, 0) - GREATEST(COALESCE(r.available_beds, 0), 0), 0) AS occupied_beds,
        COALESCE(r.price, 0) AS price,
        CASE
            WHEN GREATEST(COALESCE(r.available_beds, 0), 0) > 0 THEN 'Available'
            ELSE 'Full'
        END AS status
    FROM rooms r
    JOIN pg_listings p ON p.id = r.pg_id
";

if ($whereSql) {
    $sql .= ' WHERE ' . implode(' AND ', $whereSql);
}

$sql .= ' GROUP BY r.id ORDER BY r.id DESC';
$stmt = $conn->prepare($sql);
if (!$stmt) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'message' => 'Unable to load live room data']);
    exit();
}

if ($params) {
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();
$result = $stmt->get_result();
$rooms = [];
while ($row = $result->fetch_assoc()) {
    $rooms[] = [
        'id' => intval($row['id']),
        'pg_id' => intval($row['pg_id']),
        'room_no' => (string) $row['room_no'],
        'total_beds' => intval($row['total_beds']),
        'available_beds' => intval($row['available_beds']),
        'occupied_beds' => intval($row['occupied_beds']),
        'price' => floatval($row['price']),
        'status' => (string) $row['status'],
    ];
}

echo json_encode([
    'ok' => true,
    'rooms' => $rooms,
]);
