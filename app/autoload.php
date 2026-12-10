<?php
/**
 * PSR-4 style autoloader for the App\ namespace.
 * Used when Composer is not installed (plain XAMPP). If vendor/autoload.php
 * exists (after `composer dump-autoload`), Composer is used instead.
 */
$composer = __DIR__ . '/../vendor/autoload.php';
if (is_file($composer)) {
    require $composer;
    return;
}

spl_autoload_register(static function (string $class): void {
    $prefix = 'App\\';
    if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
        return;
    }
    $relative = substr($class, strlen($prefix));
    $file = __DIR__ . '/' . str_replace('\\', '/', $relative) . '.php';
    if (is_file($file)) {
        require $file;
    }
});
