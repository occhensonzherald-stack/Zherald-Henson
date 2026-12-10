<?php
declare(strict_types=1);

/**
 * Upgrades plain-text passwords to password_hash() values from the command line:
 *     php database/scripts/hash_passwords.php
 * (The app does the same automatically on first load; this is for people who ran
 * update_multi_vehicle.sql by hand and want to do it before opening the site.)
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Run this from the command line.');
}
require __DIR__ . '/../../app/autoload.php';

use App\Database\Database;
use App\Database\SchemaMigrator;

$config = require __DIR__ . '/../../config/config.php';
$count  = (new SchemaMigrator(new Database($config['db'])))->hashLegacyPasswords();
echo "Upgraded $count plain-text password(s).\n";
