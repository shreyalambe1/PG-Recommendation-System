-- Safe schema update for richer PG and room forms.
-- Run on the existing pg_system database.

DELIMITER $$

CREATE OR REPLACE PROCEDURE enhance_pg_room_forms()
BEGIN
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
END$$

CALL enhance_pg_room_forms()$$
DROP PROCEDURE enhance_pg_room_forms$$

DELIMITER ;

UPDATE pg_listings
SET price = COALESCE(NULLIF(price, 0), NULLIF(price_per_bed, 0), rent, 0),
    pg_type = CASE
        WHEN LOWER(COALESCE(pg_type, '')) IN ('male', 'female', 'both') THEN CONCAT(UCASE(LEFT(pg_type, 1)), LCASE(SUBSTRING(pg_type, 2)))
        WHEN LOWER(COALESCE(gender_allowed, '')) IN ('male', 'female') THEN CONCAT(UCASE(LEFT(gender_allowed, 1)), LCASE(SUBSTRING(gender_allowed, 2)))
        ELSE 'Both'
    END,
    city = COALESCE(NULLIF(city, ''), NULLIF(location, ''), city),
    food_available = CASE
        WHEN LOWER(COALESCE(food_available, '')) IN ('yes', 'no') THEN CONCAT(UCASE(LEFT(food_available, 1)), LCASE(SUBSTRING(food_available, 2)))
        WHEN LOWER(COALESCE(facilities, '')) LIKE '%food%' THEN 'Yes'
        ELSE 'No'
    END,
    visitors_allowed = CASE
        WHEN LOWER(COALESCE(visitors_allowed, '')) IN ('yes', 'no') THEN CONCAT(UCASE(LEFT(visitors_allowed, 1)), LCASE(SUBSTRING(visitors_allowed, 2)))
        ELSE 'No'
    END;

UPDATE rooms
SET available_beds = LEAST(GREATEST(available_beds, 0), GREATEST(total_beds, 0)),
    bathroom_type = CASE
        WHEN LOWER(COALESCE(bathroom_type, '')) = 'common' THEN 'Common'
        ELSE 'Attached'
    END;
