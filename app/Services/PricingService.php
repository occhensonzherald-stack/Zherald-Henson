<?php
declare(strict_types=1);

namespace App\Services;

use App\Helpers\MoneyFormatter;
use App\Helpers\VehicleHelper;
use App\Models\ServiceCollection;
use InvalidArgumentException;

/**
 * The only place an order is priced.
 *   total = sum of the selected services' prices (package price depends on the vehicle size)
 * The browser shows the same numbers (clientConfig) but every saved amount is recalculated here from MySQL.
 */
class PricingService
{
    public function __construct(private ServiceCatalog $catalog)
    {
    }

    /**
     * @param mixed $serviceIds posted service ids
     * @return array{lines:ServiceCollection,total:float,minutes:int,vehicle:array,package_name:string,base_price:float}
     * @throws InvalidArgumentException with a user-facing message
     */
    public function quote(string $vehicleType, ?string $motorcycleClass, mixed $serviceIds): array
    {
        if (!is_array($serviceIds) || $serviceIds === []) {
            throw new InvalidArgumentException('Select at least one washing service.');
        }
        $key = VehicleHelper::pricingKey($vehicleType, $motorcycleClass);
        $size = VehicleHelper::sizeFor($vehicleType);
        if ($key === null || $size === null) {
            throw new InvalidArgumentException('Choose a valid vehicle type' . ($vehicleType === 'Motorcycle' ? ' and motorcycle class.' : '.'));
        }

        $active = [];
        foreach ($this->catalog->all(true) as $service) {
            $active[$service->getId()] = $service;
        }
        $sizePrices = $this->catalog->sizePrices();
        $lines   = new ServiceCollection();
        $packages = 0;
        $base    = 0.0;
        $packageName = '';
        foreach (array_unique(array_map('intval', $serviceIds)) as $id) {
            $service = $active[$id] ?? null;
            if ($service === null) {
                throw new InvalidArgumentException('A selected service is no longer available. Please review your selection.');
            }
            $price = $this->catalog->priceFor($service, $key, $sizePrices);
            if ($price === null) {
                throw new InvalidArgumentException($service->getName() . ' has no price for ' . $key . '. Ask the Admin to set it.');
            }
            $minutes = $service->getDurationMin();
            if ($service->isBySize()) {
                $packages++;
                $base = $price;
                $packageName = $service->getName();
                $pkg = array_search($service->getKey(), VehicleHelper::PACKAGE_SERVICE_KEYS, true);
                $minutes = $pkg !== false ? (VehicleHelper::PACKAGE_MINUTES[$pkg][$key] ?? $minutes) : $minutes;
            }
            $lines->add($service->getId(), $service->getName(), $price, $minutes);
        }
        if ($packages === 0) {
            throw new InvalidArgumentException('Choose Basic Wash or Premium Wash as the main washing service.');
        }
        if ($packages > 1) {
            throw new InvalidArgumentException('Choose either Basic Wash or Premium Wash, not both.');
        }
        return [
            'lines' => $lines, 'total' => MoneyFormatter::round($lines->total()), 'minutes' => $lines->minutes(),
            'vehicle' => ['type' => $vehicleType, 'class' => $motorcycleClass, 'size' => $size, 'key' => $key],
            'package_name' => $packageName, 'base_price' => $base,
        ];
    }

    /** Data handed to the wizard script so totals update live; the server still recalculates. */
    public function clientConfig(): array
    {
        $services = [];
        $sizePrices = $this->catalog->sizePrices();
        foreach ($this->catalog->all(true) as $s) {
            $services[] = [
                'id' => $s->getId(), 'bySize' => $s->isBySize(), 'price' => $s->getPrice(),
                'sizePrices' => $sizePrices[$s->getId()] ?? new \stdClass(), 'name' => $s->getName(), 'minutes' => $s->getDurationMin(),
            ];
        }
        return ['services' => $services, 'sizeMap' => VehicleHelper::SIZE_MAP, 'classes' => VehicleHelper::MOTORCYCLE_CLASSES];
    }
}
