<?php

declare(strict_types=1);

/** Finds the .env file for CLI scripts: WORLDSIGNAL_ENV_FILE, else worldsignal/.env, else none. */
function worldsignal_cli_env_file(): ?string
{
    $fromEnv = getenv('WORLDSIGNAL_ENV_FILE');
    if (is_string($fromEnv) && $fromEnv !== '') {
        return $fromEnv;
    }
    $local = dirname(__DIR__, 2) . '/.env';

    return is_file($local) ? $local : null;
}
