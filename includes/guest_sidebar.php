<?php
$guestActivePage = $guestActivePage ?? 'dashboard';
$guestNameForSidebar = trim((string) ($guestNameForSidebar ?? 'Guest'));
?>
<style>
.guest-shell{display:flex;min-height:100vh;background:#f4f7fb}
.guest-sidebar{
  width:250px;
  background:linear-gradient(180deg,#0d2340 0%,#0b1d36 100%);
  color:#fff;
  padding:26px 16px;
  box-shadow:14px 0 34px rgba(10,25,46,.22);
}
.guest-sidebar h1{font-size:1.1rem;font-weight:800;margin:0 0 8px}
.guest-sidebar .sub{font-size:.85rem;color:rgba(255,255,255,.68);margin-bottom:20px}
.guest-nav-link{
  display:flex;
  align-items:center;
  gap:12px;
  padding:13px 14px;
  border-radius:14px;
  color:rgba(255,255,255,.88);
  text-decoration:none;
  font-weight:600;
  margin-bottom:8px;
  transition:.18s ease;
}
.guest-nav-link:hover,.guest-nav-link.active{
  background:#2563eb;
  color:#fff;
  box-shadow:0 10px 24px rgba(45,119,255,.36);
}
.guest-main{flex:1;min-width:0}
@media (max-width: 960px){
  .guest-shell{display:block}
  .guest-sidebar{width:100%;box-shadow:none}
}
</style>
<div class="guest-sidebar">
  <h1>PG FINDER</h1>
  <div class="sub"><?php echo htmlspecialchars($guestNameForSidebar); ?></div>
  <a href="guest_dashboard.php" class="guest-nav-link <?php echo $guestActivePage === 'dashboard' ? 'active' : ''; ?>"><i class="fas fa-chart-line"></i>Dashboard</a>
  <a href="guest_bookings.php" class="guest-nav-link <?php echo $guestActivePage === 'bookings' ? 'active' : ''; ?>"><i class="fas fa-book-open"></i>My Bookings</a>
  <a href="guest_agreement.php" class="guest-nav-link <?php echo $guestActivePage === 'agreement' ? 'active' : ''; ?>"><i class="fas fa-file-signature"></i>Agreement</a>
  <a href="guest_profile.php" class="guest-nav-link <?php echo $guestActivePage === 'profile' ? 'active' : ''; ?>"><i class="fas fa-user"></i>Profile</a>
<a href="http://localhost/pg_system/logout.php" class="guest-nav-link">
    <i class="fas fa-sign-out-alt"></i>
    Logout
</a>
</div>
