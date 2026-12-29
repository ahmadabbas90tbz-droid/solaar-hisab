<?php
declare(strict_types=1);

require_once __DIR__ . '/sizing_calculator.php';
require_once __DIR__ . '/roof_layout_calculator.php';
require_once __DIR__ . '/financial_calculator.php';

/**
 * Phase 5: Side-by-side 5, 7, and 10 kW system comparison engine.
 *
 * Reuses Phase 1 panel sizing, Phase 3 roof capacity, Phase 2 solar yields,
 * and Phase 4 monthly-to-annual financial modeling.
 */

const COMPARISON_TARGETS_KW = [5, 7, 10];

function evaluate_comparison_targets(array $params): array
{
    $panelWattageW = (int) ($params['panel_wattage_w'] ?? 0);
    $roofCapacityPanels = max(0, (int) ($params['roof_capacity_panels'] ?? 0));
    $performanceRatio = $params['performance_ratio'] ?? '0.80';
    $monthlyPsh = $params['monthly_peak_sun_hours'];
    $monthlyConsumption = $params['monthly_consumption'];
    $panelPricePkr = normalize_decimal_string($params['panel_price_pkr'], 2, 'panel_price_pkr');
    $exportRatePkr = normalize_decimal_string($params['export_rate_pkr'], 2, 'export_rate_pkr');
    $daytimeSharePct = normalize_decimal_string($params['daytime_share_pct'], 4, 'daytime_share_pct');
    $purchaseRatePkr = normalize_decimal_string($params['purchase_rate_pkr'], 2, 'purchase_rate_pkr');
    $fixedChargePkr = normalize_decimal_string($params['fixed_monthly_charge_pkr'], 2, 'fixed_monthly_charge_pkr');
    $installRatePkr = normalize_decimal_string($params['install_cost_per_kw_pkr'], 2, 'install_cost_per_kw_pkr');

    $options = [];
    foreach (COMPARISON_TARGETS_KW as $targetKw) {
        $sizing = calculate_panel_sizing($targetKw, $panelWattageW, $panelPricePkr);
        $panelsNeeded = $sizing['panel_count'];
        $targetCapacityKw = $sizing['actual_capacity_kw'];
        $panelsToInstall = min($panelsNeeded, $roofCapacityPanels);
        $installedCapacityKw = bcdiv(
            bcmul((string) $panelsToInstall, (string) $panelWattageW, 0),
            '1000',
            2
        );

        if ($roofCapacityPanels === 0) {
            $roofStatus = 'No panels fit';
            $roofStatusKey = 'no_fit';
        } elseif ($panelsNeeded > $roofCapacityPanels) {
            $roofStatus = 'Limited by roof';
            $roofStatusKey = 'limited';
        } else {
            $roofStatus = 'Target fits';
            $roofStatusKey = 'fits';
        }

        $generation = calculate_roof_adjusted_generation(
            $installedCapacityKw,
            $monthlyPsh,
            $performanceRatio
        );
        $monthlyGen = [];
        foreach ($generation['monthly'] as $mNum => $mRow) {
            $monthlyGen[$mNum] = $mRow['generation_kwh_exact'] ?? $mRow['generation_kwh'];
        }

        $financial = calculate_financial_assessment([
            'installed_panel_count' => $panelsToInstall,
            'panel_wattage_w' => $panelWattageW,
            'price_per_panel_pkr' => $panelPricePkr,
            'install_cost_per_kw_pkr' => $installRatePkr,
            'purchase_rate_pkr' => $purchaseRatePkr,
            'export_rate_pkr' => $exportRatePkr,
            'fixed_monthly_charge_pkr' => $fixedChargePkr,
            'daytime_share_pct' => $daytimeSharePct,
            'monthly_consumption' => $monthlyConsumption,
            'monthly_generation' => $monthlyGen,
        ]);

        $options[$targetKw] = [
            'target_kw' => $targetKw,
            'target_label' => "{$targetKw} kW",
            'panels_needed' => $panelsNeeded,
            'target_capacity_kw' => $targetCapacityKw,
            'roof_capacity_panels' => $roofCapacityPanels,
            'panels_to_install' => $panelsToInstall,
            'installed_capacity_kw' => $installedCapacityKw,
            'roof_status' => $roofStatus,
            'roof_status_key' => $roofStatusKey,
            'generation' => $generation,
            'financial' => $financial,
        ];
    }

    return $options;
}

