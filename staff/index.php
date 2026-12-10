<?php
declare(strict_types=1);

require __DIR__ . '/../app/bootstrap.php';

use App\Controllers\StaffController;
use App\Middleware\AuthMiddleware;
use App\Models\User;

$app  = require __DIR__ . '/../app/wiring.php';
$user = (new AuthMiddleware($app['auth']))->requireRole(User::ROLE_STAFF);

(new StaffController($app, $user))->handle((string) ($_GET['page'] ?? ''));
