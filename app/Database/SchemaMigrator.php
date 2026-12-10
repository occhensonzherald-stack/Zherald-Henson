<?php
declare(strict_types=1);

namespace App\Database;

use App\Exceptions\SetupException;
use Throwable;

/**
 * Brings an older QUADRO HUB database up to the current layout.
 *
 * The SQL lives in database/migrations/update_multi_vehicle.sql and is executed from here statement by
 * statement, so the manual (phpMyAdmin) path and the automatic path are the same code. Passwords
 * cannot be hashed in SQL, so plain-text passwords are upgraded here with password_hash().
 *
 * Every error is written to the PHP error log and stops the upgrade with a SetupException
 * that tells the user exactly which SQL file to run. Nothing is swallowed.
 */
class SchemaMigrator
{
    private const SCRIPT = __DIR__ . '/../../database/migrations/update_multi_vehicle.sql';

    /** Tables the application reads or writes. */
    public const TABLES = ['users', 'customers', 'services', 'transactions', 'transaction_vehicles',
                           'transaction_items', 'payments', 'activity_logs'];

    public function __construct(private Database $db)
    {
    }

    /** Upgrades the database when it is out of date; does nothing (a few cheap queries) when current. */
    public function ensureCurrent(): void
    {
        try {
            $this->assertTablesExist();
            if (!$this->isCurrent()) {
                $this->runScript();                         // version 1 layout (vehicles per transaction, hashed passwords)
                $this->hashLegacyPasswords();
                $this->verify();
            }
            $v2 = new SchemaV2($this->db);
            if (!$v2->isApplied()) {
                $v2->apply();                               // version 2 layout (Staff wizard, payments, remittance)
            } else {
                $v2->ensureAuditTriggers();                 // fresh imports from washhub_db.sql do not carry triggers
            }
            $this->ensureFeatureColumns();
        } catch (SetupException $e) {
            error_log('[QUADRO HUB] schema setup stopped: ' . $e->getMessage());
            throw $e;
        } catch (Throwable $e) {
            error_log('[QUADRO HUB] schema migration failed: ' . $e->getMessage());
            throw new SetupException(
                'The database needs an upgrade and the automatic upgrade stopped. Nothing was deleted. '
                . 'Open phpMyAdmin, select your washhub_db database, and run database/migrations/update_multi_vehicle.sql '
                . 'on the SQL tab (it is safe to run more than once). Check the PHP error log for technical details.'
            );
        }
    }

    /**
     * Additive feature migration. Existing transaction records and creator staff_id stay untouched.
     * Each column, index and foreign key is checked independently so a partially applied
     * deployment can be repaired safely on the next request.
     */
    private function ensureFeatureColumns(): void
    {
        // The old "ready for release" status no longer exists: Release is only possible for Completed + Paid jobs.
        $this->db->execute('UPDATE transactions SET release_status = "not_released" WHERE release_status = "ready"');

        $this->ensureColumn('transactions', 'assigned_staff_id', 'INT NULL AFTER staff_id');
        $this->ensureColumn('transactions', 'original_assigned_staff_id', 'INT NULL AFTER assigned_staff_id');
        $this->ensureColumn('transactions', 'accommodated_by_id', 'INT NULL AFTER staff_id');

        $this->ensureIndex('transactions', 'idx_txn_assigned_staff', 'INDEX idx_txn_assigned_staff (assigned_staff_id)');
        $this->ensureIndex('transactions', 'idx_txn_original_assigned_staff', 'INDEX idx_txn_original_assigned_staff (original_assigned_staff_id)');
        $this->ensureIndex('transactions', 'idx_txn_accommodated_by', 'INDEX idx_txn_accommodated_by (accommodated_by_id)');

        $this->ensureForeignKey('transactions', 'fk_txn_assigned_staff', 'assigned_staff_id', 'users', 'id', 'SET NULL');
        $this->ensureForeignKey('transactions', 'fk_txn_original_assigned_staff', 'original_assigned_staff_id', 'users', 'id', 'SET NULL');
        $this->ensureForeignKey('transactions', 'fk_txn_accommodated_by', 'accommodated_by_id', 'users', 'id', 'SET NULL');

        $this->db->runRaw('CREATE TABLE IF NOT EXISTS washing_assignment_history (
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
        ) ENGINE=InnoDB');

        // Legacy records retain their creator as the best available original/actual washer.
        $this->db->execute('UPDATE transactions SET accommodated_by_id = COALESCE(accommodated_by_id, staff_id), original_assigned_staff_id = COALESCE(original_assigned_staff_id, staff_id), assigned_staff_id = COALESCE(assigned_staff_id, staff_id) WHERE (accommodated_by_id IS NULL OR original_assigned_staff_id IS NULL OR assigned_staff_id IS NULL)');
    }

    private function ensureColumn(string $table, string $column, string $definition): void
    {
        if (!$this->columnExists($table, $column)) {
            $this->db->runRaw("ALTER TABLE `$table` ADD COLUMN `$column` $definition");
        }
    }

    private function ensureIndex(string $table, string $name, string $definition): void
    {
        $exists = (int) $this->db->fetchValue(
            'SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?',
            [$table, $name]
        ) > 0;
        if (!$exists) {
            $this->db->runRaw("ALTER TABLE `$table` ADD $definition");
        }
    }

    private function ensureForeignKey(string $table, string $name, string $column, string $referencedTable, string $referencedColumn, string $onDelete): void
    {
        $exists = (int) $this->db->fetchValue(
            'SELECT COUNT(*) FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ? AND REFERENCED_TABLE_NAME = ? AND REFERENCED_COLUMN_NAME = ?',
            [$table, $column, $referencedTable, $referencedColumn]
        ) > 0;
        if (!$exists) {
            $this->db->runRaw("ALTER TABLE `$table` ADD CONSTRAINT `$name` FOREIGN KEY (`$column`) REFERENCES `$referencedTable` (`$referencedColumn`) ON DELETE $onDelete");
        }
    }

