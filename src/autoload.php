<?php

declare(strict_types=1);

// Minimálny PSR-4 autoloader pre použitie bez `composer install` (testy, bin/peppol-dir).
spl_autoload_register(static function (string $class): void {
    $prefix = 'Santa77\\PeppolDir\\';
    if (str_starts_with($class, $prefix)) {
        $file = __DIR__ . '/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});
