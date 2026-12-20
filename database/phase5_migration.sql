USE sauber_digital_menu;
CREATE TABLE IF NOT EXISTS payments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  receipt_code VARCHAR(40) NOT NULL UNIQUE,
  table_code VARCHAR(30) NOT NULL,
  table_name VARCHAR(80) NOT NULL,
  cashier_id INT UNSIGNED NOT NULL,
  cashier_name VARCHAR(120) NOT NULL,
  gross_cents BIGINT UNSIGNED NOT NULL,
  discount_cents BIGINT UNSIGNED NOT NULL DEFAULT 0,
  net_cents BIGINT UNSIGNED NOT NULL,
  discount_type ENUM('NONE','FIXED','PERCENT') NOT NULL DEFAULT 'NONE',
  discount_value BIGINT UNSIGNED NOT NULL DEFAULT 0,
  exchange_rate INT UNSIGNED NOT NULL,
  currency ENUM('USD','KHR') NOT NULL,
  method ENUM('CASH','KHQR') NOT NULL,
  due_minor BIGINT UNSIGNED NOT NULL,
  received_minor BIGINT UNSIGNED NOT NULL,
  change_minor BIGINT UNSIGNED NOT NULL,
  transfer_ref VARCHAR(100) NULL UNIQUE,
  request_key CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
  request_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  paid_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_payments_paid_at (paid_at),
  INDEX idx_payments_table (table_code, paid_at),
  CONSTRAINT chk_payment_total CHECK (gross_cents = net_cents + discount_cents),
  CONSTRAINT chk_payment_tender CHECK (received_minor = due_minor + change_minor)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS payment_orders (
  payment_id INT UNSIGNED NOT NULL,
  order_id INT UNSIGNED NOT NULL PRIMARY KEY,
  gross_cents BIGINT UNSIGNED NOT NULL,
  discount_cents BIGINT UNSIGNED NOT NULL DEFAULT 0,
  net_cents BIGINT UNSIGNED NOT NULL,
  CONSTRAINT fk_payment_orders_payment FOREIGN KEY (payment_id) REFERENCES payments(id) ON DELETE RESTRICT,
  CONSTRAINT fk_payment_orders_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE RESTRICT,
  CONSTRAINT chk_payment_order_total CHECK (gross_cents = net_cents + discount_cents),
  INDEX idx_payment_orders_payment (payment_id, order_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
