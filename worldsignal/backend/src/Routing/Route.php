<?php

declare(strict_types=1);

namespace WorldSignal\Routing;

use InvalidArgumentException;

/**
 * One route: an HTTP method, a path pattern such as /api/v1/products/{id:\d+},
 * and a handler. Handlers are [ControllerClass::class, 'method'] pairs or closures
 * taking (Request) and returning a JsonResponse.
 */
final class Route
{
    private readonly string $regex;

    /** @var list<string> */
    private readonly array $paramNames;

    /** @var list<\WorldSignal\Middleware\Middleware|class-string> */
    private array $middleware = [];

    /** @param callable|array{0: class-string, 1: string} $handler */
    public function __construct(
        public readonly string $method,
        public readonly string $pattern,
        public readonly mixed $handler,
        public readonly ?string $name = null,
    ) {
        [$this->regex, $this->paramNames] = self::compile($pattern);
    }

    /**
     * Turns /items/{id:\d+}/{code:\d{2,6}} into a regex. Placeholders are read with a
     * small brace-depth scanner so constraints may themselves contain braces.
     *
     * @return array{0: string, 1: list<string>}
     */
    private static function compile(string $pattern): array
    {
        $names = [];
        $regex = '';
        $length = strlen($pattern);
        $i = 0;

        while ($i < $length) {
            if ($pattern[$i] !== '{') {
                $next = strpos($pattern, '{', $i);
                $literal = $next === false ? substr($pattern, $i) : substr($pattern, $i, $next - $i);
                $regex .= preg_quote($literal, '#');
                $i += strlen($literal);
                continue;
            }

            $depth = 0;
            $j = $i;
            for (; $j < $length; $j++) {
                if ($pattern[$j] === '{') {
                    $depth++;
                } elseif ($pattern[$j] === '}' && --$depth === 0) {
                    break;
                }
            }
            if ($depth !== 0) {
                throw new InvalidArgumentException(sprintf('Unbalanced braces in route %s.', $pattern));
            }

            $inner = substr($pattern, $i + 1, $j - $i - 1);
            [$name, $constraint] = array_pad(explode(':', $inner, 2), 2, null);
            if (! preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', (string) $name) || in_array($name, $names, true)) {
                throw new InvalidArgumentException(sprintf('Invalid or duplicate parameter in route %s.', $pattern));
            }
            $names[] = $name;
            $regex .= '(?P<' . $name . '>' . ($constraint ?? '[^/]+') . ')';
            $i = $j + 1;
        }

        return ['#^' . $regex . '$#', $names];
    }

    /**
     * Middleware that runs only for this route, after the global chain, outermost first.
     *
     * @param \WorldSignal\Middleware\Middleware|class-string ...$middleware
     */
    public function middleware(object|string ...$middleware): self
    {
        foreach ($middleware as $m) {
            $this->middleware[] = $m;
        }

        return $this;
    }

    /** @return list<\WorldSignal\Middleware\Middleware|class-string> */
    public function middlewareList(): array
    {
        return $this->middleware;
    }

    /** @return array<string, string>|null route params when the path matches */
    public function match(string $path): ?array
    {
        if (! preg_match($this->regex, $path, $m)) {
            return null;
        }
        $params = [];
        foreach ($this->paramNames as $name) {
            $params[$name] = $m[$name];
        }

        return $params;
    }
}
