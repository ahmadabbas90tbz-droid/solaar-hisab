<?php
declare(strict_types=1);

/**
 * Versioned SQL migration runner for MySQL.
 *
 * Usage:
 *   php bin/migrate.php
 *   php bin/migrate.php --test
 */
require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/src/db.php';

function run_migrations(PDO $pdo, string $migrationsDir): array
{
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS schema_migrations (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            migration VARCHAR(255) NOT NULL UNIQUE,
            applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );

    $appliedStmt = $pdo->query('SELECT migration FROM schema_migrations');
    $applied = array_flip($appliedStmt->fetchAll(PDO::FETCH_COLUMN));

    $files = glob($migrationsDir . DIRECTORY_SEPARATOR . '*.sql');
    if ($files === false) {
        throw new RuntimeException('Failed to read migrations directory.');
    }
    sort($files, SORT_STRING);

    $newlyApplied = [];
    foreach ($files as $filePath) {
        $name = basename($filePath);
        if (isset($applied[$name])) {
            continue;
        }

        $sql = file_get_contents($filePath);
        if ($sql === false) {
            throw new RuntimeException("Unable to read migration file: {$name}");
        }

        // Split on statement-ending semicolons while ignoring comment-only lines.
        $lines = preg_split('/\R/', $sql) ?: [];
        $cleanLines = array_filter(
            $lines,
            static fn(string $line): bool => !str_starts_with(ltrim($line), '--')
        );
        $cleanSql = implode("\n", $cleanLines);
        $statements = array_filter(
            array_map('trim', explode(';', $cleanSql)),
            static fn(string $stmt): bool => $stmt !== ''
        );

        foreach ($statements as $statement) {
            $pdo->exec($statement);
        }

        $insert = $pdo->prepare('INSERT INTO schema_migrations (migration) VALUES (:migration)');
        $insert->execute([':migration' => $name]);
        $newlyApplied[] = $name;
    }

    return $newlyApplied;
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    $useTestDb = in_array('--test', $argv ?? [], true);
    $config = load_app_config($useTestDb);

    $serverPdo = get_server_pdo($config['db']);
    $dbNameQuoted = '`' . str_replace('`', '``', $config['db']['name']) . '`';
    $serverPdo->exec("CREATE DATABASE IF NOT EXISTS {$dbNameQuoted} CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

    $pdo = get_pdo($config['db']);
    $applied = run_migrations($pdo, dirname(__DIR__) . '/database/migrations');

    if ($applied === []) {
        echo "No pending migrations for database '{$config['db']['name']}'.\n";
    } else {
        foreach ($applied as $migration) {
            echo "Applied migration: {$migration}\n";
        }
    }
}
