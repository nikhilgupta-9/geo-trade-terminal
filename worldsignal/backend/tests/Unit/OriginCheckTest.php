<?php

declare(strict_types=1);

namespace WorldSignal\Tests\Unit;

use WorldSignal\Errors\ForbiddenException;
use WorldSignal\Http\JsonResponse;
use WorldSignal\Http\Request;
use WorldSignal\Middleware\OriginCheckMiddleware;
use WorldSignal\Tests\TestCase;

final class OriginCheckTest extends TestCase
{
    private function check(array $env, string $method, array $headers): int
    {
        $mw = new OriginCheckMiddleware($this->config($env));

        return $mw->process(new Request($method, '/x', [], $headers), static fn () => JsonResponse::success(null))->status();
    }

    public function testWithoutAppUrlTheRequestHostIsTheAllowedOrigin(): void
    {
        self::assertSame(200, $this->check([], 'POST', ['host' => 'app.example.test', 'origin' => 'https://app.example.test']));
        self::assertSame(200, $this->check([], 'POST', ['host' => 'app.example.test']), 'no Origin/Referer: allowed (CSRF token still applies)');
        self::assertSame(200, $this->check([], 'GET', ['host' => 'app.example.test', 'origin' => 'https://evil.test']), 'safe methods are not checked');

        $this->expectException(ForbiddenException::class);
        $this->check([], 'POST', ['host' => 'app.example.test', 'origin' => 'https://app.example.test.evil.test']);
    }

    public function testAppUrlIsExact(): void
    {
        $env = ['APP_URL' => 'https://app.example.test'];
        self::assertSame(200, $this->check($env, 'DELETE', ['origin' => 'https://APP.example.test']));

        foreach (['http://app.example.test', 'https://app.example.test:8443', 'https://other.test'] as $origin) {
            try {
                $this->check($env, 'POST', ['origin' => $origin]);
                self::fail('allowed ' . $origin);
            } catch (ForbiddenException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testMalformedRefererIsBlocked(): void
    {
        $this->expectException(ForbiddenException::class);
        $this->check(['APP_URL' => 'https://app.example.test'], 'POST', ['referer' => 'not a url']);
    }
}
