<?php
declare(strict_types=1);

namespace App\Services;

use App\Database\Database;
use App\Helpers\MoneyFormatter;
use App\Models\Transaction;
use Generator;

/**
 * Every financial figure in the system comes from this class, so dashboards and reports always agree.
 *
 * Definitions (all read from real rows, nothing is hardcoded):
 *  - Total Sales          = totals of submitted transactions (billed value, paid or not)
 *  - Actual Collections   = VERIFIED payments only (Cash + E-Wallet), by payment date. Pending/rejected never count.
 *  - Outstanding Balance  = total - verified payments, for active transactions, as of now
 *  - Verified Remittance  = remittances with status Verified, by verification date
 *  - Unremitted Cash      = verified cash collections - verified remittances (all time, as of now)
 */
class ReportService
{
    private const ACTIVE = '("pending","processing","completed")';

    public function __construct(private Database $db, private RemittanceService $remittances)
    {
    }

    /** @return array{0:string,1:string} valid from/to dates */
    public static function range(array $q, string $defaultFrom, string $defaultTo): array
    {
        $ok = static fn (string $d): bool => (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) !== false;
        $from = (string) ($q['from'] ?? '');
        $to = (string) ($q['to'] ?? '');
        $from = $ok($from) ? $from : $defaultFrom;
        $to = $ok($to) ? $to : $defaultTo;
        return $from <= $to ? [$from, $to] : [$to, $from];
    }

    /** Clean filter array from the query string. */
    public static function filters(array $q, string $defaultFrom, string $defaultTo): array
    {
        [$from, $to] = self::range($q, $defaultFrom, $defaultTo);
        return [
            'from' => $from, 'to' => $to,
            'staff_id' => (int) ($q['staff_id'] ?? 0) ?: null,
            'cashier_id' => (int) ($q['cashier_id'] ?? 0) ?: null,
            'method' => in_array($q['method'] ?? '', ['cash', 'ewallet'], true) ? $q['method'] : '',
            'payment_status' => in_array($q['payment_status'] ?? '', Transaction::paymentStatuses(), true) ? $q['payment_status'] : '',
            'status' => in_array($q['status'] ?? '', [Transaction::STATUS_PENDING, Transaction::STATUS_PROCESSING, Transaction::STATUS_COMPLETED], true) ? $q['status'] : '',
            'group' => in_array($q['group'] ?? '', ['day', 'week', 'month', 'year'], true) ? $q['group'] : 'day',
        ];
    }

    /** WHERE pieces for "transactions submitted in range" honouring staff / payment / transaction status filters. */
    private function salesWhere(array $f, bool $activeOnly): array
    {
        $w = ['DATE(t.submitted_at) BETWEEN ? AND ?'];
        $p = [$f['from'], $f['to']];
        if ($activeOnly) {
            $w[] = 't.status IN ' . self::ACTIVE;
        }
        if ($f['status'] !== '') {
            $w[] = 't.status = ?';
            $p[] = $f['status'];
        }
        if ($f['staff_id']) {
            $w[] = 't.staff_id = ?';
            $p[] = $f['staff_id'];
        }
        if ($f['payment_status'] !== '') {
            $w[] = 't.payment_status = ?';
            $p[] = $f['payment_status'];
        }
        return [implode(' AND ', $w), $p];
    }

    /** WHERE pieces for verified payments by payment date. */
    private function payWhere(array $f): array
    {
        $w = ['p.status = "verified"', 'DATE(p.paid_at) BETWEEN ? AND ?'];
        $p = [$f['from'], $f['to']];
        if ($f['cashier_id']) {
            $w[] = 'p.cashier_id = ?';
            $p[] = $f['cashier_id'];
        }
        if ($f['method'] !== '') {
            $w[] = 'p.method = ?';
            $p[] = $f['method'];
        }
        if ($f['staff_id']) {
            $w[] = 't.staff_id = ?';
            $p[] = $f['staff_id'];
        }
        return [implode(' AND ', $w), $p];
    }

