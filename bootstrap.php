<?php

declare(strict_types=1);

/**
 * bootstrap.php — autoload.
 *
 * Usa o autoloader do Composer quando disponível; caso contrário registra um
 * autoloader PSR-4 mínimo para `src/`, permitindo rodar sem `composer install`.
 */

$composerAutoload = __DIR__ . '/vendor/autoload.php';
if (is_file($composerAutoload)) {
    require_once $composerAutoload;
} else {
    spl_autoload_register(static function (string $class): void {
        $prefix = 'LucaCss\\ServerDashboard\\';
        if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
            return;
        }
        $file = __DIR__ . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) {
            require_once $file;
        }
    });
}
