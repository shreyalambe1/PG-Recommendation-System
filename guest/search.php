<?php
session_start();
require_once __DIR__ . "/../config/db.php";

$location = trim($_GET['location'] ?? '');

/* Fetch PGs only from selected location */
$sql = "
SELECT
    p.id AS pg_id,
    p.pg_name,
    p.location,
    p.address,
    p.facilities,
    p.pg_images,
    p.total_beds,
    p.available_beds,
    MIN(r.price) AS min_price
FROM pg_listings p
JOIN rooms r ON r.pg_id = p.id
WHERE r.available_beds > 0
";

if($location != ''){
    $sql .= " AND p.location LIKE ?";
}



$stmt = $conn->prepare($sql);

if($location != ''){
    $searchLocation = "%".$location."%";
    $stmt->bind_param("s", $searchLocation);
}

$stmt->execute();
$result = $stmt->get_result();

$pgs = [];

while($row = $result->fetch_assoc()){
    $pgs[] = $row;
}
?>

<!DOCTYPE html>
<html>
<head>
<title>PG Search Result</title>

<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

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

.section-title{
    margin-top:30px;
    margin-bottom:20px;
    font-weight:bold;
}

</style>

</head>

<body>

<div class="container py-5">

<h2 class="text-center mb-4">
PG Search Results
</h2>

<?php if($location != ''): ?>
<h4 class="text-primary text-center mb-4">
Location : <?php echo htmlspecialchars($location); ?>
</h4>
<?php endif; ?>

<div class="row">
<div class="d-flex justify-content-between align-items-center mb-4">

    <h4 class="text-primary m-0">
        Location : <?php echo htmlspecialchars($location); ?>
    </h4>

    <form method="GET" action="" class="d-flex gap-2">

        <input type="hidden"
               name="location"
               value="<?php echo htmlspecialchars($location); ?>">

        <select name="sort" class="form-select">

            <option value="low_high"
                <?php echo (($_GET['sort'] ?? 'low_high') == 'low_high') ? 'selected' : ''; ?>>
                Price: Low to High
            </option>

            <option value="high_low"
                <?php echo (($_GET['sort'] ?? '') == 'high_low') ? 'selected' : ''; ?>>
                Price: High to Low
            </option>

        </select>

        <button type="submit" class="btn btn-primary">
            Apply
        </button>

    </form>

</div>
<?php if(count($pgs) > 0): ?>

<?php foreach($pgs as $pg): ?>

<div class="col-md-4">

<div class="card shadow mb-4">

<?php
$images = explode(',', $pg['pg_images']);
$img = trim($images[0] ?? 'default.jpg');
?>

<img src="uploads/<?php echo htmlspecialchars($img); ?>" alt="PG Image">

<div class="card-body">

<h5>
<?php echo htmlspecialchars($pg['pg_name']); ?>
</h5>

<p>
<b>Location:</b>
<?php echo htmlspecialchars($pg['location']); ?>
</p>

<p>
<b>Address:</b>
<?php echo htmlspecialchars($pg['address']); ?>
</p>

<p>
<b>Available Beds:</b>
<?php echo $pg['available_beds']; ?>
</p>

<p>
<b>Starting Price:</b>
₹<?php echo number_format($pg['min_price']); ?>/month
</p>

<a href="guest_pg_details.php?pg_id=<?php echo $pg['pg_id']; ?>"
class="btn btn-primary w-100">
View Details
</a>

</div>

</div>

</div>

<?php endforeach; ?>

<?php else: ?>

<div class="col-12">

<div class="alert alert-danger text-center">
No PG Found In Selected Location
</div>

</div>

<?php endif; ?>

</div>

<div class="text-center mt-4">
<a href="guest_dashboard.php" class="btn btn-secondary">
Back To Search
</a>
</div>

</div>

</body>
</html>