<?php

declare(strict_types=1);

namespace WorldSignal\Http;

/**
 * The one response type of the API. Every body follows the same envelope:
 *
 *   success: {"success": true,  "data": ..., "meta": {...}}
 *   error:   {"success": false, "error": {"code", "message", "details"?}, "meta": {...}}
 *
 * meta.request_id is added centrally by the application kernel.
 */
final class JsonResponse
{
    public const JSON_FLAGS = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR;

    /**
     * @param array<string, mixed>  $payload
     * @param array<string, string> $headers
     */
    /** @var list<array{name: string, value: string, expires: int, path: string, secure: bool, httponly: bool, samesite: string}> */
    private array $cookies = [];

    public function __construct(
        private int $status,
        private array $payload,
        private array $headers = [],
    ) {
    }

    /**
     * @param array<string, mixed> $meta
     */
    public static function success(mixed $data, array $meta = [], int $status = 200): self
    {
        return new self($status, ['success' => true, 'data' => $data, 'meta' => $meta]);
    }

    /**
     * @param array<string, mixed> $details
     */
    public static function error(int $status, string $code, string $message, array $details = []): self
    {
        $error = ['code' => $code, 'message' => $message];
        if ($details !== []) {
            $error['details'] = $details;
        }

        return new self($status, ['success' => false, 'error' => $error, 'meta' => []]);
    }

    public function status(): int
    {
        return $this->status;
    }

    /** @return array<string, mixed> */
    public function payload(): array
    {
        return $this->payload;
    }

    /** @return array<string, string> */
    public function headers(): array
    {
        return $this->headers;
    }

    public function withHeader(string $name, string $value): self
    {
        $copy = clone $this;
        $copy->headers[$name] = $value;

        return $copy;
    }

    /**
     * Adds a Set-Cookie. $expires is a Unix timestamp; 0 means a browser-session cookie,
     * a time in the past deletes the cookie.
     */
    public function withCookie(string $name, string $value, int $expires, bool $secure, bool $httpOnly = true, string $sameSite = 'Lax', string $path = '/'): self
    {
        $copy = clone $this;
        $copy->cookies[] = [
            'name' => $name,
            'value' => $value,
            'expires' => $expires,
            'path' => $path,
            'secure' => $secure,
            'httponly' => $httpOnly,
            'samesite' => $sameSite,
        ];

        return $copy;
    }

    /** @return list<array{name: string, value: string, expires: int, path: string, secure: bool, httponly: bool, samesite: string}> */
    public function cookies(): array
    {
        return $this->cookies;
    }

    public function withMeta(string $key, mixed $value): self
    {
        $copy = clone $this;
        $meta = is_array($copy->payload['meta'] ?? null) ? $copy->payload['meta'] : [];
        $meta[$key] = $value;
        $copy->payload['meta'] = $meta;

        return $copy;
    }

    /** @param array<string, mixed> $debug */
    public function withDebug(array $debug): self
    {
        $copy = clone $this;
        $copy->payload['debug'] = $debug;

        return $copy;
    }

    public function body(): string
    {
        $payload = $this->payload;
        // An empty meta must still serialise as an object, never as [].
        if (($payload['meta'] ?? null) === []) {
            $payload['meta'] = new \stdClass();
        }

        return json_encode($payload, self::JSON_FLAGS);
    }

    public function send(bool $withBody = true): void
    {
        $body = $this->body();
        if (! headers_sent()) {
            header_remove('X-Powered-By');
            http_response_code($this->status);
            header('Content-Type: application/json; charset=utf-8');
            foreach ($this->headers as $name => $value) {
                header($name . ': ' . $value);
            }
            foreach ($this->cookies as $c) {
                setcookie($c['name'], $c['value'], [
                    'expires' => $c['expires'],
                    'path' => $c['path'],
                    'secure' => $c['secure'],
                    'httponly' => $c['httponly'],
                    'samesite' => $c['samesite'],
                ]);
            }
        }
        if ($withBody) {
            echo $body;
        }
    }
}
