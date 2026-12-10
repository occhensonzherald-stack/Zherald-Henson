<?php
declare(strict_types=1);

namespace App\Services;

use App\Database\Database;
use App\Helpers\MoneyFormatter;
use App\Models\Payment;
use App\Models\Transaction;
use App\Models\User;
use App\Traits\ActivityLogTrait;
use App\Traits\NumberingTrait;
use DomainException;
use InvalidArgumentException;
use PDOException;
use Throwable;

/**
 * Records payments. Only the Cashier (or Admin) can do this; Staff never confirm payments.
 * Verified payment rows are never edited or deleted, preserving the audit trail.
 */
class PaymentService
{
    use ActivityLogTrait;
    use NumberingTrait;

    public const PAGE_SIZE = 25;

    public function __construct(
        private Database $db,
        private LedgerService $ledger
    ) {
    }

    /**
     * Saves one verified payment. The transaction row is locked first, so double clicks, or two cashiers
     * at the same moment cannot over-collect or collect twice. The idempotency key makes a repeated
     * form submission return the first payment instead of creating another.
     *
     * @return array{payment:array<string,mixed>,duplicate:bool}
     */
    public function receive(int $transactionId, string $method, float $amount, float $tendered, string $reference,
                            bool $walletChecked, string $idemKey, User $cashier): array
    {
        if (!$cashier->can('process_payment')) {
            throw new DomainException('You are not allowed to process payments.');
        }
        if (!preg_match('/^[a-f0-9]{16,40}$/', $idemKey)) {
            throw new InvalidArgumentException('The form expired. Reload the page and try again.');
        }
        $reference = strtoupper(trim($reference));
        $payment = Payment::make($method, $amount, $tendered, $reference);
        $errors = $payment->validate();
        if ($errors) {
            throw new InvalidArgumentException(implode(' ', $errors));
        }
        if ($method === Payment::METHOD_EWALLET && !$walletChecked) {
            throw new InvalidArgumentException('Confirm that you checked the payment in the e-wallet app before saving.');
        }

        $this->db->beginTransaction();
        try {
            $t = $this->db->fetchOne('SELECT * FROM transactions WHERE id = ? FOR UPDATE', [$transactionId]);
            if ($t === null) {
                throw new DomainException('Transaction not found.');
            }
            $again = $this->db->fetchOne('SELECT * FROM payments WHERE idem_key = ?', [$idemKey]);
            if ($again !== null) {
                $this->db->rollBack();
                return ['payment' => $again, 'duplicate' => true];
            }
            if (!in_array($t['status'], [Transaction::STATUS_PENDING, Transaction::STATUS_PROCESSING, Transaction::STATUS_COMPLETED], true)) {
                throw new DomainException('Only submitted, active transactions can be paid.');
            }
            $balance = MoneyFormatter::cents((float) $t['total']) - MoneyFormatter::cents((float) $t['paid_total']);
            if ($balance <= 0) {
                throw new DomainException('This transaction has no remaining balance.');
            }
            $cents = MoneyFormatter::cents($payment->getAmount());
            if ($cents !== $balance) {
                throw new InvalidArgumentException('Collect the full balance of ' . MoneyFormatter::format($balance / 100) . ' in one payment.');
            }
            if ($method === Payment::METHOD_EWALLET && $this->db->fetchValue('SELECT 1 FROM payments WHERE ref_unique = ?', ['ewallet:' . $reference]) !== null) {
                throw new InvalidArgumentException('That e-wallet reference number was already used on another payment.');
            }

            $this->db->execute(
                'INSERT INTO payments (receipt_no, transaction_id, cashier_id, method, amount, tendered, change_amount, reference_no, status,
                                       verified_at, idem_key, ref_unique)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, "verified", NOW(), ?, ?)',
                [$this->temporaryNumber(), $transactionId, $cashier->getId(), $method, $payment->getAmount(), $payment->getTendered(),
                 $payment->calculateChange(), $reference, $idemKey, $method === Payment::METHOD_EWALLET ? 'ewallet:' . $reference : null]
            );
            $paymentId = $this->db->lastInsertId();
            $receipt = $this->finalizeNumber('payments', 'receipt_no', $paymentId, 'OR');
            $after = $this->ledger->refresh($transactionId);
            $this->logActivity($cashier->getId(), 'payment_confirmed', $t['txn_no'] . ' ' . $receipt, 'payment', $paymentId,
                ['payment_status' => $t['payment_status'], 'paid_total' => (float) $t['paid_total']],
                ['payment_status' => $after['payment_status'], 'paid_total' => $after['paid_total'], 'amount' => $payment->getAmount(),
                 'method' => $method, 'reference' => $reference, 'receipt' => $receipt]);
            $this->db->commit();
        } catch (PDOException $e) {
            $this->db->rollBack();
            if (($e->errorInfo[1] ?? 0) === 1062) {          // unique index on reference or idempotency key: a parallel duplicate
                throw new InvalidArgumentException('This payment was already recorded. Check Payment History.');
            }
            throw $e;
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
        return ['payment' => $this->db->fetchOne('SELECT * FROM payments WHERE id = ?', [$paymentId]), 'duplicate' => false];
    }

    /**
     * Keeps a record of an e-wallet payment the Cashier could not verify (wrong or missing reference).
     * It is stored as Rejected, never counts as collected money and does not change the balance.
     */
    public function rejectEwallet(int $transactionId, float $amount, string $reference, string $reason, User $cashier): void
    {
        if (!$cashier->can('process_payment')) {
            throw new DomainException('You are not allowed to process payments.');
        }
        $reason = trim($reason);
        if (mb_strlen($reason) < 3) {
            throw new InvalidArgumentException('Enter why the payment could not be verified.');
        }
        $this->db->beginTransaction();
        try {
            $t = $this->db->fetchOne('SELECT txn_no, status FROM transactions WHERE id = ? FOR UPDATE', [$transactionId]);
            if ($t === null) {
                throw new DomainException('Transaction not found.');
            }
            $this->db->execute(
                'INSERT INTO payments (receipt_no, transaction_id, cashier_id, method, amount, tendered, reference_no, status, remarks)
                 VALUES (?, ?, ?, "ewallet", ?, ?, ?, "rejected", ?)',
                [$this->temporaryNumber(), $transactionId, $cashier->getId(), MoneyFormatter::round($amount), MoneyFormatter::round($amount),
                 strtoupper(trim($reference)), mb_substr($reason, 0, 255)]
            );
            $id = $this->db->lastInsertId();
            $this->finalizeNumber('payments', 'receipt_no', $id, 'RJ');
            $this->logActivity($cashier->getId(), 'payment_rejected', $t['txn_no'] . ' ref ' . $reference . ': ' . $reason, 'payment', $id);
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /** @return array<int,array<string,mixed>> payments of one transaction, oldest first */
    public function forTransaction(int $transactionId): array
    {
        return $this->db->fetchAll(
            'SELECT p.*, u.full_name AS cashier_name FROM payments p LEFT JOIN users u ON u.id = p.cashier_id
              WHERE p.transaction_id = ? ORDER BY p.id', [$transactionId]);
    }

    /**
     * Payment history. Filters: q, method, status, from, to, cashier_id.
     * @return array{rows:array,total:int}
     */
    public function history(array $f, int $limit = self::PAGE_SIZE, int $offset = 0): array
    {
        $where = ['1 = 1'];
        $params = [];
        if (in_array($f['method'] ?? '', ['cash', 'ewallet'], true)) {
            $where[] = 'p.method = ?';
            $params[] = $f['method'];
        }
        if (in_array($f['status'] ?? '', ['verified', 'rejected'], true)) {
            $where[] = 'p.status = ?';
            $params[] = $f['status'];
        }
        if (!empty($f['from'])) {
            $where[] = 'DATE(p.paid_at) >= ?';
            $params[] = $f['from'];
        }
        if (!empty($f['to'])) {
            $where[] = 'DATE(p.paid_at) <= ?';
            $params[] = $f['to'];
        }
        if (!empty($f['cashier_id'])) {
            $where[] = 'p.cashier_id = ?';
            $params[] = (int) $f['cashier_id'];
        }
        $q = trim((string) ($f['q'] ?? ''));
        if ($q !== '') {
            $like = '%' . CustomerService::escapeLike($q) . '%';
            $where[] = '(t.txn_no LIKE ? OR p.receipt_no LIKE ? OR c.full_name LIKE ? OR p.reference_no LIKE ?)';
            array_push($params, $like, $like, $like, $like);
        }
        $from = ' FROM payments p JOIN transactions t ON t.id = p.transaction_id LEFT JOIN customers c ON c.id = t.customer_id
                  LEFT JOIN users u ON u.id = p.cashier_id WHERE ' . implode(' AND ', $where);
        $total = (int) $this->db->fetchValue('SELECT COUNT(*)' . $from, $params);
        $rows = $this->db->fetchAll(
            'SELECT p.*, t.txn_no, t.payment_status AS txn_payment_status, c.full_name AS customer_name, u.full_name AS cashier_name' . $from
            . ' ORDER BY p.paid_at DESC, p.id DESC LIMIT ' . (int) $limit . ' OFFSET ' . (int) $offset, $params);
        return ['rows' => $rows, 'total' => $total];
    }

    /** Everything a printable receipt needs, or null. Balance is the amount still owed right after this payment. */
    public function receipt(int $paymentId): ?array
    {
        $p = $this->db->fetchOne(
            'SELECT p.*, t.txn_no, t.total, t.customer_id, t.payment_arrangement, t.submitted_at, c.full_name AS customer_name, c.phone, u.full_name AS cashier_name, ws.full_name AS assigned_staff_name
               FROM payments p JOIN transactions t ON t.id = p.transaction_id LEFT JOIN customers c ON c.id = t.customer_id
               LEFT JOIN users u ON u.id = p.cashier_id LEFT JOIN users ws ON ws.id = t.assigned_staff_id WHERE p.id = ?', [$paymentId]);
        if ($p === null) {
            return null;
        }
        $paidUpTo = (float) $this->db->fetchValue(
            'SELECT COALESCE(SUM(amount), 0) FROM payments WHERE transaction_id = ? AND status = "verified" AND id <= ?',
            [$p['transaction_id'], $paymentId]);
        $p['paid_to_date'] = MoneyFormatter::round($paidUpTo);
        $p['balance_after'] = MoneyFormatter::round(max(0.0, (float) $p['total'] - $paidUpTo));
        $p['vehicles'] = $this->db->fetchAll('SELECT * FROM transaction_vehicles WHERE transaction_id = ? ORDER BY id', [$p['transaction_id']]);
        $p['lines'] = $this->db->fetchAll('SELECT * FROM transaction_items WHERE transaction_id = ? ORDER BY id', [$p['transaction_id']]);
        return $p;
    }
}
