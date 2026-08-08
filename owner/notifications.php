<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

session_start();
require_once __DIR__ . '/../db.php';
require "owner_module_helpers.php";

header("Cache-Control: no-cache, no-store, must-revalidate");
header("Pragma: no-cache");
header("Expires: 0");

if(!isset($_SESSION['owner'])){
    header("Location: owner_login.php");
    exit();
}

ownerEnsureOwnerModuleSchema($conn);

$email = $_SESSION['owner'];
$stmt = $conn->prepare("SELECT id, name FROM owners WHERE email=?");
$stmt->bind_param("s", $email);
$stmt->execute();
$owner = $stmt->get_result()->fetch_assoc();

if(!$owner){
    header("Location: owner_login.php");
    exit();
}

$owner_id = intval($_SESSION['owner_id'] ?? 0);
if ($owner_id <= 0 || $owner_id !== intval($owner['id'])) {
    $owner_id = intval($owner['id']);
    $_SESSION['owner_id'] = $owner_id;
}

$notificationId = intval($_GET['notification_id'] ?? 0);
$bookingId = intval($_GET['booking_id'] ?? 0);
if ($notificationId > 0) {
    $markStmt = $conn->prepare("UPDATE notifications SET status='Read', is_read = 1 WHERE id=? AND owner_id=?");
    $markStmt->bind_param("ii", $notificationId, $owner_id);
    $markStmt->execute();

    if ($bookingId > 0 && ownerColumnExists($conn, 'bookings', 'owner_status')) {
        $bookingSeenStmt = $conn->prepare("UPDATE bookings SET owner_status = 'seen' WHERE id = ?");
        if ($bookingSeenStmt) {
            $bookingSeenStmt->bind_param("i", $bookingId);
            $bookingSeenStmt->execute();
        }
    }

    if ($bookingId > 0) {
        header("Location: owner_booking_requests.php?id=" . $bookingId);
        exit();
    }
}

$stmt = $conn->prepare("SELECT * FROM notifications WHERE owner_id=? ORDER BY created_at DESC, id DESC");
$stmt->bind_param("i", $owner_id);
$stmt->execute();
$notifications = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
?>
<!DOCTYPE html>
<html>
<head>
<title>Notifications</title>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<style>
body{background:#eef4fb;font-family:'Segoe UI',sans-serif;color:#0f172a;}
.topbar{background:linear-gradient(90deg,#2563eb,#06b6d4);color:#fff;padding:20px 0;margin-bottom:34px;}
.panel{max-width:900px;margin:auto;background:#fff;border-radius:18px;box-shadow:0 22px 50px rgba(15,23,42,.10);padding:24px;}
.notification{border:1px solid #e2e8f0;border-radius:14px;padding:16px;margin-bottom:12px;background:#fff;}
.notification.unread{background:#eff6ff;border-color:#bfdbfe;}
.message{font-weight:650;}
.time{color:#64748b;font-size:.86rem;margin-top:4px;}
.btn{border-radius:12px;}
</style>
</head>
<body>
<div class="topbar">
  <div class="container d-flex justify-content-between align-items-center">
    <h4 class="mb-0"><i class="fas fa-bell me-2"></i>Notifications</h4>
    <a href="owner_dashboard.php" class="btn btn-light btn-sm">Dashboard</a>
  </div>
</div>

<div class="container mb-5">
  <div class="panel">
    <?php if(empty($notifications)): ?>
      <div class="text-center text-muted py-5">
        <i class="fas fa-bell-slash fa-2x mb-3"></i>
        <div>No notifications yet.</div>
      </div>
    <?php endif; ?>

    <?php foreach($notifications as $notification): ?>
      <a href="notifications.php?notification_id=<?php echo intval($notification['id']); ?>&booking_id=<?php echo intval($notification['booking_id'] ?? 0); ?>" class="notification <?php echo intval($notification['is_read'] ?? 0) === 0 ? 'unread' : ''; ?>" style="display:block;text-decoration:none;color:inherit;">
        <div class="d-flex justify-content-between gap-3">
          <div>
            <div class="message"><?php echo htmlspecialchars($notification['message']); ?></div>
            <div class="time"><?php echo date('d M Y, h:i A', strtotime($notification['created_at'])); ?></div>
          </div>
          <span class="badge <?php echo intval($notification['is_read'] ?? 0) === 0 ? 'text-bg-primary' : 'text-bg-secondary'; ?>">
            <?php echo intval($notification['is_read'] ?? 0) === 0 ? 'Unread' : 'Read'; ?>
          </span>
        </div>
      </a>
    <?php endforeach; ?>
  </div>
</div>
</body>
</html>
