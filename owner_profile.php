<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

session_start();

if(isset($_GET['edit'])){
    header("Location: edit_profile.php");
    exit();
}

header("Location: profile.php");
exit();
?>
