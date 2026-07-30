<?php
session_start();
require "db.php";
require "guest_module_helpers.php";

if(!isset($_SESSION['guest'])){
    header("Location: guest_login.php");
    exit();
}

guestEnsureBookingSchema($conn);
guestSyncInventory($conn);

function guestDashboardSqlDie(mysqli $conn, string $sql, string $prefix = 'SQL Error'): void
{
    $message = $prefix . ': ' . $conn->error;
    if ($sql !== '') {
        $message .= "\nSQL: " . $sql;
    }

    die(nl2br(htmlspecialchars($message)));
}

$debugSqlMode = isset($_GET['debug_sql']) && $_GET['debug_sql'] === '1';
$guestTableExists = guestTableExists($conn, 'guests');
$email = $_SESSION['guest'];
$guest = null;

if($guestTableExists){
    $guestSql = "SELECT * FROM guests WHERE email = ? LIMIT 1";

    $guestStmt = $conn->prepare($guestSql);

    if(!$guestStmt){
        guestDashboardSqlDie($conn, $guestSql, 'SQL Prepare Error');
    }

    $guestStmt->bind_param("s", $email);

    if(!$guestStmt->execute()){
        guestDashboardSqlDie($conn, $guestSql);
    }

    $guestResult = $guestStmt->get_result();

    if($guestResult === false){
        guestDashboardSqlDie($conn, $guestSql, 'SQL Result Error');
    }

    if($guestResult && $guestResult->num_rows > 0){
        $guest = $guestResult->fetch_assoc();
        $_SESSION['user_name'] = trim((string) ($guest['name'] ?? ''));
    }
}

$guestName = $guest['name'] ?? 'Guest';

$search = trim($_GET['search'] ?? '');
$location = trim($_GET['location'] ?? '');
$gender = trim($_GET['gender'] ?? '');
$price_min = isset($_GET['price_min']) ? intval($_GET['price_min']) : 0;
$price_max = isset($_GET['price_max']) ? intval($_GET['price_max']) : 100000;
$room_types = $_GET['room_type'] ?? [];
$work_location = trim($_GET['work_location'] ?? '');
$filters = $_GET['facilities'] ?? [];
$safety = $_GET['safety'] ?? [];
$food = $_GET['food'] ?? [];
$timing = $_GET['timing'] ?? [];
$stay_duration = isset($_GET['stay_duration']) ? intval($_GET['stay_duration']) : 0;

$allTags = array_filter(array_merge($filters, $safety, $food, $timing));
$facilityFilterCount = count($allTags);
$facilityTablesExist = guestTableExists($conn, 'facilities') && guestColumnExists($conn, 'rooms', 'room_facilities');

$roomNoExpr = guestColumnExists($conn, 'rooms', 'room_number')
    ? "COALESCE(NULLIF(r.room_number, ''), NULLIF(r.room_no, ''), NULLIF(r.room_name, ''), CONCAT('Room ', r.id))"
    : guestRoomNoExpr('r');

$whereClauses = ['COALESCE(r.available_beds, 0) > 0', "COALESCE(r.status, 'Available') = 'Available'"];
$params = [];
$types = '';

$query = "SELECT p.id AS pg_id,
          p.latitude,
          p.longitude,
          p.pg_name,
          p.location,
          p.address,
          p.description,
          p.facilities AS pg_facilities,
          p.total_beds,
          p.available_beds AS pg_available_beds,
          p.pg_images,
          r.id AS room_id,
          $roomNoExpr AS room_name,
          r.price AS room_price,
          r.available_beds AS room_available_beds,
          COALESCE(NULLIF(r.room_facilities, ''), NULLIF(r.facilities, ''), '') AS room_facilities
          FROM pg_listings p
          JOIN rooms r ON r.pg_id = p.id";

