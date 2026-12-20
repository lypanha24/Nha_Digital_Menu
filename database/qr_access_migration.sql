USE sauber_digital_menu;
ALTER TABLE dining_tables
  ADD COLUMN IF NOT EXISTS qr_token CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
  ADD COLUMN IF NOT EXISTS qr_session_version INT UNSIGNED NOT NULL DEFAULT 1,
  ADD UNIQUE INDEX IF NOT EXISTS uq_table_qr_token (qr_token);
-- Existing QR tokens are generated cryptographically by PHP in Table & QR management.
