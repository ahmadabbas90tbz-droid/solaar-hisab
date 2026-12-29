<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';
require_once dirname(__DIR__) . '/src/solar_planner_handler.php';
require_once dirname(__DIR__) . '/views/layout.php';

$adminUser = current_admin($pdo);
$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));

if ($method === 'POST') {
    require_valid_csrf();
    if (($_POST['planner_action'] ?? '') === 'reset_planner') {
        unset($_SESSION['solar_planner']);
        set_flash('info', 'Solar Planner inputs and results have been cleared.');
        redirect_to('/solar-planner.php');
    }
}

$plannerOut = handle_solar_planner_request(
    $pdo,
    $method,
    $_GET,
    $_POST,
    $config['solar'] ?? [],
    $_SESSION['solar_planner']
);

if ($plannerOut['redirectHash'] !== null) {
    redirect_to('/solar-planner.php#' . $plannerOut['redirectHash']);
}

$state = $plannerOut['state'];
$activePanels = $plannerOut['activePanels'];
$hasActivePanels = $plannerOut['hasActivePanels'];
$cities = $plannerOut['cities'];
$ratesState = $plannerOut['ratesState'];
$errors = $plannerOut['errors'];
$solarError = $plannerOut['solarError'];
$scenarioFormValues = $plannerOut['scenarioFormValues'];

$mode = $state['mode'];
$step1Done = (bool) $state['step1_completed'];
$roofExpanded = (bool) $state['roof_expanded'];
$roofChecked = (bool) $state['roof_checked'];
$finExpanded = (bool) $state['financial_expanded'];
$finDone = (bool) $state['financial_completed'];
$hasMonthsAlready = is_array($state['billing_entries']) && $state['billing_entries'] !== [];
$hasCityAlready = is_array($state['city']);

