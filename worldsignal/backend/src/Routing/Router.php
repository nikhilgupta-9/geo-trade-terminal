<?php

declare(strict_types=1);

namespace WorldSignal\Routing;

use WorldSignal\Errors\MethodNotAllowedException;
use WorldSignal\Errors\NotFoundException;
use WorldSignal\Http\Request;

final class Router
{
    /** @var list<Route> */
    private array $routes = [];

    private string $prefix = '';

    /** @var list<\WorldSignal\Middleware\Middleware|class-string> */
    private array $groupMiddleware = [];

    public function get(string $pattern, callable|array $handler, ?string $name = null): Route
    {
        return $this->add('GET', $pattern, $handler, $name);
    }

    public function post(string $pattern, callable|array $handler, ?string $name = null): Route
    {
        return $this->add('POST', $pattern, $handler, $name);
    }

    public function put(string $pattern, callable|array $handler, ?string $name = null): Route
    {
        return $this->add('PUT', $pattern, $handler, $name);
    }

    public function patch(string $pattern, callable|array $handler, ?string $name = null): Route
    {
        return $this->add('PATCH', $pattern, $handler, $name);
    }

    public function delete(string $pattern, callable|array $handler, ?string $name = null): Route
    {
        return $this->add('DELETE', $pattern, $handler, $name);
    }

    public function add(string $method, string $pattern, callable|array $handler, ?string $name = null): Route
    {
        $route = new Route(strtoupper($method), Request::normalisePath($this->prefix . '/' . ltrim($pattern, '/')), $handler, $name);
        if ($this->groupMiddleware !== []) {
            $route->middleware(...$this->groupMiddleware);
        }
        $this->routes[] = $route;

        return $route;
    }

    /**
     * Registers the routes added inside $define under a common path prefix and,
     * optionally, common middleware (added before any route-specific middleware).
     *
     * @param list<\WorldSignal\Middleware\Middleware|class-string> $middleware
     */
    public function group(string $prefix, callable $define, array $middleware = []): void
    {
        $previousPrefix = $this->prefix;
        $previousMiddleware = $this->groupMiddleware;
        $this->prefix = rtrim($previousPrefix . '/' . trim($prefix, '/'), '/');
        $this->groupMiddleware = array_merge($previousMiddleware, $middleware);
        try {
            $define($this);
        } finally {
            $this->prefix = $previousPrefix;
            $this->groupMiddleware = $previousMiddleware;
        }
    }

    /**
     * @return array{0: Route, 1: array<string, string>}
     *
     * @throws NotFoundException         no route has this path
     * @throws MethodNotAllowedException the path exists for other methods
     */
    public function match(string $method, string $path): array
    {
        $method = strtoupper($method);
        $lookup = $method === 'HEAD' ? 'GET' : $method;
        $allowed = [];

        foreach ($this->routes as $route) {
            $params = $route->match($path);
            if ($params === null) {
                continue;
            }
            if ($route->method === $lookup) {
                return [$route, $params];
            }
            $allowed[] = $route->method;
        }

        if ($allowed !== []) {
            $allowed = array_values(array_unique($allowed));
            if (in_array('GET', $allowed, true)) {
                $allowed[] = 'HEAD';
            }
            sort($allowed);
            throw new MethodNotAllowedException($allowed);
        }

        throw new NotFoundException();
    }

    /** @return list<Route> */
    public function routes(): array
    {
        return $this->routes;
    }
}
