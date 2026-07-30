-- Owner module safe migration for existing pg_system data.
-- This script adds missing owner-side columns and recalculates inventory.
-- It does not drop tables and does not remove guest-side data.

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET time_zone = "+00:00";

DELIMITER $$

CREATE OR REPLACE PROCEDURE owner_module_safe_update()
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'rooms' AND COLUMN_NAME = 'room_no'
    ) THEN
        ALTER TABLE rooms ADD COLUMN room_no VARCHAR(50) NULL AFTER pg_id;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'rooms' AND COLUMN_NAME = 'type'
    ) THEN
        ALTER TABLE rooms ADD COLUMN type VARCHAR(50) NOT NULL DEFAULT 'Single' AFTER room_no;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'rooms' AND COLUMN_NAME = 'total_beds'
    ) THEN
        ALTER TABLE rooms ADD COLUMN total_beds INT NOT NULL DEFAULT 0 AFTER beds;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'rooms' AND COLUMN_NAME = 'available_beds'
    ) THEN
        ALTER TABLE rooms ADD COLUMN available_beds INT NOT NULL DEFAULT 0 AFTER total_beds;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'rooms' AND COLUMN_NAME = 'price'
    ) THEN
        ALTER TABLE rooms ADD COLUMN price DECIMAL(10,2) NOT NULL DEFAULT 0 AFTER available_beds;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'rooms' AND COLUMN_NAME = 'status'
    ) THEN
        ALTER TABLE rooms ADD COLUMN status VARCHAR(30) NOT NULL DEFAULT 'Available' AFTER image;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'rooms' AND COLUMN_NAME = 'bathroom_type'
    ) THEN
        ALTER TABLE rooms ADD COLUMN bathroom_type VARCHAR(20) NOT NULL DEFAULT 'Attached' AFTER status;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'rooms' AND COLUMN_NAME = 'room_facilities'
    ) THEN
        ALTER TABLE rooms ADD COLUMN room_facilities TEXT NULL AFTER bathroom_type;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pg_listings' AND COLUMN_NAME = 'contact_number'
    ) THEN
        ALTER TABLE pg_listings ADD COLUMN contact_number VARCHAR(20) NULL AFTER pg_name;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pg_listings' AND COLUMN_NAME = 'city'
    ) THEN
        ALTER TABLE pg_listings ADD COLUMN city VARCHAR(120) NULL AFTER contact_number;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pg_listings' AND COLUMN_NAME = 'area'
    ) THEN
        ALTER TABLE pg_listings ADD COLUMN area VARCHAR(120) NULL AFTER city;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pg_listings' AND COLUMN_NAME = 'landmark'
    ) THEN
        ALTER TABLE pg_listings ADD COLUMN landmark VARCHAR(255) NULL AFTER address;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pg_listings' AND COLUMN_NAME = 'price'
    ) THEN
        ALTER TABLE pg_listings ADD COLUMN price DECIMAL(10,2) NOT NULL DEFAULT 0 AFTER deposit;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pg_listings' AND COLUMN_NAME = 'pg_type'
    ) THEN
        ALTER TABLE pg_listings ADD COLUMN pg_type VARCHAR(20) NOT NULL DEFAULT 'Both' AFTER price;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pg_listings' AND COLUMN_NAME = 'food_available'
    ) THEN
        ALTER TABLE pg_listings ADD COLUMN food_available VARCHAR(10) NOT NULL DEFAULT 'No' AFTER facilities;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pg_listings' AND COLUMN_NAME = 'meal_type'
    ) THEN
        ALTER TABLE pg_listings ADD COLUMN meal_type VARCHAR(20) NULL AFTER food_available;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pg_listings' AND COLUMN_NAME = 'gate_time'
    ) THEN
        ALTER TABLE pg_listings ADD COLUMN gate_time VARCHAR(30) NULL AFTER meal_type;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pg_listings' AND COLUMN_NAME = 'visitors_allowed'
    ) THEN
        ALTER TABLE pg_listings ADD COLUMN visitors_allowed VARCHAR(10) NOT NULL DEFAULT 'No' AFTER gate_time;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bookings' AND COLUMN_NAME = 'guest_id'
    ) THEN
        ALTER TABLE bookings ADD COLUMN guest_id INT NULL AFTER user_id;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bookings' AND COLUMN_NAME = 'status'
    ) THEN
        ALTER TABLE bookings
            ADD COLUMN status ENUM('Pending','Accepted','Rejected','Cancelled','Confirmed')
            NOT NULL DEFAULT 'Pending' AFTER phone;
    ELSE
        ALTER TABLE bookings
            MODIFY status ENUM('Pending','Accepted','Rejected','Cancelled','Confirmed')
            NOT NULL DEFAULT 'Pending';
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bookings' AND COLUMN_NAME = 'date'
    ) THEN
        ALTER TABLE bookings ADD COLUMN `date` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP AFTER status;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bookings' AND COLUMN_NAME = 'check_in'
    ) THEN
        ALTER TABLE bookings ADD COLUMN check_in DATE NULL AFTER `date`;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bookings' AND COLUMN_NAME = 'check_out'
    ) THEN
        ALTER TABLE bookings ADD COLUMN check_out DATE NULL AFTER check_in;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bookings' AND COLUMN_NAME = 'beds_booked'
    ) THEN
        ALTER TABLE bookings ADD COLUMN beds_booked INT NOT NULL DEFAULT 1 AFTER check_out;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bookings' AND COLUMN_NAME = 'guests'
    ) THEN
        ALTER TABLE bookings ADD COLUMN guests INT NOT NULL DEFAULT 1 AFTER beds_booked;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bookings' AND COLUMN_NAME = 'gender'
    ) THEN
        ALTER TABLE bookings ADD COLUMN gender VARCHAR(30) NULL AFTER guests;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bookings' AND COLUMN_NAME = 'notes'
    ) THEN
        ALTER TABLE bookings ADD COLUMN notes TEXT NULL AFTER gender;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'rooms' AND INDEX_NAME = 'idx_rooms_pg_id'
    ) THEN
        ALTER TABLE rooms ADD INDEX idx_rooms_pg_id (pg_id);
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bookings' AND INDEX_NAME = 'idx_bookings_room_status'
    ) THEN
        ALTER TABLE bookings ADD INDEX idx_bookings_room_status (room_id, status);
    END IF;
