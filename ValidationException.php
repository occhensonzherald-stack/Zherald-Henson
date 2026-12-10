<?php
declare(strict_types=1);

namespace App\Exceptions;

use InvalidArgumentException;

/** Carries validation messages grouped by wizard step: services, customer, vehicle, payment. */
class ValidationException extends InvalidArgumentException
{
    /** @param array<string,string[]> $errors */
    public function __construct(private array $errors)
    {
        parent::__construct(implode(' ', array_merge(...array_values($errors ?: [[]]))));
    }

    /** @return array<string,string[]> */
    public function errors(): array
    {
        return $this->errors;
    }
}
