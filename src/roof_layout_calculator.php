<?php
declare(strict_types=1);

require_once __DIR__ . '/sizing_calculator.php';
require_once __DIR__ . '/solar_assessment_calculator.php';

/**
 * Phase 3: Deterministic 2D rectangular roof layout and roof-constrained generation engine.
 *
 * Coordinate convention:
 * - Origin (0, 0) is the top-left corner of the roof.
 * - Horizontal axis (x) = roof width (distance from left edge, in metres).
 * - Vertical axis (y)   = roof length (distance from top edge, in metres).
 * - Measurement precision: 3 decimal places (0.001 m = 1 mm), evaluated using exact
 *   integer millimetres to eliminate floating-point boundary drift.
 *
 * Baseline geometric assumptions:
 * - Inter-panel spacing: 0.000 m
 * - Roof-edge clearance / setback: 0.000 m
 * - Uniform grid placement in a single orientation (portrait or landscape), selecting
 *   whichever fits more valid panels (tie-breaker: portrait).
 */

const ROOF_MEASUREMENT_PRECISION_DECIMALS = 3;
const ROOF_PANEL_SPACING_MM = 0;
const ROOF_EDGE_CLEARANCE_MM = 0;

function metres_to_mm(string|int|float $metres, string $fieldName): int
{
    $dec = normalize_decimal_string($metres, ROOF_MEASUREMENT_PRECISION_DECIMALS, $fieldName);
    return (int) bcmul($dec, '1000', 0);
}

function mm_to_metres(int $mm): string
{
    return bcdiv((string) $mm, '1000', ROOF_MEASUREMENT_PRECISION_DECIMALS);
}

function rectangles_overlap_mm(
    int $ax,
    int $ay,
    int $aw,
    int $ah,
    int $bx,
    int $by,
    int $bw,
    int $bh
): bool {
    return max($ax, $bx) < min($ax + $aw, $bx + $bw)
        && max($ay, $by) < min($ay + $ah, $by + $bh);
}

/**
 * Evaluate a single uniform-grid orientation in integer millimetres.
 *
 * @param array<int, array{label: string, left_mm: int, top_mm: int, width_mm: int, length_mm: int}> $obstructionsMm
 */
function evaluate_grid_orientation(
    string $orientation,
    int $roofWidthMm,
    int $roofLengthMm,
    int $cellWidthMm,
    int $cellLengthMm,
    array $obstructionsMm
): array {
    if ($cellWidthMm <= 0 || $cellLengthMm <= 0) {
        throw new InvalidArgumentException('Panel dimensions must be positive.');
    }

    $usableWidthMm = $roofWidthMm - (2 * ROOF_EDGE_CLEARANCE_MM);
    $usableLengthMm = $roofLengthMm - (2 * ROOF_EDGE_CLEARANCE_MM);

    if ($usableWidthMm < $cellWidthMm || $usableLengthMm < $cellLengthMm) {
        return [
            'orientation' => $orientation,
            'cell_width_mm' => $cellWidthMm,
            'cell_length_mm' => $cellLengthMm,
            'grid_cols' => 0,
            'grid_rows' => 0,
            'valid_positions_mm' => [],
            'fit_count' => 0,
        ];
    }

    $stepX = $cellWidthMm + ROOF_PANEL_SPACING_MM;
    $stepY = $cellLengthMm + ROOF_PANEL_SPACING_MM;

    $cols = intdiv($usableWidthMm + ROOF_PANEL_SPACING_MM, $stepX);
    $rows = intdiv($usableLengthMm + ROOF_PANEL_SPACING_MM, $stepY);

    $validPositions = [];
    for ($r = 0; $r < $rows; $r++) {
        $y = ROOF_EDGE_CLEARANCE_MM + ($r * $stepY);
        if ($y + $cellLengthMm > $roofLengthMm - ROOF_EDGE_CLEARANCE_MM) {
            continue;
        }

        for ($c = 0; $c < $cols; $c++) {
            $x = ROOF_EDGE_CLEARANCE_MM + ($c * $stepX);
            if ($x + $cellWidthMm > $roofWidthMm - ROOF_EDGE_CLEARANCE_MM) {
                continue;
            }

            $blocked = false;
            foreach ($obstructionsMm as $obs) {
                if (rectangles_overlap_mm(
                    $x,
                    $y,
                    $cellWidthMm,
                    $cellLengthMm,
                    $obs['left_mm'],
                    $obs['top_mm'],
                    $obs['width_mm'],
                    $obs['length_mm']
                )) {
                    $blocked = true;
                    break;
                }
            }

            if (!$blocked) {
                $validPositions[] = [
                    'x_mm' => $x,
                    'y_mm' => $y,
                    'width_mm' => $cellWidthMm,
                    'length_mm' => $cellLengthMm,
                ];
            }
        }
    }

    return [
        'orientation' => $orientation,
        'cell_width_mm' => $cellWidthMm,
        'cell_length_mm' => $cellLengthMm,
        'grid_cols' => $cols,
        'grid_rows' => $rows,
        'valid_positions_mm' => $validPositions,
        'fit_count' => count($validPositions),
    ];
}

