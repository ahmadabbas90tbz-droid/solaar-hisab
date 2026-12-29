<?php
declare(strict_types=1);

require_once __DIR__ . '/cities.php';
require_once __DIR__ . '/panel_repository.php';
require_once __DIR__ . '/rates_repository.php';
require_once __DIR__ . '/sizing_calculator.php';
require_once __DIR__ . '/solar_assessment_calculator.php';
require_once __DIR__ . '/nasa_power_client.php';
require_once __DIR__ . '/roof_layout_calculator.php';
require_once __DIR__ . '/roof_fit_handler.php';
require_once __DIR__ . '/roof_svg_renderer.php';
require_once __DIR__ . '/financial_calculator.php';
require_once __DIR__ . '/system_comparison_calculator.php';
require_once __DIR__ . '/comparison_handler.php';

/**
 * Guided single-page Solar Planner state machine and orchestration layer.
 *
 * Reuses all Phase 1-6 calculation engines, NASA POWER integration, roof layout logic,
 * financial assessment rules, and session-isolated comparison logic without duplication.
 */

const PLANNER_PRESET_TARGETS_KW = ['5', '7', '10'];

function planner_default_month_rows(): array
{
    return [
        [
            'month' => (string) (int) date('n'),
            'year' => (string) (int) date('Y'),
            'kwh' => '',
            'bill_pkr' => '',
        ],
    ];
}

function planner_default_roof_area(string $name = 'Main Roof', string $defaultX = '0'): array
{
    return [
        'name' => $name,
        'width_m' => '',
        'length_m' => '',
        'obstructions' => [],
        'arrange_x_m' => $defaultX,
        'arrange_y_m' => '0',
        'arrange_rotation_deg' => '0',
        'arrange_height_m' => '3',
    ];
}

function planner_default_state(): array
{
    return [
        'mode' => 'known', // 'known' | 'choose'
        'step1_completed' => false,
        'target_kw_choice' => '5', // '5' | '7' | '10' | 'custom'
        'custom_target_kw' => '',
        'target_kw_exact' => null,
        'target_kw_display' => null,

        // Shared location & consumption (Step 1 'choose' or Financial optional expansion)
        'city_key' => '',
        'city' => null,
        'months_rows' => planner_default_month_rows(),
        'billing_entries' => [],
        'billing_summary' => null,
        'solar_data' => null,
        'recommendation_summary' => null,
        'generation_summary' => null,

        // Step 2 panel options & selected panel for downstream steps
        'selected_panel_id' => '',
        'selected_panel' => null,
        'panel_options' => [],

        // Optional Step A: Prioritized Multi-Roof Fit & 3D Preview
        'roof_expanded' => false,
        'roof_checked' => false,
        'roof_arrange_together' => false,
        'roof_areas' => [planner_default_roof_area('Main Roof', '0')],
        'roof_inputs' => [
            'roof_width_m' => '',
            'roof_length_m' => '',
            'obstructions' => [],
        ],
        'roof_layout' => null,
        'roof_3d_scene' => null,
        'roof_adjusted_generation' => null,

        // Optional Step B: Savings & 5/7/10 kW Compare
        'financial_expanded' => false,
        'financial_completed' => false,
        'daytime_share_pct' => DEFAULT_DAYTIME_SHARE_PCT,
        'financial_result' => null,
        'consumption_profile' => null,
        'comparison_state' => null,
        'comparison_result' => null,
    ];
}

function planner_ensure_state(?array &$sessionSlot): array
{
    $defaults = planner_default_state();
    if (!is_array($sessionSlot)) {
        $sessionSlot = $defaults;
        return $sessionSlot;
    }

    $sessionSlot = array_merge($defaults, $sessionSlot);
    if (!is_array($sessionSlot['months_rows']) || $sessionSlot['months_rows'] === []) {
        $sessionSlot['months_rows'] = planner_default_month_rows();
    }
    if (!is_array($sessionSlot['roof_inputs'])) {
        $sessionSlot['roof_inputs'] = $defaults['roof_inputs'];
    }
    // Preserve & migrate existing single-roof session measurements cleanly into roof_areas[0]
    if (!is_array($sessionSlot['roof_areas']) || $sessionSlot['roof_areas'] === []) {
        $migrated = planner_default_roof_area('Main Roof', '0');
        $migrated['width_m'] = (string) ($sessionSlot['roof_inputs']['roof_width_m'] ?? '');
        $migrated['length_m'] = (string) ($sessionSlot['roof_inputs']['roof_length_m'] ?? '');
        $migrated['obstructions'] = is_array($sessionSlot['roof_inputs']['obstructions'] ?? null)
            ? $sessionSlot['roof_inputs']['obstructions']
            : [];
        $sessionSlot['roof_areas'] = [$migrated];
    }
    return $sessionSlot;
}

/**
 * Calculate Step 2 active panel table for a target capacity (whole-panel rounding).
 */
function planner_build_panel_options(PDO $pdo, string $targetKwExact): array
{
    $activePanels = list_active_panels($pdo);
    if ($activePanels === [] || bccomp($targetKwExact, '0', 6) <= 0) {
        return [];
    }

    $rows = [];
    foreach ($activePanels as $panel) {
        $sizing = calculate_panel_sizing(
            $targetKwExact,
            (int) $panel['wattage_w'],
            (string) $panel['price_pkr']
        );
        $rows[] = [
            'panel' => $panel,
            'panel_id' => (int) $panel['id'],
            'model_name' => (string) $panel['model_name'],
            'wattage_w' => (int) $panel['wattage_w'],
            'length_m' => (string) $panel['length_m'],
            'width_m' => (string) $panel['width_m'],
            'price_pkr' => (string) $panel['price_pkr'],
            'panel_count' => $sizing['panel_count'],
            'actual_capacity_kw' => $sizing['actual_capacity_kw'],
            'total_panel_cost_pkr' => $sizing['total_panel_cost_pkr'],
        ];
    }

    return $rows;
}

