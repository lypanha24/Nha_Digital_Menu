USE sauber_digital_menu;
ALTER TABLE system_settings ADD COLUMN IF NOT EXISTS theme_color CHAR(7) NULL;