/**
 * Calculate portrait vs. landscape roof fit, select best layout, and classify
 * recommended vs. spare panel rectangles.
 *
 * @param array<int, array{label: string, width_m: string|int|float, length_m: string|int|float, left_m: string|int|float, top_m: string|int|float}> $obstructions
 */
function calculate_roof_layout(
    string|int|float $roofWidthM,
    string|int|float $roofLengthM,
    string|int|float $panelLengthM,
    string|int|float $panelWidthM,
    int $panelWattageW,
    int $panelsNeeded,
    array $obstructions = []
): array {
    $roofWidthMm = metres_to_mm($roofWidthM, 'roof_width_m');
    $roofLengthMm = metres_to_mm($roofLengthM, 'roof_length_m');
    if ($roofWidthMm <= 0 || $roofLengthMm <= 0) {
        throw new InvalidArgumentException('Roof dimensions must be positive.');
    }

    $rawPanelLenMm = metres_to_mm($panelLengthM, 'panel_length_m');
    $rawPanelWidMm = metres_to_mm($panelWidthM, 'panel_width_m');
    if ($rawPanelLenMm <= 0 || $rawPanelWidMm <= 0) {
        throw new InvalidArgumentException('Panel dimensions must be positive.');
    }

    if ($panelWattageW <= 0) {
        throw new InvalidArgumentException('panel_wattage_w must be positive.');
    }
    if ($panelsNeeded < 0) {
        throw new InvalidArgumentException('panels_needed cannot be negative.');
    }

    $obstructionsMm = [];
    $normalizedObstructions = [];
    foreach ($obstructions as $idx => $obs) {
        $owMm = metres_to_mm($obs['width_m'], "obstructions[{$idx}].width_m");
        $olMm = metres_to_mm($obs['length_m'], "obstructions[{$idx}].length_m");
        $oxMm = metres_to_mm($obs['left_m'], "obstructions[{$idx}].left_m");
        $oyMm = metres_to_mm($obs['top_m'], "obstructions[{$idx}].top_m");

        if ($owMm <= 0 || $olMm <= 0) {
            throw new InvalidArgumentException("Obstruction #{$idx} dimensions must be positive.");
        }
        if ($oxMm < 0 || $oyMm < 0) {
            throw new InvalidArgumentException("Obstruction #{$idx} offsets cannot be negative.");
        }
        if ($oxMm + $owMm > $roofWidthMm || $oyMm + $olMm > $roofLengthMm) {
            throw new InvalidArgumentException("Obstruction #{$idx} extends beyond the roof boundary.");
        }

        $label = trim((string) ($obs['label'] ?? ''));
        if ($label === '') {
            $label = 'Obstruction #' . ($idx + 1);
        }

        $obstructionsMm[] = [
            'label' => $label,
            'left_mm' => $oxMm,
            'top_mm' => $oyMm,
            'width_mm' => $owMm,
            'length_mm' => $olMm,
        ];
        $normalizedObstructions[] = [
            'label' => $label,
            'left_m' => mm_to_metres($oxMm),
            'top_m' => mm_to_metres($oyMm),
            'width_m' => mm_to_metres($owMm),
            'length_m' => mm_to_metres($olMm),
            'left_mm' => $oxMm,
            'top_mm' => $oyMm,
            'width_mm' => $owMm,
            'length_mm' => $olMm,
        ];
    }

    $shortSideMm = min($rawPanelLenMm, $rawPanelWidMm);
    $longSideMm = max($rawPanelLenMm, $rawPanelWidMm);

    // Portrait: narrower side along horizontal width, longer side along vertical length.
    $portrait = evaluate_grid_orientation(
        'portrait',
        $roofWidthMm,
        $roofLengthMm,
        $shortSideMm,
        $longSideMm,
        $obstructionsMm
    );

    // Landscape: longer side along horizontal width, narrower side along vertical length.
    $landscape = evaluate_grid_orientation(
        'landscape',
        $roofWidthMm,
        $roofLengthMm,
        $longSideMm,
        $shortSideMm,
        $obstructionsMm
    );

    // Consistent tie-breaker: Portrait selected when fit counts are equal.
    $selected = ($landscape['fit_count'] > $portrait['fit_count']) ? $landscape : $portrait;

    $panelsThatFit = $selected['fit_count'];
    $recommendedPanels = min($panelsNeeded, $panelsThatFit);
    $panelShortfall = max(0, $panelsNeeded - $panelsThatFit);
    $sparePositions = max(0, $panelsThatFit - $recommendedPanels);

    $installedCapacityKw = bcdiv(
        bcmul((string) $recommendedPanels, (string) $panelWattageW, 0),
        '1000',
        2
    );
    $layoutCapacityKw = bcdiv(
        bcmul((string) $panelsThatFit, (string) $panelWattageW, 0),
        '1000',
        2
    );

    $placedPanels = [];
    foreach ($selected['valid_positions_mm'] as $posIdx => $pos) {
        $role = ($posIdx < $recommendedPanels) ? 'recommended' : 'spare';
        $placedPanels[] = [
            'number' => $posIdx + 1,
            'role' => $role,
            'x_m' => mm_to_metres($pos['x_mm']),
            'y_m' => mm_to_metres($pos['y_mm']),
            'width_m' => mm_to_metres($pos['width_mm']),
            'length_m' => mm_to_metres($pos['length_mm']),
            'x_mm' => $pos['x_mm'],
            'y_mm' => $pos['y_mm'],
            'width_mm' => $pos['width_mm'],
            'length_mm' => $pos['length_mm'],
        ];
    }

    return [
        'roof_width_m' => mm_to_metres($roofWidthMm),
        'roof_length_m' => mm_to_metres($roofLengthMm),
        'roof_width_mm' => $roofWidthMm,
        'roof_length_mm' => $roofLengthMm,
        'panel_length_m' => mm_to_metres($rawPanelLenMm),
        'panel_width_m' => mm_to_metres($rawPanelWidMm),
        'panel_wattage_w' => $panelWattageW,
        'selected_orientation' => $selected['orientation'],
        'portrait_fit_count' => $portrait['fit_count'],
        'landscape_fit_count' => $landscape['fit_count'],
        'tie_breaker_rule' => 'Portrait selected when portrait and landscape fit counts are equal.',
        'spacing_m' => mm_to_metres(ROOF_PANEL_SPACING_MM),
        'edge_clearance_m' => mm_to_metres(ROOF_EDGE_CLEARANCE_MM),
        'panels_needed' => $panelsNeeded,
        'panels_that_fit' => $panelsThatFit,
        'recommended_panels' => $recommendedPanels,
        'panel_shortfall' => $panelShortfall,
        'spare_positions' => $sparePositions,
        'installed_capacity_kw' => $installedCapacityKw,
        'layout_capacity_kw' => $layoutCapacityKw,
        'obstructions' => $normalizedObstructions,
        'placed_panels' => $placedPanels,
    ];
}

