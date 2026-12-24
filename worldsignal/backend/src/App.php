<?php

declare(strict_types=1);

namespace WorldSignal;

use RuntimeException;
use WorldSignal\Config\Config;
use WorldSignal\Errors\ErrorHandler;
use WorldSignal\Http\JsonResponse;
use WorldSignal\Http\Request;
use WorldSignal\Logging\Logger;
use WorldSignal\Middleware\AccessLogMiddleware;
use WorldSignal\Middleware\ErrorHandlingMiddleware;
use WorldSignal\Middleware\JsonBodyMiddleware;
use WorldSignal\Middleware\Middleware;
use WorldSignal\Middleware\RequestIdMiddleware;
use WorldSignal\Middleware\SecurityHeadersMiddleware;
use WorldSignal\Routing\Router;

/**
 * The HTTP kernel: runs the middleware chain and dispatches to the matched route.
 * RequestIdMiddleware stamps every response with meta.request_id and an X-Request-Id header.
 *
 * Order (outermost first):
 *   RequestId -> SecurityHeaders -> AccessLog -> ErrorHandling -> JsonBody -> route handler
 * so even error responses get an id, security headers and an access-log line.
 */
final class App
{
    /** @var list<Middleware> */
    private array $middleware;

    public function __construct(
        private readonly Container $container,
        private readonly Router $router,
    ) {
        /** @var Config $config */
        $config = $container->get(Config::class);
        /** @var Logger $logger */
        $logger = $container->get(Logger::class);
        /** @var ErrorHandler $errors */
        $errors = $container->get(ErrorHandler::class);

        $this->middleware = [
            new RequestIdMiddleware(),
            new SecurityHeadersMiddleware(https: $config->isProduction() || $config->appEnv === 'staging'),
            new AccessLogMiddleware($logger),
            new ErrorHandlingMiddleware($errors),
            new JsonBodyMiddleware(),
        ];
    }

    public function handle(Request $request): JsonResponse
    {
        $core = function (Request $request): JsonResponse {
            [$route, $params] = $this->router->match($request->method(), $request->path());
            $handler = fn (Request $r): JsonResponse => $this->invoke($route->handler, $r);

            // Route middleware (auth, CSRF, company scope, roles) wraps the handler.
            foreach (array_reverse($route->middlewareList()) as $m) {
                $middleware = is_string($m) ? $this->container->get($m) : $m;
                if (! $middleware instanceof Middleware) {
                    throw new RuntimeException('Route middleware must implement Middleware.');
                }
                $next = $handler;
                $handler = static fn (Request $r): JsonResponse => $middleware->process($r, $next);
            }

            return $handler($request->withRouteParams($params));
        };

        $pipeline = array_reduce(
            array_reverse($this->middleware),
            static fn (callable $next, Middleware $m): callable => static fn (Request $r): JsonResponse => $m->process($r, $next),
            $core,
        );

        return $pipeline($request);
    }

    private function invoke(mixed $handler, Request $request): JsonResponse
    {
        if (is_array($handler) && count($handler) === 2 && is_string($handler[0])) {
            $controller = $this->container->get($handler[0]);
            $handler = [$controller, $handler[1]];
        }
        if (! is_callable($handler)) {
            throw new RuntimeException('Route handler is not callable.');
        }
        $response = $handler($request);
        if (! $response instanceof JsonResponse) {
            throw new RuntimeException('Route handler must return a JsonResponse.');
        }

        return $response;
    }
}
