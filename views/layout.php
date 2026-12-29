<?php
declare(strict_types=1);

/**
 * Shared Bootstrap 5 + Navy-and-Gold theme layout for all public and admin pages.
 */

function render_brand_logo(int $width = 30, int $height = 24): string
{
    return sprintf(
        '<svg width="%d" height="%d" viewBox="0 0 36 28" fill="none" aria-hidden="true">'
        . '<polygon points="6,4 33,4 29,22 2,22" fill="#17467A" stroke="#FFD166" stroke-width="2" stroke-linejoin="round"/>'
        . '<line x1="15" y1="4" x2="11" y2="22" stroke="#FFD166" stroke-width="1.6"/>'
        . '<line x1="24" y1="4" x2="20" y2="22" stroke="#FFD166" stroke-width="1.6"/>'
        . '<line x1="4" y1="13" x2="31" y2="13" stroke="#FFD166" stroke-width="1.6"/>'
        . '<line x1="12" y1="22" x2="12" y2="26" stroke="#FFD166" stroke-width="2" stroke-linecap="round"/>'
        . '<line x1="22" y1="22" x2="22" y2="26" stroke="#FFD166" stroke-width="2" stroke-linecap="round"/>'
        . '</svg>',
        $width,
        $height
    );
}

function detect_active_nav_key(): string
{
    $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    $base = basename($script);
    if (str_contains($script, '/admin/')) {
        return 'admin-' . pathinfo($base, PATHINFO_FILENAME);
    }
    return match ($base) {
        'index.php' => 'home',
        'solar-planner.php' => 'planner',
        'solar-assessment.php' => 'planner',
        'results.php' => 'planner',
        'roof-fit.php' => 'planner',
        'roof-results.php' => 'planner',
        'dashboard.php' => 'planner',
        'compare.php' => 'planner',
        'assessment.php' => 'planner',
        'how-it-works.php' => 'how-it-works',
        default => '',
    };
}

function render_layout_start(
    string $title,
    bool $isAdminArea = false,
    ?array $adminUser = null,
    array $options = []
): void {
    $flashes = consume_flashes();
    $rawMain = (bool) ($options['rawMain'] ?? false);
    $activeNav = (string) ($options['activePage'] ?? detect_active_nav_key());

    $homeUrl = e(app_url('/index.php'));
    $plannerUrl = e(app_url('/solar-planner.php'));
    $plannerKnownUrl = e(app_url('/solar-planner.php?mode=known'));
    $plannerChooseUrl = e(app_url('/solar-planner.php?mode=choose'));
    $howItWorksUrl = e(app_url('/how-it-works.php'));

    $adminDashUrl = e(app_url('/admin/index.php'));
    $adminPanelsUrl = e(app_url('/admin/panels.php'));
    $adminRatesUrl = e(app_url('/admin/rates.php'));
    $adminLoginUrl = e(app_url('/admin/login.php'));
    $adminLogoutUrl = e(app_url('/admin/logout.php'));
    $themeCssUrl = e(app_url('/assets/css/theme.css'));

    $brandText = $isAdminArea ? 'Solaar Hisab Administration' : 'Solaar Hisab';
    $brandHref = ($isAdminArea && $adminUser !== null) ? $adminDashUrl : $homeUrl;
    $navbarExpandClass = 'navbar-expand-lg';
    ?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($title) ?></title>
  <link
    href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
    rel="stylesheet"
    integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH"
    crossorigin="anonymous"
  >
  <link rel="stylesheet" href="<?= $themeCssUrl ?>">
</head>
<body class="d-flex flex-column min-vh-100">
  <header>
    <nav class="navbar <?= $navbarExpandClass ?> navbar-dark sh-navbar" aria-label="Main navigation">
      <div class="container">
        <a class="navbar-brand" href="<?= $brandHref ?>">
          <?= render_brand_logo(30, 24) ?>
          <span><?= e($brandText) ?></span>
        </a>
        <button
          class="navbar-toggler"
          type="button"
          data-bs-toggle="collapse"
          data-bs-target="#mainNav"
          aria-controls="mainNav"
          aria-expanded="false"
          aria-label="Toggle navigation"
        >
          <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="mainNav">
          <?php if ($isAdminArea && $adminUser !== null): ?>
            <ul class="navbar-nav ms-lg-auto me-lg-3 mb-2 mb-lg-0 gap-lg-1">
              <li class="nav-item">
                <a class="nav-link text-nowrap <?= $activeNav === 'admin-index' ? 'active' : '' ?>" href="<?= $adminDashUrl ?>">
                  Admin Dashboard
                </a>
              </li>
              <li class="nav-item">
                <a class="nav-link text-nowrap <?= $activeNav === 'admin-panels' ? 'active' : '' ?>" href="<?= $adminPanelsUrl ?>">
                  Manage Panels
                </a>
              </li>
              <li class="nav-item">
                <a class="nav-link text-nowrap <?= $activeNav === 'admin-rates' ? 'active' : '' ?>" href="<?= $adminRatesUrl ?>">
                  Rates &amp; Installation Costs
                </a>
              </li>
              <li class="nav-item">
                <a class="nav-link text-nowrap" href="<?= $homeUrl ?>">Public Site</a>
              </li>
            </ul>
            <div class="d-flex flex-wrap align-items-center gap-2">
              <span class="small d-none d-lg-inline" style="color: var(--sh-silver);">
                Signed in as <strong style="color: var(--sh-bg);"><?= e($adminUser['username']) ?></strong>
              </span>
              <form method="post" action="<?= $adminLogoutUrl ?>" class="m-0">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn-sh-admin-outline btn-sm text-nowrap">Logout</button>
              </form>
            </div>
          <?php elseif ($isAdminArea): ?>
            <ul class="navbar-nav ms-lg-auto me-lg-3 mb-2 mb-lg-0 gap-lg-1">
              <li class="nav-item">
                <a class="nav-link text-nowrap" href="<?= $homeUrl ?>">Home</a>
              </li>
              <li class="nav-item">
                <a class="nav-link text-nowrap" href="<?= $plannerUrl ?>">Solar Planner</a>
              </li>
              <li class="nav-item">
                <a class="nav-link text-nowrap" href="<?= $howItWorksUrl ?>">How It Works</a>
              </li>
            </ul>
            <div class="d-flex flex-wrap align-items-center gap-2">
              <a class="btn btn-sh-admin-outline text-nowrap" href="<?= $adminLoginUrl ?>">Admin Portal</a>
            </div>
          <?php else: ?>
            <ul class="navbar-nav ms-lg-auto mb-2 mb-lg-0 gap-lg-2">
              <li class="nav-item">
                <a
                  class="nav-link text-nowrap <?= $activeNav === 'home' ? 'active' : '' ?>"
                  <?= $activeNav === 'home' ? 'aria-current="page"' : '' ?>
                  href="<?= $homeUrl ?>"
                >
                  Home
                </a>
              </li>
              <li class="nav-item">
                <a
                  class="nav-link text-nowrap <?= $activeNav === 'planner' ? 'active' : '' ?>"
                  <?= $activeNav === 'planner' ? 'aria-current="page"' : '' ?>
                  href="<?= $plannerUrl ?>"
                >
                  Solar Planner
                </a>
              </li>
              <li class="nav-item">
                <a
                  class="nav-link text-nowrap <?= $activeNav === 'how-it-works' ? 'active' : '' ?>"
                  <?= $activeNav === 'how-it-works' ? 'aria-current="page"' : '' ?>
                  href="<?= $howItWorksUrl ?>"
                >
                  How It Works
                </a>
              </li>
            </ul>
          <?php endif; ?>
        </div>
      </div>
    </nav>
  </header>

  <?php if ($rawMain): ?>
    <main class="flex-grow-1">
      <?php if ($flashes !== []): ?>
        <div class="container pt-3">
          <?php foreach ($flashes as $flash): ?>
            <div class="alert alert-<?= e($flash['type'] ?? 'info') ?> alert-dismissible fade show" role="alert">
              <strong class="text-capitalize me-1"><?= e(($flash['type'] ?? 'info') === 'danger' ? 'Error' : ($flash['type'] ?? 'Notice')) ?>:</strong>
              <?= e($flash['message'] ?? '') ?>
              <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
  <?php else: ?>
    <main class="container py-4 py-md-5 flex-grow-1">
      <?php foreach ($flashes as $flash): ?>
        <div class="alert alert-<?= e($flash['type'] ?? 'info') ?> alert-dismissible fade show" role="alert">
          <strong class="text-capitalize me-1"><?= e(($flash['type'] ?? 'info') === 'danger' ? 'Error' : ($flash['type'] ?? 'Notice')) ?>:</strong>
          <?= e($flash['message'] ?? '') ?>
          <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
      <?php endforeach; ?>
  <?php endif; ?>
    <?php
}

