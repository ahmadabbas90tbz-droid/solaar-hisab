<?php
declare(strict_types=1);

require_once __DIR__ . '/sizing_calculator.php';

/**
 * Pure-PHP demand sizing and monthly solar generation engine (Phase 2).
 */
const CALENDAR_DAYS_BY_MONTH = [
    1 => 31,
    2 => 28,
    3 => 31,
    4 => 30,
    5 => 31,
    6 => 30,
    7 => 31,
    8 => 31,
    9 => 30,
    10 => 31,
    11 => 30,
    12 => 31,
];

const CALENDAR_MONTH_NAMES = [
    1 => 'January',
    2 => 'February',
    3 => 'March',
    4 => 'April',
    5 => 'May',
    6 => 'June',
    7 => 'July',
    8 => 'August',
    9 => 'September',
    10 => 'October',
    11 => 'November',
    12 => 'December',
];

const CALENDAR_MONTH_SHORT = [
    1 => 'Jan',
    2 => 'Feb',
    3 => 'Mar',
    4 => 'Apr',
    5 => 'May',
    6 => 'Jun',
    7 => 'Jul',
    8 => 'Aug',
    9 => 'Sep',
    10 => 'Oct',
    11 => 'Nov',
    12 => 'Dec',
];

function bc_round_half_up(string $value, int $scale): string
{
    $normalized = bcadd($value, '0', $scale + 4);
    $negative = str_starts_with($normalized, '-');
    $abs = $negative ? substr($normalized, 1) : $normalized;

    $half = '0.' . str_repeat('0', $scale) . '5';
    $roundedAbs = bcadd($abs, $half, $scale);

    return $negative && bccomp($roundedAbs, '0', $scale) > 0
        ? '-' . $roundedAbs
        : $roundedAbs;
}

/**
 * Summarize 1-12 validated billing month entries into annual consumption and observed bill totals.
 *
 * @param array<int, array{month: int, year: int, kwh: string, bill_pkr: string}> $entries
 */
function summarize_billing_months(array $entries): array
{
    $count = count($entries);
    if ($count < 1 || $count > 12) {
        throw new InvalidArgumentException('Between 1 and 12 billing months are required.');
    }

    usort($entries, static function (array $a, array $b): int {
        $idxA = ($a['year'] * 12) + $a['month'];
        $idxB = ($b['year'] * 12) + $b['month'];
        return $idxA <=> $idxB;
    });

    $enteredKwh = '0.00';
    $enteredBill = '0.00';
    foreach ($entries as $entry) {
        $enteredKwh = bcadd($enteredKwh, (string) $entry['kwh'], 4);
        $enteredBill = bcadd($enteredBill, (string) $entry['bill_pkr'], 2);
    }

    $avgMonthlyKwh = bcdiv($enteredKwh, (string) $count, 6);
    if ($count === 12) {
        $annualConsumptionKwh = bcadd($enteredKwh, '0', 4);
        $isExtrapolated = false;
    } else {
        $annualConsumptionKwh = bcmul($avgMonthlyKwh, '12', 4);
        $isExtrapolated = true;
    }

    return [
        'entries' => $entries,
        'month_count' => $count,
        'is_extrapolated' => $isExtrapolated,
        'entered_total_kwh' => bc_round_half_up($enteredKwh, 2),
        'entered_total_bill_pkr' => bcadd($enteredBill, '0', 2),
        'average_monthly_kwh' => bc_round_half_up($avgMonthlyKwh, 2),
        'annual_consumption_kwh' => bc_round_half_up($annualConsumptionKwh, 2),
        'annual_consumption_exact' => $annualConsumptionKwh,
    ];
}

/**
 * Aggregate monthly generation into the 4 meteorological seasons for Pakistan:
 * - Winter: December, January, February (months 12, 1, 2)
 * - Spring: March, April (months 3, 4)
 * - Summer / Monsoon: May–September (months 5, 6, 7, 8, 9)
 * - Autumn: October, November (months 10, 11)
 *
 * @param array<int, array<string, mixed>> $monthlyRows Keys 1..12
 */
