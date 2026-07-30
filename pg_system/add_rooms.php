<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

session_start();
require "db.php";

if(!isset($_SESSION['owner'])){
    header("Location: owner_login.php");
    exit();
}

$pg_id = (int)$_GET['pg_id'];

/* ================= ADD ROOM ================= */
if(isset($_POST['add_room'])){

    $pg_id = $_GET['pg_id'];

    $name = $_POST['room_name'];
$floor = intval($_POST['floor']);
$beds = intval($_POST['beds']);
$available_beds = isset($_POST['available_beds']) ? intval($_POST['available_beds']) : $beds;
if($available_beds > $beds) {
    $available_beds = $beds;
}
$price = floatval($_POST['price']);

$fac = isset($_POST['facilities']) 
    ? implode(", ", $_POST['facilities']) 
    : "";

    // IMAGE UPLOAD
    $image = "";
    if(!empty($_FILES['image']['name'])){
        $image = time() . "_" . $_FILES['image']['name'];
        move_uploaded_file($_FILES['image']['tmp_name'], "uploads/" . $image);
    }

    // INSERT ROOM (FINAL CORRECT QUERY)
    $stmt = $conn->prepare("
INSERT INTO rooms(pg_id, room_name, floor, beds, available_beds, price, facilities, image, status)
VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'Available')
");

$stmt->bind_param("isiiidss", $pg_id, $name, $floor, $beds, $available_beds, $price, $fac, $image);
    $stmt->execute();

    // UPDATE AVAILABLE BEDS
    $conn->query("UPDATE pg_listings SET available_beds = available_beds + $available_beds WHERE id = $pg_id");

    // REDIRECT BACK TO CURRENT PG ROOM LIST
    header("Location: add_rooms.php?pg_id=$pg_id");
    exit();
}
/* ================= DELETE ROOM ================= */
if(isset($_GET['delete'])){
    $id = (int)$_GET['delete'];
    $res2 = $conn->query("SELECT status FROM rooms WHERE id=$id");
    $r = $res2->fetch_assoc();
    if($r['status'] == 'Available'){
        $res3 = $conn->query("SELECT available_beds FROM rooms WHERE id=$id");
        $roomData = $res3->fetch_assoc();
        $bedsToRemove = max(0, intval($roomData['available_beds']));
        $conn->query("UPDATE pg_listings SET available_beds = GREATEST(available_beds - $bedsToRemove,0) WHERE id = $pg_id");
    }
    $conn->query("DELETE FROM rooms WHERE id=$id");
    header("Location: add_rooms.php?pg_id=".$pg_id);
    exit();
}

/* ================= UPDATE ROOM ================= */
if(isset($_POST['update_room'])){
    $id = $_POST['room_id'];
    $name = $_POST['room_name'];
    $floor = intval($_POST['floor']);
    $facilities = isset($_POST['facilities']) 
        ? implode(", ", $_POST['facilities']) 
        : "";

    $stmt = $conn->prepare("UPDATE rooms SET room_name=?, floor=?, facilities=? WHERE id=?");
    $stmt->bind_param("sisi", $name, $floor, $facilities, $id);
    $stmt->execute();

    header("Location: add_rooms.php?pg_id=".$pg_id);
    exit();
}

/* ================= TOGGLE STATUS ================= */
if(isset($_GET['toggle'])){
    $id = (int)$_GET['toggle'];

    $res2 = $conn->query("SELECT status FROM rooms WHERE id=$id");
    $r = $res2->fetch_assoc();

    $new = ($r['status'] == 'Available') ? 'Booked' : 'Available';

    $conn->query("UPDATE rooms SET status='$new' WHERE id=$id");

    if($r['status'] == 'Available' && $new == 'Booked'){
        $res3 = $conn->query("SELECT available_beds, beds FROM rooms WHERE id=$id");
        $roomData = $res3->fetch_assoc();
        $roomAvail = max(0, intval($roomData['available_beds']));
        $conn->query("UPDATE rooms SET status='Booked', available_beds=0 WHERE id=$id");
        $conn->query("UPDATE pg_listings SET available_beds = GREATEST(available_beds - $roomAvail,0) WHERE id = $pg_id");
    } elseif($r['status'] == 'Booked' && $new == 'Available'){
        $res3 = $conn->query("SELECT beds FROM rooms WHERE id=$id");
        $roomData = $res3->fetch_assoc();
        $roomBeds = max(0, intval($roomData['beds']));
        $conn->query("UPDATE rooms SET status='Available', available_beds=$roomBeds WHERE id=$id");
        $conn->query("UPDATE pg_listings SET available_beds = available_beds + $roomBeds WHERE id = $pg_id");
    }

    header("Location: add_rooms.php?pg_id=".$pg_id);
    exit();
}

