<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/bootstrap.php';
require_once dirname(__DIR__, 2) . '/views/layout.php';

$existingAdmin = current_admin($pdo);
if ($existingAdmin !== null) {
    redirect_to('/admin/index.php');
}

$error = null;
$username = '';

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
    require_valid_csrf();
    $username = trim((string) ($_POST['username'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    if (attempt_admin_login($pdo, $username, $password)) {
        set_flash('success', 'Signed in to Solaar Hisab Administration.');
        redirect_to('/admin/index.php');
    }

    $error = 'Invalid username or password.';
}

render_layout_start('Admin Login — Solaar Hisab Administration', true, null);
?>
<div class="row justify-content-center">
  <div class="col-md-5 col-lg-4">
    <div class="card border-0 shadow-sm">
      <div class="card-header bg-dark text-white fw-semibold py-3">
        Solaar Hisab Administration
      </div>
      <div class="card-body p-4">
        <h1 class="h5 fw-bold mb-3">Administrator Login</h1>

        <?php if ($error !== null): ?>
          <div class="alert alert-danger" role="alert">
            <?= e($error) ?>
          </div>
        <?php endif; ?>

        <form method="post" action="<?= e(app_url('/admin/login.php')) ?>" novalidate>
          <?= csrf_field() ?>

          <div class="mb-3">
            <label for="username" class="form-label fw-semibold">Username</label>
            <input
              type="text"
              class="form-control"
              id="username"
              name="username"
              value="<?= e($username) ?>"
              required
              autofocus
            >
          </div>

          <div class="mb-4">
            <label for="password" class="form-label fw-semibold">Password</label>
            <input
              type="password"
              class="form-control"
              id="password"
              name="password"
              required
            >
          </div>

          <button type="submit" class="btn btn-dark w-100">Sign In</button>
        </form>
      </div>
    </div>
  </div>
</div>
<?php
render_layout_end();
