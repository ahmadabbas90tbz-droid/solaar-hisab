<?php
declare(strict_types=1);

require_once __DIR__ . '/sizing_calculator.php';
require_once __DIR__ . '/solar_assessment_calculator.php';

/**
 * Phase 4: Simplified flat-rate monthly bill modeling, energy flow partition,
 * upfront investment, simple annual ROI, and simple payback engine.
 */

const DEFAULT_DAYTIME_SHARE_PCT = '40';

/**
 * Build a 12-month consumption profile consistent with Phase 2 annualized demand.
 * Observed months retain their entered kWh and reported bills; missing months use
 * the mean of entered months and are marked as estimated.
 *
 * @param array<int, array{month: int, year: int, kwh: string, bill_pkr: string}> $entries
 * @return array{
 *     months: array<int, array{
 *         month_num: int,
 *         month_name: string,
 *         month_short: string,
 *         year: ?int,
 *         consumption_kwh: string,
 *         consumption_kwh_display: string,
 *         reported_bill_pkr: ?string,
 *         is_estimated: bool
 *     }>,
 *     entered_month_count: int,
 *     estimated_month_count: int
 * }
 */
function build_twelve_month_consumption_profile(array $entries): array
{
    $count = count($entries);
    if ($count < 1 || $count > 12) {
        throw new InvalidArgumentException('Between 1 and 12 billing month entries are required.');
    }

    $byMonth = [];
    $totalKwh = '0.000000';
    foreach ($entries as $entry) {
        $m = (int) $entry['month'];
        if ($m < 1 || $m > 12) {
            throw new InvalidArgumentException("Invalid month number {$m}.");
        }
        $kwhStr = normalize_decimal_string($entry['kwh'], 4, "entries[{$m}].kwh");
        $billStr = normalize_decimal_string($entry['bill_pkr'], 2, "entries[{$m}].bill_pkr");
        $byMonth[$m] = [
            'year' => (int) $entry['year'],
            'kwh' => $kwhStr,
            'bill_pkr' => $billStr,
        ];
        $totalKwh = bcadd($totalKwh, $kwhStr, 6);
    }

    $meanMonthlyExact = bcdiv($totalKwh, (string) $count, 8);
    $months = [];
    $estimatedCount = 0;

    for ($m = 1; $m <= 12; $m++) {
        if (isset($byMonth[$m])) {
            $consExact = $byMonth[$m]['kwh'];
            $reportedBill = $byMonth[$m]['bill_pkr'];
            $isEstimated = false;
            $year = $byMonth[$m]['year'];
        } else {
            $consExact = $meanMonthlyExact;
            $reportedBill = null;
            $isEstimated = true;
            $year = null;
            $estimatedCount++;
        }

        $months[$m] = [
            'month_num' => $m,
            'month_name' => CALENDAR_MONTH_NAMES[$m],
            'month_short' => CALENDAR_MONTH_SHORT[$m],
            'year' => $year,
            'consumption_kwh' => $consExact,
            'consumption_kwh_display' => bc_round_half_up($consExact, 2),
            'reported_bill_pkr' => $reportedBill,
            'is_estimated' => $isEstimated,
        ];
    }

    return [
        'months' => $months,
        'entered_month_count' => $count,
        'estimated_month_count' => $estimatedCount,
    ];
}

/**
 * Compute roof-validated investment, 12-month energy flows, modeled bills, savings,
 * simple annual ROI, and simple payback.
 *
 * @param array{
 *     installed_panel_count: int,
 *     panel_wattage_w: int,
 *     price_per_panel_pkr: string|int|float,
 *     install_cost_per_kw_pkr: string|int|float,
 *     purchase_rate_pkr: string|int|float,
 *     export_rate_pkr: string|int|float,
 *     fixed_monthly_charge_pkr: string|int|float,
 *     daytime_share_pct: string|int|float,
 *     monthly_consumption: array<int, array{
 *         month_num?: int,
 *         year?: ?int,
 *         consumption_kwh: string|int|float,
 *         reported_bill_pkr?: string|int|float|null,
 *         is_estimated?: bool
 *     }>,
 *     monthly_generation: array<int, string|int|float>
 * } $params
 */
