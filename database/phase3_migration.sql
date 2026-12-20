USE sauber_digital_menu;
ALTER TABLE menu_items ADD COLUMN IF NOT EXISTS customization_json LONGTEXT NULL;
ALTER TABLE order_items ADD COLUMN IF NOT EXISTS options_json LONGTEXT NULL;
ALTER TABLE orders ADD COLUMN IF NOT EXISTS customer_ref CHAR(64) NULL,
 ADD INDEX IF NOT EXISTS idx_customer_table_history (customer_ref, table_code, created_at);
UPDATE menu_items SET customization_json = '{"enabled":true,"small_delta_cents":0,"large_delta_cents":0,"toppings":{"shot":0}}'
WHERE customization_json IS NULL AND name_en IN ('Sauber Iced Latte','Iced Americano','Khmer Iced Coffee');
UPDATE menu_items SET customization_json = '{"enabled":true,"small_delta_cents":0,"large_delta_cents":0,"toppings":{"pearls":0,"jelly":0}}'
WHERE customization_json IS NULL AND name_en IN ('Uji Matcha Latte','Honey Lemon Iced Tea');
UPDATE menu_items SET customization_json = '{}' WHERE customization_json IS NULL;
