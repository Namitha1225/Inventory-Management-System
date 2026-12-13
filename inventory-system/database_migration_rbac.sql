-- Back up inventory_db before running this one-time migration.
-- Existing accounts retain their previous full access as administrators.
ALTER TABLE users
  ADD COLUMN email VARCHAR(254) NULL AFTER username,
  ADD COLUMN role ENUM('admin','staff') NOT NULL DEFAULT 'staff' AFTER password_hash;

UPDATE users
SET email = CONCAT('legacy-', id, '@example.invalid'),
    role = 'admin';

ALTER TABLE users
  MODIFY email VARCHAR(254) NOT NULL,
  ADD UNIQUE KEY uq_users_email (email);
