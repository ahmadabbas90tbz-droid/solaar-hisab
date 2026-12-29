# System Architecture & Minimum Data Model

> **Status:** Development Phase 6 Complete (Plain PHP 8.x + MySQL/MariaDB PDO, Production-Hardened)  
> **Stack:** Plain PHP (8.x, no framework), MySQL (via PDO), Server-Rendered HTML, Bootstrap 5  
> **Related Docs:** [requirements.md](requirements.md) | [pages-and-flows.md](pages-and-flows.md) | [calculation-rules.md](calculation-rules.md)

---

## 1. Technology Stack

| Layer | Technology | Rationale |
| :--- | :--- | :--- |
| **Backend** | Plain PHP 8.x (`bcmath`, `pdo_mysql`, `curl`) | Lightweight server-side execution on Windows/XAMPP without framework overhead; exact `DECIMAL` math via `bcmath`. |
| **Database** | MySQL / MariaDB via PDO (`InnoDB`, `utf8mb4`) | Prepared statements prevent SQL injection; `DECIMAL` columns and `CHECK` constraints enforce numeric integrity (`FR-11`, `FR-12`). |
| **Frontend UI** | Server-rendered HTML + Bootstrap 5 | Fast, accessible, responsive layout (`NFR-05`) with `htmlspecialchars()` escaping on all user-entered outputs. |
| **2D Roof & Charts** | Server-generated SVG (later phase) | Simple 2D roof layout rendered cleanly from coordinate calculations. |
| **External HTTP Client** | PHP `cURL` extension (later phase) | Connects to NASA POWER REST API with bounded timeouts (`NFR-02`). |

---

## 2. Application Component Architecture

To keep business logic testable independently of HTTP requests (`NFR-06`) and keep configuration/credentials outside the public document root, the project is organized as follows:

