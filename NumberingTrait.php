<?php
declare(strict_types=1);

namespace App\Traits;

/**
 * Unique document numbers such as OR-261206-00012 (prefix, date, row id). A row is inserted with a throw-away
 * unique value and then renamed once its id is known, all inside the caller's database transaction.
 * The id comes from MySQL AUTO_INCREMENT, so two requests can never get the same number.
 */
trait NumberingTrait
{
    protected function temporaryNumber(): string
    {
        return 'TMP' . bin2hex(random_bytes(8));
    }

    protected function finalizeNumber(string $table, string $column, int $id, string $prefix): string
    {
        $number = $prefix . '-' . date('ymd') . '-' . str_pad((string) $id, 5, '0', STR_PAD_LEFT);
        $this->db->execute("UPDATE `$table` SET `$column` = ? WHERE id = ?", [$number, $id]);
        return $number;
    }
}
