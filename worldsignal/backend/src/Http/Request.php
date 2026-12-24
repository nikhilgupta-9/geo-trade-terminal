<?php

declare(strict_types=1);

namespace WorldSignal\Http;

use JsonException;
use WorldSignal\Errors\BadRequestException;

/**
 * Immutable-ish HTTP request. Attributes (route params, request id) are added
 * with the with*() methods, which return a copy.
 */
final class Request
{
    /** @var array<string, mixed>|null */
    private ?array $jsonCache = null;

    /**
     * @param array<string, string>       $headers lower-cased names
     * @param array<string, mixed>        $query
     * @param array<string, string>       $routeParams
     * @param array<string, mixed>        $attributes
     */
    public function __construct(
        private readonly string $method,
        private readonly string $path,
        private readonly array $query = [],
        private readonly array $headers = [],
        private readonly string $body = '',
        private readonly string $clientIp = '',
        private array $routeParams = [],
        private array $attributes = [],
    ) {
    }

    /**
     * Builds a request from PHP's globals. $basePath (e.g. "/api-subfolder") is
     * removed from the front of the path so routes never depend on where the app is installed.
     *
     * @param array<string, mixed> $server
     * @param array<string, mixed> $get
     */
    public static function fromGlobals(array $server, array $get, string $body, string $basePath = ''): self
    {
        $method = strtoupper((string) ($server['REQUEST_METHOD'] ?? 'GET'));
        $uri = (string) ($server['REQUEST_URI'] ?? '/');
        $path = (string) (parse_url($uri, PHP_URL_PATH) ?? '/');
        $path = rawurldecode($path);

        if ($basePath !== '' && str_starts_with($path, $basePath)) {
            $path = substr($path, strlen($basePath)) ?: '/';
        }

        $headers = [];
        foreach ($server as $key => $value) {
            if (! is_string($value)) {
                continue;
            }
            if (str_starts_with($key, 'HTTP_')) {
                $headers[strtolower(str_replace('_', '-', substr($key, 5)))] = $value;
            } elseif ($key === 'CONTENT_TYPE' || $key === 'CONTENT_LENGTH') {
                $headers[strtolower(str_replace('_', '-', $key))] = $value;
            }
        }

        return new self(
            $method,
            self::normalisePath($path),
            $get,
            $headers,
            $body,
            (string) ($server['REMOTE_ADDR'] ?? ''),
        );
    }

    public static function normalisePath(string $path): string
    {
        $path = '/' . trim(preg_replace('#/+#', '/', $path) ?? '/', '/');

        return $path;
    }

    public function method(): string
    {
        return $this->method;
    }

    public function path(): string
    {
        return $this->path;
    }

    public function cookie(string $name): ?string
    {
        $header = $this->header('cookie');
        if ($header === null || $header === '') {
            return null;
        }
        foreach (explode(';', $header) as $pair) {
            $parts = explode('=', trim($pair), 2);
            if (count($parts) === 2 && $parts[0] === $name) {
                return rawurldecode($parts[1]);
            }
        }

        return null;
    }

    public function userAgent(): string
    {
        return mb_substr($this->header('user-agent', '') ?? '', 0, 255);
    }

    public function header(string $name, ?string $default = null): ?string
    {
        return $this->headers[strtolower($name)] ?? $default;
    }

    /** @return array<string, mixed> */
    public function query(): array
    {
        return $this->query;
    }

    public function queryParam(string $name, mixed $default = null): mixed
    {
        return $this->query[$name] ?? $default;
    }

    public function body(): string
    {
        return $this->body;
    }

    public function clientIp(): string
    {
        return $this->clientIp;
    }

    public function isJson(): bool
    {
        $type = strtolower($this->header('content-type', '') ?? '');

        return str_starts_with($type, 'application/json');
    }

    /**
     * Decoded JSON body. An empty body is an empty object. Only JSON objects are accepted.
     *
     * @return array<string, mixed>
     */
    public function json(): array
    {
        if ($this->jsonCache !== null) {
            return $this->jsonCache;
        }
        if (trim($this->body) === '') {
            return $this->jsonCache = [];
        }

        try {
            $decoded = json_decode($this->body, true, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new BadRequestException('The request body is not valid JSON.', $e);
        }
        if (! is_array($decoded) || array_is_list($decoded) && $decoded !== []) {
            throw new BadRequestException('The request body must be a JSON object.');
        }

        return $this->jsonCache = $decoded;
    }

    /** @param array<string, string> $params */
    public function withRouteParams(array $params): self
    {
        $copy = clone $this;
        $copy->routeParams = $params;

        return $copy;
    }

    /** @return array<string, string> */
    public function routeParams(): array
    {
        return $this->routeParams;
    }

    public function routeParam(string $name): ?string
    {
        return $this->routeParams[$name] ?? null;
    }

    public function withAttribute(string $name, mixed $value): self
    {
        $copy = clone $this;
        $copy->attributes[$name] = $value;

        return $copy;
    }

    public function attribute(string $name, mixed $default = null): mixed
    {
        return $this->attributes[$name] ?? $default;
    }

    public function requestId(): string
    {
        return (string) ($this->attributes['request_id'] ?? '');
    }
}
