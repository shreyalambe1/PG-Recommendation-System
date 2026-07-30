<?php
session_start();
require "db.php";
require "owner_module_helpers.php";

if (!isset($_SESSION['owner'])) {
    header("Location: owner_login.php");
    exit();
}

ownerEnsureOwnerModuleSchema($conn);

$owner = ownerGetLoggedInOwner($conn, $_SESSION['owner']);
if (!$owner) {
    header("Location: owner_login.php");
    exit();
}

$ownerId = intval($owner['id']);
$_SESSION['owner_id'] = $ownerId;
$flash = ownerPullFlash();
$search = trim($_GET['search'] ?? '');
$priceMin = trim($_GET['price_min'] ?? '');
$priceMax = trim($_GET['price_max'] ?? '');
$pgType = trim($_GET['pg_type'] ?? '');
$availabilityOnly = trim($_GET['availability'] ?? '') === 'available';
$facilityFilters = array_values(array_filter((array) ($_GET['facilities'] ?? [])));

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_pg'])) {
    $pgId = intval($_POST['pg_id'] ?? 0);
    $name = trim($_POST['pg_name'] ?? '');
    $location = trim($_POST['location'] ?? '');
    $address = trim($_POST['address'] ?? '');
    $pricePerBed = max(0, floatval($_POST['price_per_bed'] ?? 0));
    $rent = max(0, floatval($_POST['rent'] ?? 0));

    if ($pgId > 0 && $name !== '' && $location !== '') {
        $stmt = $conn->prepare("
            UPDATE pg_listings
            SET pg_name = ?, location = ?, address = ?, price_per_bed = ?, rent = ?
            WHERE id = ? AND owner_id = ?
        ");
        $stmt->bind_param("sssddii", $name, $location, $address, $pricePerBed, $rent, $pgId, $ownerId);
        $stmt->execute();
        ownerSyncPgRooms($conn, $pgId);
        ownerSetFlash('PG updated successfully.');
    } else {
        ownerSetFlash('Please fill in the required PG details.', 'warning');
    }

    header("Location: owner_pgs.php");
    exit();
}

$pgSql = "
    SELECT
        p.*,
        COALESCE(room_totals.total_rooms, 0) AS computed_total_rooms,
        COALESCE(room_totals.available_rooms, 0) AS computed_available_rooms
    FROM pg_listings p
    LEFT JOIN (
        SELECT
            pg_id,
            COUNT(*) AS total_rooms,
            SUM(CASE WHEN COALESCE(available_beds, 0) > 0 THEN 1 ELSE 0 END) AS available_rooms
        FROM rooms
        GROUP BY pg_id
    ) room_totals ON room_totals.pg_id = p.id
    WHERE p.owner_id = ?
";
$pgParams = [$ownerId];
$pgTypes = 'i';

if ($search !== '') {
    $pgSql .= " AND (
        p.pg_name LIKE ?
        OR COALESCE(p.location, '') LIKE ?
        OR COALESCE(p.city, '') LIKE ?
        OR COALESCE(p.area, '') LIKE ?
    )";
    $searchLike = '%' . $search . '%';
    array_push($pgParams, $searchLike, $searchLike, $searchLike, $searchLike);
    $pgTypes .= 'ssss';
}

if ($priceMin !== '') {
    $pgSql .= " AND COALESCE(NULLIF(p.price, 0), NULLIF(p.price_per_bed, 0), p.rent, 0) >= ?";
    $pgParams[] = floatval($priceMin);
    $pgTypes .= 'd';
}

if ($priceMax !== '') {
    $pgSql .= " AND COALESCE(NULLIF(p.price, 0), NULLIF(p.price_per_bed, 0), p.rent, 0) <= ?";
    $pgParams[] = floatval($priceMax);
    $pgTypes .= 'd';
}

if ($pgType !== '') {
    if (strcasecmp($pgType, 'Boys') === 0) {
        $pgSql .= " AND LOWER(COALESCE(NULLIF(p.pg_type, ''), p.gender_allowed, '')) IN ('boys','male')";
    } elseif (strcasecmp($pgType, 'Girls') === 0) {
        $pgSql .= " AND LOWER(COALESCE(NULLIF(p.pg_type, ''), p.gender_allowed, '')) IN ('girls','female')";
    } elseif (strcasecmp($pgType, 'Both') === 0) {
        $pgSql .= " AND LOWER(COALESCE(NULLIF(p.pg_type, ''), p.gender_allowed, '')) = 'both'";
    }
}

