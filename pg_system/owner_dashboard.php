<?php
session_start();
$conn = new mysqli("localhost","root","","pg_system");
if($conn->connect_error) die("DB Error");

// AUTH
if(!isset($_SESSION['owner'])){
    header("Location: owner_login.php");
    exit();
}

$email = $_SESSION['owner'];
$res = $conn->query("SELECT id FROM owners WHERE email='" . $conn->real_escape_string($email) . "'");
$owner = $res->fetch_assoc();
$owner_id = $owner['id'];

// ADD PG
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
    $stmt->bind_param("isssssdddsiiiss", $owner_id, $name, $loc, $addr, $gender_allowed, $description, $rent, $price_per_bed, $deposit, $electricity, $total_rooms, $total_beds, $available_beds, $facilities_text, $pg_images_text);
    $stmt->execute();
    header("Location: owner_dashboard.php");
    exit();
}

// DELETE PG
if(isset($_GET['delete_pg'])){
    $id = (int)$_GET['delete_pg'];
    $conn->query("DELETE FROM pg_listings WHERE id=$id AND owner_id=$owner_id");
    header("Location: owner_dashboard.php");
    exit();
}

$roomTab = $_GET['room_tab'] ?? 'All';
$bookingTab = $_GET['booking_tab'] ?? 'All';
$validRoomTabs = ['All','Available','Booked'];
$validBookingTabs = ['All','Pending','Accepted','Rejected'];
if(!in_array($roomTab, $validRoomTabs)) $roomTab = 'All';
if(!in_array($bookingTab, $validBookingTabs)) $bookingTab = 'All';

$roomFilter = '';
if($roomTab !== 'All'){
    $roomFilter = "AND LOWER(r.status)='" . strtolower($roomTab) . "'";
}
$bookingFilter = '';
if($bookingTab !== 'All'){
    $bookingFilter = "AND b.status='" . $conn->real_escape_string($bookingTab) . "'";
}

$pgStmt = $conn->prepare("SELECT * FROM pg_listings WHERE owner_id=? ORDER BY id DESC");
$pgStmt->bind_param('i', $owner_id);
$pgStmt->execute();
$pgResult = $pgStmt->get_result();
$pgs = $pgResult->fetch_all(MYSQLI_ASSOC);

