<?php
declare(strict_types=1);

/**
 * PDO repository & validation for admin-managed electricity rates and installation costs.
 *
 * Explicitly distinguishes missing (NULL) settings from an explicitly configured 0.00.
 */

const SYSTEM_RATE_LABELS = [
    'purchase_rate_pkr' => 'Electricity purchase rate (PKR/kWh)',
    'export_rate_pkr' => 'Solar export rate (PKR/kWh)',
    'fixed_monthly_charge_pkr' => 'Fixed electricity charge (PKR/month)',
    'install_cost_per_kw_pkr' => 'Installation charge (PKR per installed kW)',
];

function validate_rates_input(array $input): array
{
    $errors = [];
    $data = [];

    foreach (SYSTEM_RATE_LABELS as $field => $label) {
        $raw = trim((string) ($input[$field] ?? ''));
        $maxVal = $field === 'install_cost_per_kw_pkr' ? '9999999999.99' : '99999999.99';

        if ($raw === '') {
            $errors[$field] = "{$label} is required (enter 0 if none).";
        } elseif (!preg_match('/^\d+(?:\.\d{1,2})?$/', $raw) || bccomp($raw, '0', 2) < 0) {
            $errors[$field] = "{$label} must be a non-negative number (up to 2 decimal places).";
        } elseif (bccomp($raw, $maxVal, 2) > 0) {
            $errors[$field] = "{$label} exceeds the maximum allowed value.";
        } else {
            $data[$field] = bcadd($raw, '0', 2);
        }
    }

    return [
        'errors' => $errors,
        'data' => $data,
    ];
}

/**
 * Fetch current system rates and report any missing settings explicitly.
 *
 * @return array{
 *     complete: bool,
 *     missing: list<string>,
 *     rates: ?array{
 *         purchase_rate_pkr: string,
 *         export_rate_pkr: string,
 *         fixed_monthly_charge_pkr: string,
 *         install_cost_per_kw_pkr: string
 *     },
 *     raw_row: ?array,
 *     updated_at: ?string,
 *     updated_by_username: ?string
 * }
 */
function get_system_rates(PDO $pdo): array
{
    $stmt = $pdo->query(
        'SELECT r.id, r.purchase_rate_pkr, r.export_rate_pkr, r.fixed_monthly_charge_pkr,
                r.install_cost_per_kw_pkr, r.updated_at, a.username AS updated_by_username
         FROM system_rates_config r
         LEFT JOIN admins a ON a.id = r.updated_by_admin_id
         WHERE r.id = 1
         LIMIT 1'
    );
    $row = $stmt->fetch();

    if ($row === false) {
        return [
            'complete' => false,
            'missing' => array_values(SYSTEM_RATE_LABELS),
            'rates' => null,
            'raw_row' => null,
            'updated_at' => null,
            'updated_by_username' => null,
        ];
    }

    $missing = [];
    $rates = [];
    foreach (SYSTEM_RATE_LABELS as $field => $label) {
        $val = $row[$field] ?? null;
        if ($val === null || $val === '') {
            $missing[] = $label;
        } else {
            $rates[$field] = bcadd((string) $val, '0', 2);
        }
    }

    return [
        'complete' => ($missing === []),
        'missing' => $missing,
        'rates' => ($missing === []) ? $rates : null,
        'raw_row' => $row,
        'updated_at' => (string) ($row['updated_at'] ?? ''),
        'updated_by_username' => $row['updated_by_username'] !== null ? (string) $row['updated_by_username'] : null,
    ];
}

function save_system_rates(PDO $pdo, array $data, int $adminId): void
{
    $stmt = $pdo->prepare(
        'INSERT INTO system_rates_config
            (id, purchase_rate_pkr, export_rate_pkr, fixed_monthly_charge_pkr, install_cost_per_kw_pkr, updated_by_admin_id)
         VALUES
            (1, :purchase, :export, :fixed, :install, :admin_id)
         ON DUPLICATE KEY UPDATE
            purchase_rate_pkr = VALUES(purchase_rate_pkr),
            export_rate_pkr = VALUES(export_rate_pkr),
            fixed_monthly_charge_pkr = VALUES(fixed_monthly_charge_pkr),
            install_cost_per_kw_pkr = VALUES(install_cost_per_kw_pkr),
            updated_by_admin_id = VALUES(updated_by_admin_id)'
    );
    $stmt->execute([
        ':purchase' => $data['purchase_rate_pkr'],
        ':export' => $data['export_rate_pkr'],
        ':fixed' => $data['fixed_monthly_charge_pkr'],
        ':install' => $data['install_cost_per_kw_pkr'],
        ':admin_id' => $adminId,
    ]);
}
