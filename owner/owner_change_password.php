<?php
session_start();
require "db.php";

if(!isset($_SESSION['owner'])){
    header("Location: owner_login.php");
    exit();
}

$email = $_SESSION['owner'];
$stmt = $conn->prepare("SELECT id, password FROM owners WHERE email=?");
$stmt->bind_param("s", $email);
$stmt->execute();
$owner = $stmt->get_result()->fetch_assoc();

if(!$owner){
    header("Location: owner_login.php");
    exit();
}

$message = '';
$error = '';

if(isset($_POST['change_password'])){
    $current = trim($_POST['current_password']);
    $new = trim($_POST['new_password']);
    $confirm = trim($_POST['confirm_password']);

    if($current !== $owner['password']){
        $error = 'Current password is incorrect.';
    } elseif(!preg_match('/^(?=.*[A-Za-z])(?=.*\d).{6,}$/', $new)){
        $error = 'New password must be at least 6 characters and include a letter and number.';
    } elseif($new !== $confirm){
        $error = 'New passwords do not match.';
    } else {
        $stmt = $conn->prepare("UPDATE owners SET password=? WHERE id=?");
        $stmt->bind_param("si", $new, $owner['id']);
        if($stmt->execute()){
            $message = 'Password changed successfully.';
        } else {
            $error = 'Password update failed.';
        }
    }
}
?>
<!DOCTYPE html>
<html>
<head>
<title>Change Password</title>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<style>
body{background:#eef4fb;font-family:'Segoe UI',sans-serif;color:#0f172a;}
.topbar{background:linear-gradient(90deg,#2563eb,#06b6d4);color:#fff;padding:20px 0;margin-bottom:34px;}
.box{max-width:520px;margin:auto;background:#fff;border-radius:18px;box-shadow:0 22px 50px rgba(15,23,42,.10);padding:30px;}
.btn,.form-control{border-radius:12px;}
</style>
</head>
<body>
<div class="topbar">
  <div class="container d-flex justify-content-between align-items-center">
    <h4 class="mb-0"><i class="fas fa-key me-2"></i>Change Password</h4>
    <a href="owner_dashboard.php" class="btn btn-light btn-sm">Dashboard</a>
  </div>
</div>

<div class="container">
  <div class="box">
    <?php if($message): ?><div class="alert alert-success"><?php echo htmlspecialchars($message); ?></div><?php endif; ?>
    <?php if($error): ?><div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>
    <form method="post">
      <div class="mb-3">
        <label class="form-label">Current Password</label>
        <input type="password" name="current_password" class="form-control" required>
      </div>
      <div class="mb-3">
        <label class="form-label">New Password</label>
        <input type="password" name="new_password" class="form-control" required>
      </div>
      <div class="mb-4">
        <label class="form-label">Confirm New Password</label>
        <input type="password" name="confirm_password" class="form-control" required>
      </div>
      <button type="submit" name="change_password" class="btn btn-primary w-100">Update Password</button>
      <a href="owner_profile.php" class="btn btn-outline-secondary w-100 mt-2">Back to Profile</a>
    </form>
  </div>
</div>
</body>
</html>