function summarize_seasonal_generation(array $monthlyRows): array
{
    $seasons = [
        'winter' => [
            'key' => 'winter',
            'label' => 'Winter',
            'months_label' => 'Dec – Feb',
            'month_nums' => [12, 1, 2],
        ],
        'spring' => [
            'key' => 'spring',
            'label' => 'Spring',
            'months_label' => 'Mar – Apr',
            'month_nums' => [3, 4],
        ],
        'summer_monsoon' => [
            'key' => 'summer_monsoon',
            'label' => 'Summer / Monsoon',
            'months_label' => 'May – Sep',
            'month_nums' => [5, 6, 7, 8, 9],
        ],
        'autumn' => [
            'key' => 'autumn',
            'label' => 'Autumn',
            'months_label' => 'Oct – Nov',
            'month_nums' => [10, 11],
        ],
    ];

    $result = [];
    foreach ($seasons as $key => $meta) {
        $sumExact = '0.00000000';
        foreach ($meta['month_nums'] as $mNum) {
            if (!isset($monthlyRows[$mNum])) {
                throw new InvalidArgumentException("Missing monthly row {$mNum} for seasonal generation.");
            }
            $row = $monthlyRows[$mNum];
            $val = (string) ($row['generation_kwh_exact'] ?? $row['generation_kwh'] ?? '0');
            $sumExact = bcadd($sumExact, normalize_decimal_string($val, 8, "generation[{$mNum}]"), 8);
        }
        $result[$key] = [
            'key' => $meta['key'],
            'label' => $meta['label'],
            'months_label' => $meta['months_label'],
            'month_nums' => $meta['month_nums'],
            'generation_kwh_exact' => $sumExact,
            'generation_kwh' => bc_round_half_up($sumExact, 2),
        ];
    }

    return $result;
}

/**
 * Compute demand-based target capacity, whole-panel count, installed kW,
 * and January-December solar generation forecast.
 *
 * @param array<int, string|int|float> $monthlyPeakSunHours Keys 1..12 in kWh/m^2/day
 */
