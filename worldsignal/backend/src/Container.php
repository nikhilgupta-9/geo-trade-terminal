<?php

declare(strict_types=1);

namespace WorldSignal;

use Closure;
use RuntimeException;

/** Tiny service container: register a factory per id, get a shared instance. */
final class Container
{
    /** @var array<string, Closure(self): object> */
    private array $factories = [];

    /** @var array<string, object> */
    private array $instances = [];

    /** @param Closure(self): object $factory */
    public function set(string $id, Closure $factory): void
    {
        $this->factories[$id] = $factory;
        unset($this->instances[$id]);
    }

    public function instance(string $id, object $object): void
    {
        $this->instances[$id] = $object;
    }

    public function has(string $id): bool
    {
        return isset($this->instances[$id]) || isset($this->factories[$id]);
    }

    /**
     * @template T of object
     * @param class-string<T>|string $id
     * @return T|object
     */
    public function get(string $id): object
    {
        if (isset($this->instances[$id])) {
            return $this->instances[$id];
        }
        if (! isset($this->factories[$id])) {
            throw new RuntimeException(sprintf('No service registered for %s.', $id));
        }

        return $this->instances[$id] = ($this->factories[$id])($this);
    }
}
