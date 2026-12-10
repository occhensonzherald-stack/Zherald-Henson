<?php
declare(strict_types=1);

namespace App\Models;

use App\Helpers\MoneyFormatter;
use DomainException;

/**
 * One customer job. Transaction status (the washing) and payment status (the money) are separate fields.
 * Status and amounts are private so they only change through methods that enforce the rules.
 */
class Transaction
{
    public const STATUS_PENDING    = 'pending';
    public const STATUS_PROCESSING = 'processing';
    public const STATUS_COMPLETED  = 'completed';

    public const PAY_UNPAID  = 'unpaid';
    public const PAY_PAID    = 'paid';

    public const ARR_NOW   = 'pay_now';
    public const ARR_LATER = 'pay_later';

    public const REL_NOT   = 'not_released';
    public const REL_DONE  = 'released';

    private int $id;
    private string $status;
    /** @var TransactionVehicle[] */
    private array $vehicles;

    /**
     * @param array<string,mixed> $row joined transaction row
     * @param array<int,array<string,mixed>> $lines transaction_items rows (price snapshots)
     * @param TransactionVehicle[] $vehicles
     */
    public function __construct(private array $row, private array $lines = [], array $vehicles = [])
    {
        $this->id       = (int) $row['id'];
        $this->status   = (string) $row['status'];
        $this->vehicles = array_values($vehicles);
    }

    /** @return string[] */
    public static function statuses(): array
    {
        return [self::STATUS_PENDING, self::STATUS_PROCESSING, self::STATUS_COMPLETED];
    }

    public static function statusLabel(string $status): string
    {
        return match ($status) {
            self::STATUS_PENDING    => 'Pending',
            self::STATUS_PROCESSING => 'Processing',
            self::STATUS_COMPLETED  => 'Completed',
            default                 => ucfirst($status),
        };
    }

    /** @return string[] */
    public static function paymentStatuses(): array
    {
        return [self::PAY_UNPAID, self::PAY_PAID];
    }

    public static function paymentLabel(string $status): string
    {
        return match ($status) {
            self::PAY_UNPAID  => 'Unpaid',
            self::PAY_PAID    => 'Paid',
            default           => ucfirst($status),
        };
    }

    public static function arrangementLabel(string $arrangement): string
    {
        return $arrangement === self::ARR_LATER ? 'Pay Later' : 'Pay Now';
    }

    public static function releaseLabel(string $status): string
    {
        return match ($status) {
            self::REL_DONE  => 'Released',
            default         => 'Not Released',
        };
    }

    /** Statuses this transaction may move to from its current one. */
    public function allowedTransitions(): array
    {
        return match ($this->status) {
            self::STATUS_PENDING    => [self::STATUS_PROCESSING],
            self::STATUS_PROCESSING => [self::STATUS_COMPLETED],
            default                 => [],
        };
    }

    /** The only way to change the status in memory; rejects illegal jumps. */
    public function transitionTo(string $status): void
    {
        if (!in_array($status, $this->allowedTransitions(), true)) {
            throw new DomainException(sprintf('A %s transaction cannot become %s.',
                strtolower(self::statusLabel($this->status)), strtolower(self::statusLabel($status))));
        }
        $this->status = $status;
    }

    // -- money (all comparisons in centavos) ------------------------------------------------------

    public function getTotal(): float       { return MoneyFormatter::round((float) $this->row['total']); }
    public function getPaidTotal(): float   { return MoneyFormatter::round((float) ($this->row['paid_total'] ?? 0)); }

    /** Total - verified payments, never below zero. */
    public function getBalance(): float
    {
        return MoneyFormatter::round(max(0.0, $this->getTotal() - $this->getPaidTotal()));
    }

    // -- rules ------------------------------------------------------------------------------------

    public function isPayable(): bool
    {
        return in_array($this->status, [self::STATUS_PENDING, self::STATUS_PROCESSING, self::STATUS_COMPLETED], true)
            && MoneyFormatter::cents($this->getBalance()) > 0;
    }

    /** All four release conditions except the final confirmation by an authorized user. */
    public function isEligibleForRelease(): bool
    {
        return $this->status === self::STATUS_COMPLETED
            && $this->getPaymentStatus() === self::PAY_PAID
            && MoneyFormatter::cents($this->getBalance()) === 0
            && $this->getReleaseStatus() !== self::REL_DONE;
    }

    /** Plain-language reasons a vehicle cannot be released yet. */
    public function releaseBlockers(): array
    {
        if ($this->getReleaseStatus() === self::REL_DONE) {
            return ['Already released.'];
        }
        $why = [];
        if ($this->status !== self::STATUS_COMPLETED) {
            $why[] = 'Washing is ' . strtolower(self::statusLabel($this->status)) . ', not completed.';
        }
        if ($this->getPaymentStatus() !== self::PAY_PAID) {
            $why[] = 'Payment is ' . strtolower(self::paymentLabel($this->getPaymentStatus())) . '.';
        }
        if (MoneyFormatter::cents($this->getBalance()) > 0) {
            $why[] = 'Remaining balance is ' . MoneyFormatter::format($this->getBalance()) . '.';
        }
        return $why;
    }

    // -- getters ----------------------------------------------------------------------------------

    public function getId(): int                  { return $this->id; }
    public function getTxnNo(): string            { return (string) ($this->row['txn_no'] ?? '') ; }
    public function getStatus(): string           { return $this->status; }
    public function getPaymentStatus(): string    { return (string) ($this->row['payment_status'] ?? self::PAY_UNPAID); }
    public function getArrangement(): string      { return (string) ($this->row['payment_arrangement'] ?? self::ARR_NOW); }
    public function getReleaseStatus(): string    { return (string) ($this->row['release_status'] ?? self::REL_NOT); }
    public function getNotes(): string            { return (string) ($this->row['notes'] ?? ''); }
    public function getStaffId(): ?int            { return isset($this->row['staff_id']) ? (int) $this->row['staff_id'] : null; }
    public function getStaffName(): string        { return (string) ($this->row['staff_name'] ?? ''); }
    public function getAssignedStaffName(): string { return (string) ($this->row['assigned_staff_name'] ?? ''); }
    public function getCustomerName(): string     { return (string) ($this->row['customer_name'] ?? ''); }
    public function getPhone(): string            { return (string) ($this->row['phone'] ?? ''); }
    public function getVehicleId(): ?int          { return isset($this->row['vehicle_id']) ? (int) $this->row['vehicle_id'] : null; }
    public function getSubmittedAt(): ?string     { return $this->row['submitted_at'] ?? null; }
    public function getReleasedAt(): ?string      { return $this->row['released_at'] ?? null; }
    public function getReleasedByName(): string   { return (string) ($this->row['released_by_name'] ?? ''); }
    public function getRow(): array               { return $this->row; }

    /** @return array<int,array<string,mixed>> service lines with their saved price snapshots */
    public function getLines(): array             { return $this->lines; }

    /** @return TransactionVehicle[] */
    public function getVehicles(): array          { return $this->vehicles; }

    public function getVehicleLabel(): string
    {
        return implode(', ', array_map(static fn (TransactionVehicle $v): string => $v->getDescription(), $this->vehicles));
    }
}