/**
 * Validate 1-12 monthly rows; bill_pkr is optional unless $requireOrAllowBill is checked.
 */
function planner_validate_months(array $rawMonths, bool $parseBills = false): array
{
    $preservedRows = [];
    $rowErrors = [];
    $validatedEntries = [];
    $generalError = null;

    if (is_array($rawMonths)) {
        foreach ($rawMonths as $row) {
            if (!is_array($row)) {
                continue;
            }
            $preservedRows[] = [
                'month' => trim((string) ($row['month'] ?? '')),
                'year' => trim((string) ($row['year'] ?? '')),
                'kwh' => trim((string) ($row['kwh'] ?? '')),
                'bill_pkr' => trim((string) ($row['bill_pkr'] ?? '')),
            ];
        }
    }

    if ($preservedRows === []) {
        $preservedRows = planner_default_month_rows();
        return [
            'rows' => $preservedRows,
            'rowErrors' => [],
            'generalError' => 'Please enter between 1 and 12 distinct billing months.',
            'entries' => [],
        ];
    }

    if (count($preservedRows) < 1 || count($preservedRows) > 12) {
        return [
            'rows' => $preservedRows,
            'rowErrors' => [],
            'generalError' => 'Please enter between 1 and 12 distinct billing months.',
            'entries' => [],
        ];
    }

    $seenKeys = [];
    $chronological = [];

    foreach ($preservedRows as $idx => $row) {
        $rErr = [];
        $monthInt = ctype_digit($row['month']) ? (int) $row['month'] : 0;
        $yearInt = ctype_digit($row['year']) ? (int) $row['year'] : 0;

        if ($monthInt < 1 || $monthInt > 12) {
            $rErr['month'] = 'Choose month 1–12.';
        }
        if ($yearInt < 2000 || $yearInt > 2100) {
            $rErr['year'] = 'Enter a valid 4-digit year.';
        }

        if ($monthInt >= 1 && $monthInt <= 12 && $yearInt >= 2000 && $yearInt <= 2100) {
            $ymKey = sprintf('%04d-%02d', $yearInt, $monthInt);
            if (isset($seenKeys[$ymKey])) {
                $rErr['duplicate'] = "Duplicate billing month ({$ymKey}).";
                $generalError = 'Duplicate billing months are not allowed.';
            } else {
                $seenKeys[$ymKey] = true;
                $chronological[] = ($yearInt * 12) + ($monthInt - 1);
            }
        }

        if (!preg_match('/^\d+(?:\.\d{1,2})?$/', $row['kwh']) || bccomp($row['kwh'], '0', 2) < 0) {
            $rErr['kwh'] = 'Consumption (kWh) must be 0 or greater.';
        }

        $billNorm = '0.00';
        $hasBill = false;
        if ($parseBills && $row['bill_pkr'] !== '') {
            if (!preg_match('/^\d+(?:\.\d{1,2})?$/', $row['bill_pkr']) || bccomp($row['bill_pkr'], '0', 2) < 0) {
                $rErr['bill_pkr'] = 'Bill amount (PKR) must be 0 or greater.';
            } else {
                $billNorm = bcadd($row['bill_pkr'], '0', 2);
                $hasBill = true;
            }
        }

        if ($rErr !== []) {
            $rowErrors[$idx] = $rErr;
        } else {
            $validatedEntries[] = [
                'month' => $monthInt,
                'year' => $yearInt,
                'kwh' => bcadd($row['kwh'], '0', 2),
                'bill_pkr' => $hasBill ? $billNorm : null,
            ];
        }
    }

    if ($rowErrors !== [] && $generalError === null) {
        $generalError = 'Please fix the highlighted billing month entries below.';
    }

    if ($chronological !== [] && (max($chronological) - min($chronological)) > 11) {
        $generalError = 'All entered billing months must fall within a single 12-month window so seasons from different years are not double-counted.';
    }

    return [
        'rows' => $preservedRows,
        'rowErrors' => $rowErrors,
        'generalError' => $generalError,
        'entries' => ($generalError === null && $rowErrors === []) ? $validatedEntries : [],
    ];
}

/**
 * Resolve the currently selected active panel (falling back cleanly to first active panel).
 */
function planner_resolve_panel(PDO $pdo, array &$state): ?array
{
    $activePanels = list_active_panels($pdo);
    if ($activePanels === []) {
        $state['selected_panel_id'] = '';
        $state['selected_panel'] = null;
        return null;
    }

    $wantedId = (int) $state['selected_panel_id'];
    foreach ($activePanels as $p) {
        if ((int) $p['id'] === $wantedId) {
            $state['selected_panel'] = $p;
            $state['selected_panel_id'] = (string) $p['id'];
            return $p;
        }
    }

    // Default cleanly to first active panel when none was chosen yet
    $state['selected_panel'] = $activePanels[0];
    $state['selected_panel_id'] = (string) $activePanels[0]['id'];
    return $activePanels[0];
}

/**
 * Recalculate Step 2 panel table and any previously completed Roof Fit, Financial,
 * and Comparison sections so Your Result never shows stale calculations.
 */
