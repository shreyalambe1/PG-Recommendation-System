<?php
session_start();
require "db.php";

if(!isset($_SESSION['guest'])){
    header("Location: guest_login.php");
    exit();
}

$pg_id = intval($_GET['pg_id'] ?? 0);
$pg = $conn->query("SELECT * FROM pg_listings WHERE id=$pg_id")->fetch_assoc();
if(!$pg){
    header("Location: guest_dashboard.php");
    exit();
}

$guest = null;
$guestTableExists = $conn->query("SHOW TABLES LIKE 'guests'") && $conn->query("SHOW TABLES LIKE 'guests'")->num_rows > 0;
if($guestTableExists){
    $guest = $conn->query("SELECT * FROM guests WHERE email='".$conn->real_escape_string($_SESSION['guest'])."'")->fetch_assoc();
}

$rooms = [];
$roomRes = $conn->query("SELECT * FROM rooms WHERE pg_id=$pg_id ORDER BY beds ASC");
while($row = $roomRes->fetch_assoc()){
    $rooms[] = $row;
}

$gallery = [];
if(!empty($pg['pg_images'])){
    $gallery = array_filter(array_map('trim', explode(',', $pg['pg_images'])));
}

$facilities = [];
if(!empty($pg['facilities'])){
    $facilities = array_filter(array_map('trim', explode(',', $pg['facilities'])));
}

$availableBeds = $conn->query("SELECT SUM(available_beds) as t FROM rooms WHERE pg_id=$pg_id AND status='Available' AND available_beds > 0")->fetch_assoc()['t'];

$firstAvailableRoom = $conn->query("SELECT id FROM rooms WHERE pg_id=$pg_id AND status='Available' AND available_beds > 0 ORDER BY id LIMIT 1")->fetch_assoc();
?>

