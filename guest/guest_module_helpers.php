<?php

function guestColumnExists(mysqli $conn, string $table, string $column): bool
{
    $tableEscaped = $conn->real_escape_string($table);
    $columnEscaped = $conn->real_escape_string($column);
    $result = $conn->query("SHOW COLUMNS FROM `$tableEscaped` LIKE '$columnEscaped'");
    return $result instanceof mysqli_result && $result->num_rows > 0;
}

function guestTableExists(mysqli $conn, string $table): bool
{
    $tableEscaped = $conn->real_escape_string($table);
    $result = $conn->query("SHOW TABLES LIKE '$tableEscaped'");
    return $result instanceof mysqli_result && $result->num_rows > 0;
}

function guestIndexExists(mysqli $conn, string $table, string $index): bool
{
    $tableEscaped = $conn->real_escape_string($table);
    $indexEscaped = $conn->real_escape_string($index);
    $result = $conn->query("SHOW INDEX FROM `$tableEscaped` WHERE Key_name = '$indexEscaped'");
    return $result instanceof mysqli_result && $result->num_rows > 0;
}

function guestGetLoggedInGuest(mysqli $conn, string $email): ?array
{
    if (!guestTableExists($conn, 'guests')) {
        return null;
    }

    $stmt = $conn->prepare("SELECT * FROM guests WHERE email = ? LIMIT 1");
    if (!$stmt) {
        return null;
    }

    $stmt->bind_param("s", $email);
    $stmt->execute();
    $result = $stmt->get_result();
    return $result ? $result->fetch_assoc() : null;
}

function guestGetSessionUserName(): string
{
    return trim((string) ($_SESSION['user_name'] ?? ''));
}

function guestDropLegacyBookingTriggers(mysqli $conn): void
{
    $legacyTriggers = [
        'trg_booking_accept_decrease_beds',
        'trg_booking_cancel_increase_beds',
        'trg_booking_insert_accepted_decrease_beds'
    ];

    foreach ($legacyTriggers as $triggerName) {
        $conn->query("DROP TRIGGER IF EXISTS `$triggerName`");
    }
}

function guestCanonicalBookingStatus(?string $status): string
{
    $status = strtolower(trim((string) $status));

    if ($status === 'accepted') {
        return 'accepted';
    }
    if ($status === 'agreement_pending' || $status === 'approved') {
        return 'agreement_pending';
    }
    if ($status === 'agreement_submitted') {
        return 'agreement_submitted';
    }
    if ($status === 'verified' || $status === 'agreement_verified') {
        return 'verified';
    }
    if ($status === 'confirmed') {
        return 'confirmed';
    }
    if ($status === 'rejected') {
        return 'rejected';
    }
    if ($status === 'cancelled' || $status === 'canceled') {
        return 'cancelled';
    }

    return 'pending';
}

function guestBookingStatusLabel(?string $status): string
{
    $canonical = guestCanonicalBookingStatus($status);

    if ($canonical === 'confirmed') {
        return 'Confirmed';
    }
    if ($canonical === 'verified') {
        return 'Verified';
    }
    if ($canonical === 'agreement_submitted') {
        return 'Agreement Submitted';
    }
    if ($canonical === 'agreement_pending') {
        return 'Agreement Pending';
    }
    if ($canonical === 'accepted') {
        return 'Approved';
    }
    if ($canonical === 'rejected') {
        return 'Rejected';
    }
    if ($canonical === 'cancelled') {
        return 'Cancelled';
    }

    return 'Pending';
}

