CREATE DATABASE IF NOT EXISTS inventory_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE inventory_db;

DROP TABLE IF EXISTS stock_movements;
DROP TABLE IF EXISTS users;
DROP TABLE IF EXISTS products;

CREATE TABLE users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(60) NOT NULL UNIQUE,
  email VARCHAR(254) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('admin','staff') NOT NULL DEFAULT 'staff',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Default login: admin / admin123  (change it after first sign-in; see README)
INSERT INTO users (username, email, password_hash, role)
VALUES ('admin', 'admin@example.com', '$2y$10$4iCY47gny37AiapphlJdou5Ds5bgRDXHK74p.vW19uCsqukQ9DehO', 'admin');

CREATE TABLE products (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  sku VARCHAR(40) NOT NULL UNIQUE,
  name VARCHAR(150) NOT NULL,
  category VARCHAR(80) NOT NULL,
  supplier VARCHAR(120) NOT NULL,
  quantity INT UNSIGNED NOT NULL DEFAULT 0,
  reorder_level INT UNSIGNED NOT NULL DEFAULT 10,
  unit_price DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_category (category),
  INDEX idx_name (name)
) ENGINE=InnoDB;

CREATE TABLE stock_movements (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  product_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NULL,
  change_qty INT NOT NULL,
  delta INT NOT NULL,
  quantity_before INT UNSIGNED NULL,
  quantity_after INT UNSIGNED NULL,
  reason VARCHAR(120) NOT NULL,
  note VARCHAR(255) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
  INDEX idx_stock_movements_created (created_at),
  INDEX idx_stock_movements_user_created (user_id, created_at)
) ENGINE=InnoDB;

INSERT INTO products (sku, name, category, supplier, quantity, reorder_level, unit_price) VALUES
('KB-MX-001','Mechanical Keyboard','Peripherals','KeyCraft Ltd',42,10,89.99),
('MS-WL-002','Wireless Mouse','Peripherals','KeyCraft Ltd',8,12,29.50),
('MN-27-003','27" 4K Monitor','Displays','Pixelon',15,5,349.00),
('MN-24-004','24" Full HD Monitor','Displays','Pixelon',0,8,159.00),
('LP-ST-005','Laptop Stand','Accessories','DeskWorks',60,15,34.90),
('CB-UC-006','USB-C Cable 2m','Accessories','CableHub',250,40,9.99),
('HD-NC-007','Noise-Cancelling Headphones','Audio','SoundPeak',10,10,199.00),
('WC-HD-008','HD Webcam','Peripherals','LensTech',5,10,59.00),
('SP-BT-009','Bluetooth Speaker','Audio','SoundPeak',0,8,79.00),
('DK-TB-010','Thunderbolt Dock','Accessories','DeskWorks',23,6,189.00);

INSERT INTO stock_movements (product_id, change_qty, delta, reason, note, created_at) VALUES
(1,50,50,'Initial stock','Initial stock',NOW() - INTERVAL 5 DAY),(1,-8,-8,'Stock out','Stock out',NOW() - INTERVAL 3 DAY),
(2,-12,-12,'Stock out','Stock out',NOW() - INTERVAL 2 DAY),(4,-6,-6,'Stock out','Stock out',NOW() - INTERVAL 1 DAY),
(6,100,100,'Stock in','Stock in',NOW() - INTERVAL 20 HOUR),(8,-3,-3,'Stock out','Stock out',NOW() - INTERVAL 6 HOUR),
(9,-14,-14,'Stock out','Stock out',NOW() - INTERVAL 2 HOUR);
