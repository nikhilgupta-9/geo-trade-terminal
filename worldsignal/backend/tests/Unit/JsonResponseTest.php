<?php

declare(strict_types=1);

namespace WorldSignal\Tests\Unit;

use WorldSignal\Http\JsonResponse;
use WorldSignal\Tests\TestCase;

final class JsonResponseTest extends TestCase
{
    public function testSuccessEnvelope(): void
    {
        $body = json_decode(JsonResponse::success(['a' => 1], ['page' => 2])->body(), true);

        self::assertSame(['success' => true, 'data' => ['a' => 1], 'meta' => ['page' => 2]], $body);
    }

    public function testErrorEnvelopeOmitsEmptyDetails(): void
    {
        $response = JsonResponse::error(404, 'NOT_FOUND', 'Missing.');
        $body = json_decode($response->body(), true);

        self::assertSame(404, $response->status());
        self::assertFalse($body['success']);
        self::assertSame(['code' => 'NOT_FOUND', 'message' => 'Missing.'], $body['error']);
        self::assertArrayNotHasKey('data', $body);
    }

    public function testEmptyMetaIsAnObject(): void
    {
        self::assertStringContainsString('"meta":{}', JsonResponse::success(null)->body());
    }

    public function testWithMetaAndHeaderReturnCopies(): void
    {
        $original = JsonResponse::success([]);
        $changed = $original->withMeta('request_id', 'abc')->withHeader('X-Test', '1');

        self::assertSame([], $original->payload()['meta']);
        self::assertSame('abc', $changed->payload()['meta']['request_id']);
        self::assertSame('1', $changed->headers()['X-Test']);
    }

    public function testNullValuesStayNullAndUnicodeIsKept(): void
    {
        $body = JsonResponse::success(['value_usd' => null, 'name' => 'Côte d’Ivoire', 'rate' => 5.0])->body();

        self::assertStringContainsString('"value_usd":null', $body);
        self::assertStringContainsString('Côte d’Ivoire', $body);
        self::assertStringContainsString('"rate":5.0', $body);
    }
}
