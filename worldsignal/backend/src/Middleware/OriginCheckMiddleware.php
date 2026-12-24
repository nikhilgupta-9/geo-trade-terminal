<?php

declare(strict_types=1);

namespace WorldSignal\Middleware;

use WorldSignal\Config\Config;
use WorldSignal\Errors\ForbiddenException;
use WorldSignal\Http\JsonResponse;
use WorldSignal\Http\Request;

/**
 * Blocks cross-site state-changing requests (including login CSRF): when a browser
 * sends Origin (or, failing that, Referer) on a POST/PUT/PATCH/DELETE, its origin
 * must be APP_URL, or the request's own host when APP_URL is not set.
 * Requests with neither header (CLI tools, server-to-server) pass; signed-in
 * requests still need the CSRF token.
 */
final class OriginCheckMiddleware implements Middleware
{
    private const SAFE = ['GET', 'HEAD', 'OPTIONS'];

    public function __construct(private readonly Config $config)
    {
    }

    public function process(Request $request, callable $next): JsonResponse
    {
        if (in_array($request->method(), self::SAFE, true)) {
            return $next($request);
        }

        $origin = $request->header('origin');
        if ($origin === null || $origin === '' || $origin === 'null') {
            $referer = $request->header('referer');
            $origin = $referer !== null && $referer !== '' ? self::originOf($referer) : null;
        }
        if ($origin !== null && ! $this->allowed($origin, $request)) {
            throw new ForbiddenException('This request came from another website and was blocked.', 'ORIGIN_NOT_ALLOWED');
        }

        return $next($request);
    }

    private function allowed(string $origin, Request $request): bool
    {
        $origin = strtolower(rtrim($origin, '/'));
        if ($this->config->appUrl !== '') {
            return $origin === strtolower($this->config->appUrl);
        }
        $host = strtolower($request->header('host', '') ?? '');

        return $host !== '' && ($origin === 'https://' . $host || $origin === 'http://' . $host);
    }

    private static function originOf(string $url): ?string
    {
        $parts = parse_url($url);
        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host'])) {
            return '';
        }

        return $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
    }
}
