<?php
declare(strict_types=1);

require_once __DIR__ . '/panel_repository.php';
require_once __DIR__ . '/rates_repository.php';
require_once __DIR__ . '/system_comparison_calculator.php';

/**
 * Validate scenario overrides and isolate comparison state from admin DB & original assessment.
 */
function validate_comparison_scenario(array $input): array
{
    $errors = [];
    $data = [];

    $dayRaw = trim((string) ($input['daytime_share_pct'] ?? ''));
    if (
        !preg_match('/^\d+(?:\.\d{1,2})?$/', $dayRaw)
        || bccomp($dayRaw, '0', 2) < 0
        || bccomp($dayRaw, '100', 2) > 0
    ) {
        $errors['daytime_share_pct'] = 'Daytime electricity use must be between 0% and 100%.';
    } else {
        $dayVal = bcadd($dayRaw, '0', 2);
        $data['daytime_share_pct'] = str_ends_with($dayVal, '.00') ? substr($dayVal, 0, -3) : $dayVal;
    }

    $priceRaw = trim((string) ($input['panel_price_pkr'] ?? ''));
    if (
        !preg_match('/^\d+(?:\.\d{1,2})?$/', $priceRaw)
        || bccomp($priceRaw, '0', 2) < 0
        || bccomp($priceRaw, '9999999999.99', 2) > 0
    ) {
        $errors['panel_price_pkr'] = 'Panel price must be a non-negative PKR amount (0 or greater).';
    } else {
        $data['panel_price_pkr'] = bcadd($priceRaw, '0', 2);
    }

    $exportRaw = trim((string) ($input['export_rate_pkr'] ?? ''));
    if (
        !preg_match('/^\d+(?:\.\d{1,2})?$/', $exportRaw)
        || bccomp($exportRaw, '0', 2) < 0
        || bccomp($exportRaw, '99999999.99', 2) > 0
    ) {
        $errors['export_rate_pkr'] = 'Export rate must be a non-negative PKR/kWh value (0 or greater).';
    } else {
        $data['export_rate_pkr'] = bcadd($exportRaw, '0', 2);
    }

    return [
        'errors' => $errors,
        'data' => $data,
    ];
}

function handle_comparison_request(
    PDO $pdo,
    string $method,
    array $postData,
    array $sessionAssessment,
    array $roofFit,
    ?array &$comparisonSessionState
): array {
    $panel = $roofFit['panel'];
    $freshPanel = find_panel_by_id($pdo, (int) $panel['id']);
    if ($freshPanel !== null) {
        $panel = $freshPanel;
    }

    $ratesState = get_system_rates($pdo);
    $consumptionProfile = build_twelve_month_consumption_profile($sessionAssessment['entries']);

    $baseDaytime = (string) ($sessionAssessment['daytime_share_pct'] ?? DEFAULT_DAYTIME_SHARE_PCT);
    $basePanelPrice = bcadd((string) $panel['price_pkr'], '0', 2);
    $baseExportRate = $ratesState['complete'] ? $ratesState['rates']['export_rate_pkr'] : '0.00';
    $purchaseRate = $ratesState['complete'] ? $ratesState['rates']['purchase_rate_pkr'] : '0.00';
    $fixedCharge = $ratesState['complete'] ? $ratesState['rates']['fixed_monthly_charge_pkr'] : '0.00';
    $installRate = $ratesState['complete'] ? $ratesState['rates']['install_cost_per_kw_pkr'] : '0.00';

    $signature = hash('sha256', json_encode([
        'panel_id' => (int) $panel['id'],
        'wattage' => (int) $panel['wattage_w'],
        'panel_price' => $basePanelPrice,
        'roof_fit' => (int) $roofFit['layout']['panels_that_fit'],
        'daytime' => $baseDaytime,
        'annual_kwh' => $sessionAssessment['assessment']['annual_consumption_kwh'],
        'rates' => $ratesState['rates'],
    ], JSON_THROW_ON_ERROR));

    if (
        !is_array($comparisonSessionState)
        || ($comparisonSessionState['signature'] ?? '') !== $signature
        || !isset($comparisonSessionState['baseline'])
    ) {
        $comparisonSessionState = [
            'signature' => $signature,
            'baseline' => [
                'daytime_share_pct' => $baseDaytime,
                'panel_price_pkr' => $basePanelPrice,
                'export_rate_pkr' => $baseExportRate,
            ],
            'scenario' => null,
        ];
    }

    $baseline = $comparisonSessionState['baseline'];
    $activeScenario = is_array($comparisonSessionState['scenario'])
        ? $comparisonSessionState['scenario']
        : $baseline;

    $formValues = $activeScenario;
    $errors = [];

    if (strtoupper($method) === 'POST' && $ratesState['complete']) {
        $action = (string) ($postData['scenario_action'] ?? 'apply');
        if ($action === 'reset') {
            $comparisonSessionState['scenario'] = null;
            $activeScenario = $baseline;
            $formValues = $baseline;
        } else {
            $submitted = [
                'daytime_share_pct' => trim((string) ($postData['daytime_share_pct'] ?? '')),
                'panel_price_pkr' => trim((string) ($postData['panel_price_pkr'] ?? '')),
                'export_rate_pkr' => trim((string) ($postData['export_rate_pkr'] ?? '')),
            ];
            $validation = validate_comparison_scenario($submitted);
            $errors = $validation['errors'];
            $formValues = $submitted;

            if ($errors === []) {
                $comparisonSessionState['scenario'] = $validation['data'];
                $activeScenario = $validation['data'];
                $formValues = $validation['data'];
            }
        }
    }

    $baseParams = [
        'panel_wattage_w' => (int) $panel['wattage_w'],
        'roof_capacity_panels' => (int) $roofFit['layout']['panels_that_fit'],
        'performance_ratio' => $sessionAssessment['assessment']['performance_ratio'],
        'monthly_peak_sun_hours' => $sessionAssessment['solar_data']['monthly'],
        'monthly_consumption' => $consumptionProfile['months'],
        'panel_price_pkr' => $baseline['panel_price_pkr'],
        'export_rate_pkr' => $baseline['export_rate_pkr'],
        'daytime_share_pct' => $baseline['daytime_share_pct'],
        'purchase_rate_pkr' => $purchaseRate,
        'fixed_monthly_charge_pkr' => $fixedCharge,
        'install_cost_per_kw_pkr' => $installRate,
    ];

    $comparison = build_system_comparison($baseParams, $activeScenario);

    return [
        'panel' => $panel,
        'ratesState' => $ratesState,
        'readonlyAssumptions' => [
            'purchase_rate_pkr' => $purchaseRate,
            'fixed_monthly_charge_pkr' => $fixedCharge,
            'install_cost_per_kw_pkr' => $installRate,
        ],
        'baseline' => $baseline,
        'activeScenario' => $activeScenario,
        'formValues' => $formValues,
        'errors' => $errors,
        'comparison' => $comparison,
    ];
}
