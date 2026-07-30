ALTER TABLE bookings
    MODIFY status ENUM(
        'Pending',
        'Accepted',
        'Agreement_Pending',
        'Agreement_Submitted',
        'Verified',
        'Confirmed',
        'Rejected',
        'Cancelled'
    ) NOT NULL DEFAULT 'Pending',
    MODIFY agreement_status ENUM('None', 'Generated', 'Submitted', 'Approved') NOT NULL DEFAULT 'None',
    ADD COLUMN IF NOT EXISTS user_id INT NULL AFTER room_id,
    ADD COLUMN IF NOT EXISTS guest_id INT NULL AFTER user_id,
    ADD COLUMN IF NOT EXISTS agreement_file VARCHAR(255) NULL AFTER agreement,
    ADD COLUMN IF NOT EXISTS guest_photo VARCHAR(255) NULL AFTER agreement_file,
    ADD COLUMN IF NOT EXISTS agreement_generated_at DATETIME NULL AFTER guest_photo,
    ADD COLUMN IF NOT EXISTS agreement_uploaded_at DATETIME NULL AFTER agreement_generated_at,
    ADD COLUMN IF NOT EXISTS owner_message TEXT NULL AFTER agreement_file,
    ADD COLUMN IF NOT EXISTS guest_message TEXT NULL AFTER owner_message;

UPDATE bookings
SET status = CASE
    WHEN LOWER(COALESCE(status, '')) = 'confirmed' THEN 'Confirmed'
    WHEN LOWER(COALESCE(status, '')) = 'verified' THEN 'Verified'
    WHEN LOWER(COALESCE(status, '')) = 'agreement_submitted' THEN 'Agreement_Submitted'
    WHEN LOWER(COALESCE(status, '')) IN ('agreement_pending', 'approved') THEN 'Agreement_Pending'
    WHEN LOWER(COALESCE(status, '')) = 'accepted' THEN 'Accepted'
    WHEN LOWER(COALESCE(status, '')) = 'rejected' THEN 'Rejected'
    WHEN LOWER(COALESCE(status, '')) IN ('cancelled', 'canceled') THEN 'Cancelled'
    ELSE 'Pending'
END,
agreement_status = CASE
    WHEN LOWER(COALESCE(agreement_status, '')) = 'approved' THEN 'Approved'
    WHEN LOWER(COALESCE(agreement_status, '')) IN ('submitted', 'accepted') THEN 'Submitted'
    WHEN LOWER(COALESCE(agreement_status, '')) IN ('generated', 'uploaded') THEN 'Generated'
    ELSE 'None'
END;
