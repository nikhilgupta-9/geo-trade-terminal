<?php

declare(strict_types=1);

namespace WorldSignal\Errors;

use RuntimeException;
use Throwable;

/**
 * An error that is safe to show to the API client. Its message is written for
 * users; anything internal belongs in the previous exception, which is only logged.
 */
class HttpException extends RuntimeException
{
    /**
     * @param array<string, mixed>  $details shown to the client (e.g. field errors)
     * @param array<string, string> $headers extra response headers
     */
    public function __construct(
        private readonly int $status,
        private readonly string $errorCode,
        string $publicMessage,
        private readonly array $details = [],
        private readonly array $headers = [],
        ?Throwable $previous = null,
    ) {
        parent::__construct($publicMessage, 0, $previous);
    }

    public function status(): int
    {
        return $this->status;
    }

    public function errorCode(): string
    {
        return $this->errorCode;
    }

    /** @return array<string, mixed> */
    public function details(): array
    {
        return $this->details;
    }

    /** @return array<string, string> */
    public function headers(): array
    {
        return $this->headers;
    }
}
