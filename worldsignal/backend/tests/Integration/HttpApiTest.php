<?php

declare(strict_types=1);

namespace WorldSignal\Tests\Integration;

final class HttpApiTest extends ServerTestCase
{
    public function testMetaEndpointThroughFrontController(): void
    {
        $this->startServer(['APP_ENV' => 'testing', 'APP_VERSION' => '0.1.0-test']);

        $res = $this->request('GET', '/api/v1/meta');

        self::assertSame(200, $res['status']);
        self::assertStringStartsWith('application/json', $res['headers']['content-type']);
        self::assertTrue($res['json']['success']);
        self::assertSame('v1', $res['json']['data']['api_version']);
        self::assertSame('0.1.0-test', $res['json']['data']['version']);
        self::assertSame($res['headers']['x-request-id'], $res['json']['meta']['request_id']);
        self::assertSame('nosniff', $res['headers']['x-content-type-options']);
        self::assertSame('DENY', $res['headers']['x-frame-options']);
    }

    public function testHealthWithoutDatabaseInTestingIsOk(): void
    {
        $this->startServer(['APP_ENV' => 'testing']);

        $res = $this->request('GET', '/api/v1/health');

        self::assertSame(200, $res['status']);
        self::assertSame('ok', $res['json']['data']['status']);
        self::assertSame('not_configured', $res['json']['data']['checks']['database']);
    }

    public function testHealthOnStagingWithBrokenDatabaseIs503WithoutDetails(): void
    {
        $this->startServer([
            'APP_ENV' => 'staging',
            'APP_URL' => 'https://staging.worldsignal.test',
            'DB_HOST' => '127.0.0.1',
            'DB_PORT' => '1',
            'DB_DATABASE' => 'nothing_here',
            'DB_USERNAME' => 'secret_db_user',
            'DB_TIMEOUT_SECONDS' => '2',
        ]);

        $res = $this->request('GET', '/api/v1/health');

        self::assertSame(503, $res['status']);
        self::assertFalse($res['json']['success']);
        self::assertSame('SERVICE_DEGRADED', $res['json']['error']['code']);
        self::assertSame('unavailable', $res['json']['error']['details']['checks']['database']);
        self::assertStringNotContainsString('secret_db_user', $res['body']);
        self::assertStringNotContainsString('SQLSTATE', $res['body']);
        self::assertSame('max-age=31536000', $res['headers']['strict-transport-security']);

        // The real reason is in the private log, with the same request id.
        $logs = glob($this->storage . '/logs/*.log') ?: [];
        self::assertNotEmpty($logs);
        $log = (string) file_get_contents($logs[0]);
        self::assertStringContainsString('Database connection failed', $log);
        self::assertStringContainsString($res['json']['meta']['request_id'], $log);
    }

    public function testErrorsUseTheEnvelope(): void
    {
        $this->startServer(['APP_ENV' => 'testing']);

        $notFound = $this->request('GET', '/api/v1/does-not-exist');
        self::assertSame(404, $notFound['status']);
        self::assertSame('NOT_FOUND', $notFound['json']['error']['code']);

        $method = $this->request('POST', '/api/v1/meta', '{}', ['Content-Type' => 'application/json']);
        self::assertSame(405, $method['status']);
        self::assertSame('GET, HEAD', $method['headers']['allow']);

        $badJson = $this->request('POST', '/api/v1/meta', '{oops', ['Content-Type' => 'application/json']);
        self::assertSame(400, $badJson['status']);
        self::assertSame('BAD_REQUEST', $badJson['json']['error']['code']);

        $head = $this->request('HEAD', '/api/v1/meta');
        self::assertSame(200, $head['status']);
        self::assertSame('', $head['body']);
    }

    public function testBrokenConfigurationGivesGenericError(): void
    {
        // Debug in production is refused at boot.
        $this->startServer(['APP_ENV' => 'production', 'APP_DEBUG' => 'true']);

        $res = $this->request('GET', '/api/v1/meta');

        self::assertSame(500, $res['status']);
        self::assertSame('INTERNAL_ERROR', $res['json']['error']['code']);
        self::assertStringNotContainsString('APP_DEBUG', $res['body']);
    }
}
