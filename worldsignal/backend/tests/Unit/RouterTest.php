<?php

declare(strict_types=1);

namespace WorldSignal\Tests\Unit;

use WorldSignal\Errors\MethodNotAllowedException;
use WorldSignal\Errors\NotFoundException;
use WorldSignal\Routing\Router;
use WorldSignal\Tests\TestCase;

final class RouterTest extends TestCase
{
    private function router(): Router
    {
        $router = new Router();
        $router->group('/api/v1', static function (Router $r): void {
            $r->get('/health', static fn () => null, 'health');
            $r->get('/products/{id:\d+}', static fn () => null, 'product.show');
            $r->patch('/products/{id:\d+}', static fn () => null, 'product.update');
            $r->get('/hs/{nomenclature}/{code:\d{2,6}}', static fn () => null, 'hs.show');
        });

        return $router;
    }

    public function testMatchesStaticRoute(): void
    {
        [$route, $params] = $this->router()->match('GET', '/api/v1/health');

        self::assertSame('health', $route->name);
        self::assertSame([], $params);
    }

    public function testExtractsParametersWithConstraints(): void
    {
        [$route, $params] = $this->router()->match('GET', '/api/v1/hs/HS2022/090111');

        self::assertSame('hs.show', $route->name);
        self::assertSame(['nomenclature' => 'HS2022', 'code' => '090111'], $params);
    }

    public function testConstraintMismatchIsNotFound(): void
    {
        $this->expectException(NotFoundException::class);
        $this->router()->match('GET', '/api/v1/products/abc');
    }

    public function testUnknownPathIsNotFound(): void
    {
        $this->expectException(NotFoundException::class);
        $this->router()->match('GET', '/api/v1/nothing');
    }

    public function testWrongMethodListsAllowedMethods(): void
    {
        try {
            $this->router()->match('DELETE', '/api/v1/products/5');
            self::fail('Expected 405');
        } catch (MethodNotAllowedException $e) {
            self::assertSame(405, $e->status());
            self::assertSame(['GET', 'HEAD', 'PATCH'], $e->details()['allowed']);
            self::assertSame('GET, HEAD, PATCH', $e->headers()['Allow']);
        }
    }

    public function testHeadUsesGetRoute(): void
    {
        [$route] = $this->router()->match('HEAD', '/api/v1/health');

        self::assertSame('health', $route->name);
    }

    public function testRegexCharactersInStaticSegmentsAreLiteral(): void
    {
        $router = new Router();
        $router->get('/a.b', static fn () => null, 'dot');

        $this->expectException(NotFoundException::class);
        $router->match('GET', '/axb');
    }

    public function testInvalidPatternsAreRejected(): void
    {
        $router = new Router();
        $this->expectException(\InvalidArgumentException::class);
        $router->get('/a/{id}/{id}', static fn () => null);
    }
}