function render_layout_end(array $extraScripts = []): void
{
    $plannerUrl = e(app_url('/solar-planner.php'));
    $plannerKnownUrl = e(app_url('/solar-planner.php?mode=known'));
    $plannerChooseUrl = e(app_url('/solar-planner.php?mode=choose'));
    $howItWorksUrl = e(app_url('/how-it-works.php'));
    $currentYear = date('Y');
    ?>
  </main>

  <footer class="sh-footer">
    <div class="container">
      <div class="row g-4">
        <div class="col-12 col-md-4">
          <div class="d-inline-flex align-items-center gap-2 mb-2">
            <?= render_brand_logo(28, 22) ?>
            <span class="fw-bold fs-5" style="color: var(--sh-bg);">Solaar Hisab</span>
          </div>
          <p class="small mb-0" style="color: var(--sh-silver); max-width: 20rem;">
            Plan your rooftop solar system in Pakistan.
          </p>
        </div>

        <div class="col-12 col-md-4">
          <h2 class="sh-footer-heading">Quick Links</h2>
          <ul class="list-unstyled mb-0 d-flex flex-column gap-1">
            <li><a class="sh-footer-link" href="<?= $plannerUrl ?>">Solar Planner</a></li>
            <li><a class="sh-footer-link" href="<?= $plannerKnownUrl ?>">Calculate My Panels</a></li>
            <li><a class="sh-footer-link" href="<?= $plannerChooseUrl ?>">Help Me Choose a System Size</a></li>
            <li><a class="sh-footer-link" href="<?= $howItWorksUrl ?>">How It Works</a></li>
          </ul>
        </div>

        <div class="col-12 col-md-4">
          <h2 class="sh-footer-heading">About the Estimates</h2>
          <p class="small mb-0" style="color: var(--sh-silver); max-width: 22rem;">
            Based on your electricity bills, roof dimensions, and NASA POWER solar data.
          </p>
        </div>
      </div>

      <div class="sh-footer-divider small">
        <span style="color: var(--sh-silver);">&copy; <?= e($currentYear) ?> Solaar Hisab</span>
      </div>
    </div>
  </footer>

  <script
    src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"
    integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz"
    crossorigin="anonymous"
  ></script>
  <?php foreach ($extraScripts as $scriptPath): ?>
    <script src="<?= e(app_url($scriptPath)) ?>" defer></script>
  <?php endforeach; ?>
</body>
</html>
    <?php
}
