<?php
session_start();
require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../guest/guest_module_helpers.php";
require_once __DIR__ . '/agreement_template.php';

$agreementPageSelf = basename((string) ($_SERVER['PHP_SELF'] ?? 'guest_agreement.php'));

if (!isset($_SESSION['guest'])) {
    header("Location: guest_login.php");
    exit();
}

guestEnsureBookingSchema($conn);
guestSyncInventory($conn);

$guest = guestGetLoggedInGuest($conn, $_SESSION['guest']);
if (!$guest) {
    header("Location: guest_login.php");
    exit();
}

$sessionUserName = guestGetSessionUserName();
if ($sessionUserName === '') {
    $sessionUserName = trim((string) ($guest['name'] ?? ''));
    $_SESSION['user_name'] = $sessionUserName;
}
$_SESSION['user_id'] = intval($guest['id'] ?? ($_SESSION['user_id'] ?? 0));

function agreementPreviewFlash(string $message, string $type = 'success'): void
{
    $_SESSION['agreement_preview_flash'] = ['message' => $message, 'type' => $type];
}

function agreementPreviewPullFlash(): ?array
{
    if (!isset($_SESSION['agreement_preview_flash'])) {
        return null;
    }

    $flash = $_SESSION['agreement_preview_flash'];
    unset($_SESSION['agreement_preview_flash']);
    return $flash;
}

function agreementPreviewPrepare(mysqli $conn, string $sql, string $context): mysqli_stmt
{
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        error_log("agreement_preview SQL prepare failed [$context]: " . $conn->error . " | SQL: " . $sql);
        die($conn->error);
    }

    return $stmt;
}

function agreementPreviewUpload(array $file, string $directory, array $allowedExtensions): string
{
    $error = $file['error'] ?? UPLOAD_ERR_NO_FILE;
    $tmpName = (string) ($file['tmp_name'] ?? '');
    $originalName = basename((string) ($file['name'] ?? ''));
    $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

    if ($originalName === '' || $error !== UPLOAD_ERR_OK || !is_uploaded_file($tmpName)) {
        return '';
    }

    if (!in_array($extension, $allowedExtensions, true)) {
        return '';
    }

    // ROOT uploads folder: pg_system/uploads/
    $uploadRoot = dirname(__DIR__) . '/uploads';
    $uploadDir = $uploadRoot . '/' . trim($directory, '/');

    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0777, true);
    }

    $safeFile = preg_replace('/[^A-Za-z0-9._-]/', '_', $originalName);

    $storedPath = trim($directory, '/') . '/'
        . time() . '_' . mt_rand(100, 999) . '_' . $safeFile;

    $targetPath = $uploadRoot . '/' . $storedPath;

    return move_uploaded_file($tmpName, $targetPath) ? $storedPath : '';
}

