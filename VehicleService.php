<?php
declare(strict_types=1);

namespace App\Services;

use App\Database\Database;
use App\Helpers\VehicleHelper;
use App\Traits\ActivityLogTrait;
use InvalidArgumentException;

/**
 * Vehicle records. One customer owns many vehicles and every vehicle has its own id, so saving a new
 * vehicle can never overwrite another one. Transactions copy the details they need (snapshot).
 */
class VehicleService
{
    use ActivityLogTrait;

    public function __construct(private Database $db)
    {
    }

    public function find(int $id): ?array
    {
        return $this->db->fetchOne('SELECT v.*, c.full_name AS owner FROM vehicles v JOIN customers c ON c.id = v.customer_id WHERE v.id = ?', [$id]);
    }

    public function forCustomer(int $customerId): array
    {
        return $this->db->fetchAll('SELECT * FROM vehicles WHERE customer_id = ? ORDER BY id', [$customerId]);
    }

    public static function normalizePlate(string $plate): string
    {
        return strtoupper(trim((string) preg_replace('/\s+/', ' ', $plate)));
    }

    /**
     * @param array<string,mixed> $input vehicle_type, motorcycle_class, brand, model, plate_number, color
     * @return array<string,mixed> cleaned values
     * @throws InvalidArgumentException
     */
    public function clean(array $input): array
    {
        $type  = (string) ($input['vehicle_type'] ?? '');
        $class = ($input['motorcycle_class'] ?? '') !== '' ? (string) $input['motorcycle_class'] : null;
        $brand = trim((string) ($input['brand'] ?? ''));
        $model = ''; // Vehicle model is no longer collected by the Quadro Hub workflow.
        $plate = self::normalizePlate((string) ($input['plate_number'] ?? ''));
        $color = trim((string) ($input['color'] ?? ''));

        $errors = [];
        if (VehicleHelper::sizeFor($type) === null) {
            $errors[] = 'Choose the vehicle type.';
        }
        if ($type === 'Motorcycle' && !in_array($class, VehicleHelper::MOTORCYCLE_CLASSES, true)) {
            $errors[] = 'Choose Standard Motorcycle or Big Bike.';
        }
        if ($type !== 'Motorcycle') {
            $class = null;
        }
        if ($brand === '') {
            $errors[] = 'Vehicle brand is required.';
        }
        if ($plate === '') {
            $errors[] = 'Plate number is required.';
        } elseif (!preg_match('/^[A-Z0-9][A-Z0-9 -]{1,14}$/', $plate)) {
            $errors[] = 'Plate number can only contain letters, numbers, spaces and dashes (2 to 15 characters).';
        }
        if (mb_strlen($brand) > 50 || mb_strlen($color) > 30) {
            $errors[] = 'Brand or color is too long.';
        }
        if ($errors) {
            throw new InvalidArgumentException(implode(' ', $errors));
        }
        return ['vehicle_type' => $type, 'motorcycle_class' => $class, 'brand' => $brand, 'model' => $model ?: null,
                'plate_number' => $plate, 'color' => $color ?: null];
    }

    /**
     * Returns the id of this customer's vehicle with the given plate, creating it when it is new.
     * An existing vehicle is returned untouched (never overwritten by a transaction).
     */
    public function findOrCreate(int $customerId, array $input): int
    {
        $v = $this->clean($input);
        $suffix = $this->db->inTransaction() ? ' FOR UPDATE' : '';
        $existing = $this->db->fetchOne('SELECT id FROM vehicles WHERE customer_id = ? AND plate_number = ?' . $suffix, [$customerId, $v['plate_number']]);
        if ($existing !== null) {
            return (int) $existing['id'];
        }
        $other = $this->db->fetchOne('SELECT c.full_name FROM vehicles x JOIN customers c ON c.id = x.customer_id WHERE x.plate_number = ? LIMIT 1', [$v['plate_number']]);
        if ($other !== null) {
            throw new InvalidArgumentException('Plate ' . $v['plate_number'] . ' is already registered to ' . $other['full_name']
                . '. Select that customer, or ask the Admin to move the vehicle.');
        }
        $this->db->execute(
            'INSERT INTO vehicles (customer_id, vehicle_type, motorcycle_class, brand, model, plate_number, color) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$customerId, $v['vehicle_type'], $v['motorcycle_class'], $v['brand'], $v['model'], $v['plate_number'], $v['color']]
        );
        return $this->db->lastInsertId();
    }

    /** Admin edit (type, brand, color, plate). Legacy model data remains untouched. */
    public function update(int $id, array $input, int $adminId): void
    {
        $old = $this->find($id);
        if ($old === null) {
            throw new InvalidArgumentException('That vehicle does not exist.');
        }
        $v = $this->clean($input);
        if ($this->db->fetchValue('SELECT id FROM vehicles WHERE plate_number = ? AND id <> ?', [$v['plate_number'], $id]) !== null) {
            throw new InvalidArgumentException('Another vehicle already uses plate ' . $v['plate_number'] . '.');
        }
        $this->db->execute(
            'UPDATE vehicles SET vehicle_type = ?, motorcycle_class = ?, brand = ?, model = ?, plate_number = ?, color = ? WHERE id = ?',
            [$v['vehicle_type'], $v['motorcycle_class'], $v['brand'], $v['model'], $v['plate_number'], $v['color'], $id]
        );
        $this->logActivity($adminId, 'vehicle_updated', $v['plate_number'], 'vehicle', $id,
            array_intersect_key($old, $v), $v);
    }

    public function search(string $term, int $limit = 200): array
    {
        $like = '%' . CustomerService::escapeLike(trim($term)) . '%';
        return $this->db->fetchAll(
            'SELECT v.*, c.full_name AS owner, c.phone,
                    (SELECT COUNT(*) FROM transactions t WHERE t.vehicle_id = v.id) AS visits
               FROM vehicles v JOIN customers c ON c.id = v.customer_id
              WHERE v.plate_number LIKE ? OR v.brand LIKE ? OR v.model LIKE ? OR c.full_name LIKE ? OR c.phone LIKE ?
              ORDER BY v.id DESC LIMIT ' . (int) $limit,
            [$like, $like, $like, $like, $like]
        );
    }
}
