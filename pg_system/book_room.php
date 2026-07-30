<?php
session_start();
require "db.php";

if(!isset($_SESSION['guest'])){
    header("Location: guest_login.php");
    exit();
}

$guestEmail = $conn->real_escape_string($_SESSION['guest']);
$guest = $conn->query("SELECT * FROM guests WHERE email='$guestEmail'")->fetch_assoc();
if(!$guest){
    header("Location: guest_login.php");
    exit();
}
$room_id = intval($_GET['room_id'] ?? $_POST['room_id'] ?? 0);
$message = '';

$room = null;
$pg = null;
if($room_id){
    $room = $conn->query("SELECT * FROM rooms WHERE id=$room_id")->fetch_assoc();
    if($room){
        $pg = $conn->query("SELECT * FROM pg_listings WHERE id=".intval($room['pg_id']))->fetch_assoc();
    }
}

function hasBookingColumn($conn, $column) {
    $result = $conn->query("SHOW COLUMNS FROM bookings LIKE '$column'");
    return $result && $result->num_rows > 0;
}

function bookingFieldName($conn) {

    /* prefer guest_id first */
    if(hasBookingColumn($conn,'guest_id'))
        return 'guest_id';

    if(hasBookingColumn($conn,'user_id'))
        return 'user_id';

    if(hasBookingColumn($conn,'user_name'))
        return 'user_name';

    return null;
}

function bookingDateColumnExists($conn) {
    return hasBookingColumn($conn, 'date');
}

function bookingStatusColumnExists($conn) {
    return hasBookingColumn($conn, 'status');
}

