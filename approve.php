<?php
session_start();
require __DIR__ . '/db.php';
require __DIR__ . '/owner_module_helpers.php';

ownerEnsureOwnerModuleSchema($conn);

$bookingId = intval($_GET['id'] ?? 0);
$ownerId = null;

if (isset($_SESSION['owner'])) {
    $owner = ownerGetLoggedInOwner($conn, $_SESSION['owner']);
    if ($owner) {
        $ownerId = intval($owner['id']);
    }
}

if ($bookingId <= 0) {
    die("Invalid booking ID");
}

$result = ownerTransitionBookingStatus($conn, $bookingId, $ownerId, 'agreement_pending');
if (isset($_SESSION['owner'])) {
    ownerSetFlash($result['message'], $result['type']);
    header("Location: owner_agreement.php?booking_id=" . $bookingId);
    exit();
}

echo htmlspecialchars($result['message']);
