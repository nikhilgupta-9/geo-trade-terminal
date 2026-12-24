<?php

declare(strict_types=1);

namespace WorldSignal\Config;

use RuntimeException;

/**
 * Minimal .env loader with no dependencies.
 *
 * Supports `KEY=value`, `KEY="quoted value"`, `KEY='literal'`, `export KEY=value`,
 * blank lines and `#` comments. No variable interpolation, on purpose.
 * Values already present in the real process environment win over the file,
 * so a host-level setting can always override a file value.
 */
final class Env
{
    /** @var array<string, string> */
    private array $values;

    /** @param array<string, string> $values */
    public function __construct(array $values)
    {
        $this->values = $values;
    }

    /**
     * Builds the environment from an optional .env file plus the real process environment.
     *
     * @param array<string, string>|null $processEnv defaults to getenv()
     */
    public static function load(?string $file, ?array $processEnv = null): self
    {
        $fileValues = [];
        if ($file !== null && $file !== '') {
            if (! is_file($file) || ! is_readable($file)) {
                throw new RuntimeException('Environment file not found or not readable.');
            }
            $fileValues = self::parse((string) file_get_contents($file));
        }

        $processEnv ??= getenv();

        return new self(array_merge($fileValues, array_filter($processEnv, 'is_string')));
    }

    /** @return array<string, string> */
    public static function parse(string $contents): array
    {
        $values = [];
        $lines = preg_split('/\r\n|\n|\r/', $contents) ?: [];

        foreach ($lines as $number => $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            if (str_starts_with($line, 'export ')) {
                $line = ltrim(substr($line, 7));
            }

            $eq = strpos($line, '=');
            if ($eq === false) {
                throw new RuntimeException(sprintf('Invalid line %d in environment file.', $number + 1));
            }

            $key = trim(substr($line, 0, $eq));
            if (! preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $key)) {
                throw new RuntimeException(sprintf('Invalid variable name on line %d of environment file.', $number + 1));
            }

            $values[$key] = self::parseValue(trim(substr($line, $eq + 1)));
        }

        return $values;
    }

    private static function parseValue(string $raw): string
    {
        if ($raw === '') {
            return '';
        }

        $quote = $raw[0];
        if (($quote === '"' || $quote === "'") && strlen($raw) >= 2) {
            $end = strrpos($raw, $quote);
            if ($end !== false && $end > 0) {
                $inner = substr($raw, 1, $end - 1);

                return $quote === '"'
                    ? strtr($inner, ['\\n' => "\n", '\\r' => "\r", '\\t' => "\t", '\\"' => '"', '\\\\' => '\\'])
                    : $inner;
            }
        }

        // Unquoted: strip an inline comment that follows whitespace.
        $hash = strpos($raw, ' #');

        return rtrim($hash === false ? $raw : substr($raw, 0, $hash));
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->values);
    }

    public function string(string $key, ?string $default = null): ?string
    {
        return $this->values[$key] ?? $default;
    }

    public function required(string $key): string
    {
        $value = $this->values[$key] ?? '';
        if ($value === '') {
            throw new RuntimeException(sprintf('Required environment variable %s is not set.', $key));
        }

        return $value;
    }

    public function bool(string $key, bool $default = false): bool
    {
        if (! isset($this->values[$key])) {
            return $default;
        }

        return match (strtolower(trim($this->values[$key]))) {
            '1', 'true', 'yes', 'on' => true,
            '0', 'false', 'no', 'off', '' => false,
            default => throw new RuntimeException(sprintf('Environment variable %s must be a boolean.', $key)),
        };
    }

    public function int(string $key, int $default): int
    {
        if (! isset($this->values[$key]) || $this->values[$key] === '') {
            return $default;
        }
        if (! preg_match('/^-?\d+$/', trim($this->values[$key]))) {
            throw new RuntimeException(sprintf('Environment variable %s must be an integer.', $key));
        }

        return (int) $this->values[$key];
    }
}
