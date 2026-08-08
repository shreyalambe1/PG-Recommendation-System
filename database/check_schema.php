<?php
$conn = new mysqli('localhost','root','','pg_system');
if ($conn->connect_error) {
    echo 'ERR:' . $conn->connect_error;
    exit(1);
}
$tables = ['pg_listings','rooms','facilities','room_facilities','pg_facilities'];
foreach ($tables as $t) {
    $r = $conn->query("SHOW TABLES LIKE '$t'");
    echo $t . ': ' . ($r && $r->num_rows ? 'EXISTS' : 'MISSING') . "\n";
}

echo "\n=== pg_listings schema ===\n";
$res = $conn->query('DESCRIBE pg_listings');
if ($res) {
    while ($row = $res->fetch_assoc()) {
        echo $row['Field'] . ': ' . $row['Type'] . "\n";
    }
}
echo "\n=== rooms schema ===\n";
$res = $conn->query('DESCRIBE rooms');
if ($res) {
    while ($row = $res->fetch_assoc()) {
        echo $row['Field'] . ': ' . $row['Type'] . "\n";
    }
}
?>