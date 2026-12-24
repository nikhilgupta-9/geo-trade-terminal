<?php

declare(strict_types=1);

namespace WorldSignal;

use WorldSignal\Auth\AuthService;
use WorldSignal\Auth\SessionManager;
use WorldSignal\Auth\SessionRepository;
use WorldSignal\Auth\UserRepository;
use WorldSignal\Config\Config;
use WorldSignal\Config\Env;
use WorldSignal\Controllers\AuthController;
use WorldSignal\Controllers\CompanyController;
use WorldSignal\Controllers\HealthController;
use WorldSignal\Controllers\MeController;
use WorldSignal\Controllers\MetaController;
use WorldSignal\Database\Database;
use WorldSignal\Errors\ErrorHandler;
use WorldSignal\Logging\Logger;
use WorldSignal\Middleware\CompanyScopeMiddleware;
use WorldSignal\Middleware\CsrfMiddleware;
use WorldSignal\Middleware\OriginCheckMiddleware;
use WorldSignal\Middleware\RequireAuthMiddleware;
use WorldSignal\Routing\Router;
use WorldSignal\Security\AuditLogger;
use WorldSignal\Security\PasswordHasher;
use WorldSignal\Security\PasswordPolicy;
use WorldSignal\Security\RateLimiter;
use WorldSignal\Support\Clock;
use WorldSignal\Workspace\CompanyRepository;
use WorldSignal\Workspace\MembershipRepository;
use WorldSignal\Workspace\WorkspaceService;

/** Wires configuration, services and routes into an App. Shared by the web entry point, the CLI and tests. */
final class Bootstrap
{
    public const BACKEND_DIR = __DIR__ . '/..';

    /**
     * @param array<string, string>|null $processEnv override for tests; defaults to getenv()
     * @return array{0: App, 1: Container}
     */
    public static function create(?string $envFile, ?array $processEnv = null, ?Clock $clock = null): array
    {
        $container = self::container($envFile, $processEnv, $clock);

        $router = new Router();
        (require self::BACKEND_DIR . '/routes/api.php')($router);

        return [new App($container, $router), $container];
    }

    /** @param array<string, string>|null $processEnv */
    public static function container(?string $envFile, ?array $processEnv = null, ?Clock $clock = null): Container
    {
        $env = Env::load($envFile, $processEnv);
        $config = Config::fromEnv($env, dirname(self::BACKEND_DIR) . '/storage');
        date_default_timezone_set($config->timezone);

        $c = new Container();
        $c->instance(Config::class, $config);
        $c->instance(Clock::class, $clock ?? new Clock());
        $c->set(Logger::class, static fn (): Logger => new Logger($config->logPath, $config->logLevel));
        $c->set(ErrorHandler::class, static fn (Container $c): ErrorHandler => new ErrorHandler($c->get(Logger::class), $config->appDebug));
        $c->set(Database::class, static fn (Container $c): Database => new Database($config, $c->get(Logger::class)));

        // Security
        $c->set(PasswordHasher::class, static fn (): PasswordHasher => new PasswordHasher());
        $c->set(PasswordPolicy::class, static fn (): PasswordPolicy => new PasswordPolicy());
        $c->set(RateLimiter::class, static fn (Container $c): RateLimiter => new RateLimiter($c->get(Database::class), $c->get(Clock::class)));
        $c->set(AuditLogger::class, static fn (Container $c): AuditLogger => new AuditLogger($c->get(Database::class), $c->get(Logger::class)));

        // Repositories
        $c->set(UserRepository::class, static fn (Container $c): UserRepository => new UserRepository($c->get(Database::class)));
        $c->set(SessionRepository::class, static fn (Container $c): SessionRepository => new SessionRepository($c->get(Database::class)));
        $c->set(CompanyRepository::class, static fn (Container $c): CompanyRepository => new CompanyRepository($c->get(Database::class)));
        $c->set(MembershipRepository::class, static fn (Container $c): MembershipRepository => new MembershipRepository($c->get(Database::class)));

        // Services
        $c->set(SessionManager::class, static fn (Container $c): SessionManager => new SessionManager(
            $c->get(SessionRepository::class), $c->get(UserRepository::class), $config, $c->get(Clock::class),
        ));
        $c->set(AuthService::class, static fn (Container $c): AuthService => new AuthService(
            $c->get(Database::class), $c->get(UserRepository::class), $c->get(CompanyRepository::class),
            $c->get(MembershipRepository::class), $c->get(SessionManager::class), $c->get(PasswordHasher::class),
            $c->get(PasswordPolicy::class), $c->get(RateLimiter::class), $c->get(AuditLogger::class), $c->get(Clock::class),
        ));
        $c->set(WorkspaceService::class, static fn (Container $c): WorkspaceService => new WorkspaceService(
            $c->get(MembershipRepository::class), $c->get(UserRepository::class), $c->get(AuditLogger::class),
        ));

        // Middleware
        $c->set(OriginCheckMiddleware::class, static fn (): OriginCheckMiddleware => new OriginCheckMiddleware($config));
        $c->set(RequireAuthMiddleware::class, static fn (Container $c): RequireAuthMiddleware => new RequireAuthMiddleware($c->get(SessionManager::class)));
        $c->set(CsrfMiddleware::class, static fn (): CsrfMiddleware => new CsrfMiddleware());
        $c->set(CompanyScopeMiddleware::class, static fn (Container $c): CompanyScopeMiddleware => new CompanyScopeMiddleware($c->get(MembershipRepository::class)));

        // Controllers
        $c->set(HealthController::class, static fn (Container $c): HealthController => new HealthController($config, $c->get(Database::class)));
        $c->set(MetaController::class, static fn (): MetaController => new MetaController($config));
        $c->set(AuthController::class, static fn (Container $c): AuthController => new AuthController(
            $c->get(AuthService::class), $c->get(SessionManager::class), $c->get(MembershipRepository::class), $c->get(AuditLogger::class),
        ));
        $c->set(MeController::class, static fn (Container $c): MeController => new MeController(
            $c->get(MembershipRepository::class), $c->get(SessionRepository::class), $c->get(AuditLogger::class),
        ));
        $c->set(CompanyController::class, static fn (Container $c): CompanyController => new CompanyController(
            $c->get(CompanyRepository::class), $c->get(MembershipRepository::class), $c->get(WorkspaceService::class), $c->get(AuditLogger::class),
        ));

        return $c;
    }
}
