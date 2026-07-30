<?php
session_start();
require "db.php";

// CHECK LOGIN
if(!isset($_SESSION['owner_id'])){
    echo "<script>alert('Login first'); window.location='owner_login.php';</script>";
    exit();
}

// GET PG ID
if(isset($_GET['id'])){
    $id = $_GET['id'];
    $owner_id = $_SESSION['owner_id'];

    // DELETE ONLY OWNER'S PG (SECURITY FIX)
    $sql = "DELETE FROM pg_listings WHERE id='$id' AND owner_id='$owner_id'";

    if($conn->query($sql)){
        echo "<script>
            alert('PG Deleted Successfully');
            window.location='pg_management.php';
        </script>";
    } else {
        echo "Error: " . $conn->error;
    }

} else {
    echo "Invalid Request";
}
?>