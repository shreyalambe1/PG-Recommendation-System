<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

session_start();
require __DIR__ . '/../config/db.php';
require __DIR__ . '/../owner_module_helpers.php';

header("Cache-Control: no-cache, no-store, must-revalidate");
header("Pragma: no-cache");
header("Expires: 0");

if (!isset($_SESSION['owner'])) {
    header("Location: ../owner_login.php");
    exit();
}

ownerEnsureOwnerModuleSchema($conn);
ownerExpirePastBookings($conn);

$owner = ownerGetLoggedInOwner($conn, $_SESSION['owner']);
if (!$owner) {
    header("Location: ../owner_login.php");
    exit();
}

$ownerId = intval($_SESSION['owner_id'] ?? 0);
if ($ownerId <= 0 || $ownerId !== intval($owner['id'])) {
    $ownerId = intval($owner['id']);
    $_SESSION['owner_id'] = $ownerId;
}
$owner_id = intval($_SESSION['owner_id']);
$flash = ownerPullFlash();
$ownerRouteBase = '';
$ownerAppBase = '../';

$summaryStmt = $conn->prepare("
    SELECT
        COUNT(DISTINCT p.id) AS total_pgs,
        COUNT(DISTINCT r.id) AS total_rooms,
        COALESCE(SUM(COALESCE(r.available_beds, 0)), 0) AS available_beds,
        COUNT(DISTINCT CASE WHEN LOWER(COALESCE(b.status, '')) = 'pending' THEN b.id END) AS pending_bookings
    FROM pg_listings p
    LEFT JOIN rooms r ON r.pg_id = p.id
    LEFT JOIN bookings b ON b.room_id = r.id
    WHERE p.owner_id = ?
");
$summaryStmt->bind_param("i", $ownerId);
$summaryStmt->execute();
$summary = $summaryStmt->get_result()->fetch_assoc() ?: [
    'total_pgs' => 0,
    'total_rooms' => 0,
    'available_beds' => 0,
    'pending_bookings' => 0,
];
$pendingCount = intval($summary['pending_bookings'] ?? 0);

$pgStmt = $conn->prepare("
    SELECT
        p.*,
        COUNT(DISTINCT r.id) AS total_rooms_count,
        COALESCE(SUM(COALESCE(r.available_beds, 0)), 0) AS available_beds_sum
    FROM pg_listings p
    LEFT JOIN rooms r ON r.pg_id = p.id
    WHERE p.owner_id = ?
    GROUP BY p.id
    ORDER BY p.id DESC
");
$pgStmt->bind_param("i", $ownerId);
$pgStmt->execute();
$pgRows = $pgStmt->get_result()->fetch_all(MYSQLI_ASSOC);

$unreadNotifications = 0;
$notificationStmt = $conn->prepare("SELECT COUNT(*) AS total FROM notifications WHERE owner_id = ? AND is_read = 0");
if ($notificationStmt) {
    $notificationStmt->bind_param("i", $ownerId);
    $notificationStmt->execute();
    $unreadNotifications = intval($notificationStmt->get_result()->fetch_assoc()['total'] ?? 0);
}

$recentNotifications = [];
$recentNotificationStmt = $conn->prepare("
    SELECT *
    FROM notifications
    WHERE owner_id = ?
    ORDER BY id DESC
");
if ($recentNotificationStmt) {
    $recentNotificationStmt->bind_param("i", $owner_id);
    if ($recentNotificationStmt->execute()) {
        $recentNotifications = $recentNotificationStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    }
}

$agreementAlerts = [];
$agreementAlertStmt = $conn->prepare("
    SELECT
        b.id,
        b.created_at,
        b.guest_message,
        COALESCE(NULLIF(b.guest_name, ''), 'Guest') AS guest_name,
        p.pg_name,
        COALESCE(NULLIF(r.room_number, ''), NULLIF(r.room_no, ''), NULLIF(r.room_name, ''), CONCAT('Room ', r.id)) AS room_no_display
    FROM bookings b
    JOIN rooms r ON r.id = b.room_id
    JOIN pg_listings p ON p.id = r.pg_id
    WHERE p.owner_id = ?
      AND b.status = 'Agreement_Submitted'
    ORDER BY COALESCE(b.created_at, b.date) DESC, b.id DESC
");
if ($agreementAlertStmt) {
    $agreementAlertStmt->bind_param("i", $ownerId);
    if ($agreementAlertStmt->execute()) {
        $agreementAlerts = $agreementAlertStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    }
}

file_put_contents(
    __DIR__ . '/../debug_log.txt',
    '[' . gmdate('Y-m-d H:i:s') . " UTC] Dashboard notifications fetch | OwnerID: {$ownerId} | Unread: {$unreadNotifications} | Loaded: " . count($recentNotifications) . PHP_EOL,
    FILE_APPEND
);

$ownerImage = !empty($owner['profile_image'] ?? '') ? '../uploads/' . $owner['profile_image'] : '../uploads/default.png';
$ownerImagePath = str_replace('../', '', $ownerImage);
if (!file_exists(__DIR__ . '/../' . $ownerImagePath)) {
    $ownerImage = '../uploads/default.png';
}

$pageTitle = 'Owner Dashboard';
$ownerActivePage = 'dashboard';
$ownerTopbarLeftHtml = '<button class="hamburger" type="button"><i class="fas fa-bars"></i></button><div class="fw-semibold fs-5">Owner Dashboard</div>';
$ownerPageStyles = <<<"CSS"
.dashboard-section{background:#fff;border-radius:12px;border:1px solid rgba(15,23,42,.06);box-shadow:0 12px 30px rgba(15,23,42,.06);padding:20px}
.summary-card{border-radius:12px;color:#fff;padding:18px 20px;display:flex;justify-content:space-between;align-items:center;box-shadow:0 14px 32px rgba(15,23,42,.10)}
.summary-card .label{font-size:.92rem;opacity:.86}
.summary-card .value{font-size:2rem;font-weight:700;line-height:1.1;margin-top:4px}
.summary-card i{font-size:2rem;opacity:.95}
.summary-blue{background:linear-gradient(135deg,#2563eb,#3b82f6)}
.summary-green{background:linear-gradient(135deg,#16a34a,#22c55e)}
.summary-orange{background:linear-gradient(135deg,#ea580c,#f59e0b)}
.summary-red{background:linear-gradient(135deg,#dc2626,#ef4444)}
.section-header{display:flex;align-items:center;justify-content:space-between;gap:16px;margin-bottom:20px}
.section-header h2{font-size:1.35rem;margin:0}
.action-pill{border-radius:999px;padding:11px 18px;font-weight:600}
.pg-card{background:#fff;border:1px solid #e9eef5;border-radius:12px;overflow:hidden;box-shadow:0 10px 24px rgba(15,23,42,.06);height:100%;transition:.3s}
.pg-card:hover{transform:translateY(-5px)}
.pg-image-wrap{height:180px;background:#eef2f7;overflow:hidden}
.pg-image{width:100%;height:100%;object-fit:cover}
.pg-body{padding:18px}
.pg-title{font-size:1.1rem;font-weight:700;margin-bottom:6px}
.pg-meta{font-size:.92rem;color:var(--muted);margin-bottom:12px}
.pg-price{font-size:1rem;font-weight:700;color:#111827;margin-bottom:12px}
.info-chip{display:inline-flex;align-items:center;gap:8px;padding:7px 10px;border-radius:999px;background:#f8fafc;border:1px solid #e5e7eb;font-size:.82rem;font-weight:600;color:#475569;margin-right:8px;margin-bottom:8px}
.facility-badge{display:inline-flex;align-items:center;padding:6px 10px;border-radius:999px;background:#e8f1ff;color:#1d4ed8;font-size:.78rem;font-weight:700;margin-right:6px;margin-bottom:6px}
.action-row{display:flex;flex-wrap:wrap;gap:8px;margin-top:12px}
.action-row .btn{border-radius:999px;padding:.4rem .8rem}
.notification-panel{margin-top:24px}
.notification-item{display:block;padding:14px 16px;border:1px solid #e9eef5;border-radius:12px;background:#fff;text-decoration:none;color:inherit;transition:.2s;margin-bottom:12px}
.notification-item:hover{transform:translateY(-2px);box-shadow:0 10px 24px rgba(15,23,42,.06)}
.notification-item.unread{background:#eff6ff;border-color:#bfdbfe}
.notification-text{font-weight:600;color:#18273f}
.notification-meta{display:flex;justify-content:space-between;align-items:center;gap:12px;margin-top:6px}
.notification-time{font-size:.85rem;color:var(--muted)}
.notification-status{font-size:.78rem;font-weight:700;border-radius:999px;padding:5px 10px}
.notification-new{background:#dbeafe;color:#1d4ed8}
.notification-read{background:#e5e7eb;color:#4b5563}
.notification-empty{padding:22px;border:1px dashed #d7e0ec;border-radius:12px;color:var(--muted);background:#fafcff}
CSS;

include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/sidebar.php';
?>
      <div class="container-shell">
        <?php if ($flash): ?>
          <div class="flash-banner <?php echo ($flash['type'] ?? 'success') === 'warning' ? 'flash-warning' : 'flash-success'; ?>">
            <?php echo htmlspecialchars($flash['message'] ?? ''); ?>
          </div>
        <?php endif; ?>

        <section class="row g-4 mb-4">
          <div class="col-12 col-md-6 col-xl-3">
            <div class="summary-card summary-blue">
              <div><div class="label">Total PGs</div><div class="value"><?php echo intval($summary['total_pgs']); ?></div></div>
              <i class="fas fa-building"></i>
            </div>
          </div>
          <div class="col-12 col-md-6 col-xl-3">
            <div class="summary-card summary-green">
              <div><div class="label">Total Rooms</div><div class="value"><?php echo intval($summary['total_rooms']); ?></div></div>
              <i class="fas fa-door-open"></i>
            </div>
          </div>
          <div class="col-12 col-md-6 col-xl-3">
            <div class="summary-card summary-orange">
              <div><div class="label">Available Beds</div><div class="value"><?php echo intval($summary['available_beds']); ?></div></div>
              <i class="fas fa-bed"></i>
            </div>
          </div>
          <div class="col-12 col-md-6 col-xl-3">
            <div class="summary-card summary-red">
              <div><div class="label">Pending Bookings</div><div class="value"><?php echo intval($summary['pending_bookings']); ?></div></div>
              <i class="fas fa-clock"></i>
            </div>
          </div>
        </section>

        <section class="dashboard-section" id="pgs">
          <div class="section-header">
            <div>
              <h2>All PGs</h2>
              <div class="text-muted">Overview of all your listed PGs.</div>
            </div>
            <button class="btn btn-primary action-pill" data-bs-toggle="modal" data-bs-target="#addPGModal">+ Add PG</button>
          </div>

          <div class="row g-4">
            <?php if (!$pgRows): ?>
              <div class="text-muted">No PGs found for your account.</div>
            <?php endif; ?>
            <?php foreach ($pgRows as $pg): ?>
              <?php
                $image = 'https://via.placeholder.com/600x360?text=PG+Image';
                if (!empty($pg['image']) && file_exists(__DIR__ . '/../assets/images/' . $pg['image'])) {
                    $image = '../assets/images/' . $pg['image'];
                } elseif (!empty($pg['pg_image']) && file_exists(__DIR__ . '/../uploads/' . $pg['pg_image'])) {
                    $image = '../uploads/' . trim((string) $pg['pg_image']);
                } elseif (!empty($pg['pg_images'])) {
                    $images = array_filter(array_map('trim', explode(',', $pg['pg_images'])));
                    if ($images) {
                        $image = '../uploads/' . $images[0];
                    }
                }
                $facilities = array_slice(array_filter(array_map('trim', explode(',', (string) ($pg['facilities'] ?? '')))), 0, 4);
              ?>
              <div class="col-12 col-md-6 col-xl-4">
                <article class="pg-card">
                  <div class="pg-image-wrap">
                    <img src="<?php echo htmlspecialchars($image); ?>" class="pg-image" alt="PG image">
                  </div>
                  <div class="pg-body">
                    <div class="pg-title"><?php echo htmlspecialchars($pg['pg_name']); ?></div>
                    <div class="pg-meta"><i class="fas fa-location-dot me-1"></i><?php echo htmlspecialchars(trim((string) (($pg['formatted_address'] ?? '') ?: implode(', ', array_filter([$pg['location'] ?? '']))))); ?></div>
                    <div class="pg-price">₹<?php echo number_format(floatval($pg['price'] ?: $pg['price_per_bed'] ?: $pg['rent'])); ?>/month</div>
                    <div class="mb-2">
                      <span class="info-chip"><i class="fas fa-door-open"></i> <?php echo intval($pg['total_rooms_count']); ?> Rooms</span>
                      <span class="info-chip"><i class="fas fa-bed"></i> <?php echo intval($pg['available_beds_sum']); ?> Beds Free</span>
                    </div>
                    <div class="mb-2">
                      <?php if ($facilities): ?>
                        <?php foreach ($facilities as $facility): ?>
                          <span class="facility-badge"><?php echo htmlspecialchars($facility); ?></span>
                        <?php endforeach; ?>
                      <?php else: ?>
                        <span class="facility-badge bg-light text-secondary">No facilities listed</span>
                      <?php endif; ?>
                    </div>
                    <div class="action-row">
                      <a href="../owner_pg_details.php?id=<?php echo intval($pg['id']); ?>" class="btn btn-outline-primary btn-sm"><i class="fa fa-eye me-1"></i>View</a>
                      <a href="../add_room.php?pg_id=<?php echo intval($pg['id']); ?>" class="btn btn-outline-success btn-sm"><i class="fa fa-plus me-1"></i>Add Room</a>
                      <a href="../edit_pg.php?id=<?php echo intval($pg['id']); ?>" class="btn btn-outline-secondary btn-sm"><i class="fa fa-edit me-1"></i>Edit</a>
                      <form method="post" action="../delete_pg.php" class="d-inline" onsubmit="return confirm('Delete this PG? This will remove only your own PG listing.');">
                        <input type="hidden" name="id" value="<?php echo intval($pg['id']); ?>">
                        <button type="submit" class="btn btn-outline-danger btn-sm"><i class="fa fa-trash me-1"></i>Delete PG</button>
                      </form>
                    </div>
                  </div>
                </article>
              </div>
            <?php endforeach; ?>
          </div>
        </section>

        <section class="dashboard-section notification-panel">
          <div class="section-header">
            <div>
              <h2>Recent Notifications</h2>
              <div class="text-muted">Latest booking alerts and agreement submissions from guests.</div>
            </div>
            <a href="../notifications.php" class="btn btn-outline-primary action-pill">View All</a>
          </div>
          <div id="owner-notifications-list">
            <?php if (!$recentNotifications && !$agreementAlerts): ?>
              <div class="notification-empty">No notifications yet.</div>
            <?php else: ?>
              <?php foreach ($agreementAlerts as $agreementAlert): ?>
                <a href="../owner_agreement.php?booking_id=<?php echo intval($agreementAlert['id']); ?>" class="notification-item unread">
                  <div class="notification-text">New agreement submitted</div>
                  <div class="text-muted small mt-1"><?php echo htmlspecialchars($agreementAlert['guest_name'] . ' · ' . $agreementAlert['pg_name'] . ' · ' . $agreementAlert['room_no_display']); ?></div>
                  <div class="notification-meta">
                    <span class="notification-time"><?php echo !empty($agreementAlert['created_at']) ? date('d M Y, h:i A', strtotime($agreementAlert['created_at'])) : ''; ?></span>
                  </div>
                </a>
              <?php endforeach; ?>
              <?php foreach ($recentNotifications as $notification): ?>
                <div class="notification-item <?php echo intval($notification['is_read'] ?? 0) === 0 ? 'unread' : ''; ?>">
                  <div class="notification-text"><?php echo htmlspecialchars($notification['message']); ?></div>
                  <div class="notification-meta">
                    <span class="notification-time"><?php echo !empty($notification['created_at']) ? date('d M Y, h:i A', strtotime($notification['created_at'])) : ''; ?></span>
                  </div>
                </div>
              <?php endforeach; ?>
            <?php endif; ?>
          </div>
        </section>
      </div>
    </main>
  </div>
</div>
<?php
$addPgAction = '../actions/pg_action.php';
include __DIR__ . '/../includes/add_pg_modal.php';
?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
