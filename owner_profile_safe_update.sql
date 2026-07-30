-- Safe owner profile update for existing PG Finder database.
-- Run once in phpMyAdmin / MySQL. Uses ALTER TABLE only.

DELIMITER $$

CREATE OR REPLACE PROCEDURE owner_profile_safe_update()
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'owners'
          AND COLUMN_NAME = 'name'
    ) THEN
        ALTER TABLE owners ADD COLUMN name VARCHAR(150) NULL AFTER id;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'owners'
          AND COLUMN_NAME = 'phone'
    ) THEN
        ALTER TABLE owners ADD COLUMN phone VARCHAR(20) NULL AFTER name;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'owners'
          AND COLUMN_NAME = 'business_name'
    ) THEN
        ALTER TABLE owners ADD COLUMN business_name VARCHAR(150) NULL AFTER phone;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'owners'
          AND COLUMN_NAME = 'location'
    ) THEN
        ALTER TABLE owners ADD COLUMN location VARCHAR(150) NULL AFTER business_name;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'owners'
          AND COLUMN_NAME = 'profile_image'
    ) THEN
        ALTER TABLE owners ADD COLUMN profile_image VARCHAR(255) NULL AFTER location;
    END IF;
END$$

CALL owner_profile_safe_update()$$
DROP PROCEDURE owner_profile_safe_update$$

DELIMITER ;

CREATE TABLE IF NOT EXISTS notifications (
  id INT AUTO_INCREMENT PRIMARY KEY,
  owner_id INT NOT NULL,
  message TEXT NOT NULL,
  status ENUM('Unread','Read') NOT NULL DEFAULT 'Unread',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_notifications_owner_status (owner_id, status),
  CONSTRAINT fk_notifications_owner
    FOREIGN KEY (owner_id) REFERENCES owners(id)
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
