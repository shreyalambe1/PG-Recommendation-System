<?php
session_start();
require_once __DIR__ . "/../config/db.php";



# =========================================================
# USER LOCATION
# =========================================================
$guestLat = $_SESSION['guest_lat'] ?? null;
$guestLon = $_SESSION['guest_lon'] ?? null;

# =========================================================
# FILTERS
# =========================================================
$location       = trim($_GET['location'] ?? '');
$gender         = trim($_GET['gender'] ?? '');
$workLocation   = trim($_GET['work_location'] ?? '');
$priceMin       = intval($_GET['price_min'] ?? 0);
$priceMax       = intval($_GET['price_max'] ?? 15000);
$facilities     = $_GET['facilities'] ?? [];
$stayDuration   = intval($_GET['stay_duration'] ?? 1);

# =========================================================
# DISTANCE FUNCTION (TSP)
# =========================================================
function distance($lat1, $lon1, $lat2, $lon2)
{
    $R = 6371;

    $dLat = deg2rad($lat2 - $lat1);
    $dLon = deg2rad($lon2 - $lon1);

    $a =
        sin($dLat / 2) * sin($dLat / 2) +
        cos(deg2rad($lat1)) *
        cos(deg2rad($lat2)) *
        sin($dLon / 2) *
        sin($dLon / 2);

    $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

    return $R * $c;
}

# =========================================================
# FETCH PG + ROOM DATA
# =========================================================
$sql = "
SELECT
    p.id AS pg_id,
    p.pg_name,
    p.city,
    p.address,
    p.gender,
    p.facilities AS pg_facilities,
    p.pg_images,
    p.latitude,
    p.longitude,
    p.total_beds,
    p.available_beds,
	

    r.id AS room_id,
    r.room_name,
    r.price,
    r.price_per_bed,
    r.available_beds AS room_available_beds,
    r.facilities AS room_facilities

FROM pg_listings p
INNER JOIN rooms r
    ON r.pg_id = p.id
WHERE r.available_beds > 0
AND r.status='Available'
";

$result = $conn->query($sql);

$rooms = [];

while ($row = $result->fetch_assoc()) {

    // STEP 1: FILTER BY USER BUDGET (ADD THIS)
    if ($row['price'] < $priceMin || $row['price'] > $priceMax) {
        continue;
    }

    $score = 0;

    // ==================================
    // DISTANCE (TSP)
    // ==================================

    $distanceKm = 999;

    if (
        !empty($guestLat) &&
        !empty($guestLon) &&
        !empty($row['latitude']) &&
        !empty($row['longitude'])
    ) {

        $distanceKm = distance(
            $guestLat,
            $guestLon,
            $row['latitude'],
            $row['longitude']
        );
    }

    $row['distance_km'] = round($distanceKm, 2);

    // nearest PG gets more score
    $score += max(0, 300 - ($distanceKm * 5));


    // ==================================
    // CONTEXT BASED LOCATION
    // ==================================

    if (!empty($location)) {

        if (
            stripos($row['city'], $location) !== false ||
            stripos($row['address'], $location) !== false
        ) {

            $score += 500;
        }
    }


    // ==================================
    // WORK LOCATION
    // ==================================

    if (!empty($workLocation)) {

        if (
            stripos($row['city'], $workLocation) !== false ||
            stripos($row['address'], $workLocation) !== false
        ) {

            $score += 400;
        }
    }


    // ==================================
    // GENDER MATCH
    // ==================================

   // ==================================
// GENDER FILTER
// ==================================

if (!empty($gender)) {

    $pgGender = strtolower(trim($row['gender']));
    $userGender = strtolower(trim($gender));

    if (
        $pgGender != $userGender &&
        $pgGender != 'both'
    ) {
        continue;
    }
}


    // ==================================
    // FACILITY MATCH
    // ==================================

    $allFacilities = strtolower(
        $row['pg_facilities'] . ',' .
        $row['room_facilities']
    );

    $matchedFacilities = 0;

foreach ($facilities as $facility) {

    if (
        strpos(
            $allFacilities,
            strtolower(trim($facility))
        ) !== false
    ) {

        $matchedFacilities++;
        $score += 150;
    }
}

/* Bonus when all facilities match */

if (
    count($facilities) > 0 &&
    $matchedFacilities == count($facilities)
) {
    $score += 500;
}


    // ==================================
    // KNAPSACK BUDGET LOGIC
    // ==================================

    if (
        $row['price'] >= $priceMin &&
        $row['price'] <= $priceMax
    ) {

        $score += 500;
    }
    else {

        $difference = abs(
            $row['price'] - $priceMax
        );

        $score += max(
            0,
            300 - ($difference / 100)
        );
    }


    // ==================================
    // AVAILABLE BEDS
    // ==================================

    $score += intval(
        $row['room_available_beds']
    ) * 25;


    // ==================================
    // LONG STAY BONUS
    // ==================================

    if ($stayDuration >= 6) {

        $score += 150;
    }

    $row['final_score'] = round($score);

    $rooms[] = $row;
}


