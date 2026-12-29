# Test and Verification Plan

> **Status:** Phases 1–6 Automated Suite Implemented (`tests/run_tests.php`, Development Phase 6 Complete)  
> **Related Docs:** [requirements.md](requirements.md) | [calculation-rules.md](calculation-rules.md) | [pages-and-flows.md](pages-and-flows.md) | [development-plan.md](development-plan.md)

---

## 1. Testing Strategy

Testing follows a three-layer approach aligned with the plain PHP + MySQL architecture in [architecture-and-data.md](architecture-and-data.md):
1. **Unit & Fixture Tests (Pure Calculation Functions):** Direct CLI tests (`tests/CalculatorTest.php`, `tests/SolarAssessmentTest.php`, `tests/RoofFitTest.php`, `tests/FinancialAssessmentTest.php`, `tests/SystemComparisonTest.php`) covering sizing, NASA parser validation, 2D roof geometry, SVG alignment, energy flows, bills, ROI, payback, and 5/7/10 kW scenario deltas without database or HTTP overhead (`NFR-06`).
2. **Integration & HTTP Tests (PDO MySQL, Auth, Sessions, CSRF):** Full workflow tests (`tests/WorkflowIntegrationTest.php`) executed against a dedicated MySQL test database (`TEST_DB_NAME`) and temporary local PHP server with cURL (`NFR-02`, `NFR-03`, `NFR-04`). Run via `php tests/run_tests.php`.
3. **Manual UI & Empirical Validation:** Responsive Bootstrap/SVG inspection (`NFR-05`) and offline comparison against real residential inverter generation records if available (Section 5).

---

## 2. Requirement-to-Test Traceability Matrix

| Req ID | Test IDs | Verification Focus |
| :--- | :--- | :--- |
| `FR-01` | `TC-01`, `TC-02`, `TC-12` | 1–12 month consumption inputs, single-month warning, boundary rejections |
| `FR-02` | `TC-03`, `TC-04` | Demand-based sizing vs. roof-constrained distinction |
| `FR-03` | `TC-05` | Ceiling whole-panel count (`5 kW / 550 W -> 10 panels / 5.50 kW`), downstream propagation |
| `FR-04` | `TC-06`, `TC-07`, `TC-13` | Portrait vs. Landscape 2D packing, obstructions, shortfall, out-of-bounds rejection |
| `FR-05` | `TC-08`, `TC-14` | Monthly/seasonal generation & graceful NASA POWER unavailability |
| `FR-06` | `TC-09`, `TC-10` | Daytime share conservation identities, Observed vs. Modeled bills, fixed charges |
| `FR-07` | `TC-10`, `TC-11` | Panel + installation cost separation, ROI, payback, zero/negative savings message |
| `FR-08` | `TC-15`, `TC-19` | `5 / 7 / 10 kW` comparison metrics & session isolation |
| `FR-09` | `TC-16` | Public anonymous access across all 5 household pages |
| `FR-10` | `TC-17` | Admin authentication, non-staff denial, unauthenticated redirect |
| `FR-11`, `FR-12` | `TC-18` | Admin panel/rate edits, active-panel invariant, propagation to new assessments |
| `NFR-01`–`NFR-06` | `TC-05`–`TC-19` | Precision, timeouts, CSRF/validation, responsive rendering |

---

## 3. Planned Automated Test Cases

### 3.1 Calculation & Worked-Example Tests (`FR-01`–`FR-07`, `NFR-01`)

