<?php
session_start();
require_once __DIR__ . "/../config/db.php";
require "guest_module_helpers.php";

if (!isset($_SESSION['guest'])) {
    header("Location: guest_login.php");
    exit();
}

guestEnsureBookingSchema($conn);
guestSyncInventory($conn);

$guest = guestGetLoggedInGuest($conn, $_SESSION['guest']);
if (!$guest) {
    die("Guest not found");
}

function guestBookingsBuildUploadUrl(string $storedPath): string
{
    $storedPath = trim(str_replace('\\', '/', $storedPath), '/');

    if ($storedPath === '') {
        return '';
    }

    // uploads folder is in project root: pg_system/uploads/
    return '/pg_system/uploads/' . implode(
        '/',
        array_map(
            'rawurlencode',
            array_filter(explode('/', $storedPath), static function ($part) {
                return $part !== '';
            })
        )
    );
}

$guestRefExpr = guestBookingGuestRefExpr($conn, 'b');
$guestField = guestBookingGuestField($conn);
$hasGuestName = guestColumnExists($conn, 'bookings', 'guest_name');
$roomNoExpr = guestRoomNoExpr('r');
$roomTypeExpr = guestRoomTypeExpr($conn, 'r');
$totalBedsExpr = guestRoomTotalBedsExpr($conn, 'r');

$conditions = [];
$params = [];
$types = '';

if ($guestField === 'guest_id' || $guestField === 'user_id') {
    $conditions[] = "$guestField = ?";
    $params[] = intval($guest['id']);
    $types .= 'i';
} elseif ($guestField === 'user_name') {
    $conditions[] = "b.user_name = ?";
    $params[] = $guest['name'];
    $types .= 's';
}

if ($hasGuestName) {
    $conditions[] = "b.guest_name = ?";
    $params[] = $guest['name'];
    $types .= 's';
}

if (!count($conditions)) {
    die("Booking table is missing a guest reference column.");
}

$bookingOwnershipSql = "
    SELECT b.id
    FROM bookings b
    WHERE b.id = ?
      AND (" . implode(' OR ', $conditions) . ")
    LIMIT 1