render_layout_start('Solar Planner — Solaar Hisab', false, $adminUser, ['activePage' => 'planner']);
?>
<div class="row justify-content-center">
  <div class="col-lg-11">
    <!-- Title + Stepper -->
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-3 d-print-none">
      <div>
        <h1 class="h2 fw-bold mb-1">Guided Solar Planner</h1>
        <p class="text-secondary mb-0">
          Get instant whole-panel counts first, then optionally check roof fit, financial payback, and 5/7/10 kW comparisons.
        </p>
      </div>
      <?php if ($step1Done): ?>
        <form method="post" action="<?= e(app_url('/solar-planner.php')) ?>" class="m-0">
          <?= csrf_field() ?>
          <input type="hidden" name="planner_action" value="reset_planner">
          <button type="submit" class="btn btn-outline-secondary btn-sm">Start Fresh Assessment</button>
        </form>
      <?php endif; ?>
    </div>

    <!-- Mobile & Desktop Clear Step Progress -->
    <div class="sh-planner-stepper mb-4 d-print-none" aria-label="Planner progress">
      <a href="#step-1" class="text-decoration-none sh-planner-step <?= !$step1Done ? 'is-active' : 'is-done' ?>">
        <span>Step 1: System Size</span>
      </a>
      <a href="#your-result" class="text-decoration-none sh-planner-step <?= $step1Done && !$roofExpanded && !$finExpanded ? 'is-active' : ($step1Done ? 'is-done' : '') ?>">
        <span>Step 2: Panel Options &amp; Result</span>
      </a>
      <span class="sh-planner-step <?= $roofChecked ? 'is-done' : ($roofExpanded ? 'is-active' : '') ?>">
        <span>Optional: Roof Fit</span>
      </span>
      <span class="sh-planner-step <?= $finDone ? 'is-done' : ($finExpanded ? 'is-active' : '') ?>">
        <span>Optional: Savings &amp; Compare</span>
      </span>
    </div>

    <?php if (!$hasActivePanels): ?>
      <div class="alert alert-warning shadow-sm mb-4" role="alert">
        <strong>Warning &mdash; No Active Solar Panels Available:</strong>
        No active solar panels are currently available in the catalog, so calculations are temporarily unavailable.
      </div>
    <?php endif; ?>

    <?php if ($solarError !== null): ?>
      <div class="alert alert-danger shadow-sm mb-4" role="alert">
        <strong>Error &mdash; Solar Radiation Data Temporarily Unavailable:</strong>
        <?= e($solarError) ?> Your entered inputs have been preserved so you can retry without retyping, or switch to
        <strong>I know my target kW</strong> above for instant panel counts without solar data.
      </div>
    <?php endif; ?>

    <!-- STEP 1: CHOOSE A SYSTEM SIZE -->
    <section id="step-1" class="card border-0 shadow-sm mb-4 d-print-none" aria-labelledby="step1-heading">
      <div class="card-header bg-white py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
        <h2 id="step1-heading" class="h5 fw-bold mb-0">Step 1 &mdash; Do you know the system size you need?</h2>
        <span class="badge text-bg-gold">Start Here</span>
      </div>
      <div class="card-body p-4">
        <div class="row g-3 mb-4" role="tablist" aria-label="Sizing starting paths">
          <div class="col-md-6">
            <button
              type="button"
              id="tab-btn-known"
              class="w-100 text-start p-3 rounded border <?= $mode === 'known' ? 'border-primary bg-light shadow-sm' : 'bg-white' ?>"
              data-planner-mode="known"
              aria-pressed="<?= $mode === 'known' ? 'true' : 'false' ?>"
            >
              <div class="fw-bold" style="color: var(--sh-navy);">I know my target kW</div>
              <div class="small text-secondary mt-1">
                Choose 5 kW, 7 kW, 10 kW, or a custom target for instant panel counts &mdash; no bills, city, roof, or NASA data needed.
              </div>
            </button>
          </div>
          <div class="col-md-6">
            <button
              type="button"
              id="tab-btn-choose"
              class="w-100 text-start p-3 rounded border <?= $mode === 'choose' ? 'border-primary bg-light shadow-sm' : 'bg-white' ?>"
              data-planner-mode="choose"
              aria-pressed="<?= $mode === 'choose' ? 'true' : 'false' ?>"
            >
              <div class="fw-bold" style="color: var(--sh-navy);">Help me choose</div>
              <div class="small text-secondary mt-1">
                Enter your Pakistani city and monthly consumption (kWh) to estimate a recommended capacity using NASA POWER solar data.
              </div>
            </button>
          </div>
        </div>

        <!-- PATH A: I know my target kW -->
        <div id="panel-known-kw" class="<?= $mode === 'known' ? '' : 'd-none' ?>">
          <form method="post" action="<?= e(app_url('/solar-planner.php')) ?>" novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="planner_action" value="calculate_known">

            <?php if (isset($errors['known']['catalog'])): ?>
              <div class="alert alert-danger small"><?= e($errors['known']['catalog']) ?></div>
            <?php endif; ?>

            <fieldset class="mb-3">
              <legend class="form-label fw-semibold fs-6 mb-2">Select Target System Size (kW)</legend>
              <div class="row g-2 align-items-center">
                <?php foreach (PLANNER_PRESET_TARGETS_KW as $preset): ?>
                  <div class="col-6 col-sm-3">
                    <input
                      type="radio"
                      class="btn-check"
                      name="target_kw_choice"
                      id="target_kw_<?= e($preset) ?>"
                      value="<?= e($preset) ?>"
                      <?= $state['target_kw_choice'] === $preset ? 'checked' : '' ?>
                      <?= !$hasActivePanels ? 'disabled' : '' ?>
                    >
                    <label class="btn btn-outline-primary w-100 py-2 fw-semibold" for="target_kw_<?= e($preset) ?>">
                      <?= e($preset) ?> kW
                    </label>
                  </div>
                <?php endforeach; ?>
                <div class="col-6 col-sm-3">
                  <input
                    type="radio"
                    class="btn-check"
                    name="target_kw_choice"
                    id="target_kw_custom"
                    value="custom"
                    <?= $state['target_kw_choice'] === 'custom' ? 'checked' : '' ?>
                    <?= !$hasActivePanels ? 'disabled' : '' ?>
                  >
                  <label class="btn btn-outline-primary w-100 py-2 fw-semibold" for="target_kw_custom">
                    Custom kW
                  </label>
                </div>
              </div>
            </fieldset>

            <div class="row g-3 align-items-end mb-4">
              <div class="col-sm-6 col-md-4">
                <label for="custom_target_kw" class="form-label small fw-semibold">Custom Target Capacity (kW)</label>
                <input
                  type="number"
                  min="0.01"
                  max="500"
                  step="0.01"
                  id="custom_target_kw"
                  name="custom_target_kw"
                  class="form-control <?= isset($errors['known']['custom_target_kw']) ? 'is-invalid' : '' ?>"
                  placeholder="e.g. 6.5"
                  value="<?= e($state['custom_target_kw']) ?>"
                  <?= !$hasActivePanels ? 'disabled' : '' ?>
                >
                <div class="form-text">Used when &ldquo;Custom kW&rdquo; is selected.</div>
                <?php if (isset($errors['known']['custom_target_kw'])): ?>
                  <div class="invalid-feedback d-block"><?= e($errors['known']['custom_target_kw']) ?></div>
                <?php endif; ?>
              </div>
              <div class="col-sm-6 col-md-8">
                <button type="submit" class="btn btn-sh-gold btn-lg px-4" <?= !$hasActivePanels ? 'disabled' : '' ?>>
                  Show Panel Counts
                </button>
              </div>
            </div>
            <?php if (isset($errors['known']['target_kw_choice'])): ?>
              <div class="text-danger small"><?= e($errors['known']['target_kw_choice']) ?></div>
            <?php endif; ?>
          </form>
        </div>

        <!-- PATH B: Help me choose -->
        <div id="panel-choose-size" class="<?= $mode === 'choose' ? '' : 'd-none' ?>">
          <form method="post" action="<?= e(app_url('/solar-planner.php')) ?>" novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="planner_action" value="calculate_choose">

            <?php if (isset($errors['choose']['catalog'])): ?>
              <div class="alert alert-danger small"><?= e($errors['choose']['catalog']) ?></div>
            <?php endif; ?>

            <div class="row g-3 mb-4">
              <div class="col-md-6">
                <label for="choose_city" class="form-label fw-semibold">Pakistani City</label>
                <select
                  id="choose_city"
                  name="city"
                  class="form-select <?= isset($errors['choose']['city']) ? 'is-invalid' : '' ?>"
                  <?= !$hasActivePanels ? 'disabled' : '' ?>
                  required
                >
                  <option value="">-- Select your city --</option>
                  <?php foreach ($cities as $cKey => $city): ?>
                    <option value="<?= e($cKey) ?>" <?= $state['city_key'] === $cKey ? 'selected' : '' ?>>
                      <?= e($city['name']) ?>, <?= e($city['region']) ?>
                    </option>
                  <?php endforeach; ?>
                </select>
                <div class="form-text">Uses NASA POWER historical solar radiation data for your city coordinates.</div>
                <?php if (isset($errors['choose']['city'])): ?>
                  <div class="invalid-feedback d-block"><?= e($errors['choose']['city']) ?></div>
                <?php endif; ?>
              </div>
            </div>

            <div class="border rounded p-3 bg-light mb-3">
              <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2 mb-3">
                <div>
                  <span class="fw-semibold" style="color: var(--sh-navy);">Monthly Electricity Consumption (1&ndash;12 Distinct Months)</span>
                  <div class="small text-secondary">Enter 1 to 12 months within a single 12-month window in kWh.</div>
                </div>
                <button
                  type="button"
                  id="choose-add-month-btn"
                  class="btn btn-outline-primary btn-sm"
                  <?= !$hasActivePanels ? 'disabled' : '' ?>
                >
                  + Add Billing Month
                </button>
              </div>

              <?php if (isset($errors['choose']['months'])): ?>
                <div class="alert alert-danger small py-2"><?= e($errors['choose']['months']) ?></div>
              <?php endif; ?>

              <div id="choose-billing-rows" class="d-flex flex-column gap-2">
                <?php foreach ($state['months_rows'] as $idx => $mRow): ?>
                  <?php $rErr = $errors['choose_rows'][$idx] ?? []; ?>
                  <div class="choose-billing-row border rounded p-2 bg-white">
                    <div class="row g-2 align-items-end">
                      <div class="col-6 col-md-4">
                        <label for="choose_month_<?= (int) $idx ?>_m" class="form-label small fw-semibold mb-1">Month</label>
                        <select
                          id="choose_month_<?= (int) $idx ?>_m"
                          name="months[<?= (int) $idx ?>][month]"
                          class="form-select form-select-sm <?= (isset($rErr['month']) || isset($rErr['duplicate'])) ? 'is-invalid' : '' ?>"
                          <?= !$hasActivePanels ? 'disabled' : '' ?>
                        >
                          <?php foreach (CALENDAR_MONTH_NAMES as $mNum => $mName): ?>
                            <option value="<?= $mNum ?>" <?= ((string) $mNum === (string) $mRow['month']) ? 'selected' : '' ?>>
                              <?= e($mName) ?>
                            </option>
                          <?php endforeach; ?>
                        </select>
                      </div>
                      <div class="col-6 col-md-3">
                        <label for="choose_month_<?= (int) $idx ?>_y" class="form-label small fw-semibold mb-1">Year</label>
                        <input
                          id="choose_month_<?= (int) $idx ?>_y"
                          type="number"
                          min="2000"
                          max="2100"
                          name="months[<?= (int) $idx ?>][year]"
                          class="form-control form-control-sm <?= (isset($rErr['year']) || isset($rErr['duplicate'])) ? 'is-invalid' : '' ?>"
                          value="<?= e($mRow['year']) ?>"
                          <?= !$hasActivePanels ? 'disabled' : '' ?>
                          required
                        >
                      </div>
                      <div class="col-9 col-md-4">
                        <label for="choose_month_<?= (int) $idx ?>_kwh" class="form-label small fw-semibold mb-1">Consumption (kWh)</label>
                        <input
                          id="choose_month_<?= (int) $idx ?>_kwh"
                          type="number"
                          min="0"
                          step="0.01"
                          name="months[<?= (int) $idx ?>][kwh]"
                          class="form-control form-control-sm <?= isset($rErr['kwh']) ? 'is-invalid' : '' ?>"
                          placeholder="e.g. 600"
                          value="<?= e($mRow['kwh']) ?>"
                          <?= !$hasActivePanels ? 'disabled' : '' ?>
                          required
                        >
                      </div>
                      <div class="col-3 col-md-1">
                        <button
                          type="button"
                          class="btn btn-outline-danger btn-sm w-100 remove-choose-month-btn"
                          title="Remove month"
                          <?= !$hasActivePanels ? 'disabled' : '' ?>
                        >&times;</button>
                      </div>
                    </div>
                    <?php if ($rErr !== []): ?>
                      <div class="text-danger small mt-1"><?= e(implode(' ', array_values($rErr))) ?></div>
                    <?php endif; ?>
                  </div>
                <?php endforeach; ?>
              </div>
            </div>

            <div class="d-flex flex-wrap gap-2">
              <?php if ($solarError !== null): ?>
                <button type="submit" name="retry_solar" value="1" class="btn btn-warning px-4" <?= !$hasActivePanels ? 'disabled' : '' ?>>
                  Retry Solar Data
                </button>
              <?php endif; ?>
              <button type="submit" class="btn btn-sh-gold btn-lg px-4" <?= !$hasActivePanels ? 'disabled' : '' ?>>
                Recommend System Size &amp; Panels
              </button>
            </div>
          </form>
        </div>
      </div>
    </section>

    <!-- STEP 2 & UNIFIED PRINTABLE RESULT -->
    <?php if ($step1Done): ?>
      <section id="your-result" class="card border-success shadow-sm mb-4" aria-labelledby="your-result-heading">
        <div class="card-header bg-success py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
          <div>
            <h2 id="your-result-heading" class="h4 fw-bold mb-0 text-white">Your Result</h2>
            <div class="small" style="color: var(--sh-silver);">
              Target Capacity: <strong style="color: var(--sh-gold);"><?= e($state['target_kw_display']) ?> kW</strong>
              <?php if (is_array($state['city'])): ?>
                &bull; <?= e($state['city']['name']) ?>, <?= e($state['city']['region']) ?>
              <?php endif; ?>
              <?php if ($roofChecked && is_array($state['roof_layout'])): ?>
                &bull; Roof-Validated: <strong style="color: var(--sh-gold);"><?= e($state['roof_layout']['recommended_panels']) ?> panels (<?= e($state['roof_layout']['installed_capacity_kw']) ?> kW)</strong>
              <?php endif; ?>
            </div>
          </div>
          <button type="button" class="btn btn-sh-gold btn-sm d-print-none" onclick="window.print()">
            Print / Save as PDF
          </button>
        </div>

        <div class="card-body p-4">
          <?php if (is_array($state['recommendation_summary'])): ?>
            <?php $rec = $state['recommendation_summary']; ?>
            <div class="alert alert-info mb-4" role="note">
              <?php if ($rec['has_positive_demand']): ?>
                <strong>Recommended Capacity &mdash; <?= e($rec['demand_target_kw']) ?> kW:</strong>
                Based on your <?= e($rec['month_count']) ?> entered billing month<?= $rec['month_count'] > 1 ? 's' : '' ?>
                (estimated annual demand <strong><?= e(format_kwh($rec['annual_consumption_kwh'])) ?> kWh/year</strong>
                <?php if ($rec['is_extrapolated']): ?>
                  using mean <strong><?= e(format_kwh($rec['average_monthly_kwh'])) ?> kWh/month &times; 12</strong>, assuming entered months represent the full year
                <?php endif; ?>)
                and <strong><?= e($state['city']['name']) ?></strong>'s NASA POWER specific annual yield of
                <strong><?= e(format_kwh($rec['annual_yield_per_kw'])) ?> kWh/kW/year</strong>
                (PR <?= e($rec['performance_ratio']) ?>), Solaar Hisab recommends a demand-based target of
                <strong><?= e($rec['demand_target_kw']) ?> kW</strong>.
              <?php else: ?>
                <strong>No Positive Demand Target:</strong>
                Your entered electricity consumption totals <strong>0 kWh</strong>, giving no positive demand-based target capacity.
              <?php endif; ?>

              <?php if (is_array($state['solar_data']) && ($state['solar_data']['source_status'] ?? '') === 'cached_fallback'): ?>
                <div class="mt-2 small">
                  <strong>Cached Solar Notice:</strong> Live NASA POWER API was unreachable; cached values fetched on
                  <?= e($state['solar_data']['fetched_at'] ?? 'earlier date') ?> were used.
                </div>
              <?php endif; ?>
            </div>
          <?php endif; ?>

          <!-- Step 2 Table: Panel Options Comparison -->
          <h3 class="h5 fw-bold mb-2">Step 2 &mdash; Panel Options for <?= e($state['target_kw_display']) ?> kW Target</h3>
          <p class="small text-secondary mb-3">
            Target capacity is treated as the minimum system capacity to reach using whole panels.
          </p>

          <?php if ($state['panel_options'] !== []): ?>
            <div class="table-responsive mb-3">
              <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                  <tr>
                    <th>Panel Model</th>
                    <th class="text-end">Panel Wattage</th>
                    <th class="text-end">Panels Needed</th>
                    <th class="text-end">Actual Installed Capacity</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($state['panel_options'] as $opt): ?>
                    <?php $isSel = ((string) $opt['panel_id'] === (string) $state['selected_panel_id']); ?>
                    <tr class="<?= $isSel && ($roofChecked || $finDone) ? 'table-active' : '' ?>">
                      <td class="fw-semibold">
                        <?= e($opt['model_name']) ?>
                        <?php if ($isSel && ($roofChecked || $finDone)): ?>
                          <span class="badge text-bg-gold ms-1">Selected below</span>
                        <?php endif; ?>
                      </td>
                      <td class="text-end"><?= e($opt['wattage_w']) ?> W</td>
                      <td class="text-end fw-bold"><?= e($opt['panel_count']) ?> panels</td>
                      <td class="text-end fw-bold" style="color: var(--sh-pv-blue);"><?= e($opt['actual_capacity_kw']) ?> kW</td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
            <p class="small text-secondary mb-0 d-print-none">
              You have everything needed if you only wanted panel counts &mdash; use <strong>Print / Save as PDF</strong> above or explore optional checks below.
            </p>
          <?php else: ?>
            <div class="alert alert-warning mb-0">
              No panel options can be calculated right now (target must exceed 0 kW and at least one active panel must exist).
            </div>
          <?php endif; ?>

          <?php if (is_array($state['generation_summary']) && !$roofChecked && !$finDone && (float) $state['generation_summary']['expected_annual_generation_kwh'] > 0): ?>
            <?php $genSum = $state['generation_summary']; ?>
            <hr class="my-4">
            <h3 class="h6 fw-bold mb-2">
              Estimated Generation for Selected Panel (<?= e($state['selected_panel']['model_name'] ?? '') ?>, <?= e($genSum['installed_capacity_kw']) ?> kW)
            </h3>
            <p class="small text-secondary mb-3">
              Expected annual output: <strong><?= e(format_kwh($genSum['expected_annual_generation_kwh'])) ?> kWh/year</strong>
              &bull; Source: <strong><?= e($state['solar_data']['source_name'] ?? 'NASA POWER') ?></strong> (<?= e($state['solar_data']['historical_period'] ?? '') ?>).
            </p>
            <div class="row g-2">
              <?php foreach ($genSum['seasons'] as $season): ?>
                <div class="col-6 col-md-3">
                  <div class="p-2 bg-light rounded border">
                    <div class="small fw-semibold"><?= e($season['label']) ?> <span class="text-secondary">(<?= e($season['months_label']) ?>)</span></div>
                    <div class="fw-bold" style="color: var(--sh-pv-blue);"><?= e(format_kwh($season['generation_kwh'])) ?> kWh</div>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>

          <!-- EXTENDED SECTION A: MULTI-ROOF ALLOCATION, 2D PLANS & MY ROOF IN 3D INSIDE YOUR RESULT -->
          <?php if ($roofChecked && is_array($state['roof_layout'])): ?>
            <?php
            $layout = $state['roof_layout'];
            $areas = $layout['areas'] ?? [];
            $roofPanel = $state['selected_panel'];
            $sceneJson = is_array($state['roof_3d_scene'] ?? null)
                ? json_encode($state['roof_3d_scene'], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP)
                : '{}';
            ?>
            <hr class="my-4">
            <div id="roof-result">
              <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <div>
                  <h3 class="h5 fw-bold mb-0">My Roof Fit &amp; 3D Preview</h3>
                  <div class="small text-secondary">
                    Illustrative layout based on your measurements.
                    <?= !empty($layout['arrange_together']) ? 'Showing combined arrangement across your heights &amp; offsets.' : 'Showing separate previews per roof area in priority order.' ?>
                  </div>
                </div>
                <span class="badge text-bg-light border text-dark">
                  <?= e($roofPanel['model_name'] ?? '') ?> (<?= e($layout['panel_wattage_w']) ?> W) &bull; <?= e(count($areas)) ?> roof area<?= count($areas) > 1 ? 's' : '' ?>
                </span>
              </div>

              <?php if ($layout['panels_that_fit'] === 0): ?>
                <div class="alert alert-danger small" role="alert">
                  <strong>No Panels Fit:</strong> <strong>0 panels</strong> fit across your entered roof area(s)
                  (panels needed: <strong><?= e($layout['panels_needed']) ?></strong>; achievable capacity: <strong>0.00 kW</strong>).
                </div>
              <?php elseif ($layout['panel_shortfall'] > 0): ?>
                <div class="alert alert-warning small" role="alert">
                  <strong>Roof Constraint:</strong> <strong><?= e($layout['panels_needed']) ?> panels</strong> are needed,
                  but only <strong><?= e($layout['total_assigned_panels']) ?> panels</strong> fit across your roof area(s)
                  (shortfall of <strong><?= e($layout['panel_shortfall']) ?> panel<?= $layout['panel_shortfall'] > 1 ? 's' : '' ?></strong>; combined capacity: <strong><?= e($layout['installed_capacity_kw']) ?> kW</strong>).
                </div>
              <?php else: ?>
                <div class="alert alert-success small" role="alert">
                  <strong><?= count($areas) > 1 ? 'Target Fits Across Roofs' : 'Target Fits on Roof' ?>:</strong> Assigned <strong><?= e($layout['total_assigned_panels']) ?> panels</strong>
                  (<strong><?= e($layout['panels_that_fit']) ?></strong> total fit across <?= e(count($areas)) ?> area<?= count($areas) > 1 ? 's' : '' ?>),
                  delivering <strong><?= e($layout['installed_capacity_kw']) ?> kW</strong> combined capacity.
                </div>
              <?php endif; ?>

              <div class="row g-2 mb-3">
                <div class="col-6 col-md-3">
                  <div class="p-2 bg-light rounded border">
                    <div class="small text-secondary">Target Panels Needed</div>
                    <div class="fs-5 fw-bold"><?= e($layout['panels_needed']) ?></div>
                  </div>
                </div>
                <div class="col-6 col-md-3">
                  <div class="p-2 bg-light rounded border">
                    <div class="small text-secondary">Total Panels Fit</div>
                    <div class="fs-5 fw-bold" style="color: var(--sh-pv-blue);"><?= e($layout['total_panels_that_fit']) ?></div>
                  </div>
                </div>
                <div class="col-6 col-md-3">
                  <div class="p-2 bg-light rounded border">
                    <div class="small text-secondary">Combined Assigned</div>
                    <div class="fs-5 fw-bold" style="color: var(--sh-navy);"><?= e($layout['total_assigned_panels']) ?></div>
                  </div>
                </div>
                <div class="col-6 col-md-3">
                  <div class="p-2 bg-light rounded border">
                    <div class="small text-secondary">Combined Capacity</div>
                    <div class="fs-5 fw-bold" style="color: var(--sh-pv-blue);"><?= e($layout['installed_capacity_kw']) ?> kW</div>
                  </div>
                </div>
              </div>

              <!-- Per-Roof Allocation Breakdown (in Your Result & Printable Report) -->
              <div class="table-responsive mb-3">
                <table class="table table-sm table-bordered align-middle mb-0">
                  <thead class="table-light">
                    <tr>
                      <th>Priority</th>
                      <th>Roof Area</th>
                      <th>Dimensions</th>
                      <th>Best Orientation</th>
                      <th class="text-end">Panels Fit</th>
                      <th class="text-end">Panels Assigned</th>
                      <th class="text-end">Capacity</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php foreach ($areas as $area): ?>
                      <tr>
                        <td class="fw-semibold">#<?= e($area['priority']) ?></td>
                        <td class="fw-semibold"><?= e($area['name']) ?></td>
                        <td><?= e(rtrim(rtrim($area['roof_width_m'], '0'), '.')) ?> m &times; <?= e(rtrim(rtrim($area['roof_length_m'], '0'), '.')) ?> m</td>
                        <td><?= e(ucfirst($area['selected_orientation'])) ?></td>
                        <td class="text-end"><?= e($area['panels_that_fit']) ?></td>
                        <td class="text-end fw-bold" style="color: var(--sh-pv-blue);"><?= e($area['assigned_panels']) ?></td>
                        <td class="text-end fw-semibold"><?= e($area['assigned_capacity_kw']) ?> kW</td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                  <tfoot class="table-light fw-bold">
                    <tr>
                      <td colspan="4">
                        Total Installed
                        <?php if ($layout['panel_shortfall'] > 0): ?>
                          <span class="badge text-bg-warning ms-1">Shortfall: <?= e($layout['panel_shortfall']) ?> panel<?= $layout['panel_shortfall'] > 1 ? 's' : '' ?></span>
                        <?php endif; ?>
                      </td>
                      <td class="text-end"><?= e($layout['total_panels_that_fit']) ?></td>
                      <td class="text-end" style="color: var(--sh-pv-blue);"><?= e($layout['total_assigned_panels']) ?></td>
                      <td class="text-end" style="color: var(--sh-pv-blue);"><?= e($layout['installed_capacity_kw']) ?> kW</td>
                    </tr>
                  </tfoot>
                </table>
              </div>

              <!-- View Switcher: 3D Preview vs 2D Plan (2D always used on Print / WebGL fallback) -->
              <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 d-print-none">
                <div class="btn-group btn-group-sm" role="group" aria-label="Roof layout view mode">
                  <button type="button" id="btn-roof-view-3d" class="btn btn-sh-navy" aria-pressed="true">3D Preview</button>
                  <button type="button" id="btn-roof-view-2d" class="btn btn-outline-secondary" aria-pressed="false">2D Plan</button>
                </div>
                <span class="small text-secondary">
                  Uses <?= e($layout['spacing_m']) ?> m spacing, <?= e($layout['edge_clearance_m']) ?> m edge clearance &bull; Exact shared coordinates.
                  <?php if (is_array($state['roof_adjusted_generation'])): ?>
                    &bull; <strong>Generation:</strong> <?= e(format_kwh($state['roof_adjusted_generation']['expected_annual_generation_kwh'])) ?> kWh/year
                  <?php endif; ?>
                </span>
              </div>

              <!-- 3D Interactive Viewer Pane -->
              <div id="roof-3d-pane" class="mb-3 d-print-none">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                  <div class="d-flex flex-wrap gap-1" role="group" aria-label="Filter roof area in 3D view">
                    <button type="button" class="btn btn-sh-navy btn-sm" data-roof-focus="0" aria-pressed="true">All Roofs</button>
                    <?php foreach ($areas as $area): ?>
                      <button type="button" class="btn btn-outline-secondary btn-sm" data-roof-focus="<?= e($area['priority']) ?>" aria-pressed="false">
                        #<?= e($area['priority']) ?> <?= e($area['name']) ?> (<?= e($area['assigned_panels']) ?>/<?= e($area['panels_that_fit']) ?>)
                      </button>
                    <?php endforeach; ?>
                  </div>
                  <div class="d-flex align-items-center gap-1">
                    <button type="button" id="btn-roof-3d-zoom-in" class="btn btn-outline-secondary btn-sm" aria-label="Zoom in 3D roof view">+</button>
                    <button type="button" id="btn-roof-3d-zoom-out" class="btn btn-outline-secondary btn-sm" aria-label="Zoom out 3D roof view">&minus;</button>
                    <button type="button" id="btn-roof-3d-reset" class="btn btn-outline-secondary btn-sm">Reset View</button>
                  </div>
                </div>

                <div
                  id="my-roof-3d-stage"
                  class="sh-roof-3d-stage"
                  tabindex="0"
                  data-mode="loading"
                  data-roof-scene='<?= $sceneJson ?>'
                  aria-label="Interactive My Roof in 3D preview showing <?= e($layout['total_assigned_panels']) ?> assigned panels across <?= e(count($areas)) ?> roof area(s)"
                >
                  <canvas id="my-roof-3d-canvas" class="sh-roof-3d-canvas" hidden></canvas>
                  <div id="my-roof-3d-labels" class="sh-roof-3d-labels" aria-hidden="true"></div>
                </div>

                <div id="my-roof-3d-fallback" class="alert alert-info small mt-2 d-none" role="note">
                  <strong>3D Preview Unavailable on This Device:</strong> Showing the scaled 2D Plan below using the same exact coordinates.
                </div>

                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-2 small text-secondary">
                  <span>Drag to rotate, scroll or +/- to zoom &bull; Switch to <strong>2D Plan</strong> anytime.</span>
                  <span>
                    <span class="d-inline-block rounded me-1" style="width:11px;height:11px;background:#17467A;border:1px solid #0B1930;"></span>Assigned Panels (<?= e($layout['total_assigned_panels']) ?>)
                    <span class="d-inline-block rounded ms-2 me-1" style="width:11px;height:11px;background:#C94A5A;"></span>Obstructions
                  </span>
                </div>
              </div>

              <!-- 2D Plan Pane (toggled via button, shown as fallback, and forced visible in print) -->
              <div id="roof-2d-pane" class="d-none">
                <?php if (!empty($layout['arrange_together'])): ?>
                  <div class="mb-3">
                    <h4 class="h6 fw-bold mb-1">Combined Site Arrangement (Illustrative)</h4>
                    <?= render_combined_arrangement_svg($layout) ?>
                  </div>
                <?php endif; ?>
                <div class="row g-3">
                  <?php foreach ($areas as $area): ?>
                    <div class="col-12 <?= count($areas) > 1 ? 'col-lg-6' : '' ?>">
                      <div class="border rounded p-3 bg-light h-100">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                          <strong class="small" style="color: var(--sh-navy);">#<?= e($area['priority']) ?> <?= e($area['name']) ?></strong>
                          <span class="badge text-bg-light border text-dark">
                            <?= e($area['assigned_panels']) ?> assigned / <?= e($area['panels_that_fit']) ?> fit (<?= e($area['assigned_capacity_kw']) ?> kW)
                          </span>
                        </div>
                        <?= render_roof_svg($area['layout'], $area['name']) ?>
                      </div>
                    </div>
                  <?php endforeach; ?>
                </div>
                <div class="d-flex flex-wrap gap-3 align-items-center mt-2 small">
                  <span class="d-inline-flex align-items-center gap-1">
                    <span class="d-inline-block rounded" style="width:12px;height:12px;background:#17467A;border:1px solid #0B1930;"></span>
                    Assigned (<?= e($layout['total_assigned_panels']) ?>)
                  </span>
                  <?php if ($layout['spare_positions'] > 0): ?>
                    <span class="d-inline-flex align-items-center gap-1">
                      <span class="d-inline-block rounded" style="width:12px;height:12px;background:#EBF3FB;border:1px dashed #17467A;"></span>
                      Spare Valid Slots (<?= e($layout['spare_positions']) ?>)
                    </span>
                  <?php endif; ?>
                  <span class="d-inline-flex align-items-center gap-1">
                    <span class="d-inline-block rounded" style="width:12px;height:12px;background:#FDF0F2;border:1px solid #C4253B;"></span>
                    Obstructions (<?= e($layout['total_obstructions']) ?>)
                  </span>
                </div>
              </div>
            </div>
          <?php endif; ?>

          <!-- EXTENDED SECTION B: FINANCIAL DASHBOARD & 5/7/10 KW COMPARISON INSIDE YOUR RESULT -->
          <?php if ($finDone): ?>
            <hr class="my-4">
            <div id="financial-result">
              <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <h3 class="h5 fw-bold mb-0">Financial Savings, Payback &amp; 5/7/10 kW Comparison</h3>
                <?php if ($roofChecked): ?>
                  <span class="badge text-bg-success">Using Achievable Roof Count (<?= e($state['roof_layout']['recommended_panels']) ?> panels)</span>
                <?php else: ?>
                  <span class="badge text-bg-warning">Roof fit has not been checked.</span>
                <?php endif; ?>
              </div>

              <?php if (!$roofChecked): ?>
                <div class="alert alert-warning small" role="note">
                  <strong>Roof fit has not been checked.</strong> Financial figures below use the full target panel count for
                  <?= e($state['selected_panel']['model_name'] ?? '') ?>. Run <strong>Check My Roof Fit</strong> below to cap estimates to your roof capacity.
                </div>
              <?php endif; ?>

              <?php if (!$ratesState['complete']): ?>
                <div class="alert alert-warning small" role="alert">
                  <strong>Financial Settings Incomplete:</strong> Administrator rates missing:
                  <strong><?= e(implode(', ', $ratesState['missing'])) ?></strong>. Structural fit and generation remain shown below.
                </div>
              <?php endif; ?>

              <?php if (is_array($state['financial_result'])): ?>
                <?php
                $fin = $state['financial_result'];
                $inv = $fin['investment'];
                $ann = $fin['annual'];
                $ratesUsed = $fin['rates_used'];
                $rows = $fin['monthly'];
                ?>
                <div class="row g-3 mb-4">
                  <div class="col-6 col-lg-3">
                    <div class="p-3 bg-light rounded border h-100">
                      <div class="small text-secondary">System Size</div>
                      <div class="fs-5 fw-bold"><?= e($fin['installed_capacity_kw']) ?> kW</div>
                      <div class="small text-secondary"><?= e($fin['installed_panel_count']) ?> panels</div>
                    </div>
                  </div>
                  <div class="col-6 col-lg-3">
                    <div class="p-3 bg-light rounded border h-100">
                      <div class="small text-secondary">Total Upfront Investment</div>
                      <div class="fs-5 fw-bold"><?= e(format_pkr_rounded($inv['total_upfront_investment_pkr'])) ?></div>
                      <div class="small text-secondary">
                        Panels <?= e(format_pkr_rounded($inv['panel_purchase_cost_pkr'])) ?> + Install <?= e(format_pkr_rounded($inv['installation_cost_pkr'])) ?>
                      </div>
                    </div>
                  </div>
                  <div class="col-6 col-lg-3">
                    <div class="p-3 bg-light rounded border h-100">
                      <div class="small text-secondary">Annual Savings</div>
                      <div class="fs-5 fw-bold" style="color: var(--sh-pv-blue);"><?= e(format_pkr_rounded($ann['estimated_annual_savings_pkr'])) ?></div>
                      <div class="small text-secondary">Simple ROI: <?= e($inv['roi_display']) ?></div>
                    </div>
                  </div>
                  <div class="col-6 col-lg-3">
                    <div class="p-3 bg-light rounded border h-100">
                      <div class="small text-secondary">Simple Payback</div>
                      <div class="fs-5 fw-bold" style="color: var(--sh-navy);"><?= e($inv['payback_display']) ?></div>
                      <div class="small text-secondary">Daytime share: <?= e($fin['daytime_share_pct']) ?>%</div>
                    </div>
                  </div>
                </div>

                <!-- Monthly Bill Comparison Table -->
                <div class="table-responsive mb-4">
                  <table class="table table-sm table-hover align-middle mb-0">
                    <thead class="table-light">
                      <tr>
                        <th>Month</th>
                        <th class="text-end">Consumption (kWh)</th>
                        <th class="text-end">Generation (kWh)</th>
                        <th class="text-end">Reported Bill</th>
                        <th class="text-end">Modeled Before</th>
                        <th class="text-end">Modeled Net After</th>
                        <th class="text-end">Savings</th>
                      </tr>
                    </thead>
                    <tbody>
                      <?php foreach ($rows as $mRow): ?>
                        <tr>
                          <td class="fw-semibold">
                            <?= e($mRow['month_name']) ?>
                            <?php if ($mRow['is_estimated']): ?>
                              <span class="badge text-bg-light border text-secondary ms-1">Est.</span>
                            <?php endif; ?>
                          </td>
                          <td class="text-end"><?= e(format_kwh($mRow['consumption_kwh'])) ?></td>
                          <td class="text-end"><?= e(format_kwh($mRow['generation_kwh'])) ?></td>
                          <td class="text-end text-secondary">
                            <?= $mRow['reported_bill_pkr'] !== null ? e(format_pkr_rounded($mRow['reported_bill_pkr'])) : '&mdash;' ?>
                          </td>
                          <td class="text-end"><?= e(format_pkr_rounded($mRow['bill_before_pkr'])) ?></td>
                          <td class="text-end">
                            <?php if ($mRow['has_net_credit']): ?>
                              <span class="fw-semibold" style="color: var(--sh-pv-blue);">
                                <?= e(format_pkr_rounded($mRow['net_credit_amount_pkr'])) ?>
                              </span>
                              <div class="small text-muted">Estimated net credit</div>
                            <?php else: ?>
                              <?= e(format_pkr_rounded($mRow['net_cost_after_pkr'])) ?>
                            <?php endif; ?>
                          </td>
                          <td class="text-end fw-semibold" style="color: var(--sh-pv-blue);"><?= e(format_pkr_rounded($mRow['monthly_savings_pkr'])) ?></td>
                        </tr>
                      <?php endforeach; ?>
                    </tbody>
                    <tfoot class="table-light fw-bold">
                      <tr>
                        <td>Annual Total</td>
                        <td class="text-end"><?= e(format_kwh($ann['consumption_kwh'])) ?></td>
                        <td class="text-end"><?= e(format_kwh($ann['generation_kwh'])) ?></td>
                        <td class="text-end text-secondary">
                          <?php if ($ann['reported_bill_pkr'] !== null): ?>
                            <?= e(format_pkr_rounded($ann['reported_bill_pkr'])) ?>
                            <?php if ($ann['reported_bill_count'] < 12): ?>
                              <div class="small fw-normal text-muted">(<?= e($ann['reported_bill_count']) ?> of 12 entered mo.)</div>
                            <?php endif; ?>
                          <?php else: ?>
                            &mdash;
                          <?php endif; ?>
                        </td>
                        <td class="text-end"><?= e(format_pkr_rounded($ann['bill_before_pkr'])) ?></td>
                        <td class="text-end">
                          <?php if ($ann['has_net_credit']): ?>
                            <?= e(format_pkr_rounded($ann['net_credit_amount_pkr'])) ?> net credit
                          <?php else: ?>
                            <?= e(format_pkr_rounded($ann['net_cost_after_pkr'])) ?>
                          <?php endif; ?>
                        </td>
                        <td class="text-end" style="color: var(--sh-pv-blue);"><?= e(format_pkr_rounded($ann['estimated_annual_savings_pkr'])) ?></td>
                      </tr>
                    </tfoot>
                  </table>
                </div>
                <p class="small text-secondary mb-4">
                  Rates applied: Purchase <strong><?= e(format_pkr($ratesUsed['purchase_rate_pkr'])) ?>/kWh</strong> &bull;
                  Export <strong><?= e(format_pkr($ratesUsed['export_rate_pkr'])) ?>/kWh</strong> &bull;
                  Fixed <strong><?= e(format_pkr($ratesUsed['fixed_monthly_charge_pkr'])) ?>/month</strong> &bull;
                  Install <strong><?= e(format_pkr($ratesUsed['install_cost_per_kw_pkr'])) ?>/kW</strong>.
                </p>
              <?php endif; ?>

              <!-- 5, 7 & 10 kW System Comparison + What-If Controls -->
              <?php if (is_array($state['comparison_result'])): ?>
                <?php
                $cmp = $state['comparison_result'];
                $cmpOpts = $cmp['options'];
                $isModified = $cmp['is_scenario_modified'];
                $cmpState = $state['comparison_state'];
                $baseline = $cmpState['baseline'];
                $activeScenario = $scenarioFormValues ?? ($cmpState['scenario'] ?? $baseline);
                $formatDelta = static function (string $delta): string {
                    $rounded = bc_round_half_up($delta, 0);
                    if ($rounded === '0') {
                        return 'No change (PKR 0)';
                    }
                    return str_starts_with($rounded, '-') ? format_pkr_rounded($rounded) : ('+' . format_pkr_rounded($rounded));
                };
                ?>
                <div id="comparison-section" class="border-top pt-4">
                  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                    <h4 class="h5 fw-bold mb-0">5, 7 &amp; 10 kW System Comparison</h4>
                    <?php if ($isModified): ?>
                      <span class="badge text-bg-warning">Scenario Active (Modified from Baseline)</span>
                    <?php else: ?>
                      <span class="badge text-bg-light border text-dark">Baseline Assumptions</span>
                    <?php endif; ?>
                  </div>

                  <?php if ($ratesState['complete']): ?>
                    <div class="alert alert-light border small mb-3 d-print-none">
                      <!-- What-If Scenario Controls (session-isolated) -->
                      <form method="post" action="<?= e(app_url('/solar-planner.php')) ?>" novalidate>
                        <?= csrf_field() ?>
                        <div class="row g-2 align-items-end mb-2">
                          <div class="col-md-3">
                            <label for="scen_daytime" class="form-label fw-semibold mb-1">Daytime Use (%)</label>
                            <input
                              type="number" min="0" max="100" step="0.01"
                              id="scen_daytime" name="daytime_share_pct"
                              class="form-control form-control-sm <?= isset($errors['scenario']['daytime_share_pct']) ? 'is-invalid' : '' ?>"
                              value="<?= e($activeScenario['daytime_share_pct']) ?>"
                            >
                            <div class="form-text">Baseline: <?= e($baseline['daytime_share_pct']) ?>%</div>
                          </div>
                          <div class="col-md-3">
                            <label for="scen_price" class="form-label fw-semibold mb-1">Panel Price (PKR)</label>
                            <input
                              type="number" min="0" step="0.01"
                              id="scen_price" name="panel_price_pkr"
                              class="form-control form-control-sm <?= isset($errors['scenario']['panel_price_pkr']) ? 'is-invalid' : '' ?>"
                              value="<?= e($activeScenario['panel_price_pkr']) ?>"
                            >
                            <div class="form-text">Baseline: <?= e(format_pkr($baseline['panel_price_pkr'])) ?></div>
                          </div>
                          <div class="col-md-3">
                            <label for="scen_export" class="form-label fw-semibold mb-1">Export Rate (PKR/kWh)</label>
                            <input
                              type="number" min="0" step="0.01"
                              id="scen_export" name="export_rate_pkr"
                              class="form-control form-control-sm <?= isset($errors['scenario']['export_rate_pkr']) ? 'is-invalid' : '' ?>"
                              value="<?= e($activeScenario['export_rate_pkr']) ?>"
                            >
                            <div class="form-text">Baseline: <?= e(format_pkr($baseline['export_rate_pkr'])) ?>/kWh</div>
                          </div>
                          <div class="col-md-3 d-flex gap-2">
                            <button type="submit" name="planner_action" value="scenario_apply" class="btn btn-sh-gold btn-sm flex-fill">Apply Scenario</button>
                            <button type="submit" name="planner_action" value="scenario_reset" class="btn btn-outline-secondary btn-sm">Reset</button>
                          </div>
                        </div>
                        <?php if ($errors['scenario'] !== []): ?>
                          <div class="text-danger small mt-1"><?= e(implode(' ', array_values($errors['scenario']))) ?></div>
                        <?php endif; ?>
                      </form>
                    </div>
                  <?php endif; ?>

                  <?php foreach ($cmp['identical_notes'] as $note): ?>
                    <div class="alert alert-info small mb-3"><?= e($note) ?></div>
                  <?php endforeach; ?>

                  <div class="table-responsive">
                    <table class="table table-bordered table-sm align-middle mb-0">
                      <thead class="table-light">
                        <tr>
                          <th>Metric</th>
                          <?php foreach ($cmpOpts as $opt): ?>
                            <?php
                            $badgeClass = match ($opt['roof_status_key']) {
                                'fits' => 'text-bg-success',
                                'limited', 'unchecked' => 'text-bg-warning',
                                default => 'text-bg-danger',
                            };
                            ?>
                            <th class="text-center">
                              <div class="fw-bold"><?= e($opt['target_label']) ?> Target</div>
                              <span class="badge <?= $badgeClass ?>"><?= e($opt['roof_status']) ?></span>
                            </th>
                          <?php endforeach; ?>
                        </tr>
                      </thead>
                      <tbody>
                        <tr>
                          <td>Panels Needed / To Install</td>
                          <?php foreach ($cmpOpts as $opt): ?>
                            <td class="text-center"><?= e($opt['panels_needed']) ?> / <strong><?= e($opt['panels_to_install']) ?></strong></td>
                          <?php endforeach; ?>
                        </tr>
                        <tr>
                          <td>Actual Installed Capacity</td>
                          <?php foreach ($cmpOpts as $opt): ?>
                            <td class="text-center fw-bold" style="color: var(--sh-pv-blue);"><?= e($opt['installed_capacity_kw']) ?> kW</td>
                          <?php endforeach; ?>
                        </tr>
                        <tr>
                          <td>Annual Generation / Used / Exported</td>
                          <?php foreach ($cmpOpts as $opt): ?>
                            <td class="text-center small">
                              <?= e(format_kwh($opt['generation']['expected_annual_generation_kwh'])) ?> /
                              <?= e(format_kwh($opt['financial']['annual']['solar_used_kwh'])) ?> /
                              <?= e(format_kwh($opt['financial']['annual']['grid_exports_kwh'])) ?> kWh
                            </td>
                          <?php endforeach; ?>
                        </tr>
                        <tr>
                          <td>Upfront Investment</td>
                          <?php foreach ($cmpOpts as $opt): ?>
                            <td class="text-center">
                              <?php if ($ratesState['complete']): ?>
                                <strong><?= e(format_pkr_rounded($opt['financial']['investment']['total_upfront_investment_pkr'])) ?></strong>
                                <?php if ($isModified): ?>
                                  <div class="small text-secondary"><?= e($formatDelta($opt['delta_upfront_investment_pkr'])) ?></div>
                                <?php endif; ?>
                              <?php else: ?>
                                <span class="text-muted small">Unavailable</span>
                              <?php endif; ?>
                            </td>
                          <?php endforeach; ?>
                        </tr>
                        <tr>
                          <td>Annual Savings &amp; Payback</td>
                          <?php foreach ($cmpOpts as $opt): ?>
                            <td class="text-center">
                              <?php if ($ratesState['complete']): ?>
                                <div class="fw-bold" style="color: var(--sh-pv-blue);">
                                  <?= e(format_pkr_rounded($opt['financial']['annual']['estimated_annual_savings_pkr'])) ?>/yr
                                </div>
                                <div class="small text-secondary">
                                  <?= e($opt['financial']['investment']['payback_display']) ?>
                                  (ROI <?= e($opt['financial']['investment']['roi_display']) ?>)
                                </div>
                                <?php if ($isModified): ?>
                                  <div class="small text-secondary"><?= e($formatDelta($opt['delta_annual_savings_pkr'])) ?>/yr</div>
                                <?php endif; ?>
                              <?php else: ?>
                                <span class="text-muted small">Unavailable</span>
                              <?php endif; ?>
                            </td>
                          <?php endforeach; ?>
                        </tr>
                      </tbody>
                    </table>
                  </div>
                </div>
              <?php endif; ?>
            </div>
          <?php endif; ?>
        </div>
      </section>

      <!-- TWO OPTIONAL EXPANDABLE ACTIONS BELOW YOUR RESULT -->
      <div id="optional-actions" class="row g-4 d-print-none">
        <!-- Optional Action 1: Check My Roof Fit (Multi-Roof Priority & 3D Preview) -->
        <div class="col-12">
          <div id="roof-fit-section" class="card border-0 shadow-sm">
            <div class="card-header bg-white py-3 d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2">
              <div>
                <h2 class="h5 fw-bold mb-0">Optional 1 &mdash; Check My Roof Fit &amp; 3D Preview</h2>
                <div class="small text-secondary">Add one or more roof installation areas, obstructions, and priority order.</div>
              </div>
              <button
                type="button"
                class="btn btn-outline-primary btn-sm"
                data-bs-toggle="collapse"
                data-bs-target="#roof-fit-collapse"
                aria-expanded="<?= $roofExpanded ? 'true' : 'false' ?>"
                aria-controls="roof-fit-collapse"
              >
                <?= $roofExpanded ? 'Hide Roof Fit Form' : 'Check My Roof Fit' ?>
              </button>
            </div>
            <div id="roof-fit-collapse" class="collapse <?= $roofExpanded ? 'show' : '' ?>">
              <div class="card-body p-4">
                <form method="post" action="<?= e(app_url('/solar-planner.php')) ?>" novalidate>
                  <?= csrf_field() ?>
                  <input type="hidden" name="planner_action" value="calculate_roof">

                  <div class="row g-3 align-items-end mb-3">
                    <div class="col-md-6">
                      <label for="roof_panel_id" class="form-label fw-semibold">Solar Panel Model</label>
                      <select
                        id="roof_panel_id"
                        name="panel_id"
                        class="form-select <?= isset($errors['roof']['panel_id']) ? 'is-invalid' : '' ?>"
                        required
                      >
                        <?php foreach ($activePanels as $p): ?>
                          <option value="<?= e($p['id']) ?>" <?= ((string) $p['id'] === (string) $state['selected_panel_id']) ? 'selected' : '' ?>>
                            <?= e($p['model_name']) ?> (<?= e($p['wattage_w']) ?> W, <?= e($p['length_m']) ?>&times;<?= e($p['width_m']) ?> m)
                          </option>
                        <?php endforeach; ?>
                      </select>
                      <?php if (isset($errors['roof']['panel_id'])): ?>
                        <div class="invalid-feedback d-block"><?= e($errors['roof']['panel_id']) ?></div>
                      <?php endif; ?>
                    </div>
                    <div class="col-md-6">
                      <div class="form-check form-switch mb-1">
                        <input
                          class="form-check-input"
                          type="checkbox"
                          role="switch"
                          id="arrange_together_toggle"
                          name="arrange_together"
                          value="1"
                          <?= !empty($state['roof_arrange_together']) ? 'checked' : '' ?>
                        >
                        <label class="form-check-label fw-semibold" for="arrange_together_toggle">
                          Arrange Roofs Together (Optional Combined Multi-Level Plan &amp; 3D View)
                        </label>
                      </div>
                      <div class="form-text">Off by default: shows each area separately. Turn on to set X/Y positions, rotation, and height above ground.</div>
                    </div>
                  </div>

                  <div class="alert alert-info small py-2 d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2 mb-3">
                    <span><strong>Priority Rule:</strong> Put the roof you want to use first at the top. Panels fill areas in order until your target is reached.</span>
                    <button type="button" id="planner-add-roof-btn" class="btn btn-sm btn-sh-navy text-nowrap">+ Add Another Roof Area</button>
                  </div>

                  <?php if (isset($errors['roof']['areas'])): ?>
                    <div class="alert alert-danger small py-2"><?= e($errors['roof']['areas']) ?></div>
                  <?php endif; ?>

                  <div id="planner-roof-areas" class="d-flex flex-column gap-3 mb-3">
                    <?php foreach ($state['roof_areas'] as $aIdx => $area): ?>
                      <?php
                      $aErr = $errors['roof_areas'][$aIdx] ?? [];
                      $obsRowErrs = $errors['roof_area_rows'][$aIdx] ?? [];
                      $areaObs = is_array($area['obstructions'] ?? null) ? $area['obstructions'] : [];
                      ?>
                      <div class="planner-roof-area border rounded p-3 bg-light <?= $aErr !== [] ? 'border-danger' : '' ?>">
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                          <div class="d-flex align-items-center gap-2">
                            <span class="badge text-bg-gold area-priority-badge">Priority #<?= (int) ($aIdx + 1) ?></span>
                            <strong class="small area-heading-label"><?= e($area['name'] !== '' ? $area['name'] : 'Roof Area #' . ($aIdx + 1)) ?></strong>
                          </div>
                          <div class="btn-group btn-group-sm" role="group" aria-label="Reorder or remove roof area">
                            <button type="button" class="btn btn-outline-secondary move-roof-up-btn" title="Move Up" <?= $aIdx === 0 ? 'disabled' : '' ?>>&uarr; Up</button>
                            <button type="button" class="btn btn-outline-secondary move-roof-down-btn" title="Move Down" <?= $aIdx === count($state['roof_areas']) - 1 ? 'disabled' : '' ?>>&darr; Down</button>
                            <button type="button" class="btn btn-outline-danger remove-roof-area-btn" <?= count($state['roof_areas']) <= 1 ? 'disabled' : '' ?>>Remove</button>
                          </div>
                        </div>

                        <div class="row g-2 mb-3">
                          <div class="col-md-4">
                            <label for="ra_<?= (int) $aIdx ?>_name" class="form-label small fw-semibold mb-1">Roof Area Name</label>
                            <input
                              id="ra_<?= (int) $aIdx ?>_name"
                              type="text"
                              maxlength="60"
                              name="roof_areas[<?= (int) $aIdx ?>][name]"
                              class="form-control form-control-sm <?= isset($aErr['name']) ? 'is-invalid' : '' ?>"
                              placeholder="e.g. Main Roof, Upper Roof, Garage Roof"
                              value="<?= e($area['name']) ?>"
                              required
                            >
                            <?php if (isset($aErr['name'])): ?>
                              <div class="invalid-feedback d-block"><?= e($aErr['name']) ?></div>
                            <?php endif; ?>
                          </div>
                          <div class="col-6 col-md-4">
                            <label for="ra_<?= (int) $aIdx ?>_width" class="form-label small fw-semibold mb-1">Width (m &mdash; Left to Right)</label>
                            <input
                              id="ra_<?= (int) $aIdx ?>_width"
                              type="number" min="0.001" step="0.001"
                              name="roof_areas[<?= (int) $aIdx ?>][width_m]"
                              class="form-control form-control-sm <?= isset($aErr['width_m']) ? 'is-invalid' : '' ?>"
                              placeholder="e.g. 6.0"
                              value="<?= e($area['width_m']) ?>"
                              required
                            >
                            <?php if (isset($aErr['width_m'])): ?>
                              <div class="invalid-feedback d-block"><?= e($aErr['width_m']) ?></div>
                            <?php endif; ?>
                          </div>
                          <div class="col-6 col-md-4">
                            <label for="ra_<?= (int) $aIdx ?>_length" class="form-label small fw-semibold mb-1">Length (m &mdash; Top to Bottom)</label>
                            <input
                              id="ra_<?= (int) $aIdx ?>_length"
                              type="number" min="0.001" step="0.001"
                              name="roof_areas[<?= (int) $aIdx ?>][length_m]"
                              class="form-control form-control-sm <?= isset($aErr['length_m']) ? 'is-invalid' : '' ?>"
                              placeholder="e.g. 4.0"
                              value="<?= e($area['length_m']) ?>"
                              required
                            >
                            <?php if (isset($aErr['length_m'])): ?>
                              <div class="invalid-feedback d-block"><?= e($aErr['length_m']) ?></div>
                            <?php endif; ?>
                          </div>
                        </div>

                        <!-- Optional Arrange Roofs Together fields -->
                        <div class="arrange-fields-panel border rounded p-2 bg-white mb-3 <?= !empty($state['roof_arrange_together']) ? '' : 'd-none' ?>">
                          <div class="small fw-semibold mb-2" style="color: var(--sh-pv-blue);">Plan Position, Orientation &amp; Level Height</div>
                          <div class="row g-2">
                            <div class="col-6 col-md-3">
                              <label for="ra_<?= (int) $aIdx ?>_ax" class="form-label small mb-1">Plan X Offset (m)</label>
                              <input id="ra_<?= (int) $aIdx ?>_ax" type="number" min="-200" max="200" step="0.001" name="roof_areas[<?= (int) $aIdx ?>][arrange_x_m]" class="form-control form-control-sm <?= isset($aErr['arrange_x_m']) ? 'is-invalid' : '' ?>" value="<?= e($area['arrange_x_m'] ?? '0') ?>">
                            </div>
                            <div class="col-6 col-md-3">
                              <label for="ra_<?= (int) $aIdx ?>_ay" class="form-label small mb-1">Plan Y Offset (m)</label>
                              <input id="ra_<?= (int) $aIdx ?>_ay" type="number" min="-200" max="200" step="0.001" name="roof_areas[<?= (int) $aIdx ?>][arrange_y_m]" class="form-control form-control-sm <?= isset($aErr['arrange_y_m']) ? 'is-invalid' : '' ?>" value="<?= e($area['arrange_y_m'] ?? '0') ?>">
                            </div>
                            <div class="col-6 col-md-3">
                              <label for="ra_<?= (int) $aIdx ?>_rot" class="form-label small mb-1">Rotation</label>
                              <select id="ra_<?= (int) $aIdx ?>_rot" name="roof_areas[<?= (int) $aIdx ?>][arrange_rotation_deg]" class="form-select form-select-sm">
                                <?php foreach (['0' => '0 deg', '90' => '90 deg CW', '180' => '180 deg', '270' => '270 deg CW'] as $rVal => $rLbl): ?>
                                  <option value="<?= e($rVal) ?>" <?= ((string) ($area['arrange_rotation_deg'] ?? '0') === (string) $rVal) ? 'selected' : '' ?>><?= e($rLbl) ?></option>
                                <?php endforeach; ?>
                              </select>
                            </div>
                            <div class="col-6 col-md-3">
                              <label for="ra_<?= (int) $aIdx ?>_ah" class="form-label small mb-1">Height From Ground (m)</label>
                              <input id="ra_<?= (int) $aIdx ?>_ah" type="number" min="0" max="100" step="0.001" name="roof_areas[<?= (int) $aIdx ?>][arrange_height_m]" class="form-control form-control-sm <?= isset($aErr['arrange_height_m']) ? 'is-invalid' : '' ?>" value="<?= e($area['arrange_height_m'] ?? '3') ?>">
                            </div>
                          </div>
                        </div>

                        <!-- Per-Roof Obstructions -->
                        <div class="border rounded p-2 bg-white">
                          <div class="d-flex justify-content-between align-items-center mb-2">
                            <span class="small fw-semibold">Obstructions on This Roof (Top-Left Origin)</span>
                            <button type="button" class="btn btn-outline-primary btn-sm add-area-obs-btn">+ Add Obstruction</button>
                          </div>
                          <?php if (isset($aErr['obstructions'])): ?>
                            <div class="text-danger small mb-2"><?= e($aErr['obstructions']) ?></div>
                          <?php endif; ?>
                          <div class="planner-area-obs-rows d-flex flex-column gap-2">
                            <?php foreach ($areaObs as $oIdx => $obs): ?>
                              <?php $oErr = $obsRowErrs[$oIdx] ?? []; ?>
                              <div class="planner-obs-row border rounded p-2 bg-light <?= $oErr !== [] ? 'border-danger' : '' ?>">
                                <div class="row g-2 align-items-end">
                                  <div class="col-md-3">
                                    <label for="ra_<?= (int) $aIdx ?>_obs_<?= (int) $oIdx ?>_label" class="form-label small fw-semibold mb-1">Label</label>
                                    <input id="ra_<?= (int) $aIdx ?>_obs_<?= (int) $oIdx ?>_label" type="text" maxlength="60" name="roof_areas[<?= (int) $aIdx ?>][obstructions][<?= (int) $oIdx ?>][label]" class="form-control form-control-sm" value="<?= e($obs['label']) ?>">
                                  </div>
                                  <div class="col-6 col-md-2">
                                    <label for="ra_<?= (int) $aIdx ?>_obs_<?= (int) $oIdx ?>_width_m" class="form-label small fw-semibold mb-1">Width (m)</label>
                                    <input id="ra_<?= (int) $aIdx ?>_obs_<?= (int) $oIdx ?>_width_m" type="number" min="0.001" step="0.001" name="roof_areas[<?= (int) $aIdx ?>][obstructions][<?= (int) $oIdx ?>][width_m]" class="form-control form-control-sm" value="<?= e($obs['width_m']) ?>" required>
                                  </div>
                                  <div class="col-6 col-md-2">
                                    <label for="ra_<?= (int) $aIdx ?>_obs_<?= (int) $oIdx ?>_length_m" class="form-label small fw-semibold mb-1">Length (m)</label>
                                    <input id="ra_<?= (int) $aIdx ?>_obs_<?= (int) $oIdx ?>_length_m" type="number" min="0.001" step="0.001" name="roof_areas[<?= (int) $aIdx ?>][obstructions][<?= (int) $oIdx ?>][length_m]" class="form-control form-control-sm" value="<?= e($obs['length_m']) ?>" required>
                                  </div>
                                  <div class="col-6 col-md-2">
                                    <label for="ra_<?= (int) $aIdx ?>_obs_<?= (int) $oIdx ?>_left_m" class="form-label small fw-semibold mb-1">From Left (m)</label>
                                    <input id="ra_<?= (int) $aIdx ?>_obs_<?= (int) $oIdx ?>_left_m" type="number" min="0" step="0.001" name="roof_areas[<?= (int) $aIdx ?>][obstructions][<?= (int) $oIdx ?>][left_m]" class="form-control form-control-sm" value="<?= e($obs['left_m']) ?>" required>
                                  </div>
                                  <div class="col-6 col-md-2">
                                    <label for="ra_<?= (int) $aIdx ?>_obs_<?= (int) $oIdx ?>_top_m" class="form-label small fw-semibold mb-1">From Top (m)</label>
                                    <input id="ra_<?= (int) $aIdx ?>_obs_<?= (int) $oIdx ?>_top_m" type="number" min="0" step="0.001" name="roof_areas[<?= (int) $aIdx ?>][obstructions][<?= (int) $oIdx ?>][top_m]" class="form-control form-control-sm" value="<?= e($obs['top_m']) ?>" required>
                                  </div>
                                  <div class="col-12 col-md-1">
                                    <button type="button" class="btn btn-outline-danger btn-sm w-100 remove-planner-obs-btn">&times;</button>
                                  </div>
                                </div>
                                <?php if ($oErr !== []): ?>
                                  <div class="text-danger small mt-1"><?= e(implode(' ', array_values($oErr))) ?></div>
                                <?php endif; ?>
                              </div>
                            <?php endforeach; ?>
                          </div>
                        </div>
                      </div>
                    <?php endforeach; ?>
                  </div>

                  <button type="submit" class="btn btn-sh-gold px-4">Calculate Multi-Roof Fit &amp; 3D Preview</button>
                </form>
              </div>
            </div>
          </div>
        </div>

        <!-- Optional Action 2: Explore Savings & Compare Systems -->
        <div class="col-12">
          <div id="financial-section" class="card border-0 shadow-sm">
            <div class="card-header bg-white py-3 d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2">
              <div>
                <h2 class="h5 fw-bold mb-0">Optional 2 &mdash; Explore Savings &amp; Compare Systems</h2>
                <div class="small text-secondary">
                  Uses any city, consumption, panel, and roof details already supplied &mdash; asks only for remaining financial inputs.
                </div>
              </div>
              <button
                type="button"
                class="btn btn-outline-primary btn-sm"
                data-bs-toggle="collapse"
                data-bs-target="#financial-collapse"
                aria-expanded="<?= $finExpanded ? 'true' : 'false' ?>"
                aria-controls="financial-collapse"
              >
                <?= $finExpanded ? 'Hide Savings Form' : 'Explore Savings & Compare Systems' ?>
              </button>
            </div>
            <div id="financial-collapse" class="collapse <?= $finExpanded ? 'show' : '' ?>">
              <div class="card-body p-4">
                <form method="post" action="<?= e(app_url('/solar-planner.php')) ?>" novalidate>
                  <?= csrf_field() ?>
                  <input type="hidden" name="planner_action" value="calculate_financial">

                  <div class="row g-3 mb-3">
                    <div class="col-md-6">
                      <label for="fin_panel_id" class="form-label fw-semibold">Selected Panel Model</label>
                      <select
                        id="fin_panel_id"
                        name="panel_id"
                        class="form-select <?= isset($errors['financial']['panel_id']) ? 'is-invalid' : '' ?>"
                        required
                      >
                        <?php foreach ($activePanels as $p): ?>
                          <option value="<?= e($p['id']) ?>" <?= ((string) $p['id'] === (string) $state['selected_panel_id']) ? 'selected' : '' ?>>
                            <?= e($p['model_name']) ?> (<?= e($p['wattage_w']) ?> W &bull; <?= e(format_pkr($p['price_pkr'])) ?>)
                          </option>
                        <?php endforeach; ?>
                      </select>
                      <?php if (isset($errors['financial']['panel_id'])): ?>
                        <div class="invalid-feedback d-block"><?= e($errors['financial']['panel_id']) ?></div>
                      <?php endif; ?>
                    </div>

                    <div class="col-md-6">
                      <label for="fin_daytime" class="form-label fw-semibold">Daytime Electricity Use (%)</label>
                      <input
                        type="number" min="0" max="100" step="0.01"
                        id="fin_daytime" name="daytime_share_pct"
                        class="form-control <?= isset($errors['financial']['daytime_share_pct']) ? 'is-invalid' : '' ?>"
                        value="<?= e($state['daytime_share_pct']) ?>"
                        required
                      >
                      <div class="form-text">Prefilled assumption (40%): estimated daytime share of consumption.</div>
                      <?php if (isset($errors['financial']['daytime_share_pct'])): ?>
                        <div class="invalid-feedback d-block"><?= e($errors['financial']['daytime_share_pct']) ?></div>
                      <?php endif; ?>
                    </div>
                  </div>

                  <?php if (!$hasCityAlready || !$hasMonthsAlready): ?>
                    <div class="row g-3 mb-3">
                      <div class="col-md-6">
                        <label for="fin_city" class="form-label fw-semibold">Pakistani City</label>
                        <select
                          id="fin_city" name="city"
                          class="form-select <?= isset($errors['financial']['city']) ? 'is-invalid' : '' ?>"
                          required
                        >
                          <option value="">-- Select your city --</option>
                          <?php foreach ($cities as $cKey => $city): ?>
                            <option value="<?= e($cKey) ?>" <?= $state['city_key'] === $cKey ? 'selected' : '' ?>>
                              <?= e($city['name']) ?>, <?= e($city['region']) ?>
                            </option>
                          <?php endforeach; ?>
                        </select>
                        <?php if (isset($errors['financial']['city'])): ?>
                          <div class="invalid-feedback d-block"><?= e($errors['financial']['city']) ?></div>
                        <?php endif; ?>
                      </div>
                    </div>

                    <div class="border rounded p-3 bg-light mb-3">
                      <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="small fw-semibold">Monthly Electricity Usage (kWh) &amp; Optional Reported Bills (PKR)</span>
                        <button type="button" id="fin-add-month-btn" class="btn btn-outline-primary btn-sm">+ Add Month</button>
                      </div>
                      <?php if (isset($errors['financial']['months'])): ?>
                        <div class="alert alert-danger small py-2"><?= e($errors['financial']['months']) ?></div>
                      <?php endif; ?>
                      <div id="fin-billing-rows" class="d-flex flex-column gap-2">
                        <?php foreach ($state['months_rows'] as $idx => $mRow): ?>
                          <?php $fErr = $errors['financial_rows'][$idx] ?? []; ?>
                          <div class="fin-billing-row border rounded p-2 bg-white">
                            <div class="row g-2 align-items-end">
                              <div class="col-6 col-md-3">
                                <label for="fin_m_<?= (int) $idx ?>" class="form-label small fw-semibold mb-1">Month</label>
                                <select id="fin_m_<?= (int) $idx ?>" name="months[<?= (int) $idx ?>][month]" class="form-select form-select-sm">
                                  <?php foreach (CALENDAR_MONTH_NAMES as $mNum => $mName): ?>
                                    <option value="<?= $mNum ?>" <?= ((string) $mNum === (string) $mRow['month']) ? 'selected' : '' ?>><?= e($mName) ?></option>
                                  <?php endforeach; ?>
                                </select>
                              </div>
                              <div class="col-6 col-md-2">
                                <label for="fin_y_<?= (int) $idx ?>" class="form-label small fw-semibold mb-1">Year</label>
                                <input id="fin_y_<?= (int) $idx ?>" type="number" min="2000" max="2100" name="months[<?= (int) $idx ?>][year]" class="form-control form-control-sm" value="<?= e($mRow['year']) ?>" required>
                              </div>
                              <div class="col-6 col-md-3">
                                <label for="fin_k_<?= (int) $idx ?>" class="form-label small fw-semibold mb-1">Consumption (kWh)</label>
                                <input id="fin_k_<?= (int) $idx ?>" type="number" min="0" step="0.01" name="months[<?= (int) $idx ?>][kwh]" class="form-control form-control-sm" value="<?= e($mRow['kwh']) ?>" required>
                              </div>
                              <div class="col-6 col-md-3">
                                <label for="fin_b_<?= (int) $idx ?>" class="form-label small fw-semibold mb-1">Reported Bill (PKR, optional)</label>
                                <input id="fin_b_<?= (int) $idx ?>" type="number" min="0" step="0.01" name="months[<?= (int) $idx ?>][bill_pkr]" class="form-control form-control-sm" value="<?= e($mRow['bill_pkr']) ?>">
                              </div>
                              <div class="col-12 col-md-1">
                                <button type="button" class="btn btn-outline-danger btn-sm w-100 remove-fin-month-btn">&times;</button>
                              </div>
                            </div>
                            <?php if ($fErr !== []): ?>
                              <div class="text-danger small mt-1"><?= e(implode(' ', array_values($fErr))) ?></div>
                            <?php endif; ?>
                          </div>
                        <?php endforeach; ?>
                      </div>
                    </div>
                  <?php else: ?>
                    <div class="alert alert-light border small mb-3">
                      <strong>Reusing Step 1 Inputs:</strong> City (<strong><?= e($state['city']['name']) ?></strong>) and
                      <?= e(count($state['billing_entries'])) ?> entered consumption month(s) totaling
                      <strong><?= e(format_kwh($state['billing_summary']['annual_consumption_kwh'] ?? '0')) ?> kWh/year</strong>.
                      <div class="row g-2 mt-2">
                        <?php foreach ($state['billing_entries'] as $entry): ?>
                          <div class="col-6 col-md-3">
                            <label for="rep_bill_<?= (int) $entry['month'] ?>" class="form-label small mb-1">
                              <?= e(CALENDAR_MONTH_SHORT[(int) $entry['month']]) ?> Reported Bill (PKR, opt.)
                            </label>
                            <input
                              type="number" min="0" step="0.01"
                              id="rep_bill_<?= (int) $entry['month'] ?>"
                              name="reported_bills[<?= (int) $entry['month'] ?>]"
                              class="form-control form-control-sm"
                              value="<?= e($entry['bill_pkr'] ?? '') ?>"
                            >
                          </div>
                        <?php endforeach; ?>
                      </div>
                    </div>
                  <?php endif; ?>

                  <button type="submit" class="btn btn-sh-gold px-4">Calculate Savings &amp; Compare 5 / 7 / 10 kW</button>
                </form>
              </div>
            </div>
          </div>
        </div>
      </div>
    <?php endif; ?>
  </div>
