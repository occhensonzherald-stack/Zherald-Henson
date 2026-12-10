<?php
declare(strict_types=1);

namespace App\Models;

/** Receives transactions from Staff, takes payments, releases completed and paid vehicles, remits cash. Cannot manage accounts or approve remittances. */
class Cashier extends User
{
    public function getRole(): string     { return self::ROLE_CASHIER; }
    public function getHomePath(): string { return 'cashier/index.php'; }

    public function getPermissions(): array
    {
        return [
            'view_transactions', 'view_customers', 'view_payments', 'process_payment',
            'cashier_reports', 'submit_remittance', 'release_vehicle',
        ];
    }
}
