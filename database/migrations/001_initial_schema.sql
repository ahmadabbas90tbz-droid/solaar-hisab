-- Development Phase 1 Initial MySQL Schema
-- Preserves existing user/panel rows via IF NOT EXISTS.

CREATE TABLE IF NOT EXISTS admins (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(80) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT chk_admins_username_not_empty CHECK (CHAR_LENGTH(TRIM(username)) > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS solar_panels (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    model_name VARCHAR(120) NOT NULL UNIQUE,
    wattage_w INT UNSIGNED NOT NULL,
    length_m DECIMAL(6, 3) NOT NULL,
    width_m DECIMAL(6, 3) NOT NULL,
    price_pkr DECIMAL(12, 2) NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT chk_solar_panels_name_not_empty CHECK (CHAR_LENGTH(TRIM(model_name)) > 0),
    CONSTRAINT chk_solar_panels_wattage_gt_0 CHECK (wattage_w > 0),
    CONSTRAINT chk_solar_panels_length_gt_0 CHECK (length_m > 0),
    CONSTRAINT chk_solar_panels_width_gt_0 CHECK (width_m > 0),
    CONSTRAINT chk_solar_panels_price_gte_0 CHECK (price_pkr >= 0),
    CONSTRAINT chk_solar_panels_is_active_bool CHECK (is_active IN (0, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
