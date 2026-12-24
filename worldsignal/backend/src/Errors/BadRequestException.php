<?php

declare(strict_types=1);

namespace WorldSignal\Errors;

use Throwable;

final class BadRequestException extends HttpException
{
    public function __construct(string $message = 'The request could not be understood.', ?Throwable $previous = null)
    {
        parent::__construct(400, 'BAD_REQUEST', $message, [], [], $previous);
    }
}