/**
 * Apply roof-constrained installed capacity to Phase 2 monthly yields (reusing cached solar data).
 *
 * @param array<int, string|int|float> $monthlyPeakSunHours Keys 1..12 in kWh/m^2/day
 */
function calculate_roof_adjusted_generation(
    string $installedCapacityKw,
    array $monthlyPeakSunHours,
    string|int|float $performanceRatio
): array {
    $capacityStr = normalize_decimal_string($installedCapacityKw, 4, 'installed_capacity_kw');
    if (bccomp($capacityStr, '0', 4) < 0) {
        throw new InvalidArgumentException('installed_capacity_kw cannot be negative.');
    }

    $prStr = normalize_decimal_string($performanceRatio, 4, 'performance_ratio');
    if (bccomp($prStr, '0', 4) <= 0 || bccomp($prStr, '1', 4) > 0) {
        throw new InvalidArgumentException('performance_ratio must be between 0 (exclusive) and 1.00 (inclusive).');
    }

    $monthly = [];
    $annualYieldExact = '0.00000000';
    $annualGenerationExact = '0.00000000';

    for ($m = 1; $m <= 12; $m++) {
        if (!array_key_exists($m, $monthlyPeakSunHours)) {
            throw new InvalidArgumentException("Missing solar radiation value for month {$m}.");
        }
        $pshStr = normalize_decimal_string($monthlyPeakSunHours[$m], 6, "peak_sun_hours[{$m}]");
        if (bccomp($pshStr, '0', 6) <= 0) {
            throw new InvalidArgumentException("Solar radiation for month {$m} must be positive.");
        }

        $days = (string) CALENDAR_DAYS_BY_MONTH[$m];
        $yieldPerKw = bcmul(bcmul($pshStr, $days, 8), $prStr, 8);
        $genExact = bcmul($capacityStr, $yieldPerKw, 8);

        $annualYieldExact = bcadd($annualYieldExact, $yieldPerKw, 8);
        $annualGenerationExact = bcadd($annualGenerationExact, $genExact, 8);

        $monthly[$m] = [
            'month_num' => $m,
            'month_name' => CALENDAR_MONTH_NAMES[$m],
            'month_short' => CALENDAR_MONTH_SHORT[$m],
            'days' => CALENDAR_DAYS_BY_MONTH[$m],
            'peak_sun_hours' => bc_round_half_up($pshStr, 2),
            'yield_per_kw' => bc_round_half_up($yieldPerKw, 2),
            'generation_kwh_exact' => $genExact,
            'generation_kwh' => bc_round_half_up($genExact, 2),
        ];
    }

    return [
        'installed_capacity_kw' => bcadd($capacityStr, '0', 2),
        'performance_ratio' => bcadd($prStr, '0', 2),
        'annual_yield_per_kw' => bc_round_half_up($annualYieldExact, 2),
        'expected_annual_generation_kwh' => bc_round_half_up($annualGenerationExact, 2),
        'monthly' => $monthly,
        'seasons' => summarize_seasonal_generation($monthly),
    ];
}