if($search !== ''){
    $whereClauses[] = "(p.pg_name LIKE ? OR p.location LIKE ? OR p.address LIKE ? OR p.description LIKE ?)";
    $term = '%' . $search . '%';
    array_push($params, $term, $term, $term, $term);
    $types .= 'ssss';
}
if($location !== ''){
    $whereClauses[] = "LOWER(p.location) LIKE LOWER(?)";
    $params[] = "%".$location."%";
    $types .= 's';
}
if($work_location !== ''){
    $whereClauses[] = "
        (
            LOWER(p.location) LIKE LOWER(?) OR
            LOWER(p.address) LIKE LOWER(?)
        )
    ";

    $term = "%".$work_location."%";

    array_push($params, $term, $term);

    $types .= 'ss';
}
if($gender !== ''){
    $whereClauses[] = "p.gender_allowed = ?";
    $params[] = $gender;
    $types .= 's';
}
$whereClauses[] = "r.price BETWEEN ? AND ?";
array_push($params, $price_min, $price_max);
$types .= 'ii';

$query .= "\n          WHERE " . implode(' AND ', $whereClauses) . "\n          ORDER BY p.id DESC, r.id ASC";

$debugPayload = $query;
if(count($params)){
    $debugPayload .= "\n\nParams:\n" . json_encode($params, JSON_PRETTY_PRINT);
}

if($debugSqlMode){
    header('Content-Type: text/plain; charset=utf-8');
    echo $debugPayload;
    exit;
}

$stmt = $conn->prepare($query);

if(!$stmt){
    guestDashboardSqlDie($conn, $query, 'SQL Prepare Error');
}

if(count($params)){
    $stmt->bind_param($types, ...$params);
}

if(!$stmt->execute()){
    guestDashboardSqlDie($conn, $query);
}

$result = $stmt->get_result();

if($result === false){
    guestDashboardSqlDie($conn, $query, 'SQL Result Error');
}

$guestLat = $_SESSION['guest_lat'] ?? null;
$guestLon = $_SESSION['guest_lon'] ?? null;

function calculateDistance($lat1, $lon1, $lat2, $lon2){

    $R = 6371;

    $dLat = deg2rad($lat2 - $lat1);
    $dLon = deg2rad($lon2 - $lon1);

    $a =
        sin($dLat/2) * sin($dLat/2) +
        cos(deg2rad($lat1)) *
        cos(deg2rad($lat2)) *
        sin($dLon/2) *
        sin($dLon/2);

    $c = 2 * atan2(sqrt($a), sqrt(1-$a));

    return $R * $c;
}
$pgs = [];
if($result && $result->num_rows > 0){
    while($row = $result->fetch_assoc()){
        $pgId = intval($row['pg_id']);
        $roomId = intval($row['room_id']);
        if(!isset($pgs[$pgId])){
            $pgs[$pgId] = [
                'id' => $pgId,
                'pg_name' => $row['pg_name'],
                'location' => $row['location'],
                'address' => $row['address'],
                'facilities' => $row['pg_facilities'],
                'total_beds' => intval($row['total_beds']),
                'available_beds' => intval($row['pg_available_beds']),
                'pg_images' => $row['pg_images'],
                'min_price' => intval($row['room_price']),
                'total_available_beds' => intval($row['room_available_beds']),
                'rooms' => [],
                'latitude' => $row['latitude'],
                'longitude' => $row['longitude'],
            ];
        } else {
            $pgs[$pgId]['min_price'] = min($pgs[$pgId]['min_price'], intval($row['room_price']));
            $pgs[$pgId]['total_available_beds'] += intval($row['room_available_beds']);
        }

        if(!isset($pgs[$pgId]['rooms'][$roomId])){
            $pgs[$pgId]['rooms'][$roomId] = [
                'room_id' => $roomId,
                'room_name' => $row['room_name'],
                'room_price' => intval($row['room_price']),
                'room_available_beds' => intval($row['room_available_beds']),
                'facilities' => array_filter(array_map('trim', explode(',', (string) $row['room_facilities'])))
            ];
        }
    }
}

// Convert rooms to array
foreach($pgs as &$pg){
    $pg['rooms'] = array_values($pg['rooms']);
}

$pgs = array_values($pgs);

usort($pgs, function($a, $b){
    return $b['id'] - $a['id'];
});

$topMatches = array_slice($pgs, 0, 3);
$otherMatches = array_slice($pgs, 3);

