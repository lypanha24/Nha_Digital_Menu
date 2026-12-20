USE sauber_digital_menu;
CREATE TABLE IF NOT EXISTS system_settings (
 id TINYINT UNSIGNED PRIMARY KEY,
 shop_name VARCHAR(120) NOT NULL DEFAULT 'Sauber Cafe & Bistro',
 phone VARCHAR(80) NOT NULL DEFAULT '',
 address VARCHAR(255) NOT NULL DEFAULT '',
 receipt_footer VARCHAR(200) NOT NULL DEFAULT 'សូមអរគុណ! Thank you!',
 exchange_rate INT UNSIGNED NULL,
 public_base_url VARCHAR(500) NOT NULL DEFAULT ''
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT IGNORE INTO system_settings (id) VALUES (1);
