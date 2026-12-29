<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/bootstrap.php';
require_once dirname(__DIR__, 2) . '/views/layout.php';

$adminUser = require_admin($pdo);

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$action = (string) ($_GET['action'] ?? $_POST['action'] ?? 'list');
$search = trim((string) ($_GET['q'] ?? ''));
$statusFilter = (string) ($_GET['status'] ?? 'all');
if (!in_array($statusFilter, ['all', 'active', 'inactive'], true)) {
    $statusFilter = 'all';
}

$formErrors = [];
$formValues = [
    'id' => '',
    'model_name' => '',
    'wattage_w' => '',
    'length_m' => '',
    'width_m' => '',
    'price_pkr' => '',
    'is_active' => '1',
];

if ($method === 'POST') {
    require_valid_csrf();
    $postAction = (string) ($_POST['action'] ?? '');

    if ($postAction === 'toggle') {
        $panelId = (int) ($_POST['panel_id'] ?? 0);
        $panel = $panelId > 0 ? find_panel_by_id($pdo, $panelId) : null;
        if ($panel === null) {
            set_flash('danger', 'Selected panel could not be found.');
        } else {
            $newState = ((int) $panel['is_active'] === 1) ? false : true;
            set_panel_active($pdo, $panelId, $newState);
            set_flash(
                'success',
                sprintf(
                    '"%s" is now %s.',
                    $panel['model_name'],
                    $newState ? 'Active' : 'Inactive'
                )
            );
        }
        $query = http_build_query(array_filter([
            'q' => $search !== '' ? $search : null,
            'status' => $statusFilter !== 'all' ? $statusFilter : null,
        ]));
        redirect_to('/admin/panels.php' . ($query !== '' ? '?' . $query : ''));
    }

    if ($postAction === 'create' || $postAction === 'edit') {
        $editId = $postAction === 'edit' ? (int) ($_POST['panel_id'] ?? 0) : null;
        if ($postAction === 'edit' && ($editId <= 0 || find_panel_by_id($pdo, $editId) === null)) {
            set_flash('danger', 'Panel record not found.');
            redirect_to('/admin/panels.php');
        }

        $submitted = [
            'model_name' => (string) ($_POST['model_name'] ?? ''),
            'wattage_w' => (string) ($_POST['wattage_w'] ?? ''),
            'length_m' => (string) ($_POST['length_m'] ?? ''),
            'width_m' => (string) ($_POST['width_m'] ?? ''),
            'price_pkr' => (string) ($_POST['price_pkr'] ?? ''),
            'is_active' => isset($_POST['is_active']) ? '1' : '0',
        ];

        $validation = validate_panel_input($submitted, $pdo, $editId);
        $formErrors = $validation['errors'];
        $formValues = array_merge($submitted, ['id' => $editId !== null ? (string) $editId : '']);
        $action = $postAction;

        if ($formErrors === []) {
            if ($postAction === 'create') {
                create_panel($pdo, $validation['data']);
                set_flash('success', sprintf('Panel "%s" added.', $validation['data']['model_name']));
            } else {
                update_panel($pdo, (int) $editId, $validation['data']);
                set_flash('success', sprintf('Panel "%s" updated.', $validation['data']['model_name']));
            }
            redirect_to('/admin/panels.php');
        }
    }
} elseif ($action === 'edit') {
    $editId = (int) ($_GET['id'] ?? 0);
    $panel = $editId > 0 ? find_panel_by_id($pdo, $editId) : null;
    if ($panel === null) {
        set_flash('danger', 'Requested solar panel was not found.');
        redirect_to('/admin/panels.php');
    }
    $formValues = [
        'id' => (string) $panel['id'],
        'model_name' => (string) $panel['model_name'],
        'wattage_w' => (string) $panel['wattage_w'],
        'length_m' => (string) $panel['length_m'],
        'width_m' => (string) $panel['width_m'],
        'price_pkr' => (string) $panel['price_pkr'],
        'is_active' => (string) $panel['is_active'],
    ];
}

$panels = list_panels($pdo, $search, $statusFilter);
$showForm = in_array($action, ['create', 'edit'], true);

