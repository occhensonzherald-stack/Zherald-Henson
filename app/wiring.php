<?php
declare(strict_types=1);

/**
 * Builds the object graph for one request (constructor injection).
 * Entry points call: $app = require __DIR__ . '/../app/wiring.php';
 */

use App\Core\Config;
use App\Core\Session;
use App\Database\Database;
use App\Database\SchemaMigrator;
use App\Services\ActivityLogService;
use App\Services\AuthService;
use App\Services\CustomerService;
use App\Services\LedgerService;
use App\Services\PaymentService;
use App\Services\PricingService;
use App\Services\ReleaseService;
use App\Services\RemittanceService;
use App\Services\ReportService;
use App\Services\ServiceCatalog;
use App\Services\SettingsService;
use App\Services\TransactionService;
use App\Services\UserService;
use App\Services\VehicleService;

$db = new Database(Config::get('db'));

// Upgrades an older database once per browser session. A failure stops the request with a clear message.
if (!Session::get('schema_ok_v2')) {
    (new SchemaMigrator($db))->ensureCurrent();
    Session::set('schema_ok_v2', true);
}

$settings   = new SettingsService($db);
$ledger     = new LedgerService($db);
$customers  = new CustomerService($db);
$vehicles   = new VehicleService($db);
$catalog    = new ServiceCatalog($db);
$pricing    = new PricingService($catalog);
$remit      = new RemittanceService($db);
$txns       = new TransactionService($db, $customers, $vehicles, $pricing, $ledger);

return [
    'db'           => $db,
    'auth'         => new AuthService($db),
    'settings'     => $settings,
    'customers'    => $customers,
    'vehicles'     => $vehicles,
    'catalog'      => $catalog,
    'pricing'      => $pricing,
    'transactions' => $txns,
    'payments'     => new PaymentService($db, $ledger),
    'release'      => new ReleaseService($db, $ledger, $txns),
    'remittances'  => $remit,
    'reports'      => new ReportService($db, $remit),
    'users'        => new UserService($db),
    'logs'         => new ActivityLogService($db),
];
