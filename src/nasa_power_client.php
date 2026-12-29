<?php
declare(strict_types=1);

/**
 * NASA POWER API v2 Climatology client and MySQL cache layer.
 *
 * Official docs: https://power.larc.nasa.gov/docs/services/api/temporal/climatology/
 * Endpoint:      https://power.larc.nasa.gov/api/temporal/climatology/point
 * Parameter:     ALLSKY_SFC_SW_DWN (All Sky Surface Shortwave Downward Irradiance)
 * Units:         kW-hr/m^2/day (monthly mean daily value, equivalent peak sun hours/day)
 * Fill value:    -999
 * Range (v2.10): 25-year climatology (January 2001 - December 2025)
 */

const NASA_POWER_ENDPOINT = 'https://power.larc.nasa.gov/api/temporal/climatology/point';
const NASA_POWER_PARAMETER = 'ALLSKY_SFC_SW_DWN';
const NASA_POWER_COMMUNITY = 'RE';
const NASA_POWER_HISTORICAL_PERIOD = 'climatology_2001_2025';
const NASA_POWER_PERIOD_LABEL = 'January 2001 – December 2025 (25-year climatology)';
const NASA_POWER_SOURCE_NAME = 'NASA POWER Climatology API';
const NASA_POWER_DOCS_URL = 'https://power.larc.nasa.gov/docs/services/api/temporal/climatology/';

const NASA_POWER_MONTH_KEYS = [
    1 => 'JAN',
    2 => 'FEB',
    3 => 'MAR',
    4 => 'APR',
    5 => 'MAY',
    6 => 'JUN',
    7 => 'JUL',
    8 => 'AUG',
    9 => 'SEP',
    10 => 'OCT',
    11 => 'NOV',
    12 => 'DEC',
];

function build_nasa_power_url(string $latitude, string $longitude): string
{
    $query = http_build_query([
        'parameters' => NASA_POWER_PARAMETER,
        'community' => NASA_POWER_COMMUNITY,
        'longitude' => $longitude,
        'latitude' => $latitude,
        'format' => 'JSON',
    ]);
    return NASA_POWER_ENDPOINT . '?' . $query;
}

/**
 * Execute an HTTP GET request to NASA POWER using PHP cURL.
 *
 * @return array{status: int, body: string, error: string}
 */
function nasa_power_curl_fetch(string $url, int $timeoutSeconds = 12): array
{
    if (!function_exists('curl_init')) {
        return [
            'status' => 0,
            'body' => '',
            'error' => 'PHP cURL extension is not available.',
        ];
    }

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => min(5, max(1, $timeoutSeconds)),
        CURLOPT_TIMEOUT => max(1, $timeoutSeconds),
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS => 3,
        CURLOPT_USERAGENT => 'SolaarHisab/2.0 (FYP Decision Support)',
    ]);

    $body = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);

    if ($body === false || $error !== '') {
        return [
            'status' => $status,
            'body' => '',
            'error' => $error !== '' ? $error : 'cURL request failed.',
        ];
    }

    return [
        'status' => $status,
        'body' => (string) $body,
        'error' => '',
    ];
}

/**
 * Parse and strictly validate NASA POWER climatology JSON response.
 *
 * Distinguishes monthly mean daily kWh/m^2/day from other units, converts MJ/m^2/day
 * only if explicitly reported, rejects fill values (-999), missing months, or non-positive values.
 *
 * @return array{
 *     ok: bool,
 *     monthly?: array<int, string>,
 *     units?: string,
 *     api_range?: string,
 *     error?: string
 * }
 */
