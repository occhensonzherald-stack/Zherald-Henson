-- QUADRO HUB upgrade script (MySQL / MariaDB).
-- Upgrades an existing database in place WITHOUT deleting data. Safe to run again: every step checks first.
-- Run it in phpMyAdmin (select your database > SQL) or: mysql -u root washhub_db < database/migrations/update_multi_vehicle.sql
-- The app also runs this exact file automatically on the first page load (App\Database\SchemaMigrator),
-- so this file and the PHP code cannot drift apart. Passwords are upgraded to password_hash() by the app
-- (or by: php database/scripts/hash_passwords.php) because SQL cannot create PHP password hashes.
--
-- What it does, in order:
--   1. makes sure transactions has its summary columns
--   2. creates transaction_vehicles (one row per vehicle in a transaction)
--   3. links transaction_items.vehicle_id to it
--   4. backfills a vehicle row for every older transaction, and links every old item line
--   5. ONLY if steps 2-4 are complete: removes the obsolete customers.vehicle_type / vehicle_size columns
--   6. adds services.service_key, indexes and the activity_logs foreign key

-- 1. Transaction summary columns (older databases may lack them) --------------------------------
SET @s := (SELECT IF(COUNT(*) = 0, 'ALTER TABLE transactions ADD COLUMN wash_package VARCHAR(10) NULL', 'DO 0') FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'transactions' AND COLUMN_NAME = 'wash_package');
PREPARE st FROM @s;
EXECUTE st;
DEALLOCATE PREPARE st;
SET @s := (SELECT IF(COUNT(*) = 0, 'ALTER TABLE transactions ADD COLUMN motorcycle_class VARCHAR(20) NULL', 'DO 0') FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'transactions' AND COLUMN_NAME = 'motorcycle_class');
PREPARE st FROM @s;
EXECUTE st;
DEALLOCATE PREPARE st;
SET @s := (SELECT IF(COUNT(*) = 0, 'ALTER TABLE transactions ADD COLUMN base_price DECIMAL(10,2) NULL', 'DO 0') FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'transactions' AND COLUMN_NAME = 'base_price');
PREPARE st FROM @s;
EXECUTE st;
DEALLOCATE PREPARE st;
SET @s := (SELECT IF(COUNT(*) = 0, 'ALTER TABLE transactions ADD COLUMN est_minutes INT NULL', 'DO 0') FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'transactions' AND COLUMN_NAME = 'est_minutes');
PREPARE st FROM @s;
EXECUTE st;
DEALLOCATE PREPARE st;
SET @s := (SELECT IF(COUNT(*) = 0, 'ALTER TABLE transactions ADD COLUMN est_completion DATETIME NULL', 'DO 0') FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'transactions' AND COLUMN_NAME = 'est_completion');
PREPARE st FROM @s;
EXECUTE st;
DEALLOCATE PREPARE st;

-- 2. One row per vehicle in a transaction ----------------------------------------------------------
CREATE TABLE IF NOT EXISTS transaction_vehicles (
    id               INT AUTO_INCREMENT PRIMARY KEY,
    transaction_id   INT NOT NULL,
    vehicle_type     VARCHAR(20) NOT NULL,
    vehicle_size     VARCHAR(20) NOT NULL,
    motorcycle_class VARCHAR(20) NULL,
    wash_package     VARCHAR(10) NOT NULL,
    base_price       DECIMAL(10,2) NOT NULL,
    est_minutes      INT NOT NULL DEFAULT 0,
    subtotal         DECIMAL(10,2) NOT NULL DEFAULT 0,
    CONSTRAINT fk_tv_txn FOREIGN KEY (transaction_id) REFERENCES transactions(id) ON DELETE CASCADE,
    INDEX idx_tv_txn (transaction_id)
) ENGINE=InnoDB;

-- 3. Link every service line to its vehicle ---------------------------------------------------------
SET @s := (SELECT IF(COUNT(*) = 0, 'ALTER TABLE transaction_items ADD COLUMN vehicle_id INT NULL AFTER transaction_id', 'DO 0') FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'transaction_items' AND COLUMN_NAME = 'vehicle_id');
PREPARE st FROM @s;
EXECUTE st;
DEALLOCATE PREPARE st;
SET @s := (SELECT IF(COUNT(*) = 0, 'ALTER TABLE transaction_items ADD CONSTRAINT fk_items_vehicle FOREIGN KEY (vehicle_id) REFERENCES transaction_vehicles(id) ON DELETE CASCADE', 'DO 0') FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'transaction_items' AND COLUMN_NAME = 'vehicle_id' AND REFERENCED_TABLE_NAME = 'transaction_vehicles');
PREPARE st FROM @s;
EXECUTE st;
DEALLOCATE PREPARE st;

