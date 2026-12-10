<?php
declare(strict_types=1);

/**
 * Loaded by every entry point: autoloading, config, session, timezone.
 */
require __DIR__ . '/autoload.php';

use App\Core\Config;
use App\Core\Session;

Config::load(__DIR__ . '/../config/config.php');
date_default_timezone_set((string) Config::get('timezone', 'Asia/Manila'));
Session::start();

/** Short HTML-escape helper used by all views. */
function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

/**
 * Relative URL to a project file. Every entry file (public, admin, cashier,
 * staff) sits one folder below the project root, so "../" always reaches the
 * root. This works in any folder or URL; no base path setting is needed.
 */
function url(string $path = ''): string
{
    return '../' . ltrim($path, '/');
}

set_exception_handler(static function (Throwable $e): void {
    http_response_code(500);
    // Setup problems (App\Exceptions\SetupException) carry a safe, actionable message; anything else is logged only.
    $message = $e instanceof \App\Exceptions\SetupException ? $e->getMessage() : 'Something went wrong. Please try again.';
    error_log('[QUADRO HUB] ' . get_class($e) . ': ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    echo '<!doctype html><meta charset="utf-8"><title>QUADRO HUB error</title>'
       . '<body style="font-family:system-ui;background:#050505;color:#f4f4f4;display:grid;place-items:center;min-height:100vh;margin:0">'
       . '<div style="max-width:32rem;padding:2rem;border:1px solid #ffffff33;border-radius:16px;background:#ffffff14">'
       . '<h1 style="margin-top:0">QUADRO HUB cannot start</h1><p>' . e($message) . '</p></div>';
});
