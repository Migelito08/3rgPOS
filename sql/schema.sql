-- ============================================================
-- 3RG POS System - Clean Database Schema (MySQL / MariaDB)
-- Modules: Dashboard, Cashier, Customers/Utang, Product Inventory,
--          Stock Levels, Sales & Profit, Users/Staff, Logs, Settings
-- ============================================================

CREATE TABLE settings (
  k VARCHAR(50) PRIMARY KEY,
  v TEXT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE payment_methods (
  code VARCHAR(20) PRIMARY KEY,
  label VARCHAR(50) NOT NULL,
  requires_ref TINYINT(1) NOT NULL DEFAULT 0,
  is_credit TINYINT(1) NOT NULL DEFAULT 0,
  sort_order INT NOT NULL DEFAULT 0,
  active TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE adjustment_types (
  code VARCHAR(30) PRIMARY KEY,
  label VARCHAR(60) NOT NULL,
  allow_add TINYINT(1) NOT NULL DEFAULT 0,
  sort_order INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE customer_types (
  code VARCHAR(20) PRIMARY KEY,
  label VARCHAR(50) NOT NULL,
  sort_order INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(50) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  full_name VARCHAR(100) NOT NULL,
  role ENUM('admin','manager','cashier','inventory') NOT NULL DEFAULT 'cashier',
  pin_hash VARCHAR(255) NULL,
  active TINYINT(1) NOT NULL DEFAULT 1,
  last_login DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE categories (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL UNIQUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE products (
  id INT AUTO_INCREMENT PRIMARY KEY,
  sku VARCHAR(50) NOT NULL UNIQUE,
  barcode VARCHAR(64) NULL,
  name VARCHAR(150) NOT NULL,
  brand VARCHAR(100) NULL,
  category_id INT NULL,
  base_unit VARCHAR(30) NOT NULL DEFAULT 'piece',
  cost_price DECIMAL(12,4) NOT NULL DEFAULT 0,
  stock_qty DECIMAL(14,3) NOT NULL DEFAULT 0,
  reorder_level DECIMAL(14,3) NOT NULL DEFAULT 0,
  vat_status ENUM('vatable','exempt') NOT NULL DEFAULT 'vatable',
  is_service TINYINT(1) NOT NULL DEFAULT 0,
  active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_prod_barcode (barcode),
  INDEX idx_prod_name (name),
  CONSTRAINT fk_prod_cat FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE product_units (
  id INT AUTO_INCREMENT PRIMARY KEY,
  product_id INT NOT NULL,
  unit_name VARCHAR(30) NOT NULL,
  factor DECIMAL(12,3) NOT NULL DEFAULT 1,
  retail_price DECIMAL(12,2) NOT NULL DEFAULT 0,
  wholesale_price DECIMAL(12,2) NOT NULL DEFAULT 0,
  barcode VARCHAR(64) NULL,
  is_base TINYINT(1) NOT NULL DEFAULT 0,
  INDEX idx_unit_barcode (barcode),
  CONSTRAINT fk_unit_prod FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE customers (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(150) NOT NULL,
  type VARCHAR(20) NOT NULL DEFAULT 'individual',
  tin VARCHAR(30) NULL,
  address VARCHAR(255) NULL,
  contact_person VARCHAR(100) NULL,
  phone VARCHAR(50) NULL,
  email VARCHAR(100) NULL,
  credit_limit DECIMAL(12,2) NOT NULL DEFAULT 0,
  balance DECIMAL(12,2) NOT NULL DEFAULT 0,
  price_tier ENUM('retail','wholesale') NOT NULL DEFAULT 'retail',
  active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE sales (
  id INT AUTO_INCREMENT PRIMARY KEY,
  receipt_no VARCHAR(30) NULL UNIQUE,
  customer_id INT NULL,
  user_id INT NOT NULL,
  price_tier ENUM('retail','wholesale') NOT NULL DEFAULT 'retail',
  subtotal DECIMAL(12,2) NOT NULL DEFAULT 0,
  discount_type VARCHAR(20) NULL,
  discount_value DECIMAL(12,2) NOT NULL DEFAULT 0,
  discount_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
  discount_name VARCHAR(100) NULL,
  discount_id_no VARCHAR(50) NULL,
  vatable_sales DECIMAL(12,2) NOT NULL DEFAULT 0,
  vat_exempt_sales DECIMAL(12,2) NOT NULL DEFAULT 0,
  vat_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
  total DECIMAL(12,2) NOT NULL DEFAULT 0,
  exchange_credit DECIMAL(12,2) NOT NULL DEFAULT 0,
  exchange_return_id INT NULL,
  amount_due DECIMAL(12,2) NOT NULL DEFAULT 0,
  tendered DECIMAL(12,2) NOT NULL DEFAULT 0,
  change_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
  payment_method VARCHAR(20) NOT NULL DEFAULT 'cash',
  payment_ref VARCHAR(100) NULL,
  status ENUM('completed','voided','partial_refund','refunded') NOT NULL DEFAULT 'completed',
  notes VARCHAR(255) NULL,
  voided_by INT NULL,
  void_reason VARCHAR(255) NULL,
  voided_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_sales_date (created_at),
  INDEX idx_sales_status (status),
  INDEX idx_sales_cust (customer_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE sale_items (
  id INT AUTO_INCREMENT PRIMARY KEY,
  sale_id INT NOT NULL,
  product_id INT NULL,
  unit_id INT NULL,
  description VARCHAR(200) NOT NULL,
  unit_name VARCHAR(30) NOT NULL DEFAULT 'piece',
  qty DECIMAL(12,3) NOT NULL,
  factor DECIMAL(12,3) NOT NULL DEFAULT 1,
  unit_price DECIMAL(12,2) NOT NULL,
  line_total DECIMAL(12,2) NOT NULL,
  discount DECIMAL(12,2) NOT NULL DEFAULT 0,
  net_amount DECIMAL(12,2) NOT NULL,
  unit_cost DECIMAL(12,4) NOT NULL DEFAULT 0,
  vat_status ENUM('vatable','exempt') NOT NULL DEFAULT 'vatable',
  is_service TINYINT(1) NOT NULL DEFAULT 0,
  returned_qty DECIMAL(12,3) NOT NULL DEFAULT 0,
  INDEX idx_si_prod (product_id),
  CONSTRAINT fk_si_sale FOREIGN KEY (sale_id) REFERENCES sales(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE sale_returns (
  id INT AUTO_INCREMENT PRIMARY KEY,
  return_no VARCHAR(30) NULL UNIQUE,
  sale_id INT NOT NULL,
  type ENUM('refund','exchange') NOT NULL DEFAULT 'refund',
  refund_method VARCHAR(20) NOT NULL DEFAULT 'cash',
  amount DECIMAL(12,2) NOT NULL DEFAULT 0,
  reason VARCHAR(255) NULL,
  user_id INT NOT NULL,
  approved_by INT NOT NULL,
  credit_used_sale_id INT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_ret_date (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE sale_return_items (
  id INT AUTO_INCREMENT PRIMARY KEY,
  return_id INT NOT NULL,
  sale_item_id INT NOT NULL,
  qty DECIMAL(12,3) NOT NULL,
  amount DECIMAL(12,2) NOT NULL,
  cost DECIMAL(12,2) NOT NULL DEFAULT 0,
  restocked TINYINT(1) NOT NULL DEFAULT 1,
  CONSTRAINT fk_sri_ret FOREIGN KEY (return_id) REFERENCES sale_returns(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE customer_payments (
  id INT AUTO_INCREMENT PRIMARY KEY,
  customer_id INT NOT NULL,
  amount DECIMAL(12,2) NOT NULL,
  method VARCHAR(20) NOT NULL DEFAULT 'cash',
  reference VARCHAR(100) NULL,
  notes VARCHAR(255) NULL,
  user_id INT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_cp_cust FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE stock_movements (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  product_id INT NOT NULL,
  type VARCHAR(30) NOT NULL,
  qty DECIMAL(14,3) NOT NULL,
  balance_after DECIMAL(14,3) NOT NULL,
  cost_value DECIMAL(12,2) NOT NULL DEFAULT 0,
  ref_type VARCHAR(30) NULL,
  ref_id INT NULL,
  note VARCHAR(255) NULL,
  user_id INT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_mv_prod (product_id, created_at),
  CONSTRAINT fk_mv_prod FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE activity_logs (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NULL,
  action VARCHAR(50) NOT NULL,
  details TEXT NULL,
  ip VARCHAR(45) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_log_date (created_at),
  INDEX idx_log_action (action)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
