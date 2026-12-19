<?php
declare(strict_types=1);

/** Load project-root .env values without overriding hosting/server variables. */
$envFile = dirname(__DIR__) . DIRECTORY_SEPARATOR . '.env';
if (is_readable($envFile)) {
    $envValues = @parse_ini_file($envFile, false, INI_SCANNER_RAW);
    if ($envValues === false) {
        throw new RuntimeException('The project .env file could not be parsed.');
    }

    foreach ($envValues as $key => $value) {
        if (!is_string($key) || !preg_match('/\A[A-Za-z_][A-Za-z0-9_]*\z/', $key)) {
            continue;
        }
        if (getenv($key) === false && is_string($value)) {
            putenv($key . '=' . $value);
            $_ENV[$key] = $value;
        }
    }
}
