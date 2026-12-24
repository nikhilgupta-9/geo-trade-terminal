<?php

declare(strict_types=1);

namespace WorldSignal\Errors;

final class UnauthenticatedException extends HttpException
{
    public function __construct(string $code = 'UNAUTHENTICATED', string $message = 'Please sign in to continue.')
    {
        parent::__construct(401, $code, $message);
    }
}
