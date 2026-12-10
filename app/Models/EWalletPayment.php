<?php
declare(strict_types=1);

namespace App\Models;

/** E-wallet (GCash, Maya...). The cashier must check the reference in the wallet app before saving. */
class EWalletPayment extends Payment
{
    public function getMethod(): string { return self::METHOD_EWALLET; }
    public function getLabel(): string  { return 'E-Wallet'; }

    protected function validateMethod(): array
    {
        return preg_match('/^[A-Za-z0-9\-]{6,30}$/', $this->reference)
            ? []
            : ['Enter the e-wallet reference number (6 to 30 letters or digits).'];
    }
}
