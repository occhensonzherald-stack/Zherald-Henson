<?php
declare(strict_types=1);

namespace App\Interfaces;

/** Contract every payment method follows. PaymentService depends on this, never on a concrete class. */
interface PaymentInterface
{
    public function getMethod(): string;
    public function getLabel(): string;
    /** @return string[] validation errors (empty when valid) */
    public function validate(): array;
    public function getAmount(): float;
    public function getTendered(): float;
    public function calculateChange(): float;
    public function getReference(): string;
}
