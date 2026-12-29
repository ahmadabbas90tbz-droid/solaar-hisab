# Calculation Rules & Financial Modeling Specification

> **Status:** Planning Phase (Documentation Only)  
> **Scope:** Authoritative definitions of variables, units, formulas, assumptions, rounding rules, edge cases, and an illustrative worked example for **Solaar Hisab**.  
> **Important Notice:** All tariff rates, panel prices, installation rates, and radiation values in this document are **illustrative only**. External API parameters and local regulatory/tariff assumptions marked **Requires Verification Before Implementation** must be confirmed before coding.

---

## 1. Variables, Units, and Conventions

### 1.1 Internal Precision and Display Rounding

| Value Type | Internal Calculation Precision | Display Format & Rounding |
| :--- | :--- | :--- |
| Power / Capacity (`kW`) | Full floating-point (`W / 1000`) | 2 decimal places (e.g., `5.50 kW`) |
| Panel Count | Exact integer (`int`) | Whole integer (e.g., `10 panels`) |
| Linear Dimensions (`m`) | 2–4 decimal places (`float` / `Decimal`) | 2 decimal places (e.g., `2.28 m`) |
| Energy (`kWh`) | 2+ decimal places | Whole integer or 1–2 decimal places consistently in tables (`kWh`) |
| Currency (`PKR`) | 2 decimal places (`Decimal`) | Nearest whole rupee (`PKR 495,000`), rounded half-up |
| Percentages (`%`) | Full decimal precision | 1 decimal place (e.g., `45.9%`) |
| Payback Period (`years`) | Full decimal precision | 2 decimal places (e.g., `2.18 years`) |
| Coordinates (`lat`, `lon`) | 4+ decimal places | 4 decimal places (`°`) |

### 1.2 Core Input and Configuration Variables

| Symbol | Variable Name | Unit | Source | Notes |
| :--- | :--- | :--- | :--- | :--- |
| $m$ | Submitted billing months count | months (`1–12`) | Household | Number of monthly consumption records entered |
| $E_{\text{sub}, j}$ | Submitted electricity consumption for record $j$ | `kWh` | Household | $j \in \{1, \dots, m\}$, $E_{\text{sub}, j} > 0$ |
| $B_{\text{obs}, j}$ | Observed electricity bill for record $j$ | `PKR` | Household | Actual bill amount submitted by household; $B_{\text{obs}, j} \ge 0$ |
| $s_{\text{day}}$ | Daytime consumption share | ratio (`0.00–1.00`) | Household (with default) | Default illustrative value `0.40` (40%); adjustable on **Results Dashboard** |
| $W_r, H_r$ | Rectangular roof width and height | `m` | Household | Positive real numbers |
| $O_k = (x_k, y_k, w_k, h_k)$ | Obstruction $k$ origin and size | `m` | Household | Axis-aligned rectangle inside $[0, W_r] \times [0, H_r]$ |
| $P_{\text{panel}}$ | Selected panel rated power | `W` | Admin | E.g., `550 W` |
| $L_p, W_p$ | Selected panel physical length and width | `m` | Admin | Stored consistently (`L_p >= W_p`) |
| $C_{\text{panel}}$ | Price per single solar panel | `PKR/panel` | Admin | Unit hardware cost of panel |
| $R_{\text{import}}$ | Grid electricity purchase rate | `PKR/kWh` | Admin | Illustrative flat import rate |
| $R_{\text{export}}$ | Grid electricity export / buyback rate | `PKR/kWh` | Admin | Illustrative export rate |
| $F_{\text{fixed}}$ | Monthly fixed utility charge | `PKR/month` | Admin | Fixed meter/service fee applied monthly |
| $R_{\text{install}}$ | Installation cost rate | `PKR/kW` | Admin | Charged per **installed (actual) kW** |
| $PR$ | System performance ratio | ratio (`0.00–1.00`) | System Config | Default illustrative `0.80` (accounts for inverter, thermal, wiring, soiling losses) |
| $H_i$ | Historical mean daily solar radiation for calendar month $i$ | `kWh/m²/day` | NASA POWER | $i \in \{1, \dots, 12\}$ (**Requires Verification Before Implementation** — see Section 4) |
| $D_i$ | Calendar days in month $i$ | `days` | Calendar | Standard non-leap year: `[31, 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31]`, sum $= 365$ |

---

## 2. Consumption Baseline and System Recommendation

### 2.1 Annualized Demand and Observed Bill Baseline

