<?php

declare(strict_types=1);

namespace WorldSignal\Tests;

use WorldSignal\Config\Config;
use WorldSignal\Config\Env;

abstract class TestCase extends \PHPUnit\Framework\TestCase
{
    /** @var list<string> */
    private array $tempDirs = [];

    protected function tempDir(): string
    {
        $dir = sys_get_temp_dir() . '/ws-test-' . bin2hex(random_bytes(6));
        mkdir($dir, 0777, true);
        $this->tempDirs[] = $dir;

        return $dir;
    }

    /** @param array<string, string> $overrides */
    protected function config(array $overrides = [], ?string $storage = null): Config
    {
        $values = array_merge([
            'APP_ENV' => 'testing',
            'APP_DEBUG' => 'false',
            'LOG_LEVEL' => 'debug',
        ], $overrides);

        return Config::fromEnv(new Env($values), $storage ?? $this->tempDir());
    }

    protected function tearDown(): void
    {
        foreach ($this->tempDirs as $dir) {
            self::removeTree($dir);
        }
        $this->tempDirs = [];
        parent::tearDown();
    }

    private static function removeTree(string $dir): void
    {
        if (! is_dir($dir) || ! str_starts_with($dir, sys_get_temp_dir() . '/ws-test-')) {
            return;
        }
        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($items as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($dir);
    }
}
