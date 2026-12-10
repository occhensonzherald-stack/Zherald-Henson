<?php
declare(strict_types=1);

namespace App\Traits;

use App\Helpers\MoneyFormatter;

/** Gives any class a money() helper without repeating formatting code. */
trait FormatCurrencyTrait
{
    protected function money(float|int|string $amount): string
    {
        return MoneyFormatter::format((float) $amount);
    }
}