function calculate_solar_assessment(
    string|int|float $annualConsumptionKwh,
    array $monthlyPeakSunHours,
    string|int|float $performanceRatio,
    int $panelWattageW,
    string|int|float $pricePerPanelPkr
): array {
    $annualDemandStr = normalize_decimal_string($annualConsumptionKwh, 6, 'annual_consumption_kwh');
    if (bccomp($annualDemandStr, '0', 6) < 0) {
        throw new InvalidArgumentException('annual_consumption_kwh cannot be negative.');
    }

    $prStr = normalize_decimal_string($performanceRatio, 4, 'performance_ratio');
    if (bccomp($prStr, '0', 4) <= 0 || bccomp($prStr, '1', 4) > 0) {
        throw new InvalidArgumentException('performance_ratio must be between 0 (exclusive) and 1.00 (inclusive).');
    }

    if ($panelWattageW <= 0) {
        throw new InvalidArgumentException('panel_wattage_w must be greater than 0.');
    }

    $priceStr = normalize_decimal_string($pricePerPanelPkr, 2, 'price_per_panel_pkr');
    if (bccomp($priceStr, '0', 2) < 0) {
        throw new InvalidArgumentException('price_per_panel_pkr cannot be negative.');
    }

    $monthlyYieldsExact = [];
    $annualYieldExact = '0.00000000';
    $normalizedPsh = [];

    for ($m = 1; $m <= 12; $m++) {
        if (!array_key_exists($m, $monthlyPeakSunHours)) {
            throw new InvalidArgumentException("Missing solar radiation value for month {$m}.");
        }
        $pshStr = normalize_decimal_string($monthlyPeakSunHours[$m], 6, "peak_sun_hours[{$m}]");
        if (bccomp($pshStr, '0', 6) <= 0) {
            throw new InvalidArgumentException("Solar radiation for month {$m} must be positive.");
        }
        $normalizedPsh[$m] = $pshStr;

        $days = (string) CALENDAR_DAYS_BY_MONTH[$m];
        $yieldPerKw = bcmul(bcmul($pshStr, $days, 8), $prStr, 8);
        $monthlyYieldsExact[$m] = $yieldPerKw;
        $annualYieldExact = bcadd($annualYieldExact, $yieldPerKw, 8);
    }

    if (bccomp($annualYieldExact, '0', 8) <= 0) {
        throw new InvalidArgumentException('Annual yield per installed kW must be greater than 0.');
    }

    // Edge case: zero total entered consumption -> no positive demand-based target.
    if (bccomp($annualDemandStr, '0', 6) === 0) {
        $zeroMonths = [];
        for ($m = 1; $m <= 12; $m++) {
            $zeroMonths[$m] = [
                'month_num' => $m,
                'month_name' => CALENDAR_MONTH_NAMES[$m],
                'month_short' => CALENDAR_MONTH_SHORT[$m],
                'days' => CALENDAR_DAYS_BY_MONTH[$m],
                'peak_sun_hours' => bc_round_half_up($normalizedPsh[$m], 2),
                'yield_per_kw' => bc_round_half_up($monthlyYieldsExact[$m], 2),
                'generation_kwh_exact' => '0.00000000',
                'generation_kwh' => '0.00',
            ];
        }

        return [
            'has_positive_demand' => false,
            'annual_consumption_kwh' => '0.00',
            'performance_ratio' => bcadd($prStr, '0', 2),
            'annual_yield_per_kw' => bc_round_half_up($annualYieldExact, 2),
            'demand_target_kw' => '0.00',
            'demand_target_kw_exact' => '0.0000000000',
            'panel_count' => 0,
            'installed_capacity_kw' => '0.00',
            'price_per_panel_pkr' => $priceStr,
            'total_panel_cost_pkr' => '0.00',
            'expected_annual_generation_kwh' => '0.00',
            'monthly' => $zeroMonths,
            'seasons' => summarize_seasonal_generation($zeroMonths),
        ];
    }

    // Keep full precision until the Phase 1 whole-panel ceiling count is calculated.
    $demandTargetKwExact = bcdiv($annualDemandStr, $annualYieldExact, 10);
    $sizing = calculate_panel_sizing($demandTargetKwExact, $panelWattageW, $priceStr);
    $installedKw = $sizing['actual_capacity_kw'];

    $monthly = [];
    $annualGenerationExact = '0.00000000';
    for ($m = 1; $m <= 12; $m++) {
        $genExact = bcmul($installedKw, $monthlyYieldsExact[$m], 8);
        $annualGenerationExact = bcadd($annualGenerationExact, $genExact, 8);
        $monthly[$m] = [
            'month_num' => $m,
            'month_name' => CALENDAR_MONTH_NAMES[$m],
            'month_short' => CALENDAR_MONTH_SHORT[$m],
            'days' => CALENDAR_DAYS_BY_MONTH[$m],
            'peak_sun_hours' => bc_round_half_up($normalizedPsh[$m], 2),
            'yield_per_kw' => bc_round_half_up($monthlyYieldsExact[$m], 2),
            'generation_kwh_exact' => $genExact,
            'generation_kwh' => bc_round_half_up($genExact, 2),
        ];
    }

    return [
        'has_positive_demand' => true,
        'annual_consumption_kwh' => bc_round_half_up($annualDemandStr, 2),
        'performance_ratio' => bcadd($prStr, '0', 2),
        'annual_yield_per_kw' => bc_round_half_up($annualYieldExact, 2),
        'demand_target_kw' => bc_round_half_up($demandTargetKwExact, 2),
        'demand_target_kw_exact' => $demandTargetKwExact,
        'panel_count' => $sizing['panel_count'],
        'installed_capacity_kw' => $installedKw,
        'price_per_panel_pkr' => $sizing['price_per_panel_pkr'],
        'total_panel_cost_pkr' => $sizing['total_panel_cost_pkr'],
        'expected_annual_generation_kwh' => bc_round_half_up($annualGenerationExact, 2),
        'monthly' => $monthly,
        'seasons' => summarize_seasonal_generation($monthly),
    ];
}
