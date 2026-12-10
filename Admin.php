<?php
declare(strict_types=1);

namespace App\Models;

/** Full access. */
class Admin extends User
{
    public function getRole(): string     { return self::ROLE_ADMIN; }
    public function getHomePath(): string { return 'admin/index.php'; }

    public function getPermissions(): array
    {
        return [
            'create_transaction', 'view_transactions', 'edit_transaction',
            'view_customers', 'manage_customers', 'view_payments', 'release_vehicle',
            'manage_services', 'manage_users', 'manage_settings', 'view_reports', 'view_logs',
            'verify_remittance', 'view_remittances', 'transfer_assignment',
        ];
    }

    public function getTitle(): string { return 'Administrator'; }
}