/* ================= FETCH ROOMS ================= */
$res = $conn->query("SELECT * FROM rooms WHERE pg_id=$pg_id");
?>

<!DOCTYPE html>
<html>
<head>
<title>Room Management</title>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

<style>
/* ===== GLOBAL ===== */
body{
  background: #f4f7fb;
  color: #1e293b;
  font-family: 'Segoe UI', sans-serif;
}

/* ===== TITLE ===== */
h2{
  font-weight: 700;
  margin-bottom: 20px;
}

/* ===== CARD ===== */
.card{
  background: #ffffff;
  padding: 18px;
  border-radius: 14px;
  margin-bottom: 20px;
  border: 1px solid #e2e8f0;
  box-shadow: 0 6px 18px rgba(0,0,0,0.08);
  transition: 0.3s;
}

.card:hover{
  transform: translateY(-5px);
  box-shadow: 0 10px 25px rgba(0,0,0,0.12);
}

/* ===== IMAGE ===== */
img{
  width:100%;
  height:140px;
  object-fit:cover;
  border-radius:10px;
  margin-bottom:10px;
}

/* ===== TEXT ===== */
.card h5{
  font-weight: 600;
  margin-top: 5px;
}

.card p{
  color: #475569;
  font-size: 14px;
}

/* ===== STATUS ===== */
.status-available{
  color: #16a34a;
  font-weight: 600;
}

.status-booked{
  color: #dc2626;
  font-weight: 600;
}

/* ===== BUTTONS ===== */
.btn{
  border-radius: 8px;
  font-weight: 500;
  padding: 6px 10px;
  margin-top: 6px;
}

.btn-info{
  background: #06b6d4;
  border: none;
  color: #fff;
}

.btn-warning{
  background: #f59e0b;
  border: none;
  color: #fff;
}

.btn-danger{
  background: #ef4444;
  border: none;
  color: #fff;
}

.btn-success{
  background: #22c55e;
  border: none;
}

/* ===== FACILITY BOX ===== */
.facility-box{
  background:#ffffff;
  color:#1e293b;
  padding:15px;
  border-radius:10px;
  border:1px solid #e2e8f0;
  margin-bottom:10px;
}

.facility-box label{
  display:block;
  margin-bottom:6px;
  cursor:pointer;
  font-size:14px;
}

/* ===== INPUT ===== */
.form-control{
  border-radius: 8px;
  border:1px solid #cbd5e1;
}

.form-control:focus{
  border-color:#2563eb;
  box-shadow:0 0 0 2px rgba(37,99,235,0.2);
}

/* ===== SPACING ===== */
.row > div{
  margin-bottom:20px;
}
</style>
</head>

<body>

<div class="container mt-5">

<h2>🛏 Room Management</h2>

<!-- ADD ROOM -->
<div class="card">
<form method="post" enctype="multipart/form-data">

<input type="text" name="room_name" class="form-control mb-2" placeholder="Room Name" required>
<input type="number" name="floor" class="form-control mb-2" placeholder="Floor" required>
<input type="number" name="beds" class="form-control mb-2" placeholder="No. of Beds" required>
<input type="number" name="available_beds" class="form-control mb-2" placeholder="Available Beds" required>
<input type="number" name="price" class="form-control mb-2" placeholder="Price per month" required>
<h5>Room Facilities</h5>

<div class="facility-box">
<div class="row">
<div class="col-md-4">
<label><input type="checkbox" name="facilities[]" value="Bed"> Bed</label><br>
<label><input type="checkbox" name="facilities[]" value="Mattress"> Mattress</label><br>
<label><input type="checkbox" name="facilities[]" value="Pillow"> Pillow</label><br>

<label><input type="checkbox" name="facilities[]" value="Study Table"> Study Table</label><br>
<label><input type="checkbox" name="facilities[]" value="Chair"> Chair</label><br>
<label><input type="checkbox" name="facilities[]" value="Wardrobe"> Wardrobe</label>
</div>

