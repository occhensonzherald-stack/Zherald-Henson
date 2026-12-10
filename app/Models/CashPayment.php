<?php
declare(strict_types=1);

namespace App\Models;

use App\Helpers\MoneyFormatter;

class CashPayment extends Payment
{
    public function getMethod(): string { return self::METHOD_CASH; }
    public function getLabel(): string  { return 'Cash'; }

    protected function validateMethod(): array
    {
        if (MoneyFormatter::cents($this->tendered) < MoneyFormatter::cents($this->amount)) {
            return ['Cash received is less than the amount to collect.'];
        }
        return [];
    }

    public function calculateChange(): float
    {
        return MoneyFormatter::round(max(0.0, $this->tendered - $this->amount));
    }
}
