<?php

declare(strict_types=1);

namespace WorldSignal\Tests\Unit;

use WorldSignal\Errors\BadRequestException;
use WorldSignal\Http\Request;
use WorldSignal\Tests\TestCase;

final class RequestTest extends TestCase
{
    public function testFromGlobalsNormalisesPathHeadersAndBasePath(): void
    {
        $request = Request::fromGlobals([
            'REQUEST_METHOD' => 'post',
            'REQUEST_URI' => '/ws//api/v1/products/?page=2',
            'HTTP_X_REQUEST_ID' => 'abc12345',
            'CONTENT_TYPE' => 'application/json; charset=utf-8',
            'REMOTE_ADDR' => '203.0.113.9',
        ], ['page' => '2'], '{"a":1}', '/ws');

        self::assertSame('POST', $request->method());
        self::assertSame('/api/v1/products', $request->path());
        self::assertSame('abc12345', $request->header('X-Request-Id'));
        self::assertTrue($request->isJson());
        self::assertSame(['a' => 1], $request->json());
        self::assertSame('2', $request->queryParam('page'));
        self::assertSame('203.0.113.9', $request->clientIp());
    }

    public function testInvalidJsonIsBadRequest(): void
    {
        $this->expectException(BadRequestException::class);
        (new Request('POST', '/x', [], ['content-type' => 'application/json'], '{bad'))->json();
    }

    public function testJsonListIsRejected(): void
    {
        $this->expectException(BadRequestException::class);
        (new Request('POST', '/x', [], ['content-type' => 'application/json'], '[1,2]'))->json();
    }

    public function testEmptyBodyIsEmptyObject(): void
    {
        self::assertSame([], (new Request('POST', '/x'))->json());
    }
}
