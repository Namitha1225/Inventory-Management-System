CREATE DATABASE IF NOT EXISTS stockroom_ims
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE stockroom_ims;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS webhook_deliveries;
DROP TABLE IF EXISTS webhook_endpoints;
DROP TABLE IF EXISTS api_keys;
DROP TABLE IF EXISTS rma_items;
DROP TABLE IF EXISTS returns;
DROP TABLE IF EXISTS stock_transfer_items;
DROP TABLE IF EXISTS stock_transfers;
DROP TABLE IF EXISTS sales_order_allocations;
DROP TABLE IF EXISTS sales_order_items;
DROP TABLE IF EXISTS sales_orders;
DROP TABLE IF EXISTS purchase_order_items;
DROP TABLE IF EXISTS purchase_orders;
DROP TABLE IF EXISTS stock_movements;
DROP TABLE IF EXISTS inventory_stock;
DROP TABLE IF EXISTS inventory_reorder_rules;
DROP TABLE IF EXISTS product_batches;
DROP TABLE IF EXISTS products;
DROP TABLE IF EXISTS suppliers;
DROP TABLE IF EXISTS categories;
DROP TABLE IF EXISTS locations;
DROP TABLE IF EXISTS users;
DROP TABLE IF EXISTS role_permissions;
DROP TABLE IF EXISTS user_locations;
DROP TABLE IF EXISTS permissions;
DROP TABLE IF EXISTS roles;
SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE roles (
  id SMALLINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(40) NOT NULL UNIQUE,
  label VARCHAR(80) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE permissions (
  id SMALLINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(80) NOT NULL UNIQUE,
  description VARCHAR(255) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE role_permissions (
  role_id SMALLINT UNSIGNED NOT NULL,
  permission_id SMALLINT UNSIGNED NOT NULL,
  PRIMARY KEY (role_id, permission_id),
  CONSTRAINT fk_role_permissions_role FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE CASCADE,
  CONSTRAINT fk_role_permissions_permission FOREIGN KEY (permission_id) REFERENCES permissions(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE users (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  role_id SMALLINT UNSIGNED NOT NULL,
  username VARCHAR(60) NOT NULL UNIQUE,
  email VARCHAR(254) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  last_login_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_users_role FOREIGN KEY (role_id) REFERENCES roles(id),
  INDEX idx_users_active_role (is_active, role_id)
) ENGINE=InnoDB;

CREATE TABLE locations (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(30) NOT NULL UNIQUE,
  name VARCHAR(120) NOT NULL,
  type ENUM('warehouse','store','online') NOT NULL,
  address VARCHAR(255) NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE user_locations (
  user_id BIGINT UNSIGNED NOT NULL,
  location_id BIGINT UNSIGNED NOT NULL,
  is_default TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (user_id, location_id),
  CONSTRAINT fk_user_locations_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_user_locations_location FOREIGN KEY (location_id) REFERENCES locations(id) ON DELETE CASCADE,
  INDEX idx_user_locations_location (location_id, user_id)
) ENGINE=InnoDB;

CREATE TABLE categories (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL UNIQUE,
  description VARCHAR(255) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE suppliers (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(150) NOT NULL,
  email VARCHAR(254) NULL,
  phone VARCHAR(40) NULL,
  lead_time_days SMALLINT UNSIGNED NOT NULL DEFAULT 7,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_suppliers_name (name)
) ENGINE=InnoDB;

CREATE TABLE products (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  category_id BIGINT UNSIGNED NOT NULL,
  supplier_id BIGINT UNSIGNED NOT NULL,
  sku VARCHAR(64) NOT NULL UNIQUE,
  name VARCHAR(180) NOT NULL,
  description TEXT NULL,
  unit_cost DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  selling_price DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  reorder_point INT UNSIGNED NOT NULL DEFAULT 0,
  reorder_qty INT UNSIGNED NOT NULL DEFAULT 1,
  barcode VARCHAR(128) NULL UNIQUE,
  qr_code_data VARCHAR(512) NULL,
  track_serial TINYINT(1) NOT NULL DEFAULT 0,
  track_batch TINYINT(1) NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT chk_products_cost CHECK (unit_cost >= 0),
  CONSTRAINT chk_products_price CHECK (selling_price >= 0),
  CONSTRAINT fk_products_category FOREIGN KEY (category_id) REFERENCES categories(id),
  CONSTRAINT fk_products_supplier FOREIGN KEY (supplier_id) REFERENCES suppliers(id),
  INDEX idx_products_category (category_id, is_active),
  INDEX idx_products_name (name),
  INDEX idx_products_supplier (supplier_id)
) ENGINE=InnoDB;

CREATE TABLE product_batches (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  product_id BIGINT UNSIGNED NOT NULL,
  batch_number VARCHAR(80) NOT NULL,
  lot_number VARCHAR(80) NULL,
  serial_number VARCHAR(120) NULL UNIQUE,
  manufacture_date DATE NULL,
  expiry_date DATE NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_batches_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
  UNIQUE KEY uq_product_batch (product_id, batch_number),
  INDEX idx_batches_fefo (product_id, expiry_date)
) ENGINE=InnoDB;

CREATE TABLE inventory_reorder_rules (
  product_id BIGINT UNSIGNED NOT NULL,
  location_id BIGINT UNSIGNED NOT NULL,
  reorder_point INT UNSIGNED NOT NULL DEFAULT 0,
  reorder_qty INT UNSIGNED NOT NULL DEFAULT 1,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (product_id, location_id),
  CONSTRAINT fk_reorder_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
  CONSTRAINT fk_reorder_location FOREIGN KEY (location_id) REFERENCES locations(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE inventory_stock (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  product_id BIGINT UNSIGNED NOT NULL,
  location_id BIGINT UNSIGNED NOT NULL,
  batch_id BIGINT UNSIGNED NOT NULL,
  quantity_on_hand INT UNSIGNED NOT NULL DEFAULT 0,
  quantity_reserved INT UNSIGNED NOT NULL DEFAULT 0,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT chk_stock_reserved CHECK (quantity_reserved <= quantity_on_hand),
  CONSTRAINT fk_stock_product FOREIGN KEY (product_id) REFERENCES products(id),
  CONSTRAINT fk_stock_location FOREIGN KEY (location_id) REFERENCES locations(id),
  CONSTRAINT fk_stock_batch FOREIGN KEY (batch_id) REFERENCES product_batches(id),
  UNIQUE KEY uq_stock_product_location_batch (product_id, location_id, batch_id),
  INDEX idx_stock_location_product (location_id, product_id)
) ENGINE=InnoDB;

CREATE TABLE purchase_orders (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  po_number VARCHAR(40) NOT NULL UNIQUE,
  supplier_id BIGINT UNSIGNED NOT NULL,
  location_id BIGINT UNSIGNED NOT NULL,
  status ENUM('Draft','Ordered','Partially Received','Completed','Cancelled') NOT NULL DEFAULT 'Draft',
  expected_at DATE NULL,
  notes VARCHAR(500) NULL,
  created_by BIGINT UNSIGNED NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_po_supplier FOREIGN KEY (supplier_id) REFERENCES suppliers(id),
  CONSTRAINT fk_po_location FOREIGN KEY (location_id) REFERENCES locations(id),
  CONSTRAINT fk_po_user FOREIGN KEY (created_by) REFERENCES users(id),
  INDEX idx_po_status_date (status, created_at)
) ENGINE=InnoDB;

CREATE TABLE purchase_order_items (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  purchase_order_id BIGINT UNSIGNED NOT NULL,
  product_id BIGINT UNSIGNED NOT NULL,
  quantity_ordered INT UNSIGNED NOT NULL,
  quantity_received INT UNSIGNED NOT NULL DEFAULT 0,
  unit_cost DECIMAL(12,2) NOT NULL,
  CONSTRAINT chk_po_item_received CHECK (quantity_received <= quantity_ordered),
  CONSTRAINT fk_poi_order FOREIGN KEY (purchase_order_id) REFERENCES purchase_orders(id) ON DELETE CASCADE,
  CONSTRAINT fk_poi_product FOREIGN KEY (product_id) REFERENCES products(id),
  UNIQUE KEY uq_po_product (purchase_order_id, product_id)
) ENGINE=InnoDB;

CREATE TABLE sales_orders (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_number VARCHAR(40) NOT NULL UNIQUE,
  location_id BIGINT UNSIGNED NOT NULL,
  status ENUM('Pending','Confirmed','Picking','Packing','Shipped','Delivered','Returned','Cancelled') NOT NULL DEFAULT 'Pending',
  sales_channel VARCHAR(60) NOT NULL DEFAULT 'POS',
  customer_name VARCHAR(150) NULL,
  external_reference VARCHAR(120) NULL,
  placed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  shipped_at DATETIME NULL,
  created_by BIGINT UNSIGNED NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_so_location FOREIGN KEY (location_id) REFERENCES locations(id),
  CONSTRAINT fk_so_user FOREIGN KEY (created_by) REFERENCES users(id),
  UNIQUE KEY uq_sales_channel_external_ref (sales_channel, external_reference),
  INDEX idx_so_status_date (status, placed_at),
  INDEX idx_so_channel (sales_channel)
) ENGINE=InnoDB;

CREATE TABLE sales_order_items (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  sales_order_id BIGINT UNSIGNED NOT NULL,
  product_id BIGINT UNSIGNED NOT NULL,
  quantity INT UNSIGNED NOT NULL,
  picked_quantity INT UNSIGNED NOT NULL DEFAULT 0,
  unit_price DECIMAL(12,2) NOT NULL,
  unit_cost DECIMAL(12,2) NOT NULL,
  CONSTRAINT chk_soi_picked CHECK (picked_quantity <= quantity),
  CONSTRAINT fk_soi_order FOREIGN KEY (sales_order_id) REFERENCES sales_orders(id) ON DELETE CASCADE,
  CONSTRAINT fk_soi_product FOREIGN KEY (product_id) REFERENCES products(id),
  UNIQUE KEY uq_so_product (sales_order_id, product_id)
) ENGINE=InnoDB;

CREATE TABLE sales_order_allocations (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  sales_order_item_id BIGINT UNSIGNED NOT NULL,
  stock_id BIGINT UNSIGNED NOT NULL,
  quantity INT UNSIGNED NOT NULL,
  CONSTRAINT fk_allocation_item FOREIGN KEY (sales_order_item_id) REFERENCES sales_order_items(id) ON DELETE CASCADE,
  CONSTRAINT fk_allocation_stock FOREIGN KEY (stock_id) REFERENCES inventory_stock(id),
  UNIQUE KEY uq_allocation_item_stock (sales_order_item_id, stock_id)
) ENGINE=InnoDB;

CREATE TABLE stock_transfers (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  transfer_number VARCHAR(40) NOT NULL UNIQUE,
  source_location_id BIGINT UNSIGNED NOT NULL,
  destination_location_id BIGINT UNSIGNED NOT NULL,
  status ENUM('Requested','In Transit','Received','Cancelled') NOT NULL DEFAULT 'Requested',
  notes VARCHAR(500) NULL,
  requested_by BIGINT UNSIGNED NOT NULL,
  dispatched_at DATETIME NULL,
  received_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT chk_transfer_locations CHECK (source_location_id <> destination_location_id),
  CONSTRAINT fk_transfer_source FOREIGN KEY (source_location_id) REFERENCES locations(id),
  CONSTRAINT fk_transfer_destination FOREIGN KEY (destination_location_id) REFERENCES locations(id),
  CONSTRAINT fk_transfer_user FOREIGN KEY (requested_by) REFERENCES users(id),
  INDEX idx_transfer_status (status, created_at)
) ENGINE=InnoDB;

CREATE TABLE stock_transfer_items (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  transfer_id BIGINT UNSIGNED NOT NULL,
  product_id BIGINT UNSIGNED NOT NULL,
  batch_id BIGINT UNSIGNED NOT NULL,
  quantity INT UNSIGNED NOT NULL,
  received_quantity INT UNSIGNED NOT NULL DEFAULT 0,
  CONSTRAINT chk_transfer_received CHECK (received_quantity <= quantity),
  CONSTRAINT fk_transfer_item_transfer FOREIGN KEY (transfer_id) REFERENCES stock_transfers(id) ON DELETE CASCADE,
  CONSTRAINT fk_transfer_item_product FOREIGN KEY (product_id) REFERENCES products(id),
  CONSTRAINT fk_transfer_item_batch FOREIGN KEY (batch_id) REFERENCES product_batches(id),
  UNIQUE KEY uq_transfer_product_batch (transfer_id, product_id, batch_id)
) ENGINE=InnoDB;

CREATE TABLE returns (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  rma_number VARCHAR(40) NOT NULL UNIQUE,
  sales_order_id BIGINT UNSIGNED NOT NULL,
  location_id BIGINT UNSIGNED NOT NULL,
  status ENUM('Received','Inspected','Completed') NOT NULL DEFAULT 'Received',
  created_by BIGINT UNSIGNED NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_return_order FOREIGN KEY (sales_order_id) REFERENCES sales_orders(id),
  CONSTRAINT fk_return_location FOREIGN KEY (location_id) REFERENCES locations(id),
  CONSTRAINT fk_return_user FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE rma_items (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  return_id BIGINT UNSIGNED NOT NULL,
  sales_order_item_id BIGINT UNSIGNED NOT NULL,
  batch_id BIGINT UNSIGNED NOT NULL,
  quantity INT UNSIGNED NOT NULL,
  inspection ENUM('RESTOCKABLE','DAMAGED') NOT NULL,
  note VARCHAR(255) NULL,
  CONSTRAINT fk_rma_return FOREIGN KEY (return_id) REFERENCES returns(id) ON DELETE CASCADE,
  CONSTRAINT fk_rma_order_item FOREIGN KEY (sales_order_item_id) REFERENCES sales_order_items(id),
  CONSTRAINT fk_rma_batch FOREIGN KEY (batch_id) REFERENCES product_batches(id)
) ENGINE=InnoDB;

CREATE TABLE stock_movements (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  product_id BIGINT UNSIGNED NOT NULL,
  location_id BIGINT UNSIGNED NOT NULL,
  batch_id BIGINT UNSIGNED NOT NULL,
  user_id BIGINT UNSIGNED NULL,
  type ENUM('RECEIVE','SALE','TRANSFER_IN','TRANSFER_OUT','RETURN','ADJUSTMENT','PRODUCTION') NOT NULL,
  reference_type VARCHAR(40) NULL,
  reference_id BIGINT UNSIGNED NULL,
  quantity_change INT NOT NULL,
  quantity_before INT UNSIGNED NULL,
  quantity_after INT UNSIGNED NULL,
  note VARCHAR(255) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_movement_product FOREIGN KEY (product_id) REFERENCES products(id),
  CONSTRAINT fk_movement_location FOREIGN KEY (location_id) REFERENCES locations(id),
  CONSTRAINT fk_movement_batch FOREIGN KEY (batch_id) REFERENCES product_batches(id),
  CONSTRAINT fk_movement_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
  INDEX idx_movement_product_date (product_id, created_at),
  INDEX idx_movement_location_date (location_id, created_at),
  INDEX idx_movement_type_date (type, created_at),
  INDEX idx_movement_reference (reference_type, reference_id)
) ENGINE=InnoDB;

CREATE TABLE api_keys (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  key_hash CHAR(64) NOT NULL UNIQUE,
  location_id BIGINT UNSIGNED NULL,
  created_by BIGINT UNSIGNED NOT NULL,
  last_used_at DATETIME NULL,
  expires_at DATETIME NULL,
  revoked_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_api_key_location FOREIGN KEY (location_id) REFERENCES locations(id) ON DELETE SET NULL,
  CONSTRAINT fk_api_key_user FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE webhook_endpoints (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  url VARCHAR(500) NOT NULL,
  secret VARCHAR(128) NOT NULL,
  events JSON NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_by BIGINT UNSIGNED NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_webhook_user FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE webhook_deliveries (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  endpoint_id BIGINT UNSIGNED NOT NULL,
  event_name VARCHAR(100) NOT NULL,
  payload JSON NOT NULL,
  response_code SMALLINT UNSIGNED NULL,
  attempt_count SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  delivered_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_webhook_delivery_endpoint FOREIGN KEY (endpoint_id) REFERENCES webhook_endpoints(id) ON DELETE CASCADE,
  INDEX idx_webhook_delivery_endpoint_date (endpoint_id, created_at)
) ENGINE=InnoDB;

DELIMITER //
CREATE TRIGGER stock_movements_no_update
BEFORE UPDATE ON stock_movements FOR EACH ROW
BEGIN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Stock movement ledger is immutable';
END//
CREATE TRIGGER stock_movements_no_delete
BEFORE DELETE ON stock_movements FOR EACH ROW
BEGIN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Stock movement ledger is immutable';
END//
DELIMITER ;

INSERT INTO roles (id, name, label) VALUES
(1,'admin','Administrator'),
(2,'warehouse_manager','Inventory Manager'),
(3,'store_clerk','Staff');

INSERT INTO permissions (id, name, description) VALUES
(1,'dashboard.view','View operational dashboard'),
(2,'inventory.view','View stock across assigned locations'),
(3,'inventory.adjust','Adjust stock and receive purchase orders'),
(4,'products.manage','Create and edit products'),
(5,'orders.manage','Manage sales and purchase orders'),
(6,'transfers.manage','Request, dispatch and receive transfers'),
(7,'reports.view','View analytics and export reports'),
(8,'users.manage','Manage users and API integrations');

INSERT INTO role_permissions (role_id, permission_id) VALUES
(1,1),(1,2),(1,3),(1,4),(1,5),(1,6),(1,7),(1,8),
(2,1),(2,2),(2,3),(2,4),(2,5),(2,6),(2,7),
(3,1),(3,2),(3,5);

-- Development bootstrap credentials: admin@inventory.io / Admin@123. Change before deployment.
INSERT INTO users (id, role_id, username, email, password_hash) VALUES
(1,1,'admin','admin@inventory.io','$2y$12$dtGbL..Nl9vC091eTfotoetATh1msXcboZWNPp3owTgv45jQVZJp2'),
(2,2,'warehouse','warehouse@stockroom.local','$2y$10$4iCY47gny37AiapphlJdou5Ds5bgRDXHK74p.vW19uCsqukQ9DehO'),
(3,3,'clerk','clerk@stockroom.local','$2y$10$4iCY47gny37AiapphlJdou5Ds5bgRDXHK74p.vW19uCsqukQ9DehO');

INSERT INTO locations (id, code, name, type, address) VALUES
(1,'WH-NORTH','North Distribution Warehouse','warehouse','12 North Industrial Way'),
(2,'STORE-DT','Downtown Retail Store','store','45 Market Street'),
(3,'ONLINE','Online Sales Channel','online','Virtual inventory location');

INSERT INTO user_locations (user_id, location_id, is_default) VALUES
(1,1,1),(1,2,0),(1,3,0),
(2,1,1),(2,2,0),
(3,2,1);

INSERT INTO categories (id, name, description) VALUES
(1,'Displays','Monitors and display accessories'),
(2,'Peripherals','Computer input and camera devices'),
(3,'Accessories','Cables, stands and docks'),
(4,'Audio','Headphones and speakers');

INSERT INTO suppliers (id, name, email, phone, lead_time_days) VALUES
(1,'Pixelon','orders@pixelon.example','+1-555-0101',8),
(2,'KeyCraft Ltd','supply@keycraft.example','+1-555-0102',6),
(3,'DeskWorks','orders@deskworks.example','+1-555-0103',10),
(4,'CableHub','sales@cablehub.example','+1-555-0104',5),
(5,'SoundPeak','supply@soundpeak.example','+1-555-0105',12);

INSERT INTO products
(id, category_id, supplier_id, sku, name, description, unit_cost, selling_price, reorder_point, reorder_qty, barcode, qr_code_data, track_serial, track_batch)
VALUES
(1,2,2,'KB-MX-001','Mechanical Keyboard','Hot-swappable mechanical keyboard',48.00,89.99,10,30,'100000000001','stockroom:product:1',0,1),
(2,2,2,'MS-WL-002','Wireless Mouse','Wireless ergonomic mouse',14.00,29.50,12,40,'100000000002','stockroom:product:2',0,0),
(3,1,1,'MN-27-003','27" 4K Monitor','27-inch UHD display',225.00,349.00,5,12,'100000000003','stockroom:product:3',1,1),
(4,1,1,'MN-24-004','24" Full HD Monitor','24-inch Full HD display',98.00,159.00,8,15,'100000000004','stockroom:product:4',1,1),
(5,3,3,'LP-ST-005','Laptop Stand','Adjustable aluminum laptop stand',18.00,34.90,15,50,'100000000005','stockroom:product:5',0,0),
(6,3,4,'CB-UC-006','USB-C Cable 2m','USB-C cable, two meters',4.00,9.99,40,120,'100000000006','stockroom:product:6',0,1),
(7,4,5,'HD-NC-007','Noise-Cancelling Headphones','Over-ear active noise cancellation',112.00,199.00,10,24,'100000000007','stockroom:product:7',0,1),
(8,2,2,'WC-HD-008','HD Webcam','1080p USB webcam',28.00,59.00,10,24,'100000000008','stockroom:product:8',0,0),
(9,4,5,'SP-BT-009','Bluetooth Speaker','Portable Bluetooth speaker',35.00,79.00,8,20,'100000000009','stockroom:product:9',0,1),
(10,3,3,'DK-TB-010','Thunderbolt Dock','Thunderbolt docking station',118.00,189.00,6,12,'100000000010','stockroom:product:10',0,0);

INSERT INTO product_batches
(id, product_id, batch_number, lot_number, serial_number, manufacture_date, expiry_date)
VALUES
(1,1,'KB-LOT-2026-01','LOT-KB-01',NULL,'2026-01-05',NULL),
(2,2,'MOUSE-UNTRACKED','MOUSE-STD',NULL,NULL,NULL),
(3,3,'MN27-SERIAL-001','PIX-27-01','MN27-DEMO-001','2026-02-01',NULL),
(4,4,'MN24-SERIAL-001','PIX-24-01','MN24-DEMO-001','2026-01-15',NULL),
(5,5,'STAND-UNTRACKED','STAND-STD',NULL,NULL,NULL),
(6,6,'CB-LOT-2026-02','LOT-CB-02',NULL,'2026-03-01','2029-03-01'),
(7,7,'HP-LOT-2026-01','LOT-HP-01',NULL,'2026-01-01',NULL),
(8,8,'WEBCAM-UNTRACKED','WEBCAM-STD',NULL,NULL,NULL),
(9,9,'SPK-LOT-2026-01','LOT-SP-01',NULL,'2026-01-20',NULL),
(10,10,'DOCK-UNTRACKED','DOCK-STD',NULL,NULL,NULL);

INSERT INTO inventory_reorder_rules (product_id, location_id, reorder_point, reorder_qty)
SELECT p.id, l.id,
       CASE WHEN l.id = 1 THEN p.reorder_point ELSE GREATEST(1, p.reorder_point DIV 2) END,
       CASE WHEN l.id = 1 THEN p.reorder_qty ELSE GREATEST(2, p.reorder_qty DIV 2) END
FROM products p CROSS JOIN locations l;

INSERT INTO inventory_stock (product_id, location_id, batch_id, quantity_on_hand, quantity_reserved) VALUES
(1,1,1,32,0),(1,2,1,10,0),(1,3,1,0,0),
(2,1,2,8,0),(2,2,2,4,0),(2,3,2,0,0),
(3,1,3,10,0),(3,2,3,4,0),(3,3,3,0,0),
(4,1,4,3,0),(4,2,4,2,0),(4,3,4,0,0),
(5,1,5,40,0),(5,2,5,15,0),(5,3,5,0,0),
(6,1,6,150,0),(6,2,6,70,0),(6,3,6,0,0),
(7,1,7,8,0),(7,2,7,2,0),(7,3,7,0,0),
(8,1,8,6,0),(8,2,8,3,0),(8,3,8,0,0),
(9,1,9,12,0),(9,2,9,5,0),(9,3,9,0,0),
(10,1,10,18,0),(10,2,10,5,0),(10,3,10,0,0);

INSERT INTO stock_movements (product_id, location_id, batch_id, user_id, type, reference_type, reference_id, quantity_change, quantity_before, quantity_after, note) VALUES
(1,1,1,1,'RECEIVE','SEED',1,32,0,32,'Initial sample stock'),
(1,2,1,1,'RECEIVE','SEED',2,10,0,10,'Initial sample stock'),
(2,1,2,1,'RECEIVE','SEED',3,8,0,8,'Initial sample stock'),
(2,2,2,1,'RECEIVE','SEED',4,4,0,4,'Initial sample stock'),
(3,1,3,1,'RECEIVE','SEED',5,10,0,10,'Initial sample stock'),
(3,2,3,1,'RECEIVE','SEED',6,4,0,4,'Initial sample stock'),
(4,1,4,1,'RECEIVE','SEED',7,3,0,3,'Initial sample stock'),
(4,2,4,1,'RECEIVE','SEED',8,2,0,2,'Initial sample stock'),
(5,1,5,1,'RECEIVE','SEED',9,40,0,40,'Initial sample stock'),
(5,2,5,1,'RECEIVE','SEED',10,15,0,15,'Initial sample stock'),
(6,1,6,1,'RECEIVE','SEED',11,150,0,150,'Initial sample stock'),
(6,2,6,1,'RECEIVE','SEED',12,70,0,70,'Initial sample stock'),
(7,1,7,1,'RECEIVE','SEED',13,8,0,8,'Initial sample stock'),
(7,2,7,1,'RECEIVE','SEED',14,2,0,2,'Initial sample stock'),
(8,1,8,1,'RECEIVE','SEED',15,6,0,6,'Initial sample stock'),
(8,2,8,1,'RECEIVE','SEED',16,3,0,3,'Initial sample stock'),
(9,1,9,1,'RECEIVE','SEED',17,12,0,12,'Initial sample stock'),
(9,2,9,1,'RECEIVE','SEED',18,5,0,5,'Initial sample stock'),
(10,1,10,1,'RECEIVE','SEED',19,18,0,18,'Initial sample stock'),
(10,2,10,1,'RECEIVE','SEED',20,5,0,5,'Initial sample stock');
