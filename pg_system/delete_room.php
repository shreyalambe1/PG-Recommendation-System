<?php
require "db.php";

$id = (int)$_GET['id'];

$conn->query("DELETE FROM rooms WHERE id=$id");

header("Location: pg_management.php");
exit();
?>