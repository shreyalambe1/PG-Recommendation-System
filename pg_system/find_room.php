<?php
session_start();
require "db.php";

if(!isset($_SESSION['guest'])){
header("Location: guest_login.php");
exit();
}

$gender=$_GET['gender'] ?? "";
$location=$_GET['location'] ?? "";
$budget=isset($_GET['price_max']) ? intval($_GET['price_max']) : 12000;
$requirements=$_GET['facilities'] ?? [];

$sql="
SELECT
p.id as pg_id,
p.pg_name,
p.location,
p.address,
p.pg_images,
p.gender_allowed,

r.id as room_id,
r.room_name,
r.price,
r.available_beds,
r.facilities

FROM pg_listings p
JOIN rooms r ON p.id=r.pg_id

WHERE r.available_beds>0
AND r.status='Available'
";

if($location!=""){
$sql.=" AND p.location='$location'";
}

/* FIXED gender matching */
if($gender!=""){
if(strtolower($gender)=="female"){
$sql.=" AND (
LOWER(p.gender_allowed)='female'
OR LOWER(p.gender_allowed)='girls'
)";
}

elseif(strtolower($gender)=="male"){
$sql.=" AND (
LOWER(p.gender_allowed)='male'
OR LOWER(p.gender_allowed)='boys'
)";
}
}

$result=$conn->query($sql);

$rooms=[];

/* knapsack-style scoring */
while($row=$result->fetch_assoc()){

if($row['price']>$budget){
continue;
}

$score=100;

/* lower price higher score */
$score += (15000-$row['price'])/100;

/* facility bonus */
$roomFacilities=array_map(
'trim',
explode(',',$row['facilities'])
);

foreach($requirements as $req){
if(in_array($req,$roomFacilities)){
$score += 25;
}
}

$row['score']=$score;
$rooms[]=$row;
}

/* sort best first */
usort($rooms,function($a,$b){
return $b['score']-$a['score'];
});
?>
<!DOCTYPE html>
<html>
<head>
<title>Recommended Rooms</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

<style>
body{
background:#f2f6fb;
padding:40px;
font-family:Arial;
}
.box{
max-width:1200px;
margin:auto;
}
.cards{
display:grid;
grid-template-columns:repeat(auto-fit,minmax(320px,1fr));
gap:25px;
}
.card{
background:white;
border:none;
border-radius:18px;
overflow:hidden;
box-shadow:0 4px 18px rgba(0,0,0,.08);
}
.img{
height:220px;
background-size:cover;
background-position:center;
}
.card-body{
padding:25px;
}
.tag{
display:inline-block;
background:#eef3ff;
padding:6px 12px;
border-radius:20px;
margin:4px;
}
</style>
</head>
<body>

<div class="box">

<h2>Recommended Rooms</h2>
<a href="guest_dashboard.php" class="btn btn-outline-primary mb-4">
Back
</a>

<?php if(count($rooms)>0){ ?>

<div class="cards">

<?php foreach($rooms as $r):

$imgs=[];
if($r['pg_images']){
$imgs=explode(',',$r['pg_images']);
}

$img=!empty($imgs[0])
? "uploads/".trim($imgs[0])
: "https://via.placeholder.com/600x300";
?>

<div class="card">

<div class="img"
style="background-image:url('<?php echo $img;?>')">
</div>

<div class="card-body">

<h4>
<?php echo $r['pg_name']; ?>
</h4>

<p>
📍 <?php echo $r['location']; ?>
</p>

<p>
Room:
<?php echo $r['room_name']; ?>
</p>

<h5>
₹ <?php echo $r['price']; ?>/month
</h5>

<p>
Beds Available:
<?php echo $r['available_beds']; ?>
</p>

<?php
$f=array_slice(
array_map('trim',explode(',',$r['facilities'])),
0,
4
);

foreach($f as $x){
echo "<span class='tag'>$x</span>";
}
?>

<p class="mt-3">
Match Score:
<b><?php echo $r['score']; ?></b>
</p>

<a href="guest_pg_details.php?pg_id=<?php echo $r['pg_id']; ?>"
class="btn btn-primary">
Book Now
</a>

</div>
</div>

<?php endforeach; ?>

</div>

<?php } else { ?>

<div class="alert alert-warning">
No rooms found.
Increase budget or check database gender values.
</div>

<?php } ?>

</div>

</body>
</html>