function agreementPreviewNotifySubmitted(mysqli $conn, int $ownerId, int $bookingId): void
{
    if ($ownerId <= 0 || $bookingId <= 0 || !guestTableExists($conn, 'notifications')) {
        return;
    }

    $stmt = agreementPreviewPrepare($conn, "
        INSERT INTO notifications (owner_id, booking_id, message, is_read, status, created_at)
        VALUES (?, ?, 'Signed agreement uploaded', 0, 'Unread', CURRENT_TIMESTAMP)
        ON DUPLICATE KEY UPDATE
            message = VALUES(message),
            is_read = 0,
            status = 'Unread',
            created_at = CURRENT_TIMESTAMP
    ", 'notify agreement submitted');
    $stmt->bind_param("ii", $ownerId, $bookingId);
    $stmt->execute();
}

function agreementPreviewRedirect(int $bookingId): void
{
    global $agreementPageSelf;

    $target = $agreementPageSelf !== '' ? $agreementPageSelf : 'guest_agreement.php';
    if ($bookingId > 0) {
        $target .= '?booking_id=' . $bookingId . '&v=' . time();
    }
    header("Location: " . $target);
    exit();
}

$ownership = guestBuildBookingOwnershipFilter($conn, $guest, 'b');
$hasGuestIdColumn = guestColumnExists($conn, 'bookings', 'guest_id');
$hasUserIdColumn = guestColumnExists($conn, 'bookings', 'user_id');
if ($hasGuestIdColumn && $hasUserIdColumn) {
    $ownership = [
        'conditions' => ['(b.guest_id = ? OR b.user_id = ?)'],
        'params' => [intval($guest['id'] ?? 0), intval($guest['id'] ?? 0)],
        'types' => 'ii',
    ];
} elseif ($hasGuestIdColumn) {
    $ownership = [
        'conditions' => ['b.guest_id = ?'],
        'params' => [intval($guest['id'] ?? 0)],
        'types' => 'i',
    ];
} elseif ($hasUserIdColumn) {
    $ownership = [
        'conditions' => ['b.user_id = ?'],
        'params' => [intval($guest['id'] ?? 0)],
        'types' => 'i',
    ];
}

if (!count($ownership['conditions'])) {
    die('Unable to verify booking ownership for this guest.');
}

$ownershipSql = '(' . implode(' OR ', $ownership['conditions']) . ')';
$ownershipParams = $ownership['params'];
$ownershipTypes = $ownership['types'];
$bookingId = intval($_GET['booking_id'] ?? $_POST['booking_id'] ?? 0);

$roomNoExpr = guestRoomNoExpr('r');
$roomTypeExpr = guestRoomTypeExpr($conn, 'r');
$totalBedsExpr = guestRoomTotalBedsExpr($conn, 'r');
$ownerJoinSql = guestTableExists($conn, 'owners') ? "LEFT JOIN owners o ON o.id = p.owner_id" : "";
$ownerNameExpr = guestTableExists($conn, 'owners') ? "COALESCE(NULLIF(o.name, ''), 'Owner')" : "'Owner'";
$ownerPhoneParts = [];
if (guestColumnExists($conn, 'pg_listings', 'contact_number')) {
    $ownerPhoneParts[] = "NULLIF(p.contact_number, '')";
}
if ($ownerJoinSql !== '' && guestColumnExists($conn, 'owners', 'phone')) {
    $ownerPhoneParts[] = "NULLIF(o.phone, '')";
}
$ownerPhoneExpr = $ownerPhoneParts ? "COALESCE(" . implode(', ', $ownerPhoneParts) . ", '')" : "''";
$agreementRulesExpr = guestColumnExists($conn, 'pg_listings', 'agreement_rules') ? "COALESCE(NULLIF(p.agreement_rules, ''), '')" : "''";
$agreementPaymentTermsExpr = guestColumnExists($conn, 'pg_listings', 'agreement_payment_terms') ? "COALESCE(NULLIF(p.agreement_payment_terms, ''), '')" : "''";
$agreementStayConditionsExpr = guestColumnExists($conn, 'pg_listings', 'agreement_stay_conditions') ? "COALESCE(NULLIF(p.agreement_stay_conditions, ''), '')" : "''";
$agreementCustomClausesExpr = guestColumnExists($conn, 'pg_listings', 'agreement_custom_clauses') ? "COALESCE(NULLIF(p.agreement_custom_clauses, ''), '')" : "''";

$guestAccountTable = 'guests';
$guestAccountJoinSql = "LEFT JOIN `$guestAccountTable` u ON u.id = COALESCE(b.user_id, b.guest_id)";
$guestNameAccountExpr = guestColumnExists($conn, $guestAccountTable, 'name') ? "NULLIF(u.name, '')" : "NULL";
$guestEmailAccountExpr = guestColumnExists($conn, $guestAccountTable, 'email') ? "NULLIF(u.email, '')" : "NULL";
$guestPhoneAccountExpr = guestColumnExists($conn, $guestAccountTable, 'phone') ? "NULLIF(u.phone, '')" : "NULL";
$guestPhotoProfileExpr = guestColumnExists($conn, $guestAccountTable, 'profile_photo') ? "NULLIF(u.profile_photo, '')" : "NULL";
$guestAadhaarExpr = guestColumnExists($conn, $guestAccountTable, 'aadhaar')
    ? "NULLIF(u.aadhaar, '')"
    : (guestColumnExists($conn, $guestAccountTable, 'id_number') ? "NULLIF(u.id_number, '')" : "NULL");

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $bookingId > 0) {
    $action = trim((string) ($_POST['agreement_action'] ?? ''));

    if ($action === 'generate') {
        error_log("agreement_preview generate action booking_id=" . $bookingId);
        $stmt = agreementPreviewPrepare($conn, "
            UPDATE bookings b
            JOIN rooms r ON r.id = b.room_id
            JOIN pg_listings p ON p.id = r.pg_id
            SET b.agreement_status = CASE
                    WHEN b.agreement_status IN ('Submitted', 'Approved') THEN b.agreement_status
                    ELSE 'Generated'
                END,
                b.status = CASE
                    WHEN LOWER(COALESCE(b.status, '')) IN ('pending', 'accepted', 'agreement_pending') THEN 'Agreement_Pending'
                    ELSE b.status
                END,
                b.agreement_generated_at = NOW(),
                b.guest_message = 'Agreement generated by guest',
                b.owner_message = COALESCE(NULLIF(b.owner_message, ''), 'Agreement generated. Please upload signed agreement.')
            WHERE b.id = ?
              AND $ownershipSql
              AND LOWER(COALESCE(b.status, '')) IN ('accepted', 'agreement_pending', 'agreement_submitted', 'confirmed')
        ", 'generate agreement');
        $params = array_merge([$bookingId], $ownershipParams);
        $stmt->bind_param('i' . $ownershipTypes, ...$params);
        $stmt->execute();
        agreementPreviewFlash($stmt->affected_rows >= 0 ? 'Agreement generated from the latest booking data.' : 'Unable to generate agreement.', $stmt->affected_rows >= 0 ? 'success' : 'warning');
        agreementPreviewRedirect($bookingId);
    }

    if ($action === 'upload_photo') {
        error_log("agreement_preview upload passport photo booking_id=" . $bookingId);
        $photo = agreementPreviewUpload($_FILES['guest_photo'] ?? [], 'passport_photos', ['jpg', 'jpeg', 'png']);
        if ($photo === '') {
            agreementPreviewFlash('Please upload a valid JPG, JPEG, or PNG passport photo.', 'warning');
        } else {
            $stmt = agreementPreviewPrepare($conn, "
                UPDATE bookings b
                JOIN rooms r ON r.id = b.room_id
                JOIN pg_listings p ON p.id = r.pg_id
                SET b.guest_photo = ?, b.tenant_photo = ?
                WHERE b.id = ? AND $ownershipSql
            ", 'upload passport photo');
            $params = array_merge([$photo, $photo, $bookingId], $ownershipParams);
            $stmt->bind_param('ssi' . $ownershipTypes, ...$params);
            $stmt->execute();
            agreementPreviewFlash('Passport photo uploaded.');
        }
        agreementPreviewRedirect($bookingId);
    }

    if ($action === 'upload_signature') {
        error_log("agreement_preview upload signature booking_id=" . $bookingId);
        $signature = agreementPreviewUpload($_FILES['guest_signature'] ?? [], 'signatures', ['jpg', 'jpeg', 'png']);
        if ($signature === '') {
            agreementPreviewFlash('Please upload a valid JPG, JPEG, or PNG signature.', 'warning');
        } else {
            $stmt = agreementPreviewPrepare($conn, "
                UPDATE bookings b
                JOIN rooms r ON r.id = b.room_id
                JOIN pg_listings p ON p.id = r.pg_id
                SET b.guest_signature = ?
                WHERE b.id = ? AND $ownershipSql
            ", 'upload guest signature');
            $params = array_merge([$signature, $bookingId], $ownershipParams);
            $stmt->bind_param('si' . $ownershipTypes, ...$params);
            $stmt->execute();
            agreementPreviewFlash('Signature uploaded.');
        }
        agreementPreviewRedirect($bookingId);
    }

    if ($action === 'upload_signed') {
        error_log("agreement_preview upload signed agreement booking_id=" . $bookingId);
        $agreementFile = agreementPreviewUpload($_FILES['agreement_file'] ?? [], 'agreements', ['pdf', 'jpg', 'jpeg', 'png']);
        if ($agreementFile === '') {
            agreementPreviewFlash('Please upload a valid signed PDF, JPG, JPEG, or PNG agreement.', 'warning');
            agreementPreviewRedirect($bookingId);
        }

        $stmt = agreementPreviewPrepare($conn, "
            UPDATE bookings b
            JOIN rooms r ON r.id = b.room_id
            JOIN pg_listings p ON p.id = r.pg_id
            SET b.agreement_file = ?,
                b.agreement = ?,
                b.agreement_status = 'Submitted',
                b.status = 'Agreement_Submitted',
                b.agreement_uploaded_at = NOW(),
                b.guest_message = 'Signed agreement submitted by guest',
                b.owner_status = 'new'
            WHERE b.id = ?
              AND $ownershipSql
              AND LOWER(COALESCE(b.status, '')) IN ('accepted', 'agreement_pending', 'agreement_submitted')
        ", 'upload signed agreement');
        $params = array_merge([$agreementFile, $agreementFile, $bookingId], $ownershipParams);
        $stmt->bind_param('ssi' . $ownershipTypes, ...$params);
        $stmt->execute();

        if ($stmt->affected_rows > 0) {
            $ownerLookup = agreementPreviewPrepare($conn, "
                SELECT p.owner_id
                FROM bookings b
                JOIN rooms r ON r.id = b.room_id
                JOIN pg_listings p ON p.id = r.pg_id
                WHERE b.id = ?
                LIMIT 1
            ", 'lookup owner for notification');
            $ownerLookup->bind_param("i", $bookingId);
            $ownerLookup->execute();
            $ownerRow = $ownerLookup->get_result()->fetch_assoc();
            agreementPreviewNotifySubmitted($conn, intval($ownerRow['owner_id'] ?? 0), $bookingId);
            agreementPreviewFlash('Signed agreement uploaded. Owner verification is pending.');
        } else {
            agreementPreviewFlash('This booking is not ready for signed agreement upload.', 'warning');
        }
        agreementPreviewRedirect($bookingId);
    }
}

$bookingListSql = "
    SELECT b.id, b.status, p.pg_name, $roomNoExpr AS room_no_display
    FROM bookings b
    JOIN rooms r ON r.id = b.room_id
    JOIN pg_listings p ON p.id = r.pg_id
    WHERE $ownershipSql
      AND LOWER(COALESCE(b.status, '')) IN ('accepted', 'agreement_pending', 'agreement_submitted', 'confirmed')
    ORDER BY
        CASE
            WHEN LOWER(COALESCE(b.status, '')) = 'agreement_pending' THEN 0
            WHEN LOWER(COALESCE(b.status, '')) = 'agreement_submitted' THEN 1
            WHEN LOWER(COALESCE(b.status, '')) = 'accepted' THEN 2
            ELSE 3
        END,
        COALESCE(b.created_at, b.date) DESC,
        b.id DESC
";
$bookingListStmt = agreementPreviewPrepare($conn, $bookingListSql, 'booking list');
$bookingListStmt->bind_param($ownershipTypes, ...$ownershipParams);
$bookingListStmt->execute();
$bookingList = $bookingListStmt->get_result()->fetch_all(MYSQLI_ASSOC);

if ($bookingId <= 0 && $bookingList) {
    $bookingId = intval($bookingList[0]['id']);
}

$booking = null;
if ($bookingId > 0) {
    $bookingSql = "
        SELECT
            b.*,
            p.pg_name,
            p.address,
            p.deposit,
            p.owner_id,
            $agreementRulesExpr AS agreement_rules,
            $agreementPaymentTermsExpr AS agreement_payment_terms,
            $agreementStayConditionsExpr AS agreement_stay_conditions,
            $agreementCustomClausesExpr AS agreement_custom_clauses,
            $ownerPhoneExpr AS owner_phone_display,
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
            END AS signed_agreement_path,
            COALESCE(NULLIF(b.guest_photo, ''), NULLIF(b.tenant_photo, ''), $guestPhotoProfileExpr, '') AS guest_photo_path,
            COALESCE(NULLIF(b.guest_signature, ''), '') AS guest_signature_path,
            COALESCE($guestNameAccountExpr, NULLIF(b.guest_name, ''), NULLIF(b.user_name, ''), 'Guest') AS fetched_guest_name,
            COALESCE($guestEmailAccountExpr, ?) AS fetched_guest_email,
            COALESCE(NULLIF(b.phone, ''), $guestPhoneAccountExpr, '') AS fetched_guest_phone,
            COALESCE($guestAadhaarExpr, NULLIF(b.id_proof, ''), '') AS fetched_guest_aadhaar,
            $roomNoExpr AS room_no_display,
            $roomTypeExpr AS room_type_display,
            $totalBedsExpr AS total_beds_display,
            r.beds,
            r.price_per_room,
            r.price_per_bed,
            r.price,
            $ownerNameExpr AS owner_name_display
        FROM bookings b
        JOIN rooms r ON r.id = b.room_id
        JOIN pg_listings p ON p.id = r.pg_id
        $ownerJoinSql
        $guestAccountJoinSql
        WHERE b.id = ?
          AND $ownershipSql
          AND LOWER(COALESCE(b.status, '')) IN ('accepted', 'agreement_pending', 'agreement_submitted', 'confirmed')
        LIMIT 1
    ";
    $bookingStmt = agreementPreviewPrepare($conn, $bookingSql, 'booking detail');
    $bookingParams = array_merge([$guest['email'] ?? '', $bookingId], $ownershipParams);
    $bookingStmt->bind_param('si' . $ownershipTypes, ...$bookingParams);
    $bookingStmt->execute();
    $booking = $bookingStmt->get_result()->fetch_assoc();
}

$flash = agreementPreviewPullFlash();

if (!$booking) {
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Agreement Preview</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body{margin:0;background:#eef3f9;font-family:'Segoe UI',Arial,sans-serif;color:#10223f}
        .toolbar{background:#fff;border-bottom:1px solid #dbe4ee;padding:14px 18px;box-shadow:0 10px 26px rgba(15,23,42,.08)}
        .empty{min-height:calc(100vh - 70px);display:grid;place-items:center;padding:24px}.empty-panel{background:#fff;border:1px solid #dbe4ee;border-radius:18px;padding:28px;box-shadow:0 24px 50px rgba(15,23,42,.12);max-width:520px;text-align:center}
    </style>
</head>
<body>
    <div class="toolbar"><a class="btn btn-outline-primary" href="guest_bookings.php">Back</a></div>
    <main class="empty"><div class="empty-panel"><h1 class="h4 mb-2">No agreement is available</h1><p class="text-muted mb-0">Approved bookings will appear here for agreement completion.</p></div></main>
</body>
</html>
    <?php
    exit();
}

$canonicalStatus = guestCanonicalBookingStatus($booking['status'] ?? 'Pending');
$statusLabel = guestBookingStatusLabel($booking['status'] ?? 'Pending');
$agreementStatus = trim((string) ($booking['agreement_status'] ?? 'None'));
$rentPerRoom = (float) ($booking['price_per_room'] ?? $booking['price'] ?? 0);
$totalBeds = max(1, intval($booking['total_beds_display'] ?? $booking['beds'] ?? 1));
$rentPerBed = !empty($booking['price_per_bed']) ? (float) $booking['price_per_bed'] : ($rentPerRoom > 0 ? $rentPerRoom / $totalBeds : 0);
$allocatedBed = max(1, intval($booking['beds_booked'] ?? $booking['guests'] ?? 1));
$photoPath = trim((string) ($booking['guest_photo_path'] ?? ''));
$signaturePath = trim((string) ($booking['guest_signature_path'] ?? ''));
$signedAgreementPath = trim((string) ($booking['signed_agreement_path'] ?? ''));
$signedAgreementUrl = $signedAgreementPath !== '' ? agreementCacheBustedUrl(guestBuildUploadUrl($signedAgreementPath), $signedAgreementPath) : '';

$guestNameDisplay = trim((string) ($booking['fetched_guest_name'] ?? $booking['guest_name'] ?? $sessionUserName));
$phoneDisplay = trim((string) ($booking['fetched_guest_phone'] ?? $booking['phone'] ?? ($guest['phone'] ?? '')));
$emailDisplay = trim((string) ($booking['fetched_guest_email'] ?? $guest['email'] ?? $_SESSION['guest'] ?? ''));
$aadhaarDisplay = trim((string) ($booking['fetched_guest_aadhaar'] ?? $booking['id_number'] ?? $booking['id_proof'] ?? $guest['aadhaar'] ?? $guest['id_number'] ?? ''));

$agreementTemplateData = [
    'booking_id' => $bookingId,
    'pg_name' => $booking['pg_name'] ?? '-',
    'owner_name' => $booking['owner_name_display'] ?? 'Owner',
    'owner_phone' => ($booking['owner_phone_display'] ?? '') ?: '-',
    'address' => $booking['address'] ?? '-',
    'guest_name' => $guestNameDisplay ?: '-',
    'guest_phone' => $phoneDisplay ?: '-',
    'guest_email' => $emailDisplay ?: '-',
    'aadhaar' => $aadhaarDisplay ?: '-',
    'room_no' => $booking['room_no_display'] ?? '-',
    'room_type' => $booking['room_type_display'] ?? 'Sharing',
    'total_beds' => $totalBeds,
    'allocated_bed' => $allocatedBed,
    'price_per_room' => $rentPerRoom,
    'price_per_bed' => $rentPerBed,
    'deposit' => (float) ($booking['deposit'] ?? 0),
    'rules' => $booking['agreement_rules'] ?? '',
    'payment_terms' => $booking['agreement_payment_terms'] ?? '',
    'stay_conditions' => $booking['agreement_stay_conditions'] ?? '',
    'custom_clauses' => $booking['agreement_custom_clauses'] ?? '',
    'check_in' => $booking['check_in'] ?? '-',
    'check_out' => $booking['check_out'] ?? '-',
    'photo_url' => $photoPath !== ''
    ? '/pg_system/uploads/' . ltrim(str_replace('\\', '/', $photoPath), '/')
    : '',

'photo_path' => $photoPath,

'signature_url' => $signaturePath !== ''
    ? '/pg_system/uploads/' . ltrim(str_replace('\\', '/', $signaturePath), '/')
    : '',

'signature_path' => $signaturePath,
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Agreement Preview</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        :root{--toolbar-h:72px}
        *{box-sizing:border-box}
        body{margin:0;background:#eef3f9;font-family:'Segoe UI',Arial,sans-serif;color:#10223f}
        .doc-toolbar{position:sticky;top:0;z-index:20;min-height:var(--toolbar-h);background:rgba(255,255,255,.96);backdrop-filter:blur(12px);border-bottom:1px solid #dbe4ee;box-shadow:0 10px 26px rgba(15,23,42,.08);padding:12px 18px;display:flex;justify-content:space-between;align-items:center;gap:14px}
        .toolbar-left,.toolbar-actions{display:flex;align-items:center;gap:10px;flex-wrap:wrap}
        .doc-title{font-weight:850;color:#0f172a;line-height:1.1}.doc-meta{font-size:.82rem;color:#64748b;margin-top:3px}
        .status-pill{display:inline-flex;align-items:center;gap:7px;border-radius:999px;padding:8px 12px;background:#eff6ff;color:#1d4ed8;font-weight:800;font-size:.82rem}
        .icon-btn{width:40px;height:40px;border-radius:12px;border:1px solid #dbe4ee;background:#fff;color:#334155;display:inline-flex;align-items:center;justify-content:center;transition:.18s ease}
        .icon-btn:hover{background:#eff6ff;color:#1d4ed8}
        .action-btn{height:40px;border-radius:12px;font-weight:800;display:inline-flex;align-items:center;gap:8px}
        .agreement-workspace{display:grid;grid-template-columns:330px minmax(0,1fr);gap:22px;min-height:calc(100vh - var(--toolbar-h));padding:24px}
        .action-rail{align-self:start;position:sticky;top:96px;background:#fff;border:1px solid #dbe4ee;border-radius:18px;box-shadow:0 18px 42px rgba(15,23,42,.09);padding:18px}
        .action-rail h2{font-size:1.15rem;font-weight:850;margin:0 0 12px;color:#0f172a}
        .rail-actions{display:flex;flex-direction:column;gap:10px;margin-bottom:16px}.rail-actions .btn{justify-content:center}
        .paper-stage{padding:4px 0 24px;overflow:auto}
        .paper{position:relative;width:794px;min-height:1123px;margin:0 auto;background:#fff;border:1px solid #dce5ef;border-radius:10px;box-shadow:0 24px 50px rgba(15,23,42,.14);padding:46px 50px;transform-origin:top center}
        .paper-title{text-align:center;margin:4px 150px 28px 0}.paper-title h1{font-size:1.75rem;font-weight:850;letter-spacing:.04em;margin:0;color:#0f172a}.paper-title p{margin:8px 0 0;color:#64748b}
        .passport-photo{position:absolute;top:34px;right:42px;width:120px;height:140px;border:2px solid #1f2937;background:#fff;display:flex;align-items:center;justify-content:center;text-align:center;color:#64748b;font-size:.78rem;font-weight:800;overflow:hidden}.passport-photo img{width:100%;height:100%;object-fit:cover}
        .section-block{margin-bottom:22px;break-inside:avoid}.section-block h4{font-size:.98rem;margin:0 0 12px;font-weight:850;color:#0f172a;border-bottom:1px solid #dbe4ee;padding-bottom:7px}
        .section-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px 14px}.paper-item{background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;padding:10px 12px}.small-label{font-size:.74rem;font-weight:850;text-transform:uppercase;color:#64748b}.small-value{font-weight:750;color:#10223f;margin-top:6px;line-height:1.4}
        .rules-list{margin:0;padding-left:20px;line-height:1.75;color:#334155}.sign-grid{display:grid;grid-template-columns:repeat(2,1fr);gap:28px;margin-top:28px}.sign-box{border-top:2px solid #94a3b8;padding-top:13px;font-weight:800;color:#334155}
        .flash-note{position:fixed;left:50%;top:86px;transform:translateX(-50%);z-index:30;box-shadow:0 18px 36px rgba(15,23,42,.16);border:0;border-radius:14px;font-weight:800}
        .upload-grid{display:flex;flex-direction:column;gap:12px}.upload-card{border:1px solid #e2e8f0;border-radius:16px;background:#f8fafc;padding:14px}.upload-card h3{font-size:.95rem;font-weight:850;margin:0 0 10px}
        .signed-link{font-size:.84rem;color:#2563eb;text-decoration:none;font-weight:800}
        @media(max-width:1050px){.agreement-workspace{grid-template-columns:1fr}.action-rail{position:static}.doc-toolbar{align-items:flex-start}.toolbar-actions{width:100%}.paper{width:720px;padding:36px 32px}.paper-title{margin-right:128px}.passport-photo{right:28px}}
        @media(max-width:560px){.doc-toolbar{display:block}.toolbar-left{margin-bottom:10px}.action-btn span{display:none}.flash-note{left:12px;right:12px;transform:none}.paper-stage{padding:18px 10px}}
        @media print{.doc-toolbar,.flash-note,.action-rail{display:none!important}.agreement-workspace{display:block;padding:0}.paper-stage{padding:0;overflow:visible}.paper{box-shadow:none;border:0;border-radius:0;width:auto;min-height:auto;transform:none!important;padding:18mm!important}body{background:#fff}}
    </style>
</head>
<body>
    <header class="doc-toolbar">
        <div class="toolbar-left">
            <a href="guest_bookings.php" class="btn btn-outline-primary action-btn"><i class="fas fa-arrow-left"></i><span>Back</span></a>
            <div>
                <div class="doc-title"><?php echo htmlspecialchars($booking['pg_name'] ?? 'Agreement'); ?></div>
                <div class="doc-meta">Booking #<?php echo intval($bookingId); ?> · <?php echo htmlspecialchars($booking['room_no_display'] ?? '-'); ?></div>
            </div>
            <span class="status-pill"><i class="fas fa-file-signature"></i><?php echo htmlspecialchars($statusLabel); ?></span>
        </div>
        <div class="toolbar-actions">
            <form method="post" class="m-0">
                <input type="hidden" name="booking_id" value="<?php echo intval($bookingId); ?>">
                <input type="hidden" name="agreement_action" value="generate">
                <button type="submit" class="btn btn-primary action-btn"><i class="fas fa-bolt"></i><span>Generate</span></button>
            </form>
            <a class="btn btn-outline-primary action-btn" href="#upload-panel"><i class="fas fa-upload"></i><span>Upload</span></a>
            <button class="icon-btn" type="button" title="Download" data-download><i class="fas fa-download"></i></button>
            <button class="icon-btn" type="button" title="Print" data-print><i class="fas fa-print"></i></button>
            <button class="icon-btn" type="button" title="Zoom in" data-zoom="0.08"><i class="fas fa-plus"></i></button>
            <button class="icon-btn" type="button" title="Zoom out" data-zoom="-0.08"><i class="fas fa-minus"></i></button>
        </div>
    </header>

    <?php if ($flash): ?>
        <div class="alert <?php echo ($flash['type'] ?? 'success') === 'warning' ? 'alert-warning' : 'alert-success'; ?> flash-note">
            <?php echo htmlspecialchars($flash['message'] ?? ''); ?>
        </div>
    <?php endif; ?>

    <main class="agreement-workspace">
        <aside class="action-rail" id="upload-panel">
            <h2>Agreement Actions</h2>
            <div class="rail-actions">
                <form method="post" class="m-0">
                    <input type="hidden" name="booking_id" value="<?php echo intval($bookingId); ?>">
                    <input type="hidden" name="agreement_action" value="generate">
                    <button type="submit" class="btn btn-primary w-100"><i class="fas fa-bolt me-2"></i>Generate Agreement</button>
                </form>
                <a href="#agreement-paper" class="btn btn-outline-primary"><i class="fas fa-eye me-2"></i>View Agreement</a>
                <button class="btn btn-outline-primary" type="button" data-download><i class="fas fa-download me-2"></i>Download Agreement</button>
            </div>
            <?php if ($signedAgreementUrl !== ''): ?>
                <div class="alert alert-info py-2">Signed file uploaded: <a class="signed-link" href="<?php echo htmlspecialchars($signedAgreementUrl); ?>" target="_blank">open file</a></div>
            <?php endif; ?>

            <div class="upload-grid">
                <form method="post" enctype="multipart/form-data" class="upload-card">
                    <input type="hidden" name="booking_id" value="<?php echo intval($bookingId); ?>">
                    <input type="hidden" name="agreement_action" value="upload_photo">
                    <h3>1. Passport Photo</h3>
                    <input type="file" name="guest_photo" class="form-control mb-3" accept=".jpg,.jpeg,.png" required>
                    <button class="btn btn-outline-primary w-100" type="submit">Upload</button>
                </form>

                <form method="post" enctype="multipart/form-data" class="upload-card">
                    <input type="hidden" name="booking_id" value="<?php echo intval($bookingId); ?>">
                    <input type="hidden" name="agreement_action" value="upload_signature">
                    <h3>2. Signature</h3>
                    <input type="file" name="guest_signature" class="form-control mb-3" accept=".jpg,.jpeg,.png" required>
                    <button class="btn btn-outline-primary w-100" type="submit">Upload</button>
                </form>

                <form method="post" enctype="multipart/form-data" class="upload-card">
                    <input type="hidden" name="booking_id" value="<?php echo intval($bookingId); ?>">
                    <input type="hidden" name="agreement_action" value="upload_signed">
                    <h3>3. Submit Agreement</h3>
                    <input type="file" name="agreement_file" class="form-control mb-3" accept=".pdf,.jpg,.jpeg,.png" required>
                    <button class="btn btn-success w-100" type="submit">Submit Agreement</button>
                </form>
            </div>
        </aside>
        <section class="paper-stage">
            <?php echo agreementRenderPaper($agreementTemplateData); ?>
        </section>
    </main>

    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
    <script>
    (function () {
      if (window.__agreementPreviewBound) return;
      window.__agreementPreviewBound = true;

      const bookingId = <?php echo intval($bookingId); ?>;
      const paper = document.getElementById('agreement-paper');
      let zoom = 1;

      console.log('agreement_preview preview refresh', { bookingId: bookingId, ts: Date.now() });

      document.querySelectorAll('[data-zoom]').forEach(function (button) {
        button.addEventListener('click', function () {
          zoom = Math.min(1.35, Math.max(.72, zoom + parseFloat(button.dataset.zoom || '0')));
          if (paper) paper.style.transform = 'scale(' + zoom + ')';
        });
      });

      document.querySelectorAll('[data-print]').forEach(function (button) {
        button.addEventListener('click', function () { window.print(); });
      });

      document.querySelectorAll('[data-download]').forEach(function (button) {
        button.addEventListener('click', function () {
          console.log('agreement_preview download generation', { bookingId: bookingId, ts: Date.now() });
          if (!paper || !window.html2pdf) {
            window.print();
            return;
          }

          const previousTransform = paper.style.transform;
          paper.style.transform = 'none';
          html2pdf().set({
            margin: 8,
            filename: 'agreement_' + bookingId + '.pdf',
            image: {type: 'jpeg', quality: .98},
            html2canvas: {scale: 2, useCORS: true},
            jsPDF: {unit: 'mm', format: 'a4', orientation: 'portrait'}
          }).from(paper).save().then(function () {
            paper.style.transform = previousTransform;
          });
        });
      });

    }());
    </script>
</body>
</html>
