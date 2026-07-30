<?php
session_start();
require "db.php";
require "owner_module_helpers.php";

if (!isset($_SESSION['owner'])) {
    require __DIR__ . '/public_pg_details.php';
    exit();
}

ownerEnsureOwnerModuleSchema($conn);

$owner = ownerGetLoggedInOwner($conn, $_SESSION['owner']);
if (!$owner) {
    header("Location: owner_login.php");
    exit();
}

$ownerId = intval($owner['id']);
$pg_id = intval($_GET['id'] ?? $_GET['pg_id'] ?? 0);
$stmt = $conn->prepare("SELECT * FROM pg_listings WHERE id = ? AND owner_id = ? LIMIT 1");
$stmt->bind_param("ii", $pg_id, $ownerId);
$stmt->execute();
$pg = $stmt->get_result()->fetch_assoc();
if(!$pg){
    header("Location: owner_pgs.php");
    exit();
}

$roomsStmt = $conn->prepare("
    SELECT
        r.*,
        COALESCE(NULLIF(r.room_no, ''), NULLIF(r.room_name, ''), CONCAT('Room ', r.id)) AS room_no_display,
        COALESCE(NULLIF(r.type, ''), 'Sharing') AS room_type_display,
        COALESCE(r.total_beds, r.beds, 0) AS total_beds_display,
        GREATEST(COALESCE(r.available_beds, 0), 0) AS available_beds_display,
        GREATEST(COALESCE(r.total_beds, r.beds, 0) - GREATEST(COALESCE(r.available_beds, 0), 0), 0) AS occupied_beds_display
    FROM rooms r
    WHERE r.pg_id = ?
    ORDER BY r.id DESC
");
$roomsStmt->bind_param("i", $pg_id);
$roomsStmt->execute();
$rooms = $roomsStmt->get_result();
$roomRows = [];
while($row = $rooms->fetch_assoc()){
    $roomRows[] = $row;
}

$totalRooms = count($roomRows);
$totalBeds = 0;
$availableBeds = 0;
$occupiedBeds = 0;
foreach($roomRows as $room){
    $totalBeds += max(0, intval($room['total_beds_display']));
    $availableBeds += max(0, intval($room['available_beds_display']));
    $occupiedBeds += max(0, intval($room['occupied_beds_display']));
}

$overallStatus = $availableBeds > 0 ? 'Available' : 'Full';
$overallStatusClass = $availableBeds > 0 ? 'status-green' : 'status-red';
$pricePerBed = floatval($pg['price'] ?? 0);
if ($pricePerBed <= 0 && !empty($pg['price_per_bed'])) {
    $pricePerBed = floatval($pg['price_per_bed']);
}
if ($pricePerBed <= 0 && !empty($pg['rent'])) {
    $pricePerBed = floatval($pg['rent']);
}

$facilities = [];
if(!empty($pg['facilities'])){
    $facilities = array_filter(array_map('trim', explode(',', $pg['facilities'])));
}

$locationText = trim((string) ($pg['formatted_address'] ?? ''));
if ($locationText === '') {
    $locationParts = array_filter([
        trim((string)($pg['area'] ?? '')),
        trim((string)($pg['city'] ?? '')),
        trim((string)($pg['location'] ?? ''))
    ]);
    $locationText = implode(', ', array_unique($locationParts));
}
if ($locationText === '') {
    $locationText = 'Location not added';
}

$gallery = [];
if(!empty($pg['image']) && file_exists(__DIR__ . '/assets/images/' . $pg['image'])){
    $gallery[] = 'assets/images/' . trim((string) $pg['image']);
}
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
transition:transform .35s ease, box-shadow .35s ease;
}

.hero-img:hover{
transform:scale(1.01);
box-shadow:0 16px 42px rgba(79,70,229,.24);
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
display:inline-flex;
align-items:center;
gap:8px;
background:#eef4ff;
color:#334155;
padding:8px 14px;
border-radius:999px;
margin:6px;
font-weight:600;
box-shadow:0 3px 10px rgba(0,0,0,.05);
}

.stats-row{
display:grid;
grid-template-columns:repeat(3,minmax(0,1fr));
gap:16px;
margin:18px 0 24px;
}

.stat-card{
background:#f8fbff;
border-radius:22px;
padding:18px 20px;
box-shadow:0 6px 18px rgba(0,0,0,.04);
}

.stat-label{
font-size:.88rem;
font-weight:600;
color:var(--muted);
margin-bottom:8px;
}