function guestEnsureBookingSchema(mysqli $conn): void
{
    guestDropLegacyBookingTriggers($conn);

    $conn->query("CREATE TABLE IF NOT EXISTS notifications (
        id INT AUTO_INCREMENT PRIMARY KEY,
        owner_id INT NOT NULL,
        message TEXT NOT NULL,
        booking_id INT NULL,
        is_read TINYINT NOT NULL DEFAULT 0,
        status ENUM('Unread','Read') NOT NULL DEFAULT 'Unread',
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_notifications_booking_id (booking_id),
        INDEX idx_notifications_owner_status (owner_id, status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    if (!guestIndexExists($conn, 'notifications', 'uq_notifications_booking_id')) {
        $conn->query("ALTER TABLE notifications ADD UNIQUE INDEX uq_notifications_booking_id (booking_id)");
    }

    if (!guestColumnExists($conn, 'rooms', 'total_beds')) {
        $conn->query("ALTER TABLE rooms ADD COLUMN total_beds INT NOT NULL DEFAULT 0 AFTER beds");
    }
    if (!guestColumnExists($conn, 'rooms', 'available_beds')) {
        $position = guestColumnExists($conn, 'rooms', 'total_beds') ? ' AFTER total_beds' : ' AFTER beds';
        $conn->query("ALTER TABLE rooms ADD COLUMN available_beds INT NOT NULL DEFAULT 0" . $position);
    }
    if (!guestColumnExists($conn, 'rooms', 'occupied_beds')) {
        $position = guestColumnExists($conn, 'rooms', 'total_beds') ? ' AFTER total_beds' : ' AFTER beds';
        $conn->query("ALTER TABLE rooms ADD COLUMN occupied_beds INT NOT NULL DEFAULT 0" . $position);
    }
    if (!guestColumnExists($conn, 'rooms', 'room_no')) {
        $position = guestColumnExists($conn, 'rooms', 'pg_id') ? ' AFTER pg_id' : '';
        $conn->query("ALTER TABLE rooms ADD COLUMN room_no VARCHAR(50) NULL" . $position);
    }
    if (!guestColumnExists($conn, 'rooms', 'room_name')) {
        $position = guestColumnExists($conn, 'rooms', 'room_no') ? ' AFTER room_no' : '';
        $conn->query("ALTER TABLE rooms ADD COLUMN room_name VARCHAR(100) NULL" . $position);
    }
    if (!guestColumnExists($conn, 'rooms', 'room_type')) {
        $position = guestColumnExists($conn, 'rooms', 'room_name') ? ' AFTER room_name' : '';
        $conn->query("ALTER TABLE rooms ADD COLUMN room_type VARCHAR(50) NOT NULL DEFAULT 'Sharing'" . $position);
    }
    if (!guestColumnExists($conn, 'rooms', 'type')) {
        $position = guestColumnExists($conn, 'rooms', 'room_type') ? ' AFTER room_type' : '';
        $conn->query("ALTER TABLE rooms ADD COLUMN type VARCHAR(50) NOT NULL DEFAULT 'Sharing'" . $position);
    }
    if (!guestColumnExists($conn, 'rooms', 'price_per_room')) {
        $position = guestColumnExists($conn, 'rooms', 'available_beds') ? ' AFTER available_beds' : '';
        $conn->query("ALTER TABLE rooms ADD COLUMN price_per_room DECIMAL(10,2) NOT NULL DEFAULT 0" . $position);
    }
    if (!guestColumnExists($conn, 'rooms', 'price_per_bed')) {
        $position = guestColumnExists($conn, 'rooms', 'price_per_room') ? ' AFTER price_per_room' : '';
        $conn->query("ALTER TABLE rooms ADD COLUMN price_per_bed DECIMAL(10,2) NOT NULL DEFAULT 0" . $position);
    }
    if (!guestColumnExists($conn, 'rooms', 'price')) {
        $position = guestColumnExists($conn, 'rooms', 'price_per_bed') ? ' AFTER price_per_bed' : '';
        $conn->query("ALTER TABLE rooms ADD COLUMN price DECIMAL(10,2) NOT NULL DEFAULT 0" . $position);
    }
    if (!guestColumnExists($conn, 'rooms', 'bathroom_type')) {
        $conn->query("ALTER TABLE rooms ADD COLUMN bathroom_type VARCHAR(20) NOT NULL DEFAULT 'Attached' AFTER status");
    }
    if (!guestColumnExists($conn, 'rooms', 'room_facilities')) {
        $position = guestColumnExists($conn, 'rooms', 'bathroom_type') ? ' AFTER bathroom_type' : '';
        $conn->query("ALTER TABLE rooms ADD COLUMN room_facilities TEXT NULL" . $position);
    }
    if (!guestColumnExists($conn, 'pg_listings', 'city')) {
        $conn->query("ALTER TABLE pg_listings ADD COLUMN city VARCHAR(100) NULL AFTER pg_name");
    }
    if (!guestColumnExists($conn, 'pg_listings', 'area')) {
        $conn->query("ALTER TABLE pg_listings ADD COLUMN area VARCHAR(120) NULL AFTER city");
    }
    if (!guestColumnExists($conn, 'pg_listings', 'area_name')) {
        $conn->query("ALTER TABLE pg_listings ADD COLUMN area_name VARCHAR(150) NULL AFTER area");
    }
    if (!guestColumnExists($conn, 'pg_listings', 'address')) {
        $position = guestColumnExists($conn, 'pg_listings', 'area_name') ? ' AFTER area_name' : '';
        $conn->query("ALTER TABLE pg_listings ADD COLUMN address VARCHAR(255) NULL" . $position);
    }
    if (!guestColumnExists($conn, 'pg_listings', 'deposit')) {
        $position = guestColumnExists($conn, 'pg_listings', 'address') ? ' AFTER address' : '';
        $conn->query("ALTER TABLE pg_listings ADD COLUMN deposit DECIMAL(10,2) NOT NULL DEFAULT 0" . $position);
    }
    if (!guestColumnExists($conn, 'pg_listings', 'owner_id')) {
        $position = guestColumnExists($conn, 'pg_listings', 'deposit') ? ' AFTER deposit' : '';
        $conn->query("ALTER TABLE pg_listings ADD COLUMN owner_id INT NULL" . $position);
    }
    if (!guestColumnExists($conn, 'pg_listings', 'contact_number')) {
        $position = guestColumnExists($conn, 'pg_listings', 'pg_name') ? ' AFTER pg_name' : '';
        $conn->query("ALTER TABLE pg_listings ADD COLUMN contact_number VARCHAR(20) NULL" . $position);
    }
    if (!guestColumnExists($conn, 'pg_listings', 'map_location')) {
        $conn->query("ALTER TABLE pg_listings ADD COLUMN map_location VARCHAR(255) NULL AFTER area_name");
    }
    if (!guestColumnExists($conn, 'pg_listings', 'latitude')) {
        $conn->query("ALTER TABLE pg_listings ADD COLUMN latitude DECIMAL(10,8) NULL AFTER map_location");
    }
    if (!guestColumnExists($conn, 'pg_listings', 'longitude')) {
        $conn->query("ALTER TABLE pg_listings ADD COLUMN longitude DECIMAL(11,8) NULL AFTER latitude");
    }
    if (!guestColumnExists($conn, 'pg_listings', 'formatted_address')) {
        $conn->query("ALTER TABLE pg_listings ADD COLUMN formatted_address TEXT NULL AFTER longitude");
    }
    if (!guestColumnExists($conn, 'pg_listings', 'price')) {
        $conn->query("ALTER TABLE pg_listings ADD COLUMN price DECIMAL(10,2) NOT NULL DEFAULT 0 AFTER deposit");
    }
    if (!guestColumnExists($conn, 'pg_listings', 'pg_type')) {
        $conn->query("ALTER TABLE pg_listings ADD COLUMN pg_type VARCHAR(20) NOT NULL DEFAULT 'Both' AFTER price");
    }
    if (!guestColumnExists($conn, 'pg_listings', 'agreement_rules')) {
        $conn->query("ALTER TABLE pg_listings ADD COLUMN agreement_rules TEXT NULL AFTER pg_type");
    }
    if (!guestColumnExists($conn, 'pg_listings', 'agreement_payment_terms')) {
        $conn->query("ALTER TABLE pg_listings ADD COLUMN agreement_payment_terms TEXT NULL AFTER agreement_rules");
    }
    if (!guestColumnExists($conn, 'pg_listings', 'agreement_stay_conditions')) {
        $conn->query("ALTER TABLE pg_listings ADD COLUMN agreement_stay_conditions TEXT NULL AFTER agreement_payment_terms");
    }
    if (!guestColumnExists($conn, 'pg_listings', 'agreement_custom_clauses')) {
        $conn->query("ALTER TABLE pg_listings ADD COLUMN agreement_custom_clauses TEXT NULL AFTER agreement_stay_conditions");
    }

    if (!guestColumnExists($conn, 'bookings', 'status')) {
        $conn->query("ALTER TABLE bookings ADD COLUMN status ENUM('Pending','Accepted','Agreement_Pending','Agreement_Submitted','Verified','Confirmed','Rejected','Cancelled') NOT NULL DEFAULT 'Pending' AFTER phone");
    } else {
        $conn->query("UPDATE bookings SET status = CASE
            WHEN LOWER(COALESCE(status, '')) = 'confirmed' THEN 'Confirmed'
            WHEN LOWER(COALESCE(status, '')) = 'verified' THEN 'Verified'
            WHEN LOWER(COALESCE(status, '')) = 'agreement_submitted' THEN 'Agreement_Submitted'
            WHEN LOWER(COALESCE(status, '')) IN ('agreement_pending', 'approved') THEN 'Agreement_Pending'
            WHEN LOWER(COALESCE(status, '')) = 'accepted' THEN 'Accepted'
            WHEN LOWER(COALESCE(status, '')) = 'rejected' THEN 'Rejected'
            WHEN LOWER(COALESCE(status, '')) IN ('cancelled', 'canceled') THEN 'Cancelled'
            ELSE 'Pending'
        END");
        $conn->query("ALTER TABLE bookings MODIFY status ENUM('Pending','Accepted','Agreement_Pending','Agreement_Submitted','Verified','Confirmed','Rejected','Cancelled') NOT NULL DEFAULT 'Pending'");
    }
    if (!guestColumnExists($conn, 'bookings', 'owner_status')) {
        $conn->query("ALTER TABLE bookings ADD COLUMN owner_status ENUM('new','seen') NOT NULL DEFAULT 'new' AFTER status");
    } else {
        $conn->query("ALTER TABLE bookings MODIFY owner_status ENUM('new','seen') NOT NULL DEFAULT 'new'");
    }
    if (!guestColumnExists($conn, 'bookings', 'created_at')) {
        if (!guestColumnExists($conn, 'bookings', 'date')) {
            $conn->query("ALTER TABLE bookings ADD COLUMN `date` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP AFTER status");
        }
        $conn->query("ALTER TABLE bookings ADD COLUMN created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP AFTER `date`");
    }
    if (!guestColumnExists($conn, 'bookings', 'check_in')) {
        $conn->query("ALTER TABLE bookings ADD COLUMN check_in DATE NULL AFTER `date`");
    }
    if (!guestColumnExists($conn, 'bookings', 'check_out')) {
        $conn->query("ALTER TABLE bookings ADD COLUMN check_out DATE NULL AFTER check_in");
    }
    if (!guestColumnExists($conn, 'bookings', 'beds_booked')) {
        $conn->query("ALTER TABLE bookings ADD COLUMN beds_booked INT NOT NULL DEFAULT 1 AFTER check_out");
    }
    if (!guestColumnExists($conn, 'bookings', 'guests')) {
        $conn->query("ALTER TABLE bookings ADD COLUMN guests INT NOT NULL DEFAULT 1 AFTER beds_booked");
    }
    if (!guestColumnExists($conn, 'bookings', 'user_id')) {
        $position = guestColumnExists($conn, 'bookings', 'room_id') ? ' AFTER room_id' : '';
        $conn->query("ALTER TABLE bookings ADD COLUMN user_id INT NULL" . $position);
    }
    if (!guestColumnExists($conn, 'bookings', 'guest_id')) {
        $position = guestColumnExists($conn, 'bookings', 'user_id') ? ' AFTER user_id' : '';
        $conn->query("ALTER TABLE bookings ADD COLUMN guest_id INT NULL" . $position);
    }
    if (!guestColumnExists($conn, 'bookings', 'user_name')) {
        $position = guestColumnExists($conn, 'bookings', 'guest_id')
            ? ' AFTER guest_id'
            : (guestColumnExists($conn, 'bookings', 'user_id') ? ' AFTER user_id' : '');
        $conn->query("ALTER TABLE bookings ADD COLUMN user_name VARCHAR(255) NULL" . $position);
    }
    if (!guestColumnExists($conn, 'bookings', 'gender')) {
        $conn->query("ALTER TABLE bookings ADD COLUMN gender VARCHAR(30) NULL AFTER guests");
    }
    if (!guestColumnExists($conn, 'bookings', 'notes')) {
        $conn->query("ALTER TABLE bookings ADD COLUMN notes TEXT NULL AFTER gender");
    }
    if (!guestColumnExists($conn, 'bookings', 'agreement_status')) {
        $conn->query("ALTER TABLE bookings ADD COLUMN agreement_status ENUM('None','Generated','Submitted','Approved') NOT NULL DEFAULT 'None' AFTER notes");
    } else {
        $conn->query("UPDATE bookings SET agreement_status = CASE
            WHEN LOWER(COALESCE(agreement_status, '')) = 'approved' THEN 'Approved'
            WHEN LOWER(COALESCE(agreement_status, '')) IN ('submitted', 'accepted') THEN 'Submitted'
            WHEN LOWER(COALESCE(agreement_status, '')) IN ('generated', 'uploaded') THEN 'Generated'
            ELSE 'None'
        END");
        $conn->query("ALTER TABLE bookings MODIFY agreement_status ENUM('None','Generated','Submitted','Approved') NOT NULL DEFAULT 'None'");
    }
    if (!guestColumnExists($conn, 'bookings', 'payment_status')) {
        $conn->query("ALTER TABLE bookings ADD COLUMN payment_status ENUM('Pending','Paid') NOT NULL DEFAULT 'Pending' AFTER agreement_status");
    } else {
        $conn->query("ALTER TABLE bookings MODIFY payment_status ENUM('Pending','Paid') NOT NULL DEFAULT 'Pending'");
    }
    if (!guestColumnExists($conn, 'bookings', 'agreement')) {
        $conn->query("ALTER TABLE bookings ADD COLUMN agreement VARCHAR(255) NULL AFTER payment_status");
    }
    if (!guestColumnExists($conn, 'bookings', 'agreement_file')) {
        $conn->query("ALTER TABLE bookings ADD COLUMN agreement_file VARCHAR(255) NULL AFTER agreement");
    }
    if (!guestColumnExists($conn, 'bookings', 'guest_photo')) {
        $position = guestColumnExists($conn, 'bookings', 'agreement_file') ? ' AFTER agreement_file' : '';
        $conn->query("ALTER TABLE bookings ADD COLUMN guest_photo VARCHAR(255) NULL" . $position);
    }
    if (!guestColumnExists($conn, 'bookings', 'agreement_generated_at')) {
        $position = guestColumnExists($conn, 'bookings', 'guest_photo') ? ' AFTER guest_photo' : '';
        $conn->query("ALTER TABLE bookings ADD COLUMN agreement_generated_at DATETIME NULL" . $position);
    }
    if (!guestColumnExists($conn, 'bookings', 'agreement_uploaded_at')) {
        $position = guestColumnExists($conn, 'bookings', 'agreement_generated_at') ? ' AFTER agreement_generated_at' : '';
        $conn->query("ALTER TABLE bookings ADD COLUMN agreement_uploaded_at DATETIME NULL" . $position);
    }
    if (!guestColumnExists($conn, 'bookings', 'agreement_verified_at')) {
        $position = guestColumnExists($conn, 'bookings', 'agreement_uploaded_at') ? ' AFTER agreement_uploaded_at' : '';
        $conn->query("ALTER TABLE bookings ADD COLUMN agreement_verified_at DATETIME NULL" . $position);
    }
    if (!guestColumnExists($conn, 'bookings', 'owner_message')) {
        $conn->query("ALTER TABLE bookings ADD COLUMN owner_message TEXT NULL AFTER agreement_file");
    }
    if (!guestColumnExists($conn, 'bookings', 'guest_message')) {
        $conn->query("ALTER TABLE bookings ADD COLUMN guest_message TEXT NULL AFTER owner_message");
    }
    if (!guestColumnExists($conn, 'bookings', 'agreement_rejection_reason')) {
        $conn->query("ALTER TABLE bookings ADD COLUMN agreement_rejection_reason TEXT NULL AFTER guest_message");
    }
    if (!guestColumnExists($conn, 'bookings', 'tenant_photo')) {
        $conn->query("ALTER TABLE bookings ADD COLUMN tenant_photo VARCHAR(255) NULL AFTER agreement_file");
    }
    if (!guestColumnExists($conn, 'bookings', 'guest_signature')) {
        $position = guestColumnExists($conn, 'bookings', 'guest_photo') ? ' AFTER guest_photo' : '';
        $conn->query("ALTER TABLE bookings ADD COLUMN guest_signature VARCHAR(255) NULL" . $position);
    }
    if (!guestColumnExists($conn, 'bookings', 'owner_photo')) {
        $conn->query("ALTER TABLE bookings ADD COLUMN owner_photo VARCHAR(255) NULL AFTER tenant_photo");
    }
    if (!guestColumnExists($conn, 'bookings', 'id_proof')) {
        $conn->query("ALTER TABLE bookings ADD COLUMN id_proof VARCHAR(255) NULL AFTER owner_photo");
    }

    if (guestColumnExists($conn, 'bookings', 'user_id') && !guestIndexExists($conn, 'bookings', 'idx_bookings_user_room_status')) {
        $conn->query("ALTER TABLE bookings ADD INDEX idx_bookings_user_room_status (user_id, room_id, status)");
    }
    if (guestColumnExists($conn, 'bookings', 'guest_id') && !guestIndexExists($conn, 'bookings', 'idx_bookings_guest_room_status')) {
        $conn->query("ALTER TABLE bookings ADD INDEX idx_bookings_guest_room_status (guest_id, room_id, status)");
    }

    if (guestColumnExists($conn, 'rooms', 'total_beds')) {
        $conn->query("UPDATE rooms SET total_beds = CASE WHEN total_beds > 0 THEN total_beds WHEN beds > 0 THEN beds ELSE 1 END");
    }
    if (guestColumnExists($conn, 'rooms', 'available_beds')) {
        $totalBedsExpr = guestColumnExists($conn, 'rooms', 'total_beds') ? 'COALESCE(total_beds, beds)' : 'beds';
        $conn->query("UPDATE rooms SET available_beds = CASE WHEN available_beds >= 0 THEN LEAST(available_beds, $totalBedsExpr) ELSE 0 END");
    }
    if (guestColumnExists($conn, 'rooms', 'bathroom_type')) {
        $conn->query("UPDATE rooms SET bathroom_type = CASE WHEN LOWER(COALESCE(bathroom_type, '')) = 'common' THEN 'Common' ELSE 'Attached' END");
    }
    if (guestColumnExists($conn, 'pg_listings', 'city')) {
        $conn->query("UPDATE pg_listings SET city = COALESCE(NULLIF(city, ''), NULLIF(location, ''), city)");
    }
    if (guestColumnExists($conn, 'pg_listings', 'area_name')) {
        $conn->query("UPDATE pg_listings SET area_name = COALESCE(NULLIF(area_name, ''), NULLIF(area, ''), NULLIF(location, ''), area_name)");
    }
    if (guestColumnExists($conn, 'pg_listings', 'map_location')) {
        $mapFallback = guestColumnExists($conn, 'pg_listings', 'landmark')
            ? "COALESCE(NULLIF(landmark, ''), NULLIF(address, ''), map_location)"
            : "COALESCE(NULLIF(address, ''), map_location)";
        $conn->query("UPDATE pg_listings SET map_location = COALESCE(NULLIF(map_location, ''), $mapFallback)");
    }
    if (guestColumnExists($conn, 'pg_listings', 'formatted_address')) {
        $conn->query("UPDATE pg_listings SET formatted_address = COALESCE(NULLIF(formatted_address, ''), NULLIF(map_location, ''), NULLIF(address, ''), formatted_address)");
    }
    if (guestColumnExists($conn, 'pg_listings', 'price')) {
        $conn->query("UPDATE pg_listings SET price = COALESCE(NULLIF(price, 0), NULLIF(price_per_bed, 0), rent, 0)");
    }
    if (guestColumnExists($conn, 'pg_listings', 'pg_type')) {
        $conn->query("UPDATE pg_listings SET pg_type = CASE
            WHEN LOWER(COALESCE(pg_type, '')) IN ('boys','male') THEN 'Boys'
            WHEN LOWER(COALESCE(pg_type, '')) IN ('girls','female') THEN 'Girls'
            WHEN LOWER(COALESCE(pg_type, '')) = 'both' THEN 'Both'
            WHEN LOWER(COALESCE(gender_allowed, '')) = 'male' THEN 'Boys'
            WHEN LOWER(COALESCE(gender_allowed, '')) = 'female' THEN 'Girls'
            ELSE 'Both'
        END");
    }
    if (guestColumnExists($conn, 'bookings', 'agreement_status')) {
        $conn->query("UPDATE bookings
            SET status = CASE
                WHEN LOWER(COALESCE(status, '')) = 'confirmed' THEN 'Confirmed'
                WHEN LOWER(COALESCE(status, '')) = 'verified' THEN 'Verified'
                WHEN LOWER(COALESCE(status, '')) = 'agreement_submitted' THEN 'Agreement_Submitted'
                WHEN LOWER(COALESCE(status, '')) IN ('agreement_pending', 'approved') THEN 'Agreement_Pending'
                WHEN LOWER(COALESCE(status, '')) = 'accepted' THEN 'Accepted'
                WHEN LOWER(COALESCE(status, '')) = 'rejected' THEN 'Rejected'
                WHEN LOWER(COALESCE(status, '')) IN ('cancelled', 'canceled') THEN 'Cancelled'
                ELSE 'Pending'
            END");
        $conn->query("UPDATE bookings SET owner_status = CASE WHEN LOWER(COALESCE(owner_status, '')) = 'seen' THEN 'seen' ELSE 'new' END");
        $conn->query("UPDATE bookings SET created_at = COALESCE(created_at, `date`, CURRENT_TIMESTAMP)");
        $conn->query("UPDATE bookings SET agreement_status = CASE
            WHEN LOWER(COALESCE(agreement_status, '')) = 'approved' THEN 'Approved'
            WHEN LOWER(COALESCE(agreement_status, '')) IN ('submitted', 'accepted') THEN 'Submitted'
            WHEN LOWER(COALESCE(agreement_status, '')) IN ('generated', 'uploaded') THEN 'Generated'
            ELSE 'None'
        END");
    }
    if (guestColumnExists($conn, 'bookings', 'user_name')) {
        $conn->query("UPDATE bookings SET user_name = COALESCE(NULLIF(user_name, ''), NULLIF(guest_name, ''), user_name)");
    }
    if (guestColumnExists($conn, 'bookings', 'payment_status')) {
        $conn->query("UPDATE bookings SET payment_status = CASE
            WHEN LOWER(COALESCE(payment_status, '')) = 'paid' THEN 'Paid'
            ELSE 'Pending'
        END");
    }
    $conn->query("UPDATE bookings
        SET agreement_status = CASE
            WHEN LOWER(COALESCE(status, '')) = 'confirmed' THEN 'Approved'
            WHEN LOWER(COALESCE(status, '')) = 'agreement_submitted' THEN 'Submitted'
            WHEN LOWER(COALESCE(status, '')) IN ('accepted', 'agreement_pending') THEN 'Generated'
            WHEN COALESCE(NULLIF(agreement_file, ''), NULLIF(agreement, ''), '') <> '' AND agreement_status = 'None' THEN 'Submitted'
            ELSE agreement_status
        END");
    $conn->query("ALTER TABLE bookings MODIFY status ENUM('Pending','Accepted','Agreement_Pending','Agreement_Submitted','Verified','Confirmed','Rejected','Cancelled') NOT NULL DEFAULT 'Pending'");
    if (guestColumnExists($conn, 'bookings', 'agreement_file') && guestColumnExists($conn, 'bookings', 'agreement')) {
        $conn->query("UPDATE bookings SET agreement_file = COALESCE(NULLIF(agreement_file, ''), agreement) WHERE agreement IS NOT NULL");
        $conn->query("UPDATE bookings SET agreement = COALESCE(NULLIF(agreement, ''), agreement_file) WHERE agreement_file IS NOT NULL");
    }
}

function guestSyncInventory(mysqli $conn): void
{
    $hasCheckOut = guestColumnExists($conn, 'bookings', 'check_out');
    $acceptedCondition = "LOWER(COALESCE(status, '')) IN ('confirmed')";
    if ($hasCheckOut) {
        $acceptedCondition .= " AND (check_out IS NULL OR check_out >= CURDATE())";
    }

    $totalBedsExpr = guestColumnExists($conn, 'rooms', 'total_beds') ? 'COALESCE(total_beds, beds)' : 'beds';
    $bedsBookedExpr = guestBookingBedsExpr($conn);

    $conn->query("
        UPDATE rooms r
        LEFT JOIN (
            SELECT room_id, COALESCE(SUM($bedsBookedExpr), 0) AS accepted_count
            FROM bookings
            WHERE $acceptedCondition
            GROUP BY room_id
        ) b ON b.room_id = r.id
        SET r.available_beds = GREATEST($totalBedsExpr - COALESCE(b.accepted_count, 0), 0),
            r.occupied_beds = LEAST(COALESCE(b.accepted_count, 0), $totalBedsExpr),
            r.status = CASE
                WHEN GREATEST($totalBedsExpr - COALESCE(b.accepted_count, 0), 0) > 0 THEN 'Available'
                ELSE 'Full'
            END
    ");

    $conn->query("
        UPDATE pg_listings p
        LEFT JOIN (
            SELECT pg_id,
                   COUNT(*) AS total_rooms,
                   COALESCE(SUM(" . ($totalBedsExpr) . "), 0) AS total_beds,
                   COALESCE(SUM(available_beds), 0) AS available_beds
            FROM rooms
            GROUP BY pg_id
        ) r ON r.pg_id = p.id
        SET p.total_rooms = COALESCE(r.total_rooms, 0),
            p.total_beds = COALESCE(r.total_beds, 0),
            p.available_beds = COALESCE(r.available_beds, 0)
    ");
}

function guestRoomNoExpr(string $alias = 'r'): string
{
    return "COALESCE(NULLIF($alias.room_no, ''), NULLIF($alias.room_name, ''), CONCAT('Room ', $alias.id))";
}

function guestRoomTypeExpr(mysqli $conn, string $alias = 'r'): string
{
    if (guestColumnExists($conn, 'rooms', 'type')) {
        return "COALESCE(NULLIF($alias.type, ''), CASE
            WHEN COALESCE($alias.total_beds, $alias.beds, 0) <= 1 THEN 'Single'
            WHEN COALESCE($alias.total_beds, $alias.beds, 0) = 2 THEN 'Double'
            WHEN COALESCE($alias.total_beds, $alias.beds, 0) = 3 THEN 'Triple'
            WHEN COALESCE($alias.total_beds, $alias.beds, 0) = 4 THEN 'Quad'
            ELSE 'Sharing'
        END)";
    }

    return "CASE
        WHEN COALESCE($alias.total_beds, $alias.beds, 0) <= 1 THEN 'Single'
        WHEN COALESCE($alias.total_beds, $alias.beds, 0) = 2 THEN 'Double'
        WHEN COALESCE($alias.total_beds, $alias.beds, 0) = 3 THEN 'Triple'
        WHEN COALESCE($alias.total_beds, $alias.beds, 0) = 4 THEN 'Quad'
        ELSE 'Sharing'
    END";
}

function guestRoomTotalBedsExpr(mysqli $conn, string $alias = 'r'): string
{
    if (guestColumnExists($conn, 'rooms', 'total_beds')) {
        return "COALESCE($alias.total_beds, $alias.beds)";
    }

    return "$alias.beds";
}

function guestSyncBookingWorkflowState(mysqli $conn, int $bookingId): void
{
    $stmt = $conn->prepare("
        SELECT id, status, agreement_status, payment_status
        FROM bookings
        WHERE id = ?
        LIMIT 1
    ");
    if (!$stmt) {
        return;
    }

    $stmt->bind_param("i", $bookingId);
    $stmt->execute();
    $booking = $stmt->get_result()->fetch_assoc();
    if (!$booking) {
        return;
    }

    $canonicalStatus = guestCanonicalBookingStatus((string) ($booking['status'] ?? 'Pending'));
    $agreementStatus = trim((string) ($booking['agreement_status'] ?? 'None'));
    $nextStatus = null;
    $nextAgreementStatus = null;

    if ($canonicalStatus === 'confirmed' && $agreementStatus !== 'Approved') {
        $nextAgreementStatus = 'Approved';
    } elseif ($agreementStatus === 'Submitted' && $canonicalStatus !== 'confirmed') {
        $nextStatus = 'Agreement_Submitted';
    } elseif ($agreementStatus === 'Generated' && in_array($canonicalStatus, ['accepted', 'agreement_pending'], true)) {
        $nextStatus = 'Agreement_Pending';
    }

    if ($nextStatus === null && $nextAgreementStatus === null) {
        return;
    }

    $sql = "UPDATE bookings SET ";
    $params = [];
    $types = '';

    if ($nextStatus !== null) {
        $sql .= "status = ?";
        $params[] = $nextStatus;
        $types .= 's';
    }

    if ($nextAgreementStatus !== null) {
        $sql .= ($nextStatus !== null ? ", " : "") . "agreement_status = ?";
        $params[] = $nextAgreementStatus;
        $types .= 's';
    }

    $sql .= " WHERE id = ?";
    $params[] = $bookingId;
    $types .= 'i';

    $updateStmt = $conn->prepare($sql);
    if (!$updateStmt) {
        return;
    }
    $updateStmt->bind_param($types, ...$params);
    $updateStmt->execute();
}

function guestBookingGuestField(mysqli $conn): ?string
{
    if (guestColumnExists($conn, 'bookings', 'guest_id')) {
        return 'guest_id';
    }
    if (guestColumnExists($conn, 'bookings', 'user_id')) {
        return 'user_id';
    }
    if (guestColumnExists($conn, 'bookings', 'user_name')) {
        return 'user_name';
    }
    return null;
}

function guestBuildBookingOwnershipFilter(mysqli $conn, array $guest, string $alias = 'b'): array
{
    $guestField = guestBookingGuestField($conn);
    $hasGuestName = guestColumnExists($conn, 'bookings', 'guest_name');
    $conditions = [];
    $params = [];
    $types = '';
    $sessionUserName = guestGetSessionUserName();

    if ($guestField === 'guest_id' || $guestField === 'user_id') {
        $conditions[] = "$alias.$guestField = ?";
        $params[] = intval($guest['id'] ?? 0);
        $types .= 'i';
    } elseif ($guestField === 'user_name') {
        $lookupName = $sessionUserName !== '' ? $sessionUserName : trim((string) ($guest['name'] ?? ''));
        if ($lookupName !== '') {
            $conditions[] = "$alias.user_name = ?";
            $params[] = $lookupName;
            $types .= 's';
        }
    }

    if ($hasGuestName) {
        $guestName = trim((string) ($guest['name'] ?? ''));
        if ($guestName !== '') {
            $conditions[] = "$alias.guest_name = ?";
            $params[] = $guestName;
            $types .= 's';
        }
    }

    return [
        'conditions' => $conditions,
        'params' => $params,
        'types' => $types,
    ];
}

function guestBookingGuestRefExpr(mysqli $conn, string $alias = 'b'): string
{
    $refs = [];
    if (guestColumnExists($conn, 'bookings', 'guest_id')) {
        $refs[] = $alias . '.guest_id';
    }
    if (guestColumnExists($conn, 'bookings', 'user_id')) {
        $refs[] = $alias . '.user_id';
    }

    if (count($refs) === 0) {
        return 'NULL';
    }
    if (count($refs) === 1) {
        return $refs[0];
    }

    return 'COALESCE(' . implode(', ', $refs) . ')';
}

function guestBookingBedsExpr(mysqli $conn, string $alias = 'bookings'): string
{
    if (guestColumnExists($conn, 'bookings', 'beds_booked')) {
        return "GREATEST(COALESCE($alias.beds_booked, 1), 1)";
    }

    return '1';
}

function guestNormalizeGender(?string $gender): string
{
    $gender = strtolower(trim((string) $gender));
    if ($gender === 'male' || $gender === 'boys') {
        return 'male';
    }
    if ($gender === 'female' || $gender === 'girls') {
        return 'female';
    }
    return $gender;
}

function guestGenderMatchesSql(string $valueColumn, string $gender): string
{
    $gender = guestNormalizeGender($gender);
    if ($gender === 'male') {
        return "(LOWER($valueColumn) IN ('male','boys','both'))";
    }
    if ($gender === 'female') {
        return "(LOWER($valueColumn) IN ('female','girls','both'))";
    }
    return "1=1";
}

function guestExplodeTags(?string $value): array
{
    if (!$value) {
        return [];
    }

    // support comma , and pipe | separators
    $value = str_replace('|', ',', $value);

    return array_values(
        array_filter(
            array_map('trim', explode(',', $value))
        )
    );
}

function guestBuildUploadUrl(string $storedPath, string $appBase = ''): string
{
    $storedPath = trim(str_replace('\\', '/', $storedPath), '/');
    if ($storedPath === '') {
        return '';
    }

    $storedPath = preg_replace('#^uploads/#', '', $storedPath);

    $parts = array_map('rawurlencode', array_filter(explode('/', $storedPath), static function ($part) {
        return $part !== '';
    }));

    $uploadPath = '/pg_system/uploads/' . implode('/', $parts);
    if (trim($appBase) === '') {
        return $uploadPath;
    }

    return rtrim($appBase, '/') . '/' . $uploadPath;
}
