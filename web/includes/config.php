<?php
/**
 * Configuration is read from a .env file (repo root or web/ folder) and
 * from real environment variables. See .env.example for all keys.
 */
declare(strict_types=1);

function load_env(): array
{
    static $env = null;
    if ($env !== null) {
        return $env;
    }
    $env = [];
    foreach ([dirname(APP_ROOT) . '/.env', APP_ROOT . '/.env'] as $file) {
        if (!is_readable($file)) {
            continue;
        }
        foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) {
                continue;
            }
            [$key, $value] = array_map('trim', explode('=', $line, 2));
            $env[$key] = trim($value, "\"'");
        }
    }
    return $env;
}

function config(string $key, ?string $default = null): ?string
{
    $value = getenv($key);
    if ($value !== false && $value !== '') {
        return $value;
    }
    return load_env()[$key] ?? $default;
}
