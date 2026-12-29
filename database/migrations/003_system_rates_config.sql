-- Development Phase 4: Admin-Managed Rates & Installation Cost Configuration
-- Preserves existing admins, solar_panels, and solar_radiation_cache tables/rows.
-- Nullable decimal columns distinguish missing/unconfigured settings from explicit 0.00 values.

CREATE TABLE IF NOT EXISTS system_rates_config (
    id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
    purchase_rate_pkr DECIMAL(10, 2) NULL,
    export_rate_pkr DECIMAL(10, 2) NULL,
    fixed_monthly_charge_pkr DECIMAL(10, 2) NULL,
    install_cost_per_kw_pkr DECIMAL(12, 2) NULL,
    updated_by_admin_id INT UNSIGNED NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT chk_rates_singleton_id CHECK (id = 1),
    CONSTRAINT chk_rates_purchase_gte_0 CHECK (purchase_rate_pkr IS NULL OR purchase_rate_pkr >= 0),
    CONSTRAINT chk_rates_export_gte_0 CHECK (export_rate_pkr IS NULL OR export_rate_pkr >= 0),
    CONSTRAINT chk_rates_fixed_gte_0 CHECK (fixed_monthly_charge_pkr IS NULL OR fixed_monthly_charge_pkr >= 0),
    CONSTRAINT chk_rates_install_gte_0 CHECK (install_cost_per_kw_pkr IS NULL OR install_cost_per_kw_pkr >= 0),
    CONSTRAINT fk_rates_updated_by FOREIGN KEY (updated_by_admin_id) REFERENCES admins(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