    /** All the separate financial totals for a period. */
    public function financial(array $f): array
    {
        [$sw, $sp] = $this->salesWhere($f, true);
        $sales = $this->db->fetchOne("SELECT COALESCE(SUM(t.total), 0) AS total, COUNT(*) AS n FROM transactions t WHERE $sw", $sp);

        [$pw, $pp] = $this->payWhere($f);
        $byMethod = ['cash' => 0.0, 'ewallet' => 0.0];
        foreach ($this->db->fetchAll("SELECT p.method, SUM(p.amount) a FROM payments p JOIN transactions t ON t.id = p.transaction_id WHERE $pw GROUP BY p.method", $pp) as $r) {
            $byMethod[$r['method']] = (float) $r['a'];
        }

        $ow = 't.status IN ' . self::ACTIVE . ' AND t.total - t.paid_total > 0';
        $op = [];
        if ($f['staff_id']) {
            $ow .= ' AND t.staff_id = ?';
            $op[] = $f['staff_id'];
        }
        $open = $this->db->fetchOne(
            "SELECT COALESCE(SUM(t.total - t.paid_total), 0) AS balance, COUNT(*) AS n
               FROM transactions t WHERE $ow", $op);

        $remW = 'status = "verified" AND DATE(verified_at) BETWEEN ? AND ?';
        $remP = [$f['from'], $f['to']];
        if ($f['cashier_id']) {
            $remW .= ' AND cashier_id = ?';
            $remP[] = $f['cashier_id'];
        }
        $remitted = (float) $this->db->fetchValue("SELECT COALESCE(SUM(amount), 0) FROM remittances WHERE $remW", $remP);

        $collections = $byMethod['cash'] + $byMethod['ewallet'];
        return [
            'total_sales'        => MoneyFormatter::round((float) $sales['total']),
            'transactions'       => (int) $sales['n'],
            'collections'        => MoneyFormatter::round($collections),
            'cash'               => MoneyFormatter::round($byMethod['cash']),
            'ewallet'            => MoneyFormatter::round($byMethod['ewallet']),
            'outstanding'        => MoneyFormatter::round((float) $open['balance']),
            'outstanding_count'  => (int) $open['n'],
            'verified_remitted'  => MoneyFormatter::round($remitted),
            'unremitted_cash'    => $this->remittances->unremitted($f['cashier_id']),
        ];
    }

    /** Sales (billed) and collections (verified) per day / week / month / year. @return array<int,array{label:string,sales:float,collections:float}> */
    public function series(array $f): array
    {
        $fmt = ['day' => '%Y-%m-%d', 'week' => '%x-W%v', 'month' => '%Y-%m', 'year' => '%Y'][$f['group']] ?? '%Y-%m-%d';
        $out = [];
        [$sw, $sp] = $this->salesWhere($f, true);
        foreach ($this->db->fetchAll("SELECT DATE_FORMAT(t.submitted_at, '$fmt') AS k, SUM(t.total) AS v FROM transactions t WHERE $sw GROUP BY k", $sp) as $r) {
            $out[$r['k']]['sales'] = (float) $r['v'];
        }
        [$pw, $pp] = $this->payWhere($f);
        foreach ($this->db->fetchAll("SELECT DATE_FORMAT(p.paid_at, '$fmt') AS k, SUM(p.amount) AS v FROM payments p JOIN transactions t ON t.id = p.transaction_id WHERE $pw GROUP BY k", $pp) as $r) {
            $out[$r['k']]['collections'] = (float) $r['v'];
        }
        ksort($out);
        $rows = [];
        foreach ($out as $k => $v) {
            $rows[] = ['label' => $k, 'sales' => $v['sales'] ?? 0.0, 'collections' => $v['collections'] ?? 0.0];
        }
        return $rows;
    }

    /** Collections per cashier (verified payments). */
    public function cashierCollections(array $f): array
    {
        [$pw, $pp] = $this->payWhere($f);
        return $this->db->fetchAll(
            "SELECT u.id, u.full_name, COUNT(*) AS payments,
                    COALESCE(SUM(CASE WHEN p.method = 'cash' THEN p.amount END), 0) AS cash,
                    COALESCE(SUM(CASE WHEN p.method = 'ewallet' THEN p.amount END), 0) AS ewallet,
                    SUM(p.amount) AS total
               FROM payments p JOIN transactions t ON t.id = p.transaction_id JOIN users u ON u.id = p.cashier_id
              WHERE $pw GROUP BY u.id, u.full_name ORDER BY total DESC", $pp);
    }

    /** Washing performance is attributed to the actual assigned washer, separately from the creator. */
    public function staffTransactions(array $f): array
    {
        $staffFilter = '';
        $params = [
            $f['from'], $f['to'], $f['from'], $f['to'],
            $f['from'], $f['to'], $f['from'], $f['to'],
            $f['from'], $f['to'], $f['from'], $f['to'],
            $f['from'], $f['to'], $f['from'], $f['to'],
        ];
        if (!empty($f['staff_id'])) {
            $staffFilter = ' AND u.id = ?';
            $params[] = (int) $f['staff_id'];
        }
        return $this->db->fetchAll(
            "SELECT u.id, u.full_name,
                    (SELECT COUNT(*) FROM transactions t WHERE t.assigned_staff_id = u.id AND DATE(t.submitted_at) BETWEEN ? AND ?) AS assigned_jobs,
                    (SELECT COUNT(*) FROM transactions t WHERE t.assigned_staff_id = u.id AND t.status = 'completed' AND DATE(t.submitted_at) BETWEEN ? AND ?) AS completed_transactions,
                    (SELECT COUNT(*) FROM transaction_vehicles tv JOIN transactions t ON t.id = tv.transaction_id
                      WHERE t.assigned_staff_id = u.id AND t.status = 'completed' AND DATE(t.submitted_at) BETWEEN ? AND ?) AS vehicles_washed,
                    (SELECT COUNT(*) FROM transaction_vehicles tv JOIN transactions t ON t.id = tv.transaction_id
                      WHERE t.accommodated_by_id = u.id AND DATE(t.submitted_at) BETWEEN ? AND ?) AS vehicles_accommodated,
                    (SELECT COALESCE(SUM(t.total), 0) FROM transactions t WHERE t.assigned_staff_id = u.id AND DATE(t.submitted_at) BETWEEN ? AND ?) AS service_value,
                    (SELECT COUNT(*) FROM washing_assignment_history h WHERE h.to_staff_id = u.id AND DATE(h.transferred_at) BETWEEN ? AND ?) AS transferred_in,
                    (SELECT COUNT(*) FROM washing_assignment_history h WHERE h.from_staff_id = u.id AND DATE(h.transferred_at) BETWEEN ? AND ?) AS transferred_out,
                    (SELECT GROUP_CONCAT(DISTINCT ti.service_name ORDER BY ti.service_name SEPARATOR ', ')
                       FROM transaction_items ti JOIN transactions t ON t.id = ti.transaction_id
                      WHERE t.assigned_staff_id = u.id AND DATE(t.submitted_at) BETWEEN ? AND ?) AS services_performed
               FROM users u WHERE u.role = 'staff'$staffFilter
              ORDER BY completed_transactions DESC, assigned_jobs DESC, u.full_name",
            $params
        );
    }

    public function outstandingList(array $f, int $limit = 100): array
    {
        $w = 't.status IN ' . self::ACTIVE . ' AND t.total - t.paid_total > 0';
        $p = [];
        if ($f['staff_id'] ?? null) {
            $w .= ' AND t.staff_id = ?';
            $p[] = $f['staff_id'];
        }
        return $this->db->fetchAll(
            "SELECT t.id, t.txn_no, t.submitted_at, t.status, t.payment_status, t.payment_arrangement, t.total, t.paid_total,
                    t.total - t.paid_total AS balance, c.full_name AS customer_name, c.phone
               FROM transactions t LEFT JOIN customers c ON c.id = t.customer_id
              WHERE $w ORDER BY t.submitted_at ASC LIMIT " . (int) $limit, $p);
    }

    public function popularServices(array $f, int $limit = 10): array
    {
        [$sw, $sp] = $this->salesWhere($f, true);
        return $this->db->fetchAll(
            "SELECT i.service_name, SUM(i.quantity) AS qty, SUM(i.quantity * i.unit_price) AS revenue
               FROM transaction_items i JOIN transactions t ON t.id = i.transaction_id
              WHERE $sw GROUP BY i.service_name ORDER BY qty DESC, revenue DESC LIMIT " . (int) $limit, $sp);
    }

    public function statusCounts(array $f): array
    {
        $out = array_fill_keys([Transaction::STATUS_PENDING, Transaction::STATUS_PROCESSING, Transaction::STATUS_COMPLETED], 0);
        foreach ($this->db->fetchAll('SELECT status, COUNT(*) n FROM transactions WHERE DATE(submitted_at) BETWEEN ? AND ? GROUP BY status',
            [$f['from'], $f['to']]) as $r) {
            $out[$r['status']] = (int) $r['n'];
        }
        return $out;
    }

    /** Streams CSV lines of the sales table (generator, chunked). */
    public function csvLines(array $f, TransactionService $transactions, \App\Models\User $viewer): Generator
    {
        yield "Transaction,Submitted,Customer,Phone,Vehicle,Services,Accommodated By,Created By,Original Washer,Actual Washer,Paid / Received By,Status,Payment Status,Total,Paid,Balance\n";
        for ($offset = 0; ; $offset += 200) {
            $page = $transactions->search($f, $viewer, 200, $offset);
            foreach ($page['rows'] as $r) {
                $fields = [$r['txn_no'], $r['submitted_at'], $r['customer_name'], $r['phone'], $r['vehicle_label'], $r['service_names'], $r['accommodated_by_name'], $r['staff_name'], $r['original_assigned_staff_name'], $r['assigned_staff_name'], $r['payment_cashier_names'],
                           $r['status'], $r['payment_status'], $r['total'], $r['paid_total'], $r['balance']];
                yield implode(',', array_map(static fn ($v): string => self::csvCell((string) $v), $fields)) . "\n";
            }
            if (count($page['rows']) < 200) {
                return;
            }
        }
    }

    private static function csvCell(string $value): string
    {
        if ($value !== '' && strpos("=+-@\t\r", $value[0]) !== false) {
            $value = "'" . $value;               // stops spreadsheet formulas typed into names or notes
        }
        return '"' . str_replace('"', '""', $value) . '"';
    }

    // ------------------------------------------------------------------ cashier

    /** Cards and lists for the Cashier dashboard. */
    public function cashierDashboard(int $cashierId): array
    {
        $today = date('Y-m-d');
        $mine = $this->db->fetchOne(
            'SELECT COALESCE(SUM(amount), 0) AS total,
                    COALESCE(SUM(CASE WHEN method = "cash" THEN amount END), 0) AS cash,
                    COALESCE(SUM(CASE WHEN method = "ewallet" THEN amount END), 0) AS ewallet,
                    COALESCE(SUM(method = "cash"), 0) AS cash_n, COALESCE(SUM(method = "ewallet"), 0) AS ewallet_n
               FROM payments WHERE status = "verified" AND cashier_id = ? AND DATE(paid_at) = ?', [$cashierId, $today]);
        $queue = $this->db->fetchOne(
            'SELECT COUNT(*) AS n, COALESCE(SUM(total - paid_total), 0) AS balance FROM transactions
              WHERE status IN ' . self::ACTIVE . ' AND total - paid_total > 0');
        $paidToday = (int) $this->db->fetchValue(
            'SELECT COUNT(DISTINCT t.id) FROM transactions t JOIN payments p ON p.transaction_id = t.id
              WHERE t.payment_status = "paid" AND p.status = "verified" AND p.cashier_id = ? AND DATE(p.paid_at) = ?', [$cashierId, $today]);
        return [
            'collections_today' => MoneyFormatter::round((float) $mine['total']),
            'cash_today'        => MoneyFormatter::round((float) $mine['cash']),
            'ewallet_today'     => MoneyFormatter::round((float) $mine['ewallet']),
            'cash_count'        => (int) $mine['cash_n'],
            'ewallet_count'     => (int) $mine['ewallet_n'],
            'pending_payments'  => (int) $queue['n'],
            'pending_balance'   => MoneyFormatter::round((float) $queue['balance']),
            'transactions_today' => (int) $this->db->fetchValue('SELECT COUNT(*) FROM transactions WHERE status IN ' . self::ACTIVE . ' AND DATE(submitted_at) = ?', [$today]),
            'paid_today'        => $paidToday,
            'unremitted'        => $this->remittances->unremitted($cashierId),
            'available'         => $this->remittances->availableCash($cashierId),
            'latest_remittance' => $this->remittances->latestFor($cashierId),
        ];
    }

    /** The Cashier's daily closing report for one date. */
    public function dailyClosing(int $cashierId, string $date): array
    {
        $pay = $this->db->fetchOne(
            'SELECT COALESCE(SUM(CASE WHEN method = "cash" THEN amount END), 0) AS cash,
                    COALESCE(SUM(CASE WHEN method = "ewallet" THEN amount END), 0) AS ewallet,
                    COALESCE(SUM(amount), 0) AS total, COUNT(*) AS n
               FROM payments WHERE status = "verified" AND cashier_id = ? AND DATE(paid_at) = ?', [$cashierId, $date]);
        $rem = $this->db->fetchOne(
            'SELECT COALESCE(SUM(CASE WHEN status IN ("submitted","verified") THEN amount END), 0) AS sent,
                    COALESCE(SUM(CASE WHEN status = "verified" THEN amount END), 0) AS verified
               FROM remittances WHERE cashier_id = ? AND DATE(created_at) = ?', [$cashierId, $date]);
        $tx = $this->db->fetchOne(
            'SELECT COUNT(*) AS n, COALESCE(SUM(payment_status = "paid"), 0) AS paid, COALESCE(SUM(payment_status = "unpaid"), 0) AS unpaid,
                    COALESCE(SUM(total - paid_total), 0) AS balance
               FROM transactions WHERE status IN ' . self::ACTIVE . ' AND DATE(submitted_at) = ?', [$date]);
        return [
            'date' => $date,
            'cash' => MoneyFormatter::round((float) $pay['cash']), 'ewallet' => MoneyFormatter::round((float) $pay['ewallet']),
            'total' => MoneyFormatter::round((float) $pay['total']), 'payments' => (int) $pay['n'],
            'remitted' => MoneyFormatter::round((float) $rem['sent']), 'remitted_verified' => MoneyFormatter::round((float) $rem['verified']),
            'unremitted' => $this->remittances->unremitted($cashierId),
            'transactions' => (int) $tx['n'], 'paid' => (int) $tx['paid'], 'unpaid' => (int) $tx['unpaid'],
            'outstanding' => MoneyFormatter::round((float) $tx['balance']),
        ];
    }

    /** Collections for the cashier's own payments in a date range, one row per verified payment. */
    public function cashierPayments(int $cashierId, string $from, string $to): array
    {
        return $this->db->fetchAll(
            'SELECT p.*, t.txn_no, c.full_name AS customer_name FROM payments p JOIN transactions t ON t.id = p.transaction_id
               LEFT JOIN customers c ON c.id = t.customer_id
              WHERE p.cashier_id = ? AND p.status = "verified" AND DATE(p.paid_at) BETWEEN ? AND ? ORDER BY p.paid_at DESC', [$cashierId, $from, $to]);
    }
}
