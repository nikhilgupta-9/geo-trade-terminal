<?php

declare(strict_types=1);

namespace WorldSignal\Errors;

final class CsrfMismatchException extends HttpException
{
    public function __construct()
    {
        parent::__construct(419, 'CSRF_MISMATCH', 'Your session security token is missing or out of date. Refresh the page and try again.');
    }
}
