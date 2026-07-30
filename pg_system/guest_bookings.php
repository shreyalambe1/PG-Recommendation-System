<?php
session_start();
require "db.php";

if(!isset($_SESSION['guest'])){
    header("Location: guest_login.php");
    exit();
}

$guestEmail = $_SESSION['guest'];

/* Get guest id */
$guestData = $conn->query("SELECT id FROM guests WHERE email='$guestEmail'");
$guest = $guestData->fetch_assoc();

if(!$guest){
    die("Guest not found");
}

$guest_id = $guest['id'];

/* BOOKINGS QUERY */
$sql="
SELECT
b.*,
r.room_name,
r.image AS room_image,
r.facilities AS room_facilities,
r.beds,
r.available_beds,

p.pg_name,
p.location,
p.address,
p.gender_allowed,
p.pg_images,
p.price_per_bed,
p.deposit
FROM bookings b
JOIN rooms r ON b.room_id = r.id
JOIN pg_listings p ON r.pg_id = p.id
WHERE b.guest_id = '$guest_id'
AND (b.status='Accepted' OR b.status='Confirmed')
ORDER BY b.id DESC
";
$result = $conn->query($sql);

if(!$result){
    die("Query Error: " . $conn->error);
}
?>

<!DOCTYPE html>
<html>
<head>
<title>My Bookings</title>
<style>
body{
font-family:Arial;
background:#f4f6f9;
padding:20px;
}

.card{
background:#fff;
padding:20px;
margin:20px auto;
width:750px;
border-radius:12px;
box-shadow:0 3px 10px rgba(0,0,0,0.1);
}

img{
width:100%;
height:250px;
object-fit:cover;
border-radius:10px;
margin-bottom:10px;
}

.status{
padding:6px 12px;
background:green;
color:white;
border-radius:20px;
display:inline-block;
}
</style>
</head>
<body>

<h2 align="center">My Approved Bookings</h2>

<?php
if($result->num_rows > 0){

while($row = $result->fetch_assoc()){

$pgImg = !empty($row['pg_images']) ? explode(',', $row['pg_images'])[0] : '';
$roomImg = !empty($row['image']) ? $row['image'] : $pgImg;
?>

<div class="card">

<h3><?php echo $row['pg_name']; ?></h3>

<!-- PG IMAGE -->
<?php
$pgImg = !empty($row['pg_images']) ? explode(',', $row['pg_images'])[0] : '';
$roomImg = !empty($row['room_image']) ? $row['room_image'] : $pgImg;
?>

<img src="uploads/<?php echo trim($pgImg); ?>">

<!-- ROOM IMAGE -->
<img src="uploads/<?php echo trim($roomImg); ?>">

<p><b>Room:</b> <?php echo $row['room_name']; ?></p>

<p><b>Location:</b> <?php echo $row['location']; ?></p>

<p><b>Address:</b> <?php echo $row['address']; ?></p>

<p><b>Gender Allowed:</b> <?php echo $row['gender_allowed']; ?></p>

<p><b>Price Per Bed:</b> ₹<?php echo $row['price_per_bed']; ?></p>

<p><b>Deposit:</b> ₹<?php echo $row['deposit']; ?></p>

<p><b>Beds:</b> <?php echo $row['beds']; ?></p>

<p><b>Available Beds:</b> <?php echo $row['available_beds']; ?></p>

<p><b>Room Facilities:</b> <?php echo $row['room_facilities']; ?></p>

<span class="status"><?php echo $row['status']; ?></span>

</div>

<?php
}

}else{
    echo "<h3 align='center'>No Approved Bookings Found</h3>";
}
?>

</body>
</html>