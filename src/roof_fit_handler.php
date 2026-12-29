<?php
declare(strict_types=1);

require_once __DIR__ . '/roof_layout_calculator.php';
require_once __DIR__ . '/panel_repository.php';

/**
 * Validate roof geometry & obstruction entries and compute roof-adjusted solar output.
 */
function parse_roof_decimal(string $raw, int $maxDecimals = 3): ?string
{
    $trimmed = trim($raw);
    if (!preg_match('/^\d+(?:\.\d{1,' . $maxDecimals . '})?$/', $trimmed)) {
        return null;
    }
    return bcadd($trimmed, '0', $maxDecimals);
}

function default_roof_inputs(?array $savedRoofFit = null): array
{
    if (is_array($savedRoofFit) && isset($savedRoofFit['inputs'])) {
        return $savedRoofFit['inputs'];
    }

    return [
        'roof_width_m' => '',
        'roof_length_m' => '',
        'obstructions' => [],
    ];
}

function handle_roof_fit_request(
    PDO $pdo,
    string $method,
    array $postData,
    array $sessionAssessment,
    ?array $savedRoofFit = null,
    bool $isEdit = false
): array {
    $panel = $sessionAssessment['panel'];
    $freshPanel = find_panel_by_id($pdo, (int) $panel['id']);
    if ($freshPanel !== null) {
        $panel = $freshPanel;
    }

    $inputs = default_roof_inputs(($isEdit || $savedRoofFit !== null) ? $savedRoofFit : null);
    $errors = [];
    $rowErrors = [];
    $roofResult = null;

    if (strtoupper($method) !== 'POST') {
        return [
            'inputs' => $inputs,
            'errors' => $errors,
            'rowErrors' => $rowErrors,
            'roofResult' => null,
            'panel' => $panel,
        ];
    }

    $roofWidthRaw = trim((string) ($postData['roof_width_m'] ?? ''));
    $roofLengthRaw = trim((string) ($postData['roof_length_m'] ?? ''));
    $rawObstructions = $postData['obstructions'] ?? [];

    $preservedObstructions = [];
    if (is_array($rawObstructions)) {
        foreach ($rawObstructions as $obs) {
            if (!is_array($obs)) {
                continue;
            }
            $preservedObstructions[] = [
                'label' => trim((string) ($obs['label'] ?? '')),
                'width_m' => trim((string) ($obs['width_m'] ?? '')),
                'length_m' => trim((string) ($obs['length_m'] ?? '')),
                'left_m' => trim((string) ($obs['left_m'] ?? '')),
                'top_m' => trim((string) ($obs['top_m'] ?? '')),
            ];
        }
    }

    $inputs = [
        'roof_width_m' => $roofWidthRaw,
        'roof_length_m' => $roofLengthRaw,
        'obstructions' => $preservedObstructions,
    ];

    $roofWidthDec = parse_roof_decimal($roofWidthRaw, ROOF_MEASUREMENT_PRECISION_DECIMALS);
    if ($roofWidthDec === null || bccomp($roofWidthDec, '0', 3) <= 0 || bccomp($roofWidthDec, '999.999', 3) > 0) {
        $errors['roof_width_m'] = 'Roof width must be a positive number in metres (up to 3 decimal places).';
    }

    $roofLengthDec = parse_roof_decimal($roofLengthRaw, ROOF_MEASUREMENT_PRECISION_DECIMALS);
    if ($roofLengthDec === null || bccomp($roofLengthDec, '0', 3) <= 0 || bccomp($roofLengthDec, '999.999', 3) > 0) {
        $errors['roof_length_m'] = 'Roof length must be a positive number in metres (up to 3 decimal places).';
    }

    $panelLenDec = parse_roof_decimal((string) ($panel['length_m'] ?? '0'), ROOF_MEASUREMENT_PRECISION_DECIMALS);
    $panelWidDec = parse_roof_decimal((string) ($panel['width_m'] ?? '0'), ROOF_MEASUREMENT_PRECISION_DECIMALS);
    if (
        $panelLenDec === null || bccomp($panelLenDec, '0', 3) <= 0
        || $panelWidDec === null || bccomp($panelWidDec, '0', 3) <= 0
    ) {
        $errors['panel'] = 'Selected solar panel dimensions must be positive before roof layout can be calculated.';
    }

    $roofWidthMm = $roofWidthDec !== null ? metres_to_mm($roofWidthDec, 'roof_width_m') : 0;
    $roofLengthMm = $roofLengthDec !== null ? metres_to_mm($roofLengthDec, 'roof_length_m') : 0;

    $validatedObstructions = [];
    foreach ($preservedObstructions as $idx => $obs) {
        $rErr = [];
        $rowNum = $idx + 1;
        $label = $obs['label'];
        if (mb_strlen($label) > 60) {
            $rErr['label'] = 'Label must be 60 characters or fewer.';
        }

        $wDec = parse_roof_decimal($obs['width_m'], ROOF_MEASUREMENT_PRECISION_DECIMALS);
        if ($wDec === null || bccomp($wDec, '0', 3) <= 0) {
            $rErr['width_m'] = 'Width must be greater than 0 m (up to 3 decimal places).';
        }

        $lDec = parse_roof_decimal($obs['length_m'], ROOF_MEASUREMENT_PRECISION_DECIMALS);
        if ($lDec === null || bccomp($lDec, '0', 3) <= 0) {
            $rErr['length_m'] = 'Length must be greater than 0 m (up to 3 decimal places).';
        }

        $leftDec = parse_roof_decimal($obs['left_m'], ROOF_MEASUREMENT_PRECISION_DECIMALS);
        if ($leftDec === null || bccomp($leftDec, '0', 3) < 0) {
            $rErr['left_m'] = 'Distance from left edge must be 0 m or greater.';
        }

        $topDec = parse_roof_decimal($obs['top_m'], ROOF_MEASUREMENT_PRECISION_DECIMALS);
        if ($topDec === null || bccomp($topDec, '0', 3) < 0) {
            $rErr['top_m'] = 'Distance from top edge must be 0 m or greater.';
        }

        if ($rErr === [] && $roofWidthMm > 0 && $roofLengthMm > 0) {
            $wMm = metres_to_mm($wDec, 'obs_width');
            $lMm = metres_to_mm($lDec, 'obs_length');
            $leftMm = metres_to_mm($leftDec, 'obs_left');
            $topMm = metres_to_mm($topDec, 'obs_top');

            if ($leftMm + $wMm > $roofWidthMm) {
                $rErr['bounds_x'] = "Obstruction #{$rowNum} extends past the right edge of the roof.";
            }
            if ($topMm + $lMm > $roofLengthMm) {
                $rErr['bounds_y'] = "Obstruction #{$rowNum} extends past the bottom edge of the roof.";
            }
        }

        if ($rErr !== []) {
            $rowErrors[$idx] = $rErr;
        } else {
            $validatedObstructions[] = [
                'label' => $label !== '' ? $label : "Obstruction #{$rowNum}",
                'width_m' => $wDec,
                'length_m' => $lDec,
                'left_m' => $leftDec,
                'top_m' => $topDec,
            ];
        }
    }

    if ($rowErrors !== []) {
        $affected = array_map(static fn(int $i): string => '#' . ($i + 1), array_keys($rowErrors));
        $errors['obstructions'] = 'Please correct invalid obstruction row(s): ' . implode(', ', $affected) . '.';
    }

    if ($errors !== [] || $rowErrors !== []) {
        return [
            'inputs' => $inputs,
            'errors' => $errors,
            'rowErrors' => $rowErrors,
            'roofResult' => null,
            'panel' => $panel,
        ];
    }

    $panelsNeeded = (int) ($sessionAssessment['assessment']['panel_count'] ?? 0);

    $layout = calculate_roof_layout(
        $roofWidthDec,
        $roofLengthDec,
        $panelLenDec,
        $panelWidDec,
        (int) $panel['wattage_w'],
        $panelsNeeded,
        $validatedObstructions
    );

    $adjustedGeneration = calculate_roof_adjusted_generation(
        $layout['installed_capacity_kw'],
        $sessionAssessment['solar_data']['monthly'],
        $sessionAssessment['assessment']['performance_ratio']
    );

    $roofResult = [
        'inputs' => $inputs,
        'layout' => $layout,
        'adjusted_generation' => $adjustedGeneration,
        'panel' => $panel,
    ];

    return [
        'inputs' => $inputs,
        'errors' => [],
        'rowErrors' => [],
        'roofResult' => $roofResult,
        'panel' => $panel,
    ];
}
