-- Back up inventory_db before running this one-time migration.
-- Adds user attribution and before/after details to existing stock history.
ALTER TABLE stock_movements
  ADD COLUMN user_id INT UNSIGNED NULL AFTER product_id,
  ADD COLUMN delta INT NULL AFTER change_qty,
  ADD COLUMN quantity_before INT UNSIGNED NULL AFTER delta,
  ADD COLUMN quantity_after INT UNSIGNED NULL AFTER quantity_before,
  ADD COLUMN note VARCHAR(255) NULL AFTER reason;

UPDATE stock_movements
SET delta = change_qty,
    note = reason;

ALTER TABLE stock_movements
  MODIFY delta INT NOT NULL,
  MODIFY note VARCHAR(255) NOT NULL,
  ADD INDEX idx_stock_movements_created (created_at),
  ADD INDEX idx_stock_movements_user_created (user_id, created_at),
  ADD CONSTRAINT fk_stock_movements_user
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL;
