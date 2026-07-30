<?php
session_start();

if (!isset($_SESSION['guest'])) {
    header("Location: guest_login.php");
    exit();
}
?>
<!DOCTYPE html>
<html>
<head>
<title>Booking Success</title>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<style>
body{margin:0;background:#f1f5f9;font-family:'Inter',sans-serif;color:#0f172a}
.wrap{max-width:760px;margin:60px auto;padding:20px}
.card{background:#fff;border-radius:24px;box-shadow:0 20px 70px rgba(15,23,42,.12);padding:36px;text-align:center}
.title{font-size:2rem;font-weight:700;margin-bottom:12px}
.text{color:#475569;margin-bottom:28px}
.actions{display:flex;justify-content:center;gap:12px;flex-wrap:wrap}
.btn{border-radius:14px;padding:12px 18px}
</style>
</head>
<body>
<div class="wrap">
  <div class="card">
    <div class="title">Booking Requested</div>
    <div class="text">Your booking request was submitted successfully and is waiting for owner approval.</div>
    <div class="actions">
      <a href="guest_bookings.php" class="btn btn-primary">View My Bookings</a>
      <a href="guest_dashboard.php" class="btn btn-outline-primary">Back to Search</a>
    </div>
  </div>
</div>
</body>
</html>
