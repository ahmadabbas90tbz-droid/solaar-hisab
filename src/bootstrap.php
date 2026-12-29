<?php
declare(strict_types=1);

/**
 * Shared application bootstrap for web requests.
 *
 * Configures production-safe error logging (outside public/) so database or
 * environment errors never leak configuration details when APP_DEBUG=false.
 */
require_once dirname(__DIR__) . '/config/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/panel_repository.php';
require_once __DIR__ . '/rates_repository.php';
require_once __DIR__ . '/sizing_calculator.php';

$rootDir = dirname(__DIR__);
load_env_file($rootDir . DIRECTORY_SEPARATOR . '.env');

$isDebug = in_array(
    strtolower(trim((string) env_value('APP_DEBUG', 'false'))),
    ['1', 'true', 'yes', 'on'],
    true
);

$logDir = $rootDir . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'logs';
$logFile = $logDir . DIRECTORY_SEPARATOR . 'app.log';

if (PHP_SAPI !== 'cli') {
    ini_set('display_errors', $isDebug ? '1' : '0');
    ini_set('log_errors', '1');
    if (!is_dir($logDir)) {
        @mkdir($logDir, 0750, true);
    }
    if (is_dir($logDir) && is_writable($logDir)) {
        ini_set('error_log', $logFile);
    }

    set_exception_handler(static function (Throwable $exc) use ($isDebug, $logDir, $logFile): void {
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0750, true);
        }
        $entry = sprintf(
            "[%s] Uncaught %s: %s in %s:%d\n",
            date('Y-m-d H:i:s'),
            $exc::class,
            $exc->getMessage(),
            $exc->getFile(),
            $exc->getLine()
        );
        @error_log($entry, 3, $logFile);

        if (!headers_sent()) {
            http_response_code(500);
            header('Content-Type: text/html; charset=utf-8');
        }

        if ($isDebug) {
            echo '<h1>Application Error (Debug Mode)</h1><pre>' . e($exc->getMessage()) . '</pre>';
        } else {
            echo '<!doctype html><html lang="en"><head><meta charset="utf-8">'
                . '<title>Service Unavailable — Solaar Hisab</title></head>'
                . '<body style="font-family:sans-serif;max-width:640px;margin:3rem auto;padding:1rem;">'
                . '<h1>Temporary Service Error</h1>'
                . '<p>Solaar Hisab encountered an unexpected configuration or database error. '
                . 'Please contact the site administrator.</p></body></html>';
        }
        exit(1);
    });
}

start_secure_session();

$config = load_app_config(false);
$pdo = get_pdo($config['db']);
