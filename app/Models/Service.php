<?php
declare(strict_types=1);

namespace App\Models;

use App\Traits\FormatCurrencyTrait;

/**
 * One washing service or offer. "by_size" services (the Basic and Premium packages) are priced by
 * vehicle size from service_prices; "fixed" services (add-ons) use their own price.
 */
class Service
{
    use FormatCurrencyTrait;

    private int $id;
    private array $row;

    public function __construct(array $row)
    {
        $this->id  = (int) $row['id'];
        $this->row = $row;
    }

    public function getId(): int             { return $this->id; }
    public function getKey(): string         { return (string) $this->row['service_key']; }
    public function getName(): string        { return (string) $this->row['name']; }
    public function getDescription(): string { return (string) ($this->row['description'] ?? ''); }
    public function getPrice(): float        { return (float) $this->row['price']; }
    public function getDurationMin(): int    { return (int) $this->row['duration_min']; }
    public function isActive(): bool         { return (bool) $this->row['is_active']; }
    public function isBySize(): bool         { return ($this->row['pricing_mode'] ?? 'fixed') === 'by_size'; }

    /** "₱200.00" or "from ₱100.00" for size-priced services. */
    public function priceLabel(): string
    {
        return ($this->isBySize() ? 'from ' : '') . $this->money($this->getPrice());
    }
}
