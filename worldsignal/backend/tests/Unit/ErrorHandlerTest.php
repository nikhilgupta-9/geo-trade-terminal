<?php

declare(strict_types=1);

namespace WorldSignal\Tests\Unit;

use PDOException;
use WorldSignal\Errors\ErrorHandler;
use WorldSignal\Errors\ServiceUnavailableException;
use WorldSignal\Errors\ValidationException;
use WorldSignal\Logging\Logger;
use WorldSignal\Tests\TestCase;

final class ErrorHandlerTest extends TestCase
{
    public function testUnexpectedErrorsAreGenericAndLogged(): void
    {
        $logger = new Logger($this->tempDir(), 'debug');
        $handler = new ErrorHandler($logger);

        $response = $handler->toResponse(new PDOException('SQLSTATE[HY000] Access denied for user u950539402@srv832'), 'req-1');
        $body = $response->body();

        self::assertSame(500, $response->status());
        self::assertStringContainsString('INTERNAL_ERROR', $body);
        self::assertStringNotContainsString('SQLSTATE', $body);
        self::assertStringNotContainsString('u950539402', $body);
        self::assertArrayNotHasKey('debug', $response->payload());

        $log = (string) file_get_contents($logger->currentFile());
        self::assertStringContainsString('Access denied', $log);
        self::assertStringContainsString('req-1', $log);
    }

    public function testHttpExceptionsKeepTheirPublicMessageDetailsAndHeaders(): void
    {
        $handler = new ErrorHandler(new Logger($this->tempDir()));

        $validation = $handler->toResponse(new ValidationException(['hs_code' => ['Must be 6 digits.']]));
        self::assertSame(422, $validation->status());
        self::assertSame(['hs_code' => ['Must be 6 digits.']], $validation->payload()['error']['details']);

        $unavailable = $handler->toResponse(new ServiceUnavailableException('DATABASE_UNAVAILABLE', 'The database is not available right now.', new PDOException('secret host')));
        self::assertSame(503, $unavailable->status());
        self::assertSame('30', $unavailable->headers()['Retry-After']);
        self::assertStringNotContainsString('secret host', $unavailable->body());
    }

    public function testDebugModeAddsDetails(): void
    {
        $handler = new ErrorHandler(new Logger($this->tempDir()), debug: true);
        $response = $handler->toResponse(new \LogicException('boom'));

        self::assertSame('boom', $response->payload()['debug']['message']);
    }
}
