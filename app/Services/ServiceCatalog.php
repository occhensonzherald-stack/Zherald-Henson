<?php
declare(strict_types=1);

namespace App\Services;

use App\Database\Database;
use App\Helpers\MoneyFormatter;
use App\Helpers\Validator;
use App\Helpers\VehicleHelper;
use App\Models\Service;
use App\Traits\ActivityLogTrait;
use InvalidArgumentException;

/**
 * Admin-managed washing services and prices. MySQL is the only source of prices: the wizard shows
 * them, PricingService prices every order from the same rows, and every transaction copies the price
 * into its own lines, so later price changes never alter old transactions.
 */
class ServiceCatalog
{
    use ActivityLogTrait;

    public const MAX_PRICE = 100000.00;

    public function __construct(private Database $db)
    {
    }

    /** @return Service[] */
    public function all(bool $activeOnly = false): array
    {
        $sql = 'SELECT * FROM services' . ($activeOnly ? ' WHERE is_active = 1' : '') . ' ORDER BY is_active DESC, sort_order, id';
        return array_map(static fn (array $r): Service => new Service($r), $this->db->fetchAll($sql));
    }

    public function find(int $id): ?Service
    {
        $row = $this->db->fetchOne('SELECT * FROM services WHERE id = ?', [$id]);
        return $row === null ? null : new Service($row);
    }

    /** @return array<int,array<string,float>> service id => [pricing key => price] */
    public function sizePrices(): array
    {
        $out = [];
        foreach ($this->db->fetchAll('SELECT service_id, pricing_key, price FROM service_prices') as $r) {
            $out[(int) $r['service_id']][$r['pricing_key']] = (float) $r['price'];
        }
        return $out;
    }

    /** Price of a service for a pricing key (a vehicle size or "Motorcycle Standard"...); null if it cannot be priced. */
    public function priceFor(Service $service, ?string $pricingKey, ?array $sizePrices = null): ?float
    {
        if (!$service->isBySize()) {
            return $service->getPrice();
        }
        if ($pricingKey === null) {
            return null;
        }
        $sizePrices ??= $this->sizePrices();
        return $sizePrices[$service->getId()][$pricingKey] ?? null;
    }

    public function save(array $input, int $userId, ?int $id = null): int
    {
        $name     = trim((string) ($input['name'] ?? ''));
        $desc     = trim((string) ($input['description'] ?? ''));
        $icon     = mb_substr(trim((string) ($input['icon'] ?? '')), 0, 4);
        $duration = (int) ($input['duration_min'] ?? 0);
        $existing = $id !== null ? $this->find($id) : null;
        $bySize   = $existing?->isBySize() ?? false;
        $price    = $bySize ? $existing->getPrice() : MoneyFormatter::round((float) ($input['price'] ?? 0));

        $errors = Validator::collect(
            Validator::required($name, 'Service name'),
            Validator::maxLength($name, 100, 'Service name'),
            Validator::maxLength($desc, 255, 'Description'),
            $bySize ? null : Validator::amount($price, 'Price'),
            $price > self::MAX_PRICE ? 'Price cannot be more than ' . MoneyFormatter::format(self::MAX_PRICE) . '.' : null,
            $duration < 1 || $duration > 600 ? 'Minutes must be between 1 and 600.' : null,
        );
        if ($id !== null && $existing === null) {
            $errors[] = 'That service does not exist.';
        }
        if ($name !== '' && (int) $this->db->fetchValue(
            'SELECT COUNT(*) FROM services WHERE LOWER(name) = LOWER(?) AND id <> ?', [$name, $id ?? 0]) > 0) {
            $errors[] = 'Another service already uses that name.';
        }
        if ($errors) {
            throw new InvalidArgumentException(implode(' ', $errors));
        }

        if ($id === null) {
            $this->db->execute(
                'INSERT INTO services (service_key, name, description, icon, price, duration_min, sort_order) VALUES (?, ?, ?, ?, ?, ?, 100)',
                [$this->newKey($name), $name, $desc, $icon, $price, $duration]
            );
            $id = $this->db->lastInsertId();
            $this->logActivity($userId, 'service_created', $name, 'service', $id, null, ['name' => $name, 'price' => $price]);
        } else {
            $this->db->execute('UPDATE services SET name = ?, description = ?, icon = ?, price = ?, duration_min = ? WHERE id = ?',
                [$name, $desc, $icon, $price, $duration, $id]);
            $this->logActivity($userId, 'service_updated', $name, 'service', $id,
                ['name' => $existing->getName(), 'price' => $existing->getPrice()], ['name' => $name, 'price' => $price]);
        }
        return $id;
    }

    /** Updates the per-vehicle-size prices of a package service. Old transactions keep their saved prices. */
    public function saveSizePrices(int $serviceId, array $posted, int $userId): void
    {
        $service = $this->find($serviceId);
        if ($service === null || !$service->isBySize()) {
            throw new InvalidArgumentException('That service is not priced by vehicle size.');
        }
        $old = $this->sizePrices()[$serviceId] ?? [];
        $new = [];
        foreach (array_keys(VehicleHelper::PRICING_MATRIX) as $key) {
            $value = MoneyFormatter::round((float) ($posted[$key] ?? 0));
            if ($value <= 0 || $value > self::MAX_PRICE) {
                throw new InvalidArgumentException("Enter a price between 0.01 and " . number_format(self::MAX_PRICE) . " for $key.");
            }
            $new[$key] = $value;
        }
        $this->db->beginTransaction();
        try {
            foreach ($new as $key => $value) {
                $this->db->execute('INSERT INTO service_prices (service_id, pricing_key, price) VALUES (?, ?, ?)
                                    ON DUPLICATE KEY UPDATE price = VALUES(price)', [$serviceId, $key, $value]);
            }
            $this->db->execute('UPDATE services SET price = ? WHERE id = ?', [min($new), $serviceId]);
            $this->logActivity($userId, 'service_prices_updated', $service->getName(), 'service', $serviceId, $old, $new);
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    public function toggle(int $id, int $userId): void
    {
        $service = $this->find($id);
        if ($service === null) {
            throw new InvalidArgumentException('That service does not exist.');
        }
        $this->db->execute('UPDATE services SET is_active = 1 - is_active WHERE id = ?', [$id]);
        $this->logActivity($userId, $service->isActive() ? 'service_deactivated' : 'service_activated', $service->getName(), 'service', $id,
            ['active' => $service->isActive()], ['active' => !$service->isActive()]);
    }

    private function newKey(string $name): string
    {
        $base = substr(trim((string) preg_replace('/[^a-z0-9]+/', '_', strtolower($name)), '_') ?: 'service', 0, 30);
        $key  = $base;
        for ($n = 2; $this->db->fetchValue('SELECT 1 FROM services WHERE service_key = ?', [$key]) !== null; $n++) {
            $key = $base . '_' . $n;
        }
        return $key;
    }
}
