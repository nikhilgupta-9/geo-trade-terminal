<?php

declare(strict_types=1);

namespace WorldSignal\Errors;

final class TooManyRequestsException extends HttpException
{
    public function __construct(int $retryAfterSeconds, string $message = 'Too many attempts. Please wait and try again.')
    {
        parent::__construct(429, 'RATE_LIMITED', $message, ['retry_after_seconds' => $retryAfterSeconds], ['Retry-After' => (string) $retryAfterSeconds]);
    }
}