function calculate_financial_assessment(array $params): array
{
    $panelCount = (int) ($params['installed_panel_count'] ?? -1);
    $wattageW = (int) ($params['panel_wattage_w'] ?? 0);
    if ($panelCount < 0) {
        throw new InvalidArgumentException('installed_panel_count cannot be negative.');
    }
    if ($wattageW <= 0) {
        throw new InvalidArgumentException('panel_wattage_w must be positive.');
    }

    $panelPrice = normalize_decimal_string($params['price_per_panel_pkr'], 2, 'price_per_panel_pkr');
    $installRate = normalize_decimal_string($params['install_cost_per_kw_pkr'], 2, 'install_cost_per_kw_pkr');
    $purchaseRate = normalize_decimal_string($params['purchase_rate_pkr'], 2, 'purchase_rate_pkr');
    $exportRate = normalize_decimal_string($params['export_rate_pkr'], 2, 'export_rate_pkr');
    $fixedCharge = normalize_decimal_string($params['fixed_monthly_charge_pkr'], 2, 'fixed_monthly_charge_pkr');
    $daytimePct = normalize_decimal_string($params['daytime_share_pct'], 4, 'daytime_share_pct');

    foreach ([
        'price_per_panel_pkr' => $panelPrice,
        'install_cost_per_kw_pkr' => $installRate,
        'purchase_rate_pkr' => $purchaseRate,
        'export_rate_pkr' => $exportRate,
        'fixed_monthly_charge_pkr' => $fixedCharge,
    ] as $name => $val) {
        if (bccomp($val, '0', 2) < 0) {
            throw new InvalidArgumentException("{$name} cannot be negative.");
        }
    }

    if (bccomp($daytimePct, '0', 4) < 0 || bccomp($daytimePct, '100', 4) > 0) {
        throw new InvalidArgumentException('daytime_share_pct must be between 0 and 100.');
    }

    $installedCapacityKw = bcdiv(
        bcmul((string) $panelCount, (string) $wattageW, 0),
        '1000',
        2
    );

    $panelPurchaseCostExact = bcmul((string) $panelCount, $panelPrice, 4);
    $installationCostExact = bcmul($installedCapacityKw, $installRate, 4);
    $totalUpfrontExact = bcadd($panelPurchaseCostExact, $installationCostExact, 4);

    $daytimeFraction = bcdiv($daytimePct, '100', 8);

    $monthlyRows = [];
    $sumConsumption = '0.00000000';
    $sumGeneration = '0.00000000';
    $sumSolarUsed = '0.00000000';
    $sumImports = '0.00000000';
    $sumExports = '0.00000000';
    $sumBillBefore = '0.00000000';
    $sumImportAfter = '0.00000000';
    $sumExportCredit = '0.00000000';
    $sumNetCostAfter = '0.00000000';
    $sumSavings = '0.00000000';
    $sumReportedBills = '0.0000';
    $reportedBillCount = 0;
    $estimatedMonthCount = 0;

    for ($m = 1; $m <= 12; $m++) {
        if (!isset($params['monthly_consumption'][$m], $params['monthly_generation'][$m])) {
            throw new InvalidArgumentException("Missing consumption or generation data for month {$m}.");
        }

        $cRow = $params['monthly_consumption'][$m];
        $consExact = normalize_decimal_string($cRow['consumption_kwh'], 8, "consumption[{$m}]");
        $genExact = normalize_decimal_string($params['monthly_generation'][$m], 8, "generation[{$m}]");
        if ($panelCount === 0) {
            $genExact = '0.00000000';
        }

        $isEstimated = (bool) ($cRow['is_estimated'] ?? false);
        if ($isEstimated) {
            $estimatedMonthCount++;
        }

        $reportedBill = null;
        if (isset($cRow['reported_bill_pkr']) && $cRow['reported_bill_pkr'] !== null && $cRow['reported_bill_pkr'] !== '') {
            $reportedBill = normalize_decimal_string($cRow['reported_bill_pkr'], 2, "reported_bill[{$m}]");
            $sumReportedBills = bcadd($sumReportedBills, $reportedBill, 4);
            $reportedBillCount++;
        }

        $daytimeDemandExact = bcmul($consExact, $daytimeFraction, 8);
        $solarUsedExact = (bccomp($genExact, $daytimeDemandExact, 8) <= 0) ? $genExact : $daytimeDemandExact;
        $importsExact = bcsub($consExact, $solarUsedExact, 8);
        $exportsExact = bcsub($genExact, $solarUsedExact, 8);

        $billBeforeExact = bcadd(bcmul($consExact, $purchaseRate, 8), $fixedCharge, 8);
        $importAfterExact = bcadd(bcmul($importsExact, $purchaseRate, 8), $fixedCharge, 8);
        $exportCreditExact = bcmul($exportsExact, $exportRate, 8);
        $netCostAfterExact = bcsub($importAfterExact, $exportCreditExact, 8);
        $savingsExact = bcsub($billBeforeExact, $netCostAfterExact, 8);

        $hasNetCredit = (bccomp($netCostAfterExact, '0', 8) < 0);
        $netCreditExact = $hasNetCredit ? substr($netCostAfterExact, 1) : '0.00000000';

        $sumConsumption = bcadd($sumConsumption, $consExact, 8);
        $sumGeneration = bcadd($sumGeneration, $genExact, 8);
        $sumSolarUsed = bcadd($sumSolarUsed, $solarUsedExact, 8);
        $sumImports = bcadd($sumImports, $importsExact, 8);
        $sumExports = bcadd($sumExports, $exportsExact, 8);
        $sumBillBefore = bcadd($sumBillBefore, $billBeforeExact, 8);
        $sumImportAfter = bcadd($sumImportAfter, $importAfterExact, 8);
        $sumExportCredit = bcadd($sumExportCredit, $exportCreditExact, 8);
        $sumNetCostAfter = bcadd($sumNetCostAfter, $netCostAfterExact, 8);
        $sumSavings = bcadd($sumSavings, $savingsExact, 8);

        $monthlyRows[$m] = [
            'month_num' => $m,
            'month_name' => CALENDAR_MONTH_NAMES[$m],
            'month_short' => CALENDAR_MONTH_SHORT[$m],
            'year' => $cRow['year'] ?? null,
            'is_estimated' => $isEstimated,
            'reported_bill_pkr' => $reportedBill !== null ? bc_round_half_up($reportedBill, 2) : null,
            'consumption_kwh' => bc_round_half_up($consExact, 2),
            'daytime_demand_kwh' => bc_round_half_up($daytimeDemandExact, 2),
            'generation_kwh' => bc_round_half_up($genExact, 2),
            'solar_used_kwh' => bc_round_half_up($solarUsedExact, 2),
            'grid_imports_kwh' => bc_round_half_up($importsExact, 2),
            'grid_exports_kwh' => bc_round_half_up($exportsExact, 2),
            'bill_before_pkr' => bc_round_half_up($billBeforeExact, 2),
            'import_charges_after_pkr' => bc_round_half_up($importAfterExact, 2),
            'export_credit_pkr' => bc_round_half_up($exportCreditExact, 2),
            'net_cost_after_pkr' => bc_round_half_up($netCostAfterExact, 2),
            'has_net_credit' => $hasNetCredit,
            'net_credit_amount_pkr' => bc_round_half_up($netCreditExact, 2),
            'monthly_savings_pkr' => bc_round_half_up($savingsExact, 2),
        ];
    }

    $annualHasNetCredit = (bccomp($sumNetCostAfter, '0', 8) < 0);
    $annualNetCreditExact = $annualHasNetCredit ? substr($sumNetCostAfter, 1) : '0.00000000';

    $totalUpfrontRounded = bc_round_half_up($totalUpfrontExact, 2);
    $annualSavingsRounded = bc_round_half_up($sumSavings, 2);

    if ($panelCount === 0) {
        $zeroFitReason = array_key_exists('roof_has_zero_capacity', $params) && !$params['roof_has_zero_capacity']
            ? 'Not applicable (0 panels recommended)'
            : 'Not applicable (no panels fit on roof)';
        $roiStatus = 'not_applicable';
        $roiPct = null;
        $roiDisplay = $zeroFitReason;
        $paybackStatus = 'not_applicable';
        $paybackYears = null;
        $paybackDisplay = $zeroFitReason;
    } elseif (bccomp($totalUpfrontExact, '0', 4) <= 0) {
        $roiStatus = 'unavailable';
        $roiPct = null;
        $roiDisplay = 'Unavailable (total upfront investment is PKR 0)';
        if (bccomp($sumSavings, '0', 6) <= 0) {
            $paybackStatus = 'no_payback';
            $paybackYears = null;
            $paybackDisplay = 'No payback under these assumptions.';
        } else {
            $paybackStatus = 'immediate';
            $paybackYears = '0.00';
            $paybackDisplay = '0.00 years (PKR 0 upfront investment)';
        }
    } else {
        $roiExact = bcmul(bcdiv($sumSavings, $totalUpfrontExact, 8), '100', 6);
        $roiPct = bc_round_half_up($roiExact, 2);
        $roiStatus = 'computed';
        $roiDisplay = $roiPct . '%';

        if (bccomp($sumSavings, '0', 6) <= 0) {
            $paybackStatus = 'no_payback';
            $paybackYears = null;
            $paybackDisplay = 'No payback under these assumptions.';
        } else {
            $paybackExact = bcdiv($totalUpfrontExact, $sumSavings, 8);
            $paybackYears = bc_round_half_up($paybackExact, 2);
            $paybackStatus = 'computed';
            $paybackDisplay = $paybackYears . ' years';
        }
    }

    return [
        'installed_panel_count' => $panelCount,
        'panel_wattage_w' => $wattageW,
        'installed_capacity_kw' => $installedCapacityKw,
        'daytime_share_pct' => bc_round_half_up($daytimePct, 2),
        'estimated_month_count' => $estimatedMonthCount,
        'rates_used' => [
            'price_per_panel_pkr' => $panelPrice,
            'install_cost_per_kw_pkr' => $installRate,
            'purchase_rate_pkr' => $purchaseRate,
            'export_rate_pkr' => $exportRate,
            'fixed_monthly_charge_pkr' => $fixedCharge,
        ],
        'investment' => [
            'panel_purchase_cost_pkr' => bc_round_half_up($panelPurchaseCostExact, 2),
            'installation_cost_pkr' => bc_round_half_up($installationCostExact, 2),
            'total_upfront_investment_pkr' => $totalUpfrontRounded,
            'roi_status' => $roiStatus,
            'roi_pct' => $roiPct,
            'roi_display' => $roiDisplay,
            'payback_status' => $paybackStatus,
            'payback_years' => $paybackYears,
            'payback_display' => $paybackDisplay,
        ],
        'annual' => [
            'consumption_kwh' => bc_round_half_up($sumConsumption, 2),
            'generation_kwh' => bc_round_half_up($sumGeneration, 2),
            'solar_used_kwh' => bc_round_half_up($sumSolarUsed, 2),
            'grid_imports_kwh' => bc_round_half_up($sumImports, 2),
            'grid_exports_kwh' => bc_round_half_up($sumExports, 2),
            'reported_bill_pkr' => $reportedBillCount > 0 ? bc_round_half_up($sumReportedBills, 2) : null,
            'reported_bill_count' => $reportedBillCount,
            'bill_before_pkr' => bc_round_half_up($sumBillBefore, 2),
            'import_charges_after_pkr' => bc_round_half_up($sumImportAfter, 2),
            'export_credit_pkr' => bc_round_half_up($sumExportCredit, 2),
            'net_cost_after_pkr' => bc_round_half_up($sumNetCostAfter, 2),
            'has_net_credit' => $annualHasNetCredit,
            'net_credit_amount_pkr' => bc_round_half_up($annualNetCreditExact, 2),
            'estimated_annual_savings_pkr' => $annualSavingsRounded,
        ],
        'monthly' => $monthlyRows,
    ];
}
