-- Safe booking-system migration for PG Finder System
-- Run this on the existing pg_system database.
-- This script does NOT drop or recreate any table and does NOT delete booking data.

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET time_zone = "+00:00";

DELIMITER $$

CREATE OR REPLACE PROCEDURE migrate_safe_booking_system()
BEGIN
    DECLARE v_exists INT DEFAULT 0;
    DECLARE v_bad_room_refs INT DEFAULT 0;
    DECLARE v_bad_user_refs INT DEFAULT 0;
    DECLARE v_bad_guest_refs INT DEFAULT 0;

    SELECT COUNT(*) INTO v_exists
    FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'bookings';

    IF v_exists = 0 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Table bookings does not exist. Create the base project database first, then run this migration.';
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bookings' AND COLUMN_NAME = 'room_id'
    ) THEN
        ALTER TABLE bookings ADD COLUMN room_id INT(11) NULL AFTER id;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bookings' AND COLUMN_NAME = 'user_id'
    ) THEN
        ALTER TABLE bookings ADD COLUMN user_id INT(11) NULL AFTER room_id;
    END IF;

    IF EXISTS (
        SELECT 1 FROM information_schema.TABLES
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'guests'
    ) AND NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bookings' AND COLUMN_NAME = 'guest_id'
    ) THEN
        ALTER TABLE bookings ADD COLUMN guest_id INT(11) NULL AFTER user_id;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bookings' AND COLUMN_NAME = 'guest_name'
    ) THEN
        ALTER TABLE bookings ADD COLUMN guest_name VARCHAR(150) NULL AFTER user_id;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bookings' AND COLUMN_NAME = 'phone'
    ) THEN
        ALTER TABLE bookings ADD COLUMN phone VARCHAR(20) NULL AFTER guest_name;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bookings' AND COLUMN_NAME = 'status'
    ) THEN
        ALTER TABLE bookings
            ADD COLUMN status ENUM('Pending','Accepted','Cancelled','Confirmed','Rejected')
            NOT NULL DEFAULT 'Pending' AFTER phone;
    ELSE
        ALTER TABLE bookings
            MODIFY status ENUM('Pending','Accepted','Cancelled','Confirmed','Rejected')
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
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bookings' AND COLUMN_NAME = 'created_at'
    ) THEN
        ALTER TABLE bookings ADD COLUMN created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP AFTER `date`;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bookings' AND COLUMN_NAME = 'beds_booked'
    ) THEN
        ALTER TABLE bookings ADD COLUMN beds_booked INT NOT NULL DEFAULT 1 AFTER `date`;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bookings' AND COLUMN_NAME = 'room_id'
    ) THEN
        CREATE INDEX idx_bookings_room_id ON bookings(room_id);
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bookings' AND COLUMN_NAME = 'user_id'
    ) THEN
        CREATE INDEX idx_bookings_user_id ON bookings(user_id);
    END IF;

    IF EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bookings' AND COLUMN_NAME = 'guest_id'
    ) AND NOT EXISTS (
        SELECT 1 FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bookings' AND COLUMN_NAME = 'guest_id'
    ) THEN
        CREATE INDEX idx_bookings_guest_id ON bookings(guest_id);
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bookings' AND COLUMN_NAME = 'status'
    ) THEN
        CREATE INDEX idx_bookings_status ON bookings(status);
    END IF;

    SELECT COUNT(*) INTO v_bad_room_refs
    FROM bookings b
    LEFT JOIN rooms r ON r.id = b.room_id
    WHERE b.room_id IS NOT NULL AND r.id IS NULL;

    IF v_bad_room_refs = 0 AND NOT EXISTS (
        SELECT 1 FROM information_schema.TABLE_CONSTRAINTS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'bookings'
          AND CONSTRAINT_NAME = 'fk_booking_room'
          AND CONSTRAINT_TYPE = 'FOREIGN KEY'
    ) THEN
        ALTER TABLE bookings
            ADD CONSTRAINT fk_booking_room
            FOREIGN KEY (room_id) REFERENCES rooms(id)
            ON DELETE CASCADE
            ON UPDATE CASCADE;
    END IF;

    IF EXISTS (
        SELECT 1 FROM information_schema.TABLES
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users'
    ) THEN
        SELECT COUNT(*) INTO v_bad_user_refs
        FROM bookings b
        LEFT JOIN users u ON u.id = b.user_id
        WHERE b.user_id IS NOT NULL AND u.id IS NULL;

        IF v_bad_user_refs = 0 AND NOT EXISTS (
            SELECT 1 FROM information_schema.TABLE_CONSTRAINTS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'bookings'
              AND CONSTRAINT_NAME = 'fk_booking_user'
              AND CONSTRAINT_TYPE = 'FOREIGN KEY'
        ) THEN
            ALTER TABLE bookings
                ADD CONSTRAINT fk_booking_user
                FOREIGN KEY (user_id) REFERENCES users(id)
                ON DELETE SET NULL
                ON UPDATE CASCADE;
        END IF;
    END IF;

    IF EXISTS (
        SELECT 1 FROM information_schema.TABLES
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'guests'
    ) AND EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bookings' AND COLUMN_NAME = 'guest_id'
    ) THEN
        SELECT COUNT(*) INTO v_bad_guest_refs
        FROM bookings b
        LEFT JOIN guests g ON g.id = b.guest_id
        WHERE b.guest_id IS NOT NULL AND g.id IS NULL;

        IF v_bad_guest_refs = 0 AND NOT EXISTS (
            SELECT 1 FROM information_schema.TABLE_CONSTRAINTS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'bookings'
              AND CONSTRAINT_NAME = 'fk_booking_guest'
              AND CONSTRAINT_TYPE = 'FOREIGN KEY'
        ) THEN
            ALTER TABLE bookings
                ADD CONSTRAINT fk_booking_guest
                FOREIGN KEY (guest_id) REFERENCES guests(id)
                ON DELETE SET NULL
                ON UPDATE CASCADE;
        END IF;
    END IF;
END$$

CALL migrate_safe_booking_system()$$

-- Normalize old inventory so only Accepted/Confirmed bookings consume beds.
-- This repairs Pending bookings that may have reduced available_beds under older PHP logic.
UPDATE rooms r
LEFT JOIN (
    SELECT room_id, COALESCE(SUM(GREATEST(COALESCE(beds_booked, 1), 1)), 0) AS accepted_count
    FROM bookings
    WHERE status IN ('Accepted','Confirmed')
    GROUP BY room_id
) b ON b.room_id = r.id
SET r.available_beds = GREATEST(r.beds - COALESCE(b.accepted_count, 0), 0),
    r.status = CASE
        WHEN GREATEST(r.beds - COALESCE(b.accepted_count, 0), 0) = 0 THEN 'Full'
        ELSE 'Available'
    END$$

UPDATE pg_listings p
LEFT JOIN (
    SELECT pg_id, COALESCE(SUM(available_beds), 0) AS available_count
    FROM rooms
    GROUP BY pg_id
) r ON r.pg_id = p.id
SET p.available_beds = COALESCE(r.available_count, 0)$$

DROP TRIGGER IF EXISTS trg_booking_accept_decrease_beds$$
DROP TRIGGER IF EXISTS trg_booking_cancel_increase_beds$$
DROP TRIGGER IF EXISTS trg_booking_insert_accepted_decrease_beds$$

DELIMITER ;

-- Optional checks after running:
-- SHOW CREATE TABLE bookings;
-- SHOW TRIGGERS LIKE 'bookings';
