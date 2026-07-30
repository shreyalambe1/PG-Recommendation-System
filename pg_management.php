<?php
session_start();

if(!isset($_SESSION['owner'])){
    header("Location: owner_login.php");
    exit();
}

header("Location: owner_dashboard.php");
exit();
?>