| Test ID | Scenario & Inputs | Expected Result |
| :--- | :--- | :--- |
| `TC-01` | **Single-Month Submission (`FR-01`):** `m = 1` (`600 kWh`, `PKR 28,000`). | Annual demand = `7,200 kWh`; `is_single_month_estimate = True`; single-month warning rendered on **Results Dashboard**. |
| `TC-02` | **Full 12-Month Submission (`FR-01`):** `m = 12` distinct monthly `kWh` values. | Annual demand equals exact sum of the 12 months; `is_single_month_estimate = False`; each modeled month uses its submitted `kWh`. |
| `TC-03` | **Worked Example Sizing (`FR-02`, `FR-03`):** `6,960 kWh/year` demand, `Y_spec = 1,431.52 kWh/kWp/year`, `550 W` panel. | `P_raw = 4.86 kW`, `P_target = 5.00 kW`, `N_target = 10 panels`, `P_actual = 5.50 kW`. |
| `TC-04` | **Demand vs. Roof-Constrained (`FR-02`, `FR-04`):** `P_target = 10.00 kW` (`19` panels / `10.45 kW` actual) on `10.0 m x 6.0 m` roof with `[0, 0, 3.0, 2.0]` obstruction (`max_fit = 16`). | Demand-based target remains `10.00 kW` (`19` panels); roof analysis reports **Best: Landscape `16 panels` (`8.80 kW` achievable)** and **Shortfall: `3 panels` (`1.65 kW`)**. |
| `TC-05` | **Panel Ceiling Rule (`FR-03`):** Test exact divisor (`5.50 kW / 550 W -> 10`), fractional remainder (`5.00 kW / 550 W -> 10`), and `7.00 kW / 550 W -> 13` (`7.15 kW`). | Whole-panel count rounds up (`ceil`), and generation/cost functions receive `actual_kw`, not `target_kw`. |
| `TC-06` | **2D Roof Obstruction Geometry (`FR-04`):** `10.0 m x 6.0 m` roof, `2.28 m x 1.13 m` panels, obstruction `[0, 0, 3.0, 2.0]`. | Portrait fits `13` panels (`16 - 3`); Landscape fits `16` panels (`20 - 4`); Landscape selected. Boundary-touching obstruction (`x = 2.28` touching `[0, 2.28]`) does NOT block neighbor cell. |
| `TC-07` | **Zero-Fit Roof (`FR-04`):** `2.0 m x 1.0 m` roof with `2.28 m x 1.13 m` panel. | `N_portrait = 0`, `N_landscape = 0`, `P_achievable = 0.00 kW`, `shortfall = N_target`, zero-fit alert displayed. |
| `TC-08` | **Generation & Seasons (`FR-05`):** Worked example inputs (`5.50 kW`, `PR = 0.80`, illustrative `H_i`). | Monthly totals match `436.48 kWh` (Dec) to `872.96 kWh` (May), annual `7,873.36 kWh`; seasonal sums match Winter `1,405.36`, Spring `1,447.60`, Summer/Monsoon `3,918.20`, Autumn `1,102.20`. |
| `TC-09` | **Daytime Share & Conservation (`FR-06`, `NFR-01`):** Test `s_day` at `0.00`, `0.40`, `1.00` across low and high generation months. | `self_consumed <= min(generation, daytime_demand)`; `self_consumed + exported == generation`; `self_consumed + imported == demand` in every month. |
| `TC-10` | **Worked Example Financials (`FR-06`, `FR-07`):** Worked example inputs (`5.50 kW`, `s_day = 0.40`, illustrative rates). | Observed avg bill `PKR 29,000/mo`; Modeled baseline `PKR 325,200/yr`; Modeled post-solar `PKR 98,133/yr`; Panel cost `PKR 220,000`; Install cost `PKR 275,000`; Total `PKR 495,000`; Savings `PKR 227,067/yr`; ROI `45.9%`; Payback `2.18 years`. |
| `TC-11` | **Zero / Negative Savings (`FR-07`):** Set `import_rate = 0` and `export_rate = 0` (or high fixed charges/negative scenario yielding `S_annual <= 0`). | No ZeroDivisionError or negative payback number; UI renders exact text `"No payback under these assumptions."`. |

### 3.2 Validation & Failure Mode Tests (`FR-01`, `FR-04`, `FR-05`, `NFR-02`, `NFR-03`)

| Test ID | Scenario & Inputs | Expected Result |
| :--- | :--- | :--- |
| `TC-12` | **Invalid Consumption & Coordinates (`FR-01`, `NFR-03`):** Submit `0` months, `13` months, `kWh <= 0`, `bill < 0`, `lat = 95`, or `lon = -190`. | Form rejected with validation errors; no `solar_assessments` row saved. |
| `TC-13` | **Invalid Roof & Obstruction Inputs (`FR-04`, `NFR-03`):** Submit `roof_width <= 0`, negative obstruction `x/y`, `width <= 0`, or `x + width > roof_width`. | Form rejected with inline boundary error; no `roof_obstructions` row saved. |
| `TC-14` | **NASA POWER Unavailable (`FR-05`, `NFR-02`):** Mock HTTP `Timeout`, HTTP `503`, malformed JSON, and `-999` sentinel values with empty cache. | No unhandled `500` error; cache remains clean; **Results Dashboard** shows unavailability notice plus panel count, 2D roof layout, and upfront cost; generation/payback omitted. |