$locations = [
"Ahmednagar",
"Akola",
"Amravati",
"Aurangabad",
"Beed",
"Bhandara",
"Buldhana",
"Chandrapur",
"Dhule",
"Gadchiroli",
"Gondia",
"Hingoli",
"Jalgaon",
"Jalna",
"Kolhapur",
"Latur",
"Mumbai City",
"Mumbai Suburban",
"Nagpur",
"Nanded",
"Nandurbar",
"Nashik",
"Osmanabad",
"Palghar",
"Parbhani",
"Pune",
"Raigad",
"Ratnagiri",
"Sangli",
"Satara",
"Sindhudurg",
"Solapur",
"Thane",
"Wardha",
"Washim",
"Yavatmal"
];
sort($locations);

$facilityOptions = ['WiFi','AC','Food','Laundry','Electricity','Master Room','Parking','Power Backup'];
$safetyOptions = ['CCTV','Security Guard'];
$foodOptions = ['Veg','Non-Veg'];
$timingOptions = ['24x7 Entry'];
?>

<!DOCTYPE html>
<html>
<head>
<title>Guest Dashboard</title>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<style>
:root {
  --bg: #f0f4f8;
  --panel: #ffffff;
  --panel-soft: #e8edf3;
  --text: #1e293b;
  --muted: #475569;
  --accent: #2563eb;
  --success: #16a34a;
  --danger: #dc2626;
  --warning: #d97706;
  --spacing-xs: 8px;
  --spacing-sm: 16px;
  --spacing-md: 24px;
  --spacing-lg: 32px;
  --spacing-xl: 48px;
  --border-radius: 12px;
  --border-radius-lg: 16px;
  --shadow: 0 4px 16px rgba(15, 23, 42, 0.08);
  --shadow-lg: 0 8px 32px rgba(15, 23, 42, 0.15);
}

* {
  box-sizing: border-box;
}

body {
  margin: 0;
  font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
  background: var(--bg);
  color: var(--text);
  line-height: 1.5;
}

/* Sidebar Fix - Visible Content */
.sidebar {
  position: fixed;
  left: 0;
  top: 0;
  width: 280px;
  height: 100vh;
  background: linear-gradient(180deg, #1e3a5f, #0f2040);
  border-right: 1px solid rgba(37, 99, 235, 0.15);
  padding: var(--spacing-lg) var(--spacing-md);
  overflow-y: auto;
  color: #e2e8f0; /* light text */
}

/* Sidebar Heading */
.sidebar h1 {
  font-size: 1.25rem;
  letter-spacing: 0.05em;
  margin-bottom: var(--spacing-lg);
  color: #ffffff; /* FIXED */
  font-weight: 600;
}

/* Sidebar Links */
.sidebar .nav-link {
  color: #e2e8f0; /* FIXED */
  padding: var(--spacing-sm) var(--spacing-md);
  border-radius: var(--border-radius);
  display: flex;
  align-items: center;
  gap: var(--spacing-sm);
  margin-bottom: var(--spacing-xs);
  text-decoration: none;
  transition: all 0.2s ease;
}

/* Icons */
.sidebar .nav-link i {
  color: #e2e8f0; /* FIXED */
}

/* Hover + Active */
.sidebar .nav-link.active,
.sidebar .nav-link:hover {
  background: rgba(255, 255, 255, 0.1);
  color: #ffffff;
  transform: translateX(4px);
}

.sidebar .nav-link.active i,
.sidebar .nav-link:hover i {
  color: #ffffff;
}

/* Bottom Card */
.sidebar .bottom-card {
  margin-top: var(--spacing-xl);
  padding: var(--spacing-md);
  background: rgba(255,255,255,0.08);
  border-radius: var(--border-radius-lg);
  box-shadow: var(--shadow);
}

.sidebar .bottom-card h4 {
  color: #ffffff;
}

.sidebar .bottom-card p {
  color: rgba(226,232,240,0.8);
}
.main {
  margin-left: 280px;
  padding: var(--spacing-lg) var(--spacing-xl) var(--spacing-xl);
}

.topbar {
  display: flex;
  gap: var(--spacing-md);
  flex-wrap: wrap;
  align-items: center;
  margin-bottom: var(--spacing-lg);
}

.topbar .search-box {
  flex: 1;
  background: var(--panel);
  padding: var(--spacing-md);
  border-radius: var(--border-radius-lg);
  display: flex;
  gap: var(--spacing-sm);
  align-items: center;
  box-shadow: var(--shadow);
  border: 1px solid rgba(37, 99, 235, 0.12);
}

.topbar .search-box select,
.topbar .search-box input {
  background: #f8fafc;
  border: 1px solid #cbd5e1;
  color: var(--text);
  border-radius: var(--border-radius);
  padding: var(--spacing-sm) var(--spacing-md);
  flex: 1;
  min-width: 0;
  transition: border-color 0.2s ease;
}

.topbar .search-box select:focus,
.topbar .search-box input:focus {
  outline: none;
  border-color: var(--accent);
}

.topbar .search-box button {
  min-width: 140px;
  border: none;
  padding: var(--spacing-sm) var(--spacing-md);
  border-radius: var(--border-radius);
  background: var(--accent);
  color: #fff;
  font-weight: 500;
  cursor: pointer;
  transition: all 0.2s ease;
}

.topbar .search-box button:hover {
  background: #1d4ed8;
  transform: translateY(-1px);
  box-shadow: var(--shadow);
}

.panel {
  background: var(--panel);
  border-radius: var(--border-radius-lg);
  padding: var(--spacing-lg);
  box-shadow: var(--shadow);
  margin-bottom: var(--spacing-lg);
  border: 1px solid rgba(37, 99, 235, 0.1);
}

.panel h3 {
  margin-bottom: var(--spacing-md);
  font-size: 1.25rem;
  font-weight: 600;
  color: var(--text);
}

.panel .filter-group {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: var(--spacing-md);
}

.panel .filter-card {
  background: #f8fafc;
  padding: var(--spacing-md);
  border-radius: var(--border-radius);
  border: 1px solid #e2e8f0;
  transition: all 0.2s ease;
}

.panel .filter-card:hover {
  border-color: #93c5fd;
  box-shadow: var(--shadow);
}

.panel label {
  display: flex;
  align-items: center;
  gap: var(--spacing-sm);
  font-size: 0.95rem;
  color: var(--text);
  cursor: pointer;
  padding: var(--spacing-xs) 0;
  transition: color 0.2s ease;
}

.panel label:hover {
  color: var(--accent);
}

.panel input[type="range"] {
  width: 100%;
  margin-top: var(--spacing-sm);
}

.panel input[type="checkbox"] {
  accent-color: var(--accent);
}

.card-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(320px, 1fr));
  gap: var(--spacing-lg);
}