render_layout_start('Manage Solar Panels — Solaar Hisab Administration', true, $adminUser);
?>
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
  <div>
    <h1 class="h2 fw-bold mb-1">Solar Panel Management</h1>
    <p class="text-secondary mb-0">
      Add, edit, activate, or deactivate solar panel models. Inactive panels remain visible here for management.
    </p>
  </div>
  <div class="d-flex gap-2">
    <?php if ($showForm): ?>
      <a href="<?= e(app_url('/admin/panels.php')) ?>" class="btn btn-outline-secondary">
        Back to Panel List
      </a>
    <?php else: ?>
      <a href="<?= e(app_url('/admin/panels.php?action=create')) ?>" class="btn btn-success">
        + Add Solar Panel
      </a>
    <?php endif; ?>
  </div>
</div>

<?php if ($showForm): ?>
  <div class="card border-0 shadow-sm mb-4">
    <div class="card-header bg-white fw-semibold py-3">
      <?= $action === 'edit' ? 'Edit Solar Panel' : 'Add New Solar Panel' ?>
    </div>
    <div class="card-body p-4">
      <form method="post" action="<?= e(app_url('/admin/panels.php')) ?>" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="<?= e($action) ?>">
        <?php if ($action === 'edit'): ?>
          <input type="hidden" name="panel_id" value="<?= e($formValues['id']) ?>">
        <?php endif; ?>

        <div class="row g-3">
          <div class="col-md-6">
            <label for="model_name" class="form-label fw-semibold">Model Name</label>
            <input
              type="text"
              class="form-control <?= isset($formErrors['model_name']) ? 'is-invalid' : '' ?>"
              id="model_name"
              name="model_name"
              maxlength="120"
              value="<?= e($formValues['model_name']) ?>"
              required
            >
            <?php if (isset($formErrors['model_name'])): ?>
              <div class="invalid-feedback"><?= e($formErrors['model_name']) ?></div>
            <?php endif; ?>
          </div>

          <div class="col-md-3">
            <label for="wattage_w" class="form-label fw-semibold">Rated Wattage (W)</label>
            <input
              type="number"
              min="1"
              step="1"
              class="form-control <?= isset($formErrors['wattage_w']) ? 'is-invalid' : '' ?>"
              id="wattage_w"
              name="wattage_w"
              value="<?= e($formValues['wattage_w']) ?>"
              required
            >
            <?php if (isset($formErrors['wattage_w'])): ?>
              <div class="invalid-feedback"><?= e($formErrors['wattage_w']) ?></div>
            <?php endif; ?>
          </div>

          <div class="col-md-3">
            <label for="price_pkr" class="form-label fw-semibold">Price per Panel (PKR)</label>
            <input
              type="number"
              min="0"
              step="0.01"
              class="form-control <?= isset($formErrors['price_pkr']) ? 'is-invalid' : '' ?>"
              id="price_pkr"
              name="price_pkr"
              value="<?= e($formValues['price_pkr']) ?>"
              required
            >
            <?php if (isset($formErrors['price_pkr'])): ?>
              <div class="invalid-feedback"><?= e($formErrors['price_pkr']) ?></div>
            <?php endif; ?>
          </div>

          <div class="col-md-3">
            <label for="length_m" class="form-label fw-semibold">Length (m)</label>
            <input
              type="number"
              min="0.001"
              step="0.001"
              class="form-control <?= isset($formErrors['length_m']) ? 'is-invalid' : '' ?>"
              id="length_m"
              name="length_m"
              value="<?= e($formValues['length_m']) ?>"
              required
            >
            <?php if (isset($formErrors['length_m'])): ?>
              <div class="invalid-feedback"><?= e($formErrors['length_m']) ?></div>
            <?php endif; ?>
          </div>

          <div class="col-md-3">
            <label for="width_m" class="form-label fw-semibold">Width (m)</label>
            <input
              type="number"
              min="0.001"
              step="0.001"
              class="form-control <?= isset($formErrors['width_m']) ? 'is-invalid' : '' ?>"
              id="width_m"
              name="width_m"
              value="<?= e($formValues['width_m']) ?>"
              required
            >
            <?php if (isset($formErrors['width_m'])): ?>
              <div class="invalid-feedback"><?= e($formErrors['width_m']) ?></div>
            <?php endif; ?>
          </div>

          <div class="col-md-6 d-flex align-items-end">
            <div class="form-check mb-2">
              <input
                class="form-check-input"
                type="checkbox"
                id="is_active"
                name="is_active"
                value="1"
                <?= $formValues['is_active'] === '1' ? 'checked' : '' ?>
              >
              <label class="form-check-label fw-semibold" for="is_active">
                Active (available for household calculations)
              </label>
            </div>
          </div>
        </div>

        <div class="mt-4 d-flex gap-2">
          <button type="submit" class="btn btn-success">
            <?= $action === 'edit' ? 'Save Changes' : 'Save Solar Panel' ?>
          </button>
          <a href="<?= e(app_url('/admin/panels.php')) ?>" class="btn btn-outline-secondary">
            Cancel
          </a>
        </div>
      </form>
    </div>
  </div>
