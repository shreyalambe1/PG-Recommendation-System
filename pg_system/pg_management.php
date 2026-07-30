<div class="main" id="dashboard">
<?php
session_start();
require "db.php";

if(!isset($_SESSION['owner'])){
    header("Location: owner_login.php");
    exit();
}

$email = $_SESSION['owner'];

/* ================= OWNER ================= */
$stmt = $conn->prepare("SELECT id FROM owners WHERE email=?");
$stmt->bind_param("s", $email);
$stmt->execute();
$res = $stmt->get_result();
$owner = $res->fetch_assoc();
$owner_id = $owner['id'];

/* ================= ADD PG ================= */
if(isset($_POST['add_pg'])){
    $name = $_POST['pg_name'];
    $loc = $_POST['location'];
    $addr = $_POST['address'];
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

    /* IMAGES */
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

    $stmt = $conn->prepare("INSERT INTO pg_listings(owner_id,pg_name,location,address,gender_allowed,description,rent,price_per_bed,deposit,electricity,total_rooms,total_beds,available_beds,facilities,pg_images) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
    $stmt->bind_param("isssssdddsiiiss",$owner_id,$name,$loc,$addr,$gender_allowed,$description,$rent,$price_per_bed,$deposit,$electricity,$total_rooms,$total_beds,$available_beds,$facilities_text,$pg_images_text);
    $stmt->execute();
    
    header("Location: pg_management.php");
    exit();
}

/* ================= UPDATE PG ================= */
if(isset($_POST['update_pg'])){
    $id = $_POST['pg_id'];
    $name = $_POST['pg_name'];
    $loc = $_POST['location'];
    $addr = $_POST['address'];

    $stmt = $conn->prepare("UPDATE pg_listings SET pg_name=?,location=?,address=? WHERE id=? AND owner_id=?");
    $stmt->bind_param("sssii",$name,$loc,$addr,$id,$owner_id);
    $stmt->execute();

    header("Location: pg_management.php");
    exit();
}

/* ================= DELETE PG ================= */
if(isset($_GET['delete_pg'])){
    $id = $_GET['delete_pg'];
    $conn->query("DELETE FROM pg_listings WHERE id=$id AND owner_id=$owner_id");
    header("Location: pg_management.php");
    exit();
}

/* ================= UPDATE ROOM ================= */
if(isset($_POST['update_room'])){
    $id = $_POST['room_id'];
    $name = $_POST['room_name'];
    $floor = $_POST['floor'];
    $fac = $_POST['facilities'];

    $stmt = $conn->prepare("UPDATE rooms SET room_name=?, floor=?, facilities=? WHERE id=?");
    $stmt->bind_param("sisi",$name,$floor,$fac,$id);
    $stmt->execute();

    header("Location: pg_management.php");
    exit();
}

/* ================= DATA ================= */
/* ================= SEARCH ================= */
$search = "";
if(isset($_GET['search'])){
    $search = $_GET['search'];

    $stmt = $conn->prepare("
        SELECT * FROM pg_listings 
        WHERE owner_id=? 
        AND (pg_name LIKE ? OR location LIKE ?)
    ");
    $like = "%".$search."%";
    $stmt->bind_param("iss", $owner_id, $like, $like);
    $stmt->execute();
    $pgs = $stmt->get_result();
}else{
    $pgs = $conn->query("SELECT * FROM pg_listings WHERE owner_id=$owner_id");
}

$totalPG = $conn->query("SELECT COUNT(*) as t FROM pg_listings WHERE owner_id=$owner_id")->fetch_assoc()['t'];

$totalRooms = $conn->query("
SELECT COUNT(*) as t FROM rooms r
JOIN pg_listings p ON r.pg_id=p.id
WHERE p.owner_id=$owner_id")->fetch_assoc()['t'];

$available = $conn->query("SELECT COUNT(*) as t FROM rooms WHERE status='Available'")->fetch_assoc()['t'];
$booked = $conn->query("SELECT COUNT(*) as t FROM rooms WHERE status='Booked'")->fetch_assoc()['t'];

$bookings = $conn->query("
SELECT bookings.*, rooms.room_name
FROM bookings
JOIN rooms ON bookings.room_id=rooms.id
ORDER BY bookings.id DESC
");
?>

<!DOCTYPE html>
<html>
<head>
<title>Owner Dashboard</title>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

<style>
  html {
  scroll-behavior: smooth;
}
body{margin:0;background:#f4f7fb;font-family:'Segoe UI';}

.header{
  height:60px;
  background:linear-gradient(to right,#2f80ed,#56ccf2);
  color:white;
  display:flex;
  justify-content:space-between;
  align-items:center;
  padding:0 20px;
}

.sidebar{
  position:fixed;
  top:60px;
  left:0;
  width:220px;
  height:100%;
  background:#2c3e50;
}
.sidebar a{
  display:block;
  padding:12px;
  color:white;
  text-decoration:none;
}
.sidebar a:hover{background:#3498db}

.main{
  margin-left:220px;
  margin-top:70px;
  padding:20px;
}

.summary{display:flex;gap:10px;}
.summary .card{
  flex:1;
  padding:15px;
  color:white;
  border-radius:10px;
  display:flex;
  justify-content:space-between;
}

.orange{background:#f39c12;}
.blue{background:#3498db;}
.green{background:#27ae60;}
.red{background:#e74c3c;}

.pg-card{
  background:#fff;
  border-radius:15px;
  padding:20px;
  margin-top:20px;
  box-shadow:0 4px 20px rgba(0,0,0,0.08);
}

.room-card{
  background:#f8f9fa;
  border-radius:12px;
  padding:10px;
  text-align:center;
}
.room-img{
  width:100%;
  height:120px;
  object-fit:cover;
  border-radius:10px;
}
.table-box{
  background:white;
  padding:10px;
  border-radius:10px;
  margin-top:20px;
}
</style>
</head>

<body>

<!-- HEADER -->
<div class="header">
<div>🏠 Owner Dashboard</div>
<div>
Welcome <?php echo $email; ?>
<a href="logout.php" class="btn btn-danger btn-sm">Logout</a>
</div>
</div>

<div class="sidebar">
<a href="pg_management.php">🏠 Dashboard</a>
<a href="#pgs">📋 My PGs</a>
<a href="#rooms">🛏 Rooms</a>
<a href="#bookings">📅 Bookings</a>
<a href="owner_dashboard.php">🏠 Owner Dashboard</a>
</div>

<!-- MAIN -->
<div class="main">

<!-- SUMMARY -->
<div class="summary">
<div class="card orange">PGs <span><?php echo $totalPG; ?></span></div>
<div class="card blue">Rooms <span><?php echo $totalRooms; ?></span></div>
<div class="card green">Available <span><?php echo $available; ?></span></div>
<div class="card red">Booked <span><?php echo $booked; ?></span></div>
</div>

<br>
<div id="pgs"></div>

<button class="btn btn-success" data-bs-toggle="modal" data-bs-target="#addPG">
+ Add PG
</button>
<br><br>

<form method="GET" class="d-flex mb-3" style="max-width:400px;">
    <input 
        type="text" 
        name="search" 
        class="form-control me-2" 
        placeholder="Search PG by name or location..."
        value="<?php echo isset($_GET['search']) ? htmlspecialchars($_GET['search']) : ''; ?>"
    >
    <button class="btn btn-primary">Search</button>
</form>
<?php if($pgs->num_rows == 0): ?>
    <div class="alert alert-warning mt-3">
        No PG found
    </div>
<?php endif; ?>
<!-- PG LOOP -->
<?php while($pg = $pgs->fetch_assoc()): ?>

<div class="pg-card">

<div class="d-flex justify-content-between">
<div>
<h5><?php echo htmlspecialchars($pg['pg_name']); ?></h5>
<p class="text-muted"><?php echo htmlspecialchars($pg['location']); ?></p>
</div>

<div>
<a href="add_rooms.php?pg_id=<?php echo $pg['id']; ?>" class="btn btn-primary btn-sm">+ Room</a>
<a href="pg_details.php?pg_id=<?php echo $pg['id']; ?>" 
class="btn btn-info btn-sm">
View Details
</a>
<a href="edit_pg.php?id=<?php echo $pg['id']; ?>" 
class="btn btn-warning btn-sm">
Edit
</a>

<a href="?delete_pg=<?php echo $pg['id']; ?>" class="btn btn-danger btn-sm">Delete</a>
</div>
</div>

<!-- ROOMS -->
<div class="row mt-3" id="rooms">
<?php
$rooms = $conn->query("SELECT * FROM rooms WHERE pg_id=".$pg['id']);
while($room = $rooms->fetch_assoc()):
?>
<div class="col-md-3">
<div class="room-card">

<?php if(!empty($room['image'])): ?>
<img src="uploads/<?php echo $room['image']; ?>" class="room-img">
<?php else: ?>
<img src="https://via.placeholder.com/150" class="room-img">
<?php endif; ?>

<b><?php echo $room['room_name']; ?></b><br>
Floor: <?php echo $room['floor']; ?><br>
<?php echo $room['facilities']; ?><br>
Status: <?php echo $room['status']; ?>

</div>
</div>
<?php endwhile; ?>
</div>

</div>

<?php endwhile; ?>

<!-- BOOKINGS -->
<div class="table-box" id="bookings">
<h5>Bookings</h5>

<table class="table">
<tr>
<th>User</th>
<th>Room</th>
<th>Status</th>
<th>Action</th>
</tr>

<?php while($b = $bookings->fetch_assoc()): ?>
<tr>
<td><?php echo $b['guest_name']; ?></td>
<td><?php echo $b['room_name']; ?></td>
<td><?php echo $b['status']; ?></td>

<td>
<?php if($b['status']=="Pending"){ ?>
<a href="approve.php?id=<?php echo $b['id']; ?>" 
class="btn btn-success btn-sm">
Approve
</a>
<?php } else { ?>
Approved
<?php } ?>
</td>

</tr>
<?php endwhile; ?>

</table>
</div>

<!-- ADD PG MODAL -->
<div class="modal fade" id="addPG">
<div class="modal-dialog modal-lg">
<div class="modal-content">
<div class="modal-header bg-primary text-white">
<h5 class="modal-title">Add PG</h5>
<button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
</div>
<form method="post" enctype="multipart/form-data">
<div class="modal-body">

<!-- Basic Details -->
<div class="mb-3">
<label class="form-label fw-bold">Basic Details</label>
<input name="pg_name" class="form-control mb-2" placeholder="PG Name" required>
<input name="location" class="form-control mb-2" placeholder="Location" required>
<input name="address" class="form-control mb-2" placeholder="Address" required>
<div class="mb-2">
<label class="form-label">Gender Allowed</label>
<div>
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


<!-- Pricing -->
<div class="mb-3">
<label class="form-label fw-bold">Pricing</label>
<div class="row">
<div class="col-md-4"><input name="rent" type="number" step="0.01" class="form-control" placeholder="Rent (₹)" required></div>
<div class="col-md-4"><input name="price_per_bed" type="number" step="0.01" class="form-control" placeholder="Price per Bed (₹)" required></div>
<div class="col-md-4"><input name="deposit" type="number" step="0.01" class="form-control" placeholder="Deposit (₹)" required></div>
</div>
<div class="mt-2"><select name="electricity" class="form-select"><option value="Included">Electricity - Included</option><option value="Extra">Electricity - Extra</option></select></div>
</div>

<!-- Room Summary -->
<div class="mb-3">
<label class="form-label fw-bold">Room Summary</label>
<div class="row">
<div class="col-md-4"><input name="total_rooms" type="number" min="0" class="form-control" placeholder="Total Rooms" required></div>
<div class="col-md-4"><input name="total_beds" type="number" min="0" class="form-control" placeholder="Total Beds" required></div>
<div class="col-md-4"><input name="available_beds" type="number" min="0" class="form-control" placeholder="Available Beds" required></div>
</div>
</div>

<!-- Facilities -->
<div class="mb-3">
<label class="form-label fw-bold">Facilities</label>
<div class="row">
<div class="col-6 col-md-4"><label class="form-check"><input class="form-check-input" type="checkbox" name="facilities[]" value="WiFi"><span class="form-check-label"> WiFi</span></label></div>
<div class="col-6 col-md-4"><label class="form-check"><input class="form-check-input" type="checkbox" name="facilities[]" value="Food"><span class="form-check-label"> Food</span></label></div>
<div class="col-6 col-md-4"><label class="form-check"><input class="form-check-input" type="checkbox" name="facilities[]" value="Parking"><span class="form-check-label"> Parking</span></label></div>
<div class="col-6 col-md-4"><label class="form-check"><input class="form-check-input" type="checkbox" name="facilities[]" value="Laundry"><span class="form-check-label"> Laundry</span></label></div>
<div class="col-6 col-md-4"><label class="form-check"><input class="form-check-input" type="checkbox" name="facilities[]" value="CCTV"><span class="form-check-label"> CCTV</span></label></div>
<div class="col-6 col-md-4"><label class="form-check"><input class="form-check-input" type="checkbox" name="facilities[]" value="Power Backup"><span class="form-check-label"> Power Backup</span></label></div>
<div class="col-6 col-md-4"><label class="form-check"><input class="form-check-input" type="checkbox" name="facilities[]" value="Water"><span class="form-check-label"> Water</span></label></div>
</div>
</div>

<!-- Images -->
<div class="mb-3">
<label class="form-label fw-bold">Upload Images</label>
<input type="file" name="pg_images[]" class="form-control" accept="image/*" multiple>
</div>

</div>
<div class="modal-footer">
<button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
<button name="add_pg" class="btn btn-success">Add PG</button>
</div>
</form>
</div>
</div>
</div>

<!-- EDIT PG MODAL -->
<div class="modal fade" id="editModal">
<div class="modal-dialog">
<div class="modal-content">
<form method="post">
<div class="modal-body">

<input type="hidden" name="pg_id" id="pg_id">

<input name="pg_name" id="pg_name" class="form-control mb-2">
<input name="location" id="pg_location" class="form-control mb-2">
<input name="address" id="pg_address" class="form-control mb-2">

<button name="update_pg" class="btn btn-warning w-100">Update</button>

</div>
</form>
</div>
</div>
</div>

<!-- EDIT ROOM MODAL -->
<div class="modal fade" id="editRoomModal">
<div class="modal-dialog">
<div class="modal-content">
<form method="post">
<div class="modal-body">

<input type="hidden" name="room_id" id="room_id">

<input name="room_name" id="room_name" class="form-control mb-2">
<input name="floor" id="room_floor" class="form-control mb-2">
<textarea name="facilities" id="room_fac" class="form-control mb-2"></textarea>

<button name="update_room" class="btn btn-success w-100">Update Room</button>

</div>
</form>
</div>
</div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script>
function editPG(pg){
  document.getElementById("pg_id").value = pg.id;
  document.getElementById("pg_name").value = pg.pg_name;
  document.getElementById("pg_location").value = pg.location;
  document.getElementById("pg_address").value = pg.address;

  new bootstrap.Modal(document.getElementById('editModal')).show();
}

function editRoom(id,name,floor,fac){
  document.getElementById("room_id").value = id;
  document.getElementById("room_name").value = name;
  document.getElementById("room_floor").value = floor;

  // convert string to array
  let facilities = fac ? fac.split(", ") : [];

  // uncheck all first
  document.querySelectorAll("input[name='facilities[]']").forEach(cb => {
    cb.checked = false;
  });

  // check selected ones
  document.querySelectorAll("input[name='facilities[]']").forEach(cb => {
    if(facilities.includes(cb.value)){
      cb.checked = true;
    }
  });

  new bootstrap.Modal(document.getElementById('editRoomModal')).show();
}
</script>

</body>
</html>