.pg-card {
  background: var(--panel);
  border-radius: var(--border-radius-lg);
  overflow: hidden;
  box-shadow: var(--shadow);
  border: 1px solid #e2e8f0;
  transition: all 0.3s ease;
  cursor: pointer;
}

.pg-card:hover {
  transform: translateY(-4px);
  box-shadow: var(--shadow-lg);
  border-color: #93c5fd;
}

.pg-card .top {
  position: relative;
  min-height: 200px;
  background-size: cover;
  background-position: center;
  background-repeat: no-repeat;
}

.pg-card .top::after {
  content: '';
  position: absolute;
  inset: 0;
  background: linear-gradient(180deg, rgba(15, 23, 42, 0) 0%, rgba(15, 23, 42, 0.8) 100%);
}

.pg-card .featured {
  position: absolute;
  top: var(--spacing-md);
  left: var(--spacing-md);
  background: var(--success);
  color: #fff;
  padding: var(--spacing-xs) var(--spacing-sm);
  border-radius: 999px;
  font-size: 0.8rem;
  font-weight: 600;
  z-index: 1;
}

.pg-card .status-badge {
  position: absolute;
  top: var(--spacing-md);
  right: var(--spacing-md);
  padding: var(--spacing-xs) var(--spacing-sm);
  border-radius: 999px;
  font-size: 0.8rem;
  font-weight: 600;
  z-index: 1;
}

.pg-card .status-badge.available {
  background: var(--success);
  color: #fff;
}

.pg-card .status-badge.full {
  background: var(--danger);
  color: #fff;
}

.pg-card .body {
  padding: var(--spacing-lg);
}

.pg-card .body h4 {
  margin: 0 0 var(--spacing-sm);
  font-size: 1.2rem;
  font-weight: 600;
  color: var(--text);
}

