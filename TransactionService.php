<?php
declare(strict_types=1);

namespace App\Services;

use App\Database\Database;
use App\Exceptions\ValidationException;
use App\Helpers\Validator;
use App\Models\Customer;
use App\Models\Transaction;
use App\Models\TransactionVehicle;
use App\Models\User;
use App\Traits\ActivityLogTrait;
use DomainException;
use InvalidArgumentException;
use PDOException;
use Throwable;

/**
 * Transactions: submission, washing progress and searching.
 * Payments and vehicle release have their own services; they keep money fields
 * correct through LedgerService.
 */
class TransactionService
{
    use ActivityLogTrait;

    private const NUMBER_RETRIES = 3;
    private const NUMBER_LOCK    = 'quadrohub_txn_number';

    private const SELECT = 'SELECT t.*, c.full_name AS customer_name, c.phone,
                                   s.full_name AS staff_name, ac.full_name AS accommodated_by_name, ws.full_name AS assigned_staff_name, os.full_name AS original_assigned_staff_name,
                                   (SELECT GROUP_CONCAT(DISTINCT pu.full_name ORDER BY pu.full_name SEPARATOR ", ") FROM payments pp JOIN users pu ON pu.id = pp.cashier_id WHERE pp.transaction_id = t.id AND pp.status = "verified") AS payment_cashier_names,
                                   vr.released_at, ru.full_name AS released_by_name,
                                   (SELECT GROUP_CONCAT(CONCAT_WS(" ", v.brand, v.plate_number) ORDER BY v.id SEPARATOR ", ")
                                      FROM transaction_vehicles v WHERE v.transaction_id = t.id) AS vehicle_label,
                                   (SELECT GROUP_CONCAT(v.plate_number ORDER BY v.id SEPARATOR ", ")
                                      FROM transaction_vehicles v WHERE v.transaction_id = t.id) AS plates,
                                   (SELECT GROUP_CONCAT(v.vehicle_type ORDER BY v.id SEPARATOR ", ")
                                      FROM transaction_vehicles v WHERE v.transaction_id = t.id) AS vehicle_types,
                                   (SELECT GROUP_CONCAT(i.service_name ORDER BY i.id SEPARATOR ", ")
                                      FROM transaction_items i WHERE i.transaction_id = t.id) AS service_names,
                                   GREATEST(0, t.total - t.paid_total) AS balance
                              FROM transactions t
                         LEFT JOIN customers c ON c.id = t.customer_id
                         LEFT JOIN users s ON s.id = t.staff_id
                         LEFT JOIN users ac ON ac.id = t.accommodated_by_id
                         LEFT JOIN users ws ON ws.id = t.assigned_staff_id
                         LEFT JOIN users os ON os.id = t.original_assigned_staff_id
                         LEFT JOIN vehicle_releases vr ON vr.transaction_id = t.id
                         LEFT JOIN users ru ON ru.id = vr.released_by';

    public function __construct(
        private Database $db,
        private CustomerService $customers,
        private VehicleService $vehicles,
        private PricingService $pricing,
        private LedgerService $ledger
    ) {
    }

    // ------------------------------------------------------------------ wizard: submit

