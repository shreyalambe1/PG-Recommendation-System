<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

session_start();
require_once __DIR__ . '/../db.php';

if(!isset($_SESSION['owner'])){
    header("Location: owner_login.php");
    exit();
}

$email = $_SESSION['owner'];
$stmt = $conn->prepare("SELECT * FROM owners WHERE email=?");
$stmt->bind_param("s", $email);
$stmt->execute();
$owner = $stmt->get_result()->fetch_assoc();

if(!$owner){
    header("Location: owner_login.php");
    exit();
}

$imageName = trim($owner['profile_image'] ?? '');

if ($imageName !== '') {
    // Physical file location
    $imageFile = __DIR__ . '/../uploads/' . $imageName;

    // Browser URL
    $imagePath = '../uploads/' . $imageName;

    if (!file_exists($imageFile)) {
        $imagePath = '../uploads/default.png';
    }
} else {
    $imagePath = '../uploads/default.png';
}
?>
<!DOCTYPE html>
<html>
<head>
<title>Owner Profile</title>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<style>
body{background:#eef4fb;font-family:'Segoe UI',sans-serif;color:#0f172a;}
.topbar{background:linear-gradient(90deg,#2563eb,#06b6d4);color:#fff;padding:20px 0;margin-bottom:34px;}
.profile-card{max-width:960px;margin:auto;background:#fff;border-radius:18px;box-shadow:0 22px 50px rgba(15,23,42,.10);overflow:hidden;}
.profile-left{background:#f8fafc;border-right:1px solid #e2e8f0;padding:34px;text-align:center;}
.profile-img{width:170px;height:170px;border-radius:50%;object-fit:cover;border:6px solid #fff;box-shadow:0 12px 28px rgba(15,23,42,.14);}
.profile-right{padding:34px;}
.detail-row{padding:14px 0;border-bottom:1px solid #e2e8f0;}
.detail-label{font-size:.88rem;font-weight:700;color:#64748b;}
.btn{border-radius:12px;}
@media(max-width:768px){.profile-left{border-right:0;border-bottom:1px solid #e2e8f0;}.profile-right{padding:24px;}}
</style>
</head>
<body>
<div class="topbar">
  <div class="container d-flex justify-content-between align-items-center">
    <h4 class="mb-0"><i class="fas fa-user-circle me-2"></i>Owner Profile</h4>
    <a href="owner_dashboard.php" class="btn btn-light btn-sm">Dashboard</a>
  </div>
</div>

<div class="container mb-5">
  <div class="profile-card">
    <div class="row g-0">
      <div class="col-md-4 profile-left">
        <img src="<?php echo htmlspecialchars($imagePath); ?>" class="profile-img" alt="Owner profile image">
        <h4 class="mt-3 mb-1"><?php echo htmlspecialchars($owner['name'] ?? 'Owner'); ?></h4>
        <p class="text-muted mb-0"><?php echo htmlspecialchars($owner['email'] ?? ''); ?></p>
      </div>
      <div class="col-md-8 profile-right">
        <div class="d-flex justify-content-between align-items-center mb-3">
          <h5 class="mb-0">Profile Details</h5>
          <a href="edit_profile.php" class="btn btn-primary btn-sm"><i class="fas fa-pen me-1"></i>Edit Profile</a>
        </div>

        <div class="detail-row">
          <div class="detail-label">Name</div>
          <div><?php echo htmlspecialchars($owner['name'] ?? ''); ?></div>
        </div>
        <div class="detail-row">
          <div class="detail-label">Email</div>
          <div><?php echo htmlspecialchars($owner['email'] ?? ''); ?></div>
        </div>
        <div class="detail-row">
          <div class="detail-label">Phone</div>
          <div><?php echo htmlspecialchars($owner['phone'] ?? ''); ?></div>
        </div>
        <div class="detail-row">
          <div class="detail-label">Business Name</div>
          <div><?php echo htmlspecialchars($owner['business_name'] ?? 'Not added'); ?></div>
        </div>
        <div class="detail-row">
          <div class="detail-label">Location</div>
          <div><?php echo htmlspecialchars($owner['location'] ?? 'Not added'); ?></div>
        </div>
      </div>
    </div>
  </div>
</div>
</body>
</html>
