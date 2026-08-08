<?php
session_start();
require_once __DIR__ . '/../db.php';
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

$roomId = intval($_GET['id'] ?? 0);

if ($roomId > 0) {
    $stmt = $conn->prepare("
        SELECT r.pg_id
        FROM rooms r
        JOIN pg_listings p ON p.id = r.pg_id
        WHERE r.id = ? AND p.owner_id = ?
        LIMIT 1
    ");
    $ownerId = intval($owner['id']);
    $stmt->bind_param("ii", $roomId, $ownerId);
    $stmt->execute();
    $room = $stmt->get_result()->fetch_assoc();

    if ($room) {
        $conn->begin_transaction();
        try {
            $deleteBookingsStmt = $conn->prepare("DELETE FROM bookings WHERE room_id = ?");
            $deleteBookingsStmt->bind_param("i", $roomId);
            $deleteBookingsStmt->execute();

            $deleteStmt = $conn->prepare("DELETE FROM rooms WHERE id = ?");
            $deleteStmt->bind_param("i", $roomId);
            $deleteStmt->execute();

            ownerSyncPgInventory($conn, intval($room['pg_id']));
            $conn->commit();
            ownerSetFlash('Room deleted successfully.', 'warning');
        } catch (Throwable $e) {
            $conn->rollback();
            ownerSetFlash('Unable to delete the room right now.', 'warning');
        }
    }
}

header("Location: owner_rooms.php");
exit();