<!DOCTYPE html>
<html>
<head>
<title>PG Details</title>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<style>
:root{--bg:#eef2f7;--surface:#ffffff;--surface2:#f8fafc;--text:#0f172a;--muted:#475569;--primary:#2563eb;--success:#16a34a;}
body{margin:0;font-family:'Inter',sans-serif;background:var(--bg);color:var(--text);}
.page{padding:28px 32px;}
.topbar{display:flex;justify-content:space-between;align-items:center;gap:16px;flex-wrap:wrap;margin-bottom:24px;}
.topbar a{color:var(--text);text-decoration:none;font-weight:600;}
.content{display:grid;grid-template-columns:2fr 1fr;gap:24px;}
.card{background:var(--surface);border-radius:28px;box-shadow:0 30px 80px rgba(15,23,42,.08);padding:26px;}
.hero{display:grid;grid-template-columns:1.35fr .65fr;gap:24px;align-items:start;margin-bottom:24px;}
.hero-img{border-radius:28px;overflow:hidden;min-height:360px;position:relative;background:#cbd5e1;background-size:cover;background-position:center;}
.hero-list{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px;margin-top:16px;}
.hero-list img{width:100%;border-radius:18px;height:100px;object-fit:cover;}
.badge-pill{display:inline-flex;align-items:center;gap:8px;padding:10px 14px;border-radius:999px;background:rgba(37,99,235,.12);color:var(--primary);font-weight:600;font-size:.9rem;}
.row-info{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px;margin-top:20px;}
.row-info .info-box{background:var(--surface2);border-radius:18px;padding:16px;}
.row-info .info-box h6{margin:0 0 8px;font-size:.95rem;color:var(--muted);} 
.section{margin-top:24px;}
.section h4{margin-bottom:18px;font-size:1.1rem;}
.features{display:grid;grid-template-columns:1fr 1fr;gap:12px;}
.feature-item{display:flex;align-items:center;gap:12px;background:var(--surface2);border-radius:16px;padding:14px;color:var(--text);}
.feature-item i{color:var(--primary);font-size:1rem;}
.table-wrap{overflow-x:auto;}
.room-table{width:100%;border-collapse:separate;border-spacing:0 10px;}
.room-table th, .room-table td{padding:14px 16px;text-align:left;}
.room-table th{color:var(--muted);font-size:.9rem;}
.room-table tr{background:var(--surface2);border-radius:16px;}
.room-table td{vertical-align:middle;}
.status-pill{padding:8px 12px;border-radius:999px;font-size:.82rem;font-weight:700;display:inline-flex;align-items:center;}
.status-green{background:rgba(22,163,74,.12);color:var(--success);}
.status-blue{background:rgba(37,99,235,.12);color:var(--primary);}
.book-card{background:var(--surface);border-radius:28px;padding:24px;position:sticky;top:24px;}
.book-card h4{margin-bottom:18px;}
.book-card .feature-list{display:grid;gap:12px;}
.book-card .feature-list .item{display:flex;align-items:center;gap:10px;color:var(--text);}
.book-card .item i{color:var(--primary);}
.book-btn{width:100%;padding:14px 16px;border:none;border-radius:18px;background:var(--primary);color:#fff;font-weight:700;}
@media(max-width:1100px){.content,.hero{grid-template-columns:1fr;}.hero-img{min-height:260px;}} 
</style>
</head>
<body>
<div class="page">
  <div class="topbar">
    <div><a href="guest_dashboard.php">← Back to Search</a></div>
    <div><span style="color:var(--muted);">Welcome, <?php echo htmlspecialchars($guest['name'] ?? 'Guest'); ?></span></div>
  </div>

  <div class="hero">
    <div class="hero-img" style="background-image:url('<?php echo count($gallery) ? 'uploads/'.htmlspecialchars($gallery[0]) : 'https://via.placeholder.com/860x520?text=PG+Image'; ?>');"></div>
    <div class="card">
      <div style="display:flex;justify-content:space-between;align-items:start;gap:12px;">
        <div>
          <h2 style="margin:0;"><?php echo htmlspecialchars($pg['pg_name']); ?></h2>
          <p style="margin:.5rem 0;color:var(--muted);"><?php echo htmlspecialchars($pg['location']); ?></p>
        </div>
        <div style="text-align:right;"><span class="badge-pill">Available</span></div>
      </div>
      <div style="margin-top:18px;">
        <div style="font-size:1.3rem;font-weight:700;">₹ <?php echo number_format($pg['rent']); ?> - ₹ <?php echo number_format($pg['price_per_bed'] * 3); ?></div>
        <div style="color:var(--muted);margin-top:6px;">/ month</div>
      </div>
      <div class="row-info">
        <div class="info-box"><h6>Food</h6><strong><?php echo in_array('Food Included',$facilities) ? 'Included' : 'Not Included'; ?></strong></div>
        <div class="info-box"><h6>Free Wi-Fi</h6><strong><?php echo in_array('WiFi',$facilities) ? 'Yes' : 'No'; ?></strong></div>
        <div class="info-box"><h6>AC Rooms</h6><strong><?php echo in_array('AC',$facilities) ? 'Yes' : 'No'; ?></strong></div>
      </div>
      <div class="row-info" style="margin-top:12px;">
        <div class="info-box"><h6>Laundry</h6><strong><?php echo in_array('Laundry',$facilities) ? 'Yes' : 'No'; ?></strong></div>
        <div class="info-box"><h6>Security Guard</h6><strong><?php echo in_array('Security Guard',$facilities) ? 'Yes' : 'No'; ?></strong></div>
        <div class="info-box"><h6>Parking</h6><strong><?php echo in_array('Parking',$facilities) ? 'Yes' : 'No'; ?></strong></div>
      </div>
      <div style="margin-top:22px;display:flex;gap:12px;flex-wrap:wrap;">
        <?php if($firstAvailableRoom): ?>
          <a href="book_room.php?room_id=<?php echo $firstAvailableRoom['id']; ?>" class="book-btn">Book Now</a>
        <?php else: ?>
          <span class="book-btn" style="background:#ccc;cursor:not-allowed;">No Rooms Available</span>
        <?php endif; ?>
        <a href="mailto:owner@example.com" class="book-btn" style="background:#f8fafc;color:var(--text);">Contact Owner</a>
      </div>
    </div>
  </div>

  <div class="hero-list">
    <?php if(count($gallery)): foreach(array_slice($gallery,0,4) as $image): ?>
      <img src="uploads/<?php echo htmlspecialchars($image); ?>">
    <?php endforeach; else: ?>
      <img src="https://via.placeholder.com/320x180?text=No+Image">
    <?php endif; ?>
  </div>

  <div class="content">
    <div>
      <div class="card section">
        <h4>About PG</h4>
        <p style="color:var(--muted);line-height:1.8;"><?php echo nl2br(htmlspecialchars($pg['description'] ?: 'A well-maintained PG with modern amenities and comfortable rooms, ideal for students and working professionals.')); ?></p>
      </div>

      <div class="card section">
        <h4>Safety & Timing</h4>
        <div class="features">
          <div class="feature-item"><i class="fas fa-video"></i><span>CCTV Surveillance</span></div>
          <div class="feature-item"><i class="fas fa-shield-alt"></i><span>Security Guard</span></div>
          <div class="feature-item"><i class="fas fa-door-open"></i><span>24x7 Entry</span></div>
          <div class="feature-item"><i class="fas fa-clock"></i><span>No Curfew</span></div>
        </div>
      </div>

      <div class="card section">
        <h4>Room Details</h4>
        <div class="table-wrap">
          <table class="room-table">
            <thead>
              <tr><th>Room No.</th><th>Room Type</th><th>Total Beds</th><th>Available Beds</th><th>Rent</th><th></th></tr>
            </thead>
            <tbody>
              <?php foreach($rooms as $room): ?>
                <tr>
                  <td><?php echo htmlspecialchars($room['room_name']); ?></td>
                  <td><?php echo $room['beds'] == 1 ? 'Single' : ($room['beds'] == 2 ? 'Double' : 'Triple Sharing'); ?></td>
                  <td><?php echo htmlspecialchars($room['beds']); ?></td>
                  <td><?php echo htmlspecialchars($room['available_beds']); ?></td>
                  <td>₹ <?php echo number_format($room['price']); ?></td>
                  <td>
                    <?php if($room['status'] === 'Available' && intval($room['available_beds']) > 0): ?>
                      <a href="book_room.php?room_id=<?php echo $room['id']; ?>" class="status-pill status-blue">Book Now</a>
                    <?php else: ?>
                      <span class="status-pill" style="background:#cbd5e1;color:#475569;">Unavailable</span>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <div class="book-card" id="book">
      <h4>Facilities</h4>
      <div class="feature-list">
        <?php if(count($facilities)): foreach($facilities as $fac): ?>
          <div class="item"><i class="fas fa-check-circle"></i><?php echo htmlspecialchars($fac); ?></div>
        <?php endforeach; else: ?>
          <div class="item"><i class="fas fa-info-circle"></i>No facilities listed.</div>
        <?php endif; ?>
      </div>
      <div style="margin-top:22px;">
        <h4>Quick Actions</h4>
        <div class="feature-list">
          <div class="item"><i class="fas fa-phone"></i> Contact Owner</div>
          <div class="item"><i class="fas fa-envelope"></i> Message Support</div>
        </div>
      </div>
    </div>
  </div>
</div>
</body>
</html>