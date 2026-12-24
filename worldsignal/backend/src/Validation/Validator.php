<?php

declare(strict_types=1);

namespace WorldSignal\Validation;

use WorldSignal\Errors\ValidationException;

/**
 * Small, explicit input validator. Each rule returns the cleaned value;
 * all field errors are collected and thrown together as a 422.
 *
 *   $v = new Validator($request->json());
 *   $email = $v->email('email');
 *   $name  = $v->string('name', min: 2, max: 120);
 *   $v->rejectUnknown(['email', 'name']);
 *   $v->validate();
 */
final class Validator
{
    /** @var array<string, list<string>> */
    private array $errors = [];

    /** @param array<string, mixed> $data */
    public function __construct(private readonly array $data)
    {
    }

    public function string(string $field, int $min = 1, int $max = 255, bool $required = true, bool $trim = true): ?string
    {
        $value = $this->data[$field] ?? null;
        if ($value === null || $value === '') {
            if ($required) {
                $this->add($field, 'This field is required.');
            }

            return null;
        }
        if (! is_string($value)) {
            $this->add($field, 'Must be text.');

            return null;
        }
        if ($trim) {
            $value = trim($value);
        }
        if (! mb_check_encoding($value, 'UTF-8') || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value)) {
            $this->add($field, 'Contains characters that are not allowed.');

            return null;
        }
        $length = mb_strlen($value);
        if ($length < $min) {
            $this->add($field, sprintf('Must be at least %d characters.', $min));
        } elseif ($length > $max) {
            $this->add($field, sprintf('Must be at most %d characters.', $max));
        }

        return $value;
    }

    public function email(string $field, bool $required = true): ?string
    {
        $value = $this->string($field, 3, 190, $required);
        if ($value === null) {
            return null;
        }
        $value = mb_strtolower($value);
        if (filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
            $this->add($field, 'Must be a valid email address.');

            return null;
        }

        return $value;
    }

    /** Raw password: not trimmed, length checked in bytes by PasswordPolicy. */
    public function password(string $field): ?string
    {
        $value = $this->data[$field] ?? null;
        if (! is_string($value) || $value === '') {
            $this->add($field, 'This field is required.');

            return null;
        }

        return $value;
    }

    /** @param list<string> $allowed */
    public function enum(string $field, array $allowed, bool $required = true): ?string
    {
        $value = $this->data[$field] ?? null;
        if ($value === null || $value === '') {
            if ($required) {
                $this->add($field, 'This field is required.');
            }

            return null;
        }
        if (! is_string($value) || ! in_array($value, $allowed, true)) {
            $this->add($field, 'Must be one of: ' . implode(', ', $allowed) . '.');

            return null;
        }

        return $value;
    }

    public function positiveInt(string $field, bool $required = true): ?int
    {
        $value = $this->data[$field] ?? null;
        if ($value === null || $value === '') {
            if ($required) {
                $this->add($field, 'This field is required.');
            }

            return null;
        }
        if (is_int($value) && $value > 0) {
            return $value;
        }
        if (is_string($value) && preg_match('/^[1-9]\d{0,18}$/', $value)) {
            return (int) $value;
        }
        $this->add($field, 'Must be a positive whole number.');

        return null;
    }

    /** @param list<string> $known */
    public function rejectUnknown(array $known): void
    {
        foreach (array_keys($this->data) as $key) {
            if (! in_array($key, $known, true)) {
                $this->add((string) $key, 'Unknown field.');
            }
        }
    }

    public function add(string $field, string $message): void
    {
        $this->errors[$field][] = $message;
    }

    /** @return array<string, list<string>> */
    public function errors(): array
    {
        return $this->errors;
    }

    public function validate(): void
    {
        if ($this->errors !== []) {
            throw new ValidationException($this->errors);
        }
    }
}
