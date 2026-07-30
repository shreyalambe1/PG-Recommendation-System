<?php
$pageTitle = $pageTitle ?? 'Owner Module';
$ownerPageStyles = $ownerPageStyles ?? '';

header("Cache-Control: no-cache, no-store, must-revalidate");
header("Pragma: no-cache");
header("Expires: 0");
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php echo htmlspecialchars($pageTitle); ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<style>
:root{
  --page:#f5f7fb;
  --sidebar:#0d2340;
  --blue:#2d77ff;
  --text:#18273f;
  --muted:#7c8798;
  --subtext:#99a4b4;
  --border:#e6ebf2;
  --surface:#ffffff;
  --shadow:0 8px 24px rgba(16,36,68,.08);
}
*{box-sizing:border-box}
body{margin:0;font-family:'Inter','Segoe UI',sans-serif;background:var(--page);color:var(--text)}
.layout{display:flex;min-height:100vh}
.sidebar{
  position:fixed;
  top:0;
  left:0;
  height:100vh;
  width:250px;
  overflow-y:auto;
  overflow-x:hidden;
  scroll-behavior:smooth;
  background:linear-gradient(180deg,var(--sidebar) 0%,#0b1d36 100%);
  color:#fff;
  padding:22px 12px 20px;
  box-shadow:14px 0 34px rgba(10,25,46,.22)
}
.sidebar::-webkit-scrollbar{width:6px}
.sidebar::-webkit-scrollbar-thumb{background:#888;border-radius:10px}
.brand{display:flex;align-items:center;gap:14px;padding:0 12px 18px;margin-bottom:12px;border-bottom:1px solid rgba(255,255,255,.08)}
.brand-logo{width:44px;height:44px;border-radius:12px;background:rgba(255,255,255,.12);display:flex;align-items:center;justify-content:center;font-size:1.2rem}
.brand h1{margin:0;font-size:1rem;line-height:1.25;font-weight:700}
.nav-list{display:flex;flex-direction:column;gap:8px;padding-top:10px;padding-bottom:50px}
.nav-link-item{
  color:rgba(255,255,255,.88);text-decoration:none;display:flex;align-items:center;justify-content:space-between;
  gap:12px;padding:14px;border-radius:14px;min-height:52px;transition:.18s ease
}
.nav-link-item .label{display:flex;align-items:center;gap:13px;font-size:1rem;font-weight:600}
.nav-link-item:hover{background:rgba(255,255,255,.08);color:#fff;transform:translateX(2px)}
.nav-link-item.active{background:#2563eb;color:#fff;box-shadow:0 10px 24px rgba(45,119,255,.36)}
.count-badge{
  min-width:26px;height:26px;border-radius:999px;display:inline-flex;align-items:center;justify-content:center;
  padding:0 8px;font-size:.82rem;font-weight:700;background:#ff5e5e;color:#fff
}
.page-shell{margin-left:250px;flex:1;display:flex;flex-direction:column}
.topbar{
  height:80px;background:linear-gradient(90deg,#eef6ff 0%,#f8fbff 55%,#ffffff 100%);
  border-bottom:1px solid var(--border);display:flex;align-items:center;justify-content:space-between;
  padding:0 24px;position:sticky;top:0;z-index:20
}
.topbar-left,.topbar-right{display:flex;align-items:center;gap:18px}
.hamburger{width:42px;height:42px;border:0;border-radius:12px;background:#f2f6fb;color:var(--text)}
.pg-switch{border:0;background:transparent;color:var(--text);font-size:18px;font-weight:600;padding:0}
.icon-button{
  width:42px;height:42px;border-radius:50%;border:1px solid var(--border);background:#fff;color:var(--text);
  display:flex;align-items:center;justify-content:center;position:relative;text-decoration:none
}
.notify-dot{
  position:absolute;top:-2px;right:-1px;width:20px;height:20px;border-radius:50%;background:#ff4b4b;
  color:#fff;font-size:11px;font-weight:700;display:flex;align-items:center;justify-content:center
}
.owner-menu{display:flex;align-items:center;gap:12px;border:0;background:transparent;padding:0;color:var(--text)}
.owner-menu img{width:44px;height:44px;border-radius:50%;object-fit:cover;border:3px solid #edf3fb}
.content{padding:30px}
.content-container,.container-shell{max-width:1360px;margin:0 auto}
.flash-banner{margin-bottom:16px;padding:14px 16px;border-radius:12px;font-size:14px;font-weight:600}
.flash-success{background:#dff7e8;color:#168b4d;border:1px solid #c4ecd3}
.flash-warning{background:#fff4db;color:#b46b00;border:1px solid #ffe09c}
<?php echo $ownerPageStyles; ?>
@media (max-width:1200px){
  .sidebar{position:relative;width:100%;height:auto}
  .page-shell{margin-left:0}
  .layout{display:block}
}
@media (max-width:768px){
  .topbar{padding:14px 16px;height:auto;flex-wrap:wrap}
  .content{padding:18px 12px 24px}
}
</style>
</head>
<body>
