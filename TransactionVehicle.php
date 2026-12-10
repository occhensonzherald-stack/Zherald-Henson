<?php
declare(strict_types=1);

namespace App\Models;

/** The vehicle as it was when the transaction was made (a snapshot, so later edits never change old receipts). */
class TransactionVehicle
{
    /** @param array<string,mixed> $row transaction_vehicles row */
    public function __construct(private array $row)
    {
    }

    public function getId(): int                 { return (int) $this->row['id']; }
    public function getVehicleId(): ?int         { return isset($this->row['vehicle_id']) ? (int) $this->row['vehicle_id'] : null; }
    public function getType(): string            { return (string) ($this->row['vehicle_type'] ?? ''); }
    public function getSize(): string            { return (string) ($this->row['vehicle_size'] ?? ''); }
    public function getMotorcycleClass(): string { return (string) ($this->row['motorcycle_class'] ?? ''); }
    public function getBrand(): string           { return (string) ($this->row['brand'] ?? ''); }
    public function getModel(): string           { return (string) ($this->row['model'] ?? ''); }
    public function getPlate(): string           { return (string) ($this->row['plate_number'] ?? ''); }

    /** "SUV / Large" or "Motorcycle / Big Bike". */
    public function getLabel(): string
    {
        $detail = $this->getType() === 'Motorcycle' && $this->getMotorcycleClass() !== '' ? $this->getMotorcycleClass() : $this->getSize();
        return $detail === '' ? $this->getType() : $this->getType() . ' / ' . $detail;
    }

    /** "Toyota Vios · ABC 1234 (Sedan / Medium)". */
    public function getDescription(): string
    {
        $name = trim($this->getBrand() . ' ' . $this->getModel());
        $plate = $this->getPlate() !== '' ? ' · ' . $this->getPlate() : '';
        return trim($name . $plate) !== '' ? trim($name . $plate) . ' (' . $this->getLabel() . ')' : $this->getLabel();
    }
}
