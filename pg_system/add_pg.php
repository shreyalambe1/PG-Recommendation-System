<?php
session_start();
require "db.php";

if(!isset($_SESSION['owner'])){
    echo "<script>alert('Please login first'); window.location='owner_login.php';</script>";
    exit();
}

if(isset($_POST['add_pg'])){
    $email = $_SESSION['owner'];
    $owner_result = $conn->query("SELECT id FROM owners WHERE email='$email'");
    $owner = $owner_result->fetch_assoc();
    $owner_id = $owner['id'];
    
    $pg_name = trim($_POST['pg_name']);
    $location = trim($_POST['location']);
    $address = trim($_POST['address']);
    $gender_allowed = $_POST['gender_allowed'] ?? 'Both';
    $description = trim($_POST['description']);
    $rent = floatval($_POST['rent']);
    $price_per_bed = floatval($_POST['price_per_bed']);
    $deposit = floatval($_POST['deposit']);
    $electricity = $_POST['electricity'] ?? 'Included';
    $total_rooms = intval($_POST['total_rooms']);
    $total_beds = intval($_POST['total_beds']);
    $available_beds = intval($_POST['available_beds']);
    $facilities = [];
    if(isset($_POST['facilities'])){
        $facilities = $_POST['facilities'];
    }
    $facilities_text = implode(', ', $facilities);

    $pg_images = [];
    if(!empty($_FILES['pg_images']['name'][0])){
        foreach($_FILES['pg_images']['tmp_name'] as $index => $tmp_name){
            if($_FILES['pg_images']['error'][$index] === UPLOAD_ERR_OK){
                $original_name = basename($_FILES['pg_images']['name'][$index]);
                $filename = time() . "_" . rand(100,999) . "_" . $original_name;
                if(move_uploaded_file($tmp_name, __DIR__ . "/uploads/" . $filename)){
                    $pg_images[] = $filename;
                }
            }
        }
    }
    $pg_images_text = implode(',', $pg_images);

    $stmt = $conn->prepare("INSERT INTO pg_listings(owner_id, pg_name, location, address, gender_allowed, description, rent, price_per_bed, deposit, electricity, total_rooms, total_beds, available_beds, facilities, pg_images) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
    $stmt->bind_param("isssssdddsiiiss", $owner_id, $pg_name, $location, $address, $gender_allowed, $description, $rent, $price_per_bed, $deposit, $electricity, $total_rooms, $total_beds, $available_beds, $facilities_text, $pg_images_text);

    if($stmt->execute()){
        echo "<script>alert('PG Added Successfully'); window.location='pg_management.php';</script>";
    } else {
        echo "<script>alert('Error: " . addslashes($conn->error) . "');</script>";
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Add PG</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<style>
body{background:#eef2f7;font-family:'Segoe UI',sans-serif;padding:20px;}
.add-pg-card{max-width:900px;margin:0 auto;background:#fff;border-radius:12px;box-shadow:0 12px 30px rgba(0,0,0,.08);overflow:hidden;}
.add-pg-header{background:linear-gradient(90deg,#2f80ed,#56ccf2);color:#fff;padding:24px;text-align:center;}
.add-pg-header h1{margin:0;font-size:1.8rem;letter-spacing:0.5px;}
.add-pg-body{padding:30px;}
.section-title{font-weight:600;margin-bottom:16px;color:#222;}
.form-section{margin-bottom:28px;}
.form-check-inline .form-check-input{margin-top:0.3rem;}
.form-grid{display:grid;gap:16px;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));}
.btn-group-actions{display:flex;gap:12px;flex-wrap:wrap;}
.btn-cancel{border:1px solid #ced4da;background:#fff;color:#333;}
</style>
</head>
<body>
<div class="add-pg-card">
  <div class="add-pg-header">
    <h1>ADD PG</h1>
  </div>
  <div class="add-pg-body">
    <form method="post" enctype="multipart/form-data">

      <div class="form-section">
        <div class="section-title">Basic Details</div>
        <div class="form-grid">
          <input type="text" name="pg_name" class="form-control" placeholder="PG Name" required>
          <input type="text" name="location" class="form-control" placeholder="Location" required>
          <input type="text" name="address" class="form-control" placeholder="Address" required>
        </div>
        <div class="mt-3">
          <label class="form-label d-block">Gender Allowed</label>
          <div class="form-check form-check-inline">
            <input class="form-check-input" type="radio" name="gender_allowed" id="genderBoys" value="Male"checked>
            <label class="form-check-label" for="genderBoys">Male</label>
          </div>
          <div class="form-check form-check-inline">
            <input class="form-check-input" type="radio" name="gender_allowed" id="genderGirls" value="Female">
            <label class="form-check-label" for="genderGirls">Female</label>
          </div>
          <div class="form-check form-check-inline">
            <input class="form-check-input" type="radio" name="gender_allowed" id="genderBoth" value="Other">
            <label class="form-check-label" for="genderBoth">Other</label>
          </div>
        </div>
      </div>

      <div class="form-section">
        <div class="section-title">Pricing</div>
        <div class="form-grid">
          <input type="number" step="0.01" name="rent" class="form-control" placeholder="Rent (₹)" required>
          <input type="number" step="0.01" name="price_per_bed" class="form-control" placeholder="Price per Bed (₹)" required>
          <input type="number" step="0.01" name="deposit" class="form-control" placeholder="Deposit (₹)" required>
          <div>
            <label class="form-label d-block">Electricity</label>
            <select name="electricity" class="form-select">
              <option value="Included">Included</option>
              <option value="Extra">Extra</option>
            </select>
          </div>
        </div>
      </div>

      <div class="form-section">
        <div class="section-title">Room Summary</div>
        <div class="form-grid">
          <input type="number" min="0" name="total_rooms" class="form-control" placeholder="Total Rooms" required>
          <input type="number" min="0" name="total_beds" class="form-control" placeholder="Total Beds" required>
          <input type="number" min="0" name="available_beds" class="form-control" placeholder="Available Beds" required>
        </div>
      </div>

      <div class="form-section">
        <div class="section-title">Facilities</div>
        <div class="row g-2">
          <div class="col-6 col-md-4"><label class="form-check"><input class="form-check-input" type="checkbox" name="facilities[]" value="WiFi"><span class="form-check-label"> WiFi</span></label></div>
          <div class="col-6 col-md-4"><label class="form-check"><input class="form-check-input" type="checkbox" name="facilities[]" value="Food"><span class="form-check-label"> Food</span></label></div>
          <div class="col-6 col-md-4"><label class="form-check"><input class="form-check-input" type="checkbox" name="facilities[]" value="Parking"><span class="form-check-label"> Parking</span></label></div>
          <div class="col-6 col-md-4"><label class="form-check"><input class="form-check-input" type="checkbox" name="facilities[]" value="Laundry"><span class="form-check-label"> Laundry</span></label></div>
          <div class="col-6 col-md-4"><label class="form-check"><input class="form-check-input" type="checkbox" name="facilities[]" value="CCTV"><span class="form-check-label"> CCTV</span></label></div>
          <div class="col-6 col-md-4"><label class="form-check"><input class="form-check-input" type="checkbox" name="facilities[]" value="Power Backup"><span class="form-check-label"> Power Backup</span></label></div>
          <div class="col-6 col-md-4"><label class="form-check"><input class="form-check-input" type="checkbox" name="facilities[]" value="Water"><span class="form-check-label"> Water</span></label></div>
        </div>
      </div>

      <div class="form-section">
        <div class="section-title">Upload Images</div>
        <input type="file" name="pg_images[]" class="form-control" accept="image/*" multiple>
      </div>

      <div class="btn-group-actions">
        <button type="submit" name="add_pg" class="btn btn-primary">Submit</button>
        <a href="pg_management.php" class="btn btn-cancel">Cancel</a>
      </div>
    </form>
  </div>
</div>
</body>
</html>