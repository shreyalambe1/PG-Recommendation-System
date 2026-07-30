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

// FETCH DATA
$res = $conn->query("SELECT * FROM pg_listings WHERE id=$id AND owner_id=$owner_id");
$pg = $res->fetch_assoc();
if(!$pg){
    header("Location: owner_dashboard.php");
    exit();
}

$existingFacilities = [];
if(!empty($pg['facilities'])){
    $existingFacilities = array_filter(array_map('trim', explode(',', $pg['facilities'])));
}

$facilityOptions = ['WiFi','Food','Parking','Laundry','CCTV','Power Backup','Water'];

// UPDATE
if(isset($_POST['update_pg'])){
    $name = $_POST['pg_name'];
    $loc = $_POST['location'];
    $addr = $_POST['address'];
    $gender_allowed = $_POST['gender_allowed'];
    $description = trim($_POST['description']);
    $rent = floatval($_POST['rent']);
    $price_per_bed = floatval($_POST['price_per_bed']);
    $deposit = floatval($_POST['deposit']);
    $electricity = $_POST['electricity'];
    $total_rooms = intval($_POST['total_rooms']);
    $total_beds = intval($_POST['total_beds']);
    $available_beds = intval($_POST['available_beds']);
    $facilities = isset($_POST['facilities']) ? $_POST['facilities'] : [];
    $facilities_text = implode(', ', $facilities);

    $pg_images_text = $pg['pg_images'];
    if(!empty($_FILES['pg_images']['name'][0])){
        $newImages = [];
        foreach($_FILES['pg_images']['tmp_name'] as $index => $tmp_name){
            if($_FILES['pg_images']['error'][$index] === UPLOAD_ERR_OK){
                $original_name = basename($_FILES['pg_images']['name'][$index]);
                $filename = time() . "_" . rand(100,999) . "_" . $original_name;
                if(move_uploaded_file($tmp_name, __DIR__ . "/uploads/" . $filename)){
                    $newImages[] = $filename;
                }
            }
        }
        if(count($newImages)){
            $existing = array_filter(array_map('trim', explode(',', $pg_images_text)));
            $allImages = array_merge($existing, $newImages);
            $pg_images_text = implode(',', $allImages);
        }
    }

    $stmt = $conn->prepare("UPDATE pg_listings SET pg_name=?, location=?, address=?, gender_allowed=?, description=?, rent=?, price_per_bed=?, deposit=?, electricity=?, total_rooms=?, total_beds=?, available_beds=?, facilities=?, pg_images=? WHERE id=?");
    $stmt->bind_param("sssssdddisiissi", $name, $loc, $addr, $gender_allowed, $description, $rent, $price_per_bed, $deposit, $electricity, $total_rooms, $total_beds, $available_beds, $facilities_text, $pg_images_text, $id);
    $stmt->execute();

    header("Location: pg_details.php?id=$id");
    exit();
}
?>

<!DOCTYPE html>
<html>
<head>
<title>Edit PG</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<style>
body{background:#1e2a38;color:#fff;font-family:'Segoe UI';}
.box{max-width:400px;margin:80px auto;background:#2c3e50;padding:20px;border-radius:10px;}
</style>
</head>

<body>

<div class="box">
<h3>Edit PG</h3>

<form method="post" enctype="multipart/form-data">

<input type="text" name="pg_name" value="<?php echo htmlspecialchars($pg['pg_name']); ?>" class="form-control mb-2" placeholder="PG Name" required>
<input type="text" name="location" value="<?php echo htmlspecialchars($pg['location']); ?>" class="form-control mb-2" placeholder="Location" required>
<input type="text" name="address" value="<?php echo htmlspecialchars($pg['address']); ?>" class="form-control mb-2" placeholder="Address" required>

<div class="mb-2">
  <label class="form-label text-white">Gender Allowed</label>
  <select name="gender_allowed" class="form-select">
    <option value="Boys" <?php if($pg['gender_allowed']=='Boys') echo 'selected'; ?>>Boys</option>
    <option value="Girls" <?php if($pg['gender_allowed']=='Girls') echo 'selected'; ?>>Girls</option>
    <option value="Both" <?php if($pg['gender_allowed']=='Both') echo 'selected'; ?>>Both</option>
  </select>
</div>

<textarea name="description" class="form-control mb-2" rows="3" placeholder="Description"><?php echo htmlspecialchars($pg['description']); ?></textarea>

<div class="row g-2 mb-2">
  <div class="col-md-4"><input type="number" step="0.01" name="rent" value="<?php echo htmlspecialchars($pg['rent']); ?>" class="form-control" placeholder="Rent (₹)" required></div>
  <div class="col-md-4"><input type="number" step="0.01" name="price_per_bed" value="<?php echo htmlspecialchars($pg['price_per_bed']); ?>" class="form-control" placeholder="Price per Bed (₹)" required></div>
  <div class="col-md-4"><input type="number" step="0.01" name="deposit" value="<?php echo htmlspecialchars($pg['deposit']); ?>" class="form-control" placeholder="Deposit (₹)" required></div>
</div>

<div class="mb-2">
  <select name="electricity" class="form-select">
    <option value="Included" <?php if($pg['electricity']=='Included') echo 'selected'; ?>>Electricity - Included</option>
    <option value="Extra" <?php if($pg['electricity']=='Extra') echo 'selected'; ?>>Electricity - Extra</option>
  </select>
</div>

<div class="row g-2 mb-2">
  <div class="col-md-4"><input type="number" name="total_rooms" value="<?php echo htmlspecialchars($pg['total_rooms']); ?>" class="form-control" placeholder="Total Rooms" required></div>
  <div class="col-md-4"><input type="number" name="total_beds" value="<?php echo htmlspecialchars($pg['total_beds']); ?>" class="form-control" placeholder="Total Beds" required></div>
  <div class="col-md-4"><input type="number" name="available_beds" value="<?php echo htmlspecialchars($pg['available_beds']); ?>" class="form-control" placeholder="Available Beds" required></div>
</div>

<div class="mb-2">
  <div class="text-white mb-1">Facilities</div>
  <div class="row">
    <?php foreach($facilityOptions as $option): ?>
      <div class="col-6 col-md-4">
        <label class="form-check text-white">
          <input class="form-check-input" type="checkbox" name="facilities[]" value="<?php echo $option; ?>" <?php if(in_array($option, $existingFacilities)) echo 'checked'; ?>>
          <span class="form-check-label"><?php echo $option; ?></span>
        </label>
      </div>
    <?php endforeach; ?>
  </div>
</div>

<div class="mb-2">
  <label class="form-label text-white">Upload more images</label>
  <input type="file" name="pg_images[]" class="form-control" accept="image/*" multiple>
</div>

<button name="update_pg" class="btn btn-warning w-100">Update PG</button>

</form>
</div>

</body>
</html>