    /** True when the structure and the stored passwords are already in the current format. */
    public function isCurrent(): bool
    {
        return $this->pendingSteps() === [];
    }

    /** @return string[] human-readable list of things still to upgrade */
    public function pendingSteps(): array
    {
        $pending = [];
        if (!$this->columnExists('services', 'service_key')) {
            $pending[] = 'services.service_key';
        }
        if ($this->columnExists('customers', 'vehicle_type') || $this->columnExists('customers', 'vehicle_size')) {
            $pending[] = 'customer vehicle columns still present';
        }
        if ($this->columnNullable('transaction_items', 'vehicle_id') !== false) {
            $pending[] = 'transaction_items.vehicle_id link';
        }
        if (!$this->hasForeignKey('activity_logs', 'user_id', 'users')) {
            $pending[] = 'activity_logs foreign key';
        }
        if ($this->hasPlainTextPasswords()) {
            $pending[] = 'plain-text passwords';
        }
        return $pending;
    }

    /** Replaces every stored plain-text password with password_hash(). Returns how many were upgraded. */
    public function hashLegacyPasswords(): int
    {
        $count = 0;
        foreach ($this->db->fetchAll('SELECT id, password FROM users') as $row) {
            $stored = (string) $row['password'];
            if (password_get_info($stored)['algo'] !== null) {
                continue;                                   // already a password_hash() value
            }
            $this->db->execute('UPDATE users SET password = ? WHERE id = ?',
                [password_hash($stored, PASSWORD_DEFAULT), (int) $row['id']]);
            $count++;
        }
        return $count;
    }

    private function hasPlainTextPasswords(): bool
    {
        foreach ($this->db->fetchAll('SELECT password FROM users') as $row) {
            if (password_get_info((string) $row['password'])['algo'] === null) {
                return true;
            }
        }
        return false;
    }

    private function assertTablesExist(): void
    {
        $have = array_column($this->db->fetchAll(
            'SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()'
        ), 'TABLE_NAME');
        // transaction_vehicles is created by the upgrade script itself, so it is not required here.
        $core = array_diff(self::TABLES, ['transaction_vehicles']);
        $missing = array_values(array_udiff($core, $have, 'strcasecmp'));
        if ($missing) {
            throw new SetupException(
                'The database is empty or incomplete (missing: ' . implode(', ', $missing) . '). '
                . 'Import database/schema/washhub_db.sql in phpMyAdmin to create the tables.'
            );
        }
    }

    /** Runs database/migrations/update_multi_vehicle.sql one statement at a time. */
    private function runScript(): void
    {
        $sql = is_file(self::SCRIPT) ? (string) file_get_contents(self::SCRIPT) : '';
        if ($sql === '') {
            throw new SetupException('database/migrations/update_multi_vehicle.sql is missing, so the database cannot be upgraded.');
        }
        foreach (self::splitStatements($sql) as $statement) {
            $this->db->runRaw($statement);
        }
    }

    /**
     * Splits the script into statements: whole-line "--" comments are dropped and a statement ends
     * with ";" at the end of a line. (The script contains no procedures, so no DELIMITER handling.)
     * @return string[]
     */
    public static function splitStatements(string $sql): array
    {
        $lines = [];
        foreach (preg_split('/\R/', $sql) ?: [] as $line) {
            if (str_starts_with(ltrim($line), '--')) {
                continue;
            }
            $lines[] = $line;
        }
        $statements = [];
        foreach (preg_split('/;[ \t]*(?:\R|$)/', implode("\n", $lines)) ?: [] as $part) {
            $part = trim($part);
            if ($part !== '' && !str_starts_with(strtoupper($part), 'USE ')) {
                $statements[] = $part;
            }
        }
        return $statements;
    }

    /** Confirms the data was really migrated before the app is allowed to continue. */
    private function verify(): void
    {
        $orphans = (int) $this->db->fetchValue(
            'SELECT COUNT(*) FROM transactions t WHERE NOT EXISTS (SELECT 1 FROM transaction_vehicles v WHERE v.transaction_id = t.id)'
        );
        $unlinked = (int) $this->db->fetchValue('SELECT COUNT(*) FROM transaction_items WHERE vehicle_id IS NULL');
        if ($orphans > 0 || $unlinked > 0) {
            throw new SetupException(
                "The vehicle migration is incomplete ($orphans transactions without a vehicle, $unlinked service lines not linked). "
                . 'The old customer vehicle data was kept. Run database/migrations/update_multi_vehicle.sql in phpMyAdmin and check the result.'
            );
        }
        $pending = $this->pendingSteps();
        if ($pending) {
            throw new SetupException('The database upgrade did not finish (' . implode(', ', $pending)
                . '). Run database/migrations/update_multi_vehicle.sql in phpMyAdmin.');
        }
    }

    private function columnExists(string $table, string $column): bool
    {
        return (int) $this->db->fetchValue(
            'SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [$table, $column]
        ) > 0;
    }

    /** null = column missing, true = nullable, false = NOT NULL */
    private function columnNullable(string $table, string $column): ?bool
    {
        $value = $this->db->fetchValue(
            'SELECT IS_NULLABLE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [$table, $column]
        );
        return $value === null ? null : $value === 'YES';
    }

    private function hasForeignKey(string $table, string $column, string $referenced): bool
    {
        return (int) $this->db->fetchValue(
            'SELECT COUNT(*) FROM information_schema.KEY_COLUMN_USAGE
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ? AND REFERENCED_TABLE_NAME = ?',
            [$table, $column, $referenced]
        ) > 0;
    }
}
