<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';
require_once dirname(__DIR__) . '/views/layout.php';

$adminUser = current_admin($pdo);
$hasActivePanels = list_active_panels($pdo) !== [];
$ratesComplete = get_system_rates($pdo)['complete'];
$spState = is_array($_SESSION['solar_planner'] ?? null) ? $_SESSION['solar_planner'] : [];
$hasAssessment = !empty($spState['step1_completed']);
$hasRoofFit = !empty($spState['roof_checked']) && is_array($spState['roof_layout'] ?? null);
$hasFinancial = !empty($spState['financial_completed']);
$plannerResumeLabel = is_array($spState['city'] ?? null) && !empty($spState['city']['name'])
    ? (string) $spState['city']['name']
    : ($hasAssessment && !empty($spState['target_kw_display'])
        ? (string) $spState['target_kw_display'] . ' kW target'
        : 'your home');

render_layout_start(
    'Solaar Hisab — Rooftop Solar Sizing & Savings in Pakistan',
    false,
    $adminUser,
    ['rawMain' => true, 'activePage' => 'home']
);
?>
<section class="sh-hero sh-dark-surface">
  <div class="container">
    <div class="row align-items-center g-4 g-lg-5">
      <div class="col-lg-6">
        <h1 class="sh-hero-title mb-3">How much solar can your roof fit?</h1>
        <p class="sh-hero-desc mb-4">
          Estimate panel count, electricity savings and payback for your home in Pakistan.
        </p>

        <div class="d-flex flex-wrap align-items-center gap-3 gap-sm-4 mb-3">
          <a
            href="<?= e(app_url('/solar-planner.php?mode=known')) ?>"
            class="btn btn-sh-gold btn-lg px-4 py-3"
          >
            Calculate My Panels
          </a>
          <a
            href="<?= e(app_url('/solar-planner.php?mode=choose')) ?>"
            class="sh-hero-secondary-link fs-6"
          >
            Help Me Choose a System Size
          </a>
        </div>

        <?php if (!$hasActivePanels): ?>
          <div class="alert alert-warning mt-4 mb-0 small" role="alert">
            <strong>Solar Calculations Temporarily Unavailable:</strong>
            No active solar panels are currently available in the catalog. Please check back later once panel options have been enabled.
          </div>
        <?php elseif (!$ratesComplete): ?>
          <div class="alert alert-info mt-4 mb-0 small" role="alert">
            <strong>Note:</strong> System sizing and roof-fit analysis are available now; financial savings
            and payback estimates are unavailable until electricity tariff and installation rates are configured.
          </div>
        <?php endif; ?>
      </div>

      <div class="col-lg-6">
        <div
          id="solar-house-stage"
          class="sh-house-stage"
          data-mode="fallback"
          aria-label="3D illustration of a flat-roof house in Pakistan with rooftop solar panels"
        >
          <canvas
            id="solar-house-canvas"
            class="sh-house-canvas"
            hidden
          ></canvas>

          <!-- Static house fallback preview shown while loading or when WebGL is unavailable -->
          <svg
            id="solar-house-fallback"
            class="sh-house-fallback"
            viewBox="0 0 560 390"
            role="img"
            aria-label="Static preview of a Pakistani flat-roof house with rooftop solar panels, stair enclosure, and ribbed water tank"
          >
            <ellipse cx="280" cy="330" rx="205" ry="44" fill="rgba(5, 13, 28, 0.55)" />
            <!-- Slim landscaped base & lawn -->
            <polygon points="280,214 480,280 280,348 80,280" fill="#4B7D3B" stroke="#C8BBA8" stroke-width="3" />
            <!-- Warm plaster main facades -->
            <polygon points="146,162 280,208 280,294 146,248" fill="#E8CCA8" stroke="#C7A986" stroke-width="1.5" />
            <polygon points="280,208 414,162 414,248 280,294" fill="#D5B690" stroke="#B7946C" stroke-width="1.5" />
            <!-- Low parapet roof edge & concrete deck -->
            <polygon points="280,104 420,152 280,200 140,152" fill="#E7CAA4" stroke="#D2B38C" stroke-width="3" />
            <polygon points="280,111 404,153 280,194 156,153" fill="#C8BCB0" />
            <!-- Back-left mumty & back-right ribbed water tank clear of array -->
            <polygon points="228,84 274,100 274,132 228,116" fill="#E5C6A0" stroke="#C7A986" stroke-width="1.4" />
            <polygon points="274,100 310,88 310,120 274,132" fill="#CFAF89" stroke="#B7946C" stroke-width="1.4" />
            <polygon points="264,72 314,88 274,100 224,84" fill="#D3B58E" />
            <ellipse cx="358" cy="96" rx="17" ry="7" fill="#D5DFEB" />
            <rect x="341" y="96" width="34" height="30" fill="#E2E9F2" stroke="#94A3B8" stroke-width="1.3" />
            <line x1="341" y1="104" x2="375" y2="104" stroke="#BAC5D3" stroke-width="1.4" />
            <line x1="341" y1="112" x2="375" y2="112" stroke="#BAC5D3" stroke-width="1.4" />
            <line x1="341" y1="120" x2="375" y2="120" stroke="#BAC5D3" stroke-width="1.4" />
            <ellipse cx="358" cy="126" rx="17" ry="7" fill="#CBD5E1" />
            <!-- Distinct 2x4 tilted individual blue panels with gaps & aluminum rims -->
            <?php
            foreach ([0, 1] as $rIdx) {
                $dx = $rIdx * 28;
                $dy = $rIdx * -18;
                foreach ([0, 1, 2, 3] as $cIdx) {
                    $cx = 190 + $cIdx * 28 + $dx;
                    $cy = 148 + $cIdx * 9 + $dy;
                    echo '<polygon points="' . $cx . ',' . $cy . ' ' . ($cx + 22) . ',' . ($cy + 7) . ' ' . ($cx + 34) . ',' . ($cy - 7) . ' ' . ($cx + 12) . ',' . ($cy - 14) . '" fill="#17467A" stroke="#DCE5F0" stroke-width="1.8"/>';
                }
            }
            ?>
            <!-- Recessed porch door & windows -->
            <polygon points="196,214 226,225 226,274 196,263" fill="#5A321E" />
            <polygon points="160,188 184,196 184,228 160,220" fill="#233F5E" stroke="#CDB28E" stroke-width="2" />
            <polygon points="240,214 264,222 264,254 240,246" fill="#233F5E" stroke="#CDB28E" stroke-width="2" />
            <polygon points="306,214 344,201 344,238 306,251" fill="#233F5E" stroke="#CDB28E" stroke-width="2" />
            <polygon points="362,195 396,183 396,220 362,232" fill="#233F5E" stroke="#CDB28E" stroke-width="2" />
            <!-- Soft organic corner trees -->
            <line x1="115" y1="268" x2="115" y2="232" stroke="#5A3D28" stroke-width="4" />
            <circle cx="115" cy="218" r="18" fill="#4B8933" />
            <circle cx="105" cy="222" r="13" fill="#3D722A" />
            <circle cx="124" cy="216" r="12" fill="#64A845" />
          </svg>
        </div>

        <div class="sh-rotation-controls">
          <span class="sh-illustration-note">
            Homepage 3D illustration &mdash; your roof's exact scale layout is computed in Roof Fit.
          </span>
          <button
            id="toggle-house-rotation"
            type="button"
            class="sh-rotation-btn ms-auto"
            aria-pressed="false"
          >
            <svg id="house-rotation-icon" width="14" height="14" viewBox="0 0 24 24" aria-hidden="true">
              <rect x="6" y="4" width="4" height="16" fill="currentColor"/>
              <rect x="14" y="4" width="4" height="16" fill="currentColor"/>
            </svg>
            <span id="house-rotation-label">Pause rotation</span>
          </button>
        </div>
      </div>
    </div>
  </div>
