<?php
declare(strict_types=1);

namespace App\Services;

use App\Database\Database;
use App\Models\Transaction;
use App\Models\User;
use App\Traits\ActivityLogTrait;
use DomainException;
use Throwable;

/**
 * Vehicle release. A vehicle is released only when the washing is Completed, payment is Paid, the balance is
 * zero, and the Cashier or Admin confirms. The rules are checked again inside the database
 * transaction after locking the row, so a stale page cannot release an unpaid vehicle.
 */
class ReleaseService
{
    use ActivityLogTrait;

    public function __construct(private Database $db, private LedgerService $ledger, private TransactionService $transactions)
    {
    }

    public function release(int $transactionId, User $actor): Transaction
    {
        if (!$actor->can('release_vehicle')) {
            throw new DomainException('You are not allowed to release vehicles.');
        }
        $this->db->beginTransaction();
        try {
            $this->db->fetchValue('SELECT id FROM transactions WHERE id = ? FOR UPDATE', [$transactionId]);
            $this->ledger->refresh($transactionId);
            $t = $this->transactions->find($transactionId);
            if ($t === null) {
                throw new DomainException('Transaction not found.');
            }
            if (!$t->isEligibleForRelease()) {
                throw new DomainException('This vehicle cannot be released yet: ' . implode(' ', $t->releaseBlockers()));
            }
            $this->db->execute('INSERT INTO vehicle_releases (transaction_id, vehicle_details, released_by) VALUES (?, ?, ?)',
                [$transactionId, mb_substr($t->getVehicleLabel(), 0, 255), $actor->getId()]);
            $this->db->execute('UPDATE transactions SET release_status = "released", updated_by = ? WHERE id = ?', [$actor->getId(), $transactionId]);
            $this->logActivity($actor->getId(), 'vehicle_released', $t->getTxnNo() . ' ' . $t->getVehicleLabel(), 'transaction', $transactionId,
                ['release_status' => Transaction::REL_NOT], ['release_status' => 'released']);
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
        return $this->transactions->find($transactionId);
    }
}
