<?php
session_start();
require "db.php";
require "guest_module_helpers.php";


$guest = null;

if (!empty($_SESSION['guest']) && is_string($_SESSION['guest'])) {
    $guest = guestGetLoggedInGuest($conn, $_SESSION['guest']);
}
guestEnsureBookingSchema($conn);
guestSyncInventory($conn);

//$guest = guestGetLoggedInGuest($conn, $_SESSION['guest']);
$pgId = intval($_GET['pg_id'] ?? 0);

$pgStmt = $conn->prepare("SELECT * FROM pg_listings WHERE id = ? LIMIT 1");
$pgStmt->bind_param("i", $pgId);
$pgStmt->execute();
$pg = $pgStmt->get_result()->fetch_assoc();

if (!$pg) {
    header("Location: explore_pg.php");
    exit();
}

$roomNoExpr = guestRoomNoExpr('r');
$roomTypeExpr = guestRoomTypeExpr($conn, 'r');
$totalBedsExpr = guestRoomTotalBedsExpr($conn, 'r');

$rooms = [];
$roomStmt = $conn->prepare("
    SELECT
        r.*,
        $roomNoExpr AS room_no,
        $roomTypeExpr AS room_type,
        $totalBedsExpr AS total_beds,
        GREATEST($totalBedsExpr - GREATEST(COALESCE(r.available_beds, 0), 0), 0) AS occupied_beds
    FROM rooms r
    WHERE r.pg_id = ?
    ORDER BY GREATEST(COALESCE(r.available_beds, 0), 0) DESC, r.price ASC, r.id ASC
");
$roomStmt->bind_param("i", $pgId);
$roomStmt->execute();
$roomResult = $roomStmt->get_result();
while ($row = $roomResult->fetch_assoc()) {
    $rooms[] = $row;
}

$gallery = guestExplodeTags($pg['pg_images'] ?? '');
$facilities = guestExplodeTags($pg['facilities'] ?? '');
$availableBeds = array_sum(array_map(static function ($room) {
    return intval($room['available_beds']);
}, $rooms));
$startingPrice = count($rooms) ? min(array_map(static function ($room) {
    return floatval($room['price']);
}, $rooms)) : floatval($pg['price_per_bed'] ?? 0);
?>
<!DOCTYPE html>
<html>
<head>
<title>PG Details</title>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<style>
:root{--bg:#eef2f7;--surface:#ffffff;--surface2:#f8fafc;--text:#0f172a;--muted:#475569;--primary:#2563eb;--success:#16a34a;--warning:#d97706;}
body{margin:0;font-family:'Inter',sans-serif;background:var(--bg);color:var(--text);}
.page{padding:28px 32px}
.topbar{display:flex;justify-content:space-between;align-items:center;gap:16px;flex-wrap:wrap;margin-bottom:24px}
.topbar a{color:var(--text);text-decoration:none;font-weight:600}
.hero{display:grid;grid-template-columns:1.35fr .65fr;gap:24px;align-items:start;margin-bottom:24px}
.hero-img{border-radius:28px;overflow:hidden;min-height:360px;position:relative;background:#cbd5e1;background-size:cover;background-position:center}
.hero-list{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:14px;margin-top:16px}
.hero-list img{width:100%;border-radius:18px;height:100px;object-fit:cover}
.card{background:var(--surface);border-radius:28px;box-shadow:0 30px 80px rgba(15,23,42,.08);padding:26px}
.badge-pill{display:inline-flex;align-items:center;gap:8px;padding:10px 14px;border-radius:999px;background:rgba(37,99,235,.12);color:var(--primary);font-weight:600;font-size:.9rem}
.bed-pill{display:inline-flex;align-items:center;gap:8px;padding:10px 14px;border-radius:999px;background:rgba(22,163,74,.12);color:var(--success);font-weight:700;font-size:.9rem}
.row-info{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px;margin-top:20px}
.info-box{background:var(--surface2);border-radius:18px;padding:16px}
.info-box h6{margin:0 0 8px;font-size:.95rem;color:var(--muted)}
.content{display:grid;grid-template-columns:2fr 1fr;gap:24px}
.section{margin-top:24px}
.section h4{margin-bottom:18px;font-size:1.1rem}
.features{display:grid;grid-template-columns:1fr 1fr;gap:12px}
.feature-item{display:flex;align-items:center;gap:12px;background:var(--surface2);border-radius:16px;padding:14px;color:var(--text)}
.feature-item i{color:var(--primary)}
.table-wrap{overflow-x:auto}
.room-table{width:100%;border-collapse:separate;border-spacing:0 10px}
.room-table th,.room-table td{padding:14px 16px;text-align:left}
.room-table th{color:var(--muted);font-size:.9rem}
.room-table tr{background:var(--surface2)}
.room-table td{vertical-align:middle}
.book-card{background:var(--surface);border-radius:28px;padding:24px;position:sticky;top:24px}
.book-card .feature-list{display:grid;gap:12px}
.book-card .item{display:flex;align-items:center;gap:10px;color:var(--text)}
.book-card .item i{color:var(--primary)}
.book-btn{display:inline-flex;align-items:center;justify-content:center;width:100%;padding:14px 16px;border:none;border-radius:18px;background:var(--primary);color:#fff;font-weight:700;text-decoration:none}
.book-btn.muted{background:#cbd5e1;color:#475569;cursor:not-allowed}
.facility-badges{display:flex;flex-wrap:wrap;gap:8px}
.facility-badge{display:inline-flex;align-items:center;background:#eef3ff;color:#334155;padding:6px 10px;border-radius:999px;font-size:.82rem}
.status-pill-live{display:inline-flex;align-items:center;justify-content:center;padding:8px 12px;border-radius:999px;font-weight:700;font-size:.85rem}
.status-available{background:#dcfce7;color:#166534}
.status-full{background:#fee2e2;color:#991b1b}
.live-status{font-size:.88rem;color:var(--muted);margin-top:14px}
@media(max-width:1100px){.content,.hero{grid-template-columns:1fr}.hero-img{min-height:260px}}
@media(max-width:768px){.page{padding:20px 16px}.hero-list{grid-template-columns:repeat(2,minmax(0,1fr))}.row-info{grid-template-columns:1fr}.features{grid-template-columns:1fr}}
</style>
</head>
<body>
<div class="page">
  <div class="topbar">
    <div><a href="guest_dashboard.php">← Back to Search</a></div>
    <div><span style="color:var(--muted);">Welcome, <?php echo htmlspecialchars($guest['name'] ?? 'Guest'); ?></span></div>
  </div>

  <div class="hero">
    <div>
      <div class="hero-img" style="background-image:url('<?php echo count($gallery) ? 'uploads/' . htmlspecialchars($gallery[0]) : 'https://via.placeholder.com/860x520?text=PG+Image'; ?>');"></div>
      <div class="hero-list">
        <?php if (count($gallery)): foreach (array_slice($gallery, 0, 4) as $image): ?>
          <img src="uploads/<?php echo htmlspecialchars($image); ?>" alt="PG image">
        <?php endforeach; else: ?>
          <img src="https://via.placeholder.com/320x180?text=No+Image" alt="No image">
        <?php endif; ?>
      </div>
    </div>

    <div class="card">
      <div style="display:flex;justify-content:space-between;align-items:start;gap:12px;">
        <div>
          <h2 style="margin:0;"><?php echo htmlspecialchars($pg['pg_name']); ?></h2>
          <p style="margin:.5rem 0;color:var(--muted);"><?php echo htmlspecialchars($pg['location']); ?></p>
          <p style="margin:0;color:var(--muted);"><?php echo htmlspecialchars($pg['address']); ?></p>
        </div>
        <div><span class="badge-pill"><?php echo htmlspecialchars($pg['gender_allowed']); ?></span></div>
      </div>
      <div style="margin-top:18px;display:flex;gap:12px;flex-wrap:wrap;">
        <span class="bed-pill"><i class="fas fa-bed"></i> Available Beds: <span id="guest_available_beds_total"><?php echo $availableBeds; ?></span></span>
        <span class="badge-pill"><i class="fas fa-indian-rupee-sign"></i> From ₹ <?php echo number_format($startingPrice); ?> / bed</span>
      </div>
      <div class="row-info">
        <div class="info-box"><h6>Food</h6><strong><?php echo in_array('Food', $facilities, true) ? 'Included' : 'Ask Owner'; ?></strong></div>
        <div class="info-box"><h6>Wi-Fi</h6><strong><?php echo in_array('WiFi', $facilities, true) ? 'Available' : 'Not listed'; ?></strong></div>
        <div class="info-box"><h6>Electricity</h6><strong><?php echo htmlspecialchars($pg['electricity'] ?? 'Ask Owner'); ?></strong></div>
      </div>
      <div class="row-info" style="margin-top:12px;">
        <div class="info-box"><h6>Deposit</h6><strong>₹ <?php echo number_format(floatval($pg['deposit'] ?? 0)); ?></strong></div>
        <div class="info-box"><h6>Total Beds</h6><strong><?php echo intval($pg['total_beds'] ?? 0); ?></strong></div>
        <div class="info-box"><h6>Available Now</h6><strong id="guest_available_now"><?php echo $availableBeds; ?></strong></div>
      </div>
      <div style="margin-top:22px;display:flex;gap:12px;flex-wrap:wrap;">
        <?php
$firstAvailableRoomId = 0;
foreach ($rooms as $roomRow) {
    if (intval($roomRow['available_beds']) > 0) {
        $firstAvailableRoomId = intval($roomRow['id']);
        break;
    }
}
?>

<?php if ($firstAvailableRoomId > 0): ?>

    <?php if ($guest): ?>
        <a id="guest-primary-book-btn"
            href="guest_login.php?redirect=<?php echo urlencode("public_pg_details.php?pg_id=".$pgId); ?>"
           class="book-btn">
           Book Beds
        </a>
    <?php else: ?>
        <a id="guest-primary-book-btn"
           href="guest_login.php?redirect=<?php echo urlencode("public_pg_details.php?pg_id=".$pgId); ?>"
           class="book-btn">
           Login to Book
        </a>
    <?php endif; ?>

<?php else: ?>
    <a id="guest-primary-book-btn"
       href="#"
       class="book-btn muted"
       style="pointer-events:none;">
       No Beds Available
    </a>
<?php endif; ?>
      </div>
      <div id="guest-live-status" class="live-status">Live updates every 5 seconds</div>
    </div>
  </div>

  <div class="content">
    <div>
      <div class="card section">
        <h4>About PG</h4>
        <p style="color:var(--muted);line-height:1.8;"><?php echo nl2br(htmlspecialchars($pg['description'] ?: 'A comfortable PG with bookable beds, clear pricing, and practical amenities for students and working professionals.')); ?></p>
      </div>

      <div class="card section">
        <h4>Available Rooms</h4>
        <div class="table-wrap">
          <table class="room-table">
            <thead>
              <tr>
                <th>Room No</th>
                <th>Type</th>
                <th>Total Beds</th>
                <th>Occupied Beds</th>
                <th>Available Beds</th>
                <th>Price</th>
                <th>Status</th>
                <th></th>
              </tr>
            </thead>
            <tbody>
              <?php if (count($rooms)): ?>
                <?php foreach ($rooms as $room): ?>
                  <?php $isAvailable = intval($room['available_beds']) > 0; ?>
                  <tr>
                    <td><?php echo htmlspecialchars($room['room_no']); ?></td>
                    <td><?php echo htmlspecialchars($room['room_type']); ?></td>
                    <td><?php echo intval($room['total_beds']); ?></td>
                    <td><strong id="occ_<?php echo intval($room['id']); ?>"><?php echo intval($room['occupied_beds']); ?></strong></td>
                    <td><strong id="avail_<?php echo intval($room['id']); ?>"><?php echo intval($room['available_beds']); ?></strong></td>
                    <td>₹ <?php echo number_format($room['price']); ?> / room</td>
                    <td><span id="status_<?php echo intval($room['id']); ?>" class="status-pill-live <?php echo $isAvailable ? 'status-available' : 'status-full'; ?>"><?php echo $isAvailable ? 'Available' : 'Full'; ?></span></td>
                   <td>
<?php if ($isAvailable): ?>

    <?php if ($guest): ?>
        <a href="book_room.php?room_id=<?php echo intval($room['id']); ?>"
           class="badge-pill"
           style="text-decoration:none;">
           Book Beds
        </a>
    <?php else: ?>
        <a href="guest_login.php?redirect=<?php echo urlencode("book_room.php?room_id=".$room['id']); ?>"
           class="badge-pill"
           style="text-decoration:none;background:#e2e8f0;color:#334155;">
           Login to Book
        </a>
    <?php endif; ?>

<?php else: ?>
    <span class="badge-pill" style="background:#fee2e2;color:#991b1b;">
        Full
    </span>
<?php endif; ?>
</td>
                  </tr>
                <?php endforeach; ?>
              <?php else: ?>
                <tr>
                  <td colspan="8" style="color:var(--warning);font-weight:600;">No rooms are listed for this PG yet.</td>
                </tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <div class="book-card">
      <h4>Facilities</h4>
      <div class="facility-badges">
        <?php if (count($facilities)): foreach ($facilities as $facility): ?>
          <span class="facility-badge"><?php echo htmlspecialchars($facility); ?></span>
        <?php endforeach; else: ?>
          <span class="facility-badge">Facilities not listed</span>
        <?php endif; ?>
      </div>

      <div style="margin-top:24px;">
        <h4>Safety</h4>
        <div class="feature-list">
          <div class="item"><i class="fas fa-video"></i> Check PG listing for CCTV and entrance safety.</div>
          <div class="item"><i class="fas fa-shield-alt"></i> Book only when beds are currently available.</div>
          <div class="item"><i class="fas fa-user-clock"></i> Booking request stays pending until the owner approves it.</div>
        </div>
      </div>
    </div>
  </div>
</div>
<script>
const guestPgId = <?php echo intval($pgId); ?>;

function updateGuestBookButton(button, room) {
  if (!button) {
    return;
  }

  if (button.tagName === 'A') {
    if (room.available_beds > 0) {
      button.href = 'book_room.php?room_id=' + room.id;
      button.className = 'badge-pill';
      button.style.textDecoration = 'none';
      button.innerText = 'Book Beds';
    } else {
      button.removeAttribute('href');
      button.className = 'badge-pill';
      button.style.background = '#fee2e2';
      button.style.color = '#991b1b';
      button.innerText = 'Full';
    }
  } else {
    button.innerText = room.available_beds > 0 ? 'Book Beds' : 'Full';
  }
}

function updateGuestPrimaryAction(rooms) {
  const primaryButton = document.getElementById('guest-primary-book-btn');
  if (!primaryButton) {
    return;
  }

  const firstAvailableRoom = rooms.find((room) => Number(room.available_beds || 0) > 0);
  if (firstAvailableRoom) {
    primaryButton.href = 'book_room.php?room_id=' + firstAvailableRoom.id;
    primaryButton.className = 'book-btn';
    primaryButton.style.pointerEvents = '';
    primaryButton.innerText = 'Book Beds';
  } else {
    primaryButton.href = '#';
    primaryButton.className = 'book-btn muted';
    primaryButton.style.pointerEvents = 'none';
    primaryButton.innerText = 'No Beds Available';
  }
}

function updateGuestRoomUI(payload) {
  if (!payload || !Array.isArray(payload.rooms)) {
    return;
  }

  let availableBeds = 0;
  payload.rooms.forEach((room) => {
    availableBeds += Number(room.available_beds || 0);

    const availEl = document.getElementById('avail_' + room.id);
    const occEl = document.getElementById('occ_' + room.id);
    const statusEl = document.getElementById('status_' + room.id);
    if (availEl) {
      availEl.innerText = room.available_beds;
    }
    if (occEl) {
      occEl.innerText = room.occupied_beds;
    }
    if (statusEl) {
      const isAvailable = Number(room.available_beds || 0) > 0;
      statusEl.innerText = isAvailable ? 'Available' : 'Full';
      statusEl.classList.toggle('status-available', isAvailable);
      statusEl.classList.toggle('status-full', !isAvailable);
    }

    updateGuestBookButton(document.getElementById('book_' + room.id), room);
  });

  const totalBedsEl = document.getElementById('guest_available_beds_total');
  const availableNowEl = document.getElementById('guest_available_now');
  if (totalBedsEl) {
    totalBedsEl.innerText = availableBeds;
  }
  if (availableNowEl) {
    availableNowEl.innerText = availableBeds;
  }

  updateGuestPrimaryAction(payload.rooms);
}

function refreshGuestRooms() {
  const liveStatus = document.getElementById('guest-live-status');
  if (liveStatus) {
    liveStatus.innerText = 'Updating...';
  }

  fetch('api/get_rooms_live.php?pg_id=' + guestPgId, { cache: 'no-store' })
    .then((res) => res.json())
    .then((payload) => {
      if (!payload.ok) {
        throw new Error('Invalid live payload');
      }
      updateGuestRoomUI(payload);
      if (liveStatus) {
        liveStatus.innerText = 'Updated just now';
      }
    })
    .catch(() => {
      if (liveStatus) {
        liveStatus.innerText = 'Live update unavailable';
      }
    });
}

refreshGuestRooms();
setInterval(refreshGuestRooms, 5000);
</script>
</body>
</html>
