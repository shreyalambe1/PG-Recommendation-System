<?php
require "db.php";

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
                echo "✓ Booking added for " . $guestName . "<br>";

                $roomInfo = $conn->query("SELECT pg_id, available_beds FROM rooms WHERE id=" . intval($room['id']))->fetch_assoc();
                if($roomInfo){
                    $nextRoomStatus = intval($roomInfo['available_beds']) - 1 <= 0 ? 'Full' : 'Available';
                    $updateRoom = $conn->prepare("UPDATE rooms SET available_beds = GREATEST(available_beds - 1, 0), status = ? WHERE id = ?");
                    $updateRoom->bind_param('si', $nextRoomStatus, $room['id']);
                    $updateRoom->execute();

                    $updatePg = $conn->prepare("UPDATE pg_listings SET available_beds = GREATEST(available_beds - 1, 0) WHERE id = ?");
                    $updatePg->bind_param('i', $roomInfo['pg_id']);
                    $updatePg->execute();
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
