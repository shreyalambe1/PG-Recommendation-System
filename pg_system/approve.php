<?php
require "db.php";

if(!isset($_GET['id'])){
die("Invalid booking ID");
}

$id = intval($_GET['id']);

$conn->query("UPDATE bookings SET status='Accepted' WHERE id=$id");

$conn->query("UPDATE rooms 
SET status='Booked'
WHERE id=(SELECT room_id FROM bookings WHERE id=$id)");

header("Location: owner_dashboard.php");
exit();
?>