<div class="col-md-4">
<label><input type="checkbox" name="facilities[]" value="Fan"> Fan</label><br>
<label><input type="checkbox" name="facilities[]" value="AC"> Air Conditioner (AC)</label><br>
<label><input type="checkbox" name="facilities[]" value="Attached Bathroom"> Attached Bathroom</label><br>
<label><input type="checkbox" name="facilities[]" value="Shared Bathroom"> Shared Bathroom</label><br>

<label><input type="checkbox" name="facilities[]" value="Geyser"> Hot Water (Geyser)</label><br>
<label><input type="checkbox" name="facilities[]" value="Water Supply"> 24x7 Water Supply</label>
</div>

<div class="col-md-4">
<label><input type="checkbox" name="facilities[]" value="WiFi"> WiFi</label><br>
<label><input type="checkbox" name="facilities[]" value="Power Backup"> Power Backup</label><br>

<label><input type="checkbox" name="facilities[]" value="Balcony"> Balcony</label><br>
<label><input type="checkbox" name="facilities[]" value="Ventilation"> Window Ventilation</label><br>

<label><input type="checkbox" name="facilities[]" value="Cleaning"> Cleaning Service</label><br>
<label><input type="checkbox" name="facilities[]" value="Laundry"> Laundry Service</label><br>

<label><input type="checkbox" name="facilities[]" value="Food"> Food Included (Mess)</label><br>
<label><input type="checkbox" name="facilities[]" value="RO Water"> Drinking Water (RO)</label>
</div>

</div>
<input type="file" name="image" class="form-control mb-2">

<!-- 🔥 IMPORTANT FIX -->
<button name="add_room" class="btn btn-success w-100">Add Room</button>

</form>
</div>

<hr>

<!-- SHOW ROOMS -->
<div class="row">

<?php if($res->num_rows == 0): ?>
<p>No rooms available</p>
<?php endif; ?>

<?php while($row = $res->fetch_assoc()): ?>

<div class="col-md-3">
<div class="card text-center">

<img src="uploads/<?php echo $row['image']; ?>">

<h5><?php echo htmlspecialchars($row['room_name']); ?></h5>
<p>Floor: <?php echo $row['floor']; ?></p>
<p><?php echo htmlspecialchars($row['facilities']); ?></p>

<p>
Status:
<span class="<?php echo ($row['status']=='Available')?'status-available':'status-booked'; ?>">
<?php echo $row['status']; ?>
</span>
</p>

<!-- ACTION BUTTONS -->
<a href="?pg_id=<?php echo $pg_id; ?>&toggle=<?php echo $row['id']; ?>" class="btn btn-info btn-sm">Toggle</a>

<button class="btn btn-warning btn-sm"
onclick="editRoom('<?php echo $row['id']; ?>',
'<?php echo htmlspecialchars($row['room_name']); ?>',
'<?php echo $row['floor']; ?>',
'<?php echo htmlspecialchars($row['facilities']); ?>')">
Edit
</button>

<a href="?pg_id=<?php echo $pg_id; ?>&delete=<?php echo $row['id']; ?>" 
class="btn btn-danger btn-sm"
onclick="return confirm('Delete room?')">
Delete
</a>

</div>
</div>

<?php endwhile; ?>

</div>

</div>

<!-- EDIT MODAL -->
<div class="modal fade" id="editModal">
<div class="modal-dialog">
<div class="modal-content">

<form method="post">
<div class="modal-body">

<input type="hidden" name="room_id" id="room_id">

<input type="text" name="room_name" id="room_name" class="form-control mb-2">
<input type="number" name="floor" id="room_floor" class="form-control mb-2">
<input type="text" name="facilities" id="room_fac" class="form-control mb-2">

<button name="update_room" class="btn btn-success w-100">Update</button>

</div>
</form>

</div>
</div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script>
function editRoom(id,name,floor,fac){
    document.getElementById('room_id').value=id;
    document.getElementById('room_name').value=name;
    document.getElementById('room_floor').value=floor;
    document.getElementById('room_fac').value=fac;

    new bootstrap.Modal(document.getElementById('editModal')).show();
}
</script>

</body>
</html>