";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $bookingId = intval($_POST['booking_id'] ?? 0);
    $action = trim((string) ($_POST['guest_booking_action'] ?? ''));

    if ($bookingId > 0 && in_array($action, ['accept_agreement', 'pay_now'], true)) {
        $ownershipStmt = $conn->prepare($bookingOwnershipSql);
        $ownershipTypes = 'i' . $types;
        $ownershipParams = array_merge([$bookingId], $params);
        $ownershipStmt->bind_param($ownershipTypes, ...$ownershipParams);
        $ownershipStmt->execute();
        $ownedBooking = $ownershipStmt->get_result()->fetch_assoc();

        if ($ownedBooking) {
            if ($action === 'accept_agreement') {
                $acceptStmt = $conn->prepare("
                    UPDATE bookings
                    SET agreement_status = 'Accepted'
                    WHERE id = ?
                      AND LOWER(COALESCE(status, '')) IN ('approved', 'confirmed')
                      AND agreement_status IN ('Generated', 'Accepted')
                ");
                $acceptStmt->bind_param("i", $bookingId);
                $acceptStmt->execute();
                if ($acceptStmt->affected_rows > 0) {
                    guestSyncBookingWorkflowState($conn, $bookingId);
                    header("Location: guest_bookings.php?agreement_accepted=1");
                    exit();
                }
            } elseif ($action === 'pay_now') {
                $payStmt = $conn->prepare("
                    UPDATE bookings
                    SET payment_status = 'Paid',
                        last_payment_date = CURRENT_DATE
                    WHERE id = ?
                      AND LOWER(COALESCE(status, '')) IN ('approved', 'confirmed')
                      AND agreement_status = 'Accepted'
                ");
                $payStmt->bind_param("i", $bookingId);
                $payStmt->execute();
                if ($payStmt->affected_rows > 0) {
                    guestSyncBookingWorkflowState($conn, $bookingId);
                    header("Location: guest_bookings.php?payment_success=1");
                    exit();
                }
            }
        }

        header("Location: guest_bookings.php?action_failed=1");
        exit();
    }
}

$guestJoin = guestTableExists($conn, 'guests') && $guestRefExpr !== 'NULL'
    ? "LEFT JOIN guests g ON g.id = $guestRefExpr"
    : "";
$guestNameExpr = guestTableExists($conn, 'guests')
    ? "COALESCE(g.name, b.guest_name, 'Guest')"
    : "COALESCE(b.guest_name, 'Guest')";

$sql = "
    SELECT
        b.*,
        $guestNameExpr AS display_guest_name,
        $roomNoExpr AS room_no,
        $roomTypeExpr AS room_type,
        $totalBedsExpr AS total_beds,
        r.available_beds,
        GREATEST($totalBedsExpr - GREATEST(COALESCE(r.available_beds, 0), 0), 0) AS occupied_beds,
        r.price,
        COALESCE(NULLIF(r.price_per_bed, 0), CASE
            WHEN COALESCE(r.total_beds, r.beds, 0) > 0 THEN COALESCE(NULLIF(r.price_per_room, 0), NULLIF(r.price, 0), 0) / COALESCE(r.total_beds, r.beds, 1)
            ELSE COALESCE(NULLIF(r.price, 0), 0)
        END) AS room_price_per_bed,
        r.room_images,
        r.room_facilities,
        p.pg_name,
        p.location,
        p.address,
        p.gender_allowed,
        p.pg_images,
        p.price_per_bed,
        p.deposit,
        COALESCE(NULLIF(b.agreement_file, ''), NULLIF(b.agreement, ''), '') AS agreement_path,
        COALESCE(b.agreement_status, 'Pending') AS agreement_status,
        COALESCE(b.payment_status, 'Pending') AS payment_status
    FROM bookings b
    JOIN rooms r ON b.room_id = r.id
    JOIN pg_listings p ON r.pg_id = p.id
    $guestJoin
    WHERE (" . implode(' OR ', $conditions) . ")
    ORDER BY COALESCE(b.created_at, b.date) DESC, b.id DESC
";

$stmt = $conn->prepare($sql);
if (count($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$result = $stmt->get_result();
?>
<!DOCTYPE html>
<html>
<head>
<title>My Bookings</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<style>
body{font-family:'Inter',Arial,sans-serif;background:#f4f6f9;padding:24px}
.wrap{max-width:1100px;margin:auto}
.topbar{display:flex;justify-content:space-between;align-items:center;gap:16px;flex-wrap:wrap;margin-bottom:20px}
.card{background:#fff;padding:22px;margin:18px 0;border-radius:18px;box-shadow:0 8px 26px rgba(0,0,0,.08)}
.grid{display:grid;grid-template-columns:220px 1fr;gap:20px}
.image{width:100%;height:180px;object-fit:cover;border-radius:14px;background:#e2e8f0}
.meta{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px;margin-top:14px}
.meta-box{background:#f8fafc;border-radius:14px;padding:12px 14px}
.meta-box .label{color:#64748b;font-size:.82rem}
.meta-box .value{font-weight:700}
.tag{display:inline-flex;align-items:center;padding:8px 12px;border-radius:999px;font-weight:700;font-size:.84rem}
.pending{background:#fef3c7;color:#92400e}
.accepted{background:#dcfce7;color:#166534}
.rejected{background:#fee2e2;color:#991b1b}
.facility{display:inline-block;background:#eef3ff;padding:6px 10px;border-radius:999px;margin:4px;font-size:.82rem}
.workflow{display:flex;flex-wrap:wrap;gap:10px;margin-top:18px}
.workflow-badge{display:inline-flex;align-items:center;padding:8px 12px;border-radius:999px;font-size:.82rem;font-weight:700}
.workflow-pending{background:#fff7db;color:#a16207}
.workflow-generated{background:#dbeafe;color:#1d4ed8}
.workflow-complete{background:#dcfce7;color:#166534}
.action-row{display:flex;flex-wrap:wrap;gap:10px;margin-top:16px}
.action-row form{margin:0}
@media(max-width:768px){.grid{grid-template-columns:1fr}.meta{grid-template-columns:1fr}}
</style>
</head>
<body>
<div class="wrap">
  <div class="topbar">
    <div>
      <h2 class="mb-1">My Bed Bookings</h2>
      <div class="text-muted">Track pending, accepted, rejected, and cancelled bed requests.</div>
    </div>
    <a href="guest_dashboard.php" class="btn btn-outline-primary">Back to Search</a>
  </div>

  <?php if (isset($_GET['booked'])): ?>
    <div class="alert alert-success">Your bed request was submitted successfully and is waiting for owner approval.</div>
  <?php endif; ?>
  <?php if (isset($_GET['agreement_accepted'])): ?>
    <div class="alert alert-success">Agreement accepted successfully.</div>
  <?php endif; ?>
  <?php if (isset($_GET['payment_success'])): ?>
    <div class="alert alert-success">Payment marked as paid successfully.</div>
  <?php endif; ?>
  <?php if (isset($_GET['action_failed'])): ?>
    <div class="alert alert-warning">That booking action could not be completed right now.</div>
  <?php endif; ?>

  <?php if ($result->num_rows > 0): ?>
    <?php while ($row = $result->fetch_assoc()): ?>
      <?php
        $pgGallery = guestExplodeTags($row['pg_images'] ?? '');
$pgImage = count($pgGallery) ? trim($pgGallery[0]) : '';

$roomImage = '';

if (!empty($row['room_images'])) {
    $decodedImages = json_decode($row['room_images'], true);

    if (is_array($decodedImages) && !empty($decodedImages)) {
        $roomImage = trim((string)$decodedImages[0]);
    } else {
        $roomImage = trim((string)$row['room_images']);
    }
}

$displayImage = $roomImage !== '' ? $roomImage : $pgImage;
        $rawStatus = strtolower(trim((string) ($row['status'] ?? 'pending')));
        $canonicalStatus = guestCanonicalBookingStatus($row['status'] ?? 'pending');
        $statusClass = 'pending';
        if ($canonicalStatus === 'approved') {
            $statusClass = 'accepted';
        } elseif (in_array($canonicalStatus, ['rejected', 'cancelled'], true)) {
            $statusClass = 'rejected';
        }
        $statusLabel = guestBookingStatusLabel($row['status'] ?? 'pending');
        $agreementStatus = trim((string) ($row['agreement_status'] ?? 'Pending'));
        $paymentStatus = trim((string) ($row['payment_status'] ?? 'Pending'));
        $agreementUrl = guestBookingsBuildUploadUrl((string) ($row['agreement_path'] ?? ''));
        $pricePerBed = floatval($row['room_price_per_bed'] ?? ($row['price_per_bed'] ?? 0));
        $rentAmount = $pricePerBed * max(1, intval($row['beds_booked'] ?? 1));
      ?>
      <div class="card">
        <div class="grid">
		   <div>
            <?php if ($displayImage !== ''): ?>
            <img
    class="image"
    src="<?php echo htmlspecialchars(guestBookingsBuildUploadUrl($displayImage)); ?>"
    alt="Booking image"
>
   
            <?php else: ?>
              <div class="image"></div>
            <?php endif; ?>
          </div>
          <div>
            <div class="d-flex justify-content-between align-items-start gap-3 flex-wrap">
              <div>
                <h3 class="mb-1"><?php echo htmlspecialchars($row['pg_name']); ?></h3>
                <div class="text-muted"><?php echo htmlspecialchars($row['location']); ?>, <?php echo htmlspecialchars($row['address']); ?></div>
              </div>
              <span class="tag <?php echo $statusClass; ?>"><?php echo htmlspecialchars($statusLabel); ?></span>
            </div>

            <div class="meta">
              <div class="meta-box"><div class="label">Room No</div><div class="value"><?php echo htmlspecialchars($row['room_no']); ?></div></div>
              <div class="meta-box"><div class="label">Room Type</div><div class="value"><?php echo htmlspecialchars($row['room_type']); ?></div></div>
              <div class="meta-box"><div class="label">Beds Booked</div><div class="value"><?php echo max(1, intval($row['beds_booked'] ?? 1)); ?></div></div>
              <div class="meta-box"><div class="label">Price Per Bed</div><div class="value">₹ <?php echo number_format($pricePerBed, 2); ?></div></div>
              <div class="meta-box"><div class="label">Available Beds Now</div><div class="value"><?php echo intval($row['available_beds']); ?></div></div>
              <div class="meta-box"><div class="label">Occupied Beds Now</div><div class="value"><?php echo intval($row['occupied_beds']); ?></div></div>
              <div class="meta-box"><div class="label">Total Beds</div><div class="value"><?php echo intval($row['total_beds']); ?></div></div>
              <div class="meta-box"><div class="label">Booking Date</div><div class="value"><?php echo !empty($row['date']) ? date('d M Y', strtotime($row['date'])) : '-'; ?></div></div>
              <div class="meta-box"><div class="label">Stay</div><div class="value"><?php echo !empty($row['check_in']) ? date('d M Y', strtotime($row['check_in'])) : '-'; ?> to <?php echo !empty($row['check_out']) ? date('d M Y', strtotime($row['check_out'])) : '-'; ?></div></div>
            </div>

            <div class="mt-3">
              <?php foreach (array_slice(guestExplodeTags($row['room_facilities'] ?? ''), 0, 6) as $facility): ?>
                <span class="facility"><?php echo htmlspecialchars($facility); ?></span>
              <?php endforeach; ?>
            </div>

            <?php if ($canonicalStatus === 'approved'): ?>
              <div class="workflow">
                <span class="workflow-badge <?php echo $agreementStatus === 'Accepted' ? 'workflow-complete' : ($agreementStatus === 'Generated' ? 'workflow-generated' : 'workflow-pending'); ?>">
                  Agreement: <?php echo htmlspecialchars($agreementStatus); ?>
                </span>
                <span class="workflow-badge <?php echo $paymentStatus === 'Paid' ? 'workflow-complete' : 'workflow-pending'; ?>">
                  Payment: <?php echo htmlspecialchars($paymentStatus); ?>
                </span>
                <span class="workflow-badge <?php echo $rawStatus === 'confirmed' ? 'workflow-complete' : 'workflow-generated'; ?>">
                  Booking: <?php echo $rawStatus === 'confirmed' ? 'Confirmed' : 'Accepted'; ?>
                </span>
              </div>

              <div class="action-row">
                <?php if ($agreementUrl !== ''): ?>
                  <a href="<?php echo htmlspecialchars($agreementUrl); ?>" class="btn btn-outline-primary" target="_blank">Open Agreement</a>
                <?php else: ?>
                  <span class="btn btn-light disabled">Agreement preview is available after the owner uploads the file</span>
                <?php endif; ?>

                <?php if ($agreementStatus === 'Generated'): ?>
                  <form method="post">
                    <input type="hidden" name="guest_booking_action" value="accept_agreement">
                    <input type="hidden" name="booking_id" value="<?php echo intval($row['id']); ?>">
                    <button type="submit" class="btn btn-success">Accept Agreement</button>
                  </form>
                <?php endif; ?>

                <?php if ($agreementStatus === 'Accepted' && $paymentStatus !== 'Paid'): ?>
                  <form method="post">
                    <input type="hidden" name="guest_booking_action" value="pay_now">
                    <input type="hidden" name="booking_id" value="<?php echo intval($row['id']); ?>">
                    <button type="submit" class="btn btn-primary">Pay Now</button>
                  </form>
                  <span class="btn btn-light disabled">Amount: ₹ <?php echo number_format($rentAmount, 2); ?></span>
                <?php endif; ?>
              </div>
            <?php endif; ?>
          </div>
        </div>
      </div>
    <?php endwhile; ?>
  <?php else: ?>
    <div class="alert alert-warning">No booking requests found yet.</div>
  <?php endif; ?>
</div>
</body>
</html>
