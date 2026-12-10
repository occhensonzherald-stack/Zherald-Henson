<?php
declare(strict_types=1);

namespace App\Models;

use InvalidArgumentException;

/**
 * Base class for every system user. Common data and behavior live here;
 * Admin, Cashier and Staff extend it and override the role-specific parts.
 */
abstract class User
{
    public const ROLE_ADMIN   = 'admin';
    public const ROLE_CASHIER = 'cashier';
    public const ROLE_STAFF   = 'staff';

    private int $id;
    private string $username;
    private string $password;          // private: only verifyPassword() can use it
    protected string $fullName;
    protected bool $active;

    public function __construct(array $row)
    {
        $this->id           = (int) $row['id'];
        $this->username     = (string) $row['username'];
        $this->password     = (string) ($row['password'] ?? '');
        $this->fullName     = (string) $row['full_name'];
        $this->active       = (bool) ($row['is_active'] ?? true);
    }

    /** Builds the right subclass for a database row. */
    public static function fromRow(array $row): self
    {
        switch ($row['role']) {
            case self::ROLE_ADMIN:
                return new Admin($row);
            case self::ROLE_CASHIER:
                return new Cashier($row);
            case self::ROLE_STAFF:
                return new Staff($row);
            default:
                throw new InvalidArgumentException('Unknown role: ' . $row['role']);
        }
    }

    /** @return string[] */
    public static function roles(): array
    {
        return [self::ROLE_ADMIN, self::ROLE_CASHIER, self::ROLE_STAFF];
    }

    abstract public function getRole(): string;

    /** Page the user lands on after login. */
    abstract public function getHomePath(): string;

    /** @return string[] permission keys granted to this role */
    abstract public function getPermissions(): array;

    public function getTitle(): string
    {
        return ucfirst($this->getRole());
    }

    public function can(string $permission): bool
    {
        return in_array($permission, $this->getPermissions(), true);
    }

    /** Checks a typed password against the stored password_hash() value. */
    public function verifyPassword(string $plain): bool
    {
        return $this->password !== '' && password_verify($plain, $this->password);
    }

    /** True when the stored hash should be regenerated (algorithm or cost changed). */
    public function needsPasswordRehash(): bool
    {
        return password_needs_rehash($this->password, PASSWORD_DEFAULT);
    }

    public function getId(): int
    {
        return $this->id;
    }

    public function getUsername(): string
    {
        return $this->username;
    }

    public function getFullName(): string
    {
        return $this->fullName;
    }

    public function isActive(): bool
    {
        return $this->active;
    }
}