```text
solarhisab/
├── public/                         # Web document root (only publicly served files)
│   ├── index.php                   # Public Home page ("Start Solar Assessment" & "Calculate Panel Count")
│   ├── solar-assessment.php        # Phase 2 Household Solar Assessment form
│   ├── results.php                 # Phase 2 Demand Recommendation & Monthly Generation Results
│   ├── roof-fit.php                # Phase 3 Roof Dimensions & Obstructions input form
│   ├── roof-results.php            # Phase 3 Scaled 2D SVG Roof Plan & Roof-Adjusted Generation
│   ├── dashboard.php               # Phase 4 Unified Household Solar & Financial Dashboard
│   ├── compare.php                 # Phase 5 5/7/10 kW System Comparison & What-If Scenarios
│   ├── how-it-works.php            # Methodology, Assumptions, NASA POWER Specs & Disclaimers (FR-09)
│   ├── assessment.php              # Phase 1 Quick Manual Panel & Cost Calculator (5/7/10 kW)
│   ├── .htaccess                   # Disables directory indexes and adds defensive HTTP headers
│   └── admin/
│       ├── login.php               # Admin Login
│       ├── logout.php              # Admin Logout (POST + CSRF)
│       ├── index.php               # Protected Admin Dashboard ("Solaar Hisab Administration")
│       ├── panels.php              # Protected Solar Panel Management (list/search/filter/add/edit/toggle)
│       └── rates.php               # Phase 4 Protected Rates & Installation Costs Management
├── config/
│   └── config.php                  # Loads .env outside public/ and returns MySQL + solar modeling config
├── src/
│   ├── bootstrap.php               # Initializes secure session, config, PDO, and helpers
│   ├── db.php                      # PDO MySQL connection factory (prepared statements, utf8mb4)
│   ├── auth.php                    # Session auth, password_hash/verify, session_regenerate_id, CSRF
│   ├── helpers.php                 # HTML escaping e(), DECIMAL format_pkr(), format_kwh(), app_url(), flash messages
│   ├── cities.php                  # Supported Pakistani cities and verified lat/lon coordinates
│   ├── panel_repository.php        # PDO queries & PHP validation for solar_panels
│   ├── rates_repository.php        # Phase 4 PDO queries & validation for system_rates_config
│   ├── nasa_power_client.php       # NASA POWER cURL client, JSON/unit validation, and MySQL cache
│   ├── sizing_calculator.php       # Reusable pure-PHP Phase 1 whole-panel sizing function (bcmath)
│   ├── calculator_handler.php      # Phase 1 manual calculator request validation & lookup
│   ├── solar_assessment_calculator.php # Phase 2 demand sizing & monthly generation engine (bcmath)
│   ├── solar_assessment_handler.php    # Phase 2 household assessment validation & orchestration
│   ├── roof_layout_calculator.php      # Phase 3 exact-mm 2D grid roof layout & generation updater
│   ├── roof_fit_handler.php            # Phase 3 roof & obstruction validation handler
│   ├── roof_svg_renderer.php           # Phase 3 scaled 2D SVG roof diagram generator
│   ├── financial_calculator.php        # Phase 4 monthly energy flow, bill, ROI & payback engine
│   ├── dashboard_handler.php           # Phase 4 unified dashboard state & daytime-share updater
│   ├── system_comparison_calculator.php # Phase 5 5/7/10 kW comparison, delta & tie-aware ranking engine
│   └── comparison_handler.php          # Phase 5 session-isolated what-if scenario & reset handler
├── views/
│   └── layout.php                  # Shared Bootstrap 5 HTML layout
├── database/
│   └── migrations/
│       ├── 001_initial_schema.sql        # Versioned MySQL schema for admins & solar_panels
│       ├── 002_solar_radiation_cache.sql # Versioned MySQL cache table for NASA POWER climatology
│       └── 003_system_rates_config.sql   # Phase 4 admin-managed tariff & installation settings
├── bin/
│   ├── migrate.php                 # Idempotent CLI migration runner (tracks schema_migrations)
│   └── create_admin.php            # CLI tool to create administrator accounts securely
├── tests/
│   ├── CalculatorTest.php          # Phase 1 pure-PHP calculation unit tests
│   ├── SolarAssessmentTest.php     # Phase 2 fixture, seasonal generation, NASA parser, validation & cache tests
│   ├── RoofFitTest.php             # Phase 3 2D geometry, orientation, SVG & boundary tests
│   ├── FinancialAssessmentTest.php # Phase 4 worked example, edge-case & rates validation tests
│   ├── SystemComparisonTest.php    # Phase 5 5/7/10 kW fixture, scenario & zero/tie edge-case tests
│   ├── WorkflowIntegrationTest.php # Dedicated-DB MySQL + HTTP end-to-end integration tests
│   └── run_tests.php               # CLI test runner (--unit-only, --live-nasa)
├── storage/logs/                   # Runtime error log target (app.log) outside public/ (gitignored)
└── .htaccess                       # Root Apache defense-in-depth blocking non-public directories and .env
```

### Component Responsibilities
1. **`src/sizing_calculator.php` (Pure Calculation Engine):** Accepts plain scalar/decimal strings (zero database or HTTP dependencies), uses `bcmath` for exact `DECIMAL` precision, and implements the rules in [calculation-rules.md](calculation-rules.md).
2. **`src/panel_repository.php` & `src/db.php` (MySQL PDO Data Access):** Uses native PDO prepared statements (`ATTR_EMULATE_PREPARES => false`) and validates panel inputs in PHP alongside MySQL `CHECK` constraints.
3. **`src/auth.php` (Admin Authentication & Security):** Uses `password_hash()` / `password_verify()`, regenerates session IDs on login (`session_regenerate_id(true)`), protects state-changing forms with `hash_equals()` CSRF tokens, and checks admin authorization on every admin endpoint.
4. **Implemented Workflow Modules (`src/`):** Demand sizing and NASA POWER caching (`nasa_power_client.php`, `solar_assessment_*.php`), deterministic roof packing & SVG (`roof_*.php`), unified financials (`financial_calculator.php`, `dashboard_handler.php`), and session-isolated comparison (`system_comparison_calculator.php`, `comparison_handler.php`). Household assessment, roof layout, and what-if scenario state persist in PHP `$_SESSION` across steps without requiring household accounts.

