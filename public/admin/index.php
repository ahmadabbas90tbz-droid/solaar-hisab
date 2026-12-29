<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/bootstrap.php';
require_once dirname(__DIR__, 2) . '/views/layout.php';

$adminUser = require_admin($pdo);
$counts = get_panel_counts($pdo);
$ratesState = get_system_rates($pdo);

render_layout_start('Solaar Hisab Administration', true, $adminUser);
?>
<div class="row justify-content-center">
  <div class="col-lg-10">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
      <div>
        <h1 class="h2 fw-bold mb-1">Solaar Hisab Administration</h1>
        <p class="text-secondary mb-0">
          Manage solar panel specifications and unit prices used by the public household calculator.
        </p>
      </div>
      <div class="d-flex flex-wrap gap-2">
        <a href="<?= e(app_url('/admin/panels.php')) ?>" class="btn btn-dark">
          Manage Solar Panels
        </a>
        <a href="<?= e(app_url('/admin/rates.php')) ?>" class="btn btn-outline-dark">
          Rates &amp; Installation Costs
        </a>
      </div>
    </div>

    <div class="row g-3 mb-4">
      <div class="col-md-4">
        <div class="card border-0 shadow-sm h-100">
          <div class="card-body">
            <div class="text-secondary small">Total Panel Models</div>
            <div class="display-6 fw-bold"><?= e($counts['total']) ?></div>
          </div>
        </div>
      </div>
      <div class="col-md-4">
        <div class="card border-0 shadow-sm h-100">
          <div class="card-body">
            <div class="text-secondary small">Active Panels (Publicly Selectable)</div>
            <div class="display-6 fw-bold text-success"><?= e($counts['active']) ?></div>
          </div>
        </div>
      </div>
      <div class="col-md-4">
        <div class="card border-0 shadow-sm h-100">
          <div class="card-body">
            <div class="text-secondary small">Inactive Panels</div>
            <div class="display-6 fw-bold text-muted"><?= e($counts['inactive']) ?></div>
          </div>
        </div>
      </div>
    </div>

    <?php if ($counts['active'] === 0): ?>
      <div class="alert alert-warning" role="alert">
        <strong>Catalog Notice:</strong> There are currently no active solar panels. The public calculator
        will stay disabled until you add or activate at least one panel model.
      </div>
    <?php endif; ?>

    <div class="card border-0 shadow-sm mb-4">
      <div class="card-body p-4 d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-3">
        <div>
          <h2 class="h5 fw-bold mb-1">Panel Catalog &amp; Pricing</h2>
          <p class="text-secondary small mb-0">
            Add new solar panels, update prices in PKR, or toggle active/inactive status. Saved price updates
            apply immediately to the next household calculation.
          </p>
        </div>
        <div class="d-flex gap-2">
          <a href="<?= e(app_url('/admin/panels.php?action=create')) ?>" class="btn btn-success">
            Add Panel
          </a>
          <a href="<?= e(app_url('/admin/panels.php')) ?>" class="btn btn-outline-secondary">
            View All Panels
          </a>
        </div>
      </div>
    </div>

    <div class="card border-0 shadow-sm">
      <div class="card-body p-4 d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-3">
        <div>
          <h2 class="h5 fw-bold mb-1">Rates &amp; Installation Costs</h2>
          <?php if ($ratesState['complete']): ?>
            <?php $r = $ratesState['rates']; ?>
            <p class="text-secondary small mb-0">
              Purchase: <strong><?= e(format_pkr($r['purchase_rate_pkr'])) ?>/kWh</strong> &bull;
              Export: <strong><?= e(format_pkr($r['export_rate_pkr'])) ?>/kWh</strong> &bull;
              Fixed: <strong><?= e(format_pkr($r['fixed_monthly_charge_pkr'])) ?>/month</strong> &bull;
              Install: <strong><?= e(format_pkr($r['install_cost_per_kw_pkr'])) ?>/kW</strong>
            </p>
          <?php else: ?>
            <p class="text-warning-emphasis small mb-0">
              Financial settings are incomplete. Missing: <?= e(implode(', ', $ratesState['missing'])) ?>.
            </p>
          <?php endif; ?>
        </div>
        <div>
          <a href="<?= e(app_url('/admin/rates.php')) ?>" class="btn btn-primary">
            Configure Rates &amp; Costs
          </a>
        </div>
      </div>
    </div>
  </div>
</div>
<?php
render_layout_end();
