SET @db_name = DATABASE();

SET @sql = IF(
    EXISTS(
        SELECT 1
        FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = @db_name
          AND TABLE_NAME = 'pg_listings'
          AND COLUMN_NAME = 'latitude'
    ),
    'SELECT 1',
    'ALTER TABLE pg_listings ADD COLUMN latitude VARCHAR(50) NULL AFTER map_location'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql = IF(
    EXISTS(
        SELECT 1
        FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = @db_name
          AND TABLE_NAME = 'pg_listings'
          AND COLUMN_NAME = 'longitude'
    ),
    'SELECT 1',
    'ALTER TABLE pg_listings ADD COLUMN longitude VARCHAR(50) NULL AFTER latitude'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql = IF(
    EXISTS(
        SELECT 1
        FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = @db_name
          AND TABLE_NAME = 'pg_listings'
          AND COLUMN_NAME = 'formatted_address'
    ),
    'SELECT 1',
    'ALTER TABLE pg_listings ADD COLUMN formatted_address TEXT NULL AFTER longitude'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql = IF(
    EXISTS(
        SELECT 1
        FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = @db_name
          AND TABLE_NAME = 'pg_listings'
          AND COLUMN_NAME = 'landmark'
    ),
    'SELECT 1',
    'ALTER TABLE pg_listings ADD COLUMN landmark VARCHAR(255) NULL AFTER address'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
