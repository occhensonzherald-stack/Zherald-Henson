<?php
declare(strict_types=1);

namespace App\Services;

use App\Database\Database;
use App\Helpers\MoneyFormatter;
use App\Models\User;
use App\Traits\ActivityLogTrait;
use App\Traits\NumberingTrait;
use DomainException;
use InvalidArgumentException;
use Throwable;

/**
 * Cash remittance from Cashier to Admin. Only physical cash counts: E-Wallet payments are never part of it.
 *
 *   Unremitted Cash = verified cash collections - verified cash remittances
 *
 * Statuses: pending (saved by the Cashier, not sent), submitted (waiting for Admin), verified, rejected.
 * A Cashier can never verify or reject a remittance (no permission, and never their own).
 */
class RemittanceService
{
    use ActivityLogTrait;
    use NumberingTrait;

    public function __construct(private Database $db)
    {
    }

    /** Verified cash this cashier collected that is not yet part of any pending/submitted/verified remittance. */
    public function availableCash(int $cashierId): array
    {
        $row = $this->db->fetchOne(
            'SELECT COALESCE(SUM(amount), 0) AS total, COUNT(*) AS n, MIN(paid_at) AS first_at FROM payments
              WHERE cashier_id = ? AND method = "cash" AND status = "verified" AND remittance_id IS NULL', [$cashierId]);
        return ['total' => MoneyFormatter::round((float) $row['total']), 'count' => (int) $row['n'], 'first_at' => $row['first_at']];
    }

    /** Cash still short from verified remittances, less settlements already sent. A settlement has expected_amount 0. */
    public function shortage(int $cashierId): float
    {
        return MoneyFormatter::round(max(0.0, (float) $this->db->fetchValue(
            'SELECT COALESCE(SUM(expected_amount - amount), 0) FROM remittances
              WHERE cashier_id = ? AND (status = "verified" OR (expected_amount = 0 AND status IN ("pending","submitted")))', [$cashierId])));
    }

    /** Unremitted cash by the report formula for one cashier (or all cashiers when null). */
    public function unremitted(?int $cashierId = null): float
    {
        $p = $cashierId === null ? [] : [$cashierId];
        $f = $cashierId === null ? '' : ' AND cashier_id = ?';
        $cash = (float) $this->db->fetchValue('SELECT COALESCE(SUM(amount), 0) FROM payments WHERE method = "cash" AND status = "verified"' . $f, $p);
        $done = (float) $this->db->fetchValue('SELECT COALESCE(SUM(amount), 0) FROM remittances WHERE status = "verified"' . $f, $p);
        return MoneyFormatter::round($cash - $done);
    }

    /**
     * The Cashier counts the cash, enters the actual amount, and either saves it (pending) or sends it to Admin.
     * All of the cashier's unremitted cash payments are attached to this remittance.
     */
    public function create(User $cashier, float $actual, string $remarks, bool $submitNow): int
    {
        if (!$cashier->can('submit_remittance')) {
            throw new DomainException('Only a Cashier can submit remittances.');
        }
        $actual = MoneyFormatter::round($actual);
        $remarks = trim($remarks);
        $this->db->beginTransaction();
        try {
            $this->db->fetchValue('SELECT id FROM users WHERE id = ? FOR UPDATE', [$cashier->getId()]);   // one remittance at a time per cashier
            $payments = $this->db->fetchAll(
                'SELECT id, amount FROM payments WHERE cashier_id = ? AND method = "cash" AND status = "verified" AND remittance_id IS NULL FOR UPDATE',
                [$cashier->getId()]);
            $short = $payments ? 0.0 : $this->shortage($cashier->getId());
            if (!$payments && $short <= 0) {
                throw new DomainException('There is no unremitted cash to submit.');
            }
            $expected = MoneyFormatter::round(array_sum(array_map(static fn (array $p): float => (float) $p['amount'], $payments)));
            if (MoneyFormatter::cents($actual) <= 0) {
                throw new InvalidArgumentException('Enter the actual cash amount you are remitting.');
            }
            if (MoneyFormatter::cents($actual) > MoneyFormatter::cents($payments ? $expected : $short)) {
                throw new InvalidArgumentException('You cannot remit more than the recorded cash of ' . MoneyFormatter::format($payments ? $expected : $short) . '.');
            }
            if (MoneyFormatter::cents($actual) !== MoneyFormatter::cents($payments ? $expected : $short) && mb_strlen($remarks) < 3) {
                throw new InvalidArgumentException('The amount is different from the recorded cash. Explain the difference in the remarks.');
            }
            $this->db->execute(
                'INSERT INTO remittances (remittance_no, cashier_id, expected_amount, amount, status, remarks, submitted_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?)',
                [$this->temporaryNumber(), $cashier->getId(), $expected, $actual, $submitNow ? 'submitted' : 'pending',
                 $remarks === '' ? null : mb_substr($remarks, 0, 255), $submitNow ? date('Y-m-d H:i:s') : null]
            );
            $id = $this->db->lastInsertId();
            $no = $this->finalizeNumber('remittances', 'remittance_no', $id, 'REM');
            $in = implode(',', array_fill(0, count($payments), '?'));
            if ($payments) $this->db->execute("UPDATE payments SET remittance_id = ? WHERE id IN ($in)", array_merge([$id], array_column($payments, 'id')));
            $this->logActivity($cashier->getId(), $submitNow ? 'remittance_submitted' : 'remittance_saved', $no, 'remittance', $id, null,
                ['expected' => $expected, 'amount' => $actual, 'status' => $submitNow ? 'submitted' : 'pending']);
            $this->db->commit();
            return $id;
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /** Sends a saved (pending) remittance to the Admin. */
    public function submit(int $id, User $cashier): void
    {
        $this->db->beginTransaction();
        try {
            $r = $this->db->fetchOne('SELECT * FROM remittances WHERE id = ? FOR UPDATE', [$id]);
            if ($r === null || (int) $r['cashier_id'] !== $cashier->getId()) {
                throw new DomainException('Remittance not found.');
            }
            if ($r['status'] !== 'pending') {
                throw new DomainException('Only a pending remittance can be submitted.');
            }
            $this->db->execute('UPDATE remittances SET status = "submitted", submitted_at = NOW() WHERE id = ?', [$id]);
            $this->logActivity($cashier->getId(), 'remittance_submitted', $r['remittance_no'], 'remittance', $id, ['status' => 'pending'], ['status' => 'submitted']);
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /** Admin confirms the cash was received (verify) or refuses it (reject, remarks required). */
    public function review(int $id, bool $verify, string $remarks, User $admin): void
    {
        if (!$admin->can('verify_remittance')) {
            throw new DomainException('Only the Admin can verify remittances.');
        }
        $remarks = trim($remarks);
        if (!$verify && mb_strlen($remarks) < 3) {
            throw new InvalidArgumentException('Enter the reason for rejecting this remittance.');
        }
        $this->db->beginTransaction();
        try {
            $r = $this->db->fetchOne('SELECT * FROM remittances WHERE id = ? FOR UPDATE', [$id]);
            if ($r === null) {
                throw new DomainException('Remittance not found.');
            }
            if ((int) $r['cashier_id'] === $admin->getId()) {
                throw new DomainException('You cannot review your own remittance.');
            }
            if ($r['status'] !== 'submitted') {
                throw new DomainException('Only a submitted remittance can be verified or rejected.');
            }
            $status = $verify ? 'verified' : 'rejected';
            $this->db->execute('UPDATE remittances SET status = ?, admin_id = ?, admin_remarks = ?, verified_at = NOW() WHERE id = ?',
                [$status, $admin->getId(), $remarks === '' ? null : mb_substr($remarks, 0, 255), $id]);
            if (!$verify) {                                   // the cash goes back to the cashier's "available to remit" pool
                $this->db->execute('UPDATE payments SET remittance_id = NULL WHERE remittance_id = ?', [$id]);
            }
            $this->logActivity($admin->getId(), $verify ? 'remittance_verified' : 'remittance_rejected', $r['remittance_no'] . ($remarks ? ': ' . $remarks : ''),
                'remittance', $id, ['status' => 'submitted'], ['status' => $status, 'amount' => (float) $r['amount'], 'remarks' => $remarks]);
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    public function find(int $id): ?array
    {
        return $this->db->fetchOne(
            'SELECT r.*, c.full_name AS cashier_name, a.full_name AS admin_name FROM remittances r
               JOIN users c ON c.id = r.cashier_id LEFT JOIN users a ON a.id = r.admin_id WHERE r.id = ?', [$id]);
    }

    /** Cash payments included in a remittance (for the Admin to review). */
    public function payments(int $remittanceId): array
    {
        return $this->db->fetchAll(
            'SELECT p.*, t.txn_no, c.full_name AS customer_name FROM payments p JOIN transactions t ON t.id = p.transaction_id
               LEFT JOIN customers c ON c.id = t.customer_id WHERE p.remittance_id = ? ORDER BY p.paid_at', [$remittanceId]);
    }

    /**
     * Filters: cashier_id, status, from, to (by creation date).
     * @return array{rows:array,total:int}
     */
    public function history(array $f, int $limit = 25, int $offset = 0): array
    {
        $where = ['1 = 1'];
        $params = [];
        if (!empty($f['cashier_id'])) {
            $where[] = 'r.cashier_id = ?';
            $params[] = (int) $f['cashier_id'];
        }
        if (in_array($f['status'] ?? '', ['pending', 'submitted', 'verified', 'rejected'], true)) {
            $where[] = 'r.status = ?';
            $params[] = $f['status'];
        }
        if (!empty($f['from'])) {
            $where[] = 'DATE(r.created_at) >= ?';
            $params[] = $f['from'];
        }
        if (!empty($f['to'])) {
            $where[] = 'DATE(r.created_at) <= ?';
            $params[] = $f['to'];
        }
        $from = ' FROM remittances r JOIN users c ON c.id = r.cashier_id LEFT JOIN users a ON a.id = r.admin_id WHERE ' . implode(' AND ', $where);
        return [
            'total' => (int) $this->db->fetchValue('SELECT COUNT(*)' . $from, $params),
            'rows'  => $this->db->fetchAll('SELECT r.*, c.full_name AS cashier_name, a.full_name AS admin_name' . $from
                . ' ORDER BY r.created_at DESC, r.id DESC LIMIT ' . (int) $limit . ' OFFSET ' . (int) $offset, $params),
        ];
    }

    public function latestFor(int $cashierId): ?array
    {
        return $this->db->fetchOne('SELECT * FROM remittances WHERE cashier_id = ? ORDER BY id DESC LIMIT 1', [$cashierId]);
    }
}