### 3.3 Access Control, Admin Updates & Scenario Isolation Tests (`FR-08`–`FR-12`, `NFR-04`)

| Test ID | Scenario & Steps | Expected Result |
| :--- | :--- | :--- |
| `TC-15` | **What-If Comparison Tiers (`FR-08`):** Open **System Comparison** for worked example assessment. | Displays `5 kW` (`10 panels / 5.50 kW`, Fits), `7 kW` (`13 panels / 7.15 kW`, Fits), and `10 kW` (`19 panels / 10.45 kW`, Shortfall `3 panels / 1.65 kW`, Achievable `8.80 kW`). |
| `TC-16` | **Public Household Workflow (`FR-09`):** Anonymous client visits **Home**, **How It Works**, submits **Solar Assessment**, views **Results Dashboard** and **System Comparison**. | All responses succeed (`200`/`302` to results) with zero authentication required. |
| `TC-17` | **Admin Authorization & CSRF (`FR-10`, `NFR-04`):** Anonymous user and non-staff user request **Admin Dashboard** and **Rates, Panels & Installation**; POST without CSRF token. | Unauthenticated/non-staff requests redirect to **Admin Login** or return `403`; CSRF-less POST returns `403`. |
| `TC-18` | **Admin Price Update Propagation (`FR-11`, `FR-12`):** Admin updates default panel price (`PKR 22,000 -> PKR 25,000`) and install rate (`PKR 50,000 -> PKR 55,000`); User A already has an assessment; User B submits a new assessment. Also test attempting to deactivate the last active panel. | Deactivating last active panel is blocked; User B's new assessment uses `PKR 25,000/panel` and `PKR 55,000/kW`; User A's existing assessment snapshot (`OD-05`) remains unchanged. |
| `TC-19` | **Session Scenario Isolation (`FR-06`, `FR-08`):** Session 1 changes daytime share to `80%` and tests an alternate panel on **System Comparison**; Session 2 views its own **Results Dashboard** and **System Comparison**; Admin checks **Rates, Panels & Installation**. | Session 2 and Admin defaults remain completely unaffected by Session 1's overrides. |

---

## 4. Verification Criteria Before Release

1. **100% Pass Rate** on all unit and integration tests (`TC-01`–`TC-19`) executed after the final code edit.
2. **Manual UI & Responsive Check (`NFR-05`):** Verify all 8 pages at desktop (`1280 px`) and mobile (`375 px`) viewports, confirming legible 2D SVG roof diagrams and clear labels.
3. **Zero Fabricated Data Check (`FR-05`):** Verify with network disabled and empty cache that unavailable solar data never falls back to hardcoded irradiance constants.

---

## 5. Inverter Record Validation Plan (Optional Empirical Check)

> **Status:** Planned future validation activity (no empirical accuracy is claimed prior to implementation and measurement).  
> **Requires Verification Before Implementation:** Confirm export schema (CSV/Excel column names, kWh units, timestamps) of any local household inverter logs obtained for evaluation.

If historical monthly generation logs from one or more existing residential rooftop solar systems in Pakistan are available during FYP evaluation, the team will conduct a structured accuracy check:

1. **Collect Site Metadata (Anonymized):**
   - Approximate coordinates `(lat, lon)`, installed DC panel capacity (`kWp`), and 12 consecutive monthly inverter generation totals ($A_i$, in `kWh`).
   - Note qualitative site conditions (roof tilt, shading obstructions, major inverter downtime/grid outages during the recorded year).
2. **Run Solaar Hisab Prediction:**
   - Generate predicted monthly values ($G_i$) using the exact installed capacity ($P_{\text{actual}}$) and NASA POWER historical monthly radiation ($H_i$) with the configured Performance Ratio ($PR = 0.80$).
3. **Compute Comparison Metrics (per month and annually):**
   - Monthly Percentage Error: $\text{Error}_i = \frac{G_i - A_i}{A_i} \times 100\%$
   - Mean Absolute Percentage Error (MAPE): $\frac{1}{12} \sum_{i=1}^{12} \left|\frac{G_i - A_i}{A_i}\right| \times 100\%$
   - Annual Total Deviation: $\frac{\sum G_i - \sum A_i}{\sum A_i} \times 100\%$