.pg-card .body .meta {
  display: flex;
  justify-content: space-between;
  gap: var(--spacing-sm);
  font-size: 0.9rem;
  color: var(--muted);
  margin-bottom: var(--spacing-md);
}

.pg-card .body .meta span {
  display: flex;
  align-items: center;
  gap: var(--spacing-xs);
}

.pg-card .body .details {
  display: flex;
  align-items: center;
  gap: var(--spacing-md);
  font-size: 0.9rem;
  color: var(--muted);
  margin-bottom: var(--spacing-md);
}

.pg-card .body .details span {
  display: flex;
  align-items: center;
  gap: var(--spacing-xs);
}

.pg-card .tags {
  display: flex;
  flex-wrap: wrap;
  gap: var(--spacing-xs);
  margin: var(--spacing-md) 0;
}

.pg-card .tag {
  padding: var(--spacing-xs) var(--spacing-sm);
  border-radius: 999px;
  background: rgba(148, 163, 184, 0.12);
  font-size: 0.8rem;
  color: var(--text);
  border: 1px solid rgba(148, 163, 184, 0.1);
  transition: all 0.2s ease;
}

.pg-card .tag:hover {
  background: rgba(37, 99, 235, 0.1);
  border-color: var(--accent);
  color: var(--accent);
}

.pg-card .footer {
  display: flex;
  justify-content: space-between;
  gap: var(--spacing-sm);
  align-items: center;
  margin-top: var(--spacing-lg);
  padding-top: var(--spacing-md);
  border-top: 1px solid #e2e8f0;
}

.pg-card .footer a {
  flex: 1;
  text-align: center;
  padding: var(--spacing-sm) var(--spacing-md);
  border-radius: var(--border-radius);
  text-decoration: none;
  font-weight: 500;
  transition: all 0.2s ease;
}

.pg-card .footer a.btn-view {
  background: transparent;
  color: var(--text);
  border: 1px solid #cbd5e1;
}

.pg-card .footer a.btn-view:hover {
  background: #eff6ff;
  border-color: var(--accent);
  color: var(--accent);
}

.pg-card .footer a.btn-book {
  background: var(--accent);
  color: #fff;
}

.pg-card .footer a.btn-book:hover {
  background: #1d4ed8;
  transform: translateY(-1px);
  box-shadow: var(--shadow);
}

.btn-primary {
  background: var(--accent);
  border: none;
  color: #fff;
  padding: var(--spacing-sm) var(--spacing-lg);
  border-radius: var(--border-radius);
  font-weight: 500;
  cursor: pointer;
  transition: all 0.2s ease;
}

.btn-primary:hover {
  background: #1d4ed8;
  transform: translateY(-1px);
  box-shadow: var(--shadow);
}

.btn-outline-light {
  background: transparent;
  border: 1px solid #cbd5e1;
  color: var(--text);
  padding: var(--spacing-sm) var(--spacing-lg);
  border-radius: var(--border-radius);
  font-weight: 500;
  cursor: pointer;
  text-decoration: none;
  display: inline-block;
  transition: all 0.2s ease;
}

.btn-outline-light:hover {
  background: #eff6ff;
  border-color: var(--accent);
  color: var(--accent);
}

.empty-state {
  grid-column: 1 / -1;
  padding: var(--spacing-xl);
  background: var(--panel);
  border-radius: var(--border-radius-lg);
  text-align: center;
  color: var(--muted);
  box-shadow: var(--shadow);
  border: 1px solid #e2e8f0;
}

/* Responsive Design */
@media (max-width: 1200px) {
  .card-grid {
    grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
    gap: var(--spacing-md);
  }
}

@media (max-width: 1024px) {
  .sidebar {
    position: relative;
    width: 100%;
    height: auto;
    padding: var(--spacing-md);
  }

  .main {
    margin-left: 0;
    padding: var(--spacing-md);
  }

  .topbar {
    flex-direction: column;
    align-items: stretch;
  }

  .topbar .search-box {
    flex-direction: column;
    gap: var(--spacing-sm);
  }

  .topbar .search-box select,
  .topbar .search-box input {
    width: 100%;
  }

  .panel .filter-group {
    grid-template-columns: 1fr;
  }
}

