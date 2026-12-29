<?php
declare(strict_types=1);

/**
 * Supported Pakistani cities mapped to verified decimal coordinates (degrees).
 *
 * Coordinates are rounded to 4 decimal places for consistent NASA POWER lookups
 * and MySQL cache key matching.
 */
function get_supported_cities(): array
{
    return [
        'lahore' => [
            'name' => 'Lahore',
            'region' => 'Punjab',
            'latitude' => '31.5204',
            'longitude' => '74.3587',
        ],
        'karachi' => [
            'name' => 'Karachi',
            'region' => 'Sindh',
            'latitude' => '24.8607',
            'longitude' => '67.0011',
        ],
        'islamabad' => [
            'name' => 'Islamabad',
            'region' => 'Islamabad Capital Territory',
            'latitude' => '33.6844',
            'longitude' => '73.0479',
        ],
        'rawalpindi' => [
            'name' => 'Rawalpindi',
            'region' => 'Punjab',
            'latitude' => '33.5651',
            'longitude' => '73.0169',
        ],
        'faisalabad' => [
            'name' => 'Faisalabad',
            'region' => 'Punjab',
            'latitude' => '31.4504',
            'longitude' => '73.1350',
        ],
        'multan' => [
            'name' => 'Multan',
            'region' => 'Punjab',
            'latitude' => '30.1575',
            'longitude' => '71.5249',
        ],
        'peshawar' => [
            'name' => 'Peshawar',
            'region' => 'Khyber Pakhtunkhwa',
            'latitude' => '34.0151',
            'longitude' => '71.5249',
        ],
        'quetta' => [
            'name' => 'Quetta',
            'region' => 'Balochistan',
            'latitude' => '30.1798',
            'longitude' => '66.9750',
        ],
        'sialkot' => [
            'name' => 'Sialkot',
            'region' => 'Punjab',
            'latitude' => '32.4945',
            'longitude' => '74.5229',
        ],
        'gujranwala' => [
            'name' => 'Gujranwala',
            'region' => 'Punjab',
            'latitude' => '32.1877',
            'longitude' => '74.1945',
        ],
        'hyderabad' => [
            'name' => 'Hyderabad',
            'region' => 'Sindh',
            'latitude' => '25.3960',
            'longitude' => '68.3578',
        ],
        'bahawalpur' => [
            'name' => 'Bahawalpur',
            'region' => 'Punjab',
            'latitude' => '29.3544',
            'longitude' => '71.6911',
        ],
        'sukkur' => [
            'name' => 'Sukkur',
            'region' => 'Sindh',
            'latitude' => '27.7052',
            'longitude' => '68.8574',
        ],
        'abbottabad' => [
            'name' => 'Abbottabad',
            'region' => 'Khyber Pakhtunkhwa',
            'latitude' => '34.1688',
            'longitude' => '73.2215',
        ],
    ];
}

function find_supported_city(string $cityKey): ?array
{
    $cities = get_supported_cities();
    $cleanKey = strtolower(trim($cityKey));
    if (!isset($cities[$cleanKey])) {
        return null;
    }

    $city = $cities[$cleanKey];
    $city['key'] = $cleanKey;
    return $city;
}
