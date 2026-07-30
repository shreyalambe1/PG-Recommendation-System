<?php
require "db.php";

$pg_id = intval($_GET['id'] ?? $_GET['pg_id'] ?? 0);
$pg = $conn->query("SELECT * FROM pg_listings WHERE id=$pg_id")->fetch_assoc();
if(!$pg){
    header("Location: owner_dashboard.php");
    exit();
}

$rooms = $conn->query("SELECT * FROM rooms WHERE pg_id=$pg_id");
$roomRows = [];
while($row = $rooms->fetch_assoc()){
    $roomRows[] = $row;
}

$totalRooms = count($roomRows);
$totalBeds = 0;
$availableBeds = 0;
$availableRooms = 0;
foreach($roomRows as $room){
    $totalBeds += intval($room['beds']);
    $availableBeds += max(0, intval($room['available_beds']));
    if(strtolower($room['status']) === 'available'){
        $availableRooms++;
    }
}

$facilities = [];
if(!empty($pg['facilities'])){
    $facilities = array_filter(array_map('trim', explode(',', $pg['facilities'])));
}

$gallery = [];
if(!empty($pg['pg_images'])){
    $images = array_filter(array_map('trim', explode(',', $pg['pg_images'])));
    foreach($images as $img){
        $gallery[] = 'uploads/' . $img;
    }
}
if(empty($gallery) && !empty($pg['pg_image'])){
    $gallery[] = 'uploads/' . trim($pg['pg_image']);
}
if(empty($gallery)){
    $gallery = [
      'https://via.placeholder.com/860x520?text=PG+View+1',
      'https://via.placeholder.com/860x520?text=PG+View+2',
      'https://via.placeholder.com/860x520?text=PG+View+3',
      'https://via.placeholder.com/860x520?text=PG+View+4',
    ];
}
?>

<!DOCTYPE html>
<html>
<head>
<title>Owner PG Details</title>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<style>
:root{
--primary:#4f46e5;
--secondary:#06b6d4;
--success:#10b981;
--warning:#f59e0b;
--dark:#1e293b;
--text:#334155;
--muted:#64748b;
}

*{
box-sizing:border-box;
scroll-behavior:smooth;
}

