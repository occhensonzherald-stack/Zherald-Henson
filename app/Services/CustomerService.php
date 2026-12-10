<?php
declare(strict_types=1);

namespace App\Services;

use App\Database\Database;
use App\Helpers\Validator;
use App\Models\Customer;
use App\Traits\ActivityLogTrait;
use InvalidArgumentException;
use PDOException;

/** Customer records. A customer is a person; their vehicles live in the vehicles table (VehicleService). */
class CustomerService
{
    use ActivityLogTrait;

    public function __construct(private Database $db)
    {
    }

    public function find(int $id): ?array
    {
        return $this->db->fetchOne('SELECT * FROM customers WHERE id = ?', [$id]);
    }

    /**
     * Saves a customer and returns the id. The same phone number is the same customer (no duplicates).
     * A returning customer is never overwritten by a typo: the name is only filled in when it was empty,
     * Admin edits names through update().
     */
    public function save(Customer $customer, ?string $email = null, ?string $address = null): int
    {
        $errors = $customer->validate();
        if ($errors) {
            throw new InvalidArgumentException(implode(' ', $errors));
        }
        $email = $this->cleanEmail($email);
        $address = $address === null ? null : (mb_substr(trim($address), 0, 255) ?: null);

        $id = $this->lockedIdByPhone($customer->getPhone());
        if ($id === null) {
            try {
                $this->db->execute('INSERT INTO customers (full_name, phone, email, address) VALUES (?, ?, ?, ?)',
                    [$customer->getFullName(), $customer->getPhone(), $email, $address]);
                return $this->db->lastInsertId();
            } catch (PDOException $e) {                        // someone saved the same phone a moment ago
                $id = $this->lockedIdByPhone($customer->getPhone());
                if ($id === null) {
                    throw $e;
                }
            }
        }
        $this->db->execute('UPDATE customers SET email = COALESCE(email, ?), address = COALESCE(address, ?) WHERE id = ?', [$email, $address, $id]);
        return $id;
    }

    /** Admin edit of a customer record. */
    public function update(int $id, array $input, int $adminId): void
    {
        $old = $this->find($id);
        if ($old === null) {
            throw new InvalidArgumentException('That customer does not exist.');
        }
        $customer = new Customer((string) ($input['full_name'] ?? ''), (string) ($input['phone'] ?? ''), $id);
        $errors = $customer->validate();
        if ($errors) {
            throw new InvalidArgumentException(implode(' ', $errors));
        }
        $email = $this->cleanEmail($input['email'] ?? null);
        $address = mb_substr(trim((string) ($input['address'] ?? '')), 0, 255) ?: null;
        if ($this->db->fetchValue('SELECT id FROM customers WHERE phone = ? AND id <> ?', [$customer->getPhone(), $id]) !== null) {
            throw new InvalidArgumentException('Another customer already uses that phone number.');
        }
        $this->db->execute('UPDATE customers SET full_name = ?, phone = ?, email = ?, address = ? WHERE id = ?',
            [$customer->getFullName(), $customer->getPhone(), $email, $address, $id]);
        $this->logActivity($adminId, 'customer_updated', $customer->getFullName(), 'customer', $id,
            ['name' => $old['full_name'], 'phone' => $old['phone']], ['name' => $customer->getFullName(), 'phone' => $customer->getPhone()]);
    }

    private function cleanEmail(mixed $email): ?string
    {
        $email = trim((string) $email);
        if ($email === '') {
            return null;
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 100) {
            throw new InvalidArgumentException('Enter a valid email address or leave it blank.');
        }
        return $email;
    }

    private function lockedIdByPhone(string $phone): ?int
    {
        $suffix = $this->db->inTransaction() ? ' FOR UPDATE' : '';
        $id = $this->db->fetchValue('SELECT id FROM customers WHERE phone = ? ORDER BY id LIMIT 1' . $suffix, [$phone]);
        return $id === null ? null : (int) $id;
    }

    /** Customers with visit counts, money actually paid and vehicle counts. */
    public function search(string $term, int $limit = 100): array
    {
        $like = '%' . self::escapeLike(trim($term)) . '%';
        return $this->db->fetchAll(
            'SELECT c.*,
                    (SELECT COUNT(*) FROM transactions t WHERE t.customer_id = c.id AND 1=1) AS visits,
                    (SELECT COALESCE(SUM(t.paid_total), 0) FROM transactions t WHERE t.customer_id = c.id) AS paid,
                    (SELECT COALESCE(SUM(GREATEST(0, t.total - t.paid_total)), 0) FROM transactions t
                      WHERE t.customer_id = c.id AND t.status IN ("pending","processing","completed")) AS balance,
                    (SELECT COUNT(*) FROM vehicles v WHERE v.customer_id = c.id) AS vehicle_count,
                    (SELECT GROUP_CONCAT(CONCAT(v.vehicle_type, IF(v.plate_number IS NULL, "", CONCAT(" ", v.plate_number))) ORDER BY v.id SEPARATOR ", ")
                       FROM vehicles v WHERE v.customer_id = c.id) AS vehicles,
                    (SELECT MAX(t.submitted_at) FROM transactions t WHERE t.customer_id = c.id) AS last_visit
               FROM customers c
              WHERE c.full_name LIKE ? OR c.phone LIKE ?
                 OR EXISTS (SELECT 1 FROM vehicles v WHERE v.customer_id = c.id AND v.plate_number LIKE ?)
              ORDER BY c.created_at DESC, c.id DESC LIMIT ' . (int) $limit,
            [$like, $like, $like]
        );
    }

    /** Quick lookup for the wizard: up to 8 matches with their vehicles. */
    public function lookup(string $term): array
    {
        $term = trim($term);
        if (mb_strlen($term) < 2) {
            return [];
        }
        $like = '%' . self::escapeLike($term) . '%';
        $rows = $this->db->fetchAll(
            'SELECT DISTINCT c.id, c.full_name, c.phone, c.email, c.address FROM customers c
              LEFT JOIN vehicles v ON v.customer_id = c.id
              WHERE c.full_name LIKE ? OR c.phone LIKE ? OR v.plate_number LIKE ? ORDER BY c.full_name LIMIT 8',
            [$like, $like, $like]
        );
        foreach ($rows as &$row) {
            $row['vehicles'] = $this->db->fetchAll(
                'SELECT id, vehicle_type, motorcycle_class, brand, model, plate_number, color FROM vehicles WHERE customer_id = ? ORDER BY id',
                [(int) $row['id']]
            );
        }
        return $rows;
    }

    public static function escapeLike(string $term): string
    {
        return addcslashes($term, '\\%_');
    }
}