</div>

<script>
(function () {
  // Mode tabs ('known' vs 'choose')
  const btnKnown = document.getElementById('tab-btn-known');
  const btnChoose = document.getElementById('tab-btn-choose');
  const paneKnown = document.getElementById('panel-known-kw');
  const paneChoose = document.getElementById('panel-choose-size');

  function setMode(m) {
    if (!btnKnown || !btnChoose || !paneKnown || !paneChoose) return;
    const isKnown = m === 'known';
    paneKnown.classList.toggle('d-none', !isKnown);
    paneChoose.classList.toggle('d-none', isKnown);
    btnKnown.classList.toggle('border-primary', isKnown);
    btnKnown.classList.toggle('bg-light', isKnown);
    btnKnown.classList.toggle('shadow-sm', isKnown);
    btnKnown.setAttribute('aria-pressed', isKnown ? 'true' : 'false');
    btnChoose.classList.toggle('border-primary', !isKnown);
    btnChoose.classList.toggle('bg-light', !isKnown);
    btnChoose.classList.toggle('shadow-sm', !isKnown);
    btnChoose.setAttribute('aria-pressed', !isKnown ? 'true' : 'false');
  }

  if (btnKnown) btnKnown.addEventListener('click', () => setMode('known'));
  if (btnChoose) btnChoose.addEventListener('click', () => setMode('choose'));

  const customInput = document.getElementById('custom_target_kw');
  const customRadio = document.getElementById('target_kw_custom');
  if (customInput && customRadio) {
    customInput.addEventListener('focus', () => { customRadio.checked = true; });
  }

  // Dynamic month helper shared for Step 1 Choose & Optional Financial
  const monthNames = [
    [1, 'January'], [2, 'February'], [3, 'March'], [4, 'April'],
    [5, 'May'], [6, 'June'], [7, 'July'], [8, 'August'],
    [9, 'September'], [10, 'October'], [11, 'November'], [12, 'December']
  ];

  function bindDynamicMonths(containerId, addBtnId, rowClass, removeBtnClass, withBill) {
    const container = document.getElementById(containerId);
    const addBtn = document.getElementById(addBtnId);
    if (!container || !addBtn) return;

    function reindex() {
      const rows = container.querySelectorAll('.' + rowClass);
      rows.forEach((row, idx) => {
        const sel = row.querySelector('select');
        const inputs = row.querySelectorAll('input');
        const labels = row.querySelectorAll('label');
        if (sel) {
          sel.name = `months[${idx}][month]`;
          sel.id = `${containerId}_m_${idx}`;
          if (labels[0]) labels[0].setAttribute('for', sel.id);
        }
        if (inputs[0]) {
          inputs[0].name = `months[${idx}][year]`;
          inputs[0].id = `${containerId}_y_${idx}`;
          if (labels[1]) labels[1].setAttribute('for', inputs[0].id);
        }
        if (inputs[1]) {
          inputs[1].name = `months[${idx}][kwh]`;
          inputs[1].id = `${containerId}_k_${idx}`;
          if (labels[2]) labels[2].setAttribute('for', inputs[1].id);
        }
        if (withBill && inputs[2]) {
          inputs[2].name = `months[${idx}][bill_pkr]`;
          inputs[2].id = `${containerId}_b_${idx}`;
          if (labels[3]) labels[3].setAttribute('for', inputs[2].id);
        }
        const rem = row.querySelector('.' + removeBtnClass);
        if (rem) rem.disabled = rows.length <= 1;
      });
      addBtn.disabled = rows.length >= 12;
    }

    addBtn.addEventListener('click', () => {
      const rows = container.querySelectorAll('.' + rowClass);
      if (rows.length >= 12) return;
      const last = rows[rows.length - 1];
      let nextM = new Date().getMonth() + 1;
      let nextY = new Date().getFullYear();
      if (last) {
        const mv = parseInt(last.querySelector('select')?.value || String(nextM), 10);
        const yv = parseInt(last.querySelector('input')?.value || String(nextY), 10);
        nextM = mv === 12 ? 1 : mv + 1;
        nextY = mv === 12 ? yv + 1 : yv;
      }
      const opts = monthNames.map(([n, t]) => `<option value="${n}" ${n === nextM ? 'selected' : ''}>${t}</option>`).join('');
      const billCol = withBill
        ? `<div class="col-6 col-md-3"><label class="form-label small fw-semibold mb-1">Reported Bill (PKR, optional)</label><input type="number" min="0" step="0.01" class="form-control form-control-sm"></div>`
        : '';
      const kwhColClass = withBill ? 'col-6 col-md-3' : 'col-9 col-md-4';
      const yrColClass = withBill ? 'col-6 col-md-2' : 'col-6 col-md-3';
      const mColClass = withBill ? 'col-6 col-md-3' : 'col-6 col-md-4';

      const div = document.createElement('div');
      div.className = `${rowClass} border rounded p-2 bg-white`;
      div.innerHTML = `<div class="row g-2 align-items-end">
        <div class="${mColClass}"><label class="form-label small fw-semibold mb-1">Month</label><select class="form-select form-select-sm">${opts}</select></div>
        <div class="${yrColClass}"><label class="form-label small fw-semibold mb-1">Year</label><input type="number" min="2000" max="2100" class="form-control form-control-sm" value="${nextY}" required></div>
        <div class="${kwhColClass}"><label class="form-label small fw-semibold mb-1">Consumption (kWh)</label><input type="number" min="0" step="0.01" class="form-control form-control-sm" placeholder="e.g. 600" required></div>
        ${billCol}
        <div class="${withBill ? 'col-12 col-md-1' : 'col-3 col-md-1'}"><button type="button" class="btn btn-outline-danger btn-sm w-100 ${removeBtnClass}">&times;</button></div>
      </div>`;
      container.appendChild(div);
      reindex();
    });

    container.addEventListener('click', (e) => {
      const btn = e.target.closest('.' + removeBtnClass);
      if (!btn) return;
      if (container.querySelectorAll('.' + rowClass).length <= 1) return;
      btn.closest('.' + rowClass)?.remove();
      reindex();
    });
    reindex();
  }

  bindDynamicMonths('choose-billing-rows', 'choose-add-month-btn', 'choose-billing-row', 'remove-choose-month-btn', false);
  bindDynamicMonths('fin-billing-rows', 'fin-add-month-btn', 'fin-billing-row', 'remove-fin-month-btn', true);

  // Dynamic multi-roof area builder (add, remove, reorder, per-roof obstructions & optional arrange mode)
  const areasContainer = document.getElementById('planner-roof-areas');
  const addAreaBtn = document.getElementById('planner-add-roof-btn');
  const arrangeToggle = document.getElementById('arrange_together_toggle');
  const suggestedNames = ['Main Roof', 'Upper Roof', 'Garage Roof', 'Terrace'];

  if (arrangeToggle && areasContainer) {
    arrangeToggle.addEventListener('change', () => {
      areasContainer.querySelectorAll('.arrange-fields-panel').forEach((p) => {
        p.classList.toggle('d-none', !arrangeToggle.checked);
      });
    });
  }

  if (areasContainer && addAreaBtn) {
    function reindexAreas() {
      const cards = areasContainer.querySelectorAll('.planner-roof-area');
      cards.forEach((card, aIdx) => {
        const badge = card.querySelector('.area-priority-badge');
        if (badge) badge.textContent = `Priority #${aIdx + 1}`;
        const nameInput = card.querySelector('input[type="text"]');
        const heading = card.querySelector('.area-heading-label');
        if (heading && nameInput) {
          heading.textContent = nameInput.value.trim() || `Roof Area #${aIdx + 1}`;
        }

        const upBtn = card.querySelector('.move-roof-up-btn');
        const downBtn = card.querySelector('.move-roof-down-btn');
        const remBtn = card.querySelector('.remove-roof-area-btn');
        if (upBtn) upBtn.disabled = aIdx === 0;
        if (downBtn) downBtn.disabled = aIdx === cards.length - 1;
        if (remBtn) remBtn.disabled = cards.length <= 1;

        const fieldMap = [
          ['[name$="[name]"]', 'name'],
          ['[name$="[width_m]"]', 'width_m'],
          ['[name$="[length_m]"]', 'length_m'],
          ['[name$="[arrange_x_m]"]', 'arrange_x_m'],
          ['[name$="[arrange_y_m]"]', 'arrange_y_m'],
          ['[name$="[arrange_rotation_deg]"]', 'arrange_rotation_deg'],
          ['[name$="[arrange_height_m]"]', 'arrange_height_m'],
        ];
        fieldMap.forEach(([sel, key]) => {
          const el = card.querySelector(sel);
          if (el) el.name = `roof_areas[${aIdx}][${key}]`;
        });

        const obsRows = card.querySelectorAll('.planner-obs-row');
        obsRows.forEach((row, oIdx) => {
          ['label', 'width_m', 'length_m', 'left_m', 'top_m'].forEach((k, i) => {
            const inp = row.querySelectorAll('input')[i];
            if (inp) inp.name = `roof_areas[${aIdx}][obstructions][${oIdx}][${k}]`;
          });
        });
      });
    }

    addAreaBtn.addEventListener('click', () => {
      const idx = areasContainer.querySelectorAll('.planner-roof-area').length;
      const defName = suggestedNames[idx] || `Roof Area #${idx + 1}`;
      const defX = String(idx * 8);
      const showArrange = arrangeToggle && arrangeToggle.checked ? '' : 'd-none';
      const card = document.createElement('div');
      card.className = 'planner-roof-area border rounded p-3 bg-light';
      card.innerHTML = `<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div class="d-flex align-items-center gap-2">
          <span class="badge text-bg-gold area-priority-badge">Priority #${idx + 1}</span>
          <strong class="small area-heading-label">${defName}</strong>
        </div>
        <div class="btn-group btn-group-sm" role="group">
          <button type="button" class="btn btn-outline-secondary move-roof-up-btn">&uarr; Up</button>
          <button type="button" class="btn btn-outline-secondary move-roof-down-btn">&darr; Down</button>
          <button type="button" class="btn btn-outline-danger remove-roof-area-btn">Remove</button>
        </div>
      </div>
      <div class="row g-2 mb-3">
        <div class="col-md-4"><label class="form-label small fw-semibold mb-1">Roof Area Name</label><input type="text" maxlength="60" name="roof_areas[${idx}][name]" class="form-control form-control-sm" value="${defName}" required></div>
        <div class="col-6 col-md-4"><label class="form-label small fw-semibold mb-1">Width (m &mdash; Left to Right)</label><input type="number" min="0.001" step="0.001" name="roof_areas[${idx}][width_m]" class="form-control form-control-sm" placeholder="e.g. 5.0" required></div>
        <div class="col-6 col-md-4"><label class="form-label small fw-semibold mb-1">Length (m &mdash; Top to Bottom)</label><input type="number" min="0.001" step="0.001" name="roof_areas[${idx}][length_m]" class="form-control form-control-sm" placeholder="e.g. 4.0" required></div>
      </div>
      <div class="arrange-fields-panel border rounded p-2 bg-white mb-3 ${showArrange}">
        <div class="small fw-semibold mb-2" style="color: var(--sh-pv-blue);">Plan Position, Orientation &amp; Level Height</div>
        <div class="row g-2">
          <div class="col-6 col-md-3"><label class="form-label small mb-1">Plan X Offset (m)</label><input type="number" min="-200" max="200" step="0.001" name="roof_areas[${idx}][arrange_x_m]" class="form-control form-control-sm" value="${defX}"></div>
          <div class="col-6 col-md-3"><label class="form-label small mb-1">Plan Y Offset (m)</label><input type="number" min="-200" max="200" step="0.001" name="roof_areas[${idx}][arrange_y_m]" class="form-control form-control-sm" value="0"></div>
          <div class="col-6 col-md-3"><label class="form-label small mb-1">Rotation</label><select name="roof_areas[${idx}][arrange_rotation_deg]" class="form-select form-select-sm"><option value="0" selected>0 deg</option><option value="90">90 deg CW</option><option value="180">180 deg</option><option value="270">270 deg CW</option></select></div>
          <div class="col-6 col-md-3"><label class="form-label small mb-1">Height From Ground (m)</label><input type="number" min="0" max="100" step="0.001" name="roof_areas[${idx}][arrange_height_m]" class="form-control form-control-sm" value="3"></div>
        </div>
      </div>
      <div class="border rounded p-2 bg-white">
        <div class="d-flex justify-content-between align-items-center mb-2">
          <span class="small fw-semibold">Obstructions on This Roof (Top-Left Origin)</span>
          <button type="button" class="btn btn-outline-primary btn-sm add-area-obs-btn">+ Add Obstruction</button>
        </div>
        <div class="planner-area-obs-rows d-flex flex-column gap-2"></div>
      </div>`;
      areasContainer.appendChild(card);
      reindexAreas();
    });

    areasContainer.addEventListener('click', (e) => {
      const card = e.target.closest('.planner-roof-area');
      if (!card) return;
      if (e.target.closest('.remove-roof-area-btn')) {
        if (areasContainer.querySelectorAll('.planner-roof-area').length > 1) {
          card.remove();
          reindexAreas();
        }
      } else if (e.target.closest('.move-roof-up-btn') && card.previousElementSibling) {
        areasContainer.insertBefore(card, card.previousElementSibling);
        reindexAreas();
      } else if (e.target.closest('.move-roof-down-btn') && card.nextElementSibling) {
        areasContainer.insertBefore(card.nextElementSibling, card);
        reindexAreas();
      } else if (e.target.closest('.add-area-obs-btn')) {
        const obsBox = card.querySelector('.planner-area-obs-rows');
        const div = document.createElement('div');
        div.className = 'planner-obs-row border rounded p-2 bg-light';
        div.innerHTML = `<div class="row g-2 align-items-end">
          <div class="col-md-3"><label class="form-label small fw-semibold mb-1">Label</label><input type="text" maxlength="60" name="tmp[label]" class="form-control form-control-sm" placeholder="Water Tank"></div>
          <div class="col-6 col-md-2"><label class="form-label small fw-semibold mb-1">Width (m)</label><input type="number" min="0.001" step="0.001" name="tmp[width_m]" class="form-control form-control-sm" required></div>
          <div class="col-6 col-md-2"><label class="form-label small fw-semibold mb-1">Length (m)</label><input type="number" min="0.001" step="0.001" name="tmp[length_m]" class="form-control form-control-sm" required></div>
          <div class="col-6 col-md-2"><label class="form-label small fw-semibold mb-1">From Left (m)</label><input type="number" min="0" step="0.001" name="tmp[left_m]" class="form-control form-control-sm" value="0" required></div>
          <div class="col-6 col-md-2"><label class="form-label small fw-semibold mb-1">From Top (m)</label><input type="number" min="0" step="0.001" name="tmp[top_m]" class="form-control form-control-sm" value="0" required></div>
          <div class="col-12 col-md-1"><button type="button" class="btn btn-outline-danger btn-sm w-100 remove-planner-obs-btn">&times;</button></div>
        </div>`;
        obsBox.appendChild(div);
        reindexAreas();
      } else if (e.target.closest('.remove-planner-obs-btn')) {
        e.target.closest('.planner-obs-row')?.remove();
        reindexAreas();
      }
    });

    areasContainer.addEventListener('input', (e) => {
      if (e.target.matches('[name$="[name]"]')) {
        reindexAreas();
      }
    });
    reindexAreas();
  }
})();
</script>
<?php
render_layout_end($roofChecked ? ['/assets/js/my-roof-3d.js'] : []);
