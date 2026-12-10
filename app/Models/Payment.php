<?php
declare(strict_types=1);

namespace App\Models;

use App\Helpers\MoneyFormatter;
use App\Interfaces\PaymentInterface;
use InvalidArgumentException;

/**
 * Abstract base for payment methods. Shared rules live here; CashPayment and EWalletPayment
 * add their own (polymorphism through PaymentInterface).
 *
 * The amount is always the whole remaining balance (no partial payments). $tendered is cash handed over; for e-wallet it equals the amount.
 */
abstract class Payment implements PaymentInterface
{
    public const METHOD_CASH    = 'cash';
    public const METHOD_EWALLET = 'ewallet';

    public const STATUS_VERIFIED = 'verified';
    public const STATUS_REJECTED = 'rejected';

    protected float $amount;
    protected float $tendered;
    protected string $reference;

    public function __construct(float $amount, float $tendered = 0.0, string $reference = '')
    {
        $this->amount    = MoneyFormatter::round($amount);
        $this->tendered  = MoneyFormatter::round($tendered);
        $this->reference = trim($reference);
    }

    public static function make(string $method, float $amount, float $tendered = 0.0, string $reference = ''): self
    {
        return match ($method) {
            self::METHOD_CASH    => new CashPayment($amount, $tendered, $reference),
            self::METHOD_EWALLET => new EWalletPayment($amount, $amount, $reference),
            default              => throw new InvalidArgumentException('Choose Cash or E-Wallet.'),
        };
    }

    /** @return array<string,string> code => label */
    public static function methods(): array
    {
        return [self::METHOD_CASH => 'Cash', self::METHOD_EWALLET => 'E-Wallet'];
    }

    /** Template method: shared checks first, then the method's own checks. */
    final public function validate(): array
    {
        if (MoneyFormatter::cents($this->amount) <= 0) {
            return ['Enter an amount greater than zero.'];
        }
        return $this->validateMethod();
    }

    /** @return string[] */
    abstract protected function validateMethod(): array;

    public function calculateChange(): float
    {
        return 0.0;
    }

    public function getReference(): string { return $this->reference; }
    public function getAmount(): float     { return $this->amount; }
    public function getTendered(): float   { return $this->tendered; }
}
