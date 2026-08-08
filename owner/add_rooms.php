<?php
session_start();
require "db.php";
require "owner_module_helpers.php";

if (!isset($_SESSION['owner'])) {
    header("Location: owner_login.php");
    exit();
}

ownerEnsureOwnerModuleSchema($conn);

$owner = ownerGetLoggedInOwner($conn, $_SESSION['owner']);
if (!$owner) {
    header("Location: owner_login.php");
    exit();
}

$pgId = intval($_GET['pg_id'] ?? $_POST['pg_id'] ?? 0);

if ($pgId <= 0) {
    header("Location: owner_dashboard.php#rooms");
    exit();
}

if (isset($_GET['delete']) && intval($_GET['delete']) > 0) {
    header("Location: delete_room.php?id=" . intval($_GET['delete']));
    exit();
}

header("Location: owner_dashboard.php?open_add_room_for=" . $pgId . "#rooms");
exit();
