-- SQL to add triggers for automatic available_beds management
-- Run this in your MySQL database to ensure integration between owner and guest modules

-- Trigger for rooms table: set available_beds = beds on insert if not provided
CREATE TRIGGER IF NOT EXISTS set_available_beds_on_room_insert
BEFORE INSERT ON rooms
FOR EACH ROW
BEGIN
    IF NEW.available_beds IS NULL THEN
        SET NEW.available_beds = NEW.beds;
    END IF;
END;

-- Trigger for rooms table: update available_beds on update if beds changed
CREATE TRIGGER IF NOT EXISTS update_available_beds_on_room_update
BEFORE UPDATE ON rooms
FOR EACH ROW
BEGIN
    IF NEW.beds != OLD.beds AND NEW.available_beds = OLD.available_beds THEN
        -- If beds increased, add the difference to available_beds
        -- If beds decreased, subtract from available_beds but not below 0
        SET NEW.available_beds = GREATEST(NEW.available_beds + (NEW.beds - OLD.beds), 0);
    END IF;
END;