function format_natural_list(array $items): string
{
    $count = count($items);
    if ($count === 0) {
        return '';
    }
    if ($count === 1) {
        return $items[0];
    }
    if ($count === 2) {
        return $items[0] . ' and ' . $items[1];
    }
    $last = array_pop($items);
    return implode(', ', $items) . ', and ' . $last;
}

/**
 * Compare baseline vs. scenario across 5, 7, and 10 kW targets, computing deltas,
 * identical roof-limited explanations, and tie-aware summary rankings.
 */
function build_system_comparison(array $baseParams, array $scenarioOverrides): array
{
    $baselineOptions = evaluate_comparison_targets($baseParams);

    $scenarioParams = array_merge($baseParams, [
        'daytime_share_pct' => $scenarioOverrides['daytime_share_pct'],
        'panel_price_pkr' => $scenarioOverrides['panel_price_pkr'],
        'export_rate_pkr' => $scenarioOverrides['export_rate_pkr'],
    ]);
    $scenarioOptions = evaluate_comparison_targets($scenarioParams);

    $isScenarioModified = (
        bccomp(
            normalize_decimal_string($scenarioOverrides['daytime_share_pct'], 2, 's_day'),
            normalize_decimal_string($baseParams['daytime_share_pct'], 2, 'b_day'),
            2
        ) !== 0
        || bccomp(
            normalize_decimal_string($scenarioOverrides['panel_price_pkr'], 2, 's_price'),
            normalize_decimal_string($baseParams['panel_price_pkr'], 2, 'b_price'),
            2
        ) !== 0
        || bccomp(
            normalize_decimal_string($scenarioOverrides['export_rate_pkr'], 2, 's_exp'),
            normalize_decimal_string($baseParams['export_rate_pkr'], 2, 'b_exp'),
            2
        ) !== 0
    );

    foreach (COMPARISON_TARGETS_KW as $targetKw) {
        $baseInv = $baselineOptions[$targetKw]['financial']['investment']['total_upfront_investment_pkr'];
        $scenInv = $scenarioOptions[$targetKw]['financial']['investment']['total_upfront_investment_pkr'];
        $baseSav = $baselineOptions[$targetKw]['financial']['annual']['estimated_annual_savings_pkr'];
        $scenSav = $scenarioOptions[$targetKw]['financial']['annual']['estimated_annual_savings_pkr'];

        $scenarioOptions[$targetKw]['baseline_upfront_investment_pkr'] = $baseInv;
        $scenarioOptions[$targetKw]['baseline_annual_savings_pkr'] = $baseSav;
        $scenarioOptions[$targetKw]['delta_upfront_investment_pkr'] = bcsub($scenInv, $baseInv, 2);
        $scenarioOptions[$targetKw]['delta_annual_savings_pkr'] = bcsub($scenSav, $baseSav, 2);
    }

    // Explain identical installations caused by the same roof capacity limit
    $identicalNotes = [];
    $byInstallCount = [];
    foreach ($scenarioOptions as $opt) {
        if ($opt['panels_to_install'] > 0 && $opt['roof_status_key'] === 'limited') {
            $byInstallCount[$opt['panels_to_install']][] = $opt;
        }
    }
    foreach ($byInstallCount as $panelCount => $group) {
        if (count($group) >= 2) {
            $labels = array_map(static fn(array $o): string => $o['target_label'], $group);
            $kw = $group[0]['installed_capacity_kw'];
            $identicalNotes[] = sprintf(
                'Both the %s options are limited to %d panels on this roof, so both are calculated as %s kW with identical generation, investment, savings, ROI, and payback.',
                format_natural_list($labels),
                $panelCount,
                $kw
            );
        }
    }

    // Summary: highest annual savings (tie-aware, roof-limit label visible)
    $highestSavingsSummary = 'No positive annual savings achieved under these assumptions.';
    $bestSavVal = null;
    $bestSavTiers = [];
    foreach ($scenarioOptions as $opt) {
        if ($opt['panels_to_install'] <= 0) {
            continue;
        }
        $sav = $opt['financial']['annual']['estimated_annual_savings_pkr'];
        if (bccomp($sav, '0', 2) <= 0) {
            continue;
        }
        if ($bestSavVal === null || bccomp($sav, $bestSavVal, 2) > 0) {
            $bestSavVal = $sav;
            $bestSavTiers = [$opt];
        } elseif (bccomp($sav, $bestSavVal, 2) === 0) {
            $bestSavTiers[] = $opt;
        }
    }
    if ($bestSavVal !== null && $bestSavTiers !== []) {
        $tierStrings = array_map(
            static fn(array $o): string => "{$o['target_label']} ({$o['roof_status']})",
            $bestSavTiers
        );
        if (count($tierStrings) > 1) {
            $highestSavingsSummary = sprintf(
                '%s are tied for highest annual savings at %s/year.',
                format_natural_list($tierStrings),
                format_pkr_rounded($bestSavVal)
            );
        } else {
            $highestSavingsSummary = sprintf(
                '%s delivers the highest annual savings at %s/year.',
                $tierStrings[0],
                format_pkr_rounded($bestSavVal)
            );
        }
    }

    // Summary: shortest positive payback (tie-aware, roof-limit label visible)
    $shortestPaybackSummary = 'No option achieves positive payback under these assumptions.';
    $bestPaybackVal = null;
    $bestPaybackTiers = [];
    foreach ($scenarioOptions as $opt) {
        if ($opt['panels_to_install'] <= 0) {
            continue;
        }
        $inv = $opt['financial']['investment'];
        if (!in_array($inv['payback_status'], ['computed', 'immediate'], true) || $inv['payback_years'] === null) {
            continue;
        }
        $pb = $inv['payback_years'];
        if ($bestPaybackVal === null || bccomp($pb, $bestPaybackVal, 2) < 0) {
            $bestPaybackVal = $pb;
            $bestPaybackTiers = [$opt];
        } elseif (bccomp($pb, $bestPaybackVal, 2) === 0) {
            $bestPaybackTiers[] = $opt;
        }
    }
    if ($bestPaybackVal !== null && $bestPaybackTiers !== []) {
        $tierStrings = array_map(
            static fn(array $o): string => "{$o['target_label']} ({$o['roof_status']})",
            $bestPaybackTiers
        );
        if (count($tierStrings) > 1) {
            $shortestPaybackSummary = sprintf(
                '%s are tied for shortest payback at %s years.',
                format_natural_list($tierStrings),
                $bestPaybackVal
            );
        } else {
            $shortestPaybackSummary = sprintf(
                '%s achieves the shortest payback at %s years.',
                $tierStrings[0],
                $bestPaybackVal
            );
        }
    }

    return [
        'options' => $scenarioOptions,
        'baseline_options' => $baselineOptions,
        'is_scenario_modified' => $isScenarioModified,
        'identical_notes' => $identicalNotes,
        'highest_savings_summary' => $highestSavingsSummary,
        'shortest_payback_summary' => $shortestPaybackSummary,
        'best_savings_targets' => array_map(static fn(array $o): int => $o['target_kw'], $bestSavTiers),
        'best_payback_targets' => array_map(static fn(array $o): int => $o['target_kw'], $bestPaybackTiers),
    ];
}