</section>

<section class="sh-features-section" aria-label="Core capabilities">
  <div class="container">
    <div class="sh-features-overlap">
      <div class="row g-3 g-lg-4">
        <div class="col-md-4">
          <div class="sh-feature-card">
            <div class="sh-feature-icon" aria-hidden="true">
              <svg width="46" height="46" viewBox="0 0 48 48" fill="none">
                <circle cx="34" cy="14" r="7" fill="#FFD166"/>
                <path d="M34 3V5M34 23V25M45 14H43M25 14H23M41.8 6.2L40.3 7.7M27.7 20.3L26.2 21.8M41.8 21.8L40.3 20.3" stroke="#FFD166" stroke-width="2" stroke-linecap="round"/>
                <polygon points="6,36 12,18 34,18 40,36" fill="#FFFFFF" stroke="#0B1930" stroke-width="2.4" stroke-linejoin="round"/>
                <line x1="23" y1="18" x2="23" y2="36" stroke="#0B1930" stroke-width="2"/>
                <line x1="15" y1="18" x2="12" y2="36" stroke="#0B1930" stroke-width="1.8"/>
                <line x1="31" y1="18" x2="34" y2="36" stroke="#0B1930" stroke-width="1.8"/>
                <line x1="9" y1="27" x2="37" y2="27" stroke="#0B1930" stroke-width="2"/>
                <line x1="16" y1="42" x2="30" y2="42" stroke="#0B1930" stroke-width="2.4" stroke-linecap="round"/>
                <line x1="23" y1="36" x2="23" y2="42" stroke="#0B1930" stroke-width="2.4"/>
              </svg>
            </div>
            <div>
              <h2 class="h5 fw-bold mb-2">Size Your System</h2>
              <p class="small text-secondary mb-0">
                Estimate the solar capacity your household needs using your electricity consumption and location.
              </p>
            </div>
          </div>
        </div>

        <div class="col-md-4">
          <div class="sh-feature-card">
            <div class="sh-feature-icon" aria-hidden="true">
              <svg width="46" height="46" viewBox="0 0 48 48" fill="none">
                <path d="M6 22L24 8L42 22" stroke="#0B1930" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"/>
                <path d="M11 20V38H37V20" stroke="#0B1930" stroke-width="2.6" stroke-linejoin="round"/>
                <path d="M17.5 27.5L22.5 32.5L31.5 23.5" stroke="#FFD166" stroke-width="3.6" stroke-linecap="round" stroke-linejoin="round"/>
              </svg>
            </div>
            <div>
              <h2 class="h5 fw-bold mb-2">Check Your Roof</h2>
              <p class="small text-secondary mb-0">
                See how many panels fit around water tanks and other rooftop obstructions.
              </p>
            </div>
          </div>
        </div>

        <div class="col-md-4">
          <div class="sh-feature-card">
            <div class="sh-feature-icon" aria-hidden="true">
              <svg width="46" height="46" viewBox="0 0 48 48" fill="none">
                <ellipse cx="18" cy="18" rx="9" ry="4" fill="#FFD166" stroke="#0B1930" stroke-width="2.2"/>
                <path d="M9 18V33C9 35.2 13 37 18 37C23 37 27 35.2 27 33V18" stroke="#0B1930" stroke-width="2.2"/>
                <path d="M9 25.5C9 27.7 13 29.5 18 29.5C23 29.5 27 27.7 27 25.5" stroke="#0B1930" stroke-width="2"/>
                <ellipse cx="31" cy="24" rx="9" ry="4" fill="#FFD166" stroke="#0B1930" stroke-width="2.2"/>
                <path d="M22 24V38C22 40.2 26 42 31 42C36 42 40 40.2 40 38V24" fill="#FFFFFF" stroke="#0B1930" stroke-width="2.2"/>
                <ellipse cx="31" cy="24" rx="9" ry="4" fill="#FFD166" stroke="#0B1930" stroke-width="2.2"/>
                <path d="M22 31C22 33.2 26 35 31 35C36 35 40 33.2 40 31" stroke="#0B1930" stroke-width="2"/>
              </svg>
            </div>
            <div>
              <h2 class="h5 fw-bold mb-2">Estimate Your Savings</h2>
              <p class="small text-secondary mb-0">
                Compare installation cost, electricity savings, and estimated payback time.
              </p>
            </div>
          </div>
        </div>
      </div>

      <?php if ($hasAssessment): ?>
        <div class="card border-0 shadow-sm mt-4">
          <div class="card-body py-3 px-4 d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2">
            <span class="small text-secondary">
              You have a Solar Planner session in progress for
              <strong style="color: var(--sh-navy);"><?= e($plannerResumeLabel) ?></strong>.
            </span>
            <div class="d-flex flex-wrap gap-2">
              <a href="<?= e(app_url('/solar-planner.php#your-result')) ?>" class="btn btn-sm btn-outline-primary">Your Result</a>
              <?php if ($hasRoofFit): ?>
                <a href="<?= e(app_url('/solar-planner.php?expand=roof#roof-result')) ?>" class="btn btn-sm btn-outline-primary">Roof Layout</a>
              <?php else: ?>
                <a href="<?= e(app_url('/solar-planner.php?expand=roof#roof-fit-section')) ?>" class="btn btn-sm btn-outline-primary">Check Roof Fit</a>
              <?php endif; ?>
              <a href="<?= e(app_url('/solar-planner.php?expand=financial#financial-section')) ?>" class="btn btn-sm btn-sh-navy">
                <?= $hasFinancial ? 'Savings &amp; Comparison' : 'Explore Savings' ?>
              </a>
            </div>
          </div>
        </div>
      <?php endif; ?>
    </div>
  </div>