---

## 3. NASA POWER Integration Design (Planned Phase, `FR-05`, `NFR-02`)

### 3.1 Request & Caching Flow
1. **Coordinate Normalization:** Round `(latitude, longitude)` to `2` decimal places (approx. `1.1 km` grid resolution) to construct a cache key.
2. **Cache Lookup (`solar_radiation_cache`):** If a fresh entry exists (e.g., cached within `90 days`), return the 12 monthly mean daily irradiance values `[H_1, ..., H_12]` immediately.
3. **Live API Call (on Cache Miss):** Execute HTTPS `GET` via PHP `cURL` with bounded timeouts (`connect <= 3s`, `read <= 8s`), validate 12 positive monthly values, and cache in MySQL.
4. **Failure / Unavailability Behavior:** On timeout, HTTP error, malformed JSON, or sentinel values, log server-side, avoid writing placeholder data, and display an explicit unavailability banner alongside panel count, roof layout, and upfront costs (`FR-05`).

### 3.2 Verified NASA POWER Specification
- **Official Documentation:** `https://power.larc.nasa.gov/docs/services/api/temporal/climatology/`
- **Endpoint:** `https://power.larc.nasa.gov/api/temporal/climatology/point` (`community=RE`, `format=JSON`)
- **Parameter:** `ALLSKY_SFC_SW_DWN` (*All Sky Surface Shortwave Downward Irradiance*)
- **Unit:** `kW-hr/m^2/day` (monthly mean daily value; `MJ/m^2/day` conversion `/ 3.6` also supported if returned)
- **Historical Period:** `January 2001 – December 2025` (25-year climatology, cache key `climatology_2001_2025`)
- **Fill Value Sentinel:** `-999` (`header.fill_value`) — rejected along with missing months (`JAN`–`DEC`) or non-positive values.

---

## 4. Admin Access & Security Model (`FR-10`–`FR-12`, `NFR-04`)

- **Authentication:** Stored in MySQL `admins` table with `password_hash()` (`PASSWORD_DEFAULT`) and verified with `password_verify()`. First admin accounts are created via `php bin/create_admin.php` (no credentials in source files or migrations).
- **Route Protection:**
  - **Admin Login:** `/admin/login.php`
  - **Admin Dashboard (`Solaar Hisab Administration`):** `/admin/index.php`
  - **Solar Panel Management:** `/admin/panels.php`
  - **Admin Logout:** `/admin/logout.php` (`POST` + CSRF)
  - Unauthenticated `GET` requests redirect (`302`) to `/admin/login.php`; unauthenticated state-changing `POST` requests fail closed with HTTP `403`.
- **CSRF & Escaping:** All `POST` forms include a session CSRF token verified via `hash_equals()`, and all displayed user-entered values pass through `e()` (`htmlspecialchars()`).

---

## 5. Data Model & Field Specifications

### 5.1 Stored vs. Temporary Data Boundary

| Data Category | Storage Location | Lifecycle & Isolation Rules |
| :--- | :--- | :--- |
| **Administrators (`admins`)** | MySQL | Persisted permanently; created via CLI (`bin/create_admin.php`), preserving existing rows (`FR-10`). |
| **Solar Panel Catalog (`solar_panels`)** | MySQL | Persisted permanently; managed only by authenticated Admins (`FR-11`). |
| **System Rates & Install Cost (`system_rates_config`)** | MySQL | Persisted permanently via `/admin/rates.php`; managed only by Admins (`FR-12`). |
| **Historical Solar Cache (`solar_radiation_cache`)** | MySQL | Shared lookup cache keyed by rounded coordinates, parameter, and climatology period (`FR-05`). |
| **Household Assessment, Roof Fit & What-If Scenarios** | Temporary (PHP `$_SESSION`) | Ephemeral per-user browser session (`solar_assessment`, `roof_fit`, `comparison_state`) so anonymous households complete all steps cleanly while keeping admin defaults and other users' sessions isolated (`FR-06`, `FR-08`, `FR-09`). |

