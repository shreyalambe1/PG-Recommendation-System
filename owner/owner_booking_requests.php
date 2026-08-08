<?php
ob_start();
session_start();
require_once __DIR__ . '/../db.php';
require "owner_module_helpers.php";

if (!isset($_SESSION['owner'])) {
    header("Location: owner_login.php");
    exit();
}

ownerEnsureOwnerModuleSchema($conn);
ownerExpirePastBookings($conn);

$owner = ownerGetLoggedInOwner($conn, $_SESSION['owner']);
if (!$owner) {
    header("Location: owner_login.php");
    exit();
}

$ownerId = intval($owner['id']);
$flash = ownerPullFlash();

function bookingRequestStatusClass(string $status): string
{
    $status = ownerCanonicalBookingStatus($status);
    if ($status === 'pending') {
        return 'badge-pending';
    }
    if (in_array($status, ['accepted', 'agreement_pending', 'agreement_submitted', 'verified', 'confirmed'], true)) {
        return 'badge-accepted';
    }
    return 'badge-rejected';
}

function bookingRequestGenderClass(string $gender): string
{
    $gender = strtolower(trim($gender));
    if ($gender === 'female') {
        return 'gender-female';
    }
    if ($gender === 'male') {
        return 'gender-male';
    }
    return 'gender-other';
}

function bookingRequestBuildQuery(array $params): string
{
    $query = http_build_query(array_filter($params, static function ($value) {
        return $value !== '' && $value !== null;
    }));

    return $query !== '' ? '?' . $query : '';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = trim($_POST['booking_action'] ?? '');
    $bookingId = intval($_POST['booking_id'] ?? 0);

    if ($bookingId > 0) {
        if ($action === 'accept') {
            $result = ownerTransitionBookingStatus($conn, $bookingId, $ownerId, 'agreement_pending');
            ownerSetFlash($result['message'], $result['type']);
            if (!empty($result['ok'])) {
                header("Location: owner_agreement.php?booking_id=" . $bookingId);
                exit();
            }
        } elseif ($action === 'reject') {
            $result = ownerTransitionBookingStatus($conn, $bookingId, $ownerId, 'rejected');
            ownerSetFlash($result['message'], $result['type']);
        }
    }

    header("Location: owner_booking_requests.php");
    exit();
}

$search = trim($_GET['search'] ?? '');
$selectedPg = intval($_GET['pg_id'] ?? 0);
$selectedRoom = intval($_GET['room_id'] ?? 0);
$selectedStatusRaw = trim($_GET['status'] ?? '');
$selectedStatus = $selectedStatusRaw;
if ($selectedStatus !== '' && !in_array($selectedStatus, ['active', 'approved'], true)) {
    $selectedStatus = ownerCanonicalBookingStatus($selectedStatus);
}
$selectedBookingId = intval($_GET['id'] ?? 0);
$dateFrom = trim($_GET['date_from'] ?? '');
$dateTo = trim($_GET['date_to'] ?? '');
$page = max(1, intval($_GET['page'] ?? 1));
$perPage = 5;
$isActiveBookingsView = in_array($selectedStatusRaw, ['active', 'approved'], true)
    || in_array($selectedStatus, ['agreement_pending', 'agreement_submitted', 'verified', 'confirmed'], true);

$pgStmt = $conn->prepare("
    SELECT id, pg_name
    FROM pg_listings
    WHERE owner_id = ?
    ORDER BY pg_name ASC
");
$pgStmt->bind_param("i", $ownerId);
$pgStmt->execute();
$pgRows = $pgStmt->get_result()->fetch_all(MYSQLI_ASSOC);

$roomStmtSql = "
    SELECT r.id, COALESCE(NULLIF(r.room_no, ''), NULLIF(r.room_name, ''), CONCAT('Room ', r.id)) AS room_no
    FROM rooms r
    JOIN pg_listings p ON p.id = r.pg_id
    WHERE p.owner_id = ?
";
$roomStmtParams = [$ownerId];
$roomStmtTypes = 'i';
if ($selectedPg > 0) {
    $roomStmtSql .= " AND p.id = ?";
    $roomStmtParams[] = $selectedPg;
    $roomStmtTypes .= 'i';
}
$roomStmtSql .= " ORDER BY room_no ASC";
$roomStmt = $conn->prepare($roomStmtSql);
$roomStmt->bind_param($roomStmtTypes, ...$roomStmtParams);
$roomStmt->execute();
$roomRows = $roomStmt->get_result()->fetch_all(MYSQLI_ASSOC);

$guestRefExpr = ownerBookingGuestReferenceExpression($conn, 'b');
$guestJoin = ownerTableExists($conn, 'guests') && $guestRefExpr !== 'NULL'
    ? "LEFT JOIN guests g ON g.id = $guestRefExpr"
    : "";
$guestHasGenderColumn = ownerTableExists($conn, 'guests') && ownerColumnExists($conn, 'guests', 'gender');
$guestNameExpr = ownerTableExists($conn, 'guests')
    ? "COALESCE(g.name, b.guest_name, CONCAT('Guest #', COALESCE($guestRefExpr, 0)))"
    : "COALESCE(b.guest_name, CONCAT('Guest #', COALESCE($guestRefExpr, 0)))";
$guestEmailExpr = ownerTableExists($conn, 'guests')
    ? "COALESCE(g.email, '')"
    : "''";
$guestPhoneExpr = ownerTableExists($conn, 'guests') && ownerColumnExists($conn, 'guests', 'phone')
    ? "COALESCE(NULLIF(b.phone, ''), IFNULL(g.phone, ''), '')"
    : "COALESCE(b.phone, '')";
$guestGenderExpr = $guestHasGenderColumn
    ? "IFNULL(NULLIF(COALESCE(NULLIF(b.gender, ''), IFNULL(g.gender, '')), ''), 'Not Specified')"
    : "COALESCE(NULLIF(b.gender, ''), 'Not Specified')";
$requestCreatedExpr = ownerColumnExists($conn, 'bookings', 'created_at')
    ? "COALESCE(b.created_at, b.date)"
    : "b.date";

$filters = ["p.owner_id = ?"];
$filterParams = [$ownerId];
$filterTypes = 'i';

if ($search !== '') {
    $filters[] = "(
        $guestNameExpr LIKE ?
        OR COALESCE(b.phone, '') LIKE ?
        OR p.pg_name LIKE ?
        OR COALESCE(NULLIF(r.room_no, ''), NULLIF(r.room_name, ''), CONCAT('Room ', r.id)) LIKE ?
    )";
    $searchLike = '%' . $search . '%';
    array_push($filterParams, $searchLike, $searchLike, $searchLike, $searchLike);
    $filterTypes .= 'ssss';
}

