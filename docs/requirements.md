# Requirements Specification

> **Status:** Planning Phase (Documentation Only)  
> **Project:** Solaar Hisab: A Web-Based Decision Support System for Rooftop Solar Sizing and Financial Payback Analysis  
> **Note:** Calculation formulas and worked examples are maintained centrally in [calculation-rules.md](calculation-rules.md) to avoid duplication.

---

## 1. Project Scope

### 1.1 Purpose
Solaar Hisab helps households in Pakistan answer three practical pre-installation questions:
1. What solar system size suits my electricity consumption?
2. Will the panels fit on my roof (accounting for obstructions)?
3. How much could I save, and how long could it take to recover the installation cost?

### 1.2 In-Scope Capabilities
- Public, no-login household assessment workflow across five pages: **Home**, **Solar Assessment**, **Results Dashboard**, **System Comparison**, and **How It Works**.
- Demand-based solar sizing using 1–12 months of electricity consumption (`kWh`) and observed bills (`PKR`), combined with location-based historical NASA POWER solar radiation data.
- Whole-panel conversion distinguishing **Target kW** from **Actual Installed kW**.
- 2D rectangular roof layout verification (Portrait and Landscape) with rectangular obstructions, shortfall reporting, and achievable capacity calculation.
- Energy flow and bill comparison (self-consumed, grid import, grid export, fixed charges, observed vs. modeled baseline) with adjustable daytime consumption share.
- Investment, annual savings, simple ROI, and simple payback estimation.
- Session-isolated side-by-side comparison of `5 kW`, `7 kW`, and `10 kW` options.
- Authenticated admin portal (**Admin Login**, **Admin Dashboard**, **Rates, Panels & Installation**) to manage panel catalogs, electricity rates, fixed charges, and installation cost per installed kW.

