<?php

declare(strict_types=1);

namespace WorldSignal\Errors;

final class UnsupportedMediaTypeException extends HttpException
{
    public function __construct()
    {
        parent::__construct(415, 'UNSUPPORTED_MEDIA_TYPE', 'Send the request body as application/json.');
    }
}
