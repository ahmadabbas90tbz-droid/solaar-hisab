# Pages and User/Admin Flows

> **Status:** Implemented (Phases 1–6 Complete; Phase 2 split assessment and roof geometry into `/solar-assessment.php` and `/roof-fit.php`)  
> **Related Docs:** [requirements.md](requirements.md) | [calculation-rules.md](calculation-rules.md) | [architecture-and-data.md](architecture-and-data.md)

---

## 1. Navigation & Access Model

- **Public Household Navigation (`FR-09`):** **Home**, **Solar Assessment**, **Results Dashboard** (enabled after completing an assessment), **System Comparison** (enabled after completing an assessment), and **How It Works**. No registration or login is required.
- **Admin Navigation (`FR-10`):** **Admin Login** (accessible via `/admin/login.php` or footer link) leading to **Admin Dashboard** (**Solaar Hisab Administration**, `/admin/index.php`) and **Manage Panels** / **Rates, Panels & Installation** (`/admin/panels.php`). Protected by PHP session authentication and PDO admin verification.

---

## 2. End-to-End Journeys

### 2.1 Household User Journey
1. User lands on **Home**, reviews the three core questions Solaar Hisab answers, and clicks **Start Solar Assessment** (or visits **How It Works** first).
2. On **Solar Assessment**, the user selects a location (city preset or custom coordinates), enters `1–12` monthly electricity consumption (`kWh`) and observed bill (`PKR`) rows, enters rectangular roof width/height (`m`) and optional rectangular obstructions, optionally chooses an active panel (if multiple are active per `OD-06`), and submits.
3. Backend validates inputs (`FR-01`, `FR-04`), loads active admin defaults (`FR-11`, `FR-12`), queries or loads cached NASA POWER historical irradiance (`FR-05`), computes all sizing, roof layout, energy flow, and financial metrics per [calculation-rules.md](calculation-rules.md), stores the assessment result in session/DB (with rate snapshot per `OD-05`), and redirects to **Results Dashboard**.
4. On **Results Dashboard**, the user inspects the recommended **Target kW** vs. **Actual Installed kW**, single-month notice (if $m = 1$), 2D roof layout (Portrait vs. Landscape, fitting panels, any shortfall), monthly/seasonal generation chart/table, bill comparison (Observed vs. Modeled Baseline vs. Modeled Post-Solar), and upfront cost/ROI/payback.
5. The user adjusts the **Daytime Consumption Share** slider/input (`0%–100%`) on **Results Dashboard** to see self-consumption, export/import, post-solar bill, savings, and payback recalculate for their session (`FR-06`).
6. The user clicks **Compare 5 kW / 7 kW / 10 kW** to open **System Comparison**, reviewing how those standard tiers perform on their exact household load and roof without affecting other users or admin defaults (`FR-08`).

### 2.2 Administrator Journey
1. Admin navigates to **Admin Login** and enters username and password.
2. On successful staff authentication (`FR-10`), the user is redirected to **Admin Dashboard**, showing active default panel specs, current electricity/installation rates, recent configuration update timestamp, and summary assessment counts (if persisted).
3. Admin navigates to **Rates, Panels & Installation**, edits panel details (e.g., unit price, wattage, dimensions, active status) and/or electricity import/export rates, fixed charge, and installation cost per installed `kW`, and saves (`FR-11`, `FR-12`).
4. Saved values are validated and committed to MySQL as the active defaults for all **new** household assessments.

### 2.3 Trace: How an Admin Price Update Reaches a New Household Estimate

