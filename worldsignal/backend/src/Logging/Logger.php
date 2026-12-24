<?php

declare(strict_types=1);

namespace WorldSignal\Logging;

use DateTimeImmutable;
use DateTimeZone;
use Throwable;

/**
 * Small PSR-3-style logger that writes one JSON object per line to a daily file
 * (logs/app-YYYY-MM-DD.log). Sensitive keys in the context are redacted.
 * If the log folder cannot be written, it falls back to PHP's error_log so a
 * logging problem never breaks a request.
 */
final class Logger
{
    private const LEVELS = ['debug' => 100, 'info' => 200, 'notice' => 250, 'warning' => 300, 'error' => 400, 'critical' => 500];

    private const REDACT_KEYS = ['password', 'pass', 'passwd', 'secret', 'token', 'api_key', 'apikey', 'key', 'authorization', 'cookie', 'db_password', 'csrf_token'];

    private readonly int $minLevel;

    public function __construct(
        private readonly string $directory,
        string $minLevel = 'info',
        private readonly string $channel = 'app',
    ) {
        $this->minLevel = self::LEVELS[$minLevel] ?? self::LEVELS['info'];
    }

    /** @param array<string, mixed> $context */
    public function debug(string $message, array $context = []): void
    {
        $this->log('debug', $message, $context);
    }

    /** @param array<string, mixed> $context */
    public function info(string $message, array $context = []): void
    {
        $this->log('info', $message, $context);
    }

    /** @param array<string, mixed> $context */
    public function notice(string $message, array $context = []): void
    {
        $this->log('notice', $message, $context);
    }

    /** @param array<string, mixed> $context */
    public function warning(string $message, array $context = []): void
    {
        $this->log('warning', $message, $context);
    }

    /** @param array<string, mixed> $context */
    public function error(string $message, array $context = []): void
    {
        $this->log('error', $message, $context);
    }

    /** @param array<string, mixed> $context */
    public function critical(string $message, array $context = []): void
    {
        $this->log('critical', $message, $context);
    }

    /** @param array<string, mixed> $context */
    public function log(string $level, string $message, array $context = []): void
    {
        $levelValue = self::LEVELS[$level] ?? self::LEVELS['error'];
        if ($levelValue < $this->minLevel) {
            return;
        }

        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $record = [
            'ts' => $now->format('Y-m-d\TH:i:s.v\Z'),
            'level' => $level,
            'channel' => $this->channel,
            'message' => $message,
            'context' => self::sanitise($context),
        ];

        try {
            $line = json_encode($record, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR);
        } catch (Throwable) {
            $line = false;
        }
        if ($line === false) {
            $line = sprintf('{"ts":"%s","level":"%s","message":"log record could not be encoded"}', $record['ts'], $level);
        }

        $file = $this->directory . '/' . $this->channel . '-' . $now->format('Y-m-d') . '.log';
        if (! $this->ensureDirectory() || @file_put_contents($file, $line . "\n", FILE_APPEND | LOCK_EX) === false) {
            error_log('[worldsignal] ' . $line);
        }
    }

    public function currentFile(): string
    {
        return $this->directory . '/' . $this->channel . '-' . (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d') . '.log';
    }

    private function ensureDirectory(): bool
    {
        if (is_dir($this->directory)) {
            return is_writable($this->directory);
        }

        return @mkdir($this->directory, 0750, true) || is_dir($this->directory);
    }

    /**
     * Redacts secrets and turns exceptions into plain arrays.
     *
     * @param array<mixed> $context
     * @return array<mixed>
     */
    public static function sanitise(array $context, int $depth = 0): array
    {
        $clean = [];
        foreach ($context as $key => $value) {
            if (is_string($key) && in_array(strtolower($key), self::REDACT_KEYS, true)) {
                $clean[$key] = '[redacted]';
                continue;
            }
            if ($value instanceof Throwable) {
                $clean[$key] = self::describeThrowable($value);
            } elseif (is_array($value)) {
                $clean[$key] = $depth >= 5 ? '[depth limit]' : self::sanitise($value, $depth + 1);
            } elseif (is_object($value)) {
                $clean[$key] = method_exists($value, '__toString') ? (string) $value : '[object ' . $value::class . ']';
            } else {
                $clean[$key] = $value;
            }
        }

        return $clean;
    }

    /** @return array<string, mixed> */
    public static function describeThrowable(Throwable $e): array
    {
        $out = [
            'class' => $e::class,
            'message' => $e->getMessage(),
            'file' => $e->getFile(),
            'line' => $e->getLine(),
            'trace' => array_slice(explode("\n", $e->getTraceAsString()), 0, 15),
        ];
        if ($e->getPrevious() !== null) {
            $out['previous'] = self::describeThrowable($e->getPrevious());
        }

        return $out;
    }
}
