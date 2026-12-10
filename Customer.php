<?php
declare(strict_types=1);

namespace App\Models;

use App\Helpers\Validator;

/**
 * A customer is only a name and a mobile number. The vehicle belongs to each transaction
 * (see TransactionVehicle), so a customer can bring a different vehicle on every visit
 * without any earlier record being overwritten.
 */
class Customer
{
    public const NAME_MAX = 100;

    private ?int $id;
    private string $fullName;
    private string $phone;

    /** Normalizes while constructing: collapsed spaces in the name, 09xxxxxxxxx for the phone. */
    public function __construct(string $fullName, string $phone, ?int $id = null)
    {
        $this->id       = $id;
        $this->fullName = trim((string) preg_replace('/\s+/u', ' ', $fullName));
        $this->phone    = Validator::normalizePhone($phone);
    }

    public static function fromRow(array $row): self
    {
        return new self((string) $row['full_name'], (string) $row['phone'], (int) $row['id']);
    }

    /** @return string[] validation errors */
    public function validate(): array
    {
        return Validator::collect(
            Validator::required($this->fullName, 'Customer name'),
            Validator::maxLength($this->fullName, self::NAME_MAX, 'Customer name'),
            Validator::phone($this->phone),
        );
    }

    public function getId(): ?int          { return $this->id; }
    public function getFullName(): string  { return $this->fullName; }
    public function getPhone(): string     { return $this->phone; }
}