if ($selectedPg > 0) {
    $filters[] = "p.id = ?";
    $filterParams[] = $selectedPg;
    $filterTypes .= 'i';
}

if ($selectedRoom > 0) {
    $filters[] = "r.id = ?";
    $filterParams[] = $selectedRoom;
    $filterTypes .= 'i';
}

if ($selectedBookingId > 0) {
    $filters[] = "b.id = ?";
    $filterParams[] = $selectedBookingId;
    $filterTypes .= 'i';
}

if ($selectedStatus !== '') {
    if (in_array($selectedStatusRaw, ['active', 'approved'], true)) {
        $filters[] = "LOWER(COALESCE(b.status, '')) IN ('accepted','agreement_pending','agreement_submitted','verified','confirmed')";
    } elseif ($selectedStatus === 'rejected') {
        $filters[] = "LOWER(COALESCE(b.status, '')) IN ('rejected','cancelled')";
    } else {
        $filters[] = "b.status = ?";
        $filterParams[] = $selectedStatus;
        $filterTypes .= 's';
    }
}

if ($dateFrom !== '') {
    $filters[] = "DATE(b.date) >= ?";
    $filterParams[] = $dateFrom;
    $filterTypes .= 's';
}

if ($dateTo !== '') {
    $filters[] = "DATE(b.date) <= ?";
    $filterParams[] = $dateTo;
    $filterTypes .= 's';
}

$whereSql = implode(' AND ', $filters);

$statsSql = "
    SELECT
        COUNT(DISTINCT b.id) AS total_requests,
        COUNT(DISTINCT CASE WHEN LOWER(COALESCE(b.status, '')) = 'pending' THEN b.id END) AS pending_requests,
        COUNT(DISTINCT CASE WHEN LOWER(COALESCE(b.status, '')) IN ('accepted','agreement_pending','agreement_submitted','verified','confirmed') THEN b.id END) AS accepted_requests,
        COUNT(DISTINCT CASE WHEN LOWER(COALESCE(b.status, '')) IN ('rejected','cancelled') THEN b.id END) AS rejected_requests
    FROM bookings b
    JOIN rooms r ON r.id = b.room_id
    JOIN pg_listings p ON p.id = r.pg_id
    WHERE p.owner_id = ?
";
$statsStmt = $conn->prepare($statsSql);
$statsStmt->bind_param("i", $ownerId);
$statsStmt->execute();
$stats = $statsStmt->get_result()->fetch_assoc() ?: [
    'total_requests' => 0,
    'pending_requests' => 0,
    'accepted_requests' => 0,
    'rejected_requests' => 0
];

$countSql = "
    SELECT COUNT(DISTINCT b.id) AS total_rows
    FROM bookings b
    JOIN rooms r ON r.id = b.room_id
    JOIN pg_listings p ON p.id = r.pg_id
    $guestJoin
    WHERE $whereSql