/**
 * Evaluate and prioritize solar panel allocation across 1..N rectangular roof areas.
 *
 * Processes areas in the user-supplied order (top priority first), calling calculate_roof_layout()
 * with the remaining panel requirement for each roof and stopping assignment once the target is met.
 *
 * @param array<int, array<string, mixed>> $roofAreas
 */
function calculate_multi_roof_layout(
    array $roofAreas,
    string|int|float $panelLengthM,
    string|int|float $panelWidthM,
    int $panelWattageW,
    int $panelsNeeded,
    bool $arrangeTogether = false
): array {
    if ($roofAreas === []) {
        throw new InvalidArgumentException('At least one roof installation area is required.');
    }
    if ($panelsNeeded < 0) {
        throw new InvalidArgumentException('panels_needed cannot be negative.');
    }

    $remainingNeeded = $panelsNeeded;
    $evaluatedAreas = [];
    $totalFit = 0;
    $totalAssigned = 0;
    $totalObstructions = 0;

    foreach (array_values($roofAreas) as $idx => $areaInput) {
        $priority = $idx + 1;
        $rawName = trim((string) ($areaInput['name'] ?? ''));
        $areaName = $rawName !== '' ? $rawName : ($priority === 1 ? 'Main Roof' : "Roof Area #{$priority}");

        $areaObstructions = is_array($areaInput['obstructions'] ?? null) ? $areaInput['obstructions'] : [];
        $layout = calculate_roof_layout(
            $areaInput['width_m'],
            $areaInput['length_m'],
            $panelLengthM,
            $panelWidthM,
            $panelWattageW,
            $remainingNeeded,
            $areaObstructions
        );

        $fitCount = (int) $layout['panels_that_fit'];
        $assignedCount = (int) $layout['recommended_panels']; // min($remainingNeeded, $fitCount)
        $remainingNeeded = max(0, $remainingNeeded - $assignedCount);

        $totalFit += $fitCount;
        $totalAssigned += $assignedCount;
        $totalObstructions += count($layout['obstructions']);

        $rotDeg = (int) ($areaInput['arrange_rotation_deg'] ?? 0);
        if (!in_array($rotDeg, [0, 90, 180, 270], true)) {
            $rotDeg = 0;
        }

        $evaluatedAreas[] = [
            'priority' => $priority,
            'name' => $areaName,
            'roof_width_m' => $layout['roof_width_m'],
            'roof_length_m' => $layout['roof_length_m'],
            'roof_width_mm' => $layout['roof_width_mm'],
            'roof_length_mm' => $layout['roof_length_mm'],
            'selected_orientation' => $layout['selected_orientation'],
            'portrait_fit_count' => $layout['portrait_fit_count'],
            'landscape_fit_count' => $layout['landscape_fit_count'],
            'panels_that_fit' => $fitCount,
            'assigned_panels' => $assignedCount,
            'spare_positions' => $layout['spare_positions'],
            'assigned_capacity_kw' => $layout['installed_capacity_kw'],
            'layout_capacity_kw' => $layout['layout_capacity_kw'],
            'arrange' => [
                'x_m' => (string) ($areaInput['arrange_x_m'] ?? '0.000'),
                'y_m' => (string) ($areaInput['arrange_y_m'] ?? '0.000'),
                'rotation_deg' => $rotDeg,
                'height_m' => (string) ($areaInput['arrange_height_m'] ?? '3.000'),
            ],
            'layout' => $layout,
        ];
    }

    $panelShortfall = max(0, $panelsNeeded - $totalAssigned);
    $sparePositions = max(0, $totalFit - $totalAssigned);
    $installedKw = bcdiv(bcmul((string) $totalAssigned, (string) $panelWattageW, 0), '1000', 2);
    $layoutCapKw = bcdiv(bcmul((string) $totalFit, (string) $panelWattageW, 0), '1000', 2);

    return [
        'area_count' => count($evaluatedAreas),
        'areas' => $evaluatedAreas,
        'panel_length_m' => mm_to_metres(metres_to_mm($panelLengthM, 'panel_length_m')),
        'panel_width_m' => mm_to_metres(metres_to_mm($panelWidthM, 'panel_width_m')),
        'panel_wattage_w' => $panelWattageW,
        'spacing_m' => mm_to_metres(ROOF_PANEL_SPACING_MM),
        'edge_clearance_m' => mm_to_metres(ROOF_EDGE_CLEARANCE_MM),
        'panels_needed' => $panelsNeeded,
        'panels_that_fit' => $totalFit,
        'total_panels_that_fit' => $totalFit,
        'recommended_panels' => $totalAssigned,
        'total_assigned_panels' => $totalAssigned,
        'panel_shortfall' => $panelShortfall,
        'spare_positions' => $sparePositions,
        'installed_capacity_kw' => $installedKw,
        'layout_capacity_kw' => $layoutCapKw,
        'total_obstructions' => $totalObstructions,
        'arrange_together' => $arrangeTogether,
    ];
}

