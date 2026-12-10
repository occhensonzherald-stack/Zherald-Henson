<?php
declare(strict_types=1);

namespace App\Database;

use App\Exceptions\SetupException;
use PDO;
use PDOException;
use PDOStatement;

/**
 * PDO wrapper. One instance is created per request and injected into the
 * services that need it. It only connects and runs SQL; schema upgrades live in
 * SchemaMigrator so a failed upgrade is never hidden inside the constructor.
 */
class Database
{
    /** Request-level counter shown in the admin footer (Week 14). */
    public static int $queryCount = 0;

    private ?PDO $pdo;

    /** @throws SetupException when MySQL cannot be reached */
    public function __construct(array $config)
    {
        $dsn = sprintf(
            'mysql:host=%s;dbname=%s;charset=%s',
            $config['host'], $config['name'], $config['charset'] ?? 'utf8mb4'
        );
        try {
            $this->pdo = new PDO($dsn, $config['user'], $config['pass'], [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
        } catch (PDOException $e) {
            error_log('[QUADRO HUB] database connection failed: ' . $e->getMessage());
            throw new SetupException(
                'Cannot connect to MySQL. Start MySQL in XAMPP, then import database/schema/washhub_db.sql '
                . 'and check config/config.php.'
            );
        }
    }

    /** Releases the connection. Saving data never depends on this method. */
    public function __destruct()
    {
        $this->pdo = null;
    }

    public function query(string $sql, array $params = []): PDOStatement
    {
        self::$queryCount++;
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    public function fetchAll(string $sql, array $params = []): array
    {
        return $this->query($sql, $params)->fetchAll();
    }

    public function fetchOne(string $sql, array $params = []): ?array
    {
        $row = $this->query($sql, $params)->fetch();
        return $row === false ? null : $row;
    }

    public function fetchValue(string $sql, array $params = []): mixed
    {
        $value = $this->query($sql, $params)->fetchColumn();
        return $value === false ? null : $value;
    }

    public function execute(string $sql, array $params = []): int
    {
        return $this->query($sql, $params)->rowCount();
    }

    /**
     * Runs one statement over the plain text protocol. Needed for schema scripts that use
     * PREPARE / EXECUTE, which the server refuses inside a prepared statement.
     */
    public function runRaw(string $sql): void
    {
        self::$queryCount++;
        $this->pdo->exec($sql);
    }

    public function lastInsertId(): int
    {
        return (int) $this->pdo->lastInsertId();
    }

    /**
     * Starts a transaction at READ COMMITTED, so every read inside it sees the latest committed
     * rows (not a stale snapshot). Combined with SELECT ... FOR UPDATE this is what makes
     * "check, then change" safe when two cashiers act at the same moment.
     */
    public function beginTransaction(): void
    {
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
        $this->pdo->beginTransaction();
    }

    public function commit(): void
    {
        $this->pdo->commit();
    }

    public function rollBack(): void
    {
        if ($this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }
    }

    /**
     * Named server-wide lock (GET_LOCK), used to line up requests that must not run at the same
     * time, such as handing out the next transaction number. Always pair with releaseLock().
     */
    public function acquireLock(string $name, int $timeoutSeconds = 10): bool
    {
        return (int) $this->fetchValue('SELECT GET_LOCK(?, ?)', [$name, $timeoutSeconds]) === 1;
    }

    public function releaseLock(string $name): void
    {
        $this->fetchValue('SELECT RELEASE_LOCK(?)', [$name]);
    }

    public function inTransaction(): bool
    {
        return $this->pdo->inTransaction();
    }
}