foreach ($facilityFilters as $facility) {
    $pgSql .= " AND LOWER(COALESCE(p.facilities, '')) LIKE ?";
    $pgParams[] = '%' . strtolower($facility) . '%';
    $pgTypes .= 's';
}

if ($availabilityOnly) {
    $pgSql .= " AND COALESCE(room_totals.available_rooms, 0) > 0";
}

$pgSql .= " ORDER BY p.id DESC";
$pgsStmt = $conn->prepare($pgSql);
$pgsStmt->bind_param($pgTypes, ...$pgParams);
$pgsStmt->execute();
$pgRows = $pgsStmt->get_result()->fetch_all(MYSQLI_ASSOC);

$editingPgId = intval($_GET['edit_pg'] ?? 0);
$editingPg = null;
foreach ($pgRows as $pgRow) {
    if (intval($pgRow['id']) === $editingPgId) {
        $editingPg = $pgRow;
        break;
    }
}

$ownerImage = !empty($owner['profile_image'] ?? '') ? 'uploads/' . $owner['profile_image'] : 'uploads/default.png';
if (!file_exists(__DIR__ . '/' . $ownerImage)) {
    $ownerImage = 'uploads/default.png';
}

$pageTitle = 'Owner PGs';
$ownerActivePage = 'pgs';
$ownerTopbarLeftHtml = '<button class="hamburger" type="button"><i class="fas fa-bars"></i></button><div class="fw-semibold fs-5">Owner PG Management</div>';
$ownerPageStyles = <<<CSS
.page-head{display:flex;align-items:center;justify-content:space-between;gap:20px;margin-bottom:20px}
.page-head h2{margin:0;font-size:30px;font-weight:700}
.page-head p{margin:6px 0 0;color:var(--muted)}
.card-panel{background:#fff;border:1px solid var(--border);border-radius:12px;box-shadow:0 12px 30px rgba(15,23,42,.06);padding:20px}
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
.form-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}
.filter-card{background:#fff;border:1px solid var(--border);border-radius:12px;box-shadow:0 12px 30px rgba(15,23,42,.06);padding:18px;margin-bottom:20px}
.page-actions{display:flex;align-items:center;gap:12px;flex-wrap:wrap}
.action-pill{border-radius:999px;padding:11px 18px;font-weight:600}
.filter-bar{display:grid;grid-template-columns:minmax(220px,1.8fr) minmax(170px,.9fr) minmax(170px,.9fr) minmax(170px,.9fr) auto;gap:12px;align-items:center}
.range-wrap{display:grid;grid-template-columns:1fr 1fr;gap:10px}
.filter-pill-btn{width:100%;min-height:46px;border:1px solid var(--border);background:#fff;border-radius:999px;padding:10px 16px;text-align:left;font-weight:600;color:var(--text)}
.pill-input,.pill-select{min-height:46px;border-radius:999px;border:1px solid var(--border);padding:10px 16px}
.filter-menu{padding:14px;min-width:260px;border-radius:18px;border:1px solid var(--border);box-shadow:var(--shadow)}
.filter-menu .form-check{padding:10px 12px;border:1px solid var(--border);border-radius:14px;margin-bottom:10px;background:#f8fbff}
.filter-menu .form-check:last-child{margin-bottom:0}
.filter-check-card{display:flex;align-items:center;gap:10px;padding:12px 14px;border:1px solid var(--border);border-radius:14px;background:#f8fbff}
@media (max-width:992px){.form-grid,.filter-bar,.range-wrap{grid-template-columns:1fr}}
CSS;

include __DIR__ . '/includes/header.php';
include __DIR__ . '/includes/sidebar.php';
?>
      <div class="container-shell">
        <?php if ($flash): ?>
          <div class="flash-banner <?php echo ($flash['type'] ?? 'success') === 'warning' ? 'flash-warning' : 'flash-success'; ?>">
            <?php echo htmlspecialchars($flash['message'] ?? ''); ?>
          </div>
        <?php endif; ?>

        <?php if ($editingPg): ?>
          <section class="card-panel mb-4">
            <h5 class="mb-3">Edit PG</h5>
            <form method="post">
              <input type="hidden" name="update_pg" value="1">
              <input type="hidden" name="pg_id" value="<?php echo intval($editingPg['id']); ?>">
              <div class="form-grid">
                <input type="text" name="pg_name" class="form-control" value="<?php echo htmlspecialchars($editingPg['pg_name']); ?>" placeholder="PG Name" required>
                <input type="text" name="location" class="form-control" value="<?php echo htmlspecialchars($editingPg['location'] ?? ''); ?>" placeholder="Location" required>
                <input type="text" name="address" class="form-control" value="<?php echo htmlspecialchars($editingPg['address'] ?? ''); ?>" placeholder="Address">
                <input type="number" step="0.01" name="price_per_bed" class="form-control" value="<?php echo htmlspecialchars((string) ($editingPg['price_per_bed'] ?? 0)); ?>" placeholder="Price Per Bed">
                <input type="number" step="0.01" name="rent" class="form-control" value="<?php echo htmlspecialchars((string) ($editingPg['rent'] ?? 0)); ?>" placeholder="Monthly Rent">
              </div>
              <div class="d-flex gap-2 mt-3">
                <button type="submit" class="btn btn-primary">Save Changes</button>
                <a href="owner_pgs.php" class="btn btn-outline-secondary">Cancel</a>
              </div>
            </form>
          </section>
        <?php endif; ?>

        <div class="page-head">
          <div>
            <h2>My PGs</h2>
            <p>All properties listed under your owner account.</p>
          </div>
          <div class="page-actions">
            <a href="owner_dashboard.php" class="btn btn-outline-secondary action-pill">Dashboard</a>
            <button class="btn btn-primary action-pill" data-bs-toggle="modal" data-bs-target="#addPGModal">+ Add PG</button>
          </div>
        </div>

        

        <section class="row g-4" id="pgs">
          <?php if (!$pgRows): ?>
            <div class="card-panel">No PGs found for your account.</div>
          <?php endif; ?>
          <?php foreach ($pgRows as $pg): ?>
            <?php
              $image = 'https://via.placeholder.com/600x360?text=PG+Image';
              if (!empty($pg['image']) && file_exists(__DIR__ . '/assets/images/' . $pg['image'])) {
                  $image = 'assets/images/' . $pg['image'];
              } elseif (!empty($pg['pg_image']) && file_exists(__DIR__ . '/uploads/' . $pg['pg_image'])) {
                  $image = 'uploads/' . trim((string) $pg['pg_image']);
              } elseif (!empty($pg['pg_images'])) {
                  $images = array_filter(array_map('trim', explode(',', $pg['pg_images'])));
                  if ($images) {
                      $image = 'uploads/' . $images[0];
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
                  <div class="pg-meta"><i class="fas fa-location-dot me-1"></i><?php echo htmlspecialchars(trim((string) (($pg['formatted_address'] ?? '') ?: implode(', ', array_filter([$pg['area'] ?? '', $pg['city'] ?? '', $pg['location'] ?? '']))))); ?></div>
                  <div class="pg-price">₹<?php echo number_format(floatval($pg['price'] ?: $pg['price_per_bed'] ?: $pg['rent'])); ?>/month</div>
                  <div class="mb-2">
                    <span class="info-chip"><i class="fas fa-door-open"></i> <?php echo intval($pg['computed_total_rooms']); ?> Rooms</span>
                    <span class="info-chip"><i class="fas fa-bed"></i> <?php echo intval($pg['computed_available_rooms']); ?> Available</span>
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
                    <a href="owner_pg_details.php?id=<?php echo intval($pg['id']); ?>" class="btn btn-outline-primary btn-sm"><i class="fa fa-eye me-1"></i>View</a>
                    <a href="add_room.php?pg_id=<?php echo intval($pg['id']); ?>" class="btn btn-outline-success btn-sm"><i class="fa fa-plus me-1"></i>Add Room</a>
                    <a href="edit_pg.php?id=<?php echo intval($pg['id']); ?>" class="btn btn-outline-secondary btn-sm"><i class="fa fa-edit me-1"></i>Edit</a>
                    <form method="post" action="delete_pg.php" class="d-inline" onsubmit="return confirm('Delete this PG? This will remove only your own PG listing.');">
                      <input type="hidden" name="id" value="<?php echo intval($pg['id']); ?>">
                      <button type="submit" class="btn btn-outline-danger btn-sm"><i class="fa fa-trash me-1"></i>Delete PG</button>
                    </form>
                  </div>
                </div>
              </article>
            </div>
          <?php endforeach; ?>
        </section>
      </div>
    </main>
  </div>
</div>
<?php include __DIR__ . '/includes/add_pg_modal.php'; ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