// ==================================
// SORT
// ==================================

usort($rooms, function ($a, $b) {

    return $b['final_score']
        <=>
        $a['final_score'];

});


// ==================================
// REMOVE DUPLICATE PG
// ==================================

$seen = [];

$finalRooms = [];

foreach ($rooms as $room) {

    if (!isset($seen[$room['pg_id']])) {

        $seen[$room['pg_id']] = true;

        $finalRooms[] = $room;
    }
}

$rooms = $finalRooms;


// ==================================
// TOP 10 RECOMMENDATIONS
// ==================================

$recommendedRooms =
array_slice($rooms, 0, 10);

# =========================================================
# GROUP RECOMMENDATIONS
# =========================================================
$locationBased = [];
$facilityBased = [];
$budgetBased = [];

foreach ($rooms as $room) {

    # LOCATION BASED
    if (
        !empty($location) &&
        stripos($room['city'], $location) !== false
    ) {

        $locationBased[] = $room;
    }

    # FACILITY BASED
    # FACILITY BASED (Knapsack Style)

$allFacilities = strtolower(
    $room['pg_facilities'] . ',' .
    $room['room_facilities']
);

$matchedFacilities = 0;
$totalRequestedFacilities = count($facilities);

foreach ($facilities as $facility) {

    if (
        strpos(
            $allFacilities,
            strtolower(trim($facility))
        ) !== false
    ) {
        $matchedFacilities++;
    }
}

/*
   Show PG if:
   - all facilities matched
   - OR at least 70% matched
*/

if (
    $totalRequestedFacilities == 0 ||
    $matchedFacilities == $totalRequestedFacilities ||
    ($totalRequestedFacilities > 0 &&
     ($matchedFacilities / $totalRequestedFacilities) >= 0.7)
) {

    $room['matched_facilities'] = $matchedFacilities;

    $facilityBased[] = $room;
}

    # BUDGET BASED
    if (
        $room['price'] >= $priceMin &&
        $room['price'] <= $priceMax
    ) {

        $budgetBased[] = $room;
    }
	usort($budgetBased, function($a, $b) {
    return $a['price'] <=> $b['price'];
});
}
?>

<!DOCTYPE html>
<html>

<head>

<title>Smart PG Recommendation</title>

<meta charset="utf-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1">

<link
href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
rel="stylesheet">

<style>

body{
    background:#f4f7fb;
}

.card{
    border:none;
    border-radius:15px;
    overflow:hidden;
}

.card img{
    height:220px;
    object-fit:cover;
}

.badge{
    margin:2px;
}

.section-title{
    margin-top:50px;
    margin-bottom:20px;
    font-weight:bold;
}

</style>

</head>

<body>

<div class="container py-5">

<h1 class="text-center mb-5">
Smart PG Recommendation System
</h1>

<!-- ================================================= -->
<!-- LOCATION BASED -->
<!-- ================================================= -->

<?php if(!empty($locationBased)): ?>

<h3 class="section-title text-primary">
Location Based Recommendation :
<?php echo htmlspecialchars($location); ?>
</h3>

<div class="row">

<?php foreach($locationBased as $room): ?>

<div class="col-md-3">

<div class="card shadow mb-4">

<?php
$images = explode(',', $room['pg_images']);
$img = trim($images[0] ?? 'default.jpg');
?>