    /** Cleans posted wizard data into the structure used for submission. */
    public function normalizeInput(array $post): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', (array) ($post['service_ids'] ?? [])))));
        $arr = (string) ($post['payment_arrangement'] ?? Transaction::ARR_NOW);
        return [
            'service_ids' => $ids,
            'customer'    => [
                'id'      => (int) ($post['customer_id'] ?? 0) ?: null,
                'name'    => trim((string) preg_replace('/\s+/u', ' ', (string) ($post['customer_name'] ?? ''))),
                'phone'   => trim((string) ($post['customer_phone'] ?? '')),
                'email'   => trim((string) ($post['customer_email'] ?? '')),
                'address' => trim((string) ($post['customer_address'] ?? '')),
            ],
            'vehicle'     => [
                'id'               => (int) ($post['vehicle_id'] ?? 0) ?: null,
                'vehicle_type'     => (string) ($post['vehicle_type'] ?? ''),
                'motorcycle_class' => (string) ($post['motorcycle_class'] ?? ''),
                'brand'            => trim((string) ($post['vehicle_brand'] ?? '')),
                'model'            => '',
                'plate_number'     => trim((string) ($post['vehicle_plate'] ?? '')),
                'color'            => trim((string) ($post['vehicle_color'] ?? '')),
            ],
            'arrangement' => in_array($arr, [Transaction::ARR_NOW, Transaction::ARR_LATER], true) ? $arr : Transaction::ARR_NOW,
            'notes'       => mb_substr(trim((string) ($post['notes'] ?? '')), 0, 255),
        ];
    }

    private function assertToken(string $token): void
    {
        if (!preg_match('/^[a-f0-9]{16,40}$/', $token)) {
            throw new InvalidArgumentException('The form expired. Reload the page and try again.');
        }
    }

    /**
     * Validates everything and, only if it all passes, turns the wizard data into a Pending
     * transaction for the Cashier. Pressing Submit twice or reloading cannot create a second transaction.
     *
     * @return array{id:int,duplicate:bool}
     * @throws ValidationException with messages grouped by wizard step
     */
    public function submit(string $token, array $data, User $actor): array
    {
        $this->assertToken($token);
        $errors = $this->validateForSubmit($data);
        if ($errors) {
            throw new ValidationException($errors);
        }
        for ($attempt = 1; ; $attempt++) {
            try {
                return $this->submitOnce($token, $data, $actor);
            } catch (PDOException $e) {
                $dup = ($e->errorInfo[1] ?? 0) === 1062;
                if (!$dup || $attempt >= self::NUMBER_RETRIES) {
                    throw $e;
                }
            }
        }
    }

    /** @return array<string,string[]> */
    private function validateForSubmit(array $data): array
    {
        $errors = [];
        $vehicle = $data['vehicle'];
        $c = $data['customer'];

        if ($data['service_ids'] === []) {
            $errors['services'][] = 'Select at least one washing service.';
        }
        if ($c['id'] !== null) {
            if ($this->customers->find((int) $c['id']) === null) {
                $errors['customer'][] = 'The selected customer no longer exists. Search again or enter a new customer.';
            }
        } else {
            $customer = new Customer($c['name'], $c['phone']);
            foreach ($customer->validate() as $m) {
                $errors['customer'][] = $m;
            }
        }
        $type = (string) $vehicle['vehicle_type'];
        $class = $vehicle['motorcycle_class'] !== '' ? (string) $vehicle['motorcycle_class'] : null;
        if ($vehicle['id'] !== null) {
            $existing = $this->vehicles->find((int) $vehicle['id']);
            if ($existing === null || ($c['id'] !== null && (int) $existing['customer_id'] !== (int) $c['id'])) {
                $errors['vehicle'][] = 'The selected vehicle does not belong to this customer.';
            } else {
                $type = $existing['vehicle_type'];
                $class = $existing['motorcycle_class'];
            }
        } else {
            try {
                $this->vehicles->clean($vehicle);
            } catch (InvalidArgumentException $e) {
                $errors['vehicle'][] = $e->getMessage();
            }
        }
        if ($data['service_ids'] !== [] && empty($errors['vehicle'])) {
            try {
                $this->pricing->quote($type, $class, $data['service_ids']);
            } catch (InvalidArgumentException $e) {
                $errors['services'][] = $e->getMessage();
            }
        }
        return $errors;
    }

    private function submitOnce(string $token, array $data, User $actor): array
    {
        // One request at a time gets the next transaction number. The lock is taken BEFORE the database
        // transaction starts and released in finally.
        if (!$this->db->acquireLock(self::NUMBER_LOCK)) {
            throw new DomainException('The system is busy saving another transaction. Please try again.');
        }
        try {
            $this->db->beginTransaction();
            try {
                $result = $this->submitLocked($token, $data, $actor);
                $this->db->commit();
                return $result;
            } catch (Throwable $e) {
                $this->db->rollBack();
                throw $e;
            }
        } finally {
            $this->db->releaseLock(self::NUMBER_LOCK);
        }
    }

    private function submitLocked(string $token, array $data, User $actor): array
    {
        $row = $this->db->fetchOne('SELECT id FROM transactions WHERE client_token = ? FOR UPDATE', [$token]);
        if ($row !== null) {
            return ['id' => (int) $row['id'], 'duplicate' => true];            // already submitted: no second transaction
        }

        // Customer: an existing customer is used as is; a new one is matched by phone so there are no duplicates.
        $c = $data['customer'];
        $customerId = $c['id'] !== null
            ? (int) $c['id']
            : $this->customers->save(new Customer($c['name'], $c['phone']), $c['email'], $c['address']);

        // Vehicle: an existing vehicle is only referenced, a new one gets its own id. Nothing is overwritten.
        $vehicleId = $data['vehicle']['id'] !== null
            ? (int) $data['vehicle']['id']
            : $this->vehicles->findOrCreate($customerId, $data['vehicle']);
        $vehicle = $this->vehicles->find($vehicleId);
        if ($vehicle === null || (int) $vehicle['customer_id'] !== $customerId) {
            throw new DomainException('The vehicle does not belong to this customer.');
        }

        // Prices are recalculated here from MySQL, never taken from the browser.
        $quote = $this->pricing->quote($vehicle['vehicle_type'], $vehicle['motorcycle_class'], $data['service_ids']);
        $now   = time();
        $txnNo = $this->nextNumber();
        $stamp = date('Y-m-d H:i:s', $now);
        $est   = date('Y-m-d H:i:s', $now + $quote['minutes'] * 60);
        $package = $quote['package_name'] === '' ? null : (str_starts_with($quote['package_name'], 'Premium') ? 'Premium' : 'Basic');

        $fields = [$txnNo, $customerId, $vehicleId, Transaction::STATUS_PENDING, $data['arrangement'], $quote['total'], $data['notes'],
                   $package, $quote['base_price'], $quote['minutes'], $est, $stamp];
        $this->db->execute(
            'INSERT INTO transactions (txn_no, customer_id, vehicle_id, status, payment_arrangement, total, notes, wash_package, base_price,
                                       est_minutes, est_completion, submitted_at, client_token, staff_id, updated_by, payment_status, release_status, accommodated_by_id, original_assigned_staff_id, assigned_staff_id)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, "unpaid", "not_released", ?, ?, ?)',
            array_merge($fields, [$token, $actor->getId(), $actor->getId(), $actor->getId(), $actor->getId(), $actor->getId()])
        );
        $id = $this->db->lastInsertId();

        $this->db->execute(
            'INSERT INTO transaction_vehicles (transaction_id, vehicle_id, vehicle_type, vehicle_size, motorcycle_class, brand, model, plate_number,
                                               wash_package, base_price, est_minutes, subtotal)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$id, $vehicleId, $vehicle['vehicle_type'], $quote['vehicle']['size'], $vehicle['motorcycle_class'], $vehicle['brand'], $vehicle['model'],
             $vehicle['plate_number'], $package ?? 'None', $quote['base_price'], $quote['minutes'], $quote['total']]
        );
        $tvId = $this->db->lastInsertId();
        foreach ($quote['lines'] as $line) {      // price snapshot: name and unit price are copied
            $this->db->execute(
                'INSERT INTO transaction_items (transaction_id, vehicle_id, service_id, service_name, unit_price, quantity) VALUES (?, ?, ?, ?, ?, ?)',
                [$id, $tvId, $line['service_id'], $line['name'], $line['unit_price'], $line['quantity']]
            );
        }
        $this->logActivity($actor->getId(), 'transaction_created', $txnNo, 'transaction', $id, null, [
            'total' => $quote['total'], 'arrangement' => $data['arrangement'], 'vehicle_id' => $vehicleId, 'customer_id' => $customerId,
            'services' => array_column(iterator_to_array($quote['lines']), 'name'),
        ]);
        return ['id' => $id, 'duplicate' => false];
    }

    /** Next number like WH-251129-0007 (the UNIQUE key is the final guard, the lock the first). */
    private function nextNumber(): string
    {
        $prefix = 'WH-' . date('ymd') . '-';
        $last = (int) $this->db->fetchValue(
            'SELECT COALESCE(MAX(CAST(SUBSTRING(txn_no, 11) AS UNSIGNED)), 0) FROM transactions WHERE txn_no LIKE ?', [$prefix . '%']);
        return $prefix . str_pad((string) ($last + 1), 4, '0', STR_PAD_LEFT);
    }

    /**
     * Transfer a washing job to another active Staff account. The creator and original washer
     * remain unchanged; every transfer is appended to an immutable assignment history.
     */
    public function transferWashingAssignment(int $transactionId, int $staffId, User $actor): void
    {
        if (!$actor->can('transfer_assignment')) {
            throw new DomainException('You are not allowed to transfer washing assignments.');
        }
        if ($transactionId < 1 || $staffId < 1) {
            throw new InvalidArgumentException('Choose a valid washing job and active Staff account.');
        }

        // Lock the transaction first, then validate status, permission and destination inside the
        // same DB transaction. This closes the race where a job could be completed mid-transfer.
        $this->db->beginTransaction();
        try {
            $row = $this->db->fetchOne(
                'SELECT id, txn_no, status, staff_id, original_assigned_staff_id, assigned_staff_id
                   FROM transactions WHERE id = ? FOR UPDATE', [$transactionId]
            );
            if ($row === null) {
                throw new DomainException('This washing transaction does not exist.');
            }
            if ($row['status'] === Transaction::STATUS_COMPLETED) {
                throw new DomainException('This washing job is already completed and can no longer be transferred.');
            }
            if (!in_array($row['status'], [Transaction::STATUS_PENDING, Transaction::STATUS_PROCESSING], true)) {
                throw new DomainException('Only Waiting or In Progress washing jobs can be transferred.');
            }
            if ($actor->getRole() === 'staff' && (int) ($row['assigned_staff_id'] ?? 0) !== $actor->getId()) {
                throw new DomainException('You can only transfer a washing job currently assigned to you.');
            }

            $staff = $this->db->fetchOne(
                'SELECT id, full_name FROM users WHERE id = ? AND role = "staff" AND is_active = 1 FOR UPDATE', [$staffId]
            );
            if ($staff === null) {
                throw new InvalidArgumentException('Choose an active Staff account.');
            }

            $fromId = (int) ($row['assigned_staff_id'] ?? $row['original_assigned_staff_id'] ?? $row['staff_id']);
            if ($fromId === $staffId) {
                throw new DomainException('This staff member is already assigned to the job.');
            }
            if (empty($row['original_assigned_staff_id'])) {
                $this->db->execute('UPDATE transactions SET original_assigned_staff_id = ? WHERE id = ?', [$fromId, $transactionId]);
            }
            $updated = $this->db->execute(
                'UPDATE transactions SET assigned_staff_id = ?, updated_by = ? WHERE id = ? AND status IN ("pending", "processing")',
                [$staffId, $actor->getId(), $transactionId]
            );
            if ($updated === 0) {
                throw new DomainException('The washing job changed and can no longer be transferred. Refresh and try again.');
            }
            $this->db->execute(
                'INSERT INTO washing_assignment_history (transaction_id, from_staff_id, to_staff_id, transferred_by, transferred_at)
                 VALUES (?, ?, ?, ?, NOW())',
                [$transactionId, $fromId, $staffId, $actor->getId()]
            );
            $this->logActivity($actor->getId(), 'washing_assignment_transferred', $row['txn_no'] . ' -> ' . $staff['full_name'],
                'transaction', $transactionId, ['assigned_staff_id' => $fromId], ['assigned_staff_id' => $staffId]);
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /** Immutable transfer history for a transaction. */
    public function assignmentHistory(int $transactionId): array
    {
        return $this->db->fetchAll(
            'SELECT h.*, f.full_name AS from_name, t.full_name AS to_name, a.full_name AS actor_name
               FROM washing_assignment_history h
          LEFT JOIN users f ON f.id = h.from_staff_id
               JOIN users t ON t.id = h.to_staff_id
               JOIN users a ON a.id = h.transferred_by
              WHERE h.transaction_id = ? ORDER BY h.transferred_at, h.id',
            [$transactionId]
        );
    }

    // ------------------------------------------------------------------ reading

    public function find(int $id): ?Transaction
    {
        $row = $this->db->fetchOne(self::SELECT . ' WHERE t.id = ?', [$id]);
        return $row === null ? null : $this->hydrate([$row])[0];
    }

    /** @param array<int,array<string,mixed>> $rows @return Transaction[] two extra queries for the whole list */
    private function hydrate(array $rows): array
    {
        $vehicles = [];
        $items = [];
        if ($rows) {
            $ids = array_map(static fn (array $r): int => (int) $r['id'], $rows);
            $in = implode(',', array_fill(0, count($ids), '?'));
            foreach ($this->db->fetchAll("SELECT * FROM transaction_vehicles WHERE transaction_id IN ($in) ORDER BY id", $ids) as $v) {
                $vehicles[(int) $v['transaction_id']][] = new TransactionVehicle($v);
            }
            foreach ($this->db->fetchAll("SELECT * FROM transaction_items WHERE transaction_id IN ($in) ORDER BY id", $ids) as $i) {
                $items[(int) $i['transaction_id']][] = $i;
            }
        }
        return array_map(
            static fn (array $r): Transaction => new Transaction($r, $items[(int) $r['id']] ?? [], $vehicles[(int) $r['id']] ?? []),
            $rows
        );
    }

    /**
     * Filtered, paged list used by every role.
     * Filters: q, status, payment_status, arrangement, method, from, to, staff_id, release_status.
     *
     * @return array{rows:array<int,array<string,mixed>>,total:int}
     */
    public function search(array $filters, User $viewer, int $limit = 25, int $offset = 0): array
    {
        $where = [];
        $params = [];
        $status = (string) ($filters['status'] ?? '');
        if (in_array($status, Transaction::statuses(), true)) {
            $where[] = 't.status = ?';
            $params[] = $status;
        }
        if (in_array($filters['payment_status'] ?? '', Transaction::paymentStatuses(), true)) {
            $where[] = 't.payment_status = ?';
            $params[] = $filters['payment_status'];
        }
        if (in_array($filters['arrangement'] ?? '', [Transaction::ARR_NOW, Transaction::ARR_LATER], true)) {
            $where[] = 't.payment_arrangement = ?';
            $params[] = $filters['arrangement'];
        }
        if (in_array($filters['release_status'] ?? '', [Transaction::REL_NOT, Transaction::REL_DONE], true)) {
            $where[] = 't.release_status = ?';
            $params[] = $filters['release_status'];
        }
        if (in_array($filters['method'] ?? '', ['cash', 'ewallet'], true)) {
            $where[] = 'EXISTS (SELECT 1 FROM payments p WHERE p.transaction_id = t.id AND p.method = ? AND p.status = "verified")';
            $params[] = $filters['method'];
        }
        if (!empty($filters['staff_id'])) {
            $where[] = 't.staff_id = ?';
            $params[] = (int) $filters['staff_id'];
        }
        if (!empty($filters['assigned_staff_id'])) {
            $where[] = 't.assigned_staff_id = ?';
            $params[] = (int) $filters['assigned_staff_id'];
        }
        if (!empty($filters['customer_id'])) {
            $where[] = 't.customer_id = ?';
            $params[] = (int) $filters['customer_id'];
        }
        if (!empty($filters['from'])) {
            $where[] = 'DATE(COALESCE(t.submitted_at, t.created_at)) >= ?';
            $params[] = $filters['from'];
        }
        if (!empty($filters['to'])) {
            $where[] = 'DATE(COALESCE(t.submitted_at, t.created_at)) <= ?';
            $params[] = $filters['to'];
        }
        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $like = '%' . CustomerService::escapeLike($q) . '%';
            $where[] = '(t.txn_no LIKE ? OR c.full_name LIKE ? OR c.phone LIKE ?
                         OR EXISTS (SELECT 1 FROM transaction_vehicles v WHERE v.transaction_id = t.id AND v.plate_number LIKE ?))';
            array_push($params, $like, $like, $like, $like);
        }
        $sqlWhere = $where ? ' WHERE ' . implode(' AND ', $where) : '';
        $total = (int) $this->db->fetchValue(
            'SELECT COUNT(*) FROM transactions t LEFT JOIN customers c ON c.id = t.customer_id' . $sqlWhere, $params);
        $rows = $this->db->fetchAll(
            self::SELECT . $sqlWhere . ' ORDER BY COALESCE(t.submitted_at, t.created_at) DESC, t.id DESC LIMIT ' . (int) $limit . ' OFFSET ' . (int) $offset,
            $params
        );
        return ['rows' => $rows, 'total' => $total];
    }

    /** Number of Pending/Processing transactions waiting for payment (Cashier notification badge). */
    public function awaitingPayment(): int
    {
        return (int) $this->db->fetchValue(
            'SELECT COUNT(*) FROM transactions WHERE status IN ("pending","processing","completed") AND payment_status <> "paid"');
    }

    /** Newest submissions for the Cashier "new from Staff" list. */
    public function recentSubmissions(int $limit = 5): array
    {
        return $this->db->fetchAll(self::SELECT . ' WHERE t.status IN ("pending","processing") AND t.payment_status = "unpaid"
            ORDER BY t.submitted_at DESC, t.id DESC LIMIT ' . (int) $limit);
    }


    /** Active jobs in the shop (vehicle not yet released), oldest first. Staff use this as their work list. */
    public function activeJobs(?int $staffId = null, int $limit = 50): array
    {
        $where = 't.status IN ("pending","processing","completed") AND t.release_status <> "released"';
        $params = [];
        if ($staffId !== null) {
            $where .= ' AND t.assigned_staff_id = ?';
            $params[] = $staffId;
        }
        return $this->db->fetchAll(self::SELECT . ' WHERE ' . $where . ' ORDER BY FIELD(t.status, "processing", "pending", "completed"), t.submitted_at ASC LIMIT ' . (int) $limit, $params);
    }

    /**
     * The Cashier's payment queue: submitted transactions that still have a balance, oldest first.
     * Filters: q (transaction no, customer, plate), arrangement, payment_status, from, to.
     */
    public function paymentQueue(array $f, int $limit = 100): array
    {
        $where = ['t.status IN ("pending","processing","completed")', 't.total - t.paid_total > 0'];
        $params = [];
        if (in_array($f['arrangement'] ?? '', [Transaction::ARR_NOW, Transaction::ARR_LATER], true)) {
            $where[] = 't.payment_arrangement = ?';
            $params[] = $f['arrangement'];
        }
        if (in_array($f['payment_status'] ?? '', [Transaction::PAY_UNPAID], true)) {
            $where[] = 't.payment_status = ?';
            $params[] = $f['payment_status'];
        }
        $q = trim((string) ($f['q'] ?? ''));
        if ($q !== '') {
            $like = '%' . CustomerService::escapeLike($q) . '%';
            $where[] = '(t.txn_no LIKE ? OR c.full_name LIKE ? OR c.phone LIKE ? OR EXISTS (SELECT 1 FROM transaction_vehicles v WHERE v.transaction_id = t.id AND v.plate_number LIKE ?))';
            array_push($params, $like, $like, $like, $like);
        }
        foreach (['from' => '>=', 'to' => '<='] as $key => $op) {
            if (!empty($f[$key])) {
                $where[] = "DATE(t.submitted_at) $op ?";
                $params[] = $f[$key];
            }
        }
        return $this->db->fetchAll(self::SELECT . ' WHERE ' . implode(' AND ', $where) . ' ORDER BY t.submitted_at ASC LIMIT ' . (int) $limit, $params);
    }

    // ------------------------------------------------------------------ progress and edits

    /**
     * Only the Staff member assigned to the job (the washer) moves it to Processing or Completed (Done).
     * One job at a time: a washer cannot start another job until the current one is Done.
     * The status never changes because of a payment.
     */
    public function changeStatus(int $id, string $newStatus, User $actor): Transaction
    {
        if (!in_array($newStatus, [Transaction::STATUS_PROCESSING, Transaction::STATUS_COMPLETED], true)) {
            throw new InvalidArgumentException('Unknown status.');
        }
        if (!$actor->can('update_progress')) {
            throw new DomainException('You are not allowed to update washing progress.');
        }
        $this->db->beginTransaction();
        try {
            $this->db->fetchValue('SELECT id FROM transactions WHERE id = ? FOR UPDATE', [$id]);
            $t = $this->find($id);
            if ($t === null) {
                throw new DomainException('Transaction not found.');
            }
            if ((int) ($t->getRow()['assigned_staff_id'] ?? 0) !== $actor->getId()) {
                throw new DomainException('You can only update washing jobs assigned to you.');
            }
            if ($newStatus === Transaction::STATUS_PROCESSING) {
                // A washer finishes (marks Done) the current unit before starting another one.
                $busy = $this->db->fetchOne(
                    'SELECT txn_no FROM transactions WHERE assigned_staff_id = ? AND status = "processing" AND id <> ? LIMIT 1',
                    [$actor->getId(), $id]
                );
                if ($busy !== null) {
                    throw new DomainException('Finish your current job (' . $busy['txn_no'] . ') and mark it Done before starting another one.');
                }
            }
            $before = $t->getStatus();
            $t->transitionTo($newStatus);                   // throws on illegal jumps
            $col = $newStatus === Transaction::STATUS_PROCESSING ? 'started_at' : 'completed_at';
            $this->db->execute("UPDATE transactions SET status = ?, $col = NOW(), updated_by = ? WHERE id = ?", [$newStatus, $actor->getId(), $id]);
            $this->ledger->refresh($id);                     // keeps payment fields in step with the new status
            $this->logActivity($actor->getId(), 'status_' . $newStatus, $t->getTxnNo(), 'transaction', $id, ['status' => $before], ['status' => $newStatus]);
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
        return $this->find($id);
    }

    /** Admin correction of notes and payment arrangement while no verified payment exists. */
    public function adminEdit(int $id, string $arrangement, string $notes, User $actor): void
    {
        if (!$actor->can('edit_transaction')) {
            throw new DomainException('Only the Admin can edit transactions.');
        }
        if (!in_array($arrangement, [Transaction::ARR_NOW, Transaction::ARR_LATER], true)) {
            throw new InvalidArgumentException('Choose Pay Now or Pay Later.');
        }
        $this->db->beginTransaction();
        try {
            $this->db->fetchValue('SELECT id FROM transactions WHERE id = ? FOR UPDATE', [$id]);
            $t = $this->find($id);
            if ($t === null || !in_array($t->getStatus(), [Transaction::STATUS_PENDING, Transaction::STATUS_PROCESSING], true)) {
                throw new DomainException('Only Pending or Processing transactions can be edited.');
            }
            if ($t->getPaidTotal() > 0) {
                throw new DomainException('This transaction already has payments, so it can no longer be edited.');
            }
            $notes = mb_substr(trim($notes), 0, 255);
            $this->db->execute('UPDATE transactions SET payment_arrangement = ?, notes = ?, updated_by = ? WHERE id = ?', [$arrangement, $notes, $actor->getId(), $id]);
            $this->logActivity($actor->getId(), 'transaction_updated', $t->getTxnNo(), 'transaction', $id,
                ['arrangement' => $t->getArrangement(), 'notes' => $t->getNotes()], ['arrangement' => $arrangement, 'notes' => $notes]);
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }
}
