<?php
declare(strict_types=1);

/**
 * PDO repository & PHP validation logic for SolarPanel records.
 */
function validate_panel_input(array $input, PDO $pdo, ?int $ignoreId = null): array
{
    $errors = [];

    $modelName = trim((string) ($input['model_name'] ?? ''));
    if ($modelName === '') {
        $errors['model_name'] = 'Model name cannot be blank.';
    } elseif (mb_strlen($modelName) > 120) {
        $errors['model_name'] = 'Model name must be 120 characters or fewer.';
    } else {
        if ($ignoreId !== null) {
            $dupStmt = $pdo->prepare('SELECT id FROM solar_panels WHERE model_name = :name AND id <> :id');
            $dupStmt->execute([':name' => $modelName, ':id' => $ignoreId]);
        } else {
            $dupStmt = $pdo->prepare('SELECT id FROM solar_panels WHERE model_name = :name');
            $dupStmt->execute([':name' => $modelName]);
        }
        if ($dupStmt->fetch() !== false) {
            $errors['model_name'] = 'A solar panel with this model name already exists.';
        }
    }

    $wattageRaw = trim((string) ($input['wattage_w'] ?? ''));
    $wattageW = 0;
    if (!preg_match('/^\d+$/', $wattageRaw) || (int) $wattageRaw <= 0) {
        $errors['wattage_w'] = 'Rated wattage must be a positive whole number (greater than 0 W).';
    } else {
        $wattageW = (int) $wattageRaw;
    }

    $lengthRaw = trim((string) ($input['length_m'] ?? ''));
    $lengthM = '0.000';
    if (!preg_match('/^\d+(?:\.\d{1,3})?$/', $lengthRaw) || bccomp($lengthRaw, '0', 3) <= 0) {
        $errors['length_m'] = 'Length must be a positive number in metres (up to 3 decimal places).';
    } elseif (bccomp($lengthRaw, '999.999', 3) > 0) {
        $errors['length_m'] = 'Length must not exceed 999.999 m.';
    } else {
        $lengthM = bcadd($lengthRaw, '0', 3);
    }

    $widthRaw = trim((string) ($input['width_m'] ?? ''));
    $widthM = '0.000';
    if (!preg_match('/^\d+(?:\.\d{1,3})?$/', $widthRaw) || bccomp($widthRaw, '0', 3) <= 0) {
        $errors['width_m'] = 'Width must be a positive number in metres (up to 3 decimal places).';
    } elseif (bccomp($widthRaw, '999.999', 3) > 0) {
        $errors['width_m'] = 'Width must not exceed 999.999 m.';
    } else {
        $widthM = bcadd($widthRaw, '0', 3);
    }

    $priceRaw = trim((string) ($input['price_pkr'] ?? ''));
    $pricePkr = '0.00';
    if (!preg_match('/^\d+(?:\.\d{1,2})?$/', $priceRaw) || bccomp($priceRaw, '0', 2) < 0) {
        $errors['price_pkr'] = 'Price per panel must be a non-negative PKR amount (up to 2 decimal places).';
    } elseif (bccomp($priceRaw, '9999999999.99', 2) > 0) {
        $errors['price_pkr'] = 'Price per panel exceeds the maximum allowed amount.';
    } else {
        $pricePkr = bcadd($priceRaw, '0', 2);
    }

    $isActive = !empty($input['is_active']) && (string) $input['is_active'] !== '0' ? 1 : 0;

    return [
        'errors' => $errors,
        'data' => [
            'model_name' => $modelName,
            'wattage_w' => $wattageW,
            'length_m' => $lengthM,
            'width_m' => $widthM,
            'price_pkr' => $pricePkr,
            'is_active' => $isActive,
        ],
    ];
}

function list_panels(PDO $pdo, string $search = '', string $status = 'all'): array
{
    $sql = 'SELECT id, model_name, wattage_w, length_m, width_m, price_pkr, is_active, created_at, updated_at
            FROM solar_panels WHERE 1=1';
    $params = [];

    $cleanSearch = trim($search);
    if ($cleanSearch !== '') {
        $sql .= ' AND model_name LIKE :search';
        $params[':search'] = '%' . $cleanSearch . '%';
    }

    if ($status === 'active') {
        $sql .= ' AND is_active = 1';
    } elseif ($status === 'inactive') {
        $sql .= ' AND is_active = 0';
    }

    $sql .= ' ORDER BY model_name ASC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function list_active_panels(PDO $pdo): array
{
    $stmt = $pdo->query(
        'SELECT id, model_name, wattage_w, length_m, width_m, price_pkr, is_active
         FROM solar_panels
         WHERE is_active = 1
         ORDER BY model_name ASC'
    );
    return $stmt->fetchAll();
}

function find_panel_by_id(PDO $pdo, int $id): ?array
{
    $stmt = $pdo->prepare(
        'SELECT id, model_name, wattage_w, length_m, width_m, price_pkr, is_active, created_at, updated_at
         FROM solar_panels WHERE id = :id'
    );
    $stmt->execute([':id' => $id]);
    $row = $stmt->fetch();
    return $row === false ? null : $row;
}

function create_panel(PDO $pdo, array $data): int
{
    $stmt = $pdo->prepare(
        'INSERT INTO solar_panels (model_name, wattage_w, length_m, width_m, price_pkr, is_active)
         VALUES (:model_name, :wattage_w, :length_m, :width_m, :price_pkr, :is_active)'
    );
    $stmt->execute([
        ':model_name' => $data['model_name'],
        ':wattage_w' => $data['wattage_w'],
        ':length_m' => $data['length_m'],
        ':width_m' => $data['width_m'],
        ':price_pkr' => $data['price_pkr'],
        ':is_active' => $data['is_active'],
    ]);
    return (int) $pdo->lastInsertId();
}

function update_panel(PDO $pdo, int $id, array $data): void
{
    $stmt = $pdo->prepare(
        'UPDATE solar_panels
         SET model_name = :model_name,
             wattage_w = :wattage_w,
             length_m = :length_m,
             width_m = :width_m,
             price_pkr = :price_pkr,
             is_active = :is_active
         WHERE id = :id'
    );
    $stmt->execute([
        ':id' => $id,
        ':model_name' => $data['model_name'],
        ':wattage_w' => $data['wattage_w'],
        ':length_m' => $data['length_m'],
        ':width_m' => $data['width_m'],
        ':price_pkr' => $data['price_pkr'],
        ':is_active' => $data['is_active'],
    ]);
}

function set_panel_active(PDO $pdo, int $id, bool $isActive): void
{
    $stmt = $pdo->prepare('UPDATE solar_panels SET is_active = :is_active WHERE id = :id');
    $stmt->execute([
        ':id' => $id,
        ':is_active' => $isActive ? 1 : 0,
    ]);
}

function get_panel_counts(PDO $pdo): array
{
    $stmt = $pdo->query(
        'SELECT
            COUNT(*) AS total_count,
            COALESCE(SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END), 0) AS active_count,
            COALESCE(SUM(CASE WHEN is_active = 0 THEN 1 ELSE 0 END), 0) AS inactive_count
         FROM solar_panels'
    );
    $row = $stmt->fetch();
    return [
        'total' => (int) ($row['total_count'] ?? 0),
        'active' => (int) ($row['active_count'] ?? 0),
        'inactive' => (int) ($row['inactive_count'] ?? 0),
    ];
}
