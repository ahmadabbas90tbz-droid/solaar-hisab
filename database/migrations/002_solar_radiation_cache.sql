-- Development Phase 2: NASA POWER Monthly Solar Radiation Cache
-- Preserves existing admins and solar_panels tables/rows.

CREATE TABLE IF NOT EXISTS solar_radiation_cache (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    latitude DECIMAL(7, 4) NOT NULL,
    longitude DECIMAL(8, 4) NOT NULL,
    parameter_code VARCHAR(40) NOT NULL,
    historical_period VARCHAR(60) NOT NULL,
    source_name VARCHAR(100) NOT NULL,
    units VARCHAR(30) NOT NULL,
    monthly_values_json JSON NOT NULL,
    fetched_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_solar_cache_lookup (latitude, longitude, parameter_code, historical_period)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