```
[Admin] Rates, Panels & Installation
   │  Updates active panel price (e.g., PKR 22,000 -> PKR 24,000)
   │  or installation rate / import-export rate / fixed charge
   ▼
[PHP Handler + Validation]
   │  Validates positive numbers & checks MySQL constraints
   │  Commits updated solar_panels / system_rates_config row in MySQL
   ▼
[New Household] Submits Solar Assessment
   │  Handler queries MySQL via PDO for currently active solar_panels
   │  and active system_rates_config at submission time
   ▼
[Calculation Engine]
   │  Computes panel_cost = N_target * new_panel_price
   │  (or updates modeled bills/installation/ROI/payback)
   │  Attaches rate snapshot to the new household assessment session/record
   ▼
[Results Dashboard & System Comparison]
      Displays updated PKR investment, savings, ROI, and payback
      (Existing completed user sessions keep their prior snapshot per OD-05)
```

---

## 3. Household Pages Specification

### 3.1 Home (`FR-09`)
- **Purpose:** Introduce Solaar Hisab's purpose, highlight the three household questions (sizing, roof fit, savings/payback), and route users directly into an assessment without login.
- **Inputs:** None (navigation clicks only).
- **Actions:** Click **Start Solar Assessment**; click **How It Works**; (optional) resume current session's **Results Dashboard** if an assessment already exists in session.
- **Outputs:** Value proposition overview, summary of the 7 capabilities, disclaimer noting estimates use historical solar data and configured indicative rates.
- **Empty / Error States:** If no active panel or rate config exists in the database (fresh unseeded environment), display a non-crashing maintenance banner: *"System defaults are currently being configured. Please check back shortly."* and disable submission on **Solar Assessment**.

### 3.2 Solar Assessment (`FR-01`, `FR-03`, `FR-04`)
- **Purpose:** Collect all household inputs required to size a system, verify roof capacity, and model bills.
- **Inputs:**
  - **Location:** City dropdown preset (auto-filling latitude/longitude) OR manual `latitude` (`°`) and `longitude` (`°`).
  - **Consumption History (`1–12` rows):** Dynamic add/remove month rows, each with month label, consumption (`kWh`), and observed bill (`PKR`).
  - **Roof Geometry:** Rectangular `roof_width` (`m`), `roof_height` (`m`).
  - **Obstructions (`0+` rows):** Dynamic list of rectangular obstructions, each with label (optional), `x` (`m`), `y` (`m`), `width` (`m`), `height` (`m`).
  - **Panel Choice (if multiple active panels per `OD-06`):** Dropdown defaulting to admin-designated default active panel.
  - **Initial Daytime Share (`%`):** Pre-filled with default `40%` (editable here or on **Results Dashboard**).
- **Actions:** Add/remove billing month rows (up to 12); add/remove obstruction rows; preview coordinate bounds; click **Calculate Solar Estimate**.
- **Outputs:** On valid submission, redirects to **Results Dashboard**.
- **Empty / Error States:**
  - `0` months or `> 12` months: `"Please enter between 1 and 12 monthly consumption records."`
  - Non-positive `kWh` or negative `PKR`: inline field error per row.
  - Obstruction exceeds roof boundary (`x + w > roof_width` or `y + h > roof_height` or negative coordinates): inline error specifying which obstruction extends outside the roof.
  - No active panel configured by admin: form disabled with clear setup-incomplete message.

### 3.3 Results Dashboard (`FR-02`, `FR-03`, `FR-04`, `FR-05`, `FR-06`, `FR-07`)
- **Purpose:** Present the complete sizing recommendation, roof layout, generation forecast, bill comparison, and financial payback analysis for the submitted household inputs.
- **Inputs:**
  - Interactive **Daytime Consumption Share (`0%–100%`)** slider/numeric input (session-scoped recalculation).
  - Optional panel model switcher (if `OD-06` supports multiple active panels) or roof-constrained vs. demand-target view toggle (`OD-02`).