@media (max-width: 768px) {
  .card-grid {
    grid-template-columns: 1fr;
  }

  .pg-card .footer {
    flex-direction: column;
    gap: var(--spacing-xs);
  }

  .pg-card .footer a {
    width: 100%;
  }

  .topbar .search-box button {
    width: 100%;
  }
}

@media (max-width: 480px) {
  .main {
    padding: var(--spacing-sm);
  }

  .panel {
    padding: var(--spacing-md);
  }

  .pg-card .body {
    padding: var(--spacing-md);
  }

  .sidebar {
    padding: var(--spacing-sm);
  }
}

/* Welcome Banner */
.welcome-banner {
  text-align: center;
  padding: var(--spacing-lg) var(--spacing-xl);
  background: linear-gradient(135deg, #1e3a5f 0%, #2563eb 60%, #3b82f6 100%);
  border-radius: var(--border-radius-lg);
  margin-bottom: var(--spacing-lg);
  box-shadow: 0 8px 32px rgba(37, 99, 235, 0.25);
  position: relative;
  overflow: hidden;
}
.welcome-banner::before {
  content: '';
  position: absolute;
  top: -40px; right: -40px;
  width: 160px; height: 160px;
  background: rgba(255,255,255,0.07);
  border-radius: 50%;
}
.welcome-banner::after {
  content: '';
  position: absolute;
  bottom: -30px; left: -30px;
  width: 120px; height: 120px;
  background: rgba(255,255,255,0.05);
  border-radius: 50%;
}
.welcome-banner .welcome-greeting {
  font-size: 0.85rem;
  color: rgba(255,255,255,0.75);
  margin-bottom: 4px;
  letter-spacing: 0.1em;
  text-transform: uppercase;
  font-weight: 500;
}
.welcome-banner .welcome-name {
  font-size: 1.8rem;
  font-weight: 700;
  color: #ffffff;
  margin-bottom: 10px;
  letter-spacing: -0.01em;
}
.welcome-banner .welcome-subtitle {
  font-size: 0.85rem;
  color: rgba(255,255,255,0.7);
  display: inline-flex;
  align-items: center;
  gap: 6px;
  background: rgba(255,255,255,0.12);
  padding: 5px 18px;
  border-radius: 999px;
  border: 1px solid rgba(255,255,255,0.2);
}
</style>
</head>
<body>
<div class="sidebar">
  <h1>PG FINDER</h1>
  <a href="guest_dashboard.php" class="nav-link active"><i class="fas fa-chart-line"></i>Dashboard</a>
  <a href="guest_bookings.php" class="nav-link">
   <i class="fas fa-book-open"></i> My Bookings
</a>
  <a href="guest_agreement.php" class="nav-link"><i class="fas fa-file-signature"></i>Agreement</a>
  
  
  <a href="guest_profile.php" class="nav-link"><i class="fas fa-user"></i>Profile</a>
  <a href="logout.php" class="nav-link"><i class="fas fa-sign-out-alt"></i>Logout</a>
  <div class="bottom-card mt-4">
    <h4>Find your perfect PG</h4>
    <p style="color:rgba(226,232,240,.8);font-size:.95rem;line-height:1.6;">Search PGs with filters, compare rooms, and book instantly.</p>
  </div>
</div>
<div class="main">
  <?php if(!$guestTableExists): ?>
    <div class="panel" style="margin-top:40px;">
      <h3>Guest system unavailable</h3>
      <p style="color:rgba(148,163,184,.9);">The guest authentication table is not configured in the database. Please create the <code>guests</code> table to enable the dashboard.</p>
    </div>
  <?php else: ?>
    <div class="welcome-banner" id="dashboard">
      <div class="welcome-greeting">Welcome back</div>
      <div class="welcome-name"><?php echo htmlspecialchars($guestName); ?></div>
      <span class="welcome-subtitle"><i class="fas fa-home"></i> Guest Dashboard</span>
    </div>

    <div class="topbar">
      <div class="search-box">
        <select name="location" form="filterForm">
          <option value="">All locations</option>
          <?php foreach($locations as $loc): ?>
            <option value="<?php echo htmlspecialchars($loc); ?>" <?php if($loc === $location) echo 'selected'; ?>><?php echo htmlspecialchars($loc); ?></option>
          <?php endforeach; ?>
        </select>
        <select name="gender" form="filterForm">
          <option value=""> Select gender</option>
          <option value="Male" <?php if($gender === 'Male') echo 'selected'; ?>>Male</option>
          <option value="Female" <?php if($gender === 'Female') echo 'selected'; ?>>Female</option>
          <option value="Other" <?php if($gender === 'Other') echo 'selected'; ?>>Other</option>
        </select>
        <input type="text" form="filterForm" name="search" value="<?php echo htmlspecialchars($search); ?>" placeholder="Search location, area or PG name...">
        <button type="submit" form="filterForm"><i class="fas fa-search"></i> Search</button>
      </div>
    </div>

    <div class="panel" id="search">
    <h3>Filter Your Search</h3>
    <form id="filterForm" action="find_room.php" method="get">
      <div class="filter-group">
        <div class="filter-card">
<h5>Price Range</h5>

<label>Minimum Price</label>
<div style="display:flex;align-items:center;gap:10px;">
<span id="minPriceValue">₹ <?php echo $price_min ?: 3000; ?></span>
<input type="range"
       id="price_min"
       name="price_min"
       min="1000"
       max="15000"
       step="500"
       value="<?php echo $price_min ?: 3000; ?>">
</div>

<br>

<label>Maximum Price</label>
<div style="display:flex;align-items:center;gap:10px;">
<span id="maxPriceValue">₹ <?php echo $price_max ?: 12000; ?></span>
<input type="range"
       id="price_max"
       name="price_max"
       min="1000"
       max="15000"
       step="500"
       value="<?php echo $price_max ?: 12000; ?>">
</div>
</div>

        <div class="filter-card">
          <h5>Room Type</h5>
          <?php foreach(['Single','Sharing'] as $type): ?>
            <label><input type="checkbox" name="room_type[]" value="<?php echo $type; ?>" <?php if(in_array($type,$room_types)) echo 'checked'; ?>> <?php echo $type; ?></label>
          <?php endforeach; ?>
        </div>
		<div class="filter-card">
    <h5>Staying Duration</h5>

    <label for="stay_duration">Number of Months/Days</label>
    <input 
        type="number"
        name="stay_duration"
        id="stay_duration"
        min="1"
        max="24"
        class="form-control"
        value="<?php echo isset($_GET['stay_duration']) ? $_GET['stay_duration'] : ''; ?>"
        placeholder="Enter months/Days">

    <small style="color:#64748b;display:block;margin-top:10px;">
        Example: 3 days, 6 months, 12 months
    </small>
</div>
        <div class="filter-card">
          <h5>Facilities</h5>
          <?php foreach($facilityOptions as $option): ?>
            <label><input type="checkbox" name="facilities[]" value="<?php echo $option; ?>" <?php if(in_array($option,$filters)) echo 'checked'; ?>> <?php echo $option; ?></label>
          <?php endforeach; ?>
        </div>
        <div class="filter-card">
          <h5>Safety & Security</h5>
          <?php foreach($safetyOptions as $option): ?>
            <label><input type="checkbox" name="safety[]" value="<?php echo $option; ?>" <?php if(in_array($option,$safety)) echo 'checked'; ?>> <?php echo $option; ?></label>
          <?php endforeach; ?>
        </div>
        <div class="filter-card">
          <h5>Food</h5>
          <?php foreach($foodOptions as $option): ?>
            <label><input type="checkbox" name="food[]" value="<?php echo $option; ?>" <?php if(in_array($option,$food)) echo 'checked'; ?>> <?php echo $option; ?></label>
          <?php endforeach; ?>
        </div>
        <div class="filter-card">
          <h5>Timing</h5>
          <?php foreach($timingOptions as $option): ?>
            <label><input type="checkbox" name="timing[]" value="<?php echo $option; ?>" <?php if(in_array($option,$timing)) echo 'checked'; ?>> <?php echo $option; ?></label>
          <?php endforeach; ?>
        </div>
      </div>
      <div style="margin-top:22px;display:flex;gap:12px;flex-wrap:wrap;">
    <button type="submit" class="btn btn-primary">
         <i class="fas fa-magic"></i> Find Room
    </button>
        <a href="guest_dashboard.php" class="btn btn-outline-light">Reset</a>
      </div>
    </form>
  </div>

  <?php if(count($pgs)): ?>

        <div class="panel" style="margin-top:16px;">
          <h3>PGs Available</h3>
        </div>
        <div class="card-grid">
          <?php foreach($pgs as $index => $pg): ?>
            <?php
              $images = [];
              if(!empty($pg['pg_images'])){
                  $images = array_filter(array_map('trim', explode(',', $pg['pg_images'])));
              }
              $preview = count($images) ? 'uploads/'.htmlspecialchars($images[0]) : 'https://via.placeholder.com/520x320?text=No+Image';
            ?>
            <div class="pg-card">
              <div class="top" style="background-image:url('<?php echo $preview; ?>');">
                <div class="status-badge <?php echo ($pg['total_available_beds'] ?? $pg['available_beds'] ?? 0) > 0 ? 'available' : 'full'; ?>">
                  <?php echo ($pg['total_available_beds'] ?? $pg['available_beds'] ?? 0) > 0 ? 'Available' : 'Full'; ?>
                </div>
              </div>
              <div class="body">
                <h4><?php echo htmlspecialchars($pg['pg_name']); ?></h4>
                <div class="meta"><span><i class="fas fa-map-marker-alt"></i> <?php echo htmlspecialchars($pg['location']); ?> • <?php echo htmlspecialchars($pg['address']); ?></span><span>₹ <?php echo number_format($pg['min_price'] ?? $pg['rent']); ?>/mo</span></div>
                <div class="details">
                  <span><i class="fas fa-bed"></i> Total beds: <?php echo htmlspecialchars($pg['total_beds']); ?></span>
                  <span><i class="fas fa-check-circle"></i> Available: <?php echo htmlspecialchars($pg['total_available_beds'] ?? $pg['available_beds']); ?></span>
                </div>
                <div class="tags">
                  <?php
                    $parts = array_filter(array_map('trim', explode(',', $pg['facilities'])));
                    $showTags = array_slice($parts,0,3);
                    foreach($showTags as $tag):
                  ?>
                    <span class="tag"><?php echo htmlspecialchars($tag); ?></span>
                  <?php endforeach; ?>
                </div>
                <?php if(!empty($pg['rooms'])): ?>
                  <div class="tags" style="margin-top:12px;">
                    <?php foreach($pg['rooms'] as $room): ?>
                      <span class="tag"><?php echo htmlspecialchars($room['room_name']); ?> - ₹ <?php echo number_format($room['room_price']); ?>
                        <?php if(!empty($room['facilities'])): ?>
                          (<?php echo htmlspecialchars(implode(', ', $room['facilities'])); ?>)
                        <?php endif; ?>
                      </span>
                    <?php endforeach; ?>
                  </div>
                <?php endif; ?>
                <div class="footer">
                  <a href="guest_pg_details.php?pg_id=<?php echo $pg['id']; ?>" class="btn-view">View Details</a>
                  <a href="guest_owner_details.php?pg_id=<?php echo $pg['id']; ?>" class="btn-view">View Owner Details</a>
                  <a href="guest_pg_details.php?pg_id=<?php echo $pg['id']; ?>#book" class="btn-book">Book Now</a>
                </div>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
  <?php else: ?>
      <div class="empty-state">
        <i class="fas fa-search" style="font-size: 3rem; color: var(--muted); margin-bottom: var(--spacing-md);"></i>
        <h4 style="color: var(--text); margin-bottom: var(--spacing-sm);">No PGs found</h4>
        <p>Try adjusting your filters to see more results.</p>
      </div>
  <?php endif; ?>
  <?php endif; ?>
</div>
<script>
const minSlider = document.getElementById("price_min");
const maxSlider = document.getElementById("price_max");

const minValue = document.getElementById("minPriceValue");
const maxValue = document.getElementById("maxPriceValue");

function updatePrices(){
    let min = parseInt(minSlider.value);
    let max = parseInt(maxSlider.value);

    // Prevent minimum going above maximum
    if(min >= max){
       min = max - 500;
       minSlider.value = min;
    }

    minValue.innerHTML = "₹ " + min;
    maxValue.innerHTML = "₹ " + max;
}

minSlider.addEventListener("input", updatePrices);
maxSlider.addEventListener("input", updatePrices);

updatePrices();
</script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
