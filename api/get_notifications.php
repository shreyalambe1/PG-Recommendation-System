<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

session_start();
require __DIR__ . '/../db.php';
require __DIR__ . '/../owner_module_helpers.php';

header('Content-Type: application/json');
header("Cache-Control: no-cache, no-store, must-revalidate");
header("Pragma: no-cache");
header("Expires: 0");

if (!isset($_SESSION['owner'])) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit();
}

ownerEnsureOwnerModuleSchema($conn);
$owner = ownerGetLoggedInOwner($conn, $_SESSION['owner']);
if (!$owner) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit();
}

$ownerId = intval($_SESSION['owner_id'] ?? 0);
if ($ownerId <= 0 || $ownerId !== intval($owner['id'])) {
    $ownerId = intval($owner['id']);
    $_SESSION['owner_id'] = $ownerId;
}

$countStmt = $conn->prepare("SELECT COUNT(*) AS total FROM notifications WHERE owner_id = ? AND is_read = 0");
$countStmt->bind_param("i", $ownerId);
$countStmt->execute();
$unreadCount = intval($countStmt->get_result()->fetch_assoc()['total'] ?? 0);

$listStmt = $conn->prepare("
    SELECT id, message, booking_id, is_read, status, created_at
    FROM notifications
    WHERE owner_id = ?
    ORDER BY created_at DESC, id DESC
    LIMIT 5
");
$listStmt->bind_param("i", $ownerId);
$listStmt->execute();
$rows = $listStmt->get_result()->fetch_all(MYSQLI_ASSOC);

$notifications = array_map(static function (array $row): array {
    return [
        'id' => intval($row['id']),
        'message' => (string) $row['message'],
        'booking_id' => intval($row['booking_id'] ?? 0),
        'status' => intval($row['is_read'] ?? 0) === 0 ? 'Unread' : 'Read',
        'is_new' => intval($row['is_read'] ?? 0) === 0,
        'created_at' => (string) $row['created_at'],
        'created_label' => !empty($row['created_at']) ? date('d M Y, h:i A', strtotime((string) $row['created_at'])) : '',
    ];
}, $rows);

echo json_encode([
    'ok' => true,
    'unread_count' => $unreadCount,
    'notifications' => $notifications,
]);