function planner_refresh_results(PDO $pdo, array &$state, array $solarConfig): array
{
    $perfRatio = (string) ($solarConfig['performance_ratio'] ?? '0.80');
    $ratesState = get_system_rates($pdo);

    if (!$state['step1_completed'] || $state['target_kw_exact'] === null) {
        $state['panel_options'] = [];
        return ['ratesState' => $ratesState];
    }

    $targetExact = (string) $state['target_kw_exact'];
    if (bccomp($targetExact, '0', 6) > 0) {
        $state['panel_options'] = planner_build_panel_options($pdo, $targetExact);
    } else {
        $state['panel_options'] = [];
    }

    $panel = planner_resolve_panel($pdo, $state);
    if ($panel === null) {
        // Catalog became empty -> clear computed downstream results while preserving user inputs
        $state['roof_checked'] = false;
        $state['roof_layout'] = null;
        $state['roof_3d_scene'] = null;
        $state['roof_adjusted_generation'] = null;
        $state['financial_completed'] = false;
        $state['financial_result'] = null;
        $state['comparison_result'] = null;
        return ['ratesState' => $ratesState];
    }

    // Determine panels needed for selected panel against target kW
    if (bccomp($targetExact, '0', 6) > 0) {
        $selectedSizing = calculate_panel_sizing(
            $targetExact,
            (int) $panel['wattage_w'],
            (string) $panel['price_pkr']
        );
        $panelsNeeded = $selectedSizing['panel_count'];
        $targetActualKw = $selectedSizing['actual_capacity_kw'];
    } else {
        $panelsNeeded = 0;
        $targetActualKw = '0.00';
    }

    // Refresh Step 2 generation summary if solar_data exists
    if (is_array($state['solar_data']) && !empty($state['solar_data']['ok'])) {
        $state['generation_summary'] = calculate_roof_adjusted_generation(
            $targetActualKw,
            $state['solar_data']['monthly'],
            $perfRatio
        );
    } else {
        $state['generation_summary'] = null;
    }

    // Refresh Prioritized Multi-Roof Fit if user already submitted valid roof areas
    $roofAreas = is_array($state['roof_areas']) ? $state['roof_areas'] : [];
    $allAreasHaveDims = $roofAreas !== [];
    foreach ($roofAreas as $ra) {
        if (($ra['width_m'] ?? '') === '' || ($ra['length_m'] ?? '') === '') {
            $allAreasHaveDims = false;
            break;
        }
    }

    if ($state['roof_checked'] && $allAreasHaveDims) {
        try {
            $multiLayout = calculate_multi_roof_layout(
                $roofAreas,
                (string) $panel['length_m'],
                (string) $panel['width_m'],
                (int) $panel['wattage_w'],
                $panelsNeeded,
                (bool) ($state['roof_arrange_together'] ?? false)
            );
            $state['roof_layout'] = $multiLayout;
            $state['roof_3d_scene'] = build_roof_3d_scene_data($multiLayout, (string) $panel['model_name']);

            if (is_array($state['solar_data']) && !empty($state['solar_data']['ok'])) {
                $state['roof_adjusted_generation'] = calculate_roof_adjusted_generation(
                    $multiLayout['installed_capacity_kw'],
                    $state['solar_data']['monthly'],
                    $perfRatio
                );
            } else {
                $state['roof_adjusted_generation'] = null;
            }
        } catch (InvalidArgumentException) {
            $state['roof_checked'] = false;
            $state['roof_layout'] = null;
            $state['roof_3d_scene'] = null;
            $state['roof_adjusted_generation'] = null;
        }
    }

    // Refresh Financial Dashboard & 5/7/10 kW Comparison if user opened/submitted financial analysis
    if (
        $state['financial_completed']
        && is_array($state['billing_entries'])
        && $state['billing_entries'] !== []
        && is_array($state['solar_data'])
        && !empty($state['solar_data']['ok'])
    ) {
        // Build 12-month profile handling optional null reported bills cleanly
        $entriesForProfile = array_map(static function (array $e): array {
            return [
                'month' => (int) $e['month'],
                'year' => (int) $e['year'],
                'kwh' => (string) $e['kwh'],
                'bill_pkr' => $e['bill_pkr'] !== null ? (string) $e['bill_pkr'] : '0.00',
                '_has_reported' => $e['bill_pkr'] !== null,
            ];
        }, $state['billing_entries']);

        $profile = build_twelve_month_consumption_profile($entriesForProfile);
        $reportedFlagByMonth = [];
        foreach ($entriesForProfile as $e) {
            $reportedFlagByMonth[$e['month']] = $e['_has_reported'];
        }
        foreach ($profile['months'] as $mNum => $mRow) {
            if (empty($reportedFlagByMonth[$mNum])) {
                $profile['months'][$mNum]['reported_bill_pkr'] = null;
            }
        }
        $state['consumption_profile'] = $profile;

        $effectivePanelCount = $state['roof_checked'] && is_array($state['roof_layout'])
            ? (int) $state['roof_layout']['recommended_panels']
            : $panelsNeeded;
        $effectiveCapacityKw = $state['roof_checked'] && is_array($state['roof_layout'])
            ? (string) $state['roof_layout']['installed_capacity_kw']
            : $targetActualKw;

        $effectiveGen = calculate_roof_adjusted_generation(
            $effectiveCapacityKw,
            $state['solar_data']['monthly'],
            $perfRatio
        );
        $state['effective_generation'] = $effectiveGen;

        if ($ratesState['complete']) {
            $rates = $ratesState['rates'];
            $monthlyGen = [];
            foreach ($effectiveGen['monthly'] as $mNum => $mRow) {
                $monthlyGen[$mNum] = $mRow['generation_kwh_exact'] ?? $mRow['generation_kwh'];
            }

            $zeroRoofCapacity = $state['roof_checked'] && is_array($state['roof_layout'])
                ? ((int) $state['roof_layout']['panels_that_fit'] === 0)
                : false;

            $state['financial_result'] = calculate_financial_assessment([
                'installed_panel_count' => $effectivePanelCount,
                'roof_has_zero_capacity' => $zeroRoofCapacity,
                'panel_wattage_w' => (int) $panel['wattage_w'],
                'price_per_panel_pkr' => (string) $panel['price_pkr'],
                'install_cost_per_kw_pkr' => $rates['install_cost_per_kw_pkr'],
                'purchase_rate_pkr' => $rates['purchase_rate_pkr'],
                'export_rate_pkr' => $rates['export_rate_pkr'],
                'fixed_monthly_charge_pkr' => $rates['fixed_monthly_charge_pkr'],
                'daytime_share_pct' => (string) $state['daytime_share_pct'],
                'monthly_consumption' => $profile['months'],
                'monthly_generation' => $monthlyGen,
            ]);
        } else {
            $state['financial_result'] = null;
        }

        // Comparison (supports roof-checked cap OR unchecked full 5/7/10 kW comparison)
        $roofCapPanels = ($state['roof_checked'] && is_array($state['roof_layout']))
            ? (int) $state['roof_layout']['panels_that_fit']
            : 999999; // sentinel handled cleanly below when unchecked

        $purchaseRate = $ratesState['complete'] ? $ratesState['rates']['purchase_rate_pkr'] : '0.00';
        $fixedCharge = $ratesState['complete'] ? $ratesState['rates']['fixed_monthly_charge_pkr'] : '0.00';
        $installRate = $ratesState['complete'] ? $ratesState['rates']['install_cost_per_kw_pkr'] : '0.00';
        $baseExportRate = $ratesState['complete'] ? $ratesState['rates']['export_rate_pkr'] : '0.00';
        $baseDaytime = (string) $state['daytime_share_pct'];
        $basePanelPrice = bcadd((string) $panel['price_pkr'], '0', 2);

        $signature = hash('sha256', json_encode([
            'panel_id' => (int) $panel['id'],
            'wattage' => (int) $panel['wattage_w'],
            'panel_price' => $basePanelPrice,
            'roof_checked' => (bool) $state['roof_checked'],
            'roof_fit' => $roofCapPanels,
            'daytime' => $baseDaytime,
            'annual_kwh' => $state['billing_summary']['annual_consumption_kwh'] ?? '0',
            'rates' => $ratesState['rates'],
        ], JSON_THROW_ON_ERROR));

        if (
            !is_array($state['comparison_state'])
            || ($state['comparison_state']['signature'] ?? '') !== $signature
            || !isset($state['comparison_state']['baseline'])
        ) {
            $state['comparison_state'] = [
                'signature' => $signature,
                'baseline' => [
                    'daytime_share_pct' => $baseDaytime,
                    'panel_price_pkr' => $basePanelPrice,
                    'export_rate_pkr' => $baseExportRate,
                ],
                'scenario' => null,
            ];
        }

        $baseline = $state['comparison_state']['baseline'];
        $activeScenario = is_array($state['comparison_state']['scenario'])
            ? $state['comparison_state']['scenario']
            : $baseline;

        $baseParams = [
            'panel_wattage_w' => (int) $panel['wattage_w'],
            'roof_capacity_panels' => $roofCapPanels,
            'performance_ratio' => $perfRatio,
            'monthly_peak_sun_hours' => $state['solar_data']['monthly'],
            'monthly_consumption' => $profile['months'],
            'panel_price_pkr' => $baseline['panel_price_pkr'],
            'export_rate_pkr' => $baseline['export_rate_pkr'],
            'daytime_share_pct' => $baseline['daytime_share_pct'],
            'purchase_rate_pkr' => $purchaseRate,
            'fixed_monthly_charge_pkr' => $fixedCharge,
            'install_cost_per_kw_pkr' => $installRate,
        ];

        $cmpResult = build_system_comparison($baseParams, $activeScenario);
        if (!$state['roof_checked']) {
            foreach (COMPARISON_TARGETS_KW as $tierKw) {
                $cmpResult['options'][$tierKw]['roof_status'] = 'Roof fit not checked';
                $cmpResult['options'][$tierKw]['roof_status_key'] = 'unchecked';
                $cmpResult['options'][$tierKw]['roof_capacity_panels'] = null;
            }
            $cmpResult['identical_notes'] = [];
        }
        $state['comparison_result'] = $cmpResult;
    }

    return ['ratesState' => $ratesState];
}

