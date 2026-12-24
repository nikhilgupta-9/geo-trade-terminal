<?php

declare(strict_types=1);

namespace WorldSignal\Errors;

use Throwable;

final class ServiceUnavailableException extends HttpException
{
    public function __construct(
        string $errorCode = 'SERVICE_UNAVAILABLE',
        string $message = 'This service is temporarily unavailable. Please try again shortly.',
        ?Throwable $previous = null,
    ) {
        parent::__construct(503, $errorCode, $message, [], ['Retry-After' => '30'], $previous);
    }
}
