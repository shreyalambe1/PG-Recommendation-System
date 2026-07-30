ALTER TABLE bookings
  MODIFY status ENUM('Pending','Accepted','Rejected','Cancelled','Confirmed','pending','approved','rejected','cancelled') NOT NULL DEFAULT 'pending';

UPDATE bookings
SET status = CASE
  WHEN LOWER(COALESCE(status, '')) IN ('accepted', 'confirmed', 'approved') THEN 'approved'
  WHEN LOWER(COALESCE(status, '')) = 'rejected' THEN 'rejected'
  WHEN LOWER(COALESCE(status, '')) IN ('cancelled', 'canceled') THEN 'cancelled'
  ELSE 'pending'
END;

ALTER TABLE bookings
  MODIFY status ENUM('pending','approved','rejected','cancelled') NOT NULL DEFAULT 'pending',
  ADD COLUMN owner_status ENUM('new','seen') NOT NULL DEFAULT 'new' AFTER status,
  ADD COLUMN created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP AFTER `date`;

UPDATE bookings
SET owner_status = CASE
  WHEN LOWER(COALESCE(owner_status, '')) = 'seen' THEN 'seen'
  ELSE 'new'
END,
created_at = COALESCE(created_at, `date`, CURRENT_TIMESTAMP);

CREATE TABLE IF NOT EXISTS notifications (
  id INT AUTO_INCREMENT PRIMARY KEY,
  owner_id INT NOT NULL,
  booking_id INT NULL,
  message TEXT NOT NULL,
  is_read TINYINT(1) NOT NULL DEFAULT 0,
  status ENUM('Unread','Read') NOT NULL DEFAULT 'Unread',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_notifications_owner_status (owner_id, status),
  INDEX idx_notifications_booking_id (booking_id)
);

ALTER TABLE notifications
  ADD COLUMN booking_id INT NULL AFTER message,
  ADD COLUMN is_read TINYINT(1) NOT NULL DEFAULT 0 AFTER booking_id,
  ADD COLUMN status ENUM('Unread','Read') NOT NULL DEFAULT 'Unread' AFTER is_read,
  ADD COLUMN created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP AFTER status;

UPDATE notifications
SET is_read = CASE WHEN status = 'Read' THEN 1 ELSE 0 END;

ALTER TABLE notifications
  DROP INDEX uq_notifications_booking_id;