### 5.2 Phase 1 Implemented Entities (MySQL)

#### Entity 1: `admins`
| Column | MySQL Type | Unit | Validation & Constraints |
| :--- | :--- | :--- | :--- |
| `id` | `INT UNSIGNED AUTO_INCREMENT` (PK) | — | Primary key |
| `username` | `VARCHAR(80)` | — | `NOT NULL`, `UNIQUE`, `CHECK (CHAR_LENGTH(TRIM(username)) > 0)` |
| `password_hash` | `VARCHAR(255)` | — | `NOT NULL`; created with `password_hash()` |
| `created_at` | `TIMESTAMP` | UTC/Server | `NOT NULL DEFAULT CURRENT_TIMESTAMP` |

#### Entity 2: `solar_panels`
| Column | MySQL Type | Unit | Validation & Constraints |
| :--- | :--- | :--- | :--- |
| `id` | `INT UNSIGNED AUTO_INCREMENT` (PK) | — | Primary key |
| `model_name` | `VARCHAR(120)` | — | `NOT NULL`, `UNIQUE`, `CHECK (CHAR_LENGTH(TRIM(model_name)) > 0)` |
| `wattage_w` | `INT UNSIGNED` | `W` | `NOT NULL`, `CHECK (wattage_w > 0)` |
| `length_m` | `DECIMAL(6, 3)` | `m` | `NOT NULL`, `CHECK (length_m > 0)` |
| `width_m` | `DECIMAL(6, 3)` | `m` | `NOT NULL`, `CHECK (width_m > 0)` |
| `price_pkr` | `DECIMAL(12, 2)` | `PKR/panel` | `NOT NULL`, `CHECK (price_pkr >= 0)` |
| `is_active` | `TINYINT(1)` | — | `NOT NULL DEFAULT 1`, `CHECK (is_active IN (0, 1))` |
| `created_at` | `TIMESTAMP` | UTC/Server | `NOT NULL DEFAULT CURRENT_TIMESTAMP` |
| `updated_at` | `TIMESTAMP` | UTC/Server | `NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP` |

### 5.3 Planned Phase Entities (Deferred to Later Milestones)

- **`system_rates_config`:** `import_rate_pkr` (`DECIMAL(10,2)`), `export_rate_pkr` (`DECIMAL(10,2)`), `fixed_monthly_charge_pkr` (`DECIMAL(10,2)`), `install_cost_per_kw_pkr` (`DECIMAL(12,2)`), `default_performance_ratio` (`DECIMAL(4,2)`), `default_daytime_share` (`DECIMAL(4,2)`).
- **`solar_radiation_cache`:** `lat_rounded` (`DECIMAL(5,2)`), `lon_rounded` (`DECIMAL(6,2)`), `monthly_ghi_json` (`JSON`), `fetched_at` (`TIMESTAMP`).
- **`solar_assessments`:** `id` (`CHAR(36)` UUID), `session_key`, `latitude`, `longitude`, `roof_width_m`, `roof_height_m`, `daytime_share`, `selected_panel_id`, plus rate/panel snapshot columns (`OD-05`).
- **`monthly_consumptions`:** `assessment_id` (FK), `month_number` (`1–12`), `consumption_kwh` (`DECIMAL(10,2)`), `observed_bill_pkr` (`DECIMAL(12,2)`).
- **`roof_obstructions`:** `assessment_id` (FK), `label`, `x_m`, `y_m`, `width_m`, `height_m` (`DECIMAL(6,2)`).
- **Temporary Session State (`$_SESSION['comparison_overrides']`):** `daytime_share_override`, `comparison_panel_id`, and `view_mode` (`OD-02`), never altering database tables.
