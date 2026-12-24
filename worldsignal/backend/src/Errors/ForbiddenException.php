<?php

declare(strict_types=1);

namespace WorldSignal\Errors;

final class ForbiddenException extends HttpException
{
    public function __construct(string $message = 'You do not have permission to do this.', string $code = 'FORBIDDEN')
    {
        parent::__construct(403, $code, $message);
    }
}
