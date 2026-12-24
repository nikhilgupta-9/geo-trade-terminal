<?php

declare(strict_types=1);

/*
 * WorldSignal API front controller. Every /api/* request lands here
 * (see .htaccess). Nothing else in this folder is PHP.
 */

use WorldSignal\Bootstrap;
use WorldSignal\Config\Config;
use WorldSignal\Errors\ErrorHandler;
use WorldSignal\Http\JsonResponse;
use WorldSignal\Http\Request;

// PHP's built-in dev server (npm run dev / composer serve): let it serve real files.
if (PHP_SAPI === 'cli-server') {
    $file = __DIR__ . parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    if ($file !== __FILE__ && is_file($file)) {
        return false;
    }
}

require __DIR__ . '/../backend/bootstrap.php';

/*
 * Where the .env file is. On Hostinger it lives OUTSIDE public_html and its path
 * is given with `SetEnv WORLDSIGNAL_ENV_FILE /home/<user>/worldsignal-private/.env`
 * in .htaccess (Apache/LiteSpeed may expose it with a REDIRECT_ prefix after a rewrite).
 * For local development a worldsignal/.env file next to backend/ is used.
 */
$envFile = null;
foreach (['WORLDSIGNAL_ENV_FILE', 'REDIRECT_WORLDSIGNAL_ENV_FILE'] as $name) {
    $candidate = $_SERVER[$name] ?? getenv($name);
    if (is_string($candidate) && $candidate !== '') {
        $envFile = $candidate;
        break;
    }
}
if ($envFile === null && is_file(__DIR__ . '/../.env')) {
    $envFile = __DIR__ . '/../.env';
}

try {
    [$app, $container] = Bootstrap::create($envFile);
} catch (Throwable $e) {
    // Configuration is broken: log the reason, show nothing internal.
    error_log('[worldsignal] bootstrap failed: ' . $e->getMessage());
    JsonResponse::error(500, 'INTERNAL_ERROR', ErrorHandler::GENERIC_MESSAGE)
        ->withHeader('X-Content-Type-Options', 'nosniff')
        ->withHeader('Cache-Control', 'no-store')
        ->send();
    exit;
}

/** @var Config $config */
$config = $container->get(Config::class);
/** @var ErrorHandler $errorHandler */
$errorHandler = $container->get(ErrorHandler::class);
$errorHandler->register();

$request = Request::fromGlobals($_SERVER, $_GET, (string) file_get_contents('php://input'), $config->appBasePath);
$response = $app->handle($request);
$response->send($request->method() !== 'HEAD');
