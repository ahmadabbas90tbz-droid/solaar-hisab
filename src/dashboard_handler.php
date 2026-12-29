<?php
declare(strict_types=1);

require_once __DIR__ . '/panel_repository.php';
require_once __DIR__ . '/rates_repository.php';
require_once __DIR__ . '/financial_calculator.php';

/**
 * Assemble unified Phase 4 dashboard state without making any NASA POWER requests.
 */
function handle_dashboard_request(
    PDO $pdo,
    string $method,
    array $postData,
    array &$sessionAssessment,
    array $roofFit
): array {
    $daytimeError = null;
    $daytimeSharePct = (string) ($sessionAssessment['daytime_share_pct'] ?? DEFAULT_DAYTIME_SHARE_PCT);

    if (strtoupper($method) === 'POST') {
        $rawPct = trim((string) ($postData['daytime_share_pct'] ?? ''));
        if (
            !preg_match('/^\d+(?:\.\d{1,2})?$/', $rawPct)
            || bccomp($rawPct, '0', 2) < 0
            || bccomp($rawPct, '100', 2) > 0
        ) {
            $daytimeError = 'Daytime electricity use percentage must be between 0% and 100%.';
        } else {
            $normalizedPct = bcadd($rawPct, '0', 2);
            if (str_ends_with($normalizedPct, '.00')) {
                $normalizedPct = substr($normalizedPct, 0, -3);
            }
            $daytimeSharePct = $normalizedPct;
            $sessionAssessment['daytime_share_pct'] = $normalizedPct;
        }
    }

    // Fetch current panel price from MySQL (falling back to session snapshot only if deleted)
    $panel = $roofFit['panel'];
    $freshPanel = find_panel_by_id($pdo, (int) $panel['id']);
    if ($freshPanel !== null) {
        $panel = $freshPanel;
    }

    $ratesState = get_system_rates($pdo);
    $financial = null;
    $consumptionProfile = build_twelve_month_consumption_profile($sessionAssessment['entries']);

    if ($ratesState['complete']) {
        $rates = $ratesState['rates'];
        $monthlyGen = [];
        foreach ($roofFit['adjusted_generation']['monthly'] as $mNum => $mRow) {
            $monthlyGen[$mNum] = $mRow['generation_kwh_exact'] ?? $mRow['generation_kwh'];
        }

        $financial = calculate_financial_assessment([
            'installed_panel_count' => (int) $roofFit['layout']['recommended_panels'],
            'roof_has_zero_capacity' => ((int) $roofFit['layout']['panels_that_fit'] === 0),
            'panel_wattage_w' => (int) $panel['wattage_w'],
            'price_per_panel_pkr' => (string) $panel['price_pkr'],
            'install_cost_per_kw_pkr' => $rates['install_cost_per_kw_pkr'],
            'purchase_rate_pkr' => $rates['purchase_rate_pkr'],
            'export_rate_pkr' => $rates['export_rate_pkr'],
            'fixed_monthly_charge_pkr' => $rates['fixed_monthly_charge_pkr'],
            'daytime_share_pct' => $daytimeSharePct,
            'monthly_consumption' => $consumptionProfile['months'],
            'monthly_generation' => $monthlyGen,
        ]);
    }

    return [
        'panel' => $panel,
        'daytimeSharePct' => $daytimeSharePct,
        'daytimeError' => $daytimeError,
        'ratesState' => $ratesState,
        'consumptionProfile' => $consumptionProfile,
        'financial' => $financial,
    ];
}
