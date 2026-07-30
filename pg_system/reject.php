<?php
require "db.php";

$id = $_GET['id'];
$conn->query("UPDATE bookings SET status='Rejected' WHERE id=$id");

header("Location: pg_management.php");