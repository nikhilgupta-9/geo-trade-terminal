<?php

declare(strict_types=1);

namespace WorldSignal\Errors;

use ErrorException;
use Throwable;
use WorldSignal\Http\JsonResponse;
use WorldSignal\Logging\Logger;

/**
 * Turns any Throwable into a safe JSON error response and logs it.
 *
 * - HttpException: its status, code and public message are shown.
 * - Anything else: a generic 500 message; the real exception goes to the log only.
 * - With $debug on (local/testing only, enforced by Config), exception details are
 *   added under "debug" to help development.
 */
final class ErrorHandler
{
    public const GENERIC_MESSAGE = 'Something went wrong on our side. Please try again; if it keeps happening, quote the request id.';

    public function __construct(
        private readonly Logger $logger,
        private readonly bool $debug = false,
    ) {
    }

    public function toResponse(Throwable $e, string $requestId = ''): JsonResponse
    {
        if ($e instanceof HttpException) {
            $level = $e->status() >= 500 ? 'error' : 'info';
            $this->logger->log($level, 'HTTP ' . $e->status() . ' ' . $e->errorCode(), [
                'request_id' => $requestId,
                'exception' => $e->getPrevious() ?? $e,
            ]);
            $response = JsonResponse::error($e->status(), $e->errorCode(), $e->getMessage(), $e->details());
            foreach ($e->headers() as $name => $value) {
                $response = $response->withHeader($name, $value);
            }
        } else {
            $this->logger->error('Unhandled exception', ['request_id' => $requestId, 'exception' => $e]);
            $response = JsonResponse::error(500, 'INTERNAL_ERROR', self::GENERIC_MESSAGE);
        }

        if ($this->debug) {
            $response = $response->withDebug(Logger::describeThrowable($e));
        }

        return $response;
    }

    /**
     * Converts PHP warnings/notices into exceptions (so nothing fails silently) and
     * makes fatal errors still answer with the JSON envelope.
     */
    public function register(): void
    {
        set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
            if (! (error_reporting() & $severity)) {
                return false; // silenced with @
            }
            throw new ErrorException($message, 0, $severity, $file, $line);
        });

        register_shutdown_function(function (): void {
            $error = error_get_last();
            if ($error === null || ! in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true)) {
                return;
            }
            $this->logger->critical('Fatal error', ['error' => $error]);
            if (! headers_sent()) {
                JsonResponse::error(500, 'INTERNAL_ERROR', self::GENERIC_MESSAGE)->send();
            }
        });
    }
}
