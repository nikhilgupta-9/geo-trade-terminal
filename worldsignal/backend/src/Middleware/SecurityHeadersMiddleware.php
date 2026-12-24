<?php

declare(strict_types=1);

namespace WorldSignal\Middleware;

use WorldSignal\Http\JsonResponse;
use WorldSignal\Http\Request;

/** Headers for a JSON API that is never framed, sniffed or cached by shared caches. */
final class SecurityHeadersMiddleware implements Middleware
{
    public const HEADERS = [
        'X-Content-Type-Options' => 'nosniff',
        'X-Frame-Options' => 'DENY',
        'Referrer-Policy' => 'strict-origin-when-cross-origin',
        'Content-Security-Policy' => "default-src 'none'; frame-ancestors 'none'",
        'Cache-Control' => 'no-store',
        'Cross-Origin-Resource-Policy' => 'same-origin',
    ];

    public function __construct(private readonly bool $https = false)
    {
    }

    public function process(Request $request, callable $next): JsonResponse
    {
        $response = $next($request);
        foreach (self::HEADERS as $name => $value) {
            if (! array_key_exists($name, $response->headers())) {
                $response = $response->withHeader($name, $value);
            }
        }
        if ($this->https) {
            $response = $response->withHeader('Strict-Transport-Security', 'max-age=31536000');
        }

        return $response;
    }
}
