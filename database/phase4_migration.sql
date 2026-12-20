USE sauber_digital_menu;
ALTER TABLE dining_tables ADD COLUMN IF NOT EXISTS occupied_since TIMESTAMP NULL DEFAULT NULL;
UPDATE dining_tables t
JOIN (
    SELECT table_code, MIN(created_at) AS first_activity
    FROM (
        SELECT table_code, created_at FROM orders WHERE status IN ('PENDING','PREPARING','READY','SERVED')
        UNION ALL
        SELECT table_code, created_at FROM service_alerts WHERE status='OPEN'
    ) activity GROUP BY table_code
) busy ON busy.table_code=t.table_code
SET t.occupied_since=busy.first_activity WHERE t.occupied_since IS NULL;