function parse_nasa_power_response(string $rawBody, int $httpStatus): array
{
    if ($httpStatus !== 200) {
        return [
            'ok' => false,
            'error' => "NASA POWER API returned HTTP status {$httpStatus}.",
        ];
    }

    $json = json_decode($rawBody, true);
    if (!is_array($json)) {
        return [
            'ok' => false,
            'error' => 'NASA POWER API returned malformed JSON.',
        ];
    }

    $paramMeta = $json['parameters'][NASA_POWER_PARAMETER] ?? null;
    $rawUnits = is_array($paramMeta) ? trim((string) ($paramMeta['units'] ?? '')) : '';
    $normalizedUnits = strtolower($rawUnits);

    $divisor = null;
    if (in_array($normalizedUnits, ['kw-hr/m^2/day', 'kwh/m^2/day', 'kwh/m2/day'], true)) {
        $divisor = '1';
    } elseif (in_array($normalizedUnits, ['mj/m^2/day', 'mj/m2/day'], true)) {
        $divisor = '3.6';
    } else {
        return [
            'ok' => false,
            'error' => 'NASA POWER response did not report expected daily irradiance units.',
        ];
    }

    $paramValues = $json['properties']['parameter'][NASA_POWER_PARAMETER] ?? null;
    if (!is_array($paramValues)) {
        return [
            'ok' => false,
            'error' => 'NASA POWER response is missing monthly solar radiation values.',
        ];
    }

    $fillValue = (float) ($json['header']['fill_value'] ?? -999);
    $monthly = [];

    foreach (NASA_POWER_MONTH_KEYS as $monthNum => $monthKey) {
        if (!array_key_exists($monthKey, $paramValues)) {
            return [
                'ok' => false,
                'error' => "NASA POWER response is missing data for month {$monthKey}.",
            ];
        }

        $rawVal = $paramValues[$monthKey];
        if (!is_int($rawVal) && !is_float($rawVal) && !(is_string($rawVal) && is_numeric($rawVal))) {
            return [
                'ok' => false,
                'error' => "NASA POWER returned non-numeric radiation data for {$monthKey}.",
            ];
        }

        $floatVal = (float) $rawVal;
        if (abs($floatVal - $fillValue) < 0.0001 || $floatVal <= 0.0) {
            return [
                'ok' => false,
                'error' => "NASA POWER returned missing or invalid solar data for {$monthKey}.",
            ];
        }

        $valStr = number_format($floatVal, 4, '.', '');
        if ($divisor !== '1') {
            $valStr = bcdiv($valStr, $divisor, 4);
        }
        $monthly[$monthNum] = $valStr;
    }

    return [
        'ok' => true,
        'monthly' => $monthly,
        'units' => 'kWh/m^2/day',
        'api_range' => (string) ($json['header']['range'] ?? NASA_POWER_PERIOD_LABEL),
    ];
}

function find_cached_solar_radiation(PDO $pdo, string $latitude, string $longitude): ?array
{
    $stmt = $pdo->prepare(
        'SELECT id, latitude, longitude, parameter_code, historical_period, source_name, units,
                monthly_values_json, fetched_at
         FROM solar_radiation_cache
         WHERE latitude = :lat
           AND longitude = :lon
           AND parameter_code = :param
           AND historical_period = :period
         LIMIT 1'
    );
    $stmt->execute([
        ':lat' => bcadd($latitude, '0', 4),
        ':lon' => bcadd($longitude, '0', 4),
        ':param' => NASA_POWER_PARAMETER,
        ':period' => NASA_POWER_HISTORICAL_PERIOD,
    ]);
    $row = $stmt->fetch();
    if ($row === false) {
        return null;
    }

    $decoded = json_decode((string) $row['monthly_values_json'], true);
    if (!is_array($decoded) || count($decoded) !== 12) {
        return null;
    }

    $monthly = [];
    for ($m = 1; $m <= 12; $m++) {
        $key = (string) $m;
        if (!isset($decoded[$key]) || !is_numeric($decoded[$key]) || (float) $decoded[$key] <= 0.0) {
            return null;
        }
        $monthly[$m] = bcadd((string) $decoded[$key], '0', 4);
    }

    $row['monthly'] = $monthly;
    return $row;
}

