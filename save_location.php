<?php
session_start();

if (!isset($_SESSION['guest'])) {
    exit;
}

$_SESSION['guest_lat'] = $_POST['lat'] ?? null;
$_SESSION['guest_lon'] = $_POST['lon'] ?? null;
?>