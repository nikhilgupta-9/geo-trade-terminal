<?php

declare(strict_types=1);

namespace WorldSignal\Tests\Integration;

use WorldSignal\Tests\TestCase;

/**
 * Starts PHP's built-in server on public/index.php with a given .env file, so the
 * tests go through the real front controller, headers and all.
 */
abstract class ServerTestCase extends TestCase
{
    /** @var resource|null */
    private $process = null;

    private int $port = 0;

    protected string $storage = '';

    /** @param array<string, string> $env */
    protected function startServer(array $env): void
    {
        $this->storage = $this->tempDir();
        $lines = [];
        foreach (array_merge(['STORAGE_PATH' => $this->storage], $env) as $key => $value) {
            $lines[] = $key . '="' . addcslashes($value, '"\\') . '"';
        }
        $envFile = $this->storage . '/.env';
        file_put_contents($envFile, implode("\n", $lines) . "\n");

        $public = realpath(__DIR__ . '/../../../public');
        $this->port = self::freePort();
        $cmd = [PHP_BINARY, '-S', '127.0.0.1:' . $this->port, '-t', $public, $public . '/index.php'];
        $this->process = proc_open($cmd, [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes, null, [
            'WORLDSIGNAL_ENV_FILE' => $envFile,
            'PATH' => (string) getenv('PATH'),
        ]);

        // Wait for the server to accept connections.
        for ($i = 0; $i < 50; $i++) {
            $socket = @fsockopen('127.0.0.1', $this->port, $errno, $errstr, 0.1);
            if ($socket) {
                fclose($socket);

                return;
            }
            usleep(100_000);
        }
        self::fail('PHP built-in server did not start.');
    }

    protected function tearDown(): void
    {
        if (is_resource($this->process)) {
            proc_terminate($this->process);
            proc_close($this->process);
        }
        $this->process = null;
        parent::tearDown();
    }

    /**
     * @param array<string, string> $headers
     * @return array{status: int, headers: array<string, string>, body: string, json: array<string, mixed>|null}
     */
    protected function request(string $method, string $path, ?string $body = null, array $headers = []): array
    {
        $ch = curl_init('http://127.0.0.1:' . $this->port . $path);
        $headerLines = [];
        foreach ($headers as $name => $value) {
            $headerLines[] = $name . ': ' . $value;
        }
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => true,
            CURLOPT_HTTPHEADER => $headerLines,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_NOBODY => $method === 'HEAD',
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }
        $raw = (string) curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $headerSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        curl_close($ch);

        $parsed = [];
        foreach (explode("\r\n", substr($raw, 0, $headerSize)) as $line) {
            if (str_contains($line, ':')) {
                [$name, $value] = explode(':', $line, 2);
                $parsed[strtolower(trim($name))] = trim($value);
            }
        }
        $responseBody = substr($raw, $headerSize);
        $json = json_decode($responseBody, true);

        return ['status' => $status, 'headers' => $parsed, 'body' => $responseBody, 'json' => is_array($json) ? $json : null];
    }

    /** @return array<string, string>|null DB settings from WS_TEST_DB_* or null when not provided */
    protected static function testDatabaseEnv(): ?array
    {
        $name = getenv('WS_TEST_DB_DATABASE');
        if (! is_string($name) || $name === '') {
            return null;
        }

        return [
            'DB_HOST' => (string) (getenv('WS_TEST_DB_HOST') ?: '127.0.0.1'),
            'DB_PORT' => (string) (getenv('WS_TEST_DB_PORT') ?: '3306'),
            'DB_DATABASE' => $name,
            'DB_USERNAME' => (string) getenv('WS_TEST_DB_USERNAME'),
            'DB_PASSWORD' => (string) getenv('WS_TEST_DB_PASSWORD'),
        ];
    }

    /** @return array<string, string>|null */
    public static function databaseEnvForTests(): ?array
    {
        return self::testDatabaseEnv();
    }

    private static function freePort(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $name = stream_socket_get_name($socket, false);
        fclose($socket);

        return (int) substr((string) $name, strrpos((string) $name, ':') + 1);
    }
}
