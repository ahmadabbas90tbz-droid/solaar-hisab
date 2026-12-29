<?php
declare(strict_types=1);

/**
 * Escaping, URL routing, currency formatting, and flash message helpers.
 */
function e(string|int|float|null $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Format a DECIMAL PKR string into readable currency without float rounding.
 * Examples: "200000.00" -> "PKR 200,000", "200000.50" -> "PKR 200,000.50"
 */
function format_pkr(string|int|float|null $amount): string
{
    if ($amount === null || $amount === '') {
        return 'PKR 0';
    }

    $str = trim((string) $amount);
    if (!preg_match('/^-?\d+(?:\.\d+)?$/', $str)) {
        return 'PKR ' . $str;
    }

    $normalized = bcadd($str, '0', 2);
    $negative = str_starts_with($normalized, '-');
    if ($negative) {
        $normalized = substr($normalized, 1);
    }

    [$whole, $frac] = explode('.', $normalized, 2);
    $formattedWhole = '';
    $len = strlen($whole);
    for ($i = 0; $i < $len; $i++) {
        if ($i > 0 && ($len - $i) % 3 === 0) {
            $formattedWhole .= ',';
        }
        $formattedWhole .= $whole[$i];
    }

    $prefix = $negative ? '-PKR ' : 'PKR ';
    if ($frac === '00') {
        return $prefix . $formattedWhole;
    }

    return $prefix . $formattedWhole . '.' . $frac;
}

/**
 * Round a DECIMAL PKR value half-up to whole rupees at the presentation boundary.
 */
function format_pkr_rounded(string|int|float|null $amount): string
{
    if ($amount === null || $amount === '') {
        return 'PKR 0';
    }

    $str = trim((string) $amount);
    if (!preg_match('/^-?\d+(?:\.\d+)?$/', $str)) {
        return 'PKR ' . $str;
    }

    $negative = str_starts_with($str, '-');
    $abs = $negative ? substr($str, 1) : $str;
    $roundedAbs = bcadd(bcadd($abs, '0', 4), '0.5000', 0);

    if ($roundedAbs === '0') {
        return 'PKR 0';
    }

    $formatted = format_pkr($roundedAbs);
    return $negative ? ('-' . $formatted) : $formatted;
}

/**
 * Format a numeric decimal string with thousands separators (hiding trailing .00).
 */
function format_kwh(string|int|float|null $amount, int $decimals = 2): string
{
    if ($amount === null || $amount === '') {
        return '0';
    }

    $str = trim((string) $amount);
    if (!preg_match('/^-?\d+(?:\.\d+)?$/', $str)) {
        return $str;
    }

    $normalized = bcadd($str, '0', $decimals);
    $negative = str_starts_with($normalized, '-');
    if ($negative) {
        $normalized = substr($normalized, 1);
    }

    if (str_contains($normalized, '.')) {
        [$whole, $frac] = explode('.', $normalized, 2);
    } else {
        $whole = $normalized;
        $frac = '';
    }

    $formattedWhole = '';
    $len = strlen($whole);
    for ($i = 0; $i < $len; $i++) {
        if ($i > 0 && ($len - $i) % 3 === 0) {
            $formattedWhole .= ',';
        }
        $formattedWhole .= $whole[$i];
    }

    $sign = $negative ? '-' : '';
    if ($frac === '' || preg_match('/^0+$/', $frac)) {
        return $sign . $formattedWhole;
    }

    return $sign . $formattedWhole . '.' . rtrim($frac, '0');
}

/**
 * Compute base URL path so links work under both `php -S ... -t public` and XAMPP Apache.
 */
function app_base_path(): string
{
    $scriptName = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    if ($scriptName === '') {
        return '';
    }

    $dir = dirname($scriptName);
    if ($dir === '/' || $dir === '.' || $dir === '\\') {
        return '';
    }

    if (str_ends_with($dir, '/admin')) {
        $dir = dirname($dir);
    }

    if ($dir === '/' || $dir === '.' || $dir === '\\') {
        return '';
    }

    return rtrim($dir, '/');
}

function app_url(string $path): string
{
    $cleanPath = '/' . ltrim($path, '/');
    return app_base_path() . $cleanPath;
}

function set_flash(string $type, string $message): void
{
    $_SESSION['_flashes'][] = ['type' => $type, 'message' => $message];
}

function consume_flashes(): array
{
    $flashes = $_SESSION['_flashes'] ?? [];
    unset($_SESSION['_flashes']);
    return is_array($flashes) ? $flashes : [];
}

function redirect_to(string $path): never
{
    header('Location: ' . app_url($path), true, 302);
    exit;
}
