<?php

declare(strict_types=1);

namespace WorldSignal\Tests\Unit;

use WorldSignal\App;
use WorldSignal\Config\Config;
use WorldSignal\Container;
use WorldSignal\Errors\ErrorHandler;
use WorldSignal\Errors\ValidationException;
use WorldSignal\Http\JsonResponse;
use WorldSignal\Http\Request;
use WorldSignal\Logging\Logger;
use WorldSignal\Routing\Router;
use WorldSignal\Tests\TestCase;

final class AppTest extends TestCase
{
    private Logger $logger;

    private function app(): App
    {
        $config = $this->config();
        $this->logger = new Logger($this->tempDir(), 'debug');
        $container = new Container();
        $container->instance(Config::class, $config);
        $container->instance(Logger::class, $this->logger);
        $container->instance(ErrorHandler::class, new ErrorHandler($this->logger));

        $router = new Router();
        $router->get('/api/v1/ok', static fn (Request $r) => JsonResponse::success(['path' => $r->path()]));
        $router->get('/api/v1/items/{id:\d+}', static fn (Request $r) => JsonResponse::success(['id' => $r->routeParam('id')]));
        $router->get('/api/v1/boom', static function (): JsonResponse {
            throw new \RuntimeException('internal detail');
        });
        $router->post('/api/v1/validate', static function (Request $r): JsonResponse {
            throw new ValidationException(['name' => ['Required.']]);
        });
        $router->post('/api/v1/echo', static fn (Request $r) => JsonResponse::success($r->json(), [], 201));

        return new App($container, $router);
    }

    public function testSuccessCarriesRequestIdAndSecurityHeaders(): void
    {
        $response = $this->app()->handle(new Request('GET', '/api/v1/ok'));
        $payload = $response->payload();

        self::assertSame(200, $response->status());
        self::assertTrue($payload['success']);
        self::assertMatchesRegularExpression('/^[a-f0-9]{32}$/', $payload['meta']['request_id']);
        self::assertSame($payload['meta']['request_id'], $response->headers()['X-Request-Id']);
        self::assertSame('nosniff', $response->headers()['X-Content-Type-Options']);
        self::assertSame('no-store', $response->headers()['Cache-Control']);
    }

    public function testValidIncomingRequestIdIsReusedAndBadOneReplaced(): void
    {
        $app = $this->app();

        $kept = $app->handle(new Request('GET', '/api/v1/ok', [], ['x-request-id' => 'proxy-id-1234']));
        self::assertSame('proxy-id-1234', $kept->payload()['meta']['request_id']);

        $replaced = $app->handle(new Request('GET', '/api/v1/ok', [], ['x-request-id' => '<script>']));
        self::assertNotSame('<script>', $replaced->payload()['meta']['request_id']);
    }

    public function testRouteParamsReachHandler(): void
    {
        self::assertSame('42', $this->app()->handle(new Request('GET', '/api/v1/items/42'))->payload()['data']['id']);
    }

    public function testNotFoundAndMethodNotAllowedUseEnvelope(): void
    {
        $app = $this->app();

        $notFound = $app->handle(new Request('GET', '/api/v1/nope'));
        self::assertSame(404, $notFound->status());
        self::assertSame('NOT_FOUND', $notFound->payload()['error']['code']);
        self::assertArrayHasKey('request_id', $notFound->payload()['meta']);

        $wrongMethod = $app->handle(new Request('DELETE', '/api/v1/ok'));
        self::assertSame(405, $wrongMethod->status());
        self::assertSame('GET, HEAD', $wrongMethod->headers()['Allow']);
    }

    public function testUnhandledExceptionIsSafeAndLoggedWithSameRequestId(): void
    {
        $response = $this->app()->handle(new Request('GET', '/api/v1/boom'));
        $id = $response->payload()['meta']['request_id'];

        self::assertSame(500, $response->status());
        self::assertStringNotContainsString('internal detail', $response->body());

        $log = (string) file_get_contents($this->logger->currentFile());
        self::assertStringContainsString('internal detail', $log);
        self::assertStringContainsString($id, $log);
        // The access log line records the 500 too.
        self::assertStringContainsString('"status":500', $log);
    }

    public function testJsonBodyRules(): void
    {
        $app = $this->app();

        $created = $app->handle(new Request('POST', '/api/v1/echo', [], ['content-type' => 'application/json'], '{"a":"b"}'));
        self::assertSame(201, $created->status());
        self::assertSame(['a' => 'b'], $created->payload()['data']);

        $wrongType = $app->handle(new Request('POST', '/api/v1/echo', [], ['content-type' => 'text/plain'], 'a=b'));
        self::assertSame(415, $wrongType->status());

        $badJson = $app->handle(new Request('POST', '/api/v1/echo', [], ['content-type' => 'application/json'], '{oops'));
        self::assertSame(400, $badJson->status());
        self::assertSame('BAD_REQUEST', $badJson->payload()['error']['code']);

        $invalid = $app->handle(new Request('POST', '/api/v1/validate', [], ['content-type' => 'application/json'], '{}'));
        self::assertSame(422, $invalid->status());
        self::assertSame(['name' => ['Required.']], $invalid->payload()['error']['details']);
    }
}
