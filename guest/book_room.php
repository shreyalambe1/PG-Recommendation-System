<?php
ob_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);

session_start();
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/guest_module_helpers.php';

if (!isset($_SESSION['guest'])) {
    $requestedRoomId = intval($_GET['room_id'] ?? $_POST['room_id'] ?? 0);
    $query = ['redirect' => 'booking', 'message' => 'login_required'];
    if ($requestedRoomId > 0) {
        $query['room_id'] = $requestedRoomId;
    }
    header("Location: guest_login.php?" . http_build_query($query));
    exit();
}

guestEnsureBookingSchema($conn);

$guest = guestGetLoggedInGuest($conn, $_SESSION['guest']);
if (!$guest) {
    header("Location: guest_login.php");
    exit();
}

function guestEnsureNotificationsTable(mysqli $conn): void
{
    $conn->query("CREATE TABLE IF NOT EXISTS notifications (
        id INT AUTO_INCREMENT PRIMARY KEY,
        owner_id INT NOT NULL,
        message TEXT NOT NULL,
        booking_id INT NULL,
        is_read TINYINT NOT NULL DEFAULT 0,
        status ENUM('Unread','Read') NOT NULL DEFAULT 'Unread',
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
    )");
}

function bookingPrepare(mysqli $conn, string $sql): mysqli_stmt
{
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        error_log("book_room SQL prepare failed: " . $conn->error . " | SQL: " . $sql);
        die("SQL Error: " . htmlspecialchars($conn->error, ENT_QUOTES, 'UTF-8'));
    }

    return $stmt;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $room_id = intval($_POST['room_id']);
    $guest_name = $_POST['guest_name'];
    $phone = $_POST['phone'];
    $gender = $_POST['gender'];
    $beds_booked = intval($_POST['beds_booked']);
    $check_in = $_POST['check_in'];
    $check_out = $_POST['check_out'];
    $notes = $_POST['notes'];

    guestEnsureNotificationsTable($conn);

    $conn->begin_transaction();

    try {

        // Get room
        $stmt = bookingPrepare($conn, "
    SELECT r.available_beds, r.gender, p.owner_id
    FROM rooms r
    JOIN pg_listings p ON r.pg_id = p.id
    WHERE r.id = ? FOR UPDATE
");
        $stmt->bind_param("i", $room_id);
        $stmt->execute();
		$room = $stmt->get_result()->fetch_assoc();

if (!$room) {
    throw new Exception("Room not found");
}

$roomGender = strtolower(trim($room['gender']));
$guestGender = strtolower(trim($guest['gender'] ?? ''));

if ($roomGender !== $guestGender) {
    throw new Exception("Both genders are not allowed in the same room.");
}

        if ($room['available_beds'] < $beds_booked) {
            throw new Exception("Not enough beds available");
        }

        // Insert booking
        $bookingColumns = ['room_id', 'guest_name', 'phone', 'gender', 'beds_booked', 'check_in', 'check_out', 'notes', 'status'];
        $bookingValues = ['?', '?', '?', '?', '?', '?', '?', '?', "'Pending'"];
        $bookingParams = [$room_id, $guest_name, $phone, $gender, $beds_booked, $check_in, $check_out, $notes];
        $bookingTypes = 'isssisss';

        if (guestColumnExists($conn, 'bookings', 'user_id')) {
            $bookingColumns[] = 'user_id';
            $bookingValues[] = '?';
            $bookingParams[] = intval($guest['id'] ?? 0);
            $bookingTypes .= 'i';
        }

        if (guestColumnExists($conn, 'bookings', 'guest_id')) {
            $bookingColumns[] = 'guest_id';
            $bookingValues[] = '?';
            $bookingParams[] = intval($guest['id'] ?? 0);
            $bookingTypes .= 'i';
        }

        if (guestColumnExists($conn, 'bookings', 'user_name')) {
            $bookingColumns[] = 'user_name';
            $bookingValues[] = '?';
            $bookingParams[] = trim((string) ($_SESSION['user_name'] ?? $guest_name));
            $bookingTypes .= 's';
        }

        $stmt = bookingPrepare($conn, "
            INSERT INTO bookings (" . implode(', ', $bookingColumns) . ")
            VALUES (" . implode(', ', $bookingValues) . ")
        ");

        $stmt->bind_param($bookingTypes, ...$bookingParams);

        $stmt->execute();
        $booking_id = $conn->insert_id;

        // Notification
        $msg = "New booking request from " . $guest_name;

        $ownerId = intval($room['owner_id'] ?? 0);
        if ($ownerId > 0) {
            $stmt = bookingPrepare($conn, "
                INSERT INTO notifications (owner_id, message, booking_id)
                VALUES (?, ?, ?)
                ON DUPLICATE KEY UPDATE
                    message = VALUES(message),
                    is_read = 0,
                    status = 'Unread',
                    created_at = CURRENT_TIMESTAMP
            ");
            $stmt->bind_param("isi", $ownerId, $msg, $booking_id);
            $stmt->execute();
        }

        $conn->commit();

		} catch (Exception $e) {
    $conn->rollback();

    echo "
    <script>
        alert('" . addslashes($e->getMessage()) . "');
        window.history.back();
    </script>
    ";
    exit();
}

    // ✅ REDIRECT WITH SUCCESS MESSAGE
    header("Location: book_room.php?room_id=$room_id&success=1");
    exit;
}

// GET ROOM
$roomId = intval($_GET['room_id'] ?? 0);

$stmt = bookingPrepare($conn, "
    SELECT r.*, p.pg_name
    FROM rooms r
    JOIN pg_listings p ON r.pg_id = p.id
    WHERE r.id = ?
");
$stmt->bind_param("i", $roomId);
$stmt->execute();
$room = $stmt->get_result()->fetch_assoc();
?>

<!DOCTYPE html>
<html>
<head>
<title>Book Room</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>

<div class="container mt-5">
<div class="card p-4">

<h2>Book Beds</h2>

<!-- ✅ SUCCESS MESSAGE -->
<?php if (isset($_GET['success'])): ?>
<div class="alert alert-success">
    ✅ Booking request sent successfully. Please wait until owner accepts your request.
</div>
<?php endif; ?>

<?php if ($room): ?>

<p><b>PG:</b> <?php echo $room['pg_name']; ?></p>
<p><b>Available Beds:</b> <?php echo $room['available_beds']; ?></p>

<!-- ✅ FORM -->
<form method="post">

<input type="hidden" name="room_id" value="<?php echo $room['id']; ?>">

<div class="mb-3">
<label>Name</label>
<input type="text" name="guest_name" class="form-control" required>
</div>

<div class="mb-3">
<label>Phone</label>
<input type="text" name="phone" class="form-control" required>
</div>

<div class="mb-3">
<label>Gender</label>
<input type="text"
       class="form-control"
       value="<?php echo htmlspecialchars($guest['gender']); ?>"
       readonly>

<input type="hidden"
       name="gender"
       value="<?php echo htmlspecialchars($guest['gender']); ?>">
</div>

<div class="mb-3">
<label>Beds</label>
<input type="number" name="beds_booked" min="1" max="<?php echo $room['available_beds']; ?>" class="form-control">
</div>

<div class="mb-3">
<label>Check In</label>
<input type="date" name="check_in" class="form-control">
</div>

<div class="mb-3">
<label>Check Out</label>
<input type="date" name="check_out" class="form-control">
</div>

<div class="mb-3">
<label>Notes</label>
<textarea name="notes" class="form-control"></textarea>
</div>

<?php if (!isset($_GET['success'])): ?>
<button type="submit" class="btn btn-primary">Confirm Booking</button>
<?php endif; ?>

</form>

<?php else: ?>
<div class="alert alert-danger">Room not found</div>
<?php endif; ?>

</div>
</div>

<!-- ✅ HIDE FORM AFTER SUCCESS -->
<?php if (isset($_GET['success'])): ?>
<script>
document.querySelector("form").style.display = "none";
</script>
<?php endif; ?>

</body>
</html>