<?php endif; ?>

<div class="card border-0 shadow-sm">
  <div class="card-body border-bottom">
    <form method="get" action="<?= e(app_url('/admin/panels.php')) ?>" class="row g-2 align-items-end">
      <div class="col-md-5">
        <label for="q" class="form-label small fw-semibold mb-1">Search by Model Name</label>
        <input
          type="search"
          class="form-control"
          id="q"
          name="q"
          placeholder="e.g. 550W or Mono PERC"
          value="<?= e($search) ?>"
        >
      </div>
      <div class="col-md-3">
        <label for="status" class="form-label small fw-semibold mb-1">Status</label>
        <select class="form-select" id="status" name="status">
          <option value="all" <?= $statusFilter === 'all' ? 'selected' : '' ?>>All Statuses</option>
          <option value="active" <?= $statusFilter === 'active' ? 'selected' : '' ?>>Active Only</option>
          <option value="inactive" <?= $statusFilter === 'inactive' ? 'selected' : '' ?>>Inactive Only</option>
        </select>
      </div>
      <div class="col-md-4 d-flex gap-2">
        <button type="submit" class="btn btn-dark">Filter</button>
        <a href="<?= e(app_url('/admin/panels.php')) ?>" class="btn btn-outline-secondary">Reset</a>
      </div>
    </form>
  </div>

  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead class="table-light">
        <tr>
          <th>Model Name</th>
          <th>Wattage</th>
          <th>Dimensions (L &times; W)</th>
          <th>Price per Panel</th>
          <th>Status</th>
          <th class="text-end">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if ($panels === []): ?>
          <tr>
            <td colspan="6" class="text-center text-secondary py-4">
              No solar panels match the current filter.
            </td>
          </tr>
        <?php else: ?>
          <?php foreach ($panels as $panel): ?>
            <?php $active = ((int) $panel['is_active'] === 1); ?>
            <tr>
              <td class="fw-semibold"><?= e($panel['model_name']) ?></td>
              <td><?= e($panel['wattage_w']) ?> W</td>
              <td class="text-secondary small">
                <?= e($panel['length_m']) ?> m &times; <?= e($panel['width_m']) ?> m
              </td>
              <td><?= e(format_pkr($panel['price_pkr'])) ?></td>
              <td>
                <?php if ($active): ?>
                  <span class="badge text-bg-success">Active</span>
                <?php else: ?>
                  <span class="badge text-bg-secondary">Inactive</span>
                <?php endif; ?>
              </td>
              <td class="text-end">
                <div class="d-inline-flex gap-2">
                  <a
                    href="<?= e(app_url('/admin/panels.php?action=edit&id=' . (int) $panel['id'])) ?>"
                    class="btn btn-sm btn-outline-primary"
                  >
                    Edit
                  </a>
                  <form
                    method="post"
                    action="<?= e(app_url('/admin/panels.php')) ?>"
                    class="m-0"
                  >
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="toggle">
                    <input type="hidden" name="panel_id" value="<?= e($panel['id']) ?>">
                    <button
                      type="submit"
                      class="btn btn-sm <?= $active ? 'btn-outline-warning' : 'btn-outline-success' ?>"
                    >
                      <?= $active ? 'Deactivate' : 'Activate' ?>
                    </button>
                  </form>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>
<?php
render_layout_end();
