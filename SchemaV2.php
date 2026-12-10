<?php
declare(strict_types=1);

namespace App\Database;

use App\Helpers\VehicleHelper;

/**
 * Upgrade from the version 1 layout (cashier POS) to version 2 (Staff wizard, Cashier payments,
 * remittance, vehicles). Every step first checks whether it is already done, so the
 * upgrade can be repeated safely after a failure. No customer, transaction or payment row is deleted:
 * old data is converted in place and old payments keep their amounts, dates and receipts.
 */
class SchemaV2
{
    public const VERSION = '2';

    public function __construct(private Database $db)
    {
    }

    public function isApplied(): bool
    {
        return $this->hasTable('settings')
            && $this->db->fetchValue('SELECT setting_value FROM settings WHERE setting_key = "schema_version"') === self::VERSION;
    }

    public function apply(): void
    {
        $this->settingsTable();
        $this->customers();
        $this->vehicles();
        $this->services();
        $this->transactions();
        $this->transactionVehicles();
        $this->payments();
        $this->remittances();
        $this->releases();
        $this->activityLogs();
        $this->backfill();
        $this->seedSettings();
        $this->db->execute('INSERT INTO settings (setting_key, setting_value) VALUES ("schema_version", ?)
                            ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)', [self::VERSION]);
    }

    // ---------------------------------------------------------------- tables

