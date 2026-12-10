<?php
declare(strict_types=1);

namespace App\Models;

/** Wash crew / front staff. Creates transactions and updates washing progress; never touches payments. */
class Staff extends User
{
    public function getRole(): string     { return self::ROLE_STAFF; }
    public function getHomePath(): string { return 'staff/index.php'; }

    public function getPermissions(): array
    {
        return ['create_transaction', 'update_progress', 'view_transactions', 'view_customers', 'transfer_assignment'];
    }

    public function getTitle(): string { return 'Staff'; }
}
