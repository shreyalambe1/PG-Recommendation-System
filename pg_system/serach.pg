<?php
include 'db.php';

$location = $_GET['location'];
$budget = $_GET['budget'];

$result = $conn->query("SELECT * FROM pg_listings 
                        WHERE location='$location' AND price <= $budget");

while ($row = $result->fetch_assoc()) {
    echo "Price: " . $row['price'] . "<br>";
    echo "Location: " . $row['location'] . "<br>";
    echo "Facilities: " . $row['facilities'] . "<br><hr>";
}
?>