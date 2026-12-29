<?php
declare(strict_types=1);

/**
 * Request handler for the public solar panel & cost calculator.
 */
const ALLOWED_TARGET_KW = ['5', '7', '10'];

function handle_calculator_request(PDO $pdo, string $method, array $postData): array
{
    $activePanels = list_active_panels($pdo);
    $hasActivePanels = $activePanels !== [];

    $selectedTarget = '';
    $selectedPanelId = '';
    $errors = [];
    $result = null;
    $selectedPanel = null;

    if (strtoupper($method) === 'POST') {
        $selectedTarget = trim((string) ($postData['target_kw'] ?? ''));
        $selectedPanelId = trim((string) ($postData['panel_id'] ?? ''));

        if (!$hasActivePanels) {
            $errors['catalog'] = 'No active solar panel models are currently available. Calculation is unavailable until an administrator activates a panel.';
            return [
                'activePanels' => $activePanels,
                'hasActivePanels' => $hasActivePanels,
                'selectedTarget' => $selectedTarget,
                'selectedPanelId' => $selectedPanelId,
                'errors' => $errors,
                'result' => null,
                'selectedPanel' => null,
            ];
        }

        if (!in_array($selectedTarget, ALLOWED_TARGET_KW, true)) {
            $errors['target_kw'] = 'Please choose a supported target system size: 5 kW, 7 kW, or 10 kW.';
        }

        if ($selectedPanelId === '' || !ctype_digit($selectedPanelId) || (int) $selectedPanelId <= 0) {
            $errors['panel_id'] = 'Please select an available solar panel.';
        } else {
            $panel = find_panel_by_id($pdo, (int) $selectedPanelId);
            if ($panel === null || (int) $panel['is_active'] !== 1) {
                $errors['panel_id'] = 'The selected solar panel is unavailable. Please select another available panel.';
            } else {
                $selectedPanel = $panel;
            }
        }

        if ($errors === [] && $selectedPanel !== null) {
            $result = calculate_panel_sizing(
                $selectedTarget,
                (int) $selectedPanel['wattage_w'],
                (string) $selectedPanel['price_pkr']
            );
        }
    }

    return [
        'activePanels' => $activePanels,
        'hasActivePanels' => $hasActivePanels,
        'selectedTarget' => $selectedTarget,
        'selectedPanelId' => $selectedPanelId,
        'errors' => $errors,
        'result' => $result,
        'selectedPanel' => $selectedPanel,
    ];
}
