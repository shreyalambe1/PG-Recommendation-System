<?php
$ownerActivePage = $ownerActivePage ?? 'dashboard';
$ownerTopbarLeftHtml = $ownerTopbarLeftHtml ?? '<div class="fw-semibold">Owner Module</div>';
$ownerRouteBase = $ownerRouteBase ?? '';
$ownerAppBase = $ownerAppBase ?? '';

if (!isset($pendingCount)) {
    $pendingCount = 0;
    $ownerIdForSidebar = intval($_SESSION['owner_id'] ?? ($ownerId ?? 0));
    if (isset($conn) && $ownerIdForSidebar > 0) {
        $pendingStmt = $conn->prepare("
            SELECT COUNT(DISTINCT b.id) AS pending_count
            FROM bookings b
            JOIN rooms r ON r.id = b.room_id
            JOIN pg_listings p ON p.id = r.pg_id
            WHERE p.owner_id = ?
              AND LOWER(COALESCE(b.status, '')) = 'pending'
        ");
        if ($pendingStmt) {
            $pendingStmt->bind_param("i", $ownerIdForSidebar);
            $pendingStmt->execute();
            $pendingCount = intval($pendingStmt->get_result()->fetch_assoc()['pending_count'] ?? 0);
        }
    }
}

if (!isset($unreadNotifications)) {
    $unreadNotifications = 0;
    $ownerIdForSidebar = intval($_SESSION['owner_id'] ?? ($ownerId ?? 0));
    if (isset($conn) && $ownerIdForSidebar > 0) {
        $notificationStmt = $conn->prepare("SELECT COUNT(*) AS total FROM notifications WHERE owner_id = ? AND is_read = 0");
        if ($notificationStmt) {
            $notificationStmt->bind_param("i", $ownerIdForSidebar);
            $notificationStmt->execute();
            $unreadNotifications = intval($notificationStmt->get_result()->fetch_assoc()['total'] ?? 0);
        }
    }
}
if (!isset($ownerImage)) {
    $profileImage = trim($owner['profile_image'] ?? '');

    if ($profileImage !== '') {
        $ownerImage = 'uploads/' . basename($profileImage);

        // Check actual file on server
        $imageFile = dirname(__DIR__) . '/' . $ownerImage;

        if (!file_exists($imageFile)) {
            $ownerImage = 'uploads/default.png';
        }
    } else {
        $ownerImage = 'uploads/default.png';
    }
}
?>
<div class="layout">
  <aside class="sidebar">
    <div class="brand">
      <div class="brand-logo"><i class="fas fa-house-user"></i></div>
      <h1>PG Owner<br>Dashboard</h1>
    </div>

    <nav class="nav-list">
      <a class="nav-link-item <?php echo $ownerActivePage === 'dashboard' ? 'active' : ''; ?>" href="<?php echo $ownerRouteBase; ?>owner_dashboard.php"><span class="label"><i class="fas fa-house"></i> Dashboard</span></a>
      <a class="nav-link-item <?php echo $ownerActivePage === 'pgs' ? 'active' : ''; ?>" href="<?php echo $ownerRouteBase; ?>owner_pgs.php"><span class="label"><i class="fas fa-building"></i> My PGs</span></a>
      <a class="nav-link-item <?php echo $ownerActivePage === 'rooms' ? 'active' : ''; ?>" href="<?php echo $ownerRouteBase; ?>owner_rooms.php"><span class="label"><i class="fas fa-door-open"></i> Rooms</span></a>
      <a class="nav-link-item <?php echo $ownerActivePage === 'bookings' ? 'active' : ''; ?>" href="<?php echo $ownerRouteBase; ?>owner_booking_requests.php"><span class="label"><i class="fas fa-calendar-check"></i> Bookings</span><span class="count-badge"><?php echo intval($pendingCount); ?></span></a>
    
      <a class="nav-link-item" href="<?php echo $ownerAppBase; ?>notifications.php"><span class="label"><i class="fas fa-bell"></i> Notifications</span><span class="count-badge" id="owner-nav-notification-count"><?php echo intval($unreadNotifications); ?></span></a>
      <a class="nav-link-item" href="<?php echo $ownerAppBase; ?>owner/edit_profile.php"><span class="label"><i class="fas fa-gear"></i> Profile Settings</span></a>
      <a class="nav-link-item <?php echo $ownerActivePage === 'agreement' ? 'active' : ''; ?>" href="<?php echo $ownerAppBase; ?>owner/owner_agreement.php"><span class="label"><i class="fas fa-file-signature"></i> Agreement</span></a>
    </nav>
  </aside>

  <div class="page-shell">
    <header class="topbar">
      <div class="topbar-left">
        <?php echo $ownerTopbarLeftHtml; ?>
      </div>

      <div class="topbar-right">
        <a class="icon-button" href="<?php echo $ownerAppBase; ?>notifications.php">
          <i class="far fa-bell"></i>
          <span class="notify-dot" id="owner-topbar-notification-count" style="<?php echo intval($unreadNotifications) > 0 ? 'display:flex;' : 'display:none;'; ?>"><?php echo min(intval($unreadNotifications), 9); ?></span>
        </a>

        <div class="dropdown">
          <button class="owner-menu dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
            <img src="<?php echo htmlspecialchars($ownerImage); ?>" alt="Owner profile">
            <span class="fw-semibold"><?php echo htmlspecialchars($owner['name'] ?? 'Owner'); ?></span>
          </button>
          <ul class="dropdown-menu dropdown-menu-end">
            <li><a class="dropdown-item" href="<?php echo $ownerAppBase; ?>owner/profile.php">Profile</a></li>
            <li><a class="dropdown-item" href="<?php echo $ownerAppBase; ?>owner/edit_profile.php">Profile Settings</a></li>
            <li><a class="dropdown-item" href="<?php echo $ownerRouteBase; ?>dashboard.php">Dashboard</a></li>
            <li><hr class="dropdown-divider"></li>
			
            <li><a class="dropdown-item text-danger" href="<?php echo $ownerAppBase; ?>../logout.php">Logout</a></li>
          </ul>
        </div>
      </div>
    </header>

    <main class="content">
