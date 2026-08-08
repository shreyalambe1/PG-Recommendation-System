<?php
require "db.php";

$result = $conn->query("DESCRIBE bookings");
echo "Bookings table structure:\n";
while($row = $result->fetch_assoc()) {
    echo $row['Field'] . " - " . $row['Type'] . "\n";
}

$result = $conn->query("SELECT * FROM bookings LIMIT 5");
echo "\nSample bookings data:\n";
while($row = $result->fetch_assoc()) {
    print_r($row);
    echo "\n";
}
?>