.stat-value{
font-size:1.7rem;
font-weight:700;
color:var(--dark);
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

.status-red{
background:#fee2e2;
color:#dc2626;
}

.bed-badge{
display:inline-flex;
align-items:center;
padding:7px 12px;
border-radius:999px;
font-size:.86rem;
font-weight:600;
margin:4px 6px 4px 0;
}

.thumb-link{
display:block;
overflow:hidden;
border-radius:18px;
}

.live-status{
font-size:.88rem;
color:var(--muted);
margin-top:12px;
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
.stats-row{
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
    <div><a href="owner_pgs.php" class="text-decoration-none text-white"><i class="fas fa-arrow-left"></i> Back to My PGs</a></div>
    <div class="text-muted">Owner PG Details</div>
  </div>

  <div class="hero card">
    <div class="row g-4 align-items-start">
      <div class="col-md-8">
      <h1 style="margin-top:0;font-size:2rem;"><?php echo htmlspecialchars($pg['pg_name']); ?></h1>
      <p style="color:var(--muted);margin:8px 0 6px;"><i class="fas fa-map-marker-alt"></i> <?php echo htmlspecialchars($locationText); ?> &bull; <?php echo htmlspecialchars($pg['address']); ?></p>
      <div style="display:flex;flex-wrap:wrap;gap:12px;margin-bottom:18px;">
        <span class="badge-pill">₹ <?php echo number_format($pricePerBed); ?> / bed / month</span>
        <span class="badge-pill"><?php echo htmlspecialchars($pg['gender'] ?: $pg['gender_allowed'] ?: $pg['pg_type'] ?: 'Open for all'); ?></span>
        <span class="badge-pill" id="pg_status_badge"><?php echo htmlspecialchars($overallStatus); ?></span>
      </div>
      <div class="stats-row">
        <div class="stat-card">
          <div class="stat-label">Total Beds</div>
          <div class="stat-value" id="pg_total_beds"><?php echo $totalBeds; ?></div>
        </div>
        <div class="stat-card">
          <div class="stat-label">Available Beds</div>
          <div class="stat-value" id="pg_available_beds"><?php echo $availableBeds; ?></div>
        </div>
        <div class="stat-card">
          <div class="stat-label">Occupied Beds</div>
          <div class="stat-value" id="pg_occupied_beds"><?php echo $occupiedBeds; ?></div>
        </div>
      </div>
      <p style="color:var(--muted);line-height:1.75;margin-bottom:24px;"><?php echo nl2br(htmlspecialchars($pg['description'] ?: 'A clean, comfortable PG with all essential amenities and a safe community atmosphere.')); ?></p>
      <div class="hero-img" style="background-image:url('<?php echo htmlspecialchars($gallery[0]); ?>');"></div>
      <div class="hero-list">
        <?php foreach($gallery as $image): ?>
          <a href="<?php echo htmlspecialchars($image); ?>" class="thumb-link">
            <img src="<?php echo htmlspecialchars($image); ?>" alt="PG image">
          </a>
        <?php endforeach; ?>
      </div>
      </div>

      <div class="col-md-4">
        <div class="info-box">
        <h4>Room Summary</h4>
        <p style="margin:14px 0 6px;color:var(--muted);">Detailed totals for rooms and beds.</p>
        <div style="display:grid;gap:14px;">
          <div style="display:flex;justify-content:space-between;align-items:center;"><span>Total Rooms</span><strong id="pg_total_rooms"><?php echo $totalRooms; ?></strong></div>
          <div style="display:flex;justify-content:space-between;align-items:center;"><span>Total Beds</span><strong id="pg_total_beds_summary"><?php echo $totalBeds; ?></strong></div>
          <div style="display:flex;justify-content:space-between;align-items:center;"><span>Available Beds</span><strong id="pg_available_beds_summary"><?php echo $availableBeds; ?></strong></div>
          <div style="display:flex;justify-content:space-between;align-items:center;"><span>Occupied Beds</span><strong id="pg_occupied_beds_summary"><?php echo $occupiedBeds; ?></strong></div>
          <div style="display:flex;justify-content:space-between;align-items:center;"><span>Status</span><span id="pg_status_summary" class="status-pill <?php echo $overallStatusClass; ?>"><?php echo htmlspecialchars($overallStatus); ?></span></div>
        </div>
        <div id="pg-live-status" class="live-status">Live updates every 5 seconds</div>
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
  </div>

  <div class="card" style="margin-top:24px;margin-bottom:24px;">
        <h4>Safety & Rules</h4>
        <div class="features" style="margin-top:16px;">
          <div class="feature-item"><i class="fas fa-video"></i> CCTV Surveillance</div>
          <div class="feature-item"><i class="fas fa-shield-alt"></i> Security Guard</div>
          <div class="feature-item"><i class="fas fa-door-open"></i> 24x7 Entry</div>
          <div class="feature-item"><i class="fas fa-clock"></i> No Curfew</div>
        </div>
  </div>

  <div class="card">
    <h4>Room Details</h4>
    <div class="table-wrap" style="margin-top:18px;">
      <table class="table table-borderless table-custom">
        <thead>
          <tr>
            <th>Room No</th>
            <th>Type</th>
            <th>Total Beds</th>
            <th>Occupied Beds</th>
            <th>Available Beds</th>
            <th>Price</th>
            <th>Status</th>
            <th>Action</th>
          </tr>
        </thead>
        <tbody>
          <?php if(count($roomRows)): ?>
            <?php foreach($roomRows as $room): ?>
              <?php
                $roomStatus = intval($room['available_beds_display']) > 0 ? 'Available' : 'Full';
                $roomStatusClass = $roomStatus === 'Available' ? 'status-green' : 'status-red';
              ?>
              <tr>
                <td><strong><?php echo htmlspecialchars($room['room_no_display']); ?></strong></td>
                <td><?php echo htmlspecialchars($room['room_type_display']); ?></td>
                <td><span class="bed-badge bg-primary text-white">Total: <?php echo intval($room['total_beds_display']); ?></span></td>
                <td><span class="bed-badge bg-danger text-white">Occupied: <span id="occ_<?php echo intval($room['id']); ?>"><?php echo intval($room['occupied_beds_display']); ?></span></span></td>
                <td><span class="bed-badge bg-success text-white">Available: <span id="avail_<?php echo intval($room['id']); ?>"><?php echo intval($room['available_beds_display']); ?></span></span></td>
                <td>₹ <?php echo number_format(floatval($room['price'])); ?> / bed / month</td>
                <td><span id="status_<?php echo intval($room['id']); ?>" class="status-pill <?php echo $roomStatusClass; ?>"><?php echo htmlspecialchars($roomStatus); ?></span></td>
                <td>
                  <a href="room_details.php?id=<?php echo intval($room['id']); ?>" class="btn btn-sm btn-primary rounded-pill">
                    <i class="fa fa-eye me-1"></i>View Details
                  </a>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php else: ?>
            <tr>
              <td colspan="8" class="text-center text-muted py-4">No rooms available for this PG.</td>
            </tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
<script>
const ownerPgId = <?php echo intval($pg_id); ?>;

function applyLiveStatusBadge(element, availableBeds) {
  if (!element) {
    return;
  }
  const statusText = availableBeds > 0 ? 'Available' : 'Full';
  element.innerText = statusText;
  element.classList.toggle('status-green', availableBeds > 0);
  element.classList.toggle('status-red', availableBeds <= 0);
}

function updateOwnerPgDetails(payload) {
  if (!payload || !Array.isArray(payload.rooms)) {
    return;
  }

  let totalRooms = 0;
  let totalBeds = 0;
  let availableBeds = 0;
  let occupiedBeds = 0;

  payload.rooms.forEach((room) => {
    totalRooms += 1;
    totalBeds += Number(room.total_beds || 0);
    availableBeds += Number(room.available_beds || 0);
    occupiedBeds += Number(room.occupied_beds || 0);

    const availEl = document.getElementById('avail_' + room.id);
    const occEl = document.getElementById('occ_' + room.id);
    if (availEl) {
      availEl.innerText = room.available_beds;
    }
    if (occEl) {
      occEl.innerText = room.occupied_beds;
    }
    applyLiveStatusBadge(document.getElementById('status_' + room.id), Number(room.available_beds || 0));
  });

  const statusTargets = ['pg_status_badge', 'pg_status_summary'];
  statusTargets.forEach((targetId) => {
    applyLiveStatusBadge(document.getElementById(targetId), availableBeds);
  });

  const values = {
    pg_total_rooms: totalRooms,
    pg_total_beds: totalBeds,
    pg_total_beds_summary: totalBeds,
    pg_available_beds: availableBeds,
    pg_available_beds_summary: availableBeds,
    pg_occupied_beds: occupiedBeds,
    pg_occupied_beds_summary: occupiedBeds
  };

  Object.keys(values).forEach((key) => {
    const element = document.getElementById(key);
    if (element) {
      element.innerText = values[key];
    }
  });
}

function refreshOwnerPgDetails() {
  const liveStatus = document.getElementById('pg-live-status');
  if (liveStatus) {
    liveStatus.innerText = 'Updating...';
  }

  fetch('owner/api/get_rooms_live.php?pg_id=' + ownerPgId, { cache: 'no-store' })
    .then((res) => res.json())
    .then((payload) => {
      if (!payload.ok) {
        throw new Error('Invalid live payload');
      }
      updateOwnerPgDetails(payload);
      if (liveStatus) {
        liveStatus.innerText = 'Updated just now';
      }
    })
    .catch(() => {
      if (liveStatus) {
        liveStatus.innerText = 'Live update unavailable';
      }
    });
}

refreshOwnerPgDetails();
setInterval(refreshOwnerPgDetails, 5000);
</script>
</body>
</html>
