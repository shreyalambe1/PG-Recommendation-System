<?php
session_start();
require_once __DIR__ . '/../db.php';
require __DIR__ . '/owner_module_helpers.php';
require_once __DIR__ . '/../includes/agreement_template.php';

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
$bookingId = intval($_GET['booking_id'] ?? $_POST['booking_id'] ?? 0);
$acceptedBookingStatusSql = ownerAcceptedStatusWhereSql('b');
$guestRefExpr = ownerBookingGuestReferenceExpression($conn, 'b');
$guestJoin = ownerTableExists($conn, 'guests') && $guestRefExpr !== 'NULL'
    ? "LEFT JOIN guests g ON g.id = $guestRefExpr"
    : "";
$guestNameExpr = ownerTableExists($conn, 'guests')
    ? "COALESCE(NULLIF(g.name, ''), NULLIF(b.guest_name, ''), CONCAT('Guest #', b.id))"
    : "COALESCE(NULLIF(b.guest_name, ''), CONCAT('Guest #', b.id))";
$guestEmailExpr = ownerTableExists($conn, 'guests') && ownerColumnExists($conn, 'guests', 'email')
    ? "COALESCE(NULLIF(g.email, ''), '')"
    : "''";
$guestPhoneExpr = ownerTableExists($conn, 'guests') && ownerColumnExists($conn, 'guests', 'phone')
    ? "COALESCE(NULLIF(b.phone, ''), NULLIF(g.phone, ''), '')"
    : "COALESCE(NULLIF(b.phone, ''), '')";

