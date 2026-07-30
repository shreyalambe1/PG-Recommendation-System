<?php
session_start();
require "db.php";

if(!isset($_SESSION['owner'])){
    header("Location: owner_login.php");
    exit();
}

$email = $_SESSION['owner'];
$resOwner = $conn->query("SELECT id FROM owners WHERE email='" . $conn->real_escape_string($email) . "'");
$owner = $resOwner->fetch_assoc();
$owner_id = $owner['id'];

$id = (int)$_GET['id'];

// FETCH ROOM
$res = $conn->query("SELECT r.* FROM rooms r JOIN pg_listings p ON r.pg_id=p.id WHERE r.id=$id AND p.owner_id=$owner_id");
$room = $res->fetch_assoc();
if(!$room){
    header("Location: owner_dashboard.php");
    exit();
}
$pg_id = $room['pg_id'];

$selectedFacilities = [];
if(!empty($room['facilities'])){
    $selectedFacilities = array_filter(array_map('trim', explode(',', $room['facilities'])));
}
$facilityOptions = ['Bed','Mattress','Pillow','Study Table','Chair','Wardrobe','Fan','AC','Attached Bathroom','Shared Bathroom','Geyser','24x7 Water','WiFi','Power Backup','Balcony','Ventilation','Cleaning','Laundry','Food','RO Water'];

// UPDATE ROOM
if(isset($_POST['update_room'])){
    $name = $_POST['room_name'];
    $floor = intval($_POST['floor']);
    $beds = intval($_POST['beds']);
    $available_beds = intval($_POST['available_beds']);
    if($available_beds > $beds){
        $available_beds = $beds;
    }
    $price = floatval($_POST['price']);
    $fac = isset($_POST['facilities']) ? implode(", ", $_POST['facilities']) : "";
    $status = $_POST['status'];

    $currentStatus = strtolower($room['status']);
    $newStatus = strtolower($status);
    $currentAvail = intval($room['available_beds']);
    $delta = 0;
    if($currentStatus === 'available' && $newStatus === 'available'){
        $delta = $available_beds - $currentAvail;
    } elseif($currentStatus === 'available' && $newStatus !== 'available'){
        $delta = -$currentAvail;
    } elseif($currentStatus !== 'available' && $newStatus === 'available'){
        $delta = $available_beds;
    }

    $stmt = $conn->prepare("UPDATE rooms SET room_name=?, floor=?, beds=?, available_beds=?, price=?, facilities=?, status=? WHERE id=?");
    $stmt->bind_param("siiidssi", $name, $floor, $beds, $available_beds, $price, $fac, $status, $id);
    $stmt->execute();

    if($delta !== 0){
        $conn->query("UPDATE pg_listings SET available_beds = GREATEST(available_beds + ($delta),0) WHERE id = $pg_id");
    }

    header("Location: pg_details.php?id=$pg_id");
    exit();
}
?>

<!DOCTYPE html>
<html>
<head>
<title>Edit Room</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

<style>
body{background:#1e2a38;color:#fff;font-family:'Segoe UI';}
.box{max-width:400px;margin:80px auto;background:#2c3e50;padding:20px;border-radius:10px;}
</style>
</head>

<body>

<div class="box">
<h3>Edit Room</h3>

<form method="post">

<input type="text" name="room_name" value="<?php echo htmlspecialchars($room['room_name']); ?>" class="form-control mb-2" placeholder="Room Name" required>

<div class="row g-2 mb-2">
  <div class="col-md-3"><input type="number" name="floor" value="<?php echo htmlspecialchars($room['floor']); ?>" class="form-control" placeholder="Floor" required></div>
  <div class="col-md-3"><input type="number" name="beds" value="<?php echo htmlspecialchars($room['beds']); ?>" class="form-control" placeholder="Total Beds" required></div>
  <div class="col-md-3"><input type="number" name="available_beds" value="<?php echo htmlspecialchars($room['available_beds']); ?>" class="form-control" placeholder="Available Beds" required></div>
  <div class="col-md-3"><input type="number" step="0.01" name="price" value="<?php echo htmlspecialchars($room['price']); ?>" class="form-control" placeholder="Price" required></div>
</div>

<div class="mb-2">
<b>Room Facilities</b><br><br>
<?php foreach($facilityOptions as $option): ?>
  <label class="d-block"><input type="checkbox" name="facilities[]" value="<?php echo $option; ?>" <?php if(in_array($option, $selectedFacilities)) echo 'checked'; ?>> <?php echo $option; ?></label>
<?php endforeach; ?>
</div>

<select name="status" class="form-control mb-2">
<option value="Available" <?php if($room['status']=='Available') echo "selected"; ?>>Available</option>
<option value="Booked" <?php if($room['status']=='Booked') echo "selected"; ?>>Booked</option>
<option value="Full" <?php if($room['status']=='Full') echo "selected"; ?>>Full</option>
</select>

<button name="update_room" class="btn btn-success w-100">Update Room</button>

</form>
</div>

</body>
</html>