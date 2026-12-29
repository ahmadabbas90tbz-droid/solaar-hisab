<?php
declare(strict_types=1);

/**
 * Pure PHP sizing and module-cost calculation function.
 *
 * Uses bcmath to preserve MySQL DECIMAL precision without float rounding drift.
 */
function normalize_decimal_string(int|float|string $value, int $scale, string $fieldName): string
{
    if (is_bool($value)) {
        throw new InvalidArgumentException("{$fieldName} must be a numeric value.");
    }

    $str = trim((string) $value);
    if (!preg_match('/^-?\d+(?:\.\d+)?$/', $str)) {
        throw new InvalidArgumentException("{$fieldName} must be a valid decimal number.");
    }

    return bcadd($str, '0', $scale);
}

/**
 * Calculate whole-panel count, actual installed kW, and total panel cost in PKR.
 *
 * Treats target kW as the minimum capacity to reach:
 * - required_panel_count = ceil((target_kw * 1000) / panel_wattage_w)
 * - actual_installed_kw  = (required_panel_count * panel_wattage_w) / 1000
 * - total_panel_cost_pkr = required_panel_count * price_per_panel_pkr
 *
 * @return array{
 *     target_kw: string,
 *     panel_wattage_w: int,
 *     price_per_panel_pkr: string,
 *     panel_count: int,
 *     actual_capacity_kw: string,
 *     total_panel_cost_pkr: string
 * }
 */
function calculate_panel_sizing(
    int|float|string $targetKw,
    int $panelWattageW,
    int|float|string $pricePerPanelPkr
): array {
    $targetKwStr = normalize_decimal_string($targetKw, 10, 'target_kw');
    if (bccomp($targetKwStr, '0', 10) <= 0) {
        throw new InvalidArgumentException('target_kw must be greater than 0.');
    }

    if ($panelWattageW <= 0) {
        throw new InvalidArgumentException('panel_wattage_w must be greater than 0.');
    }

    $priceStr = normalize_decimal_string($pricePerPanelPkr, 2, 'price_per_panel_pkr');
    if (bccomp($priceStr, '0', 2) < 0) {
        throw new InvalidArgumentException('price_per_panel_pkr cannot be negative.');
    }

    $targetWatts = bcmul($targetKwStr, '1000', 10);
    $wattageStr = (string) $panelWattageW;
    $floorCount = bcdiv($targetWatts, $wattageStr, 0);
    $coveredWatts = bcmul($floorCount, $wattageStr, 10);

    if (bccomp($targetWatts, $coveredWatts, 10) > 0) {
        $panelCount = (int) bcadd($floorCount, '1', 0);
    } else {
        $panelCount = (int) $floorCount;
    }

    $panelCountStr = (string) $panelCount;
    $actualCapacityKw = bcdiv(bcmul($panelCountStr, $wattageStr, 0), '1000', 2);
    $totalPanelCostPkr = bcmul($panelCountStr, $priceStr, 2);

    $displayTargetKw = rtrim(rtrim($targetKwStr, '0'), '.');
    if ($displayTargetKw === '') {
        $displayTargetKw = '0';
    }

    return [
        'target_kw' => $displayTargetKw,
        'panel_wattage_w' => $panelWattageW,
        'price_per_panel_pkr' => $priceStr,
        'panel_count' => $panelCount,
        'actual_capacity_kw' => $actualCapacityKw,
        'total_panel_cost_pkr' => $totalPanelCostPkr,
    ];
}
