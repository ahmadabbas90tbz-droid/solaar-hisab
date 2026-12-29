<?php
declare(strict_types=1);

require_once __DIR__ . '/cities.php';
require_once __DIR__ . '/panel_repository.php';
require_once __DIR__ . '/nasa_power_client.php';
require_once __DIR__ . '/solar_assessment_calculator.php';
require_once __DIR__ . '/financial_calculator.php';

/**
 * Validate and execute the Phase 2 household solar assessment request.
 */
function default_billing_rows(?array $savedEntries = null): array
{
    if (is_array($savedEntries) && $savedEntries !== []) {
        $rows = [];
        foreach ($savedEntries as $entry) {
            $rows[] = [
                'month' => (string) ($entry['month'] ?? ''),
                'year' => (string) ($entry['year'] ?? ''),
                'kwh' => (string) ($entry['kwh'] ?? ''),
                'bill_pkr' => (string) ($entry['bill_pkr'] ?? ''),
            ];
        }
        return $rows;
    }

    $currentYear = (int) date('Y');
    $currentMonth = (int) date('n');
    return [
        [
            'month' => (string) $currentMonth,
            'year' => (string) $currentYear,
            'kwh' => '',
            'bill_pkr' => '',
        ],
    ];
}

function handle_solar_assessment_request(
    PDO $pdo,
    string $method,
    array $postData,
    array $solarConfig,
    ?array $sessionAssessment = null,
    bool $isEdit = false,
    ?callable $httpFetcher = null
): array {
    $activePanels = list_active_panels($pdo);
    $hasActivePanels = $activePanels !== [];
    $cities = get_supported_cities();

    $selectedCity = '';
    $selectedPanelId = '';
    $daytimeSharePct = DEFAULT_DAYTIME_SHARE_PCT;
    $rows = default_billing_rows(null);
    $errors = [];
    $rowErrors = [];
    $solarError = null;
    $assessmentResult = null;

    if (strtoupper($method) !== 'POST') {
        if ($isEdit && is_array($sessionAssessment)) {
            $selectedCity = (string) ($sessionAssessment['city_key'] ?? '');
            $selectedPanelId = (string) ($sessionAssessment['panel_id'] ?? '');
            $daytimeSharePct = (string) ($sessionAssessment['daytime_share_pct'] ?? DEFAULT_DAYTIME_SHARE_PCT);
            $rows = default_billing_rows($sessionAssessment['entries'] ?? null);
        }

        return [
            'cities' => $cities,
            'activePanels' => $activePanels,
            'hasActivePanels' => $hasActivePanels,
            'selectedCity' => $selectedCity,
            'selectedPanelId' => $selectedPanelId,
            'daytimeSharePct' => $daytimeSharePct,
            'rows' => $rows,
            'errors' => $errors,
            'rowErrors' => $rowErrors,
            'solarError' => $solarError,
            'assessmentResult' => null,
        ];
    }

    $selectedCity = strtolower(trim((string) ($postData['city'] ?? '')));
    $selectedPanelId = trim((string) ($postData['panel_id'] ?? ''));
    $daytimeShareRaw = trim((string) ($postData['daytime_share_pct'] ?? DEFAULT_DAYTIME_SHARE_PCT));
    $daytimeSharePct = $daytimeShareRaw;
    $rawMonths = $postData['months'] ?? [];
    $forceRefresh = !empty($postData['retry_solar']);

    // Preserve submitted rows exactly for re-display on any validation or API error.
    $rows = [];
    if (is_array($rawMonths)) {
        foreach ($rawMonths as $row) {
            if (!is_array($row)) {
                continue;
            }
            $rows[] = [
                'month' => trim((string) ($row['month'] ?? '')),
                'year' => trim((string) ($row['year'] ?? '')),
                'kwh' => trim((string) ($row['kwh'] ?? '')),
                'bill_pkr' => trim((string) ($row['bill_pkr'] ?? '')),
            ];
        }
    }
    if ($rows === []) {
        $rows = default_billing_rows(null);
    }

    if (!$hasActivePanels) {
        $errors['catalog'] = 'No active solar panel models are currently available. Please try again after an administrator activates a panel.';
        return [
            'cities' => $cities,
            'activePanels' => $activePanels,
            'hasActivePanels' => $hasActivePanels,
            'selectedCity' => $selectedCity,
            'selectedPanelId' => $selectedPanelId,
            'daytimeSharePct' => $daytimeSharePct,
            'rows' => $rows,
            'errors' => $errors,
            'rowErrors' => $rowErrors,
            'solarError' => null,
            'assessmentResult' => null,
        ];
    }

    if (
        !preg_match('/^\d+(?:\.\d{1,2})?$/', $daytimeShareRaw)
        || bccomp($daytimeShareRaw, '0', 2) < 0
        || bccomp($daytimeShareRaw, '100', 2) > 0
    ) {
        $errors['daytime_share_pct'] = 'Daytime electricity use percentage must be between 0% and 100%.';
    } else {
        $daytimeSharePct = bcadd($daytimeShareRaw, '0', 2);
        if (str_ends_with($daytimeSharePct, '.00')) {
            $daytimeSharePct = substr($daytimeSharePct, 0, -3);
        }
    }

    $city = find_supported_city($selectedCity);
    if ($city === null) {
        $errors['city'] = 'Please select a supported Pakistani city.';
    }

    $selectedPanel = null;
    if ($selectedPanelId === '' || !ctype_digit($selectedPanelId) || (int) $selectedPanelId <= 0) {
        $errors['panel_id'] = 'Please select an active solar panel model.';
    } else {
        $panel = find_panel_by_id($pdo, (int) $selectedPanelId);
        if ($panel === null || (int) $panel['is_active'] !== 1) {
            $errors['panel_id'] = 'The selected solar panel is unavailable. Please select another active panel.';
        } else {
            $selectedPanel = $panel;
        }
    }

    if (!is_array($rawMonths) || count($rawMonths) < 1 || count($rawMonths) > 12) {
        $errors['months'] = 'Please enter between 1 and 12 distinct billing months.';
    } else {
        $validatedEntries = [];
        $seenMonthKeys = [];
        $chronologicalIndices = [];

        foreach ($rows as $idx => $row) {
            $rErr = [];
            $mRaw = $row['month'];
            $yRaw = $row['year'];
            $kwhRaw = $row['kwh'];
            $billRaw = $row['bill_pkr'];

            $monthInt = ctype_digit($mRaw) ? (int) $mRaw : 0;
            $yearInt = ctype_digit($yRaw) ? (int) $yRaw : 0;

            if ($monthInt < 1 || $monthInt > 12) {
                $rErr['month'] = 'Choose month 1–12.';
            }
            if ($yearInt < 2000 || $yearInt > 2100) {
                $rErr['year'] = 'Enter a valid 4-digit year.';
            }

            if ($monthInt >= 1 && $monthInt <= 12 && $yearInt >= 2000 && $yearInt <= 2100) {
                $ymKey = sprintf('%04d-%02d', $yearInt, $monthInt);
                if (isset($seenMonthKeys[$ymKey])) {
                    $rErr['duplicate'] = "Duplicate billing month ({$ymKey}).";
                    $errors['months'] = 'Duplicate billing months are not allowed.';
                } else {
                    $seenMonthKeys[$ymKey] = true;
                    $chronologicalIndices[] = ($yearInt * 12) + ($monthInt - 1);
                }
            }

            if (!preg_match('/^\d+(?:\.\d{1,2})?$/', $kwhRaw) || bccomp($kwhRaw, '0', 2) < 0) {
                $rErr['kwh'] = 'Consumption (kWh) must be 0 or greater.';
            }

            if (!preg_match('/^\d+(?:\.\d{1,2})?$/', $billRaw) || bccomp($billRaw, '0', 2) < 0) {
                $rErr['bill_pkr'] = 'Bill amount (PKR) must be 0 or greater.';
            }

            if ($rErr !== []) {
                $rowErrors[$idx] = $rErr;
            } else {
                $validatedEntries[] = [
                    'month' => $monthInt,
                    'year' => $yearInt,
                    'kwh' => bcadd($kwhRaw, '0', 2),
                    'bill_pkr' => bcadd($billRaw, '0', 2),
                ];
            }
        }

        if ($rowErrors !== [] && !isset($errors['months'])) {
            $errors['months'] = 'Please fix the highlighted billing month entries below.';
        }

        if ($chronologicalIndices !== [] && (max($chronologicalIndices) - min($chronologicalIndices)) > 11) {
            $errors['months'] = 'All entered billing months must fall within a single 12-month window so seasons from different years are not double-counted.';
        }
    }

    if ($errors !== [] || $rowErrors !== [] || $city === null || $selectedPanel === null) {
        return [
            'cities' => $cities,
            'activePanels' => $activePanels,
            'hasActivePanels' => $hasActivePanels,
            'selectedCity' => $selectedCity,
            'selectedPanelId' => $selectedPanelId,
            'daytimeSharePct' => $daytimeSharePct,
            'rows' => $rows,
            'errors' => $errors,
            'rowErrors' => $rowErrors,
            'solarError' => null,
            'assessmentResult' => null,
        ];
    }

    $solarData = get_monthly_solar_radiation(
        $pdo,
        $city['latitude'],
        $city['longitude'],
        (int) ($solarConfig['nasa_timeout_seconds'] ?? 12),
        (int) ($solarConfig['cache_ttl_days'] ?? 90),
        $httpFetcher,
        $forceRefresh
    );

    if (!$solarData['ok']) {
        $solarError = (string) ($solarData['error'] ?? 'Solar radiation data is temporarily unavailable.');
        return [
            'cities' => $cities,
            'activePanels' => $activePanels,
            'hasActivePanels' => $hasActivePanels,
            'selectedCity' => $selectedCity,
            'selectedPanelId' => $selectedPanelId,
            'daytimeSharePct' => $daytimeSharePct,
            'rows' => $rows,
            'errors' => $errors,
            'rowErrors' => $rowErrors,
            'solarError' => $solarError,
            'assessmentResult' => null,
        ];
    }

    $billingSummary = summarize_billing_months($validatedEntries);

    try {
        $sizingAndGen = calculate_solar_assessment(
            $billingSummary['annual_consumption_exact'],
            $solarData['monthly'],
            (string) ($solarConfig['performance_ratio'] ?? '0.80'),
            (int) $selectedPanel['wattage_w'],
            (string) $selectedPanel['price_pkr']
        );
    } catch (InvalidArgumentException $exc) {
        $solarError = $exc->getMessage();
        return [
            'cities' => $cities,
            'activePanels' => $activePanels,
            'hasActivePanels' => $hasActivePanels,
            'selectedCity' => $selectedCity,
            'selectedPanelId' => $selectedPanelId,
            'daytimeSharePct' => $daytimeSharePct,
            'rows' => $rows,
            'errors' => $errors,
            'rowErrors' => $rowErrors,
            'solarError' => $solarError,
            'assessmentResult' => null,
        ];
    }

    $assessmentResult = [
        'city_key' => $city['key'],
        'city' => $city,
        'panel_id' => (int) $selectedPanel['id'],
        'panel' => $selectedPanel,
        'daytime_share_pct' => $daytimeSharePct,
        'entries' => $billingSummary['entries'],
        'billing' => $billingSummary,
        'solar_data' => $solarData,
        'assessment' => $sizingAndGen,
    ];

    return [
        'cities' => $cities,
        'activePanels' => $activePanels,
        'hasActivePanels' => $hasActivePanels,
        'selectedCity' => $selectedCity,
        'selectedPanelId' => $selectedPanelId,
        'daytimeSharePct' => $daytimeSharePct,
        'rows' => $rows,
        'errors' => [],
        'rowErrors' => [],
        'solarError' => null,
        'assessmentResult' => $assessmentResult,
    ];
}