<img src="../uploads/<?php echo htmlspecialchars($img); ?>">

<div class="card-body">

<h5>
<?php echo htmlspecialchars($room['pg_name']); ?>
</h5>

<p>
<b>Location:</b>
<?php echo htmlspecialchars($room['city']); ?>
</p>

<p>
<b>Address:</b>
<?php echo htmlspecialchars($room['address']); ?>
</p>

<p>
<b>Price:</b>
₹<?php echo $room['price']; ?>
</p>




<br><br>
<a href="guest_pg_details.php?pg_id=<?php echo $room['pg_id']; ?>" class="btn btn-info w-100">
    View Details
</a>

</div>
</div>
</div>

<?php endforeach; ?>

</div>

<?php endif; ?>

<!-- ================================================= -->
<!-- FACILITY BASED -->
<!-- ================================================= -->

<?php if(!empty($facilityBased)): ?>

<h3 class="section-title text-success">
Facilities Based Recommendation
</h3>

<div class="row">

<?php foreach($facilityBased as $room): ?>

<div class="col-md-3">

<div class="card shadow mb-4">

<?php
$images = explode(',', $room['pg_images']);
$img = trim($images[0] ?? 'default.jpg');
?>

<img src="../uploads/<?php echo htmlspecialchars($img); ?>">

<div class="card-body">

<h5>
<?php echo htmlspecialchars($room['pg_name']); ?>
</h5>

<p>
<b>Facilities:</b>
<?php echo htmlspecialchars($room['room_facilities']); ?>
</p>

<p>
<b>Price:</b>
₹<?php echo $room['price']; ?>
</p>



<?php
$tags = explode(',', $room['room_facilities']);

foreach($tags as $tag):
?>

<span class="badge bg-success">
<?php echo trim($tag); ?>
</span>

<?php endforeach; ?>

<br><br>


<br><br>
<a href="guest_pg_details.php?pg_id=<?php echo $room['pg_id']; ?>" class="btn btn-info w-100">
    View Details
</a>

</div>
</div>
</div>

<?php endforeach; ?>

</div>

<?php endif; ?>

<!-- ================================================= -->
<!-- BUDGET BASED -->
<!-- ================================================= -->

<?php if(!empty($budgetBased)): ?>

<h3 class="section-title text-danger">
Budget Based Recommendation :
₹<?php echo $priceMin; ?> - ₹<?php echo $priceMax; ?>
</h3>

<div class="row">

<?php foreach($budgetBased as $room): ?>

<div class="col-md-3">

<div class="card shadow mb-4">

<?php
$images = explode(',', $room['pg_images']);
$img = trim($images[0] ?? 'default.jpg');
?>

<img src="../uploads/<?php echo htmlspecialchars($img); ?>">

<div class="card-body">

<h5>
<?php echo htmlspecialchars($room['pg_name']); ?>
</h5>

<p>
<b>Price:</b>
₹<?php echo $room['price']; ?>
</p>

<p>
<b>Location:</b>
<?php echo htmlspecialchars($room['address']); ?>
</p>





<br><br>
<a href="guest_pg_details.php?pg_id=<?php echo $room['pg_id']; ?>" class="btn btn-info w-100">
    View Details
</a>
</div>
</div>
</div>

<?php endforeach; ?>

</div>

<?php endif; ?>

<!-- ================================================= -->
<!-- NO RESULT -->
<!-- ================================================= -->

<?php if(
empty($locationBased) &&
empty($facilityBased) &&
empty($budgetBased)
): ?>

<div class="alert alert-danger text-center">

No Recommended PG Found

</div>

<?php endif; ?>

</div>

<!-- ================================================= -->
<!-- SAVE LIVE LOCATION -->
<!-- ================================================= -->

<script>

function saveLocation()
{
    if (navigator.geolocation)
    {
        navigator.geolocation.getCurrentPosition(function(position){

            fetch("save_location.php", {

                method: "POST",

                headers: {
                    "Content-Type":
                    "application/x-www-form-urlencoded"
                },

                body:
                    "lat=" + position.coords.latitude +
                    "&lon=" + position.coords.longitude
            });

        });
    }
}

saveLocation();

setInterval(saveLocation, 60000);

</script>

</body>
</html>