USE sauber_digital_menu;
ALTER TABLE system_settings ADD COLUMN IF NOT EXISTS display_mode ENUM('default','light','dark') NOT NULL DEFAULT 'default';