";
$countStmt = $conn->prepare($countSql);
$countStmt->bind_param($filterTypes, ...$filterParams);
$countStmt->execute();
$totalRows = intval($countStmt->get_result()->fetch_assoc()['total_rows'] ?? 0);
$totalPages = max(1, (int) ceil($totalRows / $perPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;

$listSql = "
    SELECT
        b.id,
        b.room_id,
        $guestRefExpr AS guest_reference_id,
        GREATEST(COALESCE(b.beds_booked, 1), 1) AS beds_booked,
        b.check_in,
        b.check_out,
        b.status,
        COALESCE(NULLIF(b.owner_message, ''), '') AS owner_message,
        COALESCE(NULLIF(b.guest_message, ''), '') AS guest_message,
        COALESCE(NULLIF(b.agreement_status, ''), 'None') AS agreement_status,
        COALESCE(NULLIF(b.agreement_file, ''), '') AS agreement_file,
        COALESCE(NULLIF(b.guest_photo, ''), NULLIF(b.tenant_photo, ''), '') AS guest_photo,
        COALESCE(NULLIF(b.payment_status, ''), 'Pending') AS payment_status,
        b.last_payment_date,
        COALESCE(NULLIF(b.agreement, ''), '') AS agreement,
        COALESCE(NULLIF(b.id_proof, ''), '') AS id_proof,
        $requestCreatedExpr AS request_created_at,
        $guestNameExpr AS guest_name_display,
        $guestEmailExpr AS guest_email_display,
        $guestPhoneExpr AS guest_phone_display,
        $guestGenderExpr AS guest_gender_display,
        COALESCE(NULLIF(r.room_no, ''), NULLIF(r.room_name, ''), CONCAT('Room ', r.id)) AS room_no_display,
        COALESCE(NULLIF(r.type, ''), 'Sharing') AS room_type_display,
        COALESCE(r.total_beds, r.beds, 0) AS room_capacity,
        r.available_beds,
        COALESCE(r.price, 0) AS room_price,
        p.pg_name
    FROM bookings b
    JOIN rooms r ON r.id = b.room_id
    JOIN pg_listings p ON p.id = r.pg_id
    $guestJoin
    WHERE $whereSql
    GROUP BY b.id
    ORDER BY
        CASE
            WHEN LOWER(COALESCE(b.status, '')) = 'pending' THEN 0
            WHEN LOWER(COALESCE(b.status, '')) IN ('accepted', 'agreement_pending', 'agreement_submitted', 'verified', 'confirmed') THEN 1
            ELSE 2
        END,
        $requestCreatedExpr DESC,
        b.id DESC
    LIMIT ? OFFSET ?
";
$listStmt = $conn->prepare($listSql);
$listTypes = $filterTypes . 'ii';
$listParams = array_merge($filterParams, [$perPage, $offset]);
$listStmt->bind_param($listTypes, ...$listParams);
$listStmt->execute();
$bookingRows = $listStmt->get_result()->fetch_all(MYSQLI_ASSOC);

$notificationCountStmt = $conn->prepare("SELECT COUNT(*) AS total FROM notifications WHERE owner_id = ? AND (status = 'Unread' OR is_read = 0)");
$notificationCountStmt->bind_param("i", $ownerId);
$notificationCountStmt->execute();
$unreadNotifications = intval($notificationCountStmt->get_result()->fetch_assoc()['total'] ?? 0);

$pendingCount = intval($stats['pending_requests'] ?? 0);
$acceptedCount = intval($stats['accepted_requests'] ?? 0);
$rejectedCount = intval($stats['rejected_requests'] ?? 0);

$ownerImage = !empty($owner['profile_image'] ?? '') ? 'uploads/' . $owner['profile_image'] : 'uploads/default.png';
if (!file_exists(__DIR__ . '/' . $ownerImage)) {
    $ownerImage = 'uploads/default.png';
}

$baseQueryParams = [
    'search' => $search,
    'pg_id' => $selectedPg > 0 ? $selectedPg : '',
    'room_id' => $selectedRoom > 0 ? $selectedRoom : '',
    'status' => $selectedStatus,
    'date_from' => $dateFrom,
    'date_to' => $dateTo
];
$redirectQuery = ltrim(bookingRequestBuildQuery(array_merge($baseQueryParams, ['page' => $page])), '?');
$selectedPgLabel = htmlspecialchars($selectedPg > 0 ? ($pgRows[array_search($selectedPg, array_column($pgRows, 'id'))]['pg_name'] ?? 'PG') : ($pgRows[0]['pg_name'] ?? 'Green View PG'));
$pageTitle = $isActiveBookingsView ? 'Active Bookings' : 'Owner Booking Requests';
$ownerActivePage = 'dashboard';
$ownerTopbarLeftHtml = '
  <button class="hamburger" type="button"><i class="fas fa-bars"></i></button>
  <div class="dropdown">
    <button class="pg-switch dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">' . $selectedPgLabel . '</button>
    <ul class="dropdown-menu">
      <li><a class="dropdown-item" href="owner_booking_requests.php' . bookingRequestBuildQuery(array_merge($baseQueryParams, ['pg_id' => '', 'room_id' => '', 'page' => 1])) . '">All PGs</a></li>' .
      implode('', array_map(static function (array $pgRow) use ($baseQueryParams): string {
          return '<li><a class="dropdown-item" href="owner_booking_requests.php' .
              bookingRequestBuildQuery(array_merge($baseQueryParams, ['pg_id' => intval($pgRow['id']), 'room_id' => '', 'page' => 1])) .
              '">' . htmlspecialchars($pgRow['pg_name']) . '</a></li>';
      }, $pgRows)) .
    '</ul>
  </div>';
$ownerPageStyles = <<<CSS
.panel{background:var(--surface);border:1px solid var(--border);border-radius:12px;box-shadow:var(--shadow);overflow:hidden}
.panel-inner{padding:28px}
.hero-head{
  display:flex;align-items:flex-start;justify-content:space-between;gap:28px;margin-bottom:16px
}
.panel-title h2{margin:0 0 8px;font-size:31px;line-height:1.15;font-weight:700;color:#13233c}
.panel-title p{margin:0;font-size:14px;color:#506079}
.stats-grid{
  display:grid;
  grid-template-columns:repeat(4,minmax(150px,1fr));
  gap:14px;
  min-width:760px;
}
.stat-card{
  background:#fff;
  border:1px solid #edf1f6;
  border-radius:14px;
  min-height:82px;
  padding:14px 16px;
  display:flex;
  align-items:center;
  justify-content:space-between;
  box-shadow:0 8px 24px rgba(16,36,68,.05);
}
.stat-copy{display:flex;flex-direction:column;gap:6px}
.stat-label{font-size:13px;font-weight:500;color:#5c6b82}
.stat-value{font-size:17px;font-weight:700;color:#10223f;line-height:1}
.stat-icon{
  width:40px;height:40px;border-radius:50%;
  display:flex;align-items:center;justify-content:center;
  font-size:18px
}
.icon-total{background:#edf4ff;color:#2d77ff}
.icon-pending{background:#fff4dc;color:#f09a1a}
.icon-accepted{background:#e4f8eb;color:#28b36f}
.icon-rejected{background:#ffe7e7;color:#ef4a4a}
.section-rule{height:1px;background:#edf1f6;margin:16px 0 18px}
.filter-grid{display:grid;grid-template-columns:1.8fr 1fr 1fr 1fr 1.5fr;gap:14px;margin:0}
.field-shell{
  background:#fff;border:1px solid #e4eaf2;border-radius:12px;height:46px;display:flex;align-items:center;
  box-shadow:0 2px 8px rgba(15,35,60,.025)
}
.field-shell i{color:#7b8da7;margin-left:14px}
.field-shell input,.field-shell select{border:0!important;box-shadow:none!important;height:100%;background:transparent;color:var(--text)}
.field-shell .form-control,.field-shell .form-select{font-size:14px}
.date-range{display:grid;grid-template-columns:1fr 1fr;gap:8px;width:100%;padding:0 10px 0 4px}
.date-range input{min-width:0}
.table-card{
  margin-top:22px;
  padding:0;
  border:1px solid #e8edf4;
  border-radius:14px;
  background:#fff;
  box-shadow:0 10px 28px rgba(16,36,68,.06);
}
.table-wrap{background:transparent;overflow:hidden;border-radius:14px}
.booking-table{
  width:100%;
  min-width:1180px;
  border-collapse:separate;
  border-spacing:0;
  table-layout:fixed;
}
.booking-table thead th{
  padding:16px 18px;
  background:#fff;
  border-bottom:1px solid #e8edf4;
  text-align:left;
  font-size:14px;
  font-weight:600;
  color:#1a2940;
  white-space:nowrap
}
.booking-table tbody td{
  padding:14px 18px;
  vertical-align:middle;
  font-size:14px;
  background:#fff;
  border-bottom:1px solid #e8edf4;
}
.booking-table tbody tr:hover td{background:#fbfdff}
.booking-table th:nth-child(6),
.booking-table th:nth-child(7),
.booking-table td:nth-child(6),
.booking-table td:nth-child(7){text-align:center}
.booking-table th,
.booking-table td{overflow:hidden}
.booking-table tbody tr{position:relative}
.booking-table tbody td{position:relative}
.booking-table td:not(:last-child)::after{
  content:"";
  position:absolute;
  top:14px;
  right:0;
  width:1px;
  height:calc(100% - 28px);
  background:#edf1f6;
}
.guest-block{display:grid;grid-template-columns:52px minmax(0,1fr);gap:14px;align-items:center}
.guest-avatar{
  width:54px;height:54px;border-radius:50%;background:linear-gradient(180deg,#eef4ff 0%,#dce8ff 100%);
  border:2px solid #f3f7fc;display:flex;align-items:center;justify-content:center;font-size:15px;font-weight:700;color:#21406c
}
.cell-stack{
  display:flex;
  flex-direction:column;
  justify-content:center;
  align-items:flex-start;
  gap:3px;
  min-height:74px;
  min-width:0;
}
.guest-name,.cell-main{
  font-size:14px;
  font-weight:600;
  color:var(--text);
  line-height:1.45;
  max-width:100%;
  white-space:nowrap;
  overflow:hidden;
  text-overflow:ellipsis;
}
.subtext,.cell-sub{
  font-size:12px;
  color:var(--subtext);
  line-height:1.45;
  max-width:100%;
  white-space:nowrap;
  overflow:hidden;
  text-overflow:ellipsis;
}
.mini-badge,.room-type{
  display:inline-flex;align-items:center;justify-content:center;width:max-content;min-height:22px;padding:3px 10px;border-radius:999px;
  font-size:12px;font-weight:600;margin-top:6px
}
.gender-male{background:#e7f0ff;color:#2b67d2}
.gender-female{background:#ffe8ed;color:#ef4a74}
.gender-other{background:#f0f4f9;color:#5d6d86}
.room-type{background:#f0f4fa;color:#5f7087}
.status-pill{
  display:inline-flex;align-items:center;justify-content:center;min-width:90px;padding:9px 18px;border-radius:999px;
  font-size:13px;font-weight:600
}
.badge-pending{background:var(--warning-soft);color:#d48200;border:1px solid #ffd78c}
.badge-accepted{background:var(--success-soft);color:#168b4d;border:1px solid #c3ecd3}
.badge-rejected{background:var(--danger-soft);color:#e53d3d;border:1px solid #ffc9c9}
.payment-badge{
  display:inline-flex;align-items:center;justify-content:center;min-width:82px;padding:7px 14px;border-radius:999px;
  font-size:12px;font-weight:700
}
.payment-paid{background:#dcfce7;color:#166534;border:1px solid #bbf7d0}
.payment-pending{background:#fee2e2;color:#991b1b;border:1px solid #fecaca}
.status-cell{
  display:flex;
  align-items:center;
  justify-content:center;
  min-height:56px;
  width:100%;
}
.action-stack{
  display:flex;
  flex-direction:column;
  align-items:stretch;
  justify-content:center;
  gap:7px;
  width:136px;
  margin:0 auto;
}
.action-stack form{margin:0}
.action-stack .btn{
  width:100%;
  border-radius:6px;
  padding:6px 12px;
  min-height:30px;
  font-size:12px;
  font-weight:600;
  box-shadow:none!important;
  white-space:nowrap;
}
.btn-accept{background:linear-gradient(180deg,#2ab96f 0%,#20a85f 100%);border:0;color:#fff}
.btn-reject{background:linear-gradient(180deg,#ff4f4f 0%,#f03a3a 100%);border:0;color:#fff}
.btn-view{background:#fff;border:1px solid #7caafc;color:#2d77ff}
.btn-disabled{background:#f2f4f7!important;border:1px solid #e3e7ec!important;color:#7b8797!important;cursor:not-allowed!important}
.footer-note{
  display:flex;align-items:center;justify-content:space-between;gap:18px;padding:12px 18px;
  background:linear-gradient(180deg,#f9fbff 0%,#f3f7fd 100%);border-top:1px solid var(--border)
}
.note-line{display:flex;align-items:center;gap:10px;font-size:12px;font-weight:600;color:#2d77ff}
.pager{display:flex;align-items:center;gap:8px}
.pager a,.pager span{
  width:32px;height:32px;border-radius:8px;display:flex;align-items:center;justify-content:center;text-decoration:none;
  border:1px solid var(--border);background:#fff;color:#56677f;font-size:13px;font-weight:600
}
.pager span a{width:100%;height:100%;display:flex;align-items:center;justify-content:center;text-decoration:none;color:inherit}
.pager .active{background:#f0f6ff;color:#2d77ff;border-color:#a9c8ff}
.empty-state{padding:56px 18px;text-align:center;color:var(--muted)}
.empty-state i{font-size:32px;color:#aac0df;margin-bottom:12px}
@media (max-width:1200px){
  .sidebar{position:relative;width:100%;height:auto}
  .page-shell{margin-left:0}
  .layout{display:block}
  .hero-head{flex-direction:column;align-items:flex-start}
  .stats-grid{min-width:0;width:100%;grid-template-columns:repeat(2,minmax(0,1fr))}
  .filter-grid{grid-template-columns:1fr 1fr}
}
@media (max-width:768px){
  .filter-grid{grid-template-columns:1fr}
  .footer-note{flex-direction:column;align-items:flex-start}
  .stats-grid{grid-template-columns:1fr}
}
CSS;
include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/sidebar.php';
?>
      <div class="content-container">
        <?php if ($flash): ?>
          <div class="flash-banner <?php echo ($flash['type'] ?? 'success') === 'warning' ? 'flash-warning' : 'flash-success'; ?>">
            <?php echo htmlspecialchars($flash['message'] ?? ''); ?>
          </div>
        <?php endif; ?>

        <section class="panel">
          <div class="panel-inner">
            <div class="hero-head">
              <div class="panel-title">
                <h2><?php echo $isActiveBookingsView ? 'Active Bookings' : 'Booking Requests'; ?></h2>
                <p><?php echo $isActiveBookingsView ? 'Track current tenants, stay dates, payments, and uploaded documents.' : 'Manage all incoming booking requests'; ?></p>
              </div>

              <div class="stats-grid">
                <div class="stat-card">
                  <div class="stat-copy">
                    <span class="stat-label">Total Requests</span>
                    <span class="stat-value"><?php echo intval($stats['total_requests'] ?? 0); ?></span>
                  </div>
                  <span class="stat-icon icon-total"><i class="far fa-id-card"></i></span>
                </div>
                <div class="stat-card">
                  <div class="stat-copy">
                    <span class="stat-label">Pending</span>
                    <span class="stat-value"><?php echo $pendingCount; ?></span>
                  </div>
                  <span class="stat-icon icon-pending"><i class="far fa-clock"></i></span>
                </div>
                <div class="stat-card">
                  <div class="stat-copy">
                    <span class="stat-label">Active Workflow</span>
                    <span class="stat-value"><?php echo $acceptedCount; ?></span>
                  </div>
                  <span class="stat-icon icon-accepted"><i class="far fa-circle-check"></i></span>
                </div>
                <div class="stat-card">
                  <div class="stat-copy">
                    <span class="stat-label">Rejected</span>
                    <span class="stat-value"><?php echo $rejectedCount; ?></span>
                  </div>
                  <span class="stat-icon icon-rejected"><i class="far fa-circle-xmark"></i></span>
                </div>
              </div>
            </div>

            <div class="section-rule"></div>

            <form method="get" class="filter-grid" id="bookingRequestFilters">
              <div class="field-shell">
                <i class="fas fa-magnifying-glass"></i>
                <input type="text" name="search" class="form-control" placeholder="Search by name, phone or PG..." value="<?php echo htmlspecialchars($search); ?>">
              </div>

              <div class="field-shell">
                <select name="pg_id" class="form-select">
                  <option value="">All PGs</option>
                  <?php foreach ($pgRows as $pgRow): ?>
                    <option value="<?php echo intval($pgRow['id']); ?>" <?php if ($selectedPg === intval($pgRow['id'])) echo 'selected'; ?>>
                      <?php echo htmlspecialchars($pgRow['pg_name']); ?>
                    </option>
                  <?php endforeach; ?>
                </select>
              </div>

              <div class="field-shell">
                <select name="room_id" class="form-select">
                  <option value="">All Rooms</option>
                  <?php foreach ($roomRows as $roomRow): ?>
                    <option value="<?php echo intval($roomRow['id']); ?>" <?php if ($selectedRoom === intval($roomRow['id'])) echo 'selected'; ?>>
                      <?php echo htmlspecialchars($roomRow['room_no']); ?>
                    </option>
                  <?php endforeach; ?>
                </select>
              </div>

              <div class="field-shell">
                <select name="status" class="form-select">
                  <option value="">All Status</option>
                  <option value="pending" <?php if ($selectedStatus === 'pending') echo 'selected'; ?>>Pending</option>
                  <option value="active" <?php if (in_array($selectedStatusRaw, ['active', 'approved'], true)) echo 'selected'; ?>>Active Workflow</option>
                  <option value="confirmed" <?php if ($selectedStatus === 'confirmed') echo 'selected'; ?>>Confirmed</option>
                  <option value="rejected" <?php if ($selectedStatus === 'rejected') echo 'selected'; ?>>Rejected</option>
                </select>
              </div>

              <div class="field-shell">
                <i class="far fa-calendar"></i>
                <div class="date-range">
                  <input type="date" name="date_from" class="form-control" value="<?php echo htmlspecialchars($dateFrom); ?>">
                  <input type="date" name="date_to" class="form-control" value="<?php echo htmlspecialchars($dateTo); ?>">
                </div>
              </div>
            </form>

            <div class="table-card">
              <div class="table-wrap table-responsive">
              <table class="booking-table">
                <colgroup>
                  <col style="width:22%">
                  <col style="width:16%">
                  <col style="width:10%">
                  <col style="width:17%">
                  <col style="width:13%">
                  <col style="width:10%">
                  <col style="width:12%">
                </colgroup>
                <thead>
                  <tr>
                    <th>Guest Details</th>
                    <th>PG &amp; Room</th>
                    <th><?php echo $isActiveBookingsView ? 'Room + Bed' : 'Beds'; ?></th>
                    <th>Check-in / Check-out</th>
                    <th><?php echo $isActiveBookingsView ? 'Payment Status' : 'Request Date'; ?></th>
                    <th>Status</th>
                    <th>Action</th>
                  </tr>
                </thead>
                <tbody>
                  <?php if (count($bookingRows)): ?>
                    <?php foreach ($bookingRows as $booking): ?>
                      <?php
                        $canonicalStatus = ownerCanonicalBookingStatus($booking['status'] ?? 'pending');
                        $statusLabel = ownerBookingStatusLabel($booking['status'] ?? 'pending');
                        if ($canonicalStatus === 'cancelled') {
                            $statusLabel = 'Cancelled';
                        }
                        $guestGender = trim((string) ($booking['guest_gender_display'] ?? 'Not Specified'));
                        $bedsRequested = max(1, intval($booking['beds_booked'] ?? 1));
                        $rentAmount = max(0, floatval($booking['room_price'] ?? 0)) * $bedsRequested;
                        $paymentStatus = trim((string) ($booking['payment_status'] ?? 'Pending'));
                        $agreementStatus = trim((string) ($booking['agreement_status'] ?? 'None'));
                        $agreementStatusLabel = $agreementStatus === 'Approved' ? 'Verified' : $agreementStatus;
                        $paymentBadgeClass = $paymentStatus === 'Paid' ? 'payment-paid' : 'payment-pending';
                        $maxBeds = max(1, intval($booking['room_capacity'] ?? 1));
                        $availableBeds = max(0, intval($booking['available_beds'] ?? 0));
                        $canAccept = $canonicalStatus === 'pending' && $availableBeds >= $bedsRequested;
                        $canVerify = $canonicalStatus === 'agreement_submitted' && $agreementStatus === 'Submitted';
                        $guestName = trim((string) ($booking['guest_name_display'] ?? 'Guest'));
                        $guestParts = preg_split('/\s+/', $guestName) ?: ['G'];
                        $firstInitial = substr($guestParts[0] ?? 'G', 0, 1);
                        $lastInitial = substr($guestParts[count($guestParts) - 1] ?? '', 0, 1);
                        $guestInitials = strtoupper($firstInitial . ($lastInitial !== '' ? $lastInitial : ''));
                      ?>
                      <tr data-booking-id="<?php echo intval($booking['id']); ?>">
                        <td>
                          <div class="guest-block">
                            <div class="guest-avatar"><?php echo htmlspecialchars($guestInitials); ?></div>
                            <div class="cell-stack">
                              <div class="guest-name"><?php echo htmlspecialchars($guestName); ?></div>
                              <div class="cell-main" style="font-weight:500;"><?php echo htmlspecialchars(($booking['guest_phone_display'] ?? '') !== '' ? $booking['guest_phone_display'] : '-'); ?></div>
                              <div class="subtext"><?php echo htmlspecialchars($booking['guest_email_display'] !== '' ? $booking['guest_email_display'] : 'Email not available'); ?></div>
                              <span class="mini-badge <?php echo bookingRequestGenderClass($guestGender); ?>"><?php echo htmlspecialchars($guestGender); ?></span>
                            </div>
                          </div>
                        </td>
                        <td>
                          <div class="cell-stack">
                            <div class="cell-main"><?php echo htmlspecialchars($booking['pg_name']); ?></div>
                            <div class="cell-main" style="font-weight:500;">Room No. <?php echo htmlspecialchars($booking['room_no_display']); ?></div>
                            <span class="room-type"><?php echo htmlspecialchars($booking['room_type_display']); ?></span>
                          </div>
                        </td>
                        <td>
                          <div class="cell-stack">
                            <?php if ($isActiveBookingsView): ?>
                              <div class="cell-main">Room No. <?php echo htmlspecialchars($booking['room_no_display']); ?></div>
                              <div class="cell-sub"><?php echo $bedsRequested; ?> Bed<?php echo $bedsRequested > 1 ? 's' : ''; ?> assigned</div>
                              <div class="cell-sub"><?php echo htmlspecialchars($booking['room_type_display']); ?> · ₹ <?php echo number_format($rentAmount, 2); ?></div>
                            <?php else: ?>
                              <div class="cell-main"><?php echo $bedsRequested; ?> Bed<?php echo $bedsRequested > 1 ? 's' : ''; ?></div>
                              <div class="cell-sub">Requested</div>
                              <div class="cell-sub">(Max <?php echo $maxBeds; ?>)</div>
                            <?php endif; ?>
                          </div>
                        </td>
                        <td>
                          <div class="cell-stack">
                            <div class="cell-sub">Check-in</div>
                            <div class="cell-main"><?php echo !empty($booking['check_in']) ? date('d M Y', strtotime($booking['check_in'])) : '-'; ?></div>
                            <div class="cell-sub" style="margin-top:2px;">Check-out</div>
                            <div class="cell-main"><?php echo !empty($booking['check_out']) ? date('d M Y', strtotime($booking['check_out'])) : '-'; ?></div>
                          </div>
                        </td>
                        <td>
                          <div class="cell-stack">
                            <?php if ($isActiveBookingsView): ?>
                              <div class="cell-main">₹ <?php echo number_format($rentAmount, 2); ?></div>
                              <div class="cell-sub">
                                <span class="payment-badge <?php echo $paymentBadgeClass; ?>"><?php echo htmlspecialchars($paymentStatus); ?></span>
                              </div>
                              <div class="cell-sub">Last payment: <?php echo !empty($booking['last_payment_date']) ? date('d M Y', strtotime($booking['last_payment_date'])) : 'Not recorded'; ?></div>
                            <?php else: ?>
                              <div class="cell-main"><?php echo !empty($booking['request_created_at']) ? date('d M Y', strtotime($booking['request_created_at'])) : '-'; ?></div>
                              <div class="cell-sub"><?php echo !empty($booking['request_created_at']) ? date('h:i A', strtotime($booking['request_created_at'])) : '-'; ?></div>
                            <?php endif; ?>
                          </div>
                        </td>
                        <td>
                          <div class="status-cell">
                            <div>
                              <span class="status-pill <?php echo bookingRequestStatusClass($statusLabel); ?>"><?php echo htmlspecialchars($statusLabel); ?></span>
                              <?php if ($agreementStatus !== 'None'): ?>
                                <div class="cell-sub mt-1 text-center"><?php echo htmlspecialchars('Agreement: ' . $agreementStatusLabel); ?></div>
                              <?php endif; ?>
                            </div>
                          </div>
                        </td>
                        <td>
                          <div class="action-stack">
                            <?php if ($canonicalStatus === 'pending'): ?>
                              <form method="post" action="owner_booking_action.php">
                                <input type="hidden" name="booking_action" value="accept">
                                <input type="hidden" name="booking_id" value="<?php echo intval($booking['id']); ?>">
                                <input type="hidden" name="redirect_query" value="<?php echo htmlspecialchars($redirectQuery); ?>">
                                <button type="submit" class="btn btn-accept <?php echo $canAccept ? '' : 'btn-disabled'; ?>" <?php echo $canAccept ? '' : 'disabled'; ?>>Approve</button>
                              </form>
                              <form method="post" action="owner_booking_action.php">
                                <input type="hidden" name="booking_action" value="reject">
                                <input type="hidden" name="booking_id" value="<?php echo intval($booking['id']); ?>">
                                <input type="hidden" name="redirect_query" value="<?php echo htmlspecialchars($redirectQuery); ?>">
                                <button type="submit" class="btn btn-reject">Reject</button>
                              </form>
                            <?php elseif ($canonicalStatus === 'confirmed'): ?>
                              <form method="post" action="owner_booking_action.php">
                                <input type="hidden" name="booking_action" value="checkout">
                                <input type="hidden" name="booking_id" value="<?php echo intval($booking['id']); ?>">
                                <input type="hidden" name="redirect_query" value="<?php echo htmlspecialchars($redirectQuery); ?>">
                                <button type="submit" class="btn btn-reject" onclick="return confirm('Check out this tenant and release the booked beds?')">Check Out</button>
                              </form>
                            <?php elseif ($canonicalStatus === 'rejected' || $canonicalStatus === 'cancelled'): ?>
                              <button type="button" class="btn btn-disabled" disabled>Rejected</button>
                            <?php endif; ?>

                            <a href="view_room.php?room_id=<?php echo intval($booking['room_id']); ?>" class="btn btn-view">View Details</a>
                            <?php if (in_array($canonicalStatus, ['accepted', 'agreement_pending', 'agreement_submitted', 'verified', 'confirmed', 'rejected', 'cancelled'], true)): ?>
                              <a href="owner_agreement.php?booking_id=<?php echo intval($booking['id']); ?>" class="btn btn-view">View Agreement</a>
                            <?php endif; ?>

                            <?php if ($canVerify): ?>
                              <form method="post" action="owner_booking_action.php">
                                <input type="hidden" name="booking_action" value="verify_confirm">
                                <input type="hidden" name="booking_id" value="<?php echo intval($booking['id']); ?>">
                                <button type="submit" class="btn btn-accept" onclick="return confirm('Verify the submitted agreement and confirm this booking?')">Approve Agreement</button>
                              </form>
                              <form method="post" action="owner_booking_action.php">
                                <input type="hidden" name="booking_action" value="reject_agreement">
                                <input type="hidden" name="booking_id" value="<?php echo intval($booking['id']); ?>">
                                <input type="hidden" name="redirect_query" value="<?php echo htmlspecialchars($redirectQuery); ?>">
                                <textarea name="rejection_reason" class="form-control form-control-sm mb-2" rows="2" placeholder="Reason for rejection"></textarea>
                                <button type="submit" class="btn btn-reject" onclick="return confirm('Reject this agreement and ask the guest to upload again?')">Reject Agreement</button>
                              </form>
                            <?php endif; ?>

                            <?php if (in_array($canonicalStatus, ['agreement_submitted', 'confirmed'], true)): ?>
                              <?php if (($booking['agreement_file'] ?? '') !== ''): ?>
                                <a href="<?php echo htmlspecialchars(ownerBuildUploadUrl((string) $booking['agreement_file'])); ?>" class="btn btn-view" target="_blank">View Signed Agreement</a>
                              <?php endif; ?>
                              <?php if (($booking['guest_photo'] ?? '') !== ''): ?>
                                <a href="<?php echo htmlspecialchars(ownerBuildUploadUrl((string) $booking['guest_photo'])); ?>" class="btn btn-view" target="_blank">View Photo</a>
                              <?php endif; ?>
                            <?php endif; ?>

                            <?php if ($canonicalStatus === 'confirmed'): ?>
                              <?php if ($paymentStatus !== 'Paid'): ?>
                                <form method="post" action="owner_booking_action.php">
                                  <input type="hidden" name="booking_action" value="mark_paid">
                                  <input type="hidden" name="booking_id" value="<?php echo intval($booking['id']); ?>">
                                  <input type="hidden" name="redirect_query" value="<?php echo htmlspecialchars($redirectQuery); ?>">
                                  <button type="submit" class="btn btn-accept">Mark as Paid</button>
                                </form>
                              <?php endif; ?>
                              <?php if (($booking['id_proof'] ?? '') !== ''): ?>
                                <a href="<?php echo htmlspecialchars(ownerBuildUploadUrl((string) $booking['id_proof'])); ?>" class="btn btn-view" download>Download ID</a>
                              <?php endif; ?>
                            <?php endif; ?>

                            <?php if (($booking['guest_message'] ?? '') !== ''): ?>
                              <div class="cell-sub text-start"><?php echo htmlspecialchars($booking['guest_message']); ?></div>
                            <?php endif; ?>
                          </div>
                        </td>
                      </tr>
                    <?php endforeach; ?>
                  <?php else: ?>
                    <tr>
                      <td colspan="7">
                        <div class="empty-state">
                          <i class="far fa-folder-open"></i>
                          <div class="fw-semibold mb-1">No booking requests found</div>
                          <div>Try changing the PG, room, status, or date filters.</div>
                        </div>
                      </td>
                    </tr>
                  <?php endif; ?>
                </tbody>
              </table>
              </div>
            </div>
          </div>

          <div class="footer-note">
            <div class="note-line">
              <i class="fas fa-circle-info"></i>
                <span><?php echo $isActiveBookingsView ? 'Beds are reduced only when you verify and confirm a submitted agreement.' : 'Accepting a request now starts the agreement workflow without changing room inventory.'; ?></span>
            </div>
            <div class="d-flex align-items-center gap-3 flex-wrap">
              <div class="text-muted">Showing <?php echo $totalRows === 0 ? 0 : ($offset + 1); ?> to <?php echo min($offset + $perPage, $totalRows); ?> of <?php echo $totalRows; ?> requests</div>
              <div class="pager">
                <?php
                  $prevPage = max(1, $page - 1);
                  $nextPage = min($totalPages, $page + 1);
                ?>
                <a href="owner_booking_requests.php<?php echo bookingRequestBuildQuery(array_merge($baseQueryParams, ['page' => $prevPage])); ?>" aria-label="Previous"><i class="fas fa-chevron-left"></i></a>
                <?php for ($pagerPage = 1; $pagerPage <= $totalPages; $pagerPage++): ?>
                  <?php if ($pagerPage <= 3 || $pagerPage === $page || $pagerPage === $totalPages): ?>
                    <span class="<?php echo $pagerPage === $page ? 'active' : ''; ?>">
                      <?php if ($pagerPage === $page): ?>
                        <?php echo $pagerPage; ?>
                      <?php else: ?>
                        <a href="owner_booking_requests.php<?php echo bookingRequestBuildQuery(array_merge($baseQueryParams, ['page' => $pagerPage])); ?>"><?php echo $pagerPage; ?></a>
                      <?php endif; ?>
                    </span>
                  <?php endif; ?>
                <?php endfor; ?>
                <a href="owner_booking_requests.php<?php echo bookingRequestBuildQuery(array_merge($baseQueryParams, ['page' => $nextPage])); ?>" aria-label="Next"><i class="fas fa-chevron-right"></i></a>
              </div>
            </div>
          </div>
        </section>
      </div>
    </main>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
  var filterForm = document.getElementById('bookingRequestFilters');
  if (!filterForm) {
    return;
  }

  filterForm.querySelectorAll('select, input[type="date"]').forEach(function (field) {
    field.addEventListener('change', function () {
      filterForm.submit();
    });
  });
});

setInterval(function () {
  location.reload();
}, 5000);
</script>
</body>
</html>
