<?php
session_start();
require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/owner_module_helpers.php";

ownerEnsureOwnerModuleSchema($conn);

$ownerId = intval($_SESSION['owner_id'] ?? 0);
if ($ownerId <= 0 && isset($_SESSION['owner'])) {
    $owner = ownerGetLoggedInOwner($conn, (string) $_SESSION['owner']);
    if ($owner) {
        $ownerId = intval($owner['id'] ?? 0);
        if ($ownerId > 0) {
            $_SESSION['owner_id'] = $ownerId;
        }
    }
}

if ($ownerId <= 0) {
    ownerSetFlash('Login first.', 'warning');
    header("Location: owner_login.php");
    exit();
}

$id = intval($_POST['id'] ?? $_GET['id'] ?? 0);
if ($id <= 0) {
    ownerSetFlash('Invalid PG request.', 'warning');
    header("Location: owner_pgs.php#pgs");
    exit();
}

$stmt = $conn->prepare("DELETE FROM pg_listings WHERE id = ? AND owner_id = ?");
if (!$stmt) {
    ownerSetFlash('Unable to delete PG right now.', 'warning');
    header("Location: owner_pgs.php#pgs");
    exit();
}

$stmt->bind_param("ii", $id, $ownerId);

if ($stmt->execute()) {
    if ($stmt->affected_rows > 0) {
        ownerSetFlash('PG deleted successfully.');
    } else {
        ownerSetFlash('PG not found for this owner.', 'warning');
    }
} else {
    ownerSetFlash('Unable to delete PG right now.', 'warning');
}

header("Location: owner_pgs.php#pgs");
exit();
?>
