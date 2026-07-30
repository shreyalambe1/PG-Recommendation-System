<?php
session_start();

if (!isset($_SESSION['owner'])) {
    header("Location: owner_login.php");
    exit();
}

$pgId = intval($_GET['pg_id'] ?? $_POST['pg_id'] ?? 0);
header("Location: owner_rooms.php?pg_id=" . $pgId . "&show_add=1");
exit();
