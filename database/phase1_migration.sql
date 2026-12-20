USE sauber_digital_menu;
ALTER TABLE orders ADD COLUMN IF NOT EXISTS paid_at TIMESTAMP NULL DEFAULT NULL,
 ADD COLUMN IF NOT EXISTS request_key CHAR(32) NULL,
 ADD COLUMN IF NOT EXISTS request_hash CHAR(64) NULL,
 ADD UNIQUE INDEX IF NOT EXISTS uq_orders_request_key (request_key);
UPDATE orders SET paid_at = updated_at WHERE status = 'PAID' AND paid_at IS NULL;
SET @migration_sql = IF(
  EXISTS(SELECT 1 FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND CONSTRAINT_NAME = 'fk_menu_category'),
  'ALTER TABLE menu_items DROP FOREIGN KEY fk_menu_category, ADD CONSTRAINT fk_menu_category_restrict FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE RESTRICT',
  'SELECT 1'
);
PREPARE stmt FROM @migration_sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
