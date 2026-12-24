<?php

declare(strict_types=1);

/*
 * Autoloading. Composer's autoloader is used when vendor/ exists (CI and the
 * deploy build create it). Without it, a small PSR-4 loader for the WorldSignal
 * namespace is enough to run the API, because Phase 1 has no runtime dependencies.
 */
$composerAutoload = __DIR__ . '/vendor/autoload.php';
if (is_file($composerAutoload)) {
    require_once $composerAutoload;
} else {
    spl_autoload_register(static function (string $class): void {
        $prefix = 'WorldSignal\\';
        if (! str_starts_with($class, $prefix) || str_starts_with($class, $prefix . 'Tests\\')) {
            return;
        }
        $file = __DIR__ . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) {
            require_once $file;
        }
    });
}