function save_cached_solar_radiation(
    PDO $pdo,
    string $latitude,
    string $longitude,
    array $monthly,
    string $sourceName = NASA_POWER_SOURCE_NAME,
    string $units = 'kWh/m^2/day'
): void {
    $jsonPayload = json_encode($monthly, JSON_THROW_ON_ERROR);
    $stmt = $pdo->prepare(
        'INSERT INTO solar_radiation_cache
            (latitude, longitude, parameter_code, historical_period, source_name, units, monthly_values_json, fetched_at)
         VALUES
            (:lat, :lon, :param, :period, :source_name, :units, :json_payload, CURRENT_TIMESTAMP)
         ON DUPLICATE KEY UPDATE
            source_name = VALUES(source_name),
            units = VALUES(units),
            monthly_values_json = VALUES(monthly_values_json),
            fetched_at = CURRENT_TIMESTAMP'
    );
    $stmt->execute([
        ':lat' => bcadd($latitude, '0', 4),
        ':lon' => bcadd($longitude, '0', 4),
        ':param' => NASA_POWER_PARAMETER,
        ':period' => NASA_POWER_HISTORICAL_PERIOD,
        ':source_name' => $sourceName,
        ':units' => $units,
        ':json_payload' => $jsonPayload,
    ]);
}

/**
 * Retrieve 12 monthly solar radiation values (kWh/m^2/day) via cache or live NASA POWER cURL.
 *
 * @return array{
 *     ok: bool,
 *     monthly?: array<int, string>,
 *     source_status: string,
 *     source_name: string,
 *     historical_period: string,
 *     units: string,
 *     fetched_at?: string,
 *     error?: string
 * }
 */
function get_monthly_solar_radiation(
    PDO $pdo,
    string $latitude,
    string $longitude,
    int $timeoutSeconds = 12,
    int $ttlDays = 90,
    ?callable $httpFetcher = null,
    bool $forceRefresh = false
): array {
    $cached = find_cached_solar_radiation($pdo, $latitude, $longitude);

    if (!$forceRefresh && $cached !== null) {
        $fetchedTs = strtotime((string) $cached['fetched_at']);
        $maxAgeSeconds = max(1, $ttlDays) * 86400;
        if ($fetchedTs !== false && (time() - $fetchedTs) <= $maxAgeSeconds) {
            return [
                'ok' => true,
                'monthly' => $cached['monthly'],
                'source_status' => 'cached',
                'source_name' => (string) $cached['source_name'],
                'historical_period' => NASA_POWER_PERIOD_LABEL,
                'units' => (string) $cached['units'],
                'fetched_at' => (string) $cached['fetched_at'],
            ];
        }
    }

    $url = build_nasa_power_url($latitude, $longitude);
    $fetcher = $httpFetcher ?? static fn(string $u, int $t): array => nasa_power_curl_fetch($u, $t);
    $response = $fetcher($url, $timeoutSeconds);

    $parsed = ($response['error'] === '')
        ? parse_nasa_power_response((string) ($response['body'] ?? ''), (int) ($response['status'] ?? 0))
        : ['ok' => false, 'error' => (string) $response['error']];

    if ($parsed['ok']) {
        save_cached_solar_radiation($pdo, $latitude, $longitude, $parsed['monthly']);
        return [
            'ok' => true,
            'monthly' => $parsed['monthly'],
            'source_status' => 'live',
            'source_name' => NASA_POWER_SOURCE_NAME,
            'historical_period' => NASA_POWER_PERIOD_LABEL,
            'units' => $parsed['units'],
            'fetched_at' => date('Y-m-d H:i:s'),
        ];
    }

    if ($cached !== null) {
        return [
            'ok' => true,
            'monthly' => $cached['monthly'],
            'source_status' => 'cached_fallback',
            'source_name' => (string) $cached['source_name'],
            'historical_period' => NASA_POWER_PERIOD_LABEL,
            'units' => (string) $cached['units'],
            'fetched_at' => (string) $cached['fetched_at'],
            'error' => $parsed['error'] ?? 'NASA POWER API is temporarily unavailable.',
        ];
    }

    return [
        'ok' => false,
        'source_status' => 'unavailable',
        'source_name' => NASA_POWER_SOURCE_NAME,
        'historical_period' => NASA_POWER_PERIOD_LABEL,
        'units' => 'kWh/m^2/day',
        'error' => $parsed['error'] ?? 'Solar radiation data could not be retrieved from NASA POWER.',
    ];
}
