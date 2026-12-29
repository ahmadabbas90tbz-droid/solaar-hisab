# Development Plan & Milestones

> **Status:** Planning Phase (Documentation Only)  
> **Related Docs:** [requirements.md](requirements.md) | [pages-and-flows.md](pages-and-flows.md) | [architecture-and-data.md](architecture-and-data.md) | [test-plan.md](test-plan.md)

---

## 1. Implementation Strategy

Development is structured into incremental, testable vertical milestones. Each milestone delivers end-to-end usable functionality backed by unit and integration tests before moving to the next layer.

---

## 2. Milestones

### Milestone 0 — Pre-Implementation Verification & Environment Setup
- **Dependencies:** None (prerequisite to all implementation).
- **Tasks:**
  1. Resolve Open Decisions `OD-01` through `OD-06` in [requirements.md](requirements.md#7-open-decisions).
  2. Verify external NASA POWER API endpoint, parameter code, units, and missing-data sentinels ([architecture-and-data.md](architecture-and-data.md#32-external-verification-checklist)).
  3. Confirm baseline local tariff/net-metering settlement assumptions for Pakistan ([requirements.md](requirements.md#5-external-details-requiring-verification-before-implementation)).
  4. Initialize plain PHP project directory layout (`public/`, `src/`, `config/`, `database/migrations/`, `tests/`), MySQL PDO connection, Bootstrap 5 layout, and CLI test runner.
- **Completion Check:**
  - Open decisions documented as resolved; NASA POWER sample query verified against live API documentation; `php -l` syntax checks and `php bin/migrate.php` pass against MySQL.

---

### Milestone 1 — Admin Panel Saving & Household Panel Count / Panel Cost Slice
- **Requirement Coverage:** `FR-03` (partial), `FR-09` (partial), `FR-10`, `FR-11`, `NFR-03`, `NFR-04`
- **Dependencies:** Milestone 0
- **Tasks:**
  1. Implement `solar_panels` table and versioned SQL migration (`database/migrations/001_initial_schema.sql`) with MySQL `CHECK` constraints.
  2. Build **Admin Login** (`/admin/login.php`), **Admin Dashboard** (**Solaar Hisab Administration**, `/admin/index.php`), and panel management (`/admin/panels.php`) with session auth, CSRF protection, and `bin/create_admin.php`.
  3. Build **Home** (`/index.php`) with **Calculate Panel Count** button and **Public Calculator** (`/assessment.php`) with `5 kW`, `7 kW`, and `10 kW` targets and active `solar_panels` selection.
  4. Implement whole-panel count, actual installed `kW`, and panel cost functions in `src/sizing_calculator.php` using `bcmath` per [calculation-rules.md](calculation-rules.md#3-panel-count-and-target-vs-actual-capacity).
- **Completion Check:**
  - An authorized admin can log in, create/activate a `550 W` panel at `PKR 22,000`, and verify unauthenticated access to admin pages is blocked.
  - A public household user can enter `5.00 kW` target and see `10 panels`, `5.50 kW` actual capacity, and `PKR 220,000` panel cost without logging in.

---

### Milestone 2 — Consumption Baseline, Demand Sizing & NASA POWER Generation
- **Requirement Coverage:** `FR-01`, `FR-02`, `FR-05`, `NFR-02`
- **Dependencies:** Milestone 1
- **Tasks:**
  1. Implement `solar_assessments`, `monthly_consumptions`, and `solar_radiation_cache` MySQL migrations.
  2. Expand **Solar Assessment** with location picker (city presets + lat/lon) and dynamic `1–12` month `kWh` + `PKR` rows.
  3. Implement `src/solar_data_client.php` with MySQL caching, bounded cURL timeouts, and graceful unavailability handling.
  4. Implement demand annualization, single-month warning flag, demand-based target sizing, and monthly/seasonal generation calculations per [calculation-rules.md](calculation-rules.md#2-consumption-baseline-and-system-recommendation) and [Section 5](calculation-rules.md#5-monthly-and-seasonal-solar-generation-estimation).
  5. Display recommendation rationale, single-month notice, and monthly/seasonal generation chart & table on **Results Dashboard**.
- **Completion Check:**
  - Submitting `1–12` months derives the expected annual demand, `Target kW`, `Actual Installed kW`, and 12-month + 4-season generation figures.
  - Submitting `1` month triggers the single-month warning notice.
  - Simulating a NASA POWER timeout displays the graceful unavailable banner without crashing, while still showing panel count and panel cost.

---

### Milestone 3 — Rectangular Roof & Obstruction 2D Layout Analysis
- **Requirement Coverage:** `FR-02` (roof-constrained distinction), `FR-04`, `NFR-05`
- **Dependencies:** Milestone 2
- **Tasks:**
  1. Implement `roof_obstructions` migration and dynamic obstruction row inputs on **Solar Assessment** with boundary validation.
  2. Implement Portrait and Landscape 2D grid packing and obstruction overlap detection in `src/` per [calculation-rules.md](calculation-rules.md#4-roof-fit-analysis-2d-layout-and-obstructions).
  3. Render a responsive 2D SVG roof layout diagram on **Results Dashboard** displaying roof dimensions, obstructions, and placed panels.
  4. Display fitting panels, best orientation, achievable `kW`, and exact panel/kW shortfall whenever `N_fit_best < N_target`.
- **Completion Check:**
  - Automated geometry tests confirm Portrait vs. Landscape counts, edge-touching non-collision, out-of-bounds rejection, and shortfall reporting.
  - On **Results Dashboard**, a constrained roof clearly distinguishes the **Demand-Based Target** from the **Roof-Constrained Achievable Capacity** and renders a legible 2D layout.

---

### Milestone 4 — Admin Rates, Daytime Share, Bill Comparison & Financial Payback
- **Requirement Coverage:** `FR-06`, `FR-07`, `FR-12`, `NFR-01`
- **Dependencies:** Milestone 3
- **Tasks:**
  1. Implement `system_rates_config` migration and complete **Rates, Panels & Installation** (`import_rate_pkr`, `export_rate_pkr`, `fixed_monthly_charge_pkr`, `install_cost_per_kw_pkr`, `PR`, default `daytime_share`).
  2. Snapshot active panel and rate values onto `solar_assessments` at submission time (`OD-05`) so admin updates affect all **new** assessments immediately without silently altering completed snapshots.
  3. Implement energy flow partition (`self_consumed`, `grid_import`, `grid_export`), Observed vs. Modeled Baseline vs. Modeled Post-Solar bill comparison, installation cost (`PKR/kW`), total upfront investment, annual savings, simple ROI, and simple payback per [calculation-rules.md](calculation-rules.md#6-daytime-consumption-energy-flows-and-bill-comparison) and [Section 7](calculation-rules.md#7-investment-cost-annual-savings-roi-and-payback).
  4. Add the session-scoped **Daytime Consumption Share** slider/control on **Results Dashboard**, and handle `annual_savings <= 0` with `"No payback under these assumptions."`.
- **Completion Check:**
  - Worked example in [calculation-rules.md](calculation-rules.md#8-illustrative-worked-example) matches computed outputs across every line item.
  - Updating `install_cost_per_kw_pkr` or `import_rate_pkr` in admin updates the next new household assessment immediately.
  - Adjusting daytime share updates session results without double-counting units and without altering admin defaults.

---

### Milestone 5 — System Comparison (`5/7/10 kW`), How It Works & Full Verification
- **Requirement Coverage:** `FR-08`, `FR-09`, `NFR-01`–`NFR-06`
- **Dependencies:** Milestone 4
- **Tasks:**
  1. Implement **System Comparison** evaluating `5 kW`, `7 kW`, and `10 kW` targets side-by-side using the user's current inputs and session-isolated scenario controls.
  2. Author the **How It Works** page explaining formulas, assumptions, and limitations in plain language.
  3. Polish **Home** and responsive Bootstrap 5 layouts across mobile (`375 px`) and desktop (`1280 px`) viewports.
  4. Execute the complete test suite in [test-plan.md](test-plan.md) and, if real household inverter records are obtained, run the offline validation comparison.
- **Completion Check:**
  - All tests in `docs/test-plan.md` pass cleanly with zero skipped assertions on core logic.
  - Two concurrent browser sessions modifying **System Comparison** scenarios remain completely isolated.
  - Documentation and in-app **How It Works** copy match the implemented calculation rules.