4. **Analyze Discrepancies:**
   - Document physical causes of variance (e.g., severe summer heat derating, monsoon cloud variation from multi-year mean, daytime load-shedding causing grid-tied inverter shutdowns, dust soiling, or roof tilt differing from horizontal GHI).
   - Use findings only to inform **How It Works** documentation and potential $PR$ tuning in **Rates, Panels & Installation**—without overfitting to a single house.

---

## 6. Phase 6 Verification Outcomes & Unverified Items

### Automated & CLI Checks Verified (Local Environment)
- **PHP Syntax Lint (`php -l`):** Verified `44` PHP files across `bin/`, `config/`, `public/`, `src/`, `tests/`, and `views/` with `0` syntax errors on **PHP 8.5.12**.
- **Clean Onboarding Setup (`solaar_hisab_test`):** Followed `README.md` using `C:\xampp\php\php.exe bin/migrate.php` (`001_initial_schema.sql`, `002_solar_radiation_cache.sql`, `003_system_rates_config.sql`) and `C:\xampp\php\php.exe bin/create_admin.php --username=audit_admin`, confirming schema creation and initial admin login on **MariaDB 10.11.16**.
- **Automated Unit + Integration Suite (`php tests/run_tests.php`):** **`439 passed, 0 failed`** against dedicated `TEST_DB_NAME=solaar_hisab_test`, including:
  - Phase 6 `4.40 kW` (`8 × 550 W`) fixture reconciliation (`PKR 292,000` upfront / `65.75%` ROI / `1.52 years` payback at `PKR 20,000`/panel; `PKR 300,000` at `PKR 21,000`/panel; `PKR 16,000/mo` = `PKR 192,000/yr` savings), explicit `PKR 0` export rate, zero investment (`ROI unavailable`), zero demand vs. zero roof capacity distinction, and non-integer irradiance precision alignment (`expected_annual_generation_kwh === financial.annual.generation_kwh`).
  - 4-season generation breakdown (`Winter`, `Spring`, `Summer / Monsoon`, `Autumn`) matching [calculation-rules.md](calculation-rules.md) Section 8.4 (`7,873.36 kWh` total) and rendered on `/results.php` and `/roof-results.php`.
  - Public `/how-it-works.php` verification (`FR-09`, `ALLSKY_SFC_SW_DWN`, assumptions, disclaimers), assessment form input preservation on validation error, monthly chart/table parity (`January: 682 kWh`), partial-year `Reported Bill` footer annotation (`(1 of 12 entered mo.)`), live HTTP flow (`admin` rates/panel updates -> `/dashboard.php` `PKR 365,000 -> PKR 375,000` -> `/compare.php` scenario/reset/isolation -> admin logout lockout).
- **Live External NASA Retrieval Check (`php tests/run_tests.php --live-nasa`):** Failed in this offline/sandboxed environment (`Resolving timed out after 5003 milliseconds`); all offline NASA JSON/unit/sentinel (`-999`)/missing-month/MJ-to-kWh conversion/MySQL cache-hit and unavailable-fallback tests pass (`439 passed, 0 failed`).
- **Production Error Handling & Hardening (`APP_DEBUG=false`):** Verified HTTP `500` renders a generic error page without credential or stack leaks while logging details to `storage/logs/app.log` outside `public/`.

### Unverified Items (Documented Honestly)
- **Live Browser Rendering (`NFR-05`, `1280 px` / `375 px`):** Automated live Chrome inspection could not run because `chrome_devtools` MCP tools were unavailable in this environment. Server-rendered Bootstrap 5 markup, SVG layout generation, and dynamic row `id`/`for` label accessibility in [solar-assessment.php](../public/solar-assessment.php) and [roof-fit.php](../public/roof-fit.php) were verified programmatically instead; manual visual inspection in a desktop/mobile browser is recommended prior to final FYP defense.
- **Remote Hosting Deployment:** No remote hosting target, domain, or TLS certificate was configured in this workspace; deployment readiness was prepared and tested locally only.
- **Empirical Inverter Validation (Section 5):** Pending actual residential inverter export CSV/Excel records from a local household.
