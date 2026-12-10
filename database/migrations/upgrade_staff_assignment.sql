-- QUADRO HUB additive staff-assignment migration
-- Select the existing QUADRO HUB database in phpMyAdmin before running.
-- BACK UP the database first. This script does not drop tables or delete business records.

SET @qh_sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'transactions' AND COLUMN_NAME = 'accommodated_by_id') = 0,
  'ALTER TABLE transactions ADD COLUMN accommodated_by_id INT NULL AFTER staff_id',
  'SELECT 1'
);
PREPARE qh_stmt FROM @qh_sql; EXECUTE qh_stmt; DEALLOCATE PREPARE qh_stmt;

SET @qh_sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'transactions' AND COLUMN_NAME = 'original_assigned_staff_id') = 0,
  'ALTER TABLE transactions ADD COLUMN original_assigned_staff_id INT NULL AFTER assigned_staff_id',
  'SELECT 1'
);
PREPARE qh_stmt FROM @qh_sql; EXECUTE qh_stmt; DEALLOCATE PREPARE qh_stmt;

SET @qh_sql = IF(
  (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'transactions' AND INDEX_NAME = 'idx_txn_accommodated_by') = 0,
  'ALTER TABLE transactions ADD INDEX idx_txn_accommodated_by (accommodated_by_id)',
  'SELECT 1'
);
PREPARE qh_stmt FROM @qh_sql; EXECUTE qh_stmt; DEALLOCATE PREPARE qh_stmt;

SET @qh_sql = IF(
  (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'transactions' AND INDEX_NAME = 'idx_txn_original_assigned_staff') = 0,
  'ALTER TABLE transactions ADD INDEX idx_txn_original_assigned_staff (original_assigned_staff_id)',
  'SELECT 1'
);
PREPARE qh_stmt FROM @qh_sql; EXECUTE qh_stmt; DEALLOCATE PREPARE qh_stmt;

SET @qh_sql = IF(
  (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'transactions' AND CONSTRAINT_NAME = 'fk_txn_accommodated_by' AND CONSTRAINT_TYPE = 'FOREIGN KEY') = 0,
  'ALTER TABLE transactions ADD CONSTRAINT fk_txn_accommodated_by FOREIGN KEY (accommodated_by_id) REFERENCES users(id) ON DELETE SET NULL',
  'SELECT 1'
);
PREPARE qh_stmt FROM @qh_sql; EXECUTE qh_stmt; DEALLOCATE PREPARE qh_stmt;

SET @qh_sql = IF(
  (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'transactions' AND CONSTRAINT_NAME = 'fk_txn_original_assigned_staff' AND CONSTRAINT_TYPE = 'FOREIGN KEY') = 0,
  'ALTER TABLE transactions ADD CONSTRAINT fk_txn_original_assigned_staff FOREIGN KEY (original_assigned_staff_id) REFERENCES users(id) ON DELETE SET NULL',
  'SELECT 1'
);
PREPARE qh_stmt FROM @qh_sql; EXECUTE qh_stmt; DEALLOCATE PREPARE qh_stmt;

CREATE TABLE IF NOT EXISTS washing_assignment_history (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  transaction_id INT NOT NULL,
  from_staff_id INT NULL,
  to_staff_id INT NOT NULL,
  transferred_by INT NOT NULL,
  transferred_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_wah_transaction (transaction_id),
  INDEX idx_wah_to_staff (to_staff_id),
  CONSTRAINT fk_wah_transaction FOREIGN KEY (transaction_id) REFERENCES transactions(id) ON DELETE RESTRICT,
  CONSTRAINT fk_wah_from_staff FOREIGN KEY (from_staff_id) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_wah_to_staff FOREIGN KEY (to_staff_id) REFERENCES users(id) ON DELETE RESTRICT,
  CONSTRAINT fk_wah_actor FOREIGN KEY (transferred_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- Existing creator/washer data is retained as the best available legacy attribution.
UPDATE transactions
   SET accommodated_by_id = COALESCE(accommodated_by_id, staff_id),
       original_assigned_staff_id = COALESCE(original_assigned_staff_id, staff_id),
       assigned_staff_id = COALESCE(assigned_staff_id, staff_id);
