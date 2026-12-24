<?php

declare(strict_types=1);

namespace WorldSignal;

use WorldSignal\Config\Config;
use WorldSignal\Config\Env;
use WorldSignal\Controllers\HealthController;
use WorldSignal\Controllers\MetaController;
use WorldSignal\Database\Database;
use WorldSignal\Errors\ErrorHandler;
use WorldSignal\Logging\Logger;
use WorldSignal\Routing\Router;

/** Wires configuration, services and routes into an App. Shared by the web entry point and tests. */
final class Bootstrap
{
    public const BACKEND_DIR = __DIR__ . '/..';

    /**
     * @param array<string, string>|null $processEnv override for tests; defaults to getenv()
     * @return array{0: App, 1: Container}
     */
    public static function create(?string $envFile, ?array $processEnv = null): array
    {
        $env = Env::load($envFile, $processEnv);
        $config = Config::fromEnv($env, dirname(self::BACKEND_DIR) . '/storage');
        date_default_timezone_set($config->timezone);

        $container = new Container();
        $container->instance(Config::class, $config);
        $container->set(Logger::class, static fn (): Logger => new Logger($config->logPath, $config->logLevel));
        $container->set(ErrorHandler::class, static fn (Container $c): ErrorHandler => new ErrorHandler($c->get(Logger::class), $config->appDebug));
        $container->set(Database::class, static fn (Container $c): Database => new Database($config, $c->get(Logger::class)));
        $container->set(HealthController::class, static fn (Container $c): HealthController => new HealthController($config, $c->get(Database::class)));
        $container->set(MetaController::class, static fn (): MetaController => new MetaController($config));

        $router = new Router();
        (require self::BACKEND_DIR . '/routes/api.php')($router);

        return [new App($container, $router), $container];
    }
}