if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['book_room'])){
    $room_id = intval($_POST['room_id']);
    $phone = trim($_POST['phone']);
    $guest_id = intval($guest['id']);

    if(!$room_id || !$guest_id || $phone === ''){
        $message = 'Please enter a valid phone number and choose a room.';
    } else {
        $conn->begin_transaction();
        try {
            $stmt = $conn->prepare("SELECT * FROM rooms WHERE id = ? FOR UPDATE");
            $stmt->bind_param('i', $room_id);
            $stmt->execute();
            $roomResult = $stmt->get_result();
            $room = $roomResult->fetch_assoc();

            if(!$room){
                throw new Exception('Selected room not found.');
            }

            if(intval($room['available_beds']) <= 0 || $room['status'] !== 'Available'){
                throw new Exception('This room is not available for booking.');
            }

            $nextBeds = intval($room['available_beds']) - 1;
            $nextStatus = $nextBeds === 0 ? 'Full' : 'Available';

            $bookingField = bookingFieldName($conn);
            $statusColumn = bookingStatusColumnExists($conn);
            $dateColumn = bookingDateColumnExists($conn);
            $hasGuestName = hasBookingColumn($conn, 'guest_name');
            $hasPhone = hasBookingColumn($conn, 'phone');

            $insertFields = ['room_id'];
            $placeholders = ['?'];
            $types = 'i';
            $params = [$room_id];

            if($bookingField){
                $insertFields[] = $bookingField;
                $placeholders[] = '?';
                if($bookingField === 'user_name'){
                    $types .= 's';
                    $params[] = $guest['name'];
                } else {
                    $types .= 'i';
                    $params[] = $guest_id;
                }
            }

            if($hasGuestName){
                $insertFields[] = 'guest_name';
                $placeholders[] = '?';
                $types .= 's';
                $params[] = $guest['name'];
            }

            if($hasPhone){
                $insertFields[] = 'phone';
                $placeholders[] = '?';
                $types .= 's';
                $params[] = $phone;
            }

            if($statusColumn){
                $insertFields[] = 'status';
                $placeholders[] = '?';
                $types .= 's';
                $params[] = 'Pending';
            }

            if($dateColumn){
                $insertFields[] = 'date';
                $placeholders[] = '?';
                $types .= 's';
                $params[] = date('Y-m-d H:i:s');
            }

            $insertSql = "INSERT INTO bookings (" . implode(',', $insertFields) . ") VALUES (" . implode(',', $placeholders) . ")";
            $stmt = $conn->prepare($insertSql);
            if(!$stmt){
                throw new Exception('Booking could not be created.');
            }
            $stmt->bind_param($types, ...$params);
            $stmt->execute();

            $stmt = $conn->prepare("UPDATE rooms SET available_beds = available_beds - 1, status = ? WHERE id = ?");
            $stmt->bind_param('si', $nextStatus, $room_id);
            $stmt->execute();

            $stmt = $conn->prepare("UPDATE pg_listings SET available_beds = GREATEST(available_beds - 1, 0) WHERE id = ?");
            $stmt->bind_param('i', $room['pg_id']);
            $stmt->execute();

            $conn->commit();
            header("Location: guest_bookings.php?booked=1");
            exit();
        } catch(Exception $e) {
            $conn->rollback();
            $message = $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html>
<head>
<title>Book Room</title>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<style>
body{font-family:'Inter',sans-serif;background:#f1f5f9;color:#0f172a;margin:0;padding:0;}
.container{max-width:900px;margin:40px auto;padding:20px;}
.card{background:#fff;border-radius:24px;box-shadow:0 20px 70px rgba(15,23,42,.12);padding:30px;}
.card h2{margin-bottom:18px;}
.form-control{border-radius:14px;border:1px solid #cbd5e1;height:52px;}
.btn-primary{border-radius:14px;padding:12px 18px;}
.alert{border-radius:14px;}
.room-summary{background:#f8fafc;padding:18px;border-radius:18px;margin-bottom:24px;}
.room-summary div{margin-bottom:8px;}
.back-link{display:inline-block;margin-bottom:18px;color:#2563eb;text-decoration:none;}
</style>
</head>
<body>
<div class="container">
  <a class="back-link" href="<?php echo $pg ? 'guest_pg_details.php?pg_id='.intval($pg['id']) : 'guest_dashboard.php'; ?>">← Back to PG details</a>
  <div class="card">
    <h2>Book Your Room</h2>
    <?php if($message): ?>
      <div class="alert alert-warning"><?php echo htmlspecialchars($message); ?></div>
    <?php endif; ?>
    <?php if($room && $pg): ?>
      <div class="room-summary">
        <div><strong>PG:</strong> <?php echo htmlspecialchars($pg['pg_name']); ?></div>
        <div><strong>Room:</strong> <?php echo htmlspecialchars($room['room_name']); ?></div>
        <div><strong>Beds:</strong> <?php echo htmlspecialchars($room['beds']); ?> | <strong>Price:</strong> ₹ <?php echo number_format($room['price']); ?></div>
        <div><strong>Status:</strong> <?php echo htmlspecialchars($room['status']); ?></div>
        <div><strong>Available Beds:</strong> <?php echo htmlspecialchars($room['available_beds']); ?></div>
      </div>
      <form method="post">
        <input type="hidden" name="room_id" value="<?php echo intval($room['id']); ?>">
        <div class="mb-3">
          <label class="form-label">Guest Name</label>
          <input type="text" class="form-control" value="<?php echo htmlspecialchars($guest['name']); ?>" readonly>
        </div>
        <div class="mb-3">
          <label class="form-label">Email</label>
          <input type="email" class="form-control" value="<?php echo htmlspecialchars($guest['email']); ?>" readonly>
        </div>
        <div class="mb-3">
          <label class="form-label">Phone Number</label>
          <input type="text" name="phone" class="form-control" placeholder="Enter your phone number" value="<?php echo htmlspecialchars($guest['phone'] ?? ''); ?>" required>
        </div>
        <button type="submit" name="book_room" class="btn btn-primary">Confirm Booking</button>
      </form>
    <?php else: ?>
      <div class="alert alert-danger">Room not found. Please go back and select a valid room.</div>
    <?php endif; ?>
  </div>
</div>
</body>
</html>