/**
 * Serialize exact calculated roof areas, obstructions, and panel placements
 * into a compact JSON-friendly scene descriptor shared by 2D and 3D views.
 */
function build_roof_3d_scene_data(array $multiLayout, string $panelModelName = ''): array
{
    $areas = [];
    foreach ($multiLayout['areas'] as $area) {
        $layout = $area['layout'];
        $panels = [];
        foreach ($layout['placed_panels'] as $p) {
            $panels[] = [
                'number' => (int) $p['number'],
                'role' => (string) $p['role'],
                'x' => round(((int) $p['x_mm']) / 1000, 3),
                'y' => round(((int) $p['y_mm']) / 1000, 3),
                'w' => round(((int) $p['width_mm']) / 1000, 3),
                'l' => round(((int) $p['length_mm']) / 1000, 3),
            ];
        }

        $obstructions = [];
        foreach ($layout['obstructions'] as $o) {
            $obstructions[] = [
                'label' => (string) $o['label'],
                'x' => round(((int) $o['left_mm']) / 1000, 3),
                'y' => round(((int) $o['top_mm']) / 1000, 3),
                'w' => round(((int) $o['width_mm']) / 1000, 3),
                'l' => round(((int) $o['length_mm']) / 1000, 3),
            ];
        }

        $areas[] = [
            'priority' => (int) $area['priority'],
            'name' => (string) $area['name'],
            'width_m' => round(((int) $area['roof_width_mm']) / 1000, 3),
            'length_m' => round(((int) $area['roof_length_mm']) / 1000, 3),
            'panels_that_fit' => (int) $area['panels_that_fit'],
            'assigned_panels' => (int) $area['assigned_panels'],
            'assigned_capacity_kw' => (string) $area['assigned_capacity_kw'],
            'orientation' => (string) $area['selected_orientation'],
            'arrange' => [
                'x' => round((float) ($area['arrange']['x_m'] ?? 0), 3),
                'y' => round((float) ($area['arrange']['y_m'] ?? 0), 3),
                'rotation_deg' => (int) ($area['arrange']['rotation_deg'] ?? 0),
                'height_m' => round((float) ($area['arrange']['height_m'] ?? 3), 3),
            ],
            'obstructions' => $obstructions,
            'panels' => $panels,
        ];
    }

    return [
        'panel_model' => $panelModelName,
        'panel_wattage_w' => (int) $multiLayout['panel_wattage_w'],
        'panels_needed' => (int) $multiLayout['panels_needed'],
        'total_panels_that_fit' => (int) $multiLayout['total_panels_that_fit'],
        'total_assigned_panels' => (int) $multiLayout['total_assigned_panels'],
        'panel_shortfall' => (int) $multiLayout['panel_shortfall'],
        'installed_capacity_kw' => (string) $multiLayout['installed_capacity_kw'],
        'arrange_together' => (bool) ($multiLayout['arrange_together'] ?? false),
        'areas' => $areas,
    ];
}
