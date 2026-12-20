USE sauber_digital_menu;
ALTER TABLE system_settings ADD COLUMN IF NOT EXISTS logo_path VARCHAR(255) NULL, ADD COLUMN IF NOT EXISTS logo_mime VARCHAR(20) NULL;
