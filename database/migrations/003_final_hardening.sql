CREATE TABLE IF NOT EXISTS app_migrations (
    version INT PRIMARY KEY
) ENGINE=InnoDB;

DROP PROCEDURE IF EXISTS add_pending_order_index;
DELIMITER $$
CREATE PROCEDURE add_pending_order_index()
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND INDEX_NAME = 'idx_orders_pending'
    ) THEN
        ALTER TABLE orders ADD INDEX idx_orders_pending (status, created_at, id);
    END IF;
END$$
DELIMITER ;
CALL add_pending_order_index();
DROP PROCEDURE add_pending_order_index;

START TRANSACTION;
INSERT IGNORE INTO app_migrations (version) VALUES (3);
SET @quarantine_seed_accounts = ROW_COUNT();

-- Fingerprints identify the former seed accounts after a password rehash.
UPDATE users
SET status = 'suspended', password = '', password_changed_at = NOW(), session_version = session_version + 1
WHERE @quarantine_seed_accounts = 1 AND SHA2(LOWER(email), 256) IN (
    'bbc9d596618cae4b1781a93a415790be7fe745b37b7ab6aa1ae31ea96eaf6469',
    '8be3ade170ef7e1aa3ad8dbb4eac4102d1f9a1b49ecfbfd455e321616c02c907',
    '5e8df78bc50b69ebec20b22198989fe594ac1055513a1459ba498f505dddd69c'
);
DELETE pr FROM password_resets pr JOIN users u ON u.id = pr.user_id
WHERE @quarantine_seed_accounts = 1 AND u.status = 'suspended' AND u.password = '';
COMMIT;
