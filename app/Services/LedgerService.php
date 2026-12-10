<?php
declare(strict_types=1);

namespace App\Services;

use App\Database\Database;
use App\Helpers\MoneyFormatter;
use App\Models\Transaction;
use DomainException;

/**
 * The single place that turns payment rows into a transaction's money fields.
 *
 *   paid_total     = verified payments
 *   balance        = total - paid_total   (never below zero)
 *   payment_status = unpaid / paid
 *   release_status is not touched here; it only changes to "released" in ReleaseService
 *
 * Call refresh() inside the database transaction that changed a payment or status,
 * after locking the transaction row.
 */
class LedgerService
{
    public function __construct(private Database $db)
    {
    }

    /** @return array{paid_total:float,payment_status:string,release_status:string} */
    public function refresh(int $transactionId): array
    {
        $t = $this->db->fetchOne('SELECT total, status, release_status FROM transactions WHERE id = ?', [$transactionId]);
        if ($t === null) {
            throw new DomainException('Transaction not found.');
        }
        $paid = MoneyFormatter::round((float) $this->db->fetchValue(
            'SELECT COALESCE(SUM(amount), 0) FROM payments WHERE transaction_id = ? AND status = "verified"', [$transactionId]));
        $total = MoneyFormatter::cents((float) $t['total']);

        $paymentStatus = MoneyFormatter::cents($paid) >= $total && $total > 0 ? Transaction::PAY_PAID : Transaction::PAY_UNPAID;
        $this->db->execute('UPDATE transactions SET paid_total = ?, payment_status = ? WHERE id = ?', [$paid, $paymentStatus, $transactionId]);
        return ['paid_total' => $paid, 'payment_status' => $paymentStatus, 'release_status' => (string) $t['release_status']];
    }
}