-- 4. Backfill older transactions (one vehicle each) --------------------------------------------------
-- The old customer vehicle columns are needed only for this step. If they are already gone they are
-- re-added empty (and dropped again in step 5), so this script works on every older layout.
SET @s := (SELECT IF(COUNT(*) = 0, 'ALTER TABLE customers ADD COLUMN vehicle_type VARCHAR(20) NOT NULL DEFAULT ''Sedan''', 'DO 0') FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'customers' AND COLUMN_NAME = 'vehicle_type');
PREPARE st FROM @s;
EXECUTE st;
DEALLOCATE PREPARE st;
SET @s := (SELECT IF(COUNT(*) = 0, 'ALTER TABLE customers ADD COLUMN vehicle_size VARCHAR(20) NOT NULL DEFAULT ''Medium''', 'DO 0') FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'customers' AND COLUMN_NAME = 'vehicle_size');
PREPARE st FROM @s;
EXECUTE st;
DEALLOCATE PREPARE st;
-- The real vehicle is recovered from the package line, e.g. 'Basic Wash - Motorcycle Standard (Motorcycle)'
-- or 'Premium Wash - SUV (Large)', so older transactions show the vehicle that was actually washed
-- (not the customer's latest one). Falls back to the customer's stored vehicle if there is no package line.
INSERT INTO transaction_vehicles
       (transaction_id, vehicle_type, vehicle_size, motorcycle_class, wash_package, base_price, est_minutes, subtotal)
SELECT t.id,
       COALESCE(IF(p.type_part LIKE 'Motorcycle%', 'Motorcycle', p.type_part), c.vehicle_type),
       COALESCE(p.size_part, c.vehicle_size),
       COALESCE(t.motorcycle_class, IF(p.type_part LIKE 'Motorcycle %', SUBSTRING(p.type_part, 12), NULL)),
       COALESCE(t.wash_package, IF(p.pkg_name LIKE 'Premium%', 'Premium', 'Basic')),
       COALESCE(t.base_price, 0),
       COALESCE(t.est_minutes, 0),
       t.total
  FROM transactions t
  JOIN customers c ON c.id = t.customer_id
  LEFT JOIN (SELECT i.transaction_id,
                    MIN(i.service_name) AS pkg_name,
                    SUBSTRING_INDEX(SUBSTRING_INDEX(MIN(i.service_name), ' - ', -1), ' (', 1) AS type_part,
                    SUBSTRING_INDEX(SUBSTRING_INDEX(MIN(i.service_name), ' (', -1), ')', 1)   AS size_part
               FROM transaction_items i
              WHERE i.service_name LIKE 'Basic Wash - %' OR i.service_name LIKE 'Premium Wash - %'
              GROUP BY i.transaction_id) p ON p.transaction_id = t.id
 WHERE NOT EXISTS (SELECT 1 FROM transaction_vehicles v WHERE v.transaction_id = t.id);
UPDATE transaction_items i
   SET i.vehicle_id = (SELECT MIN(v.id) FROM transaction_vehicles v WHERE v.transaction_id = i.transaction_id)
 WHERE i.vehicle_id IS NULL;

-- 5. Remove obsolete customer vehicle columns, only after the migration above is complete -------------
SET @safe := (SELECT (SELECT COUNT(*) FROM transactions t WHERE NOT EXISTS (SELECT 1 FROM transaction_vehicles v WHERE v.transaction_id = t.id)) + (SELECT COUNT(*) FROM transaction_items WHERE vehicle_id IS NULL));
SET @s := (SELECT IF(COUNT(*) = 0 AND @safe = 0, 'ALTER TABLE transaction_items MODIFY vehicle_id INT NOT NULL', 'DO 0') FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'transaction_items' AND COLUMN_NAME = 'vehicle_id' AND IS_NULLABLE = 'NO');
PREPARE st FROM @s;
EXECUTE st;
DEALLOCATE PREPARE st;
SET @s := (SELECT IF(COUNT(*) > 0, 'ALTER TABLE customers DROP INDEX uq_plate', 'DO 0') FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'customers' AND INDEX_NAME = 'uq_plate');
PREPARE st FROM @s;
EXECUTE st;
DEALLOCATE PREPARE st;
SET @s := (SELECT IF(COUNT(*) > 0 AND @safe = 0, 'ALTER TABLE customers DROP COLUMN vehicle_type', 'DO 0') FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'customers' AND COLUMN_NAME = 'vehicle_type');
PREPARE st FROM @s;
EXECUTE st;
DEALLOCATE PREPARE st;
SET @s := (SELECT IF(COUNT(*) > 0 AND @safe = 0, 'ALTER TABLE customers DROP COLUMN vehicle_size', 'DO 0') FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'customers' AND COLUMN_NAME = 'vehicle_size');
PREPARE st FROM @s;
EXECUTE st;
DEALLOCATE PREPARE st;

-- 6. Add-on pricing keys, indexes, audit-log foreign key ---------------------------------
SET @s := (SELECT IF(COUNT(*) = 0, 'ALTER TABLE services ADD COLUMN service_key VARCHAR(40) NULL AFTER id', 'DO 0') FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'services' AND COLUMN_NAME = 'service_key');
PREPARE st FROM @s;
EXECUTE st;
DEALLOCATE PREPARE st;
UPDATE services s
  JOIN (SELECT MIN(id) AS id FROM services GROUP BY name) f ON f.id = s.id
   SET s.service_key = CASE s.name
         WHEN 'Basic Wash' THEN 'pkg_basic'
         WHEN 'Premium Wash' THEN 'pkg_premium'
         WHEN 'Engine Wash' THEN 'engine_wash'
         WHEN 'Under Wash' THEN 'under_wash'
         WHEN 'Interior Dressing' THEN 'interior_dressing'
         WHEN 'Bac to Zero' THEN 'bac_to_zero'
         WHEN 'Hand Wax (Hydrophobic)' THEN 'hand_wax'
         WHEN 'Liquid Wax (Carnauba)' THEN 'liquid_wax'
         ELSE NULL END
 WHERE s.service_key IS NULL;
UPDATE services SET service_key = CONCAT('svc_', id) WHERE service_key IS NULL;
SET @s := (SELECT IF(COUNT(*) = 0, 'ALTER TABLE services MODIFY service_key VARCHAR(40) NOT NULL', 'DO 0') FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'services' AND COLUMN_NAME = 'service_key' AND IS_NULLABLE = 'NO');
PREPARE st FROM @s;
EXECUTE st;
DEALLOCATE PREPARE st;
SET @s := (SELECT IF(COUNT(*) = 0, 'ALTER TABLE services ADD UNIQUE KEY uq_services_key (service_key)', 'DO 0') FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'services' AND INDEX_NAME = 'uq_services_key');
PREPARE st FROM @s;
EXECUTE st;
DEALLOCATE PREPARE st;
SET @s := (SELECT IF(COUNT(*) = 0, 'ALTER TABLE payments ADD INDEX idx_pay_status_paid (status, paid_at)', 'DO 0') FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payments' AND INDEX_NAME = 'idx_pay_status_paid');
PREPARE st FROM @s;
EXECUTE st;
DEALLOCATE PREPARE st;
SET @s := (SELECT IF(COUNT(*) = 0, 'ALTER TABLE transactions ADD INDEX idx_staff_status (staff_id, status)', 'DO 0') FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'transactions' AND INDEX_NAME = 'idx_staff_status');
PREPARE st FROM @s;
EXECUTE st;
DEALLOCATE PREPARE st;
-- One customer per phone number. Skipped (not failed) when older data already holds duplicate phones.
SET @dups := (SELECT COUNT(*) FROM (SELECT phone FROM customers GROUP BY phone HAVING COUNT(*) > 1) d);
SET @s := (SELECT IF(COUNT(*) = 0 AND @dups = 0, 'ALTER TABLE customers ADD UNIQUE KEY uq_customers_phone (phone)', 'DO 0') FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'customers' AND INDEX_NAME = 'uq_customers_phone');
PREPARE st FROM @s;
EXECUTE st;
DEALLOCATE PREPARE st;
UPDATE activity_logs SET user_id = NULL WHERE user_id IS NOT NULL AND user_id NOT IN (SELECT id FROM users);
SET @s := (SELECT IF(COUNT(*) = 0, 'ALTER TABLE activity_logs ADD CONSTRAINT fk_log_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL', 'DO 0') FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'activity_logs' AND COLUMN_NAME = 'user_id' AND REFERENCED_TABLE_NAME = 'users');
PREPARE st FROM @s;
EXECUTE st;
DEALLOCATE PREPARE st;
SET @s := (SELECT IF(COUNT(*) = 0, 'ALTER TABLE payments ADD INDEX idx_pay_reference (reference_no)', 'DO 0') FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payments' AND INDEX_NAME = 'idx_pay_reference');
PREPARE st FROM @s;
EXECUTE st;
DEALLOCATE PREPARE st;
SET @s := (SELECT IF(COUNT(*) = 0, 'ALTER TABLE services ADD INDEX idx_services_active (is_active)', 'DO 0') FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'services' AND INDEX_NAME = 'idx_services_active');
PREPARE st FROM @s;
EXECUTE st;
DEALLOCATE PREPARE st;
