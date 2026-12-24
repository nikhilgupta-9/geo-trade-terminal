<?php

declare(strict_types=1);

use WorldSignal\Controllers\HealthController;
use WorldSignal\Controllers\MetaController;
use WorldSignal\Routing\Router;

/**
 * API routes. Phase 1 has only platform endpoints; business modules
 * (auth, products, trade data, ...) are added in later phases.
 */
return static function (Router $router): void {
    $router->group('/api/v1', static function (Router $r): void {
        $r->get('/health', [HealthController::class, 'show'], 'health');
        $r->get('/meta', [MetaController::class, 'show'], 'meta');
    });
};
