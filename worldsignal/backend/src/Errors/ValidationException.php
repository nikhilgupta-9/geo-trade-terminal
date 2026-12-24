<?php

declare(strict_types=1);

namespace WorldSignal\Errors;

final class ValidationException extends HttpException
{
    /** @param array<string, list<string>> $fieldErrors */
    public function __construct(array $fieldErrors, string $message = 'Some fields are invalid.')
    {
        parent::__construct(422, 'VALIDATION_ERROR', $message, $fieldErrors);
    }
}