function ownerAgreementPrepare(mysqli $conn, string $sql, string $context): mysqli_stmt
{
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        error_log("owner_agreement SQL prepare failed [$context]: " . $conn->error . " | SQL: " . $sql);
        die("SQL Error: " . htmlspecialchars($conn->error, ENT_QUOTES, 'UTF-8'));
    }

    return $stmt;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $bookingId > 0) {
    $action = trim((string) ($_POST['agreement_action'] ?? ''));

    if ($action === 'generate') {
        error_log("owner_agreement generate requested for booking_id=" . $bookingId);
        $stmt = ownerAgreementPrepare($conn, "
            UPDATE bookings b
            JOIN rooms r ON r.id = b.room_id
            JOIN pg_listings p ON p.id = r.pg_id
            SET b.status = CASE
                    WHEN b.status = 'Accepted' THEN 'Agreement_Pending'
                    ELSE b.status
                END,
                b.agreement_status = CASE
                    WHEN b.agreement_status IN ('Submitted', 'Approved') THEN b.agreement_status
                    ELSE 'Generated'
                END,
                b.agreement_generated_at = NOW(),
                b.owner_message = 'Your booking is accepted. Please complete agreement.'
            WHERE b.id = ?
              AND p.owner_id = ?
              AND LOWER(COALESCE(b.status, '')) IN ('accepted', 'agreement_pending', 'agreement_submitted', 'confirmed')
        ", 'generate agreement');
        $stmt->bind_param("ii", $bookingId, $ownerId);
        $stmt->execute();
        ownerSetFlash('Agreement preview generated successfully.');

        header("Location: owner_agreement.php?booking_id=" . $bookingId);
        exit();
    }

    if ($action === 'upload') {
        error_log("owner_agreement upload requested for booking_id=" . $bookingId);
        $agreementFile = ownerUploadSingleFileToDirectory($_FILES, 'agreement', 'agreements');
        if ($agreementFile === '') {
            ownerSetFlash('Please choose a valid agreement file before uploading.', 'warning');
        } else {
            $stmt = ownerAgreementPrepare($conn, "
                UPDATE bookings b
                JOIN rooms r ON r.id = b.room_id
                JOIN pg_listings p ON p.id = r.pg_id
                SET b.agreement = CASE
                        WHEN b.agreement_status IN ('Submitted', 'Approved') THEN b.agreement
                        ELSE ?
                    END,
                    b.agreement_status = CASE
                        WHEN b.agreement_status IN ('Submitted', 'Approved') THEN b.agreement_status
                        ELSE 'Generated'
                    END,
                    b.agreement_generated_at = NOW(),
                    b.status = CASE
                        WHEN b.status = 'Accepted' THEN 'Agreement_Pending'
                        ELSE b.status
                    END,
                    b.owner_message = 'Your booking is accepted. Please complete agreement.'
                WHERE b.id = ?
                  AND p.owner_id = ?
            ", 'upload agreement');
            $stmt->bind_param("sii", $agreementFile, $bookingId, $ownerId);
            $stmt->execute();
            ownerSetFlash('Agreement uploaded and shared with the guest successfully.');
        }

        header("Location: owner_agreement.php?booking_id=" . $bookingId);
        exit();
    }

    if ($action === 'save_template') {
        $rules = trim((string) ($_POST['agreement_rules'] ?? ''));
        $paymentTerms = trim((string) ($_POST['agreement_payment_terms'] ?? ''));
        $stayConditions = trim((string) ($_POST['agreement_stay_conditions'] ?? ''));
        $customClauses = trim((string) ($_POST['agreement_custom_clauses'] ?? ''));
        $deposit = max(0, (float) ($_POST['deposit'] ?? 0));

        $stmt = ownerAgreementPrepare($conn, "
            UPDATE pg_listings p
            JOIN rooms r ON r.pg_id = p.id
            JOIN bookings b ON b.room_id = r.id
            SET p.deposit = ?,
                p.agreement_rules = ?,
                p.agreement_payment_terms = ?,
                p.agreement_stay_conditions = ?,
                p.agreement_custom_clauses = ?
            WHERE b.id = ?
              AND p.owner_id = ?
        ", 'save agreement template');
        $stmt->bind_param("dssssii", $deposit, $rules, $paymentTerms, $stayConditions, $customClauses, $bookingId, $ownerId);
        $stmt->execute();
        ownerSetFlash('Agreement terms updated successfully.');

        header("Location: owner_agreement.php?booking_id=" . $bookingId);
        exit();
    }
}

$bookingListStmt = ownerAgreementPrepare($conn, "
    SELECT
        b.id,
        b.status,
        COALESCE(NULLIF(b.agreement_status, ''), 'None') AS agreement_status,
        COALESCE(NULLIF(r.room_number, ''), NULLIF(r.room_no, ''), NULLIF(r.room_name, ''), CONCAT('Room ', r.id)) AS room_no_display,
        p.pg_name,
        $guestNameExpr AS guest_name_display
    FROM bookings b
    JOIN rooms r ON r.id = b.room_id
    JOIN pg_listings p ON p.id = r.pg_id
    $guestJoin
    WHERE p.owner_id = ?
      AND LOWER(COALESCE(b.status, '')) IN ('accepted', 'agreement_pending', 'agreement_submitted', 'confirmed')
    ORDER BY
        CASE
            WHEN LOWER(COALESCE(b.status, '')) = 'agreement_submitted' THEN 0
            WHEN LOWER(COALESCE(b.status, '')) = 'agreement_pending' THEN 1
            WHEN LOWER(COALESCE(b.status, '')) = 'accepted' THEN 2
            ELSE 3
        END,
        COALESCE(b.created_at, b.date) DESC,
        b.id DESC
", 'booking list fetch');
$bookingListStmt->bind_param("i", $ownerId);
$bookingListStmt->execute();
$bookingList = $bookingListStmt->get_result()->fetch_all(MYSQLI_ASSOC);

if ($bookingId <= 0 && $bookingList) {
    $bookingId = intval($bookingList[0]['id']);
}

$booking = null;
if ($bookingId > 0) {
    $stmt = ownerAgreementPrepare($conn, "
        SELECT
            b.*,
            r.*,
            p.*,
            COALESCE(NULLIF(b.owner_message, ''), '') AS owner_message_display,
            COALESCE(NULLIF(b.guest_message, ''), '') AS guest_message_display,
            CASE
                WHEN b.agreement_status IN ('Submitted', 'Approved') THEN COALESCE(
                    NULLIF(b.agreement_file, ''),
                    CASE
                        WHEN b.agreement LIKE 'agreements/generated/%' THEN NULL
                        ELSE NULLIF(b.agreement, '')
                    END,
                    ''
                )
                ELSE ''
            END AS agreement_path,
            COALESCE(NULLIF(b.guest_photo, ''), NULLIF(b.tenant_photo, ''), '') AS guest_photo_path,
            COALESCE(NULLIF(b.guest_signature, ''), '') AS guest_signature_path,
            COALESCE(NULLIF(r.room_number, ''), NULLIF(r.room_no, ''), NULLIF(r.room_name, ''), CONCAT('Room ', r.id)) AS room_no_display,
            COALESCE(NULLIF(r.room_type, ''), NULLIF(r.type, ''), 'Sharing') AS room_type_display,
            $guestNameExpr AS guest_name_display,
            $guestEmailExpr AS guest_email_display,
            $guestPhoneExpr AS guest_phone_display
        FROM bookings b
        JOIN rooms r ON b.room_id = r.id
        JOIN pg_listings p ON r.pg_id = p.id
        $guestJoin
        WHERE b.id = ?
          AND p.owner_id = ?
          AND $acceptedBookingStatusSql
        LIMIT 1
    ", 'booking detail fetch');
    $stmt->bind_param("ii", $bookingId, $ownerId);
    $stmt->execute();
    $booking = $stmt->get_result()->fetch_assoc();
}

$flash = ownerPullFlash();
$ownerActivePage = 'agreement';
$pageTitle = 'Agreement Module';
$ownerTopbarLeftHtml = '<button class="hamburger" type="button"><i class="fas fa-bars"></i></button><div class="fw-semibold fs-5">Agreement Module</div>';

$rentPerBed = 0.0;
$rentPerRoom = 0.0;
$agreementPath = '';
$agreementUrl = '';
$agreementExtension = '';
$guestPhotoUrl = '';
$guestSignatureUrl = '';
$guestSignaturePath = '';
$canonicalStatus = 'pending';
$agreementStatus = 'None';
$agreementTemplateData = [];

if ($booking) {
    $canonicalStatus = ownerCanonicalBookingStatus($booking['status'] ?? 'Pending');
    $agreementStatus = trim((string) ($booking['agreement_status'] ?? 'None'));
    $agreementStatusDisplay = $agreementStatus === 'Approved' ? 'Verified' : $agreementStatus;
    $agreementPath = trim((string) ($booking['agreement_path'] ?? ''));
    $guestPhotoPath = trim((string) ($booking['guest_photo_path'] ?? ''));
    $guestPhotoUrl = $guestPhotoPath !== '' ? ownerBuildUploadUrl($guestPhotoPath) : '';
    $guestSignaturePath = trim((string) ($booking['guest_signature_path'] ?? ''));
    $guestSignatureUrl = $guestSignaturePath !== '' ? ownerBuildUploadUrl($guestSignaturePath) : '';

    if ($agreementPath !== '') {
        $agreementUrl = ownerBuildUploadUrl($agreementPath);
        $agreementExtension = strtolower(pathinfo($agreementPath, PATHINFO_EXTENSION));
    }
    $agreementUrl = $agreementUrl !== '' && strpos($agreementUrl, 'uploads/') === 0
        ? agreementCacheBustedUrl($agreementUrl, $agreementPath)
        : $agreementUrl;
    $guestPhotoUrl = $guestPhotoUrl !== '' ? agreementCacheBustedUrl($guestPhotoUrl, $guestPhotoPath) : '';
    $guestSignatureUrl = $guestSignatureUrl !== '' ? agreementCacheBustedUrl($guestSignatureUrl, $guestSignaturePath) : '';
    $rentPerRoom = (float) ($booking['price_per_room'] ?? $booking['price'] ?? 0);
    if (!empty($booking['price_per_bed'])) {
        $rentPerBed = (float) $booking['price_per_bed'];
    } elseif ($rentPerRoom > 0 && !empty($booking['total_beds'])) {
        $rentPerBed = $rentPerRoom / max(1, (int) $booking['total_beds']);
    }

    $agreementTemplateData = [
        'booking_id' => $bookingId,
        'pg_name' => $booking['pg_name'] ?? '-',
        'owner_name' => $owner['name'] ?? 'Owner',
        'owner_phone' => $booking['contact_number'] ?? '-',
        'address' => $booking['address'] ?? '-',
        'guest_name' => $booking['guest_name_display'] ?? '-',
        'guest_phone' => ($booking['guest_phone_display'] ?? '') !== '' ? $booking['guest_phone_display'] : '-',
        'guest_email' => ($booking['guest_email_display'] ?? '') !== '' ? $booking['guest_email_display'] : '-',
        'aadhaar' => $booking['id_proof'] ?? '-',
        'room_no' => $booking['room_no_display'] ?? '-',
        'room_type' => $booking['room_type_display'] ?? 'Sharing',
        'total_beds' => max(1, intval($booking['total_beds'] ?? $booking['beds'] ?? 1)),
        'allocated_bed' => max(1, intval($booking['beds_booked'] ?? $booking['guests'] ?? 1)),
        'price_per_room' => $rentPerRoom,
        'price_per_bed' => $rentPerBed,
        'deposit' => (float) ($booking['deposit'] ?? 0),
        'rules' => $booking['agreement_rules'] ?? '',
        'payment_terms' => $booking['agreement_payment_terms'] ?? '',
        'stay_conditions' => $booking['agreement_stay_conditions'] ?? '',
        'custom_clauses' => $booking['agreement_custom_clauses'] ?? '',
        'check_in' => $booking['check_in'] ?? '-',
        'check_out' => $booking['check_out'] ?? '-',
        'photo_url' => $guestPhotoUrl,
        'photo_path' => $guestPhotoPath,
        'signature_url' => $guestSignatureUrl,
        'signature_path' => $guestSignaturePath,
    ];
}

$ownerPageStyles = <<<CSS
.agreement-shell{display:grid;grid-template-columns:320px 1fr;gap:24px}
.booking-rail,.preview-column{display:flex;flex-direction:column;gap:20px}
.info-hero,.booking-switcher,.actions-card,.preview-card{
  background:#fff;
  border:1px solid #e7edf5;
  border-radius:22px;
  box-shadow:0 18px 40px rgba(15,23,42,.08);
}
.info-hero{padding:24px 26px;background:linear-gradient(135deg,#ffffff 0%,#f9fbff 100%)}
.hero-title{display:flex;justify-content:space-between;align-items:flex-start;gap:18px;margin-bottom:18px}
.hero-title h2{margin:0;font-size:1.9rem;font-weight:800;color:#11233f}
.hero-title p{margin:8px 0 0;color:#5b6b82;font-size:.95rem}
.hero-badge{
  display:inline-flex;align-items:center;gap:8px;
  background:#eff6ff;color:#1d4ed8;padding:10px 16px;border-radius:999px;
  font-size:.82rem;font-weight:700
}
.hero-grid{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:14px}
.hero-card{
  background:#f8fafc;border:1px solid #e2e8f0;border-radius:18px;padding:15px 16px;min-height:98px
}
.hero-card .label{display:flex;align-items:center;gap:10px;color:#64748b;font-size:.8rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em}
.hero-card .value{margin-top:12px;color:#10223f;font-size:1rem;font-weight:700;line-height:1.45}
.booking-switcher{padding:18px}
.switcher-header{display:flex;justify-content:space-between;align-items:center;gap:12px;margin-bottom:14px}
.switcher-header h3,.actions-card h3,.preview-head h3{margin:0;font-size:1.15rem;font-weight:800;color:#122541}
.switcher-list{display:flex;flex-direction:column;gap:10px;max-height:320px;overflow:auto}
.switch-link{
  display:block;text-decoration:none;padding:14px 16px;border-radius:16px;border:1px solid #e5ebf3;background:#f8fafc;color:#18273f;
  transition:.18s ease
}
.switch-link:hover,.switch-link.active{background:#eef4ff;border-color:#bfd4ff;transform:translateY(-1px)}
.switch-title{font-weight:700}
.switch-meta{margin-top:4px;font-size:.84rem;color:#64748b}
.actions-card{padding:22px}
.action-button{
  width:100%;display:flex;align-items:center;justify-content:center;gap:12px;border:0;border-radius:16px;
  padding:14px 16px;font-weight:800;font-size:.96rem;color:#fff;transition:.18s ease;text-decoration:none
}
.action-button:hover{transform:translateY(-1px);color:#fff}
.btn-generate{background:linear-gradient(135deg,#2563eb,#3b82f6)}
.btn-upload{background:linear-gradient(135deg,#16a34a,#22c55e)}
.btn-view{background:linear-gradient(135deg,#7c3aed,#8b5cf6)}
.btn-download{background:linear-gradient(135deg,#ea580c,#f59e0b)}
.btn-disabled{background:#cbd5e1!important;cursor:not-allowed!important}
.upload-shell{background:#f8fafc;border:1px dashed #cbd5e1;border-radius:18px;padding:16px}
.preview-card{padding:24px;background:#fbfdff}
.preview-head{display:flex;justify-content:space-between;align-items:center;gap:18px;margin-bottom:18px}
.paper{
  position:relative;
  width:100%;max-width:820px;margin:0 auto;background:#fff;border:1px solid #dbe4ee;border-radius:24px;
  box-shadow:0 24px 50px rgba(15,23,42,.10);padding:40px 46px
}
.paper-title{text-align:center;margin:0 150px 26px 0}
.paper-title h1{margin:0;font-size:2rem;font-weight:800;letter-spacing:.05em;color:#0f172a}
.paper-title p{margin:10px 0 0;color:#64748b}
.passport-photo{position:absolute;top:34px;right:42px;width:120px;height:140px;border:2px solid #1f2937;background:#fff;display:flex;align-items:center;justify-content:center;text-align:center;color:#64748b;font-size:.78rem;font-weight:800;overflow:hidden}
.passport-photo img{width:100%;height:100%;object-fit:cover}
.section-block{margin-bottom:24px}
.section-block h4{margin:0 0 12px;font-size:1rem;font-weight:800;color:#0f172a;letter-spacing:.03em}
.section-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px 18px}
.paper-item{background:#f8fafc;border:1px solid #e2e8f0;border-radius:14px;padding:12px 14px}
.paper-item .small-label{color:#64748b;font-size:.8rem;font-weight:700;text-transform:uppercase}
.paper-item .small-value{margin-top:8px;color:#10223f;font-weight:700;line-height:1.45}
.rules-list{margin:0;padding-left:18px;color:#334155;line-height:1.8}
.sign-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:24px;margin-top:22px}
.sign-box{padding-top:18px;border-top:2px dashed #94a3b8;color:#334155;font-weight:700}
.submitted-file{
  border:1px solid #dbe4ee;border-radius:16px;padding:13px;background:#f8fafc
}
.preview-frame{
  width:100%;height:420px;border:1px solid #dbe4ee;border-radius:18px;background:#fff;margin-bottom:18px
}
@media (max-width:1280px){
  .hero-grid{grid-template-columns:repeat(3,minmax(0,1fr))}
}
@media (max-width:1100px){
  .agreement-shell{grid-template-columns:1fr}
  .hero-grid{grid-template-columns:repeat(2,minmax(0,1fr))}
}
@media (max-width:768px){
  .hero-grid,.section-grid,.sign-grid{grid-template-columns:1fr}
  .paper{padding:26px 20px}
}
@media print{
  .sidebar,.topbar,.booking-rail,.flash-banner,.preview-head .btn,.preview-card .alert{display:none!important}
  .page-shell{margin-left:0!important}
  .content{padding:0!important}
  .preview-card,.paper{box-shadow:none!important;border:0!important}
  body{background:#fff!important}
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

        <?php if (!$booking): ?>
          <section class="info-hero">
            <div class="hero-title">
              <div>
                <h2>Agreement Module</h2>
                <p>No active agreement bookings are available yet. Approve a booking request to start sharing the agreement with the guest.</p>
              </div>
            </div>
          </section>
        <?php else: ?>
          <section class="info-hero mb-4">
            <div class="hero-title">
              <div>
                <h2>Agreement Module</h2>
                <p>Create, upload, preview, and share the agreement with your guest from one place.</p>
              </div>
              <span class="hero-badge"><i class="fas fa-file-signature"></i> <?php echo htmlspecialchars(ownerBookingStatusLabel($booking['status'] ?? 'Pending')); ?></span>
            </div>

            <?php if (($booking['guest_message_display'] ?? '') !== ''): ?>
              <div class="alert alert-secondary mb-4"><?php echo htmlspecialchars($booking['guest_message_display']); ?></div>
            <?php endif; ?>

            <div class="hero-grid">
              <div class="hero-card">
                <div class="label"><i class="fas fa-building"></i> PG Name</div>
                <div class="value"><?php echo htmlspecialchars($booking['pg_name'] ?? '-'); ?></div>
              </div>
              <div class="hero-card">
                <div class="label"><i class="fas fa-door-open"></i> Room No</div>
                <div class="value"><?php echo htmlspecialchars($booking['room_no_display'] ?? '-'); ?><br><span class="text-muted fs-6"><?php echo htmlspecialchars($booking['room_type_display'] ?? 'Sharing'); ?></span></div>
              </div>
              <div class="hero-card">
                <div class="label"><i class="fas fa-user"></i> Guest Name</div>
                <div class="value"><?php echo htmlspecialchars($booking['guest_name_display'] ?? '-'); ?></div>
              </div>
              <div class="hero-card">
                <div class="label"><i class="fas fa-phone"></i> Phone</div>
                <div class="value"><?php echo htmlspecialchars(($booking['guest_phone_display'] ?? '') !== '' ? $booking['guest_phone_display'] : '-'); ?></div>
              </div>
              <div class="hero-card">
                <div class="label"><i class="fas fa-calendar-days"></i> Check-in Date</div>
                <div class="value"><?php echo htmlspecialchars($booking['check_in'] ?? '-'); ?></div>
              </div>
              <div class="hero-card">
                <div class="label"><i class="fas fa-indian-rupee-sign"></i> Price</div>
                <div class="value">Rs. <?php echo number_format($rentPerBed, 2); ?> / Bed<br><span class="text-muted fs-6">Rs. <?php echo number_format($rentPerRoom, 2); ?> / Room</span></div>
              </div>
            </div>
          </section>

          <section class="agreement-shell">
            <div class="booking-rail">
              <div class="booking-switcher">
                <div class="switcher-header">
                  <h3>Agreement Bookings</h3>
                  <span class="text-muted small"><?php echo count($bookingList); ?> active</span>
                </div>
                <div class="switcher-list">
                  <?php foreach ($bookingList as $bookingItem): ?>
                    <a href="owner_agreement.php?booking_id=<?php echo intval($bookingItem['id']); ?>" class="switch-link <?php echo intval($bookingItem['id']) === intval($bookingId) ? 'active' : ''; ?>">
                      <div class="switch-title"><?php echo htmlspecialchars($bookingItem['pg_name']); ?> · <?php echo htmlspecialchars($bookingItem['room_no_display']); ?></div>
                      <div class="switch-meta"><?php echo htmlspecialchars($bookingItem['guest_name_display']); ?> · <?php echo htmlspecialchars(ownerBookingStatusLabel($bookingItem['status'] ?? 'Pending')); ?> · <?php echo htmlspecialchars(($bookingItem['agreement_status'] ?? 'None') === 'Approved' ? 'Verified' : ($bookingItem['agreement_status'] ?? 'None')); ?></div>
                    </a>
                  <?php endforeach; ?>
                </div>
              </div>

              <div class="actions-card">
                <h3 class="mb-3">Agreement Actions</h3>

                <form method="post" class="mb-3">
                  <input type="hidden" name="booking_id" value="<?php echo intval($bookingId); ?>">
                  <input type="hidden" name="agreement_action" value="generate">
                  <button type="submit" class="action-button btn-generate"><i class="fas fa-bolt"></i> Generate Agreement</button>
                </form>

                <div class="upload-shell mb-3">
                  <form method="post" enctype="multipart/form-data">
                    <input type="hidden" name="booking_id" value="<?php echo intval($bookingId); ?>">
                    <input type="hidden" name="agreement_action" value="upload">
                    <label class="form-label fw-semibold mb-2">Upload Agreement</label>
                    <input type="file" name="agreement" class="form-control mb-3" required>
                    <button type="submit" class="action-button btn-upload"><i class="fas fa-upload"></i> Upload Agreement</button>
                  </form>
                </div>

                <div class="upload-shell mb-3">
                  <form method="post">
                    <input type="hidden" name="booking_id" value="<?php echo intval($bookingId); ?>">
                    <input type="hidden" name="agreement_action" value="save_template">
                    <label class="form-label fw-semibold mb-2">Security Deposit</label>
                    <input type="number" min="0" step="0.01" name="deposit" class="form-control mb-3" value="<?php echo htmlspecialchars((string) ($booking['deposit'] ?? 0)); ?>">
                    <label class="form-label fw-semibold mb-2">Payment Terms</label>
                    <textarea name="agreement_payment_terms" class="form-control mb-3" rows="3"><?php echo htmlspecialchars((string) ($booking['agreement_payment_terms'] ?? '')); ?></textarea>
                    <label class="form-label fw-semibold mb-2">PG Rules</label>
                    <textarea name="agreement_rules" class="form-control mb-3" rows="4"><?php echo htmlspecialchars((string) ($booking['agreement_rules'] ?? '')); ?></textarea>
                    <label class="form-label fw-semibold mb-2">Stay Conditions</label>
                    <textarea name="agreement_stay_conditions" class="form-control mb-3" rows="3"><?php echo htmlspecialchars((string) ($booking['agreement_stay_conditions'] ?? '')); ?></textarea>
                    <label class="form-label fw-semibold mb-2">Custom Clauses</label>
                    <textarea name="agreement_custom_clauses" class="form-control mb-3" rows="3"><?php echo htmlspecialchars((string) ($booking['agreement_custom_clauses'] ?? '')); ?></textarea>
                    <button type="submit" class="action-button btn-generate"><i class="fas fa-pen-to-square"></i> Save Template</button>
                  </form>
                </div>

                <a href="#agreement-paper" class="action-button btn-view mb-3"><i class="fas fa-eye"></i> View Agreement</a>
                <button type="button" class="action-button btn-download mb-3" onclick="console.log('owner_agreement download generation', { bookingId: <?php echo intval($bookingId); ?>, ts: Date.now() }); window.print();"><i class="fas fa-download"></i> Download Agreement</button>

                <?php if ($agreementStatus === 'Submitted' && $canonicalStatus === 'agreement_submitted'): ?>
                  <?php if ($agreementUrl !== ''): ?>
                    <a href="<?php echo htmlspecialchars($agreementUrl); ?>" target="_blank" class="action-button btn-view mb-3"><i class="fas fa-file-signature"></i> View Signed Agreement</a>
                  <?php endif; ?>
                  <?php if ($guestPhotoUrl !== ''): ?>
                    <a href="<?php echo htmlspecialchars($guestPhotoUrl); ?>" target="_blank" class="action-button btn-download mb-3"><i class="fas fa-image"></i> View Passport Photo</a>
                  <?php endif; ?>
                  <form method="post" action="owner_booking_action.php">
                    <input type="hidden" name="booking_action" value="verify_confirm">
                    <input type="hidden" name="booking_id" value="<?php echo intval($bookingId); ?>">
                    <button type="submit" class="action-button btn-upload mb-3" onclick="return confirm('Verify the submitted agreement and confirm this booking?')"><i class="fas fa-circle-check"></i> Approve Agreement</button>
                  </form>
                  <form method="post" action="owner_booking_action.php">
                    <input type="hidden" name="booking_action" value="reject_agreement">
                    <input type="hidden" name="booking_id" value="<?php echo intval($bookingId); ?>">
                    <textarea name="rejection_reason" class="form-control mb-2" rows="3" placeholder="Reason for rejection"></textarea>
                    <button type="submit" class="action-button btn-download" onclick="return confirm('Reject this submitted agreement and ask the guest to upload again?')"><i class="fas fa-circle-xmark"></i> Reject Agreement</button>
                  </form>
                <?php endif; ?>
              </div>
            </div>

            <div class="preview-column">
              <div class="preview-card">
                <div class="preview-head">
                  <div>
                    <h3>Agreement Preview</h3>
                    <div class="text-muted">Clean paper-style preview that can be shared with the guest immediately after approval.</div>
                  </div>
                  <button type="button" class="btn btn-outline-primary" onclick="window.print()"><i class="fas fa-print me-2"></i>Print</button>
                </div>

                <?php if (($booking['owner_message_display'] ?? '') !== ''): ?>
                  <div class="alert alert-info mb-4"><?php echo htmlspecialchars($booking['owner_message_display']); ?></div>
                <?php endif; ?>

                <?php if ($agreementUrl !== '' && $agreementStatus === 'Submitted'): ?>
                  <div class="submitted-file mb-4">
                    <div class="fw-bold mb-1">Submitted signed agreement</div>
                    <a href="<?php echo htmlspecialchars($agreementUrl); ?>" target="_blank">Open uploaded file</a>
                  </div>
                <?php endif; ?>

                <?php echo agreementRenderPaper($agreementTemplateData); ?>
              </div>
            </div>
          </section>
        <?php endif; ?>
      </div>
    </main>
  </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
console.log('owner_agreement preview refresh', { bookingId: <?php echo intval($bookingId); ?>, ts: Date.now() });
</script>
</body>
</html>
