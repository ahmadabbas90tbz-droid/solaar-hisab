<?php
declare(strict_types=1);

/**
 * CLI tool to create or add an administrator account without storing credentials in source files.
 *
 * Interactive usage:
 *   php bin/create_admin.php
 *
 * Non-interactive usage:
 *   php bin/create_admin.php --username=admin --password="StrongPassword123"
 */
if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script must be run from the command line.\n");
    exit(1);
}

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/src/db.php';

$options = getopt('', ['username::', 'password::']);
$username = isset($options['username']) ? trim((string) $options['username']) : '';
$password = isset($options['password']) ? (string) $options['password'] : '';

if ($username === '') {
    echo 'Admin username: ';
    $username = trim((string) fgets(STDIN));
}

if ($username === '') {
    fwrite(STDERR, "Error: Username cannot be blank.\n");
    exit(1);
}

if (mb_strlen($username) > 80) {
    fwrite(STDERR, "Error: Username must be 80 characters or fewer.\n");
    exit(1);
}

if ($password === '') {
    echo 'Admin password (min 8 chars): ';
    $password = rtrim((string) fgets(STDIN), "\r\n");
}

if (strlen($password) < 8) {
    fwrite(STDERR, "Error: Password must be at least 8 characters.\n");
    exit(1);
}

$config = load_app_config(false);
$pdo = get_pdo($config['db']);

$existingStmt = $pdo->prepare('SELECT id FROM admins WHERE username = :username');
$existingStmt->execute([':username' => $username]);
if ($existingStmt->fetch() !== false) {
    fwrite(STDERR, "Error: An administrator with username '{$username}' already exists.\n");
    exit(1);
}

$hash = password_hash($password, PASSWORD_DEFAULT);
$insertStmt = $pdo->prepare(
    'INSERT INTO admins (username, password_hash) VALUES (:username, :password_hash)'
);
$insertStmt->execute([
    ':username' => $username,
    ':password_hash' => $hash,
]);

echo "Administrator '{$username}' created successfully.\n";