1. **Average Monthly Consumption:**
   $$\bar{E}_{\text{month}} = \frac{1}{m} \sum_{j=1}^{m} E_{\text{sub}, j}$$

2. **Annual Demand ($E_{\text{demand, annual}}$):**
   - If $m = 12$:
     $$E_{\text{demand, annual}} = \sum_{j=1}^{12} E_{\text{sub}, j}$$
     and each calendar month $i$ uses its corresponding submitted $E_{\text{sub}, i}$.
   - If $1 \le m < 12$:
     $$E_{\text{demand, annual}} = \bar{E}_{\text{month}} \times 12$$
     and each modeled calendar month uses $E_{\text{demand}, i} = \bar{E}_{\text{month}}$.

3. **Single-Month Reliance Flag:**
   - When $m = 1$, seasonal variation is unknown. The system MUST set a flag `is_single_month_estimate = True` and display a prominent notice explaining that annual sizing and savings are extrapolated from a single month's bill and may over- or under-estimate full-year usage.

4. **Observed Bill vs. Modeled Baseline Bill:**
   - **Observed Bill:** The submitted $B_{\text{obs}, j}$ (and its annualized projection $\bar{B}_{\text{obs}} \times 12$ when $m < 12$, or $\sum B_{\text{obs}, j}$ when $m = 12$) is preserved verbatim and labeled **Observed Bill (Submitted)**.
   - **Modeled Baseline (Pre-Solar) Bill:** Recalculated from consumption using the currently configured admin rates:
     $$B_{\text{base}, i} = (E_{\text{demand}, i} \times R_{\text{import}}) + F_{\text{fixed}}$$
     $$B_{\text{base, annual}} = \sum_{i=1}^{12} B_{\text{base}, i}$$
   - **Baseline Choice for Savings:** Financial savings MUST compare **Modeled Baseline Bill** ($B_{\text{base, annual}}$) against **Modeled Post-Solar Bill** ($B_{\text{post, annual}}$). This guarantees an apples-to-apples comparison under the same configured tariff rules (because observed utility bills may include slab pricing, taxes, fuel price adjustments, or arrears not captured by a single flat $R_{\text{import}}$). Both the Observed Bill and the Modeled Baseline Bill are displayed side-by-side for transparency.

### 2.2 Demand-Based Target vs. Roof-Constrained Recommendation

1. **Specific Annual Yield ($Y_{\text{spec}}$):**
   $$Y_{\text{spec}} = \sum_{i=1}^{12} (H_i \times D_i \times PR) \quad [\text{kWh / kWp / year}]$$

2. **Raw Demand-Matched Capacity ($P_{\text{raw}}$):**
   $$P_{\text{raw}} = \frac{E_{\text{demand, annual}}}{Y_{\text{spec}}} \quad [\text{kW}]$$