/**
 * Handle all Solar Planner GET/POST actions cleanly.
 */
function handle_solar_planner_request(
    PDO $pdo,
    string $method,
    array $getData,
    array $postData,
    array $solarConfig,
    ?array &$sessionSlot,
    ?callable $httpFetcher = null
): array {
    $state = planner_ensure_state($sessionSlot);
    $perfRatio = (string) ($solarConfig['performance_ratio'] ?? '0.80');
    $timeoutSeconds = (int) ($solarConfig['nasa_timeout_seconds'] ?? 12);
    $ttlDays = (int) ($solarConfig['cache_ttl_days'] ?? 90);

    $activePanels = list_active_panels($pdo);
    $hasActivePanels = $activePanels !== [];
    $cities = get_supported_cities();

    $errors = [
        'known' => [],
        'choose' => [],
        'choose_rows' => [],
        'roof' => [],
        'roof_areas' => [],
        'roof_area_rows' => [],
        'financial' => [],
        'financial_rows' => [],
        'scenario' => [],
    ];
    $solarError = null;
    $scenarioFormValues = null;

    if (strtoupper($method) !== 'POST') {
        if (isset($getData['mode']) && in_array($getData['mode'], ['known', 'choose'], true)) {
            $state['mode'] = (string) $getData['mode'];
        }
        if (isset($getData['expand'])) {
            if ($getData['expand'] === 'roof') {
                $state['roof_expanded'] = true;
            } elseif ($getData['expand'] === 'financial') {
                $state['financial_expanded'] = true;
            }
        }
        $meta = planner_refresh_results($pdo, $state, $solarConfig);
        $sessionSlot = $state;

        return [
            'state' => $state,
            'activePanels' => $activePanels,
            'hasActivePanels' => $hasActivePanels,
            'cities' => $cities,
            'ratesState' => $meta['ratesState'],
            'errors' => $errors,
            'solarError' => null,
            'scenarioFormValues' => $scenarioFormValues,
            'redirectHash' => null,
        ];
    }

    $action = (string) ($postData['planner_action'] ?? '');
    $redirectHash = null;

    if ($action === 'calculate_known') {
        $state['mode'] = 'known';
        $choice = trim((string) ($postData['target_kw_choice'] ?? ''));
        $customRaw = trim((string) ($postData['custom_target_kw'] ?? ''));
        $state['target_kw_choice'] = in_array($choice, ['5', '7', '10', 'custom'], true) ? $choice : '5';
        $state['custom_target_kw'] = $customRaw;

        if (!$hasActivePanels) {
            $errors['known']['catalog'] = 'No active solar panels are currently configured by an administrator.';
        } else {
            $targetValue = null;
            if (in_array($choice, PLANNER_PRESET_TARGETS_KW, true)) {
                $targetValue = bcadd($choice, '0', 6);
            } elseif ($choice === 'custom') {
                if (
                    !preg_match('/^\d+(?:\.\d{1,2})?$/', $customRaw)
                    || bccomp($customRaw, '0', 2) <= 0
                    || bccomp($customRaw, '500', 2) > 0
                ) {
                    $errors['known']['custom_target_kw'] = 'Enter a positive custom target between 0.01 kW and 500 kW.';
                } else {
                    $targetValue = bcadd($customRaw, '0', 6);
                }
            } else {
                $errors['known']['target_kw_choice'] = 'Please choose 5 kW, 7 kW, 10 kW, or a positive custom target kW.';
            }

            if ($errors['known'] === [] && $targetValue !== null) {
                $state['step1_completed'] = true;
                $state['target_kw_exact'] = $targetValue;
                $disp = rtrim(rtrim(bcadd($targetValue, '0', 2), '0'), '.');
                $state['target_kw_display'] = $disp === '' ? '0' : $disp;
                $state['recommendation_summary'] = null;
                $redirectHash = 'your-result';
            }
        }
    } elseif ($action === 'calculate_choose') {
        $state['mode'] = 'choose';
        $cityKey = strtolower(trim((string) ($postData['city'] ?? '')));
        $state['city_key'] = $cityKey;
        $forceRefresh = !empty($postData['retry_solar']);

        $monthCheck = planner_validate_months($postData['months'] ?? [], false);
        $state['months_rows'] = $monthCheck['rows'];
        $errors['choose_rows'] = $monthCheck['rowErrors'];
        if ($monthCheck['generalError'] !== null) {
            $errors['choose']['months'] = $monthCheck['generalError'];
        }

        $city = find_supported_city($cityKey);
        if ($city === null) {
            $errors['choose']['city'] = 'Please select a supported Pakistani city.';
        }

        if (!$hasActivePanels) {
            $errors['choose']['catalog'] = 'No active solar panels are currently configured by an administrator.';
        }

        if ($errors['choose'] === [] && $errors['choose_rows'] === [] && $city !== null) {
            $solarData = get_monthly_solar_radiation(
                $pdo,
                $city['latitude'],
                $city['longitude'],
                $timeoutSeconds,
                $ttlDays,
                $httpFetcher,
                $forceRefresh
            );

            if (!$solarData['ok']) {
                $solarError = (string) ($solarData['error'] ?? 'Solar radiation data could not be retrieved from NASA POWER.');
            } else {
                $billingEntries = $monthCheck['entries'];
                $billingInputForSummary = array_map(static fn(array $e): array => [
                    'month' => $e['month'],
                    'year' => $e['year'],
                    'kwh' => $e['kwh'],
                    'bill_pkr' => '0.00',
                ], $billingEntries);
                $billingSummary = summarize_billing_months($billingInputForSummary);

                $panel = planner_resolve_panel($pdo, $state);
                try {
                    $assessment = calculate_solar_assessment(
                        $billingSummary['annual_consumption_exact'],
                        $solarData['monthly'],
                        $perfRatio,
                        (int) $panel['wattage_w'],
                        (string) $panel['price_pkr']
                    );

                    $state['step1_completed'] = true;
                    $state['city'] = $city;
                    $state['billing_entries'] = $billingEntries;
                    $state['billing_summary'] = $billingSummary;
                    $state['solar_data'] = $solarData;
                    $state['target_kw_exact'] = $assessment['demand_target_kw_exact'];
                    $state['target_kw_display'] = $assessment['demand_target_kw'];
                    $state['recommendation_summary'] = [
                        'has_positive_demand' => $assessment['has_positive_demand'],
                        'annual_consumption_kwh' => $assessment['annual_consumption_kwh'],
                        'average_monthly_kwh' => $billingSummary['average_monthly_kwh'],
                        'month_count' => $billingSummary['month_count'],
                        'is_extrapolated' => $billingSummary['is_extrapolated'],
                        'annual_yield_per_kw' => $assessment['annual_yield_per_kw'],
                        'performance_ratio' => $assessment['performance_ratio'],
                        'demand_target_kw' => $assessment['demand_target_kw'],
                    ];
                    $redirectHash = 'your-result';
                } catch (InvalidArgumentException $exc) {
                    $solarError = $exc->getMessage();
                }
            }
        }
    } elseif ($action === 'calculate_roof') {
        $state['roof_expanded'] = true;
        $panelIdRaw = trim((string) ($postData['panel_id'] ?? ''));
        $state['selected_panel_id'] = $panelIdRaw;

        $selectedPanel = null;
        if ($panelIdRaw === '' || !ctype_digit($panelIdRaw) || (int) $panelIdRaw <= 0) {
            $errors['roof']['panel_id'] = 'Please select an active solar panel model.';
        } else {
            $found = find_panel_by_id($pdo, (int) $panelIdRaw);
            if ($found === null || (int) $found['is_active'] !== 1) {
                $errors['roof']['panel_id'] = 'The selected solar panel is unavailable. Please choose an active panel.';
            } else {
                $selectedPanel = $found;
                $state['selected_panel'] = $found;
            }
        }

        $arrangeTogether = !empty($postData['arrange_together']);
        $state['roof_arrange_together'] = $arrangeTogether;

        // Accept multi-roof array OR backward-compatible single-roof POST payload
        $rawAreas = [];
        if (isset($postData['roof_areas']) && is_array($postData['roof_areas'])) {
            foreach ($postData['roof_areas'] as $a) {
                if (is_array($a)) {
                    $rawAreas[] = $a;
                }
            }
        } elseif (isset($postData['roof_width_m']) || isset($postData['roof_length_m'])) {
            $rawAreas[] = [
                'name' => 'Main Roof',
                'width_m' => $postData['roof_width_m'] ?? '',
                'length_m' => $postData['roof_length_m'] ?? '',
                'obstructions' => $postData['obstructions'] ?? [],
                'arrange_x_m' => '0',
                'arrange_y_m' => '0',
                'arrange_rotation_deg' => '0',
                'arrange_height_m' => '3',
            ];
        }

        if ($rawAreas === []) {
            $rawAreas[] = planner_default_roof_area('Main Roof', '0');
            $errors['roof']['areas'] = 'Please provide at least one installation roof area.';
        }

        $preservedAreas = [];
        $validatedAreas = [];
        $runningOffsetX = 0.0;

        foreach ($rawAreas as $aIdx => $rawA) {
            $aErr = [];
            $obsRowErrs = [];
            $areaNum = $aIdx + 1;

            $nameStr = trim((string) ($rawA['name'] ?? ''));
            $wRaw = trim((string) ($rawA['width_m'] ?? ''));
            $lRaw = trim((string) ($rawA['length_m'] ?? ''));
            $axRaw = trim((string) ($rawA['arrange_x_m'] ?? (string) round($runningOffsetX, 2)));
            $ayRaw = trim((string) ($rawA['arrange_y_m'] ?? '0'));
            $arotRaw = trim((string) ($rawA['arrange_rotation_deg'] ?? '0'));
            $ahRaw = trim((string) ($rawA['arrange_height_m'] ?? '3'));

            $preservedObs = [];
            if (is_array($rawA['obstructions'] ?? null)) {
                foreach ($rawA['obstructions'] as $obs) {
                    if (!is_array($obs)) {
                        continue;
                    }
                    $preservedObs[] = [
                        'label' => trim((string) ($obs['label'] ?? '')),
                        'width_m' => trim((string) ($obs['width_m'] ?? '')),
                        'length_m' => trim((string) ($obs['length_m'] ?? '')),
                        'left_m' => trim((string) ($obs['left_m'] ?? '')),
                        'top_m' => trim((string) ($obs['top_m'] ?? '')),
                    ];
                }
            }

            $preservedAreas[] = [
                'name' => $nameStr,
                'width_m' => $wRaw,
                'length_m' => $lRaw,
                'obstructions' => $preservedObs,
                'arrange_x_m' => $axRaw,
                'arrange_y_m' => $ayRaw,
                'arrange_rotation_deg' => $arotRaw,
                'arrange_height_m' => $ahRaw,
            ];

            if ($nameStr === '') {
                $aErr['name'] = 'Enter a name for this roof area (e.g. Main Roof).';
            } elseif (mb_strlen($nameStr) > 60) {
                $aErr['name'] = 'Roof area name must be 60 characters or fewer.';
            }

            $rwDec = parse_roof_decimal($wRaw, ROOF_MEASUREMENT_PRECISION_DECIMALS);
            if ($rwDec === null || bccomp($rwDec, '0', 3) <= 0 || bccomp($rwDec, '999.999', 3) > 0) {
                $aErr['width_m'] = 'Roof width must be positive in metres (up to 3 decimal places).';
            }
            $rlDec = parse_roof_decimal($lRaw, ROOF_MEASUREMENT_PRECISION_DECIMALS);
            if ($rlDec === null || bccomp($rlDec, '0', 3) <= 0 || bccomp($rlDec, '999.999', 3) > 0) {
                $aErr['length_m'] = 'Roof length must be positive in metres (up to 3 decimal places).';
            }

            // Optional Arrange Roofs Together fields
            $axDec = '0.000';
            $ayDec = '0.000';
            $arotInt = 0;
            $ahDec = '3.000';
            if ($arrangeTogether) {
                if (!preg_match('/^-?\d+(?:\.\d{1,3})?$/', $axRaw) || bccomp($axRaw, '-200', 3) < 0 || bccomp($axRaw, '200', 3) > 0) {
                    $aErr['arrange_x_m'] = 'Plan X offset must be between -200 and 200 m.';
                } else {
                    $axDec = bcadd($axRaw, '0', 3);
                }
                if (!preg_match('/^-?\d+(?:\.\d{1,3})?$/', $ayRaw) || bccomp($ayRaw, '-200', 3) < 0 || bccomp($ayRaw, '200', 3) > 0) {
                    $aErr['arrange_y_m'] = 'Plan Y offset must be between -200 and 200 m.';
                } else {
                    $ayDec = bcadd($ayRaw, '0', 3);
                }
                if (!in_array($arotRaw, ['0', '90', '180', '270'], true)) {
                    $aErr['arrange_rotation_deg'] = 'Rotation must be 0, 90, 180, or 270 degrees.';
                } else {
                    $arotInt = (int) $arotRaw;
                }
                $ahParsed = parse_roof_decimal($ahRaw, ROOF_MEASUREMENT_PRECISION_DECIMALS);
                if ($ahParsed === null || bccomp($ahParsed, '0', 3) < 0 || bccomp($ahParsed, '100', 3) > 0) {
                    $aErr['arrange_height_m'] = 'Height above ground must be 0 to 100 m.';
                } else {
                    $ahDec = $ahParsed;
                }
            } else {
                $axDec = bcadd(number_format($runningOffsetX, 3, '.', ''), '0', 3);
                $runningOffsetX += ($rwDec !== null ? ((float) $rwDec + 2.0) : 8.0);
            }

            $rwMm = $rwDec !== null ? metres_to_mm($rwDec, "roof_areas[{$aIdx}].width_m") : 0;
            $rlMm = $rlDec !== null ? metres_to_mm($rlDec, "roof_areas[{$aIdx}].length_m") : 0;

            $validatedObs = [];
            foreach ($preservedObs as $oIdx => $obs) {
                $rErr = [];
                $obsNum = $oIdx + 1;
                if (mb_strlen($obs['label']) > 60) {
                    $rErr['label'] = 'Label must be 60 characters or fewer.';
                }
                $wDec = parse_roof_decimal($obs['width_m'], ROOF_MEASUREMENT_PRECISION_DECIMALS);
                if ($wDec === null || bccomp($wDec, '0', 3) <= 0) {
                    $rErr['width_m'] = 'Width must be greater than 0 m.';
                }
                $lDec = parse_roof_decimal($obs['length_m'], ROOF_MEASUREMENT_PRECISION_DECIMALS);
                if ($lDec === null || bccomp($lDec, '0', 3) <= 0) {
                    $rErr['length_m'] = 'Length must be greater than 0 m.';
                }
                $leftDec = parse_roof_decimal($obs['left_m'], ROOF_MEASUREMENT_PRECISION_DECIMALS);
                if ($leftDec === null || bccomp($leftDec, '0', 3) < 0) {
                    $rErr['left_m'] = 'Left offset must be 0 m or greater.';
                }
                $topDec = parse_roof_decimal($obs['top_m'], ROOF_MEASUREMENT_PRECISION_DECIMALS);
                if ($topDec === null || bccomp($topDec, '0', 3) < 0) {
                    $rErr['top_m'] = 'Top offset must be 0 m or greater.';
                }

                if ($rErr === [] && $rwMm > 0 && $rlMm > 0) {
                    $wMm = metres_to_mm($wDec, 'ow');
                    $lMm = metres_to_mm($lDec, 'ol');
                    $leftMm = metres_to_mm($leftDec, 'ox');
                    $topMm = metres_to_mm($topDec, 'oy');
                    if ($leftMm + $wMm > $rwMm) {
                        $rErr['bounds_x'] = "Obstruction #{$obsNum} extends past {$nameStr}'s right edge.";
                    }
                    if ($topMm + $lMm > $rlMm) {
                        $rErr['bounds_y'] = "Obstruction #{$obsNum} extends past {$nameStr}'s bottom edge.";
                    }
                }

                if ($rErr !== []) {
                    $obsRowErrs[$oIdx] = $rErr;
                } else {
                    $validatedObs[] = [
                        'label' => $obs['label'] !== '' ? $obs['label'] : "Obstruction #{$obsNum}",
                        'width_m' => $wDec,
                        'length_m' => $lDec,
                        'left_m' => $leftDec,
                        'top_m' => $topDec,
                    ];
                }
            }

            if ($obsRowErrs !== []) {
                $errors['roof_area_rows'][$aIdx] = $obsRowErrs;
                $aErr['obstructions'] = "Fix highlighted obstructions on Roof Area #{$areaNum}.";
            }

            if ($aErr !== []) {
                $errors['roof_areas'][$aIdx] = $aErr;
            } else {
                $validatedAreas[] = [
                    'name' => $nameStr,
                    'width_m' => $rwDec,
                    'length_m' => $rlDec,
                    'obstructions' => $validatedObs,
                    'arrange_x_m' => $axDec,
                    'arrange_y_m' => $ayDec,
                    'arrange_rotation_deg' => $arotInt,
                    'arrange_height_m' => $ahDec,
                ];
            }
        }

        $state['roof_areas'] = $preservedAreas;
        if ($preservedAreas !== []) {
            $state['roof_inputs'] = [
                'roof_width_m' => $preservedAreas[0]['width_m'],
                'roof_length_m' => $preservedAreas[0]['length_m'],
                'obstructions' => $preservedAreas[0]['obstructions'],
            ];
        }

        if ($errors['roof_areas'] !== [] || $errors['roof_area_rows'] !== []) {
            $errors['roof']['areas'] = 'Please review the highlighted roof area or obstruction measurements below.';
        }

        if ($errors['roof'] === [] && $errors['roof_areas'] === [] && $errors['roof_area_rows'] === [] && $selectedPanel !== null && $state['step1_completed']) {
            $state['roof_areas'] = $validatedAreas;
            $state['roof_checked'] = true;
            $redirectHash = 'roof-result';
        }
    } elseif ($action === 'calculate_financial') {
        $state['financial_expanded'] = true;

        $panelIdRaw = trim((string) ($postData['panel_id'] ?? $state['selected_panel_id'] ?? ''));
        $state['selected_panel_id'] = $panelIdRaw;
        $selectedPanel = null;
        if ($panelIdRaw === '' || !ctype_digit($panelIdRaw) || (int) $panelIdRaw <= 0) {
            $errors['financial']['panel_id'] = 'Please select an active solar panel model.';
        } else {
            $found = find_panel_by_id($pdo, (int) $panelIdRaw);
            if ($found === null || (int) $found['is_active'] !== 1) {
                $errors['financial']['panel_id'] = 'Selected solar panel is unavailable.';
            } else {
                $selectedPanel = $found;
                $state['selected_panel'] = $found;
            }
        }

        $dayRaw = trim((string) ($postData['daytime_share_pct'] ?? DEFAULT_DAYTIME_SHARE_PCT));
        if (
            !preg_match('/^\d+(?:\.\d{1,2})?$/', $dayRaw)
            || bccomp($dayRaw, '0', 2) < 0
            || bccomp($dayRaw, '100', 2) > 0
        ) {
            $errors['financial']['daytime_share_pct'] = 'Daytime electricity use must be between 0% and 100%.';
        } else {
            $dayNorm = bcadd($dayRaw, '0', 2);
            $state['daytime_share_pct'] = str_ends_with($dayNorm, '.00') ? substr($dayNorm, 0, -3) : $dayNorm;
        }

        // Reuse city & consumption if already collected from Step 1 ('choose'), otherwise validate newly entered ones
        $needCity = !is_array($state['city']);
        $needMonths = !is_array($state['billing_entries']) || $state['billing_entries'] === [];

        if ($needCity || isset($postData['city'])) {
            $cityKey = strtolower(trim((string) ($postData['city'] ?? ($state['city_key'] ?? ''))));
            $state['city_key'] = $cityKey;
            $city = find_supported_city($cityKey);
            if ($city === null) {
                $errors['financial']['city'] = 'Please select a supported Pakistani city.';
            } else {
                $state['city'] = $city;
            }
        }

        if ($needMonths || isset($postData['months'])) {
            $monthCheck = planner_validate_months($postData['months'] ?? [], true);
            $state['months_rows'] = $monthCheck['rows'];
            $errors['financial_rows'] = $monthCheck['rowErrors'];
            if ($monthCheck['generalError'] !== null) {
                $errors['financial']['months'] = $monthCheck['generalError'];
            } elseif ($monthCheck['entries'] !== []) {
                $state['billing_entries'] = $monthCheck['entries'];
                $summaryInput = array_map(static fn(array $e): array => [
                    'month' => $e['month'],
                    'year' => $e['year'],
                    'kwh' => $e['kwh'],
                    'bill_pkr' => $e['bill_pkr'] ?? '0.00',
                ], $monthCheck['entries']);
                $state['billing_summary'] = summarize_billing_months($summaryInput);
            }
        } elseif (isset($postData['reported_bills']) && is_array($postData['reported_bills'])) {
            // Optional bill amounts supplied for already-entered Step 1 consumption months
            foreach ($state['billing_entries'] as $eIdx => $entry) {
                $mKey = (string) $entry['month'];
                $billStr = trim((string) ($postData['reported_bills'][$mKey] ?? ''));
                if ($billStr === '') {
                    $state['billing_entries'][$eIdx]['bill_pkr'] = null;
                } elseif (!preg_match('/^\d+(?:\.\d{1,2})?$/', $billStr) || bccomp($billStr, '0', 2) < 0) {
                    $errors['financial']['reported_bills'] = 'Reported bills (PKR) must be 0 or greater.';
                } else {
                    $state['billing_entries'][$eIdx]['bill_pkr'] = bcadd($billStr, '0', 2);
                }
            }
        }

        if (
            $errors['financial'] === []
            && $errors['financial_rows'] === []
            && is_array($state['city'])
            && $state['billing_entries'] !== []
            && $selectedPanel !== null
        ) {
            if (!is_array($state['solar_data']) || empty($state['solar_data']['ok']) || !empty($postData['retry_solar'])) {
                $solarData = get_monthly_solar_radiation(
                    $pdo,
                    $state['city']['latitude'],
                    $state['city']['longitude'],
                    $timeoutSeconds,
                    $ttlDays,
                    $httpFetcher,
                    !empty($postData['retry_solar'])
                );
                if (!$solarData['ok']) {
                    $solarError = (string) ($solarData['error'] ?? 'Solar radiation data unavailable.');
                } else {
                    $state['solar_data'] = $solarData;
                }
            }

            if ($solarError === null) {
                $state['financial_completed'] = true;
                $redirectHash = 'financial-result';
            }
        }
    } elseif ($action === 'scenario_apply' || $action === 'scenario_reset') {
        $state['financial_expanded'] = true;
        if ($action === 'scenario_reset') {
            if (is_array($state['comparison_state'])) {
                $state['comparison_state']['scenario'] = null;
            }
            $redirectHash = 'comparison-section';
        } else {
            $submitted = [
                'daytime_share_pct' => trim((string) ($postData['daytime_share_pct'] ?? '')),
                'panel_price_pkr' => trim((string) ($postData['panel_price_pkr'] ?? '')),
                'export_rate_pkr' => trim((string) ($postData['export_rate_pkr'] ?? '')),
            ];
            $validation = validate_comparison_scenario($submitted);
            $errors['scenario'] = $validation['errors'];
            $scenarioFormValues = $submitted;

            if ($errors['scenario'] === [] && is_array($state['comparison_state'])) {
                $state['comparison_state']['scenario'] = $validation['data'];
                $redirectHash = 'comparison-section';
            }
        }
    } elseif ($action === 'open_optional') {
        $which = (string) ($postData['which'] ?? '');
        if ($which === 'roof') {
            $state['roof_expanded'] = true;
            $redirectHash = 'roof-fit-section';
        } elseif ($which === 'financial') {
            $state['financial_expanded'] = true;
            $redirectHash = 'financial-section';
        }
    }

    $meta = planner_refresh_results($pdo, $state, $solarConfig);
    $sessionSlot = $state;

    return [
        'state' => $state,
        'activePanels' => $activePanels,
        'hasActivePanels' => $hasActivePanels,
        'cities' => $cities,
        'ratesState' => $meta['ratesState'],
        'errors' => $errors,
        'solarError' => $solarError,
        'scenarioFormValues' => $scenarioFormValues,
        'redirectHash' => $redirectHash,
    ];
}