$totalPG = count($pgs);
$totalRooms = $conn->query("SELECT COUNT(*) AS cnt FROM rooms r JOIN pg_listings p ON r.pg_id=p.id WHERE p.owner_id=$owner_id")->fetch_assoc()['cnt'];
$availableRooms = $conn->query("SELECT COUNT(*) AS cnt FROM rooms r JOIN pg_listings p ON r.pg_id=p.id WHERE p.owner_id=$owner_id AND LOWER(r.status)='available'")->fetch_assoc()['cnt'];
$bookedRooms = $conn->query("SELECT COUNT(*) AS cnt FROM rooms r JOIN pg_listings p ON r.pg_id=p.id WHERE p.owner_id=$owner_id AND LOWER(r.status)='booked'")->fetch_assoc()['cnt'];
$bookingStats = $conn->query("SELECT
    SUM(CASE WHEN b.status='Pending' THEN 1 ELSE 0 END) AS pending,
    SUM(CASE WHEN b.status IN ('Accepted','Confirmed') THEN 1 ELSE 0 END) AS accepted,
    SUM(CASE WHEN b.status='Rejected' THEN 1 ELSE 0 END) AS rejected
  FROM bookings b
  JOIN rooms r ON b.room_id=r.id
  JOIN pg_listings p ON r.pg_id=p.id
  WHERE p.owner_id=$owner_id")->fetch_assoc();

$currentMonth = date('Y-m');
$monthlyEarnings = $conn->query("SELECT COALESCE(SUM(r.price),0) AS total FROM bookings b JOIN rooms r ON b.room_id=r.id JOIN pg_listings p ON r.pg_id=p.id WHERE p.owner_id=$owner_id AND b.status IN ('Accepted','Confirmed') AND DATE_FORMAT(b.date,'%Y-%m')='$currentMonth'")->fetch_assoc()['total'];
$totalRevenue = $conn->query("SELECT COALESCE(SUM(r.price),0) AS total FROM bookings b JOIN rooms r ON b.room_id=r.id JOIN pg_listings p ON r.pg_id=p.id WHERE p.owner_id=$owner_id AND b.status IN ('Accepted','Confirmed')")->fetch_assoc()['total'];

$roomResult = $conn->query("SELECT r.*, p.pg_name FROM rooms r JOIN pg_listings p ON r.pg_id=p.id WHERE p.owner_id=$owner_id $roomFilter ORDER BY r.id DESC");
$roomRows = $roomResult ? $roomResult->fetch_all(MYSQLI_ASSOC) : [];
$bookingResult = $conn->query("SELECT b.*, r.room_name, r.price, p.pg_name, p.id AS pg_id FROM bookings b JOIN rooms r ON b.room_id=r.id JOIN pg_listings p ON r.pg_id=p.id WHERE p.owner_id=$owner_id $bookingFilter ORDER BY b.date DESC LIMIT 12");
$bookingRows = $bookingResult ? $bookingResult->fetch_all(MYSQLI_ASSOC) : [];

function statusClass($status){
    $status = strtolower($status);
    if($status === 'pending') return 'status-pending';
    if(in_array($status, ['accepted','confirmed'])) return 'status-accepted';
    if($status === 'rejected') return 'status-rejected';
    return 'status-pending';
}

function roomStatusClass($status){
    return strtolower($status) === 'available' ? 'status-available' : 'status-booked';
}
?>

<!DOCTYPE html>
<html>
<head>
<title>Owner Dashboard</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<style>
:root{--bg:#eef4fb;--panel:#ffffff;--surface:#f8fbff;--text:#111827;--muted:#64748b;--border:#e2e8f0;--primary:#2563eb;--success:#16a34a;}
body{margin:0;font-family:'Inter',sans-serif;background:var(--bg);color:var(--text);}
.header{height:70px;background:linear-gradient(90deg,#2f80ed,#56ccf2);color:#fff;display:flex;align-items:center;justify-content:space-between;padding:0 28px;position:fixed;width:100%;top:0;z-index:1000;box-shadow:0 12px 24px rgba(15,23,42,.12);}
.header .brand{font-weight:700;letter-spacing:.5px;}
.header .header-actions{display:flex;align-items:center;gap:14px;}
.sidebar{position:fixed;top:70px;left:0;width:240px;height:calc(100vh - 70px);background:#172a4d;padding-top:18px;box-shadow:2px 0 20px rgba(15,23,42,.08);}
.sidebar a{display:flex;align-items:center;gap:12px;padding:14px 22px;color:#cbd5e1;text-decoration:none;font-weight:600;border-radius:12px;margin:0 12px 8px;}
.sidebar a.active, .sidebar a:hover{background:#2563eb;color:#fff;}
.sidebar a.disabled{opacity:.55;pointer-events:none;}
.main{margin-left:240px;padding:100px 28px 32px;}
.section-card{background:#fff;border-radius:16px;border:1px solid rgba(15,23,42,.06);box-shadow:0 20px 40px rgba(15,23,42,.06);padding:24px;margin-bottom:24px;}
.section-header{display:flex;align-items:center;justify-content:space-between;gap:16px;margin-bottom:22px;}
.section-header h2{font-size:1.25rem;margin:0;}
.summary-grid{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:18px;margin-bottom:24px;}
.summary-card{border-radius:16px;color:#fff;padding:22px 20px;display:flex;justify-content:space-between;align-items:center;box-shadow:0 18px 36px rgba(15,23,42,.08);}
.summary-card .info{display:flex;flex-direction:column;gap:6px;}
.summary-card .info span{font-size:.9rem;opacity:.82;}
.summary-card .value{font-size:1.85rem;font-weight:700;}
.summary-orange{background:#f59e0b;}
.summary-blue{background:#2563eb;}
.summary-green{background:#16a34a;}
.summary-red{background:#dc2626;}
.summary-dark{background:#0f766e;}
.pg-list{display:flex;flex-direction:column;gap:18px;}
.pg-card{display:grid;grid-template-columns:280px 1fr 180px;gap:18px;padding:22px;border-radius:16px;background:#fff;box-shadow:0 18px 36px rgba(15,23,42,.06);align-items:center;}
.pg-card .image-block{border-radius:16px;overflow:hidden;height:220px;background:#f1f5f9;background-size:cover;background-position:center;}
.pg-card .content{display:flex;flex-direction:column;gap:12px;}
.pg-card .content h3{margin:0;font-size:1.25rem;}
.pg-card .content p{margin:0;color:#475569;line-height:1.6;}
.pg-card .badges{display:flex;flex-wrap:wrap;gap:10px;}
.pg-card .badge-status{padding:8px 12px;border-radius:999px;font-weight:700;font-size:.82rem;}
.badge-available{background:#dcfce7;color:#166534;}
.badge-full{background:#fee2e2;color:#991b1b;}
.pg-card .actions{display:flex;flex-direction:column;gap:10px;}
.pg-card .actions .btn{width:100%;border-radius:12px;}
.card-panel{background:#fff;border-radius:16px;border:1px solid rgba(15,23,42,.06);box-shadow:0 20px 40px rgba(15,23,42,.06);padding:22px;margin-bottom:24px;}
.card-panel h5{margin-top:0;margin-bottom:18px;font-size:1.05rem;font-weight:700;}
.tab-list{display:flex;gap:10px;flex-wrap:wrap;margin-bottom:18px;}
.tab-list a{padding:10px 16px;border-radius:12px;background:#f1f5f9;color:#475569;text-decoration:none;font-size:.95rem;font-weight:600;}
.tab-list a.active{background:#2563eb;color:#fff;}
.table-responsive{overflow-x:auto;}
.table-custom{min-width:700px;width:100%;}
.table-custom th{color:#64748b;font-weight:700;font-size:.87rem;border-bottom:1px solid rgba(15,23,42,.08);}
.table-custom td{vertical-align:middle;border-top:none;padding:.95rem .75rem;}
.status-pill{display:inline-flex;align-items:center;gap:8px;padding:.55rem .85rem;border-radius:999px;font-weight:700;font-size:.82rem;}
.status-pending{background:#fef3c7;color:#92400e;}
.status-accepted{background:#dcfce7;color:#166534;}
.status-rejected{background:#fee2e2;color:#991b1b;}
.status-available{background:#dcfce7;color:#166534;}
.status-booked{background:#fee2e2;color:#991b1b;}
.btn-pill{border-radius:999px;padding:.7rem 1.15rem;}
.earnings-list{display:grid;gap:14px;}
.earnings-item{display:flex;justify-content:space-between;align-items:center;padding:16px 18px;border-radius:14px;background:#f8fafc;border:1px solid rgba(15,23,42,.06);}
.earnings-item strong{font-size:1rem;}
.earnings-item span{font-size:1.1rem;font-weight:700;}
@media(max-width:1320px){.summary-grid{grid-template-columns:repeat(2,minmax(0,1fr));}}
@media(max-width:992px){.main{margin-left:0;padding-top:120px;} .sidebar{position:relative;width:100%;height:auto;top:0;} .header{flex-wrap:wrap;height:auto;padding:18px;justify-content:center;} .pg-card{grid-template-columns:1fr;}.sidebar a{margin:0 12px 8px;}}
@media(max-width:768px){.summary-grid{grid-template-columns:1fr;}.header{padding:18px 16px;}.main{padding:120px 16px 24px;}}
</style>
</head>
<body>
<div class="header">
  <div class="brand"><i class="fas fa-layer-group"></i> Owner Dashboard</div>
  <div class="header-actions">
    <span>Welcome Owner</span>
    <button class="btn btn-sm btn-light btn-pill"><i class="fas fa-bell"></i></button>
    <a href="logout.php" class="btn btn-sm btn-danger btn-pill">Logout</a>
  </div>
</div>

<div class="sidebar">
  <a href="owner_dashboard.php" class="active"><i class="fas fa-chart-line"></i> Dashboard</a>
  <a href="pg_management.php"><i class="fas fa-building"></i> My PGs</a>
  <a href="pg_management.php"><i class="fas fa-bed"></i> Rooms</a>
  <a href="#bookings"><i class="fas fa-calendar-check"></i> Bookings</a>
  <!--<a href="#" class="disabled"><i class="fas fa-file-alt"></i> Reports</a>--!>
</div>

<div class="main">
  <div class="summary-grid">
    <div class="summary-card summary-orange">
      <div class="info"><span><i class="fas fa-building"></i> Total PGs</span><div class="value"><?php echo $totalPG; ?></div></div>
      <i class="fas fa-building fa-2x"></i>
    </div>
    <div class="summary-card summary-blue">
      <div class="info"><span><i class="fas fa-bed"></i> Total Rooms</span><div class="value"><?php echo $totalRooms; ?></div></div>
      <i class="fas fa-bed fa-2x"></i>
    </div>
    <div class="summary-card summary-green">
      <div class="info"><span><i class="fas fa-check-circle"></i> Available Rooms</span><div class="value"><?php echo $availableRooms; ?></div></div>
      <i class="fas fa-check-circle fa-2x"></i>
    </div>
    <div class="summary-card summary-red">
      <div class="info"><span><i class="fas fa-ban"></i> Booked Rooms</span><div class="value"><?php echo $bookedRooms; ?></div></div>
      <i class="fas fa-ban fa-2x"></i>
    </div>
    <div class="summary-card summary-dark">
      <div class="info"><span><i class="fas fa-wallet"></i> Monthly Earnings</span><div class="value">₹ <?php echo number_format($monthlyEarnings); ?></div></div>
      <i class="fas fa-wallet fa-2x"></i>
    </div>
  </div>

  <div class="section-card">
    <div class="section-header">
      <div>
        <h2>PG Listings</h2>
        <p class="text-muted">Active properties added by the owner with current status and actions.</p>
      </div>
      <div>
        <button class="btn btn-success btn-pill" data-bs-toggle="modal" data-bs-target="#addPG"><i class="fas fa-plus"></i> Add New PG</button>
      </div>
    </div>

    <div class="pg-list">
      <?php if(empty($pgs)): ?>
        <div class="pg-card"><p class="text-muted mb-0">No PG listings available. Use the Add New PG button to create your first listing.</p></div>
      <?php endif; ?>
      <?php foreach($pgs as $pg): ?>
        <?php
          $image = 'https://via.placeholder.com/420x280?text=No+Image';
          if(!empty($pg['pg_images'])){
            $images = array_filter(array_map('trim', explode(',', $pg['pg_images'])));
            if(count($images)){
              $image = 'uploads/' . $images[0];
            }
          } elseif(!empty($pg['pg_image'])){
            $image = 'uploads/' . $pg['pg_image'];
          }
          $status = intval($pg['available_beds']) > 0 ? 'Available' : 'Full';
          $statusClass = intval($pg['available_beds']) > 0 ? 'badge-available' : 'badge-full';
        ?>
        <div class="pg-card">
          <div class="image-block" style="background-image:url('<?php echo htmlspecialchars($image); ?>');"></div>
          <div class="content">
            <h3><?php echo htmlspecialchars($pg['pg_name']); ?></h3>
            <p><i class="fas fa-map-marker-alt"></i> <?php echo htmlspecialchars($pg['location']); ?></p>
            <p class="text-muted">₹ <?php echo number_format($pg['rent']); ?> / month</p>
            <div class="badges">
              <span class="badge-status <?php echo $statusClass; ?>"><?php echo $status; ?></span>
              <span class="badge-status" style="background:#eef2eff;color:#1d4ed8;">Beds: <?php echo intval($pg['total_beds']); ?></span>
              <span class="badge-status" style="background:#f0fdf4;color:#166534;">Avail: <?php echo intval($pg['available_beds']); ?></span>
            </div>
          </div>
          <div class="actions">
            <a href="add_rooms.php?pg_id=<?php echo $pg['id']; ?>" class="btn btn-secondary btn-sm">Add Room</a>
            <a href="pg_details.php?id=<?php echo $pg['id']; ?>" class="btn btn-primary btn-sm">View Details</a>
            <a href="edit_pg.php?id=<?php echo $pg['id']; ?>" class="btn btn-warning btn-sm text-dark">Edit</a>
            <a href="owner_dashboard.php?delete_pg=<?php echo $pg['id']; ?>" class="btn btn-danger btn-sm" onclick="return confirm('Delete this PG?')">Delete</a>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>

  <div class="row gx-4">
    <div class="col-xl-7">
      <div class="card-panel" id = "bookings">
        <div class="section-header">
          <h2>Room Management</h2>
          <div class="tab-list">
            <?php foreach($validRoomTabs as $tab): ?>
              <a href="?room_tab=<?php echo $tab; ?>&booking_tab=<?php echo $bookingTab; ?>" class="<?php echo $tab === $roomTab ? 'active' : ''; ?>"><?php echo $tab; ?></a>
            <?php endforeach; ?>
          </div>
        </div>
        <div class="table-responsive">
          <table class="table table-borderless table-custom">
            <thead>
              <tr>
                <th>User</th>
                <th>Room No</th>
                <th>Price</th>
                <th>Status</th>
                <th class="text-end">Action</th>
              </tr>
            </thead>
            <tbody>
              <?php if(count($roomRows)): ?>
                <?php foreach($roomRows as $room): ?>
                  <tr>
                    <td><?php echo htmlspecialchars($room['pg_name']); ?></td>
                    <td><?php echo htmlspecialchars($room['room_name']); ?></td>
                    <td>₹ <?php echo number_format($room['price']); ?></td>
                    <td><span class="status-pill <?php echo roomStatusClass($room['status']); ?>"><?php echo ucfirst(strtolower($room['status'])); ?></span></td>
                    <td class="text-end"><a href="edit_room.php?id=<?php echo $room['id']; ?>" class="btn btn-sm btn-outline-primary">Manage</a></td>
                  </tr>
                <?php endforeach; ?>
              <?php else: ?>
                <tr><td colspan="5" class="text-center text-muted py-4">No room entries found.</td></tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>

      <div class="card-panel">
        <div class="section-header">
          <h2>Bookings</h2>
          <div class="tab-list">
            <?php foreach($validBookingTabs as $tab): ?>
              <a href="?booking_tab=<?php echo $tab; ?>&room_tab=<?php echo $roomTab; ?>" class="<?php echo $tab === $bookingTab ? 'active' : ''; ?>"><?php echo $tab; ?></a>
            <?php endforeach; ?>
          </div>
        </div>
        <div class="table-responsive">
          <table class="table table-borderless table-custom">
            <thead>
              <tr>
                <th>User</th>
                <th>Room</th>
                <th>Booking Date</th>
                <th>Status</th>
                <th class="text-end">Action</th>
              </tr>
            </thead>
            <tbody>
			
              <?php if(count($bookingRows)): ?>
                <?php foreach($bookingRows as $booking): ?>
                  <tr>
                    <td><?php echo htmlspecialchars($booking['guest_name']); ?></td>
                    <td><?php echo htmlspecialchars($booking['room_name']); ?></td>
                    <td><?php echo date('d M Y', strtotime($booking['date'])); ?></td>
                    <td><span class="status-pill <?php echo statusClass($booking['status']); ?>"><?php echo htmlspecialchars($booking['status']); ?></span></td>
                    <td class="text-end">

<?php if($booking['status']=="Pending"){ ?>

<a href="approve.php?id=<?php echo $booking['id']; ?>" 
class="btn btn-success btn-sm">
Approve
</a>

<a href="reject.php?id=<?php echo $booking['id']; ?>" 
class="btn btn-danger btn-sm">
Reject
</a>

<?php } else { ?>

<a href="pg_details.php?id=<?php echo intval($booking['pg_id']); ?>" 
class="btn btn-sm btn-outline-primary">
View
</a>

<?php } ?>

</td>
				  </tr>
                <?php endforeach; ?>
              <?php else: ?>
                <tr><td colspan="5" class="text-center text-muted py-4">No bookings available yet.</td></tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <div class="col-xl-5">
      <div class="card-panel">
        <h5>Earnings</h5>
        <div class="earnings-list" style="margin-top:18px;">
          <div class="earnings-item"><strong>Monthly Earnings</strong><span>₹ <?php echo number_format($monthlyEarnings); ?></span></div>
          <div class="earnings-item"><strong>Total Revenue</strong><span>₹ <?php echo number_format($totalRevenue); ?></span></div>
          <div class="earnings-item"><strong>Pending Requests</strong><span><?php echo intval($bookingStats['pending']); ?></span></div>
          <div class="earnings-item"><strong>Accepted</strong><span><?php echo intval($bookingStats['accepted']); ?></span></div>
          <div class="earnings-item"><strong>Rejected</strong><span><?php echo intval($bookingStats['rejected']); ?></span></div>
        <!--</div>
        <a href="#" class="btn btn-primary btn-pill mt-4 w-100">View Reports</a>
      </div>--!>
    </div>
  </div>
</div>

<div class="modal fade" id="addPG" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header bg-primary text-white">
        <h5 class="modal-title">Add PG</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <form method="post" enctype="multipart/form-data">
        <div class="modal-body">
          <div class="row g-3">
            <div class="col-md-6"><input name="pg_name" class="form-control" placeholder="PG Name" required></div>
            <div class="col-md-6"><input name="location" class="form-control" placeholder="Location" required></div>
            <div class="col-12"><input name="address" class="form-control" placeholder="Address" required></div>
            <div class="col-12"><textarea name="description" class="form-control" rows="3" placeholder="Description"></textarea></div>
            <div class="col-md-4"><input name="rent" type="number" step="0.01" class="form-control" placeholder="Rent (₹)" required></div>
            <div class="col-md-4"><input name="price_per_bed" type="number" step="0.01" class="form-control" placeholder="Price per Bed (₹)" required></div>
            <div class="col-md-4"><input name="deposit" type="number" step="0.01" class="form-control" placeholder="Deposit (₹)" required></div>
            <div class="col-md-4">
              <select name="electricity" class="form-select">
                <option value="Included">Electricity - Included</option>
                <option value="Extra">Electricity - Extra</option>
              </select>
            </div>
            <div class="col-md-4"><input name="total_rooms" type="number" min="0" class="form-control" placeholder="Total Rooms" required></div>
            <div class="col-md-4"><input name="total_beds" type="number" min="0" class="form-control" placeholder="Total Beds" required></div>
            <div class="col-md-4"><input name="available_beds" type="number" min="0" class="form-control" placeholder="Available Beds" required></div>
            <div class="col-12">
              <label class="form-label">Facilities</label>
              <div class="row g-2">
                <?php $facilityOptions = ['WiFi','Food','Parking','Laundry','CCTV','Power Backup','Water']; foreach($facilityOptions as $facility): ?>
                  <div class="col-6 col-md-3"><label class="form-check"><input class="form-check-input" type="checkbox" name="facilities[]" value="<?php echo $facility; ?>"><span class="form-check-label"> <?php echo $facility; ?></span></label></div>
                <?php endforeach; ?>
              </div>
            </div>
            <div class="col-12"><input type="file" name="pg_images[]" class="form-control" accept="image/*" multiple></div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" name="add_pg" class="btn btn-success">Add PG</button>
        </div>
      </form>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
