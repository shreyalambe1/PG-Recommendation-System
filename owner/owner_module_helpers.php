<?php

function ownerColumnExists(mysqli $conn, string $table, string $column): bool
{
    $tableEscaped = $conn->real_escape_string($table);
    $columnEscaped = $conn->real_escape_string($column);
    $result = $conn->query("SHOW COLUMNS FROM `$tableEscaped` LIKE '$columnEscaped'");
    return $result instanceof mysqli_result && $result->num_rows > 0;
}

function ownerIndexExists(mysqli $conn, string $table, string $index): bool
{
    $tableEscaped = $conn->real_escape_string($table);
    $indexEscaped = $conn->real_escape_string($index);
    $result = $conn->query("SHOW INDEX FROM `$tableEscaped` WHERE Key_name = '$indexEscaped'");
    return $result instanceof mysqli_result && $result->num_rows > 0;
}

function ownerTableExists(mysqli $conn, string $table): bool
{
    $tableEscaped = $conn->real_escape_string($table);
    $result = $conn->query("SHOW TABLES LIKE '$tableEscaped'");
    return $result instanceof mysqli_result && $result->num_rows > 0;
}

function ownerDropLegacyBookingTriggers(mysqli $conn): void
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

function ownerCanonicalBookingStatus(?string $status): string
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

function ownerBookingStatusLabel(?string $status, bool $guestFacing = false): string
{
    $canonical = ownerCanonicalBookingStatus($status);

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
        return 'Accepted';
    }
    if ($canonical === 'rejected') {
        return 'Rejected';
    }
    if ($canonical === 'cancelled') {
        return 'Cancelled';
    }

    return $guestFacing ? 'Waiting for approval' : 'Pending';
}