</section>

<section class="sh-sample-section" aria-labelledby="sample-report-heading">
  <div class="container">
    <div class="sh-section-heading-rule">
      <h2 id="sample-report-heading" class="h2 fw-bold mb-0 text-center">Sample Solar Report</h2>
    </div>

    <div class="sh-sample-container">
      <div class="row g-4 align-items-center">
        <div class="col-lg-6">
          <div class="sh-sample-roof-frame">
            <svg
              viewBox="0 0 520 440"
              class="w-100 h-auto d-block rounded"
              role="img"
              aria-label="Top-down roof illustration showing 8 solar panels in 2 rows of 4, rooftop stair enclosure at top-left, and water tank outside the panel area at top-right"
            >
              <!-- Green courtyard/lawn perimeter -->
              <rect x="0" y="0" width="520" height="440" rx="10" fill="#E6EEF8"/>
              <rect x="20" y="18" width="480" height="404" rx="6" fill="#4A7A3A" stroke="#8C99A8" stroke-width="3"/>
              <!--Perimeter bushes -->
              <circle cx="38" cy="48" r="14" fill="#3B6E30"/>
              <circle cx="52" cy="36" r="12" fill="#4E8D35"/>
              <circle cx="482" cy="44" r="15" fill="#3B6E30"/>
              <circle cx="480" cy="145" r="13" fill="#4E8D35"/>
              <circle cx="482" cy="245" r="16" fill="#3B6E30"/>
              <circle cx="38" cy="195" r="14" fill="#4E8D35"/>
              <circle cx="40" cy="325" r="15" fill="#3B6E30"/>
              <circle cx="478" cy="340" r="14" fill="#4E8D35"/>

              <!-- Exterior plaster walls & parapet outer rim -->
              <rect x="56" y="42" width="408" height="332" rx="3" fill="#E8CCA8" stroke="#B7946C" stroke-width="2"/>
              <!-- Inner parapet & concrete roof deck -->
              <rect x="74" y="60" width="372" height="296" fill="#CFC1B0" stroke="#D4B58F" stroke-width="4"/>
              <rect x="78" y="64" width="364" height="288" fill="#C4B6A4"/>

              <!-- Front porch steps & planters at bottom edge (matching mockup) -->
              <rect x="195" y="362" width="130" height="32" fill="#E2C39D" stroke="#B7946C" stroke-width="2"/>
              <rect x="216" y="388" width="88" height="30" fill="#D5C7B4" stroke="#9AA5B1" stroke-width="1.5"/>
              <line x1="216" y1="398" x2="304" y2="398" stroke="#B5A692" stroke-width="1.5"/>
              <line x1="216" y1="408" x2="304" y2="408" stroke="#B5A692" stroke-width="1.5"/>
              <circle cx="176" cy="382" r="10" fill="#4E8A3E" stroke="#B55B3C" stroke-width="3"/>
              <circle cx="344" cy="382" r="10" fill="#4E8A3E" stroke="#B55B3C" stroke-width="3"/>

              <!-- Rooftop Stair Enclosure (Mumty) at Top-Left -->
              <rect x="86" y="72" width="122" height="92" fill="#E5C6A0" stroke="#B7946C" stroke-width="2.5"/>
              <rect x="92" y="78" width="110" height="80" fill="#DFBE97" stroke="#C7A986" stroke-width="1.5"/>
              <rect x="122" y="160" width="44" height="8" fill="#5A321E"/>

              <!-- Cylindrical Water Tank at Top-Right (outside panel area) -->
              <rect x="330" y="96" width="82" height="62" rx="4" fill="#B5BDC7" opacity="0.5"/>
              <circle cx="371" cy="118" r="34" fill="#DCE4EE" stroke="#94A3B8" stroke-width="2.5"/>
              <circle cx="371" cy="118" r="26" fill="#E9EFF6" stroke="#CBD5E1" stroke-width="2"/>
              <circle cx="371" cy="118" r="11" fill="#CBD5E1" stroke="#94A3B8" stroke-width="1.5"/>

              <!-- Exactly 8 Visible Solar Panels in Two Rows of Four (2 x 4) -->
              <?php
              $sampleCols = [106, 186, 266, 346];
              $sampleRows = [188, 266];
              foreach ($sampleRows as $sy) {
                  foreach ($sampleCols as $sx) {
                      ?>
                      <g>
                        <rect x="<?= $sx + 3 ?>" y="<?= $sy + 4 ?>" width="68" height="64" rx="2" fill="rgba(11, 25, 48, 0.25)"/>
                        <rect x="<?= $sx ?>" y="<?= $sy ?>" width="68" height="64" rx="2" fill="#17467A" stroke="#E2E8F0" stroke-width="2.2"/>
                        <line x1="<?= $sx + 17 ?>" y1="<?= $sy + 2 ?>" x2="<?= $sx + 17 ?>" y2="<?= $sy + 62 ?>" stroke="#BCC8D8" stroke-width="0.9"/>
                        <line x1="<?= $sx + 34 ?>" y1="<?= $sy + 2 ?>" x2="<?= $sx + 34 ?>" y2="<?= $sy + 62 ?>" stroke="#BCC8D8" stroke-width="0.9"/>
                        <line x1="<?= $sx + 51 ?>" y1="<?= $sy + 2 ?>" x2="<?= $sx + 51 ?>" y2="<?= $sy + 62 ?>" stroke="#BCC8D8" stroke-width="0.9"/>
                        <line x1="<?= $sx + 2 ?>" y1="<?= $sy + 16 ?>" x2="<?= $sx + 66 ?>" y2="<?= $sy + 16 ?>" stroke="#BCC8D8" stroke-width="0.9"/>
                        <line x1="<?= $sx + 2 ?>" y1="<?= $sy + 32 ?>" x2="<?= $sx + 66 ?>" y2="<?= $sy + 32 ?>" stroke="#BCC8D8" stroke-width="0.9"/>
                        <line x1="<?= $sx + 2 ?>" y1="<?= $sy + 48 ?>" x2="<?= $sx + 66 ?>" y2="<?= $sy + 48 ?>" stroke="#BCC8D8" stroke-width="0.9"/>
                      </g>
                      <?php
                  }
              }
              ?>
            </svg>
          </div>
        </div>

        <div class="col-lg-6">
          <div class="row g-3 mb-3">
            <div class="col-sm-6">
              <div class="sh-metric-tile">
                <svg width="28" height="28" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                  <polygon points="13,2 4,14 11,14 10,22 20,10 13,10" fill="#FFD166" stroke="#D99B16" stroke-width="1.2" stroke-linejoin="round"/>
                </svg>
                <div class="sh-metric-label">Capacity that fits</div>
                <div class="sh-metric-pill">4.40 kW &middot; 8 panels</div>
              </div>
            </div>

            <div class="col-sm-6">
              <div class="sh-metric-tile">
                <svg width="28" height="28" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                  <polygon points="12,3 21,7.5 12,12 3,7.5" fill="#FFD166" stroke="#0B1930" stroke-width="1.6" stroke-linejoin="round"/>
                  <polyline points="3,12 12,16.5 21,12" stroke="#0B1930" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>
                  <polyline points="3,16.5 12,21 21,16.5" stroke="#0B1930" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
                <div class="sh-metric-label">Installation cost</div>
                <div class="sh-metric-pill">PKR 292,000</div>
              </div>
            </div>

            <div class="col-sm-6">
              <div class="sh-metric-tile">
                <svg width="28" height="28" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                  <rect x="4" y="13" width="4" height="7" rx="1" fill="#FFD166"/>
                  <rect x="10" y="9" width="4" height="11" rx="1" fill="#F5B731"/>
                  <rect x="16" y="4" width="4" height="16" rx="1" fill="#E09412"/>
                </svg>
                <div class="sh-metric-label">Annual savings</div>
                <div class="sh-metric-pill">PKR 192,000</div>
              </div>
            </div>

            <div class="col-sm-6">
              <div class="sh-metric-tile">
                <svg width="28" height="28" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                  <rect x="3" y="5" width="18" height="16" rx="2" fill="#FFFFFF" stroke="#0B1930" stroke-width="1.7"/>
                  <line x1="3" y1="10" x2="21" y2="10" stroke="#0B1930" stroke-width="1.6"/>
                  <line x1="8" y1="3" x2="8" y2="6" stroke="#0B1930" stroke-width="1.8" stroke-linecap="round"/>
                  <line x1="16" y1="3" x2="16" y2="6" stroke="#0B1930" stroke-width="1.8" stroke-linecap="round"/>
                  <rect x="7" y="13" width="2.5" height="2.5" fill="#FFD166"/>
                  <rect x="11" y="13" width="2.5" height="2.5" fill="#FFD166"/>
                  <rect x="15" y="13" width="2.5" height="2.5" fill="#0B1930"/>
                  <rect x="7" y="17" width="2.5" height="2.5" fill="#0B1930"/>
                </svg>
                <div class="sh-metric-label">Simple payback</div>
                <div class="sh-metric-pill">1.52 years</div>
              </div>
            </div>
          </div>

          <p class="small fst-italic text-secondary text-center mb-3">
            Illustrative example. Your estimate depends on your roof, usage and electricity rates.
          </p>

          <a
            href="<?= e(app_url('/solar-planner.php?mode=choose')) ?>"
            class="btn btn-sh-gold btn-lg w-100 py-3"
          >
            Estimate for My Home
          </a>
        </div>
      </div>
    </div>
  </div>
</section>
<?php
render_layout_end(['/assets/js/solar-house-3d.js']);
