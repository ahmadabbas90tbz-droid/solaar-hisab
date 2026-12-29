<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/bootstrap.php';
require_once dirname(__DIR__, 2) . '/views/layout.php';

$adminUser = require_admin($pdo);
$ratesState = get_system_rates($pdo);

$errors = [];
$values = [
    'purchase_rate_pkr' => $ratesState['raw_row']['purchase_rate_pkr'] ?? '',
    'export_rate_pkr' => $ratesState['raw_row']['export_rate_pkr'] ?? '',
    'fixed_monthly_charge_pkr' => $ratesState['raw_row']['fixed_monthly_charge_pkr'] ?? '',
    'install_cost_per_kw_pkr' => $ratesState['raw_row']['install_cost_per_kw_pkr'] ?? '',
];

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
    require_valid_csrf();

    $submitted = [
        'purchase_rate_pkr' => trim((string) ($_POST['purchase_rate_pkr'] ?? '')),
        'export_rate_pkr' => trim((string) ($_POST['export_rate_pkr'] ?? '')),
        'fixed_monthly_charge_pkr' => trim((string) ($_POST['fixed_monthly_charge_pkr'] ?? '')),
        'install_cost_per_kw_pkr' => trim((string) ($_POST['install_cost_per_kw_pkr'] ?? '')),
    ];

    $validation = validate_rates_input($submitted);
    $errors = $validation['errors'];
    $values = $submitted;

    if ($errors === []) {
        save_system_rates($pdo, $validation['data'], (int) $adminUser['id']);
        set_flash(
            'success',
            'Rates and installation costs saved. New household calculations will use these updated values.'
        );
        redirect_to('/admin/rates.php');
    }
}

render_layout_start('Rates & Installation Costs — Solaar Hisab Administration', true, $adminUser);
?>
<div class="row justify-content-center">
  <div class="col-lg-8">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
      <div>
        <h1 class="h2 fw-bold mb-1">Rates &amp; Installation Costs</h1>
        <p class="text-secondary mb-0">
          Configure electricity tariff rates, monthly fixed charges, and installation charges per installed kW.
          Panel purchase prices are managed separately in <a href="<?= e(app_url('/admin/panels.php')) ?>">Manage Panels</a>.
        </p>
      </div>
      <div>
        <a href="<?= e(app_url('/admin/index.php')) ?>" class="btn btn-outline-secondary btn-sm">
          Back to Dashboard
        </a>
      </div>
    </div>

    <?php if (!$ratesState['complete'] && $errors === []): ?>
      <div class="alert alert-warning" role="alert">
        <strong>Incomplete Configuration:</strong> The following settings have not been saved yet:
        <?= e(implode(', ', $ratesState['missing'])) ?>. Enter <code>0</code> if a charge or export credit does not apply.
      </div>
    <?php endif; ?>

    <div class="card border-0 shadow-sm">
      <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
        <span class="fw-semibold">Financial Settings</span>
        <?php if (!empty($ratesState['updated_at'])): ?>
          <span class="small text-secondary">
            Last updated: <?= e($ratesState['updated_at']) ?>
            <?php if (!empty($ratesState['updated_by_username'])): ?>
              by <strong><?= e($ratesState['updated_by_username']) ?></strong>
            <?php endif; ?>
          </span>
        <?php endif; ?>
      </div>
      <div class="card-body p-4">
        <form method="post" action="<?= e(app_url('/admin/rates.php')) ?>" novalidate>
          <?= csrf_field() ?>

          <div class="row g-3">
            <div class="col-md-6">
              <label for="purchase_rate_pkr" class="form-label fw-semibold">
                Electricity purchase rate (PKR/kWh)
              </label>
              <input
                type="number"
                min="0"
                step="0.01"
                class="form-control <?= isset($errors['purchase_rate_pkr']) ? 'is-invalid' : '' ?>"
                id="purchase_rate_pkr"
                name="purchase_rate_pkr"
                value="<?= e((string) $values['purchase_rate_pkr']) ?>"
                required
              >
              <div class="form-text">Cost per kWh imported from the grid.</div>
              <?php if (isset($errors['purchase_rate_pkr'])): ?>
                <div class="invalid-feedback d-block"><?= e($errors['purchase_rate_pkr']) ?></div>
              <?php endif; ?>
            </div>

            <div class="col-md-6">
              <label for="export_rate_pkr" class="form-label fw-semibold">
                Solar export rate (PKR/kWh)
              </label>
              <input
                type="number"
                min="0"
                step="0.01"
                class="form-control <?= isset($errors['export_rate_pkr']) ? 'is-invalid' : '' ?>"
                id="export_rate_pkr"
                name="export_rate_pkr"
                value="<?= e((string) $values['export_rate_pkr']) ?>"
                required
              >
              <div class="form-text">Estimated credit per kWh exported to the grid (enter 0 if none).</div>
              <?php if (isset($errors['export_rate_pkr'])): ?>
                <div class="invalid-feedback d-block"><?= e($errors['export_rate_pkr']) ?></div>
              <?php endif; ?>
            </div>

            <div class="col-md-6">
              <label for="fixed_monthly_charge_pkr" class="form-label fw-semibold">
                Fixed electricity charge (PKR/month)
              </label>
              <input
                type="number"
                min="0"
                step="0.01"
                class="form-control <?= isset($errors['fixed_monthly_charge_pkr']) ? 'is-invalid' : '' ?>"
                id="fixed_monthly_charge_pkr"
                name="fixed_monthly_charge_pkr"
                value="<?= e((string) $values['fixed_monthly_charge_pkr']) ?>"
                required
              >
              <div class="form-text">Fixed monthly utility charge applied to both pre-solar and post-solar modeled bills.</div>
              <?php if (isset($errors['fixed_monthly_charge_pkr'])): ?>
                <div class="invalid-feedback d-block"><?= e($errors['fixed_monthly_charge_pkr']) ?></div>
              <?php endif; ?>
            </div>

            <div class="col-md-6">
              <label for="install_cost_per_kw_pkr" class="form-label fw-semibold">
                Installation charge (PKR per installed kW)
              </label>
              <input
                type="number"
                min="0"
                step="0.01"
                class="form-control <?= isset($errors['install_cost_per_kw_pkr']) ? 'is-invalid' : '' ?>"
                id="install_cost_per_kw_pkr"
                name="install_cost_per_kw_pkr"
                value="<?= e((string) $values['install_cost_per_kw_pkr']) ?>"
                required
              >
              <div class="form-text">Balance-of-system and installation cost per installed kW (inverter, mounting, wiring, labor).</div>
              <?php if (isset($errors['install_cost_per_kw_pkr'])): ?>
                <div class="invalid-feedback d-block"><?= e($errors['install_cost_per_kw_pkr']) ?></div>
              <?php endif; ?>
            </div>
          </div>

          <div class="mt-4 d-flex gap-2">
            <button type="submit" class="btn btn-success px-4">Save Rates &amp; Installation Costs</button>
            <a href="<?= e(app_url('/admin/index.php')) ?>" class="btn btn-outline-secondary">Cancel</a>
          </div>
        </form>
      </div>
    </div>
  </div>
</div>
<?php
render_layout_end();