END$$

CALL owner_module_safe_update()$$
DROP PROCEDURE owner_module_safe_update$$

DELIMITER ;

CREATE TABLE IF NOT EXISTS notifications (
  id INT AUTO_INCREMENT PRIMARY KEY,
  owner_id INT NOT NULL,
  message TEXT NOT NULL,
  status ENUM('Unread','Read') NOT NULL DEFAULT 'Unread',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_notifications_owner_status (owner_id, status),
  CONSTRAINT fk_notifications_owner_safe
    FOREIGN KEY (owner_id) REFERENCES owners(id)
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

DROP TRIGGER IF EXISTS trg_booking_accept_decrease_beds;
DROP TRIGGER IF EXISTS trg_booking_cancel_increase_beds;
DROP TRIGGER IF EXISTS trg_booking_insert_accepted_decrease_beds;

UPDATE rooms
SET room_no = COALESCE(NULLIF(room_no, ''), NULLIF(room_name, ''), CONCAT('Room ', id));

UPDATE rooms
SET total_beds = CASE
    WHEN total_beds > 0 THEN total_beds
    WHEN beds > 0 THEN beds
    ELSE 1
END;

UPDATE rooms
SET type = CASE
    WHEN LOWER(COALESCE(type, '')) IN ('single','double','triple','quad','sharing','dormitory') THEN CONCAT(UCASE(LEFT(type,1)), LCASE(SUBSTRING(type,2)))
    WHEN total_beds <= 1 THEN 'Single'
    WHEN total_beds = 2 THEN 'Double'
    WHEN total_beds = 3 THEN 'Triple'
    WHEN total_beds = 4 THEN 'Quad'
    ELSE 'Sharing'
END;

UPDATE rooms
SET beds = total_beds;

UPDATE rooms
SET available_beds = LEAST(GREATEST(available_beds, 0), GREATEST(total_beds, 0)),
    bathroom_type = CASE
        WHEN LOWER(COALESCE(bathroom_type, '')) = 'common' THEN 'Common'
        ELSE 'Attached'
    END;

UPDATE pg_listings
SET price = COALESCE(NULLIF(price, 0), NULLIF(price_per_bed, 0), rent, 0),
    pg_type = CASE
        WHEN LOWER(COALESCE(pg_type, '')) IN ('male', 'female', 'both') THEN CONCAT(UCASE(LEFT(pg_type,1)), LCASE(SUBSTRING(pg_type,2)))
        WHEN LOWER(COALESCE(gender_allowed, '')) IN ('male', 'female') THEN CONCAT(UCASE(LEFT(gender_allowed,1)), LCASE(SUBSTRING(gender_allowed,2)))
        ELSE 'Both'
    END,
    city = COALESCE(NULLIF(city, ''), NULLIF(location, ''), city),
    food_available = CASE
        WHEN LOWER(COALESCE(food_available, '')) IN ('yes', 'no') THEN CONCAT(UCASE(LEFT(food_available,1)), LCASE(SUBSTRING(food_available,2)))
        WHEN LOWER(COALESCE(facilities, '')) LIKE '%food%' THEN 'Yes'
        ELSE 'No'
    END,
    visitors_allowed = CASE
        WHEN LOWER(COALESCE(visitors_allowed, '')) IN ('yes', 'no') THEN CONCAT(UCASE(LEFT(visitors_allowed,1)), LCASE(SUBSTRING(visitors_allowed,2)))
        ELSE 'No'
    END;

UPDATE bookings
SET beds_booked = 1
WHERE beds_booked IS NULL OR beds_booked <= 0;

UPDATE bookings
SET guests = COALESCE(NULLIF(guests, 0), beds_booked, 1)
WHERE guests IS NULL OR guests <= 0;

UPDATE rooms r
LEFT JOIN (
    SELECT room_id, COALESCE(SUM(GREATEST(COALESCE(beds_booked, 1), 1)), 0) AS accepted_count
    FROM bookings
    WHERE status IN ('Accepted','Confirmed')
      AND (check_out IS NULL OR check_out >= CURDATE())
    GROUP BY room_id
) b ON b.room_id = r.id
SET r.available_beds = GREATEST(r.total_beds - COALESCE(b.accepted_count, 0), 0),
    r.status = CASE
        WHEN GREATEST(r.total_beds - COALESCE(b.accepted_count, 0), 0) > 0 THEN 'Available'
        ELSE 'Booked'
    END;

UPDATE pg_listings p
LEFT JOIN (
    SELECT
        pg_id,
        COUNT(*) AS total_rooms,
        COALESCE(SUM(total_beds), 0) AS total_beds,
        COALESCE(SUM(available_beds), 0) AS available_beds
    FROM rooms
    GROUP BY pg_id
) r ON r.pg_id = p.id
SET p.total_rooms = COALESCE(r.total_rooms, 0),
    p.total_beds = COALESCE(r.total_beds, 0),
    p.available_beds = COALESCE(r.available_beds, 0);