body{
margin:0;
font-family:'Poppins',sans-serif;
background:linear-gradient(135deg,#eef4ff,#dbeafe);
color:var(--text);
}

/* container */
.container{
padding:30px 35px;
}

/* topbar */
.topbar{
display:flex;
justify-content:space-between;
align-items:center;
flex-wrap:wrap;
margin-bottom:30px;
}

.topbar a{
text-decoration:none;
font-weight:600;
color:var(--primary);
font-size:18px;
}

.topbar a:hover{
color:#312e81;
}

/* cards */
.card{
background:rgba(255,255,255,.95);
backdrop-filter:blur(12px);
border:none;
border-radius:28px;
padding:28px;
box-shadow:0 12px 45px rgba(0,0,0,.08);
transition:.3s;
}

.card:hover{
transform:translateY(-4px);
}

/* hero */
.hero{
display:grid;
grid-template-columns:1.5fr .9fr;
gap:25px;
align-items:start;
margin-bottom:28px;
}

/* image */
.hero-img{
min-height:430px;
border-radius:30px;
overflow:hidden;
background-size:cover;
background-position:center;
box-shadow:0 10px 35px rgba(79,70,229,.2);
}

.hero-list{
display:grid;
grid-template-columns:repeat(2,1fr);
gap:15px;
margin-top:18px;
}

.hero-list img{
width:100%;
height:150px;
object-fit:cover;
border-radius:18px;
transition:.3s;
cursor:pointer;
}

.hero-list img:hover{
transform:scale(1.05);
box-shadow:0 8px 25px rgba(0,0,0,.15);
}

/* badges */
.badge-pill{
display:inline-flex;
align-items:center;
padding:12px 18px;
border-radius:50px;
background:linear-gradient(45deg,#4f46e5,#06b6d4);
color:#fff;
font-weight:600;
margin:6px;
box-shadow:0 6px 18px rgba(79,70,229,.25);
}

/* info sections */
.info-box{
background:#f8fbff;
padding:22px;
border-radius:22px;
margin-bottom:20px;
box-shadow:0 6px 18px rgba(0,0,0,.04);
}

.info-box h4,
.info-box h6{
margin-bottom:14px;
color:var(--dark);
}

/* facilities */
.facility-badge{
display:inline-block;
background:linear-gradient(45deg,#dbeafe,#cffafe);
padding:10px 18px;
border-radius:30px;
margin:6px;
font-weight:500;
box-shadow:0 3px 10px rgba(0,0,0,.05);
}

/* features */
.features{
display:grid;
grid-template-columns:1fr 1fr;
gap:15px;
}

.feature-item{
background:white;
padding:18px;
border-radius:18px;
border-left:5px solid var(--primary);
transition:.3s;
font-weight:500;
}

.feature-item i{
color:var(--primary);
margin-right:8px;
}

.feature-item:hover{
background:#eef4ff;
transform:scale(1.03);
}

/* table */
.table-wrap{
overflow-x:auto;
}

.table-custom{
border-collapse:separate;
border-spacing:0 14px;
}

.table-custom th{
color:var(--muted);
font-weight:600;
}

.table-custom tr{
background:#fff;
box-shadow:0 6px 20px rgba(0,0,0,.05);
border-radius:16px;
}

.table-custom td{
padding:18px;
vertical-align:middle;
}

/* button */
.btn-book{
background:linear-gradient(45deg,#4f46e5,#2563eb);
color:white;
border:none;
border-radius:14px;
padding:11px 18px;
font-weight:600;
transition:.3s;
}

.btn-book:hover{
background:linear-gradient(45deg,#4338ca,#1d4ed8);
transform:scale(1.05);
color:#fff;
}

/* status */
.status-pill{
padding:8px 14px;
border-radius:40px;
font-weight:600;
}

.status-green{
background:#dcfce7;
color:#16a34a;
}

.status-gray{
background:#e2e8f0;
color:#64748b;
}

/* headings */
h1,h2,h3,h4{
font-weight:700;
color:var(--dark);
}

/* summary text */
p{
line-height:1.7;
}

/* responsive */
@media(max-width:1080px){
.hero{
grid-template-columns:1fr;
}

.features{
grid-template-columns:1fr;
}
}

@media(max-width:768px){
.container{
padding:20px;
}

.hero-list{
grid-template-columns:1fr;
}
}
</style>
</head>
<body>
<div class="container">
  <div class="topbar">
    <div><a href="owner_dashboard.php" class="text-decoration-none text-white"><i class="fas fa-arrow-left"></i> Back to Dashboard</a></div>
    <div class="text-muted">Owner PG Details</div>
  </div>

  <div class="hero card">
    <div>
      <h1 style="margin-top:0;font-size:2rem;"><?php echo htmlspecialchars($pg['pg_name']); ?></h1>
      <p style="color:var(--muted);margin:8px 0 6px;"><i class="fas fa-map-marker-alt"></i> <?php echo htmlspecialchars($pg['location']); ?> &bull; <?php echo htmlspecialchars($pg['address']); ?></p>
      <div style="display:flex;flex-wrap:wrap;gap:12px;margin-bottom:18px;">
        <span class="badge-pill">₹ <?php echo number_format($pg['rent']); ?> / mo</span>
        <span class="badge-pill"><?php echo htmlspecialchars($pg['gender_allowed']); ?></span>
        <span class="badge-pill">Available Beds: <?php echo htmlspecialchars($pg['available_beds']); ?></span>
      </div>
      <p style="color:var(--muted);line-height:1.75;margin-bottom:24px;"><?php echo nl2br(htmlspecialchars($pg['description'] ?: 'A clean, comfortable PG with all essential amenities and a safe community atmosphere.')); ?></p>
      <div class="hero-img" style="background-image:url('<?php echo htmlspecialchars($gallery[0]); ?>');"></div>
      <div class="hero-list">
        <?php foreach($gallery as $image): ?>
          <img src="<?php echo htmlspecialchars($image); ?>" alt="PG image">
        <?php endforeach; ?>
      </div>
    </div>

    <div>
      <div class="info-box">
        <h4>Room Summary</h4>
        <p style="margin:14px 0 6px;color:var(--muted);">Detailed totals for rooms and beds.</p>
        <div style="display:grid;gap:14px;">
          <div style="display:flex;justify-content:space-between;align-items:center;"><span>Total Rooms</span><strong><?php echo $totalRooms; ?></strong></div>
          <div style="display:flex;justify-content:space-between;align-items:center;"><span>Total Beds</span><strong><?php echo $totalBeds; ?></strong></div>
          <div style="display:flex;justify-content:space-between;align-items:center;"><span>Available Rooms</span><strong><?php echo $availableRooms; ?></strong></div>
          <div style="display:flex;justify-content:space-between;align-items:center;"><span>Available Beds</span><strong><?php echo $availableBeds; ?></strong></div>
        </div>
      </div>

      <div class="info-box" style="margin-top:20px;">
        <h4>Facilities</h4>
        <div style="margin-top:14px;">
          <?php if(count($facilities)): ?>
            <?php foreach($facilities as $fac): ?>
              <span class="facility-badge"><i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($fac); ?></span>
            <?php endforeach; ?>
          <?php else: ?>
            <p class="text-muted">No facility details added yet.</p>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>

  <div class="row" style="margin-top:24px;">
    <div class="col-xl-8">
      <div class="card" style="margin-bottom:24px;">
        <h4>Safety & Rules</h4>
        <div class="features" style="margin-top:16px;">
          <div class="feature-item"><i class="fas fa-video"></i> CCTV Surveillance</div>
          <div class="feature-item"><i class="fas fa-shield-alt"></i> Security Guard</div>
          <div class="feature-item"><i class="fas fa-door-open"></i> 24x7 Entry</div>
          <div class="feature-item"><i class="fas fa-clock"></i> No Curfew</div>
        </div>
      </div>

      <div class="card">
        <h4>Room Table</h4>
        <div class="table-wrap" style="margin-top:18px;">
          <table class="table table-borderless table-custom">
            <thead>
              <tr>
                <th>Room Number</th>
                <th>Total Beds</th>
                <th>Available Beds</th>
                <th>Price</th>
                <th></th>
              </tr>
            </thead>
            <tbody>
              <?php if(count($roomRows)): ?>
                <?php foreach($roomRows as $room): ?>
                  <tr>
                    <td><?php echo htmlspecialchars($room['room_name']); ?></td>
                    <td><?php echo htmlspecialchars($room['beds']); ?></td>
                    <td><?php echo htmlspecialchars($room['available_beds']); ?></td>
                    <td>₹ <?php echo number_format($room['price']); ?></td>
                    <td>
                      <?php if(intval($room['available_beds']) > 0): ?>
                        <a href="book_room.php?room_id=<?php echo $room['id']; ?>" class="btn-book btn btn-sm">Book Now</a>
                      <?php else: ?>
                        <span class="status-pill status-gray">Sold Out</span>
                      <?php endif; ?>
                    </td>
                  </tr>
                <?php endforeach; ?>
              <?php else: ?>
                <tr>
                  <td colspan="5" class="text-center text-muted py-4">No rooms available for this PG.</td>
                </tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <div class="col-xl-4">
      <div class="card">
        <h4>PG Summary</h4>
        <div style="margin-top:16px;color:var(--muted);line-height:1.8;">
          <p><strong>Location:</strong> <?php echo htmlspecialchars($pg['location']); ?></p>
          <p><strong>Address:</strong> <?php echo htmlspecialchars($pg['address']); ?></p>
          <p><strong>Total Beds:</strong> <?php echo htmlspecialchars($pg['total_beds']); ?></p>
          <p><strong>Available Beds:</strong> <?php echo htmlspecialchars($pg['available_beds']); ?></p>
          <p><strong>Gender:</strong> <?php echo htmlspecialchars($pg['gender_allowed']); ?></p>
          <p><strong>Deposit:</strong> ₹ <?php echo number_format($pg['deposit']); ?></p>
        </div>
      </div>
    </div>
  </div>
</div>
</body>
</html>