### 1.3 Out-of-Scope (Initial Release)
- Household user registration, saved user portfolios, or social login.
- Live integration with Pakistani utility (DISCO) billing portals or automated multi-slab tariff scraping.
- 3D shading analysis, LiDAR roof scanning, or structural wind/load engineering certification.
- Live inverter telemetry streaming (though post-build validation against exported inverter records is planned in [test-plan.md](test-plan.md#5-inverter-record-validation-plan-optional-empirical-check)).
- Payment processing, vendor marketplace matching, or online net-metering license filing.

---

## 2. User Roles

| Role | Authentication | Capabilities |
| :--- | :--- | :--- |
| **Household User** | None required (public access; session-isolated scenarios) | Complete solar assessments, adjust daytime share on results, inspect 2D roof layout, compare `5 kW` / `7 kW` / `10 kW` scenarios, read methodology on **How It Works**. |
| **Administrator** | Required via **Admin Login** (PHP session auth) | View admin overview on **Admin Dashboard**; create, edit, and toggle active status of solar panels; update import/export rates, fixed charges, and installation rate per kW on **Rates, Panels & Installation**. |

---

## 3. Functional Requirements

### `FR-01` — Household Location & Consumption Input
- **Description:** The **Solar Assessment** page shall accept the household's location (city/preset or latitude/longitude) and `1` to `12` monthly entries of electricity consumption (`kWh`, $> 0$) and observed bill amount (`PKR`, $\ge 0$).
- **Acceptance Criteria:**
  1. Form rejects `0` or `> 12` monthly entries, negative/zero `kWh`, negative `PKR` bills, or out-of-range coordinates (`lat` outside `[-90, 90]`, `lon` outside `[-180, 180]`).
  2. When exactly `1` month is submitted, the assessment proceeds and sets a single-month flag displaying an explicit warning on **Results Dashboard** that the estimate relies on a single month of data.
  3. Submitted bills are preserved and labeled as **Observed Bill (Submitted)** per [calculation-rules.md](calculation-rules.md#21-annualized-demand-and-observed-bill-baseline).

### `FR-02` — Solar System Size Recommendation
- **Description:** Using annualized consumption and location-based historical solar yield, the system shall calculate a **Demand-Based Target** capacity and explain the sizing rationale, while distinguishing it from any **Roof-Constrained** limit.
- **Acceptance Criteria:**
  1. Recommendation follows the demand sizing rule in [calculation-rules.md](calculation-rules.md#22-demand-based-target-vs-roof-constrained-recommendation).
  2. **Results Dashboard** displays a plain-language explanation citing annual consumption (`kWh/year`), location specific yield (`kWh/kWp/year`), and whether single-month extrapolation was used.
  3. If the roof cannot fit the demand-based target, both the Demand-Based Target and the Roof-Constrained Achievable Capacity are displayed distinctly.

### `FR-03` — Whole-Panel Count & Target vs. Actual Capacity
- **Description:** Using the selected active panel's wattage, the system shall convert any target `kW` into a whole-panel count treating the target as a minimum capacity to reach, and propagate actual installed `kW` to all downstream generation and cost calculations.
- **Acceptance Criteria:**
  1. Given `5.00 kW` target and a `550 W` panel, panel count evaluates to `10` and actual installed capacity evaluates to `5.50 kW` per [calculation-rules.md](calculation-rules.md#3-panel-count-and-target-vs-actual-capacity).
  2. Both `Target kW` and `Actual Installed kW` are visibly displayed on **Results Dashboard** and **System Comparison**.
  3. Generation, panel cost, and installation cost all use `Actual Installed kW` / whole-panel count, never the unrounded target `kW`.

### `FR-04` — Rectangular Roof & Obstruction 2D Analysis
- **Description:** The **Solar Assessment** page shall accept rectangular roof width and height (`m`) plus zero or more rectangular obstructions `(x, y, width, height)` in meters, evaluate Portrait and Landscape orientations using the selected panel's actual dimensions, render a 2D roof layout, and report fitting panels and any shortfall.
- **Acceptance Criteria:**
  1. Obstructions extending outside `[0, roof_width] x [0, roof_height]` or having non-positive width/height are rejected with clear inline validation messages.
  2. Both Portrait and Landscape layouts are computed per [calculation-rules.md](calculation-rules.md#4-roof-fit-analysis-2d-layout-and-obstructions), and the layout yielding more unblocked panels is selected as best orientation.
  3. **Results Dashboard** renders a simple 2D visual diagram showing roof boundary, obstruction rectangles, and placed panels.
  4. When fitting panels $<$ required target panels, the UI clearly states the exact panel shortfall, capacity shortfall (`kW`), and achievable capacity (`kW`).

### `FR-05` — Historical Solar Radiation Integration & Generation Estimation
- **Description:** The system shall retrieve historical solar radiation data from NASA POWER for the household's coordinates and compute monthly and seasonal electricity generation (`kWh`) with transparent assumptions and graceful unavailability handling.
- **Acceptance Criteria:**
  1. Monthly (`Jan–Dec`) and seasonal (`Winter`, `Spring`, `Summer/Monsoon`, `Autumn`) generation are computed from actual installed `kW` per [calculation-rules.md](calculation-rules.md#5-monthly-and-seasonal-solar-generation-estimation).
  2. **Results Dashboard** and **How It Works** state the system performance ratio and modeling assumptions.
  3. When NASA POWER is unreachable, times out, or returns invalid data (and no valid cache exists), the system displays an explicit "Solar radiation data unavailable" notice, omits generation/payback estimates rather than inventing numbers, and still displays panel count, roof layout, and upfront costs.

### `FR-06` — Daytime Share, Energy Flows & Bill Comparison
- **Description:** The system shall partition demand and generation into self-consumed solar, grid import, and grid export without double-counting, calculate modeled pre-solar and post-solar bills including fixed charges, and allow the household user to adjust daytime consumption share.
- **Acceptance Criteria:**
  1. Self-consumption never exceeds either generation or estimated daytime demand, and `self_consumed + exported == generation` and `self_consumed + imported == demand` per [calculation-rules.md](calculation-rules.md#6-daytime-consumption-energy-flows-and-bill-comparison).
  2. **Results Dashboard** displays **Observed Bill (Submitted)**, **Modeled Baseline Bill (Pre-Solar)**, and **Modeled Post-Solar Bill** (including fixed charges), explicitly noting that savings use Modeled Baseline minus Modeled Post-Solar.
  3. Adjusting the daytime share control (`0%–100%`) updates energy flows, post-solar bill, savings, ROI, and payback for the user's current session only.

### `FR-07` — Investment, Savings, Simple ROI & Payback
- **Description:** The system shall compute and clearly separate panel cost, installation cost (based on `PKR per installed kW`), total upfront investment, annual savings, simple annual ROI, and simple payback period.
- **Acceptance Criteria:**
  1. Panel cost, installation cost, and total upfront cost are shown as separate line items per [calculation-rules.md](calculation-rules.md#7-investment-cost-annual-savings-roi-and-payback).
  2. When annual savings $> 0$, simple annual ROI (`%`) and simple payback (`years`) match the formulas in `docs/calculation-rules.md`.
  3. When annual savings $\le 0$, the UI displays `"No payback under these assumptions."` instead of a numeric payback period or division error.

### `FR-08` — Standard What-If System Comparison (`5 kW`, `7 kW`, `10 kW`)
- **Description:** The **System Comparison** page shall evaluate `5 kW`, `7 kW`, and `10 kW` targets side-by-side against the user's current household inputs (location, consumption, roof geometry, daytime share), with any scenario adjustments isolated to the user's session.
- **Acceptance Criteria:**
  1. Each tier displays Target kW, Panel Count, Actual Installed kW, Roof Fit status (Fits / Shortfall & Achievable kW), Annual Generation, Total Upfront Cost, Annual Savings, Simple ROI, and Simple Payback.
  2. Changing scenario inputs (e.g., daytime share or panel choice in comparison) affects only the active user's session and never modifies admin defaults or other users' active assessments.

### `FR-09` — Public Workflow & Educational Transparency
- **Description:** All five household pages (**Home**, **Solar Assessment**, **Results Dashboard**, **System Comparison**, **How It Works**) shall be accessible without creating an account, and **How It Works** shall explain sizing, roof layout, NASA POWER usage, and bill modeling in plain language.
- **Acceptance Criteria:**
  1. Anonymous users can complete an assessment and view results and comparisons without login prompts.
  2. **How It Works** summarizes assumptions, limitations (e.g., flat tariff vs. DISCO slabs), and data sources.

### `FR-10` — Admin Authentication & Dashboard Access
- **Description:** Only authenticated administrators shall access **Admin Dashboard** and **Rates, Panels & Installation** via **Admin Login**.
- **Acceptance Criteria:**
  1. Unauthenticated requests to **Admin Dashboard** or **Rates, Panels & Installation** redirect to **Admin Login** (or return HTTP `403`/`302` to login).
  2. Authenticated non-staff users (if any exist) are denied access to admin pages.
  3. **Admin Dashboard** displays current active default panel(s), active tariff/installation configuration, and last-updated timestamps.

### `FR-11` — Admin Panel Catalog Management
- **Description:** On **Rates, Panels & Installation**, authorized admins shall be able to add, edit, activate, or deactivate solar panel models with wattage (`W`), length (`m`), width (`m`), unit price (`PKR`), and active status.
- **Acceptance Criteria:**
  1. Validation rejects non-positive wattage, dimensions, or price, and prevents deactivating the last remaining active panel (or warns and blocks new assessments until one is active).
  2. Only active panels appear as selectable/default options in new household assessments.

### `FR-12` — Admin Tariff & Installation Configuration
- **Description:** On **Rates, Panels & Installation**, authorized admins shall configure grid purchase rate (`PKR/kWh`), grid export rate (`PKR/kWh`), monthly fixed charges (`PKR/month`), and installation cost rate (`PKR/kW`).
- **Acceptance Criteria:**
  1. Saved rate/panel/installation changes persist in MySQL and apply automatically to **new** household assessments created afterward.
  2. Previously computed assessment snapshots/sessions retain clarity on what rates were applied (or clearly recalculate only when a new assessment/refresh is triggered, per `OD-05`).

---

## 4. Non-Functional Requirements

| ID | Category | Requirement | Acceptance Criterion |
| :--- | :--- | :--- | :--- |
| `NFR-01` | Calculation Integrity | Unit consistency, zero double-counting, and deterministic rounding across all pages. | Automated unit tests verify conservation identities and exact worked-example outputs in [calculation-rules.md](calculation-rules.md#8-illustrative-worked-example). |
| `NFR-02` | External Resilience | NASA POWER HTTP calls must use bounded timeouts (e.g., `5–10 s`) and location caching. | Simulated API timeout/500 error returns a clean fallback UI within timeout bounds without raising an unhandled 500 error. |
| `NFR-03` | Input Validation | Both client-side hints and authoritative server-side validation on all household and admin forms. | Submitting malformed POST payloads directly to PHP endpoints returns validation errors (`400`/`422` or form errors) with no crash or corrupt DB rows. |
| `NFR-04` | Security | CSRF protection, `password_hash()`/`password_verify()`, `session_regenerate_id(true)`, secure session cookies, and role-checked admin routes. | Admin endpoints fail closed when unauthenticated; CSRF-less POSTs are rejected (`403`). |
| `NFR-05` | Usability & Accessibility | Responsive Bootstrap 5 layout usable on desktop and mobile screens; legible 2D roof diagram with text labels. | All household and admin pages render without horizontal overflow at `375 px` and `1280 px` widths. |
| `NFR-06` | Maintainability | Pure-PHP calculation engine decoupled from HTTP/session logic for direct unit testing. | Sizing, roof-packing, energy-flow, and financial functions execute in unit tests without requiring HTTP requests or live DB/API calls. |

---

## 5. External Details Requiring Verification Before Implementation

The following external details MUST be verified against official documentation before writing production code:
1. **NASA POWER API Specification:** Exact REST endpoint URL, parameter identifier for global horizontal irradiance (e.g., `ALLSKY_SFC_SW_DWN`), climatology vs. temporal multi-year window, exact response units (`kWh/m²/day` vs. `MJ/m²/day`), rate limits, and missing-data sentinel values.
2. **Pakistani Tariff & Net-Metering Rules:** Current NEPRA/DISCO billing structure, whether residential net-metering applies only above a minimum system capacity or three-phase connection, and how export credits settle (monthly rollover vs. quarterly/annual settlement) and interact with fixed charges.
3. **Inverter Record Format (for Validation):** Available CSV/Excel export schema from common residential inverters in Pakistan (daily/monthly `kWh` totals, timestamps, timezone) for the validation plan in [test-plan.md](test-plan.md#5-inverter-record-validation-plan-optional-empirical-check).

---

## 6. Traceability Matrix Summary

| Requirement ID | Primary Page(s) | Calculation Section |
| :--- | :--- | :--- |
| `FR-01` | **Solar Assessment** | [Baseline](calculation-rules.md#21-annualized-demand-and-observed-bill-baseline) |
| `FR-02` | **Results Dashboard** | [Recommendation](calculation-rules.md#22-demand-based-target-vs-roof-constrained-recommendation) |
| `FR-03` | **Results Dashboard**, **System Comparison** | [Panel Count](calculation-rules.md#3-panel-count-and-target-vs-actual-capacity) |
| `FR-04` | **Solar Assessment**, **Results Dashboard** | [Roof Fit](calculation-rules.md#4-roof-fit-analysis-2d-layout-and-obstructions) |
| `FR-05` | **Results Dashboard**, **How It Works** | [Generation](calculation-rules.md#5-monthly-and-seasonal-solar-generation-estimation) |
| `FR-06` | **Results Dashboard** | [Bill Comparison](calculation-rules.md#6-daytime-consumption-energy-flows-and-bill-comparison) |
| `FR-07` | **Results Dashboard** | [Investment & Payback](calculation-rules.md#7-investment-cost-annual-savings-roi-and-payback) |
| `FR-08` | **System Comparison** | [Panel Count](calculation-rules.md#3-panel-count-and-target-vs-actual-capacity), [Roof Fit](calculation-rules.md#4-roof-fit-analysis-2d-layout-and-obstructions) |
| `FR-09` | **Home**, **How It Works** | All sections |
| `FR-10`, `FR-11`, `FR-12` | **Admin Login**, **Admin Dashboard**, **Rates, Panels & Installation** | Config inputs in [Variables](calculation-rules.md#12-core-input-and-configuration-variables) |

---

## 7. Open Decisions

| ID | Decision Topic | Options Under Consideration | Current Planning Assumption | Impact if Changed |
| :--- | :--- | :--- | :--- | :--- |
| `OD-01` | Demand-based target rounding step | (A) Round up to nearest `0.50 kW`; (B) Snap to discrete market tiers (`3, 5, 7, 10, 15 kW`) | Option (A) `0.50 kW` increments with `1.00 kW` minimum | Changes `FR-02` target rounding logic and recommendation explanation text |
| `OD-02` | Default capacity shown on Results when roof-constrained | (A) Show Demand-Based Target financials + Roof-Constrained warning & achievable summary; (B) Auto-switch primary financials to Roof-Constrained Achievable Capacity | Option (A) with explicit side-by-side achievable capacity (and optional toggle) | Alters primary generation/cost numbers displayed on **Results Dashboard** when shortfall $> 0$ |
| `OD-03` | Roof setback & row tilt spacing | (A) Zero-margin geometric grid (`0.00 m` gap); (B) Configurable edge setback & inter-row shading gap | Option (A) for baseline MVP simplicity | Reduces fitting panel counts per roof when margins/gaps $> 0$ |
| `OD-04` | Negative monthly bill / export credit rollover | (A) Sum monthly net bills annually (credit offsets other months); (B) Floor each month at fixed charges (no rollover) | Option (A) annual sum with negative-credit notice | Affects annual savings and payback for oversized systems (e.g., `10 kW` on low load) |
| `OD-05` | Assessment persistence & tariff versioning | (A) Store assessment with snapshot of admin rates used at submission; (B) Recalculate live from current admin rates | Option (A) snapshot stored in session/DB so existing results stay stable when admin edits rates | Affects `FR-12` trace and how historical assessments behave after admin updates |
| `OD-06` | Multiple active panels selection | (A) Single system-wide default active panel plus optional user override dropdown; (B) One active panel only | Option (A) admin marks active panel(s) with one marked default | Adds a panel selector to **Solar Assessment** / **System Comparison** |
