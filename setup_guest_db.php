<?php
require "db.php";
require "owner_module_helpers.php";

error_reporting(E_ALL);
ini_set('display_errors', 1);
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

ownerEnsureOwnerModuleSchema($conn);

// Clear existing data
$conn->query("DELETE FROM bookings");
$conn->query("DELETE FROM guests");
$conn->query("DELETE FROM guest_login_logs");

// Insert sample guests
$guests = [
    ['Rajesh Kumar', '9876543210', '123 Park Street', 'rajesh@example.com', 'Pass1234'],
    ['Priya Sharma', '9123456789', '456 MG Road', 'priya@example.com', 'Pass1234'],
    ['Amit Patel', '9567890123', '789 Brigade Road', 'amit@example.com', 'Pass1234'],
];

foreach($guests as [$name, $phone, $address, $email, $password]) {
    $stmt = $conn->prepare("INSERT INTO guests (name, phone, address, email, password) VALUES (?, ?, ?, ?, ?)");
    $stmt->bind_param('sssss', $name, $phone, $address, $email, $password);
    if($stmt->execute()) {
        echo "✓ Guest added: $email<br>";
    }
}

// Insert sample bookings
$roomCount = 0;
$statuses = ['Pending', 'Confirmed', 'Pending'];

$rooms = $conn->query("SELECT id, room_name FROM rooms LIMIT 3");
while($room = $rooms->fetch_assoc()) {
    $guest = $conn->query("SELECT id, name FROM guests WHERE id=" . ($roomCount + 1))->fetch_assoc();
    if($guest && $roomCount < 3) {
        $phone = '98765' . str_pad($roomCount, 5, '0', STR_PAD_LEFT);
        $status = $statuses[$roomCount];
        $guestName = $guest['name'];

        $insertSql = "INSERT INTO bookings (room_id, user_id, guest_name, phone, status, `date`) VALUES (?, ?, ?, ?, ?, NOW())";
        $stmt = $conn->prepare($insertSql);
        if($stmt) {
            $stmt->bind_param('iisss', $room['id'], $guest['id'], $guestName, $phone, $status);
            if($stmt->execute()) {
                $bookingId = intval($conn->insert_id);
                echo "✓ Booking added for " . $guestName . "<br>";

                $ownerLookupStmt = $conn->prepare("
                    SELECT p.owner_id, p.id AS pg_id
                    FROM rooms r
                    JOIN pg_listings p ON r.pg_id = p.id
                    WHERE r.id = ?
                    LIMIT 1
                ");
                $ownerLookupStmt->bind_param('i', $room['id']);
                $ownerLookupStmt->execute();
                $ownerLookup = $ownerLookupStmt->get_result()->fetch_assoc();

                if ($ownerLookup && intval($ownerLookup['owner_id']) > 0 && $status === 'Pending') {
                    $message = "New booking request from " . $guestName;
                    $ownerId = intval($ownerLookup['owner_id']);
                    $notifyCheckStmt = $conn->prepare("SELECT id FROM notifications WHERE booking_id = ? LIMIT 1");
                    if ($notifyCheckStmt) {
                        $notifyCheckStmt->bind_param('i', $bookingId);
                        $notifyCheckStmt->execute();
                        if (!$notifyCheckStmt->get_result()->fetch_assoc()) {
                            $notifyStmt = $conn->prepare("INSERT INTO notifications (owner_id, message, booking_id, is_read, status) VALUES (?, ?, ?, 0, 'Unread')");
                            if ($notifyStmt) {
                                $notifyStmt->bind_param('isi', $ownerId, $message, $bookingId);
                                $notifyStmt->execute();
                            }
                        }
                    }
                }

                if (in_array($status, ['Accepted', 'Confirmed'], true)) {
                    ownerSyncRoomAvailability($conn, intval($room['id']));
                    if ($ownerLookup) {
                        ownerSyncPgInventory($conn, intval($ownerLookup['pg_id']));
                    }
                }
            }
        }
        $roomCount++;
    }
}

echo "<hr>";
echo "<h3>✓ Setup Complete!</h3>";
echo "<p><strong>Test Credentials:</strong></p>";
echo "<ul>";
echo "<li>Email: rajesh@example.com | Password: Pass1234</li>";
echo "<li>Email: priya@example.com | Password: Pass1234</li>";
echo "<li>Email: amit@example.com | Password: Pass1234</li>";
echo "</ul>";
echo "<p><a href='guest_login.php' class='btn btn-primary'>Go to Guest Login</a></p>";
?>