    private function settingsTable(): void
    {
        $this->db->runRaw('CREATE TABLE IF NOT EXISTS settings (
            setting_key   VARCHAR(60) NOT NULL PRIMARY KEY,
            setting_value TEXT NOT NULL,
            updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB');
    }

    private function seedSettings(): void
    {
        $defaults = [
            'business_name'    => 'QUADRO HUB Car Wash',
            'business_address' => '',
            'business_phone'   => '',
            'business_email'   => '',
            'business_logo'    => 'public/assets/img/quadro-hub-logo.png',
            'ewallet_name'     => 'GCash',
            'ewallet_account'  => '',
            'ewallet_qr'       => '',
            'receipt_footer'   => 'Thank you for choosing us!',
        ];
        foreach ($defaults as $key => $value) {
            $this->db->execute('INSERT IGNORE INTO settings (setting_key, setting_value) VALUES (?, ?)', [$key, $value]);
        }
    }

    private function customers(): void
    {
        $this->addColumn('customers', 'email', 'VARCHAR(100) NULL AFTER phone');
        $this->addColumn('customers', 'address', 'VARCHAR(255) NULL AFTER email');
    }

    private function vehicles(): void
    {
        $this->db->runRaw('CREATE TABLE IF NOT EXISTS vehicles (
            id               INT AUTO_INCREMENT PRIMARY KEY,
            customer_id      INT NOT NULL,
            vehicle_type     VARCHAR(20) NOT NULL,
            motorcycle_class VARCHAR(20) NULL,
            brand            VARCHAR(50) NULL,
            model            VARCHAR(50) NULL,
            plate_number     VARCHAR(20) NULL,
            color            VARCHAR(30) NULL,
            created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            CONSTRAINT fk_vehicle_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE RESTRICT,
            UNIQUE KEY uq_vehicle_plate (customer_id, plate_number),
            INDEX idx_vehicle_plate (plate_number),
            INDEX idx_vehicle_customer (customer_id)
        ) ENGINE=InnoDB');
    }

    private function services(): void
    {
        $this->addColumn('services', 'pricing_mode', "ENUM('fixed','by_size') NOT NULL DEFAULT 'fixed' AFTER price");
        $this->addColumn('services', 'icon', "VARCHAR(10) NOT NULL DEFAULT '' AFTER description");
        $this->addColumn('services', 'sort_order', 'INT NOT NULL DEFAULT 100 AFTER is_active');

        $this->db->runRaw('CREATE TABLE IF NOT EXISTS service_prices (
            service_id  INT NOT NULL,
            pricing_key VARCHAR(30) NOT NULL,
            price       DECIMAL(10,2) NOT NULL,
            PRIMARY KEY (service_id, pricing_key),
            CONSTRAINT fk_sp_service FOREIGN KEY (service_id) REFERENCES services(id) ON DELETE CASCADE
        ) ENGINE=InnoDB');

        // The two wash packages become real, selectable services priced by vehicle size.
        foreach (VehicleHelper::PACKAGE_SERVICE_KEYS as $package => $key) {
            $id = $this->db->fetchValue('SELECT id FROM services WHERE service_key = ?', [$key]);
            if ($id === null) {
                $this->db->execute(
                    'INSERT INTO services (service_key, name, description, price, duration_min, is_active) VALUES (?, ?, ?, 0, 30, 1)',
                    [$key, VehicleHelper::PACKAGES[$package]['name'], VehicleHelper::PACKAGES[$package]['description']]
                );
                $id = $this->db->lastInsertId();
            }
            $prices = array_column(VehicleHelper::PRICING_MATRIX, $package);
            $this->db->execute(
                'UPDATE services SET pricing_mode = "by_size", price = ?, is_active = 1, description = ?, sort_order = ? WHERE id = ?',
                [min($prices), VehicleHelper::PACKAGES[$package]['description'], $package === 'Basic' ? 1 : 2, (int) $id]
            );
            foreach (VehicleHelper::PRICING_MATRIX as $pricingKey => $row) {
                $this->db->execute('INSERT IGNORE INTO service_prices (service_id, pricing_key, price) VALUES (?, ?, ?)',
                    [(int) $id, $pricingKey, $row[$package]]);
            }
        }
        $this->db->execute('UPDATE services SET sort_order = 10 + id WHERE pricing_mode = "fixed" AND sort_order = 100');
    }

    private function transactions(): void
    {
        $db = $this->db;
        // The old cashier_id stays as "cashier who first handled it" (Staff now create transactions).
        $db->runRaw('ALTER TABLE transactions MODIFY cashier_id INT NULL');

        // Version 1 used "in_progress"; version 2 calls it "processing". 'cancelled' is kept in the list only so
        // old rows stay valid: this application no longer creates cancelled transactions.
        if ($this->columnType('transactions', 'status') !== null && str_contains((string) $this->columnType('transactions', 'status'), "'in_progress'")) {
            $db->runRaw("ALTER TABLE transactions MODIFY status ENUM('pending','in_progress','processing','completed','cancelled') NOT NULL DEFAULT 'pending'");
            $db->execute('UPDATE transactions SET status = "processing" WHERE status = "in_progress"');
            $db->runRaw("ALTER TABLE transactions MODIFY status ENUM('pending','processing','completed','cancelled') NOT NULL DEFAULT 'pending'");
        }

        $this->addColumn('transactions', 'vehicle_id', 'INT NULL AFTER customer_id');
        $this->addColumn('transactions', 'payment_arrangement', "ENUM('pay_now','pay_later') NOT NULL DEFAULT 'pay_now' AFTER status");
        $this->addColumn('transactions', 'payment_status', "ENUM('unpaid','paid') NOT NULL DEFAULT 'unpaid' AFTER payment_arrangement");
        $this->addColumn('transactions', 'paid_total', 'DECIMAL(10,2) NOT NULL DEFAULT 0 AFTER total');
        $this->addColumn('transactions', 'release_status', "ENUM('not_released','released') NOT NULL DEFAULT 'not_released' AFTER payment_status");
        $this->addColumn('transactions', 'submitted_at', 'DATETIME NULL');
        $this->addColumn('transactions', 'started_at', 'DATETIME NULL');
        $this->addColumn('transactions', 'completed_at', 'DATETIME NULL');
        $this->addColumn('transactions', 'client_token', 'VARCHAR(40) NULL');
        $this->addColumn('transactions', 'updated_by', 'INT NULL');
        $this->addColumn('transactions', 'assigned_staff_id', 'INT NULL AFTER staff_id');

        $this->addIndex('transactions', 'uq_txn_client_token', 'UNIQUE KEY uq_txn_client_token (client_token)');
        $this->addIndex('transactions', 'idx_txn_payment_status', 'INDEX idx_txn_payment_status (payment_status)');
        $this->addIndex('transactions', 'idx_txn_customer', 'INDEX idx_txn_customer (customer_id)');
        $this->addIndex('transactions', 'idx_txn_vehicle', 'INDEX idx_txn_vehicle (vehicle_id)');
        $this->addIndex('transactions', 'idx_txn_submitted', 'INDEX idx_txn_submitted (submitted_at)');
        $this->addForeignKey('transactions', 'fk_txn_vehicle', 'FOREIGN KEY (vehicle_id) REFERENCES vehicles(id) ON DELETE RESTRICT');
        $this->addForeignKey('transactions', 'fk_txn_updated_by', 'FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL');
        $this->addIndex('transactions', 'idx_txn_assigned_staff', 'INDEX idx_txn_assigned_staff (assigned_staff_id)');
        $this->addForeignKey('transactions', 'fk_txn_assigned_staff', 'FOREIGN KEY (assigned_staff_id) REFERENCES users(id) ON DELETE SET NULL');
    }

    private function transactionVehicles(): void
    {
        // transaction_vehicles stays as the per-transaction snapshot of the vehicle (type, plate, prices),
        // so old receipts never change when a vehicle record is edited later.
        $this->addColumn('transaction_vehicles', 'vehicle_id', 'INT NULL AFTER transaction_id');
        $this->addColumn('transaction_vehicles', 'brand', 'VARCHAR(50) NULL');
        $this->addColumn('transaction_vehicles', 'model', 'VARCHAR(50) NULL');
        $this->addColumn('transaction_vehicles', 'plate_number', 'VARCHAR(20) NULL');
        $this->addForeignKey('transaction_vehicles', 'fk_tv_vehicle', 'FOREIGN KEY (vehicle_id) REFERENCES vehicles(id) ON DELETE RESTRICT');
    }

    private function payments(): void
    {
        $db = $this->db;
        $this->addColumn('payments', 'receipt_no', 'VARCHAR(25) NULL AFTER id');
        $this->addColumn('payments', 'cashier_id', 'INT NULL');
        $this->addColumn('payments', 'verified_at', 'DATETIME NULL');
        $this->addColumn('payments', 'idem_key', 'VARCHAR(40) NULL');
        $this->addColumn('payments', 'ref_unique', 'VARCHAR(60) NULL');
        $this->addColumn('payments', 'remittance_id', 'INT NULL');
        $this->addColumn('payments', 'remarks', 'VARCHAR(255) NULL');

        // A transaction can have several payment rows (for example a rejected e-wallet attempt, then a verified one). The foreign key needs its own index first.
        $this->addIndex('payments', 'idx_pay_txn', 'INDEX idx_pay_txn (transaction_id)');
        if ($this->hasIndex('payments', 'transaction_id')) {
            $db->runRaw('ALTER TABLE payments DROP INDEX transaction_id');
        }

        $type = (string) $this->columnType('payments', 'method');
        if (str_contains($type, "'gcash'")) {
            $db->runRaw("ALTER TABLE payments MODIFY method ENUM('cash','gcash','ewallet') NOT NULL");
            $db->execute('UPDATE payments SET method = "ewallet" WHERE method = "gcash"');
            $db->runRaw("ALTER TABLE payments MODIFY method ENUM('cash','ewallet') NOT NULL");
        }
        $type = (string) $this->columnType('payments', 'status');
        if (str_contains($type, "'paid'")) {
            $db->runRaw("ALTER TABLE payments MODIFY status ENUM('paid','refunded','verified','rejected') NOT NULL DEFAULT 'verified'");
            $db->execute('UPDATE payments SET verified_at = paid_at WHERE verified_at IS NULL');
            // Old "refunded" payments are kept as Rejected: the row stays, but it never counts as collected money.
            $db->execute('UPDATE payments SET status = "rejected" WHERE status = "refunded"');
            $db->execute('UPDATE payments SET status = "verified" WHERE status = "paid"');
            $db->runRaw("ALTER TABLE payments MODIFY status ENUM('verified','rejected') NOT NULL DEFAULT 'verified'");
        }
        $db->execute('UPDATE payments p JOIN transactions t ON t.id = p.transaction_id SET p.cashier_id = t.cashier_id WHERE p.cashier_id IS NULL');
        $db->execute('UPDATE payments SET receipt_no = CONCAT("OR-", DATE_FORMAT(paid_at, "%y%m%d"), "-", LPAD(id, 5, "0")) WHERE receipt_no IS NULL');
        $db->execute('UPDATE payments SET ref_unique = CONCAT("ewallet:", reference_no) WHERE method = "ewallet" AND reference_no <> "" AND ref_unique IS NULL AND status = "verified"');

        $db->runRaw('ALTER TABLE payments MODIFY receipt_no VARCHAR(25) NOT NULL');
        $this->addIndex('payments', 'uq_pay_receipt', 'UNIQUE KEY uq_pay_receipt (receipt_no)');
        $this->addIndex('payments', 'uq_pay_idem', 'UNIQUE KEY uq_pay_idem (idem_key)');
        $this->addIndex('payments', 'uq_pay_ref', 'UNIQUE KEY uq_pay_ref (ref_unique)');
        $this->addIndex('payments', 'idx_pay_cashier', 'INDEX idx_pay_cashier (cashier_id, paid_at)');
        $this->addIndex('payments', 'idx_pay_remit', 'INDEX idx_pay_remit (remittance_id)');
        $this->addForeignKey('payments', 'fk_pay_cashier', 'FOREIGN KEY (cashier_id) REFERENCES users(id) ON DELETE RESTRICT');
    }

    private function remittances(): void
    {
        $this->db->runRaw('CREATE TABLE IF NOT EXISTS remittances (
            id              INT AUTO_INCREMENT PRIMARY KEY,
            remittance_no   VARCHAR(25) NOT NULL,
            cashier_id      INT NOT NULL,
            admin_id        INT NULL,
            expected_amount DECIMAL(10,2) NOT NULL,
            amount          DECIMAL(10,2) NOT NULL,
            status          ENUM("pending","submitted","verified","rejected") NOT NULL DEFAULT "pending",
            remarks         VARCHAR(255) NULL,
            admin_remarks   VARCHAR(255) NULL,
            created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            submitted_at    DATETIME NULL,
            verified_at     DATETIME NULL,
            UNIQUE KEY uq_remit_no (remittance_no),
            INDEX idx_remit_status (status, submitted_at),
            INDEX idx_remit_cashier (cashier_id),
            CONSTRAINT fk_remit_cashier FOREIGN KEY (cashier_id) REFERENCES users(id) ON DELETE RESTRICT,
            CONSTRAINT fk_remit_admin   FOREIGN KEY (admin_id)   REFERENCES users(id) ON DELETE RESTRICT
        ) ENGINE=InnoDB');
        $this->addForeignKey('payments', 'fk_pay_remit', 'FOREIGN KEY (remittance_id) REFERENCES remittances(id) ON DELETE SET NULL');
    }

    private function releases(): void
    {
        $this->db->runRaw('CREATE TABLE IF NOT EXISTS vehicle_releases (
            id             INT AUTO_INCREMENT PRIMARY KEY,
            transaction_id INT NOT NULL,
            vehicle_details VARCHAR(255) NOT NULL,
            released_by    INT NOT NULL,
            released_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_release_txn (transaction_id),
            CONSTRAINT fk_release_txn  FOREIGN KEY (transaction_id) REFERENCES transactions(id) ON DELETE RESTRICT,
            CONSTRAINT fk_release_user FOREIGN KEY (released_by)    REFERENCES users(id)        ON DELETE RESTRICT
        ) ENGINE=InnoDB');
    }

    private function activityLogs(): void
    {
        $this->addColumn('activity_logs', 'entity_type', 'VARCHAR(30) NULL AFTER action');
        $this->addColumn('activity_logs', 'entity_id', 'INT NULL AFTER entity_type');
        $this->addColumn('activity_logs', 'previous_values', 'TEXT NULL');
        $this->addColumn('activity_logs', 'new_values', 'TEXT NULL');
        $this->addColumn('activity_logs', 'ip_address', 'VARCHAR(45) NULL');
        $this->addIndex('activity_logs', 'idx_log_entity', 'INDEX idx_log_entity (entity_type, entity_id)');
        $this->addIndex('activity_logs', 'idx_log_action', 'INDEX idx_log_action (action)');
        $this->ensureAuditTriggers();
    }

    /** Safe to call on every upgrade check: only creates what is missing. */
    public function ensureAuditTriggers(): void
    {
        // The audit trail is append-only, even for someone with direct database access through the app account.
        foreach (['UPDATE' => 'upd', 'DELETE' => 'del'] as $event => $short) {
            $name = 'trg_logs_no_' . $short;
            $exists = (int) $this->db->fetchValue(
                'SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE() AND TRIGGER_NAME = ?', [$name]
            );
            if ($exists === 0) {
                try {
                    $this->db->runRaw("CREATE TRIGGER $name BEFORE $event ON activity_logs FOR EACH ROW "
                        . "SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Activity logs cannot be changed or deleted'");
                } catch (\Throwable $e) {
                    // Some shared hosts do not allow triggers; the application itself never updates or deletes logs.
                    error_log('[QUADRO HUB] could not create audit trigger ' . $name . ': ' . $e->getMessage());
                }
            }
        }
    }

    // ---------------------------------------------------------------- data

    /** Gives every version 1 transaction a vehicle record, payment status, totals and dates. */
    private function backfill(): void
    {
        $db = $this->db;

        // One vehicle record per customer + vehicle type (+ motorcycle class) that was washed before.
        $db->execute(
            'INSERT INTO vehicles (customer_id, vehicle_type, motorcycle_class)
             SELECT DISTINCT t.customer_id, v.vehicle_type, v.motorcycle_class
               FROM transaction_vehicles v JOIN transactions t ON t.id = v.transaction_id
              WHERE v.vehicle_id IS NULL AND t.customer_id IS NOT NULL
                AND NOT EXISTS (SELECT 1 FROM vehicles x WHERE x.customer_id = t.customer_id AND x.vehicle_type = v.vehicle_type
                                  AND x.plate_number IS NULL AND (x.motorcycle_class <=> v.motorcycle_class))'
        );
        $db->execute(
            'UPDATE transaction_vehicles v JOIN transactions t ON t.id = v.transaction_id
               JOIN vehicles x ON x.customer_id = t.customer_id AND x.vehicle_type = v.vehicle_type
                              AND x.plate_number IS NULL AND (x.motorcycle_class <=> v.motorcycle_class)
                SET v.vehicle_id = x.id WHERE v.vehicle_id IS NULL'
        );
        $db->execute(
            'UPDATE transactions t SET t.vehicle_id = (SELECT MIN(v.vehicle_id) FROM transaction_vehicles v WHERE v.transaction_id = t.id)
              WHERE t.vehicle_id IS NULL'
        );

        // Only rows not converted yet.
        $db->execute('UPDATE transactions SET submitted_at = created_at WHERE submitted_at IS NULL');
        $db->execute('UPDATE transactions SET started_at = created_at WHERE started_at IS NULL AND status IN ("processing","completed")');
        $db->execute('UPDATE transactions SET completed_at = updated_at WHERE completed_at IS NULL AND status = "completed"');

        // Money columns are recalculated from the payment rows (the single source of truth).
        $db->execute(
            'UPDATE transactions t SET
               t.paid_total = COALESCE((SELECT SUM(p.amount) FROM payments p WHERE p.transaction_id = t.id AND p.status = "verified"), 0)'
        );
        $db->execute('UPDATE transactions SET payment_status = IF(paid_total > 0 AND paid_total >= total, "paid", "unpaid")');
    }

    // ---------------------------------------------------------------- helpers

    private function hasTable(string $table): bool
    {
        return (int) $this->db->fetchValue(
            'SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$table]
        ) > 0;
    }

    private function hasColumn(string $table, string $column): bool
    {
        return $this->columnType($table, $column) !== null;
    }

    private function columnType(string $table, string $column): ?string
    {
        $value = $this->db->fetchValue(
            'SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [$table, $column]
        );
        return $value === null ? null : (string) $value;
    }

    private function hasIndex(string $table, string $index): bool
    {
        return (int) $this->db->fetchValue(
            'SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?',
            [$table, $index]
        ) > 0;
    }

    private function hasForeignKey(string $table, string $name): bool
    {
        return (int) $this->db->fetchValue(
            'SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND CONSTRAINT_NAME = ? AND CONSTRAINT_TYPE = "FOREIGN KEY"',
            [$table, $name]
        ) > 0;
    }

    private function addColumn(string $table, string $column, string $definition): void
    {
        if (!$this->hasColumn($table, $column)) {
            $this->db->runRaw("ALTER TABLE `$table` ADD COLUMN `$column` $definition");
        }
    }

    private function addIndex(string $table, string $name, string $definition): void
    {
        if (!$this->hasIndex($table, $name)) {
            $this->db->runRaw("ALTER TABLE `$table` ADD $definition");
        }
    }

    private function addForeignKey(string $table, string $name, string $definition): void
    {
        if (!$this->hasForeignKey($table, $name)) {
            $this->db->runRaw("ALTER TABLE `$table` ADD CONSTRAINT `$name` $definition");
        }
    }
}
