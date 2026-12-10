<?php
declare(strict_types=1);

namespace App\Models;

use ArrayIterator;
use Countable;
use IteratorAggregate;
use Traversable;

/**
 * The priced service lines for one transaction. Each line keeps the price at the time of the
 * transaction (a snapshot). Line: ['service_id', 'name', 'unit_price', 'quantity', 'minutes'].
 */
class ServiceCollection implements IteratorAggregate, Countable
{
    /** @var array<int, array{service_id:int,name:string,unit_price:float,quantity:int,minutes:int}> */
    private array $lines = [];

    public function add(int $serviceId, string $name, float $unitPrice, int $minutes = 0, int $quantity = 1): void
    {
        $this->lines[$serviceId] = [
            'service_id' => $serviceId, 'name' => $name, 'unit_price' => round($unitPrice, 2),
            'quantity' => max(1, $quantity), 'minutes' => $minutes,
        ];
    }

    public function total(): float
    {
        $total = 0.0;
        foreach ($this->lines as $line) {
            $total += $line['unit_price'] * $line['quantity'];
        }
        return round($total, 2);
    }

    public function minutes(): int
    {
        return (int) array_sum(array_map(static fn (array $l): int => $l['minutes'] * $l['quantity'], $this->lines));
    }

    public function getIterator(): Traversable { return new ArrayIterator($this->lines); }
    public function count(): int               { return count($this->lines); }
}