- **Actions:** Adjust daytime share and click **Update Daytime Share** (or live update); click **Edit Inputs** (returns to **Solar Assessment** pre-populated from session); click **Compare 5 kW / 7 kW / 10 kW** (**System Comparison**).
- **Outputs:**
  1. **System Recommendation Card:** Demand-Based Target (`kW`), Required Panels (`int`), Actual Installed Capacity (`kW`), plain-language rationale, and **Single-Month Estimate Warning** badge if $m = 1$.
  2. **Roof Fit Card & 2D Layout Diagram:** Best orientation (`Portrait` vs. `Landscape`), panels that fit (`N_fit_best`), achievable capacity (`kW`), panel/kW shortfall (if any), and an SVG/HTML5 Canvas 2D roof diagram showing roof dimensions, obstructions, and placed panel rectangles.
  3. **Generation Card:** Annual generation (`kWh/year`), monthly bar chart/table (`Jan–Dec`), seasonal breakdown (`Winter`, `Spring`, `Summer/Monsoon`, `Autumn`), and performance ratio assumption (`PR = 0.80`).
  4. **Energy Flow & Bill Comparison Card:** Self-consumed (`kWh`), Grid Import (`kWh`), Grid Export (`kWh`); **Observed Bill (Submitted)** vs. **Modeled Baseline Bill (Pre-Solar)** vs. **Modeled Post-Solar Bill** (with fixed charges itemized).
  5. **Investment & Payback Card:** Panel cost (`PKR`), Installation cost (`PKR` with `PKR/kW` basis), Total Upfront Cost (`PKR`), Annual Savings (`PKR/year`), Simple Annual ROI (`%`), and Simple Payback (`years` or `"No payback under these assumptions."`).
- **Empty / Error States:**
  - **Direct Visit Without Assessment:** Redirect to **Solar Assessment** or display empty state card with CTA **Start Solar Assessment**.
  - **NASA POWER Data Unavailable (`FR-05`, `NFR-02`):** Display prominent warning banner (*"Historical solar radiation data could not be retrieved from NASA POWER. Generation, bill comparison, and payback estimates are temporarily unavailable."*). Still show whole-panel count, 2D roof layout, and upfront cost breakdown, with a **Retry Solar Data** button.
  - **Zero Fitting Panels (`N_fit_best = 0`):** Display alert (*"No panels of the selected size fit within the specified roof dimensions and obstructions."*) and show `100%` shortfall.
  - **Zero or Negative Savings (`S_annual <= 0`):** Display `"No payback under these assumptions."` in place of payback years.

### 3.4 System Comparison (`/compare.php`, `FR-08`)
- **Purpose:** Allow the household user to compare fixed `5 kW`, `7 kW`, and `10 kW` system options side-by-side on their roof and test what-if scenario changes without mutating admin defaults, their original assessment, or other sessions.
- **Inputs:** Session-scoped scenario controls: **Daytime electricity use (`0%–100%`)**, **Panel price (`PKR/panel`, `>= 0`)**, and **Export rate (`PKR/kWh`, `>= 0`)**. Purchase rate, fixed monthly charge, and installation charge remain read-only.
- **Actions:** **Apply Scenario**; **Reset to Baseline**; **Back to Results** (`/dashboard.php`).
- **Outputs:** Grouped comparison table (`1. Will it fit?`, `2. What will it generate?`, `3. What will it cost and save?`) for `5 kW`, `7 kW`, and `10 kW` targets showing:
  - Target Capacity, Panels Required, Roof Capacity, Panels to Install (`min(needed, roof_capacity)`), Actual Installed Capacity, and Roof Status badge (`Target fits`, `Limited by roof`, or `No panels fit`).
  - Expected Annual Generation (`kWh/year`), Solar Electricity Used at Home (`kWh/year`), and Grid Exports (`kWh/year`).
  - Upfront Investment & Estimated Annual Savings (with baseline deltas when scenario active), Simple Annual ROI (`%`), Simple Payback (`years` or `"No payback under these assumptions."`), explicit identical-roof-limit explanations, and tie-aware ranking summary.
- **Empty / Error States:**
  - **Missing Assessment or Roof Fit:** Direct user to the first missing step (**Start Solar Assessment** or **Check Roof Fit**).
  - **Incomplete Admin Rates:** Show structural fit & generation columns while marking financial rows unavailable.

