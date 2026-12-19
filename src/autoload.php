<?php

declare(strict_types=1);

/**
 * Fallback PSR-4 autoloader so the tool also works from a plain git clone,
 * without `composer install`.
 */
spl_autoload_register(static function (string $class): void {
    $prefix = 'ChernegaSergiy\\Gtk4Builder\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $file = __DIR__ . '/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require $file;
    }
});
