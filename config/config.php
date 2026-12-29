<?php
declare(strict_types=1);

/**
 * Loads environment variables from project-root .env (if present)
 * and returns the MySQL & application configuration.
 *
 * Credentials remain outside public/ and outside version control.
 */
function load_env_file(string $path): void
{
    if (!is_file($path) || !is_readable($path)) {
        return;
    }

    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        return;
    }

    foreach ($lines as $line) {
        $trimmed = trim($line);
        if ($trimmed === '' || str_starts_with($trimmed, '#')) {
            continue;
        }

        $eqPos = strpos($trimmed, '=');
        if ($eqPos === false) {
            continue;
        }

        $key = trim(substr($trimmed, 0, $eqPos));
        $val = trim(substr($trimmed, $eqPos + 1));

        if ($key === '') {
            continue;
        }

        if (
            (str_starts_with($val, '"') && str_ends_with($val, '"'))
            || (str_starts_with($val, "'") && str_ends_with($val, "'"))
        ) {
            $val = substr($val, 1, -1);
        }

        if (getenv($key) === false && !array_key_exists($key, $_ENV)) {
            putenv($key . '=' . $val);
            $_ENV[$key] = $val;
        }
    }
}

function env_value(string $key, ?string $default = null): ?string
{
    $val = getenv($key);
    if ($val !== false) {
        return $val;
    }
    if (array_key_exists($key, $_ENV)) {
        return (string) $_ENV[$key];
    }
    return $default;
}

function load_app_config(bool $useTestDb = false): array
{
    $rootDir = dirname(__DIR__);
    load_env_file($rootDir . DIRECTORY_SEPARATOR . '.env');

    $dbHost = trim((string) env_value('DB_HOST', '127.0.0.1'));
    $dbPort = trim((string) env_value('DB_PORT', '3306'));
    $dbUser = trim((string) env_value('DB_USER', ''));
    $dbPass = (string) env_value('DB_PASS', '');
    $dbNameKey = $useTestDb ? 'TEST_DB_NAME' : 'DB_NAME';
    $dbName = trim((string) env_value($dbNameKey, ''));

    if ($dbName === '' || $dbUser === '') {
        throw new RuntimeException(
            sprintf(
                'Missing required database configuration (%s and DB_USER). Copy .env.example to .env and configure MySQL.',
                $dbNameKey
            )
        );
    }

    $prRaw = trim((string) env_value('SOLAR_PERFORMANCE_RATIO', '0.80'));
    if (!preg_match('/^\d+(?:\.\d+)?$/', $prRaw) || (float) $prRaw <= 0.0 || (float) $prRaw > 1.0) {
        throw new RuntimeException('SOLAR_PERFORMANCE_RATIO must be greater than 0 and at most 1.00.');
    }

    $timeoutRaw = (int) env_value('NASA_POWER_TIMEOUT_SECONDS', '12');
    $ttlDaysRaw = (int) env_value('SOLAR_CACHE_TTL_DAYS', '90');

    return [
        'app_debug' => in_array(
            strtolower(trim((string) env_value('APP_DEBUG', 'false'))),
            ['1', 'true', 'yes', 'on'],
            true
        ),
        'db' => [
            'host' => $dbHost !== '' ? $dbHost : '127.0.0.1',
            'port' => $dbPort !== '' ? $dbPort : '3306',
            'name' => $dbName,
            'user' => $dbUser,
            'pass' => $dbPass,
            'charset' => 'utf8mb4',
        ],
        'solar' => [
            'performance_ratio' => $prRaw,
            'nasa_timeout_seconds' => $timeoutRaw > 0 ? $timeoutRaw : 12,
            'cache_ttl_days' => $ttlDaysRaw > 0 ? $ttlDaysRaw : 90,
        ],
    ];
}