### 3.5 How It Works (`/how-it-works.php`, `FR-09`)
- **Purpose:** Explain Solaar Hisab's methodology, assumptions, and limitations clearly for non-technical households and academic reviewers.
- **Inputs:** None.
- **Actions:** Navigate to **Solar Assessment** or **Home**.
- **Outputs:** Step-by-step plain-English walkthrough covering:
  - How 1–12 months of consumption translate to annual demand and target `kW` (and why single-month inputs carry seasonal uncertainty).
  - Why Target `kW` rounds up to whole panels (`Actual Installed kW`).
  - How 2D Portrait/Landscape roof packing and obstructions work.
  - How NASA POWER historical radiation and Performance Ratio (`0.80`) estimate monthly/seasonal generation.
  - How daytime share prevents double-counting self-consumption vs. export, and why Observed Bill differs from Modeled Baseline Bill.
  - Disclaimer that all results are decision-support estimates, not binding engineering quotes or official DISCO bills.
- **Empty / Error States:** Static/template-driven content; no dynamic empty state expected.

---

## 4. Admin Pages Specification

### 4.1 Admin Login (`FR-10`, `NFR-04`)
- **Purpose:** Authenticate authorized administrators before granting access to system defaults.
- **Inputs:** `username`, `password`, CSRF token.
- **Actions:** Submit login form.
- **Outputs:** Redirect to **Admin Dashboard** (or `next` admin URL) upon valid staff credentials.
- **Empty / Error States:**
  - Invalid credentials: generic error `"Invalid username or password."` (never reveal whether username exists).
  - Valid credentials belonging to a non-staff user: deny access with `"You do not have administrator permissions."`

### 4.2 Admin Dashboard (`FR-10`)
- **Purpose:** Provide an authenticated overview of currently active pricing, panel defaults, and system readiness.
- **Inputs:** None (read-only overview with navigation actions).
- **Actions:** Navigate to **Rates, Panels & Installation**; log out; open public **Home** in new tab.
- **Outputs:**
  - Active default panel card (name, wattage `W`, length × width `m`, price `PKR`), count of active vs. inactive panels.
  - Active tariff & installation card (`R_import`, `R_export`, `F_fixed`, `R_install` per installed `kW`, `PR` default, last updated timestamp and updating admin username).
  - Optional aggregate telemetry (e.g., number of persisted assessments, NASA POWER cache entries count).
- **Empty / Error States:**
  - Unauthenticated access redirects to **Admin Login**.
  - Missing initial panel or rates record highlights a red setup alert linking directly to **Rates, Panels & Installation**.

### 4.3 Rates, Panels & Installation (`FR-11`, `FR-12`)
- **Purpose:** Allow admins to create/edit solar panel specifications and update electricity rates, fixed charges, and installation cost per `kW`.
- **Inputs:**
  - **Panel Form (Add / Edit):** `name`, `wattage_w` (`> 0`), `length_m` (`> 0`), `width_m` (`> 0`), `price_pkr` (`> 0`), `is_active` (bool), `is_default` (bool).
  - **Rates & Installation Form:** `import_rate_pkr` (`>= 0`), `export_rate_pkr` (`>= 0`), `fixed_monthly_charge_pkr` (`>= 0`), `install_cost_per_kw_pkr` (`>= 0`), `default_performance_ratio` (`0.10–1.00`), `default_daytime_share` (`0.00–1.00`).
- **Actions:** Add new panel; edit existing panel; toggle active/default status; save rates & installation configuration.
- **Outputs:** Confirmation banner (*"Changes saved. New household assessments will now use the updated defaults."*), updated tables/forms, and audit timestamp.
- **Empty / Error States:**
  - Attempting to deactivate all panels or unset the only default active panel: blocked with validation message (*"At least one solar panel must remain active and set as default for new assessments."*).
  - Negative prices, zero wattage/dimensions, or out-of-range ratios: inline validation errors; database remains unchanged.
  - Unauthenticated or non-staff request: redirected to **Admin Login** / HTTP `403`.
