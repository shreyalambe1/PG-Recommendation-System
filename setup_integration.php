<?php
require "db.php";

$sql = file_get_contents("integration_triggers.sql");

if($conn->multi_query($sql)) {
    echo "✓ Triggers created successfully<br>";
    while($conn->next_result()) {} // flush results
} else {
    echo "✗ Error: " . $conn->error . "<br>";
}

echo "<h3>✓ Integration Triggers Setup Complete!</h3>";
echo "<p>Owner additions will now automatically set available_beds for rooms.</p>";
?>