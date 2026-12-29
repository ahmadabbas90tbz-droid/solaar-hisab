<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';
require_once dirname(__DIR__) . '/src/solar_assessment_calculator.php';
require_once dirname(__DIR__) . '/views/layout.php';

$adminUser = current_admin($pdo);
$ratesState = get_system_rates($pdo);
$perfRatio = bcadd((string) ($config['solar']['performance_ratio'] ?? '0.80'), '0', 2);

render_layout_start('How It Works — Solaar Hisab', false, $adminUser);
?>
<div class="row justify-content-center">
  <div class="col-lg-10">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
      <div>
        <span class="badge text-bg-success mb-2">Methodology, Assumptions &amp; Scope</span>
        <h1 class="h2 fw-bold mb-1">How Solaar Hisab Works</h1>
        <p class="text-secondary mb-0">
          Plain-language guide to how Solaar Hisab sizes a rooftop solar system, checks roof space,
          models monthly generation from NASA POWER data, and estimates savings and payback in Pakistan.
        </p>
      </div>
      <div class="d-flex flex-wrap gap-2 flex-shrink-0">
        <a href="<?= e(app_url('/solar-planner.php?mode=known')) ?>" class="btn btn-success text-nowrap">
          Calculate My Panels
        </a>
        <a href="<?= e(app_url('/solar-planner.php?mode=choose')) ?>" class="btn btn-outline-success text-nowrap">
          Help Me Choose a System Size
        </a>
      </div>
    </div>

    <div class="row g-4 mb-4">
      <div class="col-md-6">
        <div class="card border-0 shadow-sm h-100">
          <div class="card-header bg-white fw-semibold py-3">
            1. Electricity Baseline &amp; Demand Target
          </div>
          <div class="card-body p-4 small text-secondary">
            <ul class="mb-0 d-flex flex-column gap-2">
              <li>
                <strong>1–12 Distinct Billing Months:</strong> Consumption is entered in <code>kWh</code> and observed
                bills in <code>PKR</code> within a single 12-month window so seasonal months from different years are
                never double-counted.
              </li>
              <li>
                <strong>Annual Demand Calculation:</strong> If 12 months are entered, annual consumption is their exact
                sum. If 1–11 months are entered, missing calendar months are filled using the arithmetic mean of
                entered months (and single-month submissions trigger an explicit seasonal extrapolation warning).
              </li>
              <li>
                <strong>Demand-Based Sizing (100% Energy Target):</strong> Required system capacity is estimated as
                <code>Annual Demand (kWh/yr) &divide; Specific Annual Yield (kWh/kW/yr)</code>.
              </li>
            </ul>
          </div>
        </div>
      </div>

      <div class="col-md-6">
        <div class="card border-0 shadow-sm h-100">
          <div class="card-header bg-white fw-semibold py-3">
            2. Whole-Panel Rounding &amp; 2D Roof Fit
          </div>
          <div class="card-body p-4 small text-secondary">
            <ul class="mb-0 d-flex flex-column gap-2">
              <li>
                <strong>Target kW vs. Installed kW:</strong> Any target capacity is converted to whole panels by rounding
                up (<code>ceil((Target kW &times; 1000) / Panel Wattage W)</code>). All downstream generation, panel cost,
                and installation costs use <strong>Actual Installed kW</strong>.
              </li>
              <li>
                <strong>2D Rectangular Roof Layout:</strong> Using the top-left corner <code>(0, 0)</code> as origin and
                <code>0.001 m</code> precision, Solaar Hisab evaluates uniform grids in Portrait and Landscape
                around rectangular obstructions (such as water tanks or stairwells), breaking ties in favor of Portrait.
              </li>
              <li>
                <strong>Roof-Constrained Cap:</strong> If fewer panels fit than your electricity demand needs, the
                recommended installation is capped at what fits on your roof (<code>min(panels needed, roof capacity)</code>).
              </li>
            </ul>
          </div>
        </div>
      </div>

      <div class="col-md-6">
        <div class="card border-0 shadow-sm h-100">
          <div class="card-header bg-white fw-semibold py-3">
            3. NASA POWER Solar Data &amp; Seasonal Yield
          </div>
          <div class="card-body p-4 small text-secondary">
            <ul class="mb-0 d-flex flex-column gap-2">
              <li>
                <strong>Historical Satellite Data:</strong> Uses NASA POWER Climatology parameter
                <code>ALLSKY_SFC_SW_DWN</code> covering <strong>January 2001 – December 2025 (25-year climatology)</strong>
                for your chosen Pakistani city's coordinates.
              </li>
              <li>
                <strong>Daily Averages vs. Monthly Totals:</strong> NASA returns monthly mean <em>daily</em> solar
                radiation (<code>kWh/m&sup2;/day</code>). Each month's generation multiplies that daily average by the
                calendar days in that month (<code>28–31</code>, totaling <code>365 days</code>), installed capacity (<code>kW</code>),
                and configured <strong>Performance Ratio (PR = <?= e($perfRatio) ?>)</strong> to account for inverter, wiring,
                heat, and dust losses.
              </li>
              <li>
                <strong>4 Meteorological Seasons:</strong> Monthly outputs are grouped into Winter (Dec–Feb), Spring
                (Mar–Apr), Summer / Monsoon (May–Sep), and Autumn (Oct–Nov).
              </li>
              <li>
                <strong>Failure Resilience:</strong> Validated responses are cached in MySQL. If NASA POWER is
                unreachable without cached data, Solaar Hisab preserves your inputs and offers a retry rather than
                inventing placeholder irradiance figures.
              </li>
            </ul>
          </div>
        </div>
      </div>

      <div class="col-md-6">
        <div class="card border-0 shadow-sm h-100">
          <div class="card-header bg-white fw-semibold py-3">
            4. Daytime Share, Bills, ROI &amp; System Comparison
          </div>
          <div class="card-body p-4 small text-secondary">
            <ul class="mb-0 d-flex flex-column gap-2">
              <li>
                <strong>Zero Double-Counting Energy Flows:</strong> Self-consumed solar is capped at
                <code>min(Monthly Generation, Monthly Consumption &times; Daytime Use %)</code>. Remaining generation is
                modeled as grid export, and remaining demand is grid import.
              </li>
              <li>
                <strong>Reported vs. Modeled Bills:</strong> Your entered utility bills stay labeled as <strong>Reported Bills</strong>.
                Estimated savings compare <strong>Modeled Bill Before Solar</strong> against <strong>Modeled Net Cost After Solar</strong>
                using the same admin-configured flat purchase rate, export rate, and fixed monthly charge.
              </li>
              <li>
                <strong>Investment &amp; Payback:</strong> Combines panel hardware cost and installation charge
                (<code>PKR per installed kW</code>). Simple annual ROI is <code>(Annual Savings &divide; Investment) &times; 100</code>,
                and Simple Payback is <code>Investment &divide; Annual Savings</code> (or &ldquo;No payback under these assumptions.&rdquo;
                if savings &le; 0).
              </li>
              <li>
                <strong>Session-Isolated What-If Comparison:</strong> Compare <code>5</code>, <code>7</code>, and <code>10 kW</code>
                options on your roof and adjust daytime use, panel price, or export rate strictly within your own browser session.
              </li>
            </ul>
          </div>
        </div>
      </div>
    </div>

    <div class="card border-0 shadow-sm mb-4">
      <div class="card-header bg-white fw-semibold py-3">
        5. Active System Defaults &amp; Key Limitations
      </div>
      <div class="card-body p-4 small text-secondary">
        <?php if ($ratesState['complete']): ?>
          <?php $r = $ratesState['rates']; ?>
          <p class="mb-3">
            <strong>Currently Configured Admin Rates:</strong>
            Purchase Rate <strong><?= e(format_pkr($r['purchase_rate_pkr'])) ?>/kWh</strong> &bull;
            Export Rate <strong><?= e(format_pkr($r['export_rate_pkr'])) ?>/kWh</strong> &bull;
            Fixed Monthly Charge <strong><?= e(format_pkr($r['fixed_monthly_charge_pkr'])) ?>/month</strong> &bull;
            Installation Charge <strong><?= e(format_pkr($r['install_cost_per_kw_pkr'])) ?>/kW</strong> &bull;
            Performance Ratio <strong><?= e($perfRatio) ?></strong>.
          </p>
        <?php else: ?>
          <p class="text-warning-emphasis mb-3">
            <strong>Admin Tariff Note:</strong> Some tariff/installation settings are not yet configured by an administrator
            (missing: <?= e(implode(', ', $ratesState['missing'])) ?>). Sizing and roof-fit remain available immediately.
          </p>
        <?php endif; ?>

        <div class="alert alert-light border mb-0" role="note">
          <strong>Decision-Support Disclaimer:</strong> Solaar Hisab provides preliminary sizing and financial estimates
          using multi-year horizontal solar radiation (<code>ALLSKY_SFC_SW_DWN</code>), a zero-setback uniform geometric roof grid
          (<code>0.000 m</code> panel spacing/clearance), and a simplified flat-rate tariff without progressive DISCO slabs, taxes,
          fuel adjustments, battery storage, or net-metering eligibility rules. Always obtain a site inspection for parapet
          margins, shading, roof structure, and NEPRA/DISCO net-metering approval before installation.
        </div>
      </div>
    </div>

    <div class="d-flex flex-wrap justify-content-between gap-2">
      <a href="<?= e(app_url('/index.php')) ?>" class="btn btn-outline-secondary">Back to Home</a>
      <div class="d-flex flex-wrap gap-2">
        <a href="<?= e(app_url('/solar-planner.php?mode=known')) ?>" class="btn btn-outline-success">Calculate My Panels</a>
        <a href="<?= e(app_url('/solar-planner.php?mode=choose')) ?>" class="btn btn-success">Help Me Choose a System Size</a>
      </div>
    </div>
  </div>
</div>
<?php
render_layout_end();
