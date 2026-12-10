<?php
declare(strict_types=1);

namespace App\Helpers;

use InvalidArgumentException;

/**
 * Stateless wash-package rules: vehicle types, sizes, the package price matrix and package
 * minutes. Add-on prices are NOT here: they live in the services table (Admin > Services) and
 * are priced by App\Services\PricingService, so there is exactly one place for each price.
 *
 * Wash package price = pricing matrix[vehicle size or motorcycle class][package]
 */
final class VehicleHelper
{
    public const VEHICLE_TYPES = ['Motorcycle', 'Hatchback', 'Sedan', 'SUV', 'Pick-up', 'Truck'];

    /** Each vehicle type's size classification. */
    public const SIZE_MAP = [
        'Motorcycle' => 'Motorcycle',
        'Hatchback'  => 'Small',
        'Sedan'      => 'Medium',
        'SUV'        => 'Large',
        'Pick-up'    => 'Extra Large',
        'Truck'      => 'Jumbo',
    ];

    public const MOTORCYCLE_CLASSES = ['Standard', 'Big Bike'];

    /** Most vehicles one customer can bring in a single transaction. */
    public const MAX_VEHICLES = 10;

    /** Package prices per pricing key (a vehicle size, or "Motorcycle <class>"). */
    public const PRICING_MATRIX = [
        'Motorcycle Standard' => ['Basic' => 100.00, 'Premium' => 200.00],
        'Motorcycle Big Bike' => ['Basic' => 150.00, 'Premium' => 300.00],
        'Small'       => ['Basic' => 200.00, 'Premium' => 600.00],
        'Medium'      => ['Basic' => 240.00, 'Premium' => 800.00],
        'Large'       => ['Basic' => 270.00, 'Premium' => 1000.00],
        'Extra Large' => ['Basic' => 320.00, 'Premium' => 1500.00],
        'Jumbo'       => ['Basic' => 370.00, 'Premium' => 2000.00],
    ];

    /** services.service_key of each package row (kept only for the transaction_items foreign key). */
    public const PACKAGE_SERVICE_KEYS = ['Basic' => 'pkg_basic', 'Premium' => 'pkg_premium'];

    public const PACKAGES = [
        'Basic' => [
            'name'        => 'Basic Wash',
            'description' => 'Interior vacuum, soap wash and dry',
            'inclusions'  => [
                ['Interior', 'Vacuum and interior wiping.'],
                ['Initial Pre-Rinse', 'Uses high-pressure water to remove loose dirt and grit.'],
                ['Soap Application', 'Covers the vehicle body with car shampoo or foam.'],
                ['Surface Wash', 'Cleans painted panels, windows, and bumpers.'],
                ['Wheel & Tire Cleaning', 'Removes brake dust and mud from rims and tires.'],
                ['Final Rinse', 'Removes remaining soap residue.'],
                ['Drying', 'Uses towels or air blowers to prevent water spots.'],
            ],
        ],
        'Premium' => [
            'name'        => 'Premium Wash',
            'description' => 'Two-bucket hand wash, degrimming and tire shine',
            'inclusions'  => [
                ['Interior', 'Vacuum and interior wiping.'],
                ['Initial Pre-Rinse', 'Uses high-pressure water to remove loose dirt and grit.'],
                ['Pre-Wash', 'Applies foam to loosen heavy dirt and road grime.'],
                ['Surface Wash', 'Uses a two-bucket hand-washing method with pH-neutral shampoo.'],
                ['Wheel & Tire Cleaning', 'Cleans rims, tires, and wheel wells using appropriate cleaning products.'],
                ['Degrimming', 'Performs light decontamination on emblems and trims to target embedded asphalt, bug residue, and iron fallout.'],
                ['Dressing', 'Applies tire shine for a polished rubber appearance.'],
                ['Drying', 'Uses towels or air blowers to prevent water spots.'],
            ],
        ],
    ];

    /**
     * Wash minutes by pricing key. Add-on minutes come from services.duration_min.
     * Estimated finish = booking time + package minutes + selected add-on minutes.
     */
    public const PACKAGE_MINUTES = [
        'Basic' => [
            'Motorcycle Standard' => 15, 'Motorcycle Big Bike' => 20,
            'Small' => 25, 'Medium' => 30, 'Large' => 35, 'Extra Large' => 40, 'Jumbo' => 50,
        ],
        'Premium' => [
            'Motorcycle Standard' => 30, 'Motorcycle Big Bike' => 40,
            'Small' => 60, 'Medium' => 75, 'Large' => 90, 'Extra Large' => 110, 'Jumbo' => 130,
        ],
    ];

    /** Size for a vehicle type, or null when the type is unknown. */
    public static function sizeFor(string $vehicleType): ?string
    {
        return self::SIZE_MAP[$vehicleType] ?? null;
    }

    /** Key into PRICING_MATRIX for a vehicle (null when invalid). */
    public static function pricingKey(string $vehicleType, ?string $motorcycleClass): ?string
    {
        $size = self::sizeFor($vehicleType);
        if ($size === null) {
            return null;
        }
        if ($vehicleType === 'Motorcycle') {
            return in_array($motorcycleClass, self::MOTORCYCLE_CLASSES, true) ? 'Motorcycle ' . $motorcycleClass : null;
        }
        return $size;
    }
}