function ownerCreateNotification(mysqli $conn, int $ownerId, int $bookingId, string $message): void
{
    if ($ownerId <= 0 || $bookingId <= 0 || trim($message) === '') {
        return;
    }

    $checkStmt = $conn->prepare("SELECT id FROM notifications WHERE booking_id = ? LIMIT 1");
    if ($checkStmt) {
        $checkStmt->bind_param("i", $bookingId);
        $checkStmt->execute();
        if ($checkStmt->get_result()->fetch_assoc()) {
            return;
        }
    }

    $stmt = $conn->prepare("
        INSERT INTO notifications (owner_id, booking_id, message, is_read, status)
        VALUES (?, ?, ?, 0, 'Unread')
    ");
    if (!$stmt) {
        return;
    }

    $stmt->bind_param("iis", $ownerId, $bookingId, $message);
    $stmt->execute();
}

function ownerBookingGuestReferenceExpression(mysqli $conn, string $alias = 'b'): string
{
    $candidates = [];

    if (ownerColumnExists($conn, 'bookings', 'guest_id')) {
        $candidates[] = $alias . '.guest_id';
    }
    if (ownerColumnExists($conn, 'bookings', 'user_id')) {
        $candidates[] = $alias . '.user_id';
    }

    if (count($candidates) === 0) {
        return 'NULL';
    }

    if (count($candidates) === 1) {
        return $candidates[0];
    }

    return 'COALESCE(' . implode(', ', $candidates) . ')';
}

function ownerEnsureOwnerModuleSchema(mysqli $conn): void
{
    ownerDropLegacyBookingTriggers($conn);

    $conn->query("CREATE TABLE IF NOT EXISTS notifications (
        id INT AUTO_INCREMENT PRIMARY KEY,
        owner_id INT NOT NULL,
        message TEXT NOT NULL,
        booking_id INT NULL,
        is_read TINYINT NOT NULL DEFAULT 0,
        status ENUM('Unread','Read') NOT NULL DEFAULT 'Unread',
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_notifications_booking_id (booking_id),
        INDEX idx_notifications_owner_status (owner_id, status),
        CONSTRAINT fk_notifications_owner
            FOREIGN KEY (owner_id) REFERENCES owners(id)
            ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    ownerBackfillTenantsFromConfirmedBookings($conn);

    if (!ownerColumnExists($conn, 'notifications', 'booking_id')) {
        $conn->query("ALTER TABLE notifications ADD COLUMN booking_id INT NULL AFTER message");
    }

    if (!ownerIndexExists($conn, 'notifications', 'idx_notifications_booking_id')) {
        $conn->query("ALTER TABLE notifications ADD INDEX idx_notifications_booking_id (booking_id)");
    }

    $conn->query("
        DELETE n1 FROM notifications n1
        INNER JOIN notifications n2
            ON n1.booking_id = n2.booking_id
           AND n1.booking_id IS NOT NULL
           AND n1.id > n2.id
    ");

    if (!ownerIndexExists($conn, 'notifications', 'uq_notifications_booking_id')) {
        $conn->query("ALTER TABLE notifications ADD UNIQUE INDEX uq_notifications_booking_id (booking_id)");
    }

    if (!ownerColumnExists($conn, 'notifications', 'is_read')) {
        $conn->query("ALTER TABLE notifications ADD COLUMN is_read TINYINT NOT NULL DEFAULT 0 AFTER booking_id");
    }

    if (!ownerColumnExists($conn, 'notifications', 'status')) {
        $conn->query("ALTER TABLE notifications ADD COLUMN status ENUM('Unread','Read') NOT NULL DEFAULT 'Unread' AFTER is_read");
    }

    $conn->query("UPDATE notifications SET is_read = CASE WHEN status = 'Read' THEN 1 ELSE 0 END");

    $roomAlterMap = [
        "room_number VARCHAR(50) NULL AFTER pg_id",
        "room_no VARCHAR(50) NULL AFTER pg_id",
        "room_type VARCHAR(50) NOT NULL DEFAULT 'Sharing' AFTER room_no",
        "type VARCHAR(50) NOT NULL DEFAULT 'Single' AFTER room_no",
        "total_beds INT NOT NULL DEFAULT 0 AFTER beds",
        "occupied_beds INT NOT NULL DEFAULT 0 AFTER total_beds",
        "available_beds INT NOT NULL DEFAULT 0 AFTER total_beds",
        "price_per_room DECIMAL(10,2) NOT NULL DEFAULT 0 AFTER available_beds",
        "price_per_bed DECIMAL(10,2) NOT NULL DEFAULT 0 AFTER price_per_room",
        "price DECIMAL(10,2) NOT NULL DEFAULT 0 AFTER available_beds",
        "gender VARCHAR(30) NULL AFTER price",
        "status VARCHAR(30) NOT NULL DEFAULT 'Available' AFTER image",
        "facilities TEXT NULL AFTER status",
        "room_images TEXT NULL AFTER image",
        "bathroom_type VARCHAR(20) NOT NULL DEFAULT 'Attached' AFTER status",
        "room_facilities TEXT NULL AFTER bathroom_type"
    ];

    foreach ($roomAlterMap as $definition) {
        [$columnName] = explode(' ', trim($definition), 2);
        if (!ownerColumnExists($conn, 'rooms', $columnName)) {
            $conn->query("ALTER TABLE rooms ADD COLUMN $definition");
        }
    }

    $pgAlterMap = [
        "contact_number VARCHAR(20) NULL AFTER pg_name",
        "city VARCHAR(100) NULL AFTER contact_number",
        "area VARCHAR(120) NULL AFTER city",
        "area_name VARCHAR(150) NULL AFTER area",
        "map_location VARCHAR(255) NULL AFTER area_name",
        "latitude DECIMAL(10,8) NULL AFTER map_location",
        "longitude DECIMAL(11,8) NULL AFTER latitude",
        "formatted_address TEXT NULL AFTER longitude",
        "landmark VARCHAR(255) NULL AFTER address",
        "price DECIMAL(10,2) NOT NULL DEFAULT 0 AFTER deposit",
        "gender VARCHAR(30) NULL AFTER price",
        "pg_type VARCHAR(20) NOT NULL DEFAULT 'Both' AFTER price",
        "image VARCHAR(255) NULL AFTER facilities",
        "pg_image VARCHAR(255) NULL AFTER image",
        "pg_images TEXT NULL AFTER pg_image",
        "food_available VARCHAR(10) NOT NULL DEFAULT 'No' AFTER facilities",
        "meal_type VARCHAR(20) NULL AFTER food_available",
        "gate_time VARCHAR(30) NULL AFTER meal_type",
        "visitors_allowed VARCHAR(10) NOT NULL DEFAULT 'No' AFTER gate_time",
        "agreement_rules TEXT NULL AFTER visitors_allowed",
        "agreement_payment_terms TEXT NULL AFTER agreement_rules",
        "agreement_stay_conditions TEXT NULL AFTER agreement_payment_terms",
        "agreement_custom_clauses TEXT NULL AFTER agreement_stay_conditions"
    ];

    foreach ($pgAlterMap as $definition) {
        [$columnName] = explode(' ', trim($definition), 2);
        if (!ownerColumnExists($conn, 'pg_listings', $columnName)) {
            $conn->query("ALTER TABLE pg_listings ADD COLUMN $definition");
        }
    }

    if (!ownerColumnExists($conn, 'bookings', 'user_id')) {
        $position = ownerColumnExists($conn, 'bookings', 'room_id') ? ' AFTER room_id' : '';
        $conn->query("ALTER TABLE bookings ADD COLUMN user_id INT NULL" . $position);
    }

    if (!ownerColumnExists($conn, 'bookings', 'guest_id')) {
        $position = ownerColumnExists($conn, 'bookings', 'user_id') ? ' AFTER user_id' : '';
        $conn->query("ALTER TABLE bookings ADD COLUMN guest_id INT NULL" . $position);
    }
    if (!ownerColumnExists($conn, 'bookings', 'user_name')) {
        $position = ownerColumnExists($conn, 'bookings', 'guest_id') ? ' AFTER guest_id' : '';
        $conn->query("ALTER TABLE bookings ADD COLUMN user_name VARCHAR(255) NULL" . $position);
    }

    if (!ownerColumnExists($conn, 'bookings', 'status')) {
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

    if (!ownerColumnExists($conn, 'bookings', 'owner_status')) {
        $conn->query("ALTER TABLE bookings ADD COLUMN owner_status ENUM('new','seen') NOT NULL DEFAULT 'new' AFTER status");
    } else {
        $conn->query("ALTER TABLE bookings MODIFY owner_status ENUM('new','seen') NOT NULL DEFAULT 'new'");
    }

    if (!ownerColumnExists($conn, 'bookings', 'date')) {
        $conn->query("ALTER TABLE bookings ADD COLUMN `date` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP AFTER status");
    }

    if (!ownerColumnExists($conn, 'bookings', 'created_at')) {
        $conn->query("ALTER TABLE bookings ADD COLUMN created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP AFTER `date`");
    }

    if (!ownerColumnExists($conn, 'bookings', 'check_in')) {
        $conn->query("ALTER TABLE bookings ADD COLUMN check_in DATE NULL AFTER `date`");
    }

    if (!ownerColumnExists($conn, 'bookings', 'check_out')) {
        $conn->query("ALTER TABLE bookings ADD COLUMN check_out DATE NULL AFTER check_in");
    }

    if (!ownerColumnExists($conn, 'bookings', 'beds_booked')) {
        $conn->query("ALTER TABLE bookings ADD COLUMN beds_booked INT NOT NULL DEFAULT 1 AFTER check_out");
    }

    if (!ownerColumnExists($conn, 'bookings', 'guests')) {
        $conn->query("ALTER TABLE bookings ADD COLUMN guests INT NOT NULL DEFAULT 1 AFTER beds_booked");
    }

    if (!ownerColumnExists($conn, 'bookings', 'gender')) {
        $conn->query("ALTER TABLE bookings ADD COLUMN gender VARCHAR(30) NULL AFTER guests");
    }

    if (!ownerColumnExists($conn, 'bookings', 'notes')) {
        $conn->query("ALTER TABLE bookings ADD COLUMN notes TEXT NULL AFTER gender");
    }

    if (!ownerColumnExists($conn, 'bookings', 'agreement_status')) {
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

    if (!ownerColumnExists($conn, 'bookings', 'payment_status')) {
        $conn->query("ALTER TABLE bookings ADD COLUMN payment_status ENUM('Pending','Paid') NOT NULL DEFAULT 'Pending' AFTER agreement_status");
    } else {
        $conn->query("ALTER TABLE bookings MODIFY payment_status ENUM('Pending','Paid') NOT NULL DEFAULT 'Pending'");
    }

    if (!ownerColumnExists($conn, 'bookings', 'agreement')) {
        $conn->query("ALTER TABLE bookings ADD COLUMN agreement VARCHAR(255) NULL AFTER payment_status");
    }

    if (!ownerColumnExists($conn, 'bookings', 'agreement_file')) {
        $conn->query("ALTER TABLE bookings ADD COLUMN agreement_file VARCHAR(255) NULL AFTER agreement");
    }
    if (!ownerColumnExists($conn, 'bookings', 'guest_photo')) {
        $position = ownerColumnExists($conn, 'bookings', 'agreement_file') ? ' AFTER agreement_file' : '';
        $conn->query("ALTER TABLE bookings ADD COLUMN guest_photo VARCHAR(255) NULL" . $position);
    }
    if (!ownerColumnExists($conn, 'bookings', 'agreement_generated_at')) {
        $position = ownerColumnExists($conn, 'bookings', 'guest_photo') ? ' AFTER guest_photo' : '';
        $conn->query("ALTER TABLE bookings ADD COLUMN agreement_generated_at DATETIME NULL" . $position);
    }
    if (!ownerColumnExists($conn, 'bookings', 'agreement_uploaded_at')) {
        $position = ownerColumnExists($conn, 'bookings', 'agreement_generated_at') ? ' AFTER agreement_generated_at' : '';
        $conn->query("ALTER TABLE bookings ADD COLUMN agreement_uploaded_at DATETIME NULL" . $position);
    }

    if (!ownerColumnExists($conn, 'bookings', 'agreement_verified_at')) {
        $position = ownerColumnExists($conn, 'bookings', 'agreement_uploaded_at') ? ' AFTER agreement_uploaded_at' : '';
        $conn->query("ALTER TABLE bookings ADD COLUMN agreement_verified_at DATETIME NULL" . $position);
    }

    if (!ownerColumnExists($conn, 'bookings', 'owner_message')) {
        $conn->query("ALTER TABLE bookings ADD COLUMN owner_message TEXT NULL AFTER agreement_file");
    }

    if (!ownerColumnExists($conn, 'bookings', 'guest_message')) {
        $conn->query("ALTER TABLE bookings ADD COLUMN guest_message TEXT NULL AFTER owner_message");
    }

    if (!ownerColumnExists($conn, 'bookings', 'agreement_rejection_reason')) {
        $conn->query("ALTER TABLE bookings ADD COLUMN agreement_rejection_reason TEXT NULL AFTER guest_message");
    }

    if (!ownerColumnExists($conn, 'bookings', 'tenant_photo')) {
        $conn->query("ALTER TABLE bookings ADD COLUMN tenant_photo VARCHAR(255) NULL AFTER agreement_file");
    }

    if (!ownerColumnExists($conn, 'bookings', 'guest_signature')) {
        $position = ownerColumnExists($conn, 'bookings', 'guest_photo') ? ' AFTER guest_photo' : '';
        $conn->query("ALTER TABLE bookings ADD COLUMN guest_signature VARCHAR(255) NULL" . $position);
    }

    if (!ownerColumnExists($conn, 'bookings', 'owner_photo')) {
        $conn->query("ALTER TABLE bookings ADD COLUMN owner_photo VARCHAR(255) NULL AFTER tenant_photo");
    }

    if (!ownerColumnExists($conn, 'bookings', 'id_proof')) {
        $conn->query("ALTER TABLE bookings ADD COLUMN id_proof VARCHAR(255) NULL AFTER owner_photo");
    }

    if (!ownerColumnExists($conn, 'bookings', 'last_payment_date')) {
        $conn->query("ALTER TABLE bookings ADD COLUMN last_payment_date DATE NULL AFTER id_proof");
    }

    $conn->query("CREATE TABLE IF NOT EXISTS tenants (
        id INT AUTO_INCREMENT PRIMARY KEY,
        booking_id INT NOT NULL,
        guest_id INT NULL,
        room_id INT NOT NULL,
        pg_id INT NOT NULL,
        guest_name VARCHAR(255) NULL,
        phone VARCHAR(30) NULL,
        email VARCHAR(255) NULL,
        check_in DATE NULL,
        check_out DATE NULL,
        beds_booked INT NOT NULL DEFAULT 1,
        status ENUM('Active','Checked_Out') NOT NULL DEFAULT 'Active',
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_tenants_booking_id (booking_id),
        INDEX idx_tenants_room_status (room_id, status),
        INDEX idx_tenants_pg_status (pg_id, status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    if (ownerTableExists($conn, 'guests') && !ownerColumnExists($conn, 'guests', 'gender')) {
        if (ownerColumnExists($conn, 'guests', 'email')) {
            $conn->query("ALTER TABLE guests ADD COLUMN gender VARCHAR(30) NULL AFTER email");
        } else {
            $conn->query("ALTER TABLE guests ADD COLUMN gender VARCHAR(30) NULL");
        }
    }

    if (!ownerIndexExists($conn, 'bookings', 'idx_bookings_room_status')) {
        $conn->query("ALTER TABLE bookings ADD INDEX idx_bookings_room_status (room_id, status)");
    }

    if (!ownerIndexExists($conn, 'bookings', 'idx_bookings_owner_status')) {
        $conn->query("ALTER TABLE bookings ADD INDEX idx_bookings_owner_status (owner_status)");
    }

    if (!ownerIndexExists($conn, 'rooms', 'idx_rooms_pg_id')) {
        $conn->query("ALTER TABLE rooms ADD INDEX idx_rooms_pg_id (pg_id)");
    }

    $conn->query("UPDATE rooms
        SET room_number = COALESCE(NULLIF(room_number, ''), NULLIF(room_no, ''), NULLIF(room_name, ''), CONCAT('Room ', id))");

    $conn->query("UPDATE rooms
        SET room_no = COALESCE(NULLIF(room_no, ''), NULLIF(room_number, ''), NULLIF(room_name, ''), CONCAT('Room ', id))");

    $conn->query("UPDATE rooms
        SET room_name = COALESCE(NULLIF(room_name, ''), NULLIF(room_number, ''), NULLIF(room_no, ''), CONCAT('Room ', id))");

    $conn->query("UPDATE rooms
        SET total_beds = CASE
            WHEN total_beds > 0 THEN total_beds
            WHEN beds > 0 THEN beds
            ELSE 1
        END");

    $conn->query("UPDATE rooms
        SET room_type = CASE
            WHEN LOWER(COALESCE(room_type, '')) = 'single' THEN 'Single'
            WHEN LOWER(COALESCE(type, '')) = 'single' THEN 'Single'
            WHEN total_beds <= 1 THEN 'Single'
            ELSE 'Sharing'
        END");

    $conn->query("UPDATE rooms
        SET type = CASE
            WHEN LOWER(COALESCE(room_type, '')) = 'single' THEN 'Single'
            WHEN LOWER(COALESCE(type, '')) = 'single' THEN 'Single'
            WHEN total_beds <= 1 THEN 'Single'
            ELSE 'Sharing'
        END");

    $conn->query("UPDATE rooms SET beds = total_beds WHERE beds IS NULL OR beds <= 0");
    $conn->query("UPDATE rooms SET available_beds = LEAST(GREATEST(available_beds, 0), GREATEST(total_beds, 0))");
    $conn->query("UPDATE rooms
        SET price_per_room = CASE
            WHEN COALESCE(price_per_room, 0) > 0 THEN price_per_room
            WHEN COALESCE(price, 0) > 0 THEN price
            WHEN COALESCE(price_per_bed, 0) > 0 AND COALESCE(total_beds, 0) > 0 THEN price_per_bed * total_beds
            ELSE 0
        END");
    $conn->query("UPDATE rooms
        SET price_per_bed = CASE
            WHEN COALESCE(total_beds, 0) > 0 THEN ROUND(COALESCE(NULLIF(price_per_bed, 0), NULLIF(price_per_room, 0) / total_beds, NULLIF(price, 0) / total_beds, 0), 2)
            ELSE 0
        END");
    $conn->query("UPDATE rooms SET price = COALESCE(NULLIF(price_per_room, 0), price, 0)");
    $conn->query("UPDATE rooms SET gender = CASE
        WHEN LOWER(COALESCE(gender, '')) = 'male' THEN 'Male'
        WHEN LOWER(COALESCE(gender, '')) = 'female' THEN 'Female'
        ELSE 'Other'
    END");
    $conn->query("UPDATE rooms SET bathroom_type = 'Attached' WHERE bathroom_type IS NULL OR bathroom_type = ''");
    $conn->query("UPDATE rooms SET facilities = COALESCE(NULLIF(facilities, ''), room_facilities) WHERE room_facilities IS NOT NULL");
    $conn->query("UPDATE rooms SET room_facilities = COALESCE(NULLIF(room_facilities, ''), facilities) WHERE facilities IS NOT NULL");
    if (
    ownerColumnExists($conn, 'rooms', 'room_images') &&
    ownerColumnExists($conn, 'rooms', 'image')
) {
    $conn->query("
        UPDATE rooms 
        SET room_images = COALESCE(NULLIF(room_images, ''), image) 
        WHERE COALESCE(NULLIF(image, ''), '') <> ''
    ");
}
    $conn->query("UPDATE pg_listings SET price = COALESCE(NULLIF(price, 0), NULLIF(price_per_bed, 0), rent, 0)");
    $conn->query("UPDATE pg_listings SET area_name = COALESCE(NULLIF(area_name, ''), NULLIF(area, ''), NULLIF(location, ''), area_name)");
    $conn->query("UPDATE pg_listings SET map_location = COALESCE(NULLIF(map_location, ''), NULLIF(landmark, ''), NULLIF(address, ''), map_location)");
    $conn->query("UPDATE pg_listings SET formatted_address = COALESCE(NULLIF(formatted_address, ''), NULLIF(map_location, ''), NULLIF(address, ''), formatted_address)");
    $conn->query("UPDATE pg_listings SET gender = CASE
        WHEN LOWER(COALESCE(gender, '')) IN ('male', 'female', 'other') THEN CONCAT(UCASE(LEFT(gender, 1)), LCASE(SUBSTRING(gender, 2)))
        WHEN LOWER(COALESCE(gender_allowed, '')) IN ('male', 'female') THEN CONCAT(UCASE(LEFT(gender_allowed, 1)), LCASE(SUBSTRING(gender_allowed, 2)))
        ELSE 'Other'
    END");
    $conn->query("UPDATE pg_listings SET pg_type = CASE
        WHEN LOWER(COALESCE(pg_type, '')) IN ('male', 'female', 'both') THEN CONCAT(UCASE(LEFT(pg_type, 1)), LCASE(SUBSTRING(pg_type, 2)))
        WHEN LOWER(COALESCE(gender_allowed, '')) IN ('male', 'female') THEN CONCAT(UCASE(LEFT(gender_allowed, 1)), LCASE(SUBSTRING(gender_allowed, 2)))
        ELSE 'Both'
    END");
    $conn->query("UPDATE pg_listings SET city = COALESCE(NULLIF(city, ''), NULLIF(location, ''), city)");
    $conn->query("UPDATE pg_listings SET pg_image = COALESCE(NULLIF(pg_image, ''), image) WHERE image IS NOT NULL");
    $conn->query("UPDATE pg_listings SET image = COALESCE(NULLIF(image, ''), pg_image) WHERE pg_image IS NOT NULL");
    $conn->query("UPDATE pg_listings SET pg_images = COALESCE(NULLIF(pg_images, ''), image) WHERE image IS NOT NULL");
    $conn->query("UPDATE pg_listings SET food_available = CASE
        WHEN LOWER(COALESCE(food_available, '')) IN ('yes', 'no') THEN CONCAT(UCASE(LEFT(food_available, 1)), LCASE(SUBSTRING(food_available, 2)))
        WHEN LOWER(COALESCE(facilities, '')) LIKE '%food%' THEN 'Yes'
        ELSE 'No'
    END");
    $conn->query("UPDATE pg_listings SET visitors_allowed = CASE
        WHEN LOWER(COALESCE(visitors_allowed, '')) IN ('yes', 'no') THEN CONCAT(UCASE(LEFT(visitors_allowed, 1)), LCASE(SUBSTRING(visitors_allowed, 2)))
        ELSE 'No'
    END");
    $conn->query("UPDATE bookings SET beds_booked = 1 WHERE beds_booked IS NULL OR beds_booked <= 0");
    if (ownerColumnExists($conn, 'bookings', 'user_name')) {
        $conn->query("UPDATE bookings SET user_name = COALESCE(NULLIF(user_name, ''), NULLIF(guest_name, ''), user_name)");
    }
    $conn->query("UPDATE bookings SET guests = COALESCE(NULLIF(guests, 0), beds_booked, 1) WHERE guests IS NULL OR guests <= 0");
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
    $conn->query("UPDATE bookings SET payment_status = CASE
        WHEN LOWER(COALESCE(payment_status, '')) = 'paid' THEN 'Paid'
        ELSE 'Pending'
    END");
    $conn->query("UPDATE bookings
        SET agreement_status = CASE
            WHEN LOWER(COALESCE(status, '')) = 'confirmed' THEN 'Approved'
            WHEN LOWER(COALESCE(status, '')) = 'agreement_submitted' THEN 'Submitted'
            WHEN LOWER(COALESCE(status, '')) IN ('accepted', 'agreement_pending') THEN 'Generated'
            WHEN COALESCE(NULLIF(agreement_file, ''), NULLIF(agreement, ''), '') <> '' AND agreement_status = 'None' THEN 'Submitted'
            ELSE agreement_status
        END");
    $conn->query("UPDATE bookings SET agreement_file = COALESCE(NULLIF(agreement_file, ''), agreement) WHERE agreement IS NOT NULL");
    $conn->query("UPDATE bookings SET agreement = COALESCE(NULLIF(agreement, ''), agreement_file) WHERE agreement_file IS NOT NULL");
    $conn->query("UPDATE bookings
        SET payment_status = CASE
            WHEN LOWER(COALESCE(status, '')) IN ('accepted', 'agreement_pending', 'agreement_submitted', 'verified', 'confirmed') AND payment_status = 'Paid' THEN 'Paid'
            ELSE payment_status
        END");
    $conn->query("ALTER TABLE bookings MODIFY status ENUM('Pending','Accepted','Agreement_Pending','Agreement_Submitted','Verified','Confirmed','Rejected','Cancelled') NOT NULL DEFAULT 'Pending'");
    ownerRebuildInventorySnapshot($conn);
}

function ownerGetLoggedInOwner(mysqli $conn, string $email): ?array
{
    $stmt = $conn->prepare("SELECT * FROM owners WHERE email = ? LIMIT 1");
    if (!$stmt) {
        return null;
    }

    $stmt->bind_param("s", $email);
    $stmt->execute();
    $result = $stmt->get_result();
    return $result ? $result->fetch_assoc() : null;
}

function ownerNormalizeRoomType(?string $type, int $totalBeds): string
{
    $type = strtolower(trim((string) $type));
    if ($type === 'single' || $totalBeds <= 1) {
        return 'Single';
    }
    return 'Sharing';
}

function ownerAcceptedStatusWhereSql(string $alias = 'bookings'): string
{
    return "LOWER(COALESCE($alias.status, '')) IN ('accepted', 'approved', 'agreement_pending', 'agreement_submitted', 'verified', 'confirmed')";
}

function ownerAcceptedBookingStatuses(): array
{
    return ['accepted', 'agreement_pending', 'agreement_submitted', 'verified', 'confirmed'];
}

function ownerCommittedInventoryStatusWhereSql(string $alias = 'bookings'): string
{
    return "LOWER(COALESCE($alias.status, '')) IN ('confirmed')";
}

function ownerCountAcceptedBookings(mysqli $conn, int $roomId): int
{
    $bedsBookedExpr = ownerBookingBedsExpr($conn);
    $stmt = $conn->prepare("
        SELECT COALESCE(SUM($bedsBookedExpr), 0) AS accepted_total
        FROM bookings
        WHERE room_id = ?
          AND " . ownerCommittedInventoryStatusWhereSql('bookings') . "
          AND (check_out IS NULL OR check_out >= CURDATE())
    ");
    $stmt->bind_param("i", $roomId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    return intval($row['accepted_total'] ?? 0);
}

function ownerBookingBedsExpr(mysqli $conn, string $alias = 'bookings'): string
{
    if (ownerColumnExists($conn, 'bookings', 'beds_booked')) {
        return "GREATEST(COALESCE($alias.beds_booked, 1), 1)";
    }

    return '1';
}

function ownerRebuildInventorySnapshot(mysqli $conn): void
{
    $bedsBookedExpr = ownerBookingBedsExpr($conn);

    $conn->query("
        UPDATE rooms r
        LEFT JOIN (
            SELECT room_id, COALESCE(SUM($bedsBookedExpr), 0) AS accepted_total
            FROM bookings
            WHERE " . ownerCommittedInventoryStatusWhereSql('bookings') . "
              AND (check_out IS NULL OR check_out >= CURDATE())
            GROUP BY room_id
        ) b ON b.room_id = r.id
        SET r.available_beds = GREATEST(COALESCE(r.total_beds, r.beds, 0) - COALESCE(b.accepted_total, 0), 0),
            r.occupied_beds = LEAST(COALESCE(b.accepted_total, 0), COALESCE(r.total_beds, r.beds, 0)),
            r.status = CASE
                WHEN GREATEST(COALESCE(r.total_beds, r.beds, 0) - COALESCE(b.accepted_total, 0), 0) > 0 THEN 'Available'
                ELSE 'Full'
            END
    ");

    $conn->query("
        UPDATE pg_listings p
        LEFT JOIN (
            SELECT
                pg_id,
                COUNT(*) AS total_rooms,
                COALESCE(SUM(COALESCE(total_beds, beds, 0)), 0) AS total_beds,
                COALESCE(SUM(available_beds), 0) AS available_beds
            FROM rooms
            GROUP BY pg_id
        ) r ON r.pg_id = p.id
        SET p.total_rooms = COALESCE(r.total_rooms, 0),
            p.total_beds = COALESCE(r.total_beds, 0),
            p.available_beds = COALESCE(r.available_beds, 0)
    ");
}

function ownerExpirePastBookings(mysqli $conn): void
{
    if (!ownerColumnExists($conn, 'bookings', 'check_out')) {
        return;
    }

    $expiredResult = $conn->query("
        SELECT id
        FROM bookings
        WHERE " . ownerCommittedInventoryStatusWhereSql('bookings') . "
          AND check_out IS NOT NULL
          AND check_out < CURDATE()
        ORDER BY id ASC
    ");

    if ($expiredResult instanceof mysqli_result) {
        while ($row = $expiredResult->fetch_assoc()) {
            ownerTransitionBookingStatus($conn, intval($row['id']), null, 'cancelled');
        }
    }

    if (ownerColumnExists($conn, 'bookings', 'date')) {
        $conn->query("
            UPDATE bookings
            SET status = 'Cancelled'
            WHERE status = 'Pending'
              AND `date` < (NOW() - INTERVAL 24 HOUR)
        ");
    }
}

function ownerRoomStatusFromAvailableBeds(int $availableBeds): string
{
    return $availableBeds > 0 ? 'Available' : 'Full';
}

function ownerSyncBookingWorkflowState(mysqli $conn, int $bookingId): void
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

    $canonicalStatus = ownerCanonicalBookingStatus((string) ($booking['status'] ?? 'Pending'));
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

function ownerTransitionBookingStatus(mysqli $conn, int $bookingId, ?int $ownerId, string $targetStatus): array
{
    $targetStatus = ownerCanonicalBookingStatus($targetStatus);
    $acceptedStatuses = ownerAcceptedBookingStatuses();

    $conn->begin_transaction();

    try {
        $bedsBookedExpr = ownerBookingBedsExpr($conn, 'b');
        $ownerJoinSql = $ownerId !== null ? " AND p.owner_id = ?" : "";
        $sql = "
            SELECT
                b.id,
                b.status,
                b.room_id,
                $bedsBookedExpr AS beds_booked,
                r.pg_id,
                r.available_beds,
                r.total_beds,
                r.beds
            FROM bookings b
            JOIN rooms r ON r.id = b.room_id
            JOIN pg_listings p ON p.id = r.pg_id
            WHERE b.id = ?$ownerJoinSql
            FOR UPDATE
        ";
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            throw new RuntimeException('Booking could not be loaded.');
        }

        if ($ownerId !== null) {
            $stmt->bind_param("ii", $bookingId, $ownerId);
        } else {
            $stmt->bind_param("i", $bookingId);
        }
        $stmt->execute();
        $booking = $stmt->get_result()->fetch_assoc();

        if (!$booking) {
            throw new RuntimeException('Booking not found.');
        }

        $currentStatus = ownerCanonicalBookingStatus((string) $booking['status']);
        $roomId = intval($booking['room_id']);
        $pgId = intval($booking['pg_id']);
        $requestedBeds = max(1, intval($booking['beds_booked'] ?? 1));
        $availableBeds = max(0, intval($booking['available_beds'] ?? 0));
        $roomCapacity = intval($booking['total_beds'] ?? 0);
        if ($roomCapacity <= 0) {
            $roomCapacity = max(1, intval($booking['beds'] ?? 1));
        }

        $bookingUpdateSql = null;
        $bookingUpdateTypes = '';
        $bookingUpdateParams = [];
        $roomUpdateSql = null;
        $roomUpdateTypes = '';
        $roomUpdateParams = [];
        $message = '';
        $flashType = 'success';

        if ($targetStatus === 'agreement_pending') {
            if ($currentStatus !== 'pending') {
                throw new RuntimeException('This booking has already been processed.');
            }
            $bookingUpdateSql = "UPDATE bookings
                SET status = 'Agreement_Pending',
                    owner_status = 'seen',
                    agreement_status = 'Generated',
                    payment_status = 'Pending',
                    owner_message = 'Booking approved. Please complete agreement.'
                WHERE id = ? AND status = 'Pending'";
            $bookingUpdateTypes = 'i';
            $bookingUpdateParams = [$bookingId];
            $message = 'Booking accepted. Guest can now submit the agreement.';
        } elseif ($targetStatus === 'rejected') {
            if ($currentStatus !== 'pending') {
                throw new RuntimeException('Only pending bookings can be rejected.');
            }

            $bookingUpdateSql = "UPDATE bookings
                SET status = 'Rejected',
                    owner_status = 'seen',
                    owner_message = 'Your booking request was rejected.'
                WHERE id = ? AND status = 'Pending'";
            $bookingUpdateTypes = 'i';
            $bookingUpdateParams = [$bookingId];
            $message = 'Booking rejected successfully.';
            $flashType = 'warning';
        } elseif ($targetStatus === 'confirmed') {
            if (!in_array($currentStatus, ['agreement_submitted', 'verified'], true)) {
                throw new RuntimeException('Only submitted agreements can be confirmed.');
            }
            if ($availableBeds < $requestedBeds) {
                throw new RuntimeException('Not enough beds available to confirm this booking.');
            }

            $bookingUpdateSql = "UPDATE bookings
                SET status = 'Confirmed',
                    agreement_status = 'Approved',
                    agreement_verified_at = NOW(),
                    owner_status = 'seen',
                    owner_message = 'Agreement verified. Booking confirmed successfully.',
                    guest_message = 'Your agreement has been verified. Booking confirmed successfully.'
                WHERE id = ?
                  AND status <> 'Confirmed'";
            $bookingUpdateTypes = 'i';
            $bookingUpdateParams = [$bookingId];

            $nextAvailableBeds = max($availableBeds - $requestedBeds, 0);
            $roomUpdateSql = "
                UPDATE rooms
                SET available_beds = GREATEST(COALESCE(available_beds, 0) - ?, 0),
                    status = ?
                WHERE id = ?
                  AND available_beds >= ?
            ";
            $roomUpdateTypes = 'isii';
            $roomUpdateParams = [
                $requestedBeds,
                ownerRoomStatusFromAvailableBeds($nextAvailableBeds),
                $roomId,
                $requestedBeds
            ];
            $message = 'Booking confirmed and room inventory updated.';
        } elseif ($targetStatus === 'cancelled') {
            if (!in_array($currentStatus, $acceptedStatuses, true)) {
                throw new RuntimeException('This booking cannot be cancelled anymore.');
            }

            $bookingUpdateSql = "UPDATE bookings
                SET status = 'Cancelled',
                    owner_status = 'seen'
                WHERE id = ?
                  AND LOWER(COALESCE(status, '')) IN ('accepted', 'agreement_pending', 'agreement_submitted', 'verified', 'confirmed')";
            $bookingUpdateTypes = 'i';
            $bookingUpdateParams = [$bookingId];

            if ($currentStatus === 'confirmed') {
                $nextAvailableBeds = min($availableBeds + $requestedBeds, $roomCapacity);
                $roomUpdateSql = "
                    UPDATE rooms
                    SET available_beds = ?,
                        status = ?
                    WHERE id = ?
                ";
                $roomUpdateTypes = 'isi';
                $roomUpdateParams = [
                    $nextAvailableBeds,
                    ownerRoomStatusFromAvailableBeds($nextAvailableBeds),
                    $roomId
                ];
            }
            $message = 'Booking closed and beds released.';
        } else {
            throw new RuntimeException('Unsupported booking status transition.');
        }

        $updateStmt = $conn->prepare($bookingUpdateSql);
        if (!$updateStmt) {
            throw new RuntimeException('Booking status could not be updated.');
        }
        $updateStmt->bind_param($bookingUpdateTypes, ...$bookingUpdateParams);
        $updateStmt->execute();

        if ($updateStmt->affected_rows !== 1) {
            throw new RuntimeException('This booking has already been processed.');
        }

        if ($roomUpdateSql !== null) {
            $roomStmt = $conn->prepare($roomUpdateSql);
            if (!$roomStmt) {
                throw new RuntimeException('Room inventory could not be updated.');
            }
            $roomStmt->bind_param($roomUpdateTypes, ...$roomUpdateParams);
            $roomStmt->execute();

            if ($targetStatus === 'confirmed' && $roomStmt->affected_rows !== 1) {
                throw new RuntimeException('Not enough beds available.');
            }
        }

        ownerSyncRoomAvailability($conn, $roomId);
        ownerSyncPgInventory($conn, $pgId);
        if ($targetStatus === 'confirmed') {
            ownerUpsertTenantFromBooking($conn, $bookingId);
        } elseif ($targetStatus === 'cancelled') {
            ownerDeactivateTenantForBooking($conn, $bookingId);
        }
        $conn->commit();

        return [
            'ok' => true,
            'message' => $message,
            'type' => $flashType
        ];
    } catch (Throwable $e) {
        $conn->rollback();

        return [
            'ok' => false,
            'message' => $e->getMessage(),
            'type' => 'warning'
        ];
    }
}

function ownerUpsertTenantFromBooking(mysqli $conn, int $bookingId): void
{
    if ($bookingId <= 0 || !ownerTableExists($conn, 'tenants')) {
        return;
    }

    $guestRefExpr = ownerBookingGuestReferenceExpression($conn, 'b');
    $guestJoin = ownerTableExists($conn, 'guests') && $guestRefExpr !== 'NULL'
        ? "LEFT JOIN guests g ON g.id = $guestRefExpr"
        : "";
    $guestNameExpr = ownerTableExists($conn, 'guests')
        ? "COALESCE(NULLIF(g.name, ''), NULLIF(b.guest_name, ''), NULLIF(b.user_name, ''), CONCAT('Guest #', b.id))"
        : "COALESCE(NULLIF(b.guest_name, ''), NULLIF(b.user_name, ''), CONCAT('Guest #', b.id))";
    $guestEmailExpr = ownerTableExists($conn, 'guests') && ownerColumnExists($conn, 'guests', 'email')
        ? "COALESCE(NULLIF(g.email, ''), '')"
        : "''";
    $guestPhoneExpr = ownerTableExists($conn, 'guests') && ownerColumnExists($conn, 'guests', 'phone')
        ? "COALESCE(NULLIF(b.phone, ''), NULLIF(g.phone, ''), '')"
        : "COALESCE(NULLIF(b.phone, ''), '')";
    $bedsBookedExpr = ownerBookingBedsExpr($conn, 'b');

    $stmt = $conn->prepare("
        SELECT
            b.id AS booking_id,
            $guestRefExpr AS guest_reference_id,
            b.room_id,
            r.pg_id,
            $guestNameExpr AS guest_name,
            $guestPhoneExpr AS phone,
            $guestEmailExpr AS email,
            b.check_in,
            b.check_out,
            $bedsBookedExpr AS beds_booked
        FROM bookings b
        JOIN rooms r ON r.id = b.room_id
        $guestJoin
        WHERE b.id = ?
        LIMIT 1
    ");
    if (!$stmt) {
        return;
    }

    $stmt->bind_param("i", $bookingId);
    $stmt->execute();
    $tenant = $stmt->get_result()->fetch_assoc();
    if (!$tenant) {
        return;
    }

    $insert = $conn->prepare("
        INSERT INTO tenants (
            booking_id,
            guest_id,
            room_id,
            pg_id,
            guest_name,
            phone,
            email,
            check_in,
            check_out,
            beds_booked,
            status
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Active')
        ON DUPLICATE KEY UPDATE
            guest_id = VALUES(guest_id),
            room_id = VALUES(room_id),
            pg_id = VALUES(pg_id),
            guest_name = VALUES(guest_name),
            phone = VALUES(phone),
            email = VALUES(email),
            check_in = VALUES(check_in),
            check_out = VALUES(check_out),
            beds_booked = VALUES(beds_booked),
            status = 'Active',
            updated_at = CURRENT_TIMESTAMP
    ");
    if (!$insert) {
        return;
    }

    $guestId = $tenant['guest_reference_id'] !== null ? intval($tenant['guest_reference_id']) : null;
    $roomId = intval($tenant['room_id'] ?? 0);
    $pgId = intval($tenant['pg_id'] ?? 0);
    $guestName = (string) ($tenant['guest_name'] ?? '');
    $phone = (string) ($tenant['phone'] ?? '');
    $email = (string) ($tenant['email'] ?? '');
    $checkIn = $tenant['check_in'] !== null ? (string) $tenant['check_in'] : null;
    $checkOut = $tenant['check_out'] !== null ? (string) $tenant['check_out'] : null;
    $bedsBooked = max(1, intval($tenant['beds_booked'] ?? 1));

    $insert->bind_param(
        "iiiisssssi",
        $bookingId,
        $guestId,
        $roomId,
        $pgId,
        $guestName,
        $phone,
        $email,
        $checkIn,
        $checkOut,
        $bedsBooked
    );
    $insert->execute();
}

function ownerDeactivateTenantForBooking(mysqli $conn, int $bookingId): void
{
    if ($bookingId <= 0 || !ownerTableExists($conn, 'tenants')) {
        return;
    }

    $stmt = $conn->prepare("
        UPDATE tenants
        SET status = 'Checked_Out',
            updated_at = CURRENT_TIMESTAMP
        WHERE booking_id = ?
    ");
    if (!$stmt) {
        return;
    }

    $stmt->bind_param("i", $bookingId);
    $stmt->execute();
}

function ownerBackfillTenantsFromConfirmedBookings(mysqli $conn): void
{
    if (!ownerTableExists($conn, 'tenants')) {
        return;
    }

    $stmt = $conn->prepare("
        SELECT b.id
        FROM bookings b
        LEFT JOIN tenants t ON t.booking_id = b.id
        WHERE LOWER(COALESCE(b.status, '')) = 'confirmed'
          AND t.id IS NULL
        ORDER BY b.id ASC
    ");
    if (!$stmt) {
        return;
    }

    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        ownerUpsertTenantFromBooking($conn, intval($row['id']));
    }
}

function ownerSyncRoomAvailability(mysqli $conn, int $roomId): void
{
    $stmt = $conn->prepare("SELECT id, total_beds, beds FROM rooms WHERE id = ? LIMIT 1");
    $stmt->bind_param("i", $roomId);
    $stmt->execute();
    $room = $stmt->get_result()->fetch_assoc();
    if (!$room) {
        return;
    }

    $totalBeds = intval($room['total_beds'] ?? 0);
    if ($totalBeds <= 0) {
        $totalBeds = max(1, intval($room['beds'] ?? 1));
    }

    $acceptedBookings = ownerCountAcceptedBookings($conn, $roomId);
    $availableBeds = max($totalBeds - $acceptedBookings, 0);
    $occupiedBeds = min($acceptedBookings, $totalBeds);
    $status = $availableBeds > 0 ? 'Available' : 'Full';

    $update = $conn->prepare("
        UPDATE rooms
        SET beds = ?,
            total_beds = ?,
            occupied_beds = ?,
            available_beds = ?,
            status = ?
        WHERE id = ?
    ");
    $update->bind_param("iiiisi", $totalBeds, $totalBeds, $occupiedBeds, $availableBeds, $status, $roomId);
    $update->execute();
}

function ownerSyncPgInventory(mysqli $conn, int $pgId): void
{
    $stmt = $conn->prepare("
        SELECT
            COUNT(*) AS total_rooms,
            COALESCE(SUM(CASE
                WHEN total_beds > 0 THEN total_beds
                WHEN beds > 0 THEN beds
                ELSE 0
            END), 0) AS total_beds,
            COALESCE(SUM(available_beds), 0) AS available_beds
        FROM rooms
        WHERE pg_id = ?
    ");
    $stmt->bind_param("i", $pgId);
    $stmt->execute();
    $totals = $stmt->get_result()->fetch_assoc();

    $totalRooms = intval($totals['total_rooms'] ?? 0);
    $totalBeds = intval($totals['total_beds'] ?? 0);
    $availableBeds = intval($totals['available_beds'] ?? 0);

    $update = $conn->prepare("
        UPDATE pg_listings
        SET total_rooms = ?,
            total_beds = ?,
            available_beds = ?
        WHERE id = ?
    ");
    $update->bind_param("iiii", $totalRooms, $totalBeds, $availableBeds, $pgId);
    $update->execute();
}

function ownerSyncPgRooms(mysqli $conn, int $pgId): void
{
    $stmt = $conn->prepare("SELECT id FROM rooms WHERE pg_id = ?");
    $stmt->bind_param("i", $pgId);
    $stmt->execute();
    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        ownerSyncRoomAvailability($conn, intval($row['id']));
    }

    ownerSyncPgInventory($conn, $pgId);
}

function ownerSetFlash(string $message, string $type = 'success'): void
{
    $_SESSION['owner_flash'] = [
        'message' => $message,
        'type' => $type
    ];
}

function ownerPullFlash(): ?array
{
    if (!isset($_SESSION['owner_flash'])) {
        return null;
    }

    $flash = $_SESSION['owner_flash'];
    unset($_SESSION['owner_flash']);
    return $flash;
}

function ownerUploadImages(array $files, string $fieldName): array
{
    $uploaded = [];
    if (empty($files[$fieldName]['name'])) {
        return $uploaded;
    }

    $names = $files[$fieldName]['name'];
    $tmpNames = $files[$fieldName]['tmp_name'];
    $errors = $files[$fieldName]['error'];

    if (!is_array($names)) {
        $names = [$names];
        $tmpNames = [$tmpNames];
        $errors = [$errors];
    }

    foreach ($names as $index => $originalName) {
        if (($errors[$index] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            continue;
        }

        $safeName = basename((string) $originalName);
        $filename = time() . '_' . mt_rand(100, 999) . '_' . preg_replace('/[^A-Za-z0-9._-]/', '_', $safeName);
        $uploadDir = dirname(__DIR__) . '/uploads';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0777, true);
        }
        $target = $uploadDir . '/' . $filename;
        if (move_uploaded_file($tmpNames[$index], $target)) {
            $uploaded[] = $filename;
        }
    }

    return $uploaded;
}

function ownerUploadSingleImage(array $files, string $fieldName): string
{
    $uploaded = ownerUploadImages($files, $fieldName);
    return $uploaded[0] ?? '';
}

function ownerUploadSingleFile(array $files, string $fieldName): string
{
    return ownerUploadSingleFileToDirectory($files, $fieldName);
}

function ownerUploadSingleFileToDirectory(array $files, string $fieldName, string $subDirectory = ''): string
{
    if (empty($files[$fieldName]['name']) || ($files[$fieldName]['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return '';
    }

    $safeName = basename((string) $files[$fieldName]['name']);
    $filename = time() . '_' . mt_rand(100, 999) . '_' . preg_replace('/[^A-Za-z0-9._-]/', '_', $safeName);
    $uploadDir = dirname(__DIR__) . '/uploads';
    $subDirectory = trim(str_replace('\\', '/', $subDirectory), '/');
    if ($subDirectory !== '') {
        $uploadDir .= '/' . $subDirectory;
    }
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0777, true);
    }

    $target = $uploadDir . '/' . $filename;
    if (move_uploaded_file($files[$fieldName]['tmp_name'], $target)) {
        return $subDirectory !== '' ? ($subDirectory . '/' . $filename) : $filename;
    }

    return '';
}

function ownerBuildUploadUrl(string $storedPath, string $appBase = ''): string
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

function ownerDecodeStoredList(?string $storedValue): array
{
    $storedValue = trim((string) $storedValue);
    if ($storedValue === '') {
        return [];
    }

    $decoded = json_decode($storedValue, true);
    if (is_array($decoded)) {
        return array_values(array_filter(array_map('trim', $decoded), static function ($value) {
            return $value !== '';
        }));
    }

    return array_values(array_filter(array_map('trim', explode(',', $storedValue)), static function ($value) {
        return $value !== '';
    }));
}