3. **Demand-Based Target Capacity ($P_{\text{target}}$):**
   - **Implemented Phase 2 Rule (Full Precision Until Whole-Panel Conversion):** Keep full precision from $E_{\text{demand, annual}} \div Y_{\text{spec}}$ directly into the whole-panel ceiling formula (Section 3):
     $$P_{\text{target}} = \frac{E_{\text{demand, annual}}}{Y_{\text{spec}}} \quad [\text{kW}]$$
     This lets household recommendations fall cleanly anywhere between `5`, `7`, and `10 kW` while always reaching at least 100% of annual demand with whole panels. (If total entered consumption is `0 kWh`, there is no positive demand-based sizing target: `0 panels`, `0.00 kW`.)
   - **Deterministic Phase 2 Verification Fixture:** For a 365-day year with $H_i = 5\text{ kWh/m}^2/\text{day}$ in every month, $PR = 0.80$, $E_{\text{demand, annual}} = 7,300\text{ kWh}$, and a $550\text{ W}$ panel: $Y_{\text{spec}} = 5 \times 365 \times 0.80 = 1,460\text{ kWh/kW}$, $P_{\text{target}} = 7,300 / 1,460 = 5.00\text{ kW}$, $N_{\text{target}} = \lceil 5000 / 550 \rceil = 10\text{ panels}$, $P_{\text{actual}} = 5.50\text{ kW}$, January generation $= 5.50 \times 5 \times 31 \times 0.80 = 682\text{ kWh}$, and annual generation $= 5.50 \times 1,460 = 8,030\text{ kWh}$.
   - *Note (`OD-01` in [requirements.md](requirements.md#7-open-decisions)):* An earlier planning option rounded $P_{\text{raw}}$ up to `0.50 kW` increments before panel sizing (used in the Section 8 worked example); the fixed `5 kW`, `7 kW`, and `10 kW` options remain available on the standalone manual panel calculator and planned **System Comparison**.

4. **Roof-Constrained Distinction:**
   - The **Demand-Based Target** ($P_{\text{target}}$) represents what the household's electricity consumption justifies, yielding $N_{\text{target}}$ panels and $P_{\text{actual}}$ installed capacity (Section 3).
   - If the roof analysis (Section 4) finds $N_{\text{fit, best}} < N_{\text{target}}$, the system MUST NOT silently alter $P_{\text{target}}$. Instead, it presents BOTH:
     - **Demand-Based Target:** $P_{\text{target}}$ kW ($N_{\text{target}}$ panels needed, $P_{\text{actual}}$ kW installed).
     - **Roof-Constrained Achievable Capacity:** $N_{\text{fit, best}}$ panels ($P_{\text{achievable}}$ kW), alongside the exact **Panel Shortfall** ($N_{\text{target}} - N_{\text{fit, best}}$).
   - *Open Design Decision (`OD-02` in [requirements.md](requirements.md#7-open-decisions)):* Whether the **Results Dashboard** should default financial/generation projections to the Demand-Based Target (showing a warning banner if roof-constrained) or automatically switch financial projections to the Roof-Constrained Achievable Capacity (with a toggle to inspect full target). For clarity, this specification computes primary results for the selected/recommended system and explicitly shows achievable roof capacity whenever a shortfall exists.

---

## 3. Panel Count and Target vs. Actual Capacity

A target capacity $P_{\text{target}}$ (in `kW`) is treated as the **minimum capacity to reach** using whole panels of wattage $P_{\text{panel}}$ (in `W`):

1. **Required Whole-Panel Count ($N_{\text{target}}$):**
   $$N_{\text{target}} = \left\lceil \frac{P_{\text{target}} \times 1000}{P_{\text{panel}}} \right\rceil$$
   *Example:* For $P_{\text{target}} = 5.00\text{ kW}$ and $P_{\text{panel}} = 550\text{ W}$, $N_{\text{target}} = \lceil 5000 / 550 \rceil = \lceil 9.09 \rceil = 10\text{ panels}$.

2. **Actual Installed Capacity ($P_{\text{actual}}$):**
   $$P_{\text{actual}} = \frac{N_{\text{target}} \times P_{\text{panel}}}{1000} \quad [\text{kW}]$$
   *Example:* $P_{\text{actual}} = (10 \times 550) / 1000 = 5.50\text{ kW}$.

3. **Downstream Usage Rule:**
   - All **generation**, **bill comparison**, **panel cost**, and **installation cost** calculations MUST use **$P_{\text{actual}}$** (and $N_{\text{target}}$), never the unrounded $P_{\text{target}}$.
   - Both `Target kW` and `Actual Installed kW` MUST be displayed clearly to the user.

---

## 4. Roof Fit Analysis (2D Layout and Obstructions)

### 4.1 Coordinate System, Precision, and Assumptions

- **Origin & Axes:** The **top-left corner** `(0, 0)` of the rectangular roof is the origin.
  - Horizontal axis ($x$): **Roof Width** ($W_r$, `m`), with obstruction offset labeled **Distance from left edge**.
  - Vertical axis ($y$): **Roof Length** ($H_r$, `m`), with obstruction offset labeled **Distance from top edge**.
- **Measurement Precision:** Up to **3 decimal places (`0.001 m`)**. Placement and boundary checks execute in exact integer millimetres (`1 m = 1,000 mm`) and drive both the calculation and scaled 2D SVG drawing.
- Each obstruction $O_k$ is an axis-aligned rectangle spanning $[x_k, x_k + w_k] \times [y_k, y_k + h_k]$ within $[0, W_r] \times [0, H_r]$.
- **Baseline Packing Assumptions:**
  - Uniform single-orientation grid (Portrait or Landscape) scanned row-by-row from top-left `(0, 0)`.
  - Inter-panel spacing $g = 0.000\text{ m}$ and roof-edge clearance $m_{\text{edge}} = 0.000\text{ m}$.
  - Result represents the **capacity of the calculated layout** (a preliminary geometric estimate; a simple grid does not establish maximum packing across irregular mixed-orientation arrangements, and an installer must verify clearances and site conditions).
- *Open Design Decision (`OD-03` in [requirements.md](requirements.md#7-open-decisions)):* Whether to add configurable perimeter setback (walkway margin) and row-to-row tilt shading gap in a later phase.

### 4.2 Orientation Checks

For a panel with physical length $L_p$ and width $W_p$ (taking $S = \min(L_p, W_p)$ and $L = \max(L_p, W_p)$):

- **Portrait Orientation:** cell width $c_w = S$, cell height $c_h = L$.
- **Landscape Orientation:** cell width $c_w = L$, cell height $c_h = S$.

For a given orientation $(c_w, c_h)$:

1. **Grid Dimensions:**
   $$C = \left\lfloor \frac{W_r}{c_w} \right\rfloor, \qquad R = \left\lfloor \frac{H_r}{c_h} \right\rfloor$$
   If $C = 0$ or $R = 0$, the orientation fits `0` panels.

2. **Cell Bounds and Obstruction Collision:**
   For column $c \in \{0, \dots, C-1\}$ and row $r \in \{0, \dots, R-1\}$, cell $(c, r)$ occupies:
   $$[c \cdot c_w,\; (c+1) \cdot c_w] \times [r \cdot c_h,\; (r+1) \cdot c_h]$$
   Cell $(c, r)$ is **blocked** if it has a strictly positive area overlap with any obstruction $O_k$:
   $$\max(c \cdot c_w, x_k) < \min((c+1) \cdot c_w, x_k + w_k) \quad \text{AND} \quad \max(r \cdot c_h, y_k) < \min((r+1) \cdot c_h, y_k + h_k)$$
   Touching along a boundary edge (zero-area intersection) does NOT count as a collision.

3. **Three Distinct Quantities, Tie-Breaker & Updated Generation:**
   - $N_{\text{portrait}}$ = count of unblocked cells in Portrait grid; $N_{\text{landscape}}$ = count in Landscape grid.
   - **Tie-Breaker:** Select whichever orientation fits more valid positions; if tied, select **Portrait**.
   - **Panels needed ($N_{\text{needed}}$):** Demand-based panel count from Phase 2.
   - **Panels that fit ($N_{\text{fit}}$):** Number of valid positions in the selected layout ($\max(N_{\text{portrait}}, N_{\text{landscape}})$).
   - **Recommended installation ($N_{\text{rec}}$):** $\min(N_{\text{needed}}, N_{\text{fit}})$ (the first $N_{\text{rec}}$ positions are marked `recommended`; any remaining $N_{\text{fit}} - N_{\text{rec}}$ positions are marked `spare`).
   - **Panel Shortfall:** $\max(0,\; N_{\text{needed}} - N_{\text{fit}})$.
   - **Installed Capacity ($P_{\text{installed}}$):** $(N_{\text{rec}} \times P_{\text{panel}}) / 1000\text{ [kW]}$, used with Phase 2 monthly yields to update monthly and annual generation (yielding `0.00 kW` and `0 kWh` when $N_{\text{fit}} = 0$).

---

## 5. Monthly and Seasonal Solar Generation Estimation

### 5.1 Generation Formula

Using historical monthly mean daily solar radiation $H_i$ (`kWh/m²/day`) for calendar month $i \in \{1, \dots, 12\}$:

$$G_i = P_{\text{actual}} \times H_i \times D_i \times PR \quad [\text{kWh}]$$

$$G_{\text{annual}} = \sum_{i=1}^{12} G_i \quad [\text{kWh/year}]$$

### 5.2 Seasonal Aggregation (Pakistan Meteorological Grouping)

Monthly generation is grouped into four seasons for display on **Results Dashboard**:
- **Winter:** December, January, February ($G_{12} + G_1 + G_2$)
- **Spring:** March, April ($G_3 + G_4$)
- **Summer / Monsoon:** May, June, July, August, September ($G_5 + G_6 + G_7 + G_8 + G_9$)
- **Autumn:** October, November ($G_{10} + G_{11}$)

### 5.3 Model Assumptions & Verified NASA POWER Specification

- **Horizontal vs. Tilted Plane:** Using horizontal irradiance (GHI) as a direct proxy assumes near-optimal or low-angle mounting without site-specific shading losses beyond $PR$.
- **Configurable Performance Ratio (Default $PR = 0.80$):** Configured via `SOLAR_PERFORMANCE_RATIO` in `.env`. Approximates inverter conversion efficiency, DC/AC cable losses, high-temperature derating, and dust/soiling losses.
- **100% Annual Energy Target Assumption:** Sizing targets 100% of estimated annual household consumption (`kWh/year`); it does not establish how much solar electricity can be consumed directly during daylight hours (daytime share and bill comparison belong to a later phase).
- **Verified NASA POWER API Specification:**
  - **Documentation:** `https://power.larc.nasa.gov/docs/services/api/temporal/climatology/`
  - **Endpoint:** `https://power.larc.nasa.gov/api/temporal/climatology/point?parameters=ALLSKY_SFC_SW_DWN&community=RE&longitude=<LON>&latitude=<LAT>&format=JSON`
  - **Parameter:** `ALLSKY_SFC_SW_DWN` (*All Sky Surface Shortwave Downward Irradiance*, `RE` Renewable Energy community).
  - **Historical Period & Rationale:** **January 2001 – December 2025 (25-year climatology)** (`climatology_2001_2025` reported by NASA POWER API v2.10.2). A 25-year multi-decade climatology is used instead of a single recent year so typical monthly estimates are not skewed by one unusually cloudy monsoon or anomalous year.
  - **Units & Conversion Check:** Verified response unit is `kW-hr/m^2/day` (a **monthly mean daily value**, NOT a whole-month energy total). Its numerical value is used directly as equivalent peak-sun-hours per day and multiplied by calendar days in each month (`[31, 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31]`). If `MJ/m^2/day` were ever returned, it is divided by `3.6`; unrecognized units are rejected.
  - **Fill Value & Validation:** `header.fill_value` (`-999`), missing calendar months (`JAN`–`DEC`), or non-positive values (`<= 0`) are rejected before any division.
- **Unavailable Solar Data Handling:** If the NASA POWER API times out, returns an error, or provides invalid/missing data, Solaar Hisab checks the MySQL cache (`solar_radiation_cache`) for a previously cached valid response (clearly labeled as cached fallback data). If no cached data exists, Solaar Hisab preserves the user's assessment inputs and offers a retry—never displaying invented data as a live result.

---

## 6. Daytime Consumption, Energy Flows, and Bill Comparison

### 6.1 Energy Flow Partition (No Double-Counting)

For each calendar month $i$ with modeled demand $E_{\text{demand}, i}$ and solar generation $G_i$:

1. **Estimated Daytime Demand:**
   $$E_{\text{day}, i} = E_{\text{demand}, i} \times s_{\text{day}}$$

2. **Self-Consumed Solar Electricity ($E_{\text{self}, i}$):**
   Electricity used directly from solar MUST NOT exceed either generation or daytime demand:
   $$E_{\text{self}, i} = \min(G_i,\; E_{\text{day}, i})$$

3. **Grid Export ($E_{\text{export}, i}$):**
   Only surplus generation not self-consumed is exported:
   $$E_{\text{export}, i} = \max(0,\; G_i - E_{\text{self}, i}) = G_i - E_{\text{self}, i}$$

4. **Grid Import ($E_{\text{import}, i}$):**
   Remaining demand not met by direct solar is imported from the grid:
   $$E_{\text{import}, i} = \max(0,\; E_{\text{demand}, i} - E_{\text{self}, i}) = E_{\text{demand}, i} - E_{\text{self}, i}$$

**Conservation Identities (Invariant Check):**
- $E_{\text{self}, i} + E_{\text{export}, i} = G_i$ (zero double-counting of generated energy)
- $E_{\text{self}, i} + E_{\text{import}, i} = E_{\text{demand}, i}$ (all household demand is accounted for)

### 6.2 Post-Solar Bill Calculation

For each month $i$:

$$B_{\text{post}, i} = (E_{\text{import}, i} \times R_{\text{import}}) - (E_{\text{export}, i} \times R_{\text{export}}) + F_{\text{fixed}}$$

$$B_{\text{post, annual}} = \sum_{i=1}^{12} B_{\text{post}, i}$$

- **Important Boundary Case (Negative Net Energy Charge / Estimated Net Credit):** In months where $(E_{\text{export}, i} \times R_{\text{export}})$ exceeds $(E_{\text{import}, i} \times R_{\text{import}}) + F_{\text{fixed}}$, $B_{\text{post}, i}$ becomes negative. The difference is labeled **`Estimated net credit under the model`** (never presented as a guaranteed cash payout). Monthly net balances sum across the 12-month year ($B_{\text{post, annual}}$) so $B_{\text{base, annual}} - B_{\text{post, annual}} = S_{\text{annual}}$ stays consistent.
- **12-Month Consumption Profile (`build_twelve_month_consumption_profile`):** Observed months retain their entered `kWh` and `reported_bill_pkr`; any missing calendar months (when $< 12$ months were supplied) are filled using the arithmetic mean of entered months and clearly marked **Estimated** (matching Phase 2's annualized demand).
- **Simplified Flat-Rate & Daytime Overlap Notice:** This is a simplified flat-rate tariff model, and daytime overlap is estimated from monthly totals rather than hourly metering.
- **Reported vs. Modeled Baseline:** User-submitted bills remain visible as **Reported Bills**, while savings compare **Modeled Bill Before Solar** minus **Modeled Net Cost After Solar** on the same configured tariff basis.

---

## 7. Investment Cost, Annual Savings, ROI, and Payback

### 7.1 Cost Breakdown (Panel Cost vs. Installation Cost)

Panel cost and installation cost are tracked separately and summed into total upfront investment:

1. **Panel Cost:**
   $$C_{\text{panels}} = N_{\text{rec}} \times C_{\text{panel}}$$
   *(Uses the roof-validated **Recommended Installation** count $N_{\text{rec}} = \min(N_{\text{needed}}, N_{\text{fit}})$ from Section 4.)*

2. **Installation Cost (Explicit Basis: `PKR per installed kW`):**
   $$C_{\text{install}} = P_{\text{installed}} \times R_{\text{install}}$$
   *Basis Note:* $R_{\text{install}}$ represents balance-of-system and labor costs (inverter, mounting rails, DC/AC cabling, protection/earthing, and installation labor) scaled by **roof-validated installed capacity** ($P_{\text{installed}}$).

3. **Total Upfront Investment:**
   $$C_{\text{total}} = C_{\text{panels}} + C_{\text{install}}$$

### 7.2 Annual Savings, Simple ROI, and Simple Payback

1. **Annual Savings ($S_{\text{annual}}$):**
   $$S_{\text{annual}} = B_{\text{base, annual}} - B_{\text{post, annual}}$$

2. **Simple Annual ROI (`%`, 2 decimal places):**
   - If $N_{\text{rec}} = 0$ (no panels fit on roof): marked **Not applicable**.
   - Else if $C_{\text{total}} \le 0$: marked **Unavailable** (avoids division by zero).
   - Else:
     $$\text{ROI}_{\text{annual}} = \left(\frac{S_{\text{annual}}}{C_{\text{total}}}\right) \times 100 \quad [\%]$$

3. **Simple Payback Period (`years`, 2 decimal places):**
   - If $N_{\text{rec}} = 0$: marked **Not applicable**.
   - Else if $S_{\text{annual}} \le 0$: display **`No payback under these assumptions.`**
   - Else if $C_{\text{total}} \le 0$: `0.00 years (PKR 0 upfront investment)`.
   - Else:
     $$\text{Payback} = \frac{C_{\text{total}}}{S_{\text{annual}}} \quad [\text{years}]$$

4. **Phase 4 Worked Verification Fixture:** For `8` installed panels × `550 W` (`4.40 kW`), `PKR 20,000`/panel, `PKR 30,000/kW` install, `500 kWh`/mo consumption, `400 kWh`/mo generation, `60%` daytime use, `PKR 50/kWh` purchase, `PKR 10/kWh` export, `PKR 500/mo` fixed: `C_panels = PKR 160,000`, `C_install = PKR 132,000`, `C_total = PKR 292,000`, `solar_used = 300 kWh/mo`, `imports = 200 kWh/mo`, `exports = 100 kWh/mo`, `bill_before = PKR 25,500/mo`, `import_after = PKR 10,500/mo`, `export_credit = PKR 1,000/mo`, `net_after = PKR 9,500/mo`, `savings = PKR 16,000/mo` (`PKR 192,000/yr`), `ROI = 65.75%`, `Payback = 1.52 years`.

---

## 8. Illustrative Worked Example

> **Disclaimer:** Every price, tariff rate, consumption figure, and radiation value below is **purely illustrative** for verifying calculation logic. They do not represent actual Pakistani utility tariffs or verified NASA POWER outputs.

### 8.1 Inputs & Admin Defaults

- **Location:** Illustrative site (`31.5204° N, 74.3587° E`)
- **Submitted Consumption (3 months, $m = 3$):**
  - Month 1: `560 kWh`, Observed Bill = `PKR 28,000`
  - Month 2: `600 kWh`, Observed Bill = `PKR 30,000`
  - Month 3: `580 kWh`, Observed Bill = `PKR 29,000`
- **Daytime Consumption Share ($s_{\text{day}}$):** `0.40` (40%)
- **Roof Geometry:** $W_r = 10.00\text{ m}$, $H_r = 6.00\text{ m}$ (`60.00 m²`)
- **Obstruction $O_1$:** $x_1 = 0.00\text{ m}$, $y_1 = 0.00\text{ m}$, $w_1 = 3.00\text{ m}$, $h_1 = 2.00\text{ m}$
- **Admin Active Panel:** `550 W` ($L_p = 2.28\text{ m}$, $W_p = 1.13\text{ m}$), $C_{\text{panel}} = \text{PKR } 22,000$
- **Admin Rates & Costs:**
  - $R_{\text{import}} = \text{PKR } 45\text{ / kWh}$
  - $R_{\text{export}} = \text{PKR } 20\text{ / kWh}$
  - $F_{\text{fixed}} = \text{PKR } 1,000\text{ / month}$
  - $R_{\text{install}} = \text{PKR } 50,000\text{ / installed kW}$
  - $PR = 0.80$

### 8.2 Step 1 — Consumption & Observed vs. Modeled Baseline

- $\bar{E}_{\text{month}} = (560 + 600 + 580) / 3 = 580.00\text{ kWh/month}$
- $E_{\text{demand, annual}} = 580.00 \times 12 = 6,960.00\text{ kWh/year}$
- Average **Observed Bill (Submitted)**: $(28,000 + 30,000 + 29,000) / 3 = \text{PKR } 29,000\text{ / month}$ (`PKR 348,000 / year`)
- **Modeled Baseline (Pre-Solar) Bill** at configured rates:
  - Monthly: $(580.00 \times 45) + 1,000 = 26,100 + 1,000 = \text{PKR } 27,100\text{ / month}$
  - Annual: $27,100 \times 12 = \text{PKR } 325,200\text{ / year}$
- `is_single_month_estimate = False` ($m = 3 \ge 2$).

### 8.3 Step 2 — Specific Yield & Demand-Based Recommendation

Using illustrative monthly daily radiation values $H_i$:

| Month | $D_i$ | Illustrative $H_i$ (`kWh/m²/day`) | $H_i \times D_i$ (`kWh/m²`) | $G_i$ for `5.50 kW` (`kWh`) |
| :--- | :---: | :---: | :---: | :---: |
| Jan | 31 | 3.40 | 105.40 | 463.76 |
| Feb | 28 | 4.10 | 114.80 | 505.12 |
| Mar | 31 | 5.00 | 155.00 | 682.00 |
| Apr | 30 | 5.80 | 174.00 | 765.60 |
| May | 31 | 6.40 | 198.40 | 872.96 |
| Jun | 30 | 6.50 | 195.00 | 858.00 |
| Jul | 31 | 5.70 | 176.70 | 777.48 |
| Aug | 31 | 5.40 | 167.40 | 736.56 |
| Sep | 30 | 5.10 | 153.00 | 673.20 |
| Oct | 31 | 4.50 | 139.50 | 613.80 |
| Nov | 30 | 3.70 | 111.00 | 488.40 |
| Dec | 31 | 3.20 | 99.20 | 436.48 |
| **Annual Total** | **365** | — | **1,789.40** | **7,873.36** |

- $Y_{\text{spec}} = 1,789.40 \times 0.80 = 1,431.52\text{ kWh/kWp/year}$
- $P_{\text{raw}} = 6,960.00 / 1,431.52 = 4.86\text{ kW}$
- *Planning `0.50 kW` step preview vs. Phase 2+ code:* This Section 8 illustration rounds $P_{\text{raw}}$ up to `0.50 kW` increments ($P_{\text{target}} = \mathbf{5.00\text{ kW}}$ -> `10 panels` / `5.50 kW` below to illustrate a `5.50 kW` system). Under the **Implemented Phase 2+ Rule** (Section 2.2), full precision `4.86196... kW` passes directly to whole-panel sizing (`ceil(4,861.96 / 550) = 9 panels`, `4.95 kW`).

### 8.4 Step 3 — Panel Count & Actual Capacity

- $N_{\text{target}} = \lceil (5.00 \times 1000) / 550 \rceil = \lceil 9.09 \rceil = \mathbf{10\text{ panels}}$
- $P_{\text{actual}} = (10 \times 550) / 1000 = \mathbf{5.50\text{ kW}}$
- Monthly generation in table above uses $G_i = 5.50 \times H_i \times D_i \times 0.80 = 4.40 \times H_i \times D_i$, totaling **$7,873.36\text{ kWh/year}$**.
  - Seasonal breakdown: Winter $= 1,405.36\text{ kWh}$, Spring $= 1,447.60\text{ kWh}$, Summer/Monsoon $= 3,918.20\text{ kWh}$, Autumn $= 1,102.20\text{ kWh}$.

### 8.5 Step 4 — Roof Fit Check

- **Portrait ($c_w = 1.13\text{ m}, c_h = 2.28\text{ m}$):**
  - Grid: $C = \lfloor 10.00 / 1.13 \rfloor = 8$, $R = \lfloor 6.00 / 2.28 \rfloor = 2$ (16 gross cells).
  - Obstruction $[0, 3.00] \times [0, 2.00]$ overlaps Row 0 ($y \in [0, 2.28]$) in Columns 0, 1, 2 ($x \in [0, 3.39]$) = 3 blocked cells. Row 1 starts at $y = 2.28 > 2.00$ (0 blocked).
  - $N_{\text{portrait}} = 16 - 3 = 13\text{ panels}$.
- **Landscape ($c_w = 2.28\text{ m}, c_h = 1.13\text{ m}$):**
  - Grid: $C = \lfloor 10.00 / 2.28 \rfloor = 4$, $R = \lfloor 6.00 / 1.13 \rfloor = 5$ (20 gross cells).
  - Obstruction $[0, 3.00] \times [0, 2.00]$ overlaps Columns 0, 1 ($x \in [0, 4.56]$) and Rows 0, 1 ($y \in [0, 2.26]$) = $2 \times 2 = 4$ blocked cells.
  - $N_{\text{landscape}} = 20 - 4 = \mathbf{16\text{ panels}}$.
- **Result:** Best layout is **Landscape** with $N_{\text{fit, best}} = 16\text{ panels}$ ($P_{\text{achievable}} = 8.80\text{ kW}$). Since $16 \ge 10$, the `5.00 kW` target (`10 panels`) **fits** with `0` shortfall.
- *(Comparison preview: For the `10.00 kW` tier in **System Comparison**, $N_{\text{target}} = \lceil 10000 / 550 \rceil = 19\text{ panels}$ (`10.45 kW` actual), which exceeds $16\text{ panels}$, producing a **shortfall of 3 panels** (`1.65 kW`) and achievable capacity of `8.80 kW`.)*

### 8.6 Step 5 — Energy Flow & Bill Comparison (`5.50 kW` Actual)

- Modeled monthly demand: $E_{\text{demand}, i} = 580.00\text{ kWh}$
- Daytime demand ($40\%$): $E_{\text{day}, i} = 580.00 \times 0.40 = 232.00\text{ kWh/month}$
- Because every month's generation $G_i \ge 436.48\text{ kWh} > 232.00\text{ kWh}$:
  - Monthly self-consumed: $E_{\text{self}, i} = 232.00\text{ kWh}$ (`2,784.00 kWh/year`)
  - Monthly grid import: $E_{\text{import}, i} = 580.00 - 232.00 = 348.00\text{ kWh}$ (`4,176.00 kWh/year`)
  - Annual grid export: $E_{\text{export, annual}} = 7,873.36 - 2,784.00 = 5,089.36\text{ kWh/year}$
- **Modeled Post-Solar Annual Bill:**
  - Import charges: $4,176.00 \times 45 = \text{PKR } 187,920.00$
  - Export credits: $5,089.36 \times 20 = \text{PKR } 101,787.20$
  - Fixed charges: $12 \times 1,000 = \text{PKR } 12,000.00$
  - Net Annual Post-Solar Bill: $187,920.00 - 101,787.20 + 12,000.00 = \mathbf{\text{PKR } 98,132.80}$ (displays as **`PKR 98,133 / year`**, avg **`PKR 8,178 / month`**)

### 8.7 Step 6 — Investment, Savings, ROI, and Payback

- **Panel Cost:** $10 \times 22,000 = \mathbf{\text{PKR } 220,000}$
- **Installation Cost:** $5.50 \times 50,000 = \mathbf{\text{PKR } 275,000}$
- **Total Upfront Investment:** $220,000 + 275,000 = \mathbf{\text{PKR } 495,000}$
- **Annual Savings:** $325,200.00 - 98,132.80 = \mathbf{\text{PKR } 227,067.20}$ (displays as **`PKR 227,067 / year`**)
- **Simple Annual ROI:** $(227,067.20 / 495,000) \times 100 = \mathbf{45.9\%}$
- **Simple Payback Period:** $495,000 / 227,067.20 = \mathbf{2.18\text{ years}}$
