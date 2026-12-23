<?php
mysqli_report(MYSQLI_REPORT_OFF);

$host = "localhost";
$username = "root";
$password = "1ji4sqxwvD.";
$dbname = "pc_builder";

function normalizeName(string $name): string {
    return strtolower(trim(preg_replace('/\s+/', ' ', $name)));
}

function isNonCabinetAccessory(string $name, string $size = ''): bool {
    if (preg_match('/\b(universal\s*lcd\s*screen|inches\s*(?:white\s*)?lcd\s*screen|front\s*panel\s*dust\s*filter)\b/i', $name)) {
        return true;
    }
    if (preg_match('/^\s*\d+(?:\.\d+)?\s*(?:inch|”|")\s*$/iu', trim($size))) {
        return true;
    }
    return false;
}

function detectCabinetBrand(string $text): string {
    if (preg_match('/\bcooler\s*master\b/i', $text)) {
        return 'cooler master';
    }
    if (stripos($text, 'corsair') !== false) {
        return 'corsair';
    }
    if (preg_match('/\bdeep\s*cool\b/i', $text)) {
        return 'deepcool';
    }
    if (preg_match('/\blian[\s-]*li\b/i', $text)) {
        return 'lian li';
    }
    return '';
}

function detectCabinetLed(string $ledSource, string $name = '', string $ioPanel = ''): string {
    $raw = strtolower(trim(preg_replace('/\s+/', ' ', $ledSource)));

    if ($raw !== '' && $raw !== 'not specified' && $raw !== 'n/a') {
        if ($raw === 'none led' || $raw === 'no led' || $raw === 'non-led' || $raw === 'non led') {
            return 'none,none led';
        }
        if ($raw === 'none' || $raw === 'no') {
            return 'none,none led';
        }

        $tokens = [];
        if (preg_match('/\b(argb|a-rgb|add-rgb|addressable\s*rgb)\b/i', $raw)) {
            $tokens[] = 'argb';
        }
        $withoutArgb = preg_replace('/\b(argb|a-rgb|add-rgb|addressable\s*rgb)\b/i', '', $raw);
        if (preg_match('/\brgb\b/i', $withoutArgb)) {
            $tokens[] = 'rgb';
        }
        if (preg_match('/\bnone\s*led\b/i', $raw)) {
            $tokens[] = 'none led';
        } elseif (preg_match('/\bnone\b/i', $raw)) {
            $tokens[] = 'none';
        }
        foreach (['blue', 'purple', 'red', 'white'] as $color) {
            if (preg_match('/\b' . $color . '\b/i', $raw)) {
                $tokens[] = $color;
            }
        }
        if (!empty($tokens)) {
            return implode(',', array_values(array_unique($tokens)));
        }
        return $raw;
    }

    // Detect from product name & I/O panel lighting buttons/controllers
    $tokens = [];
    // Strip standard status LEDs like "Power LED, HDD LED" from I/O panel before inspecting
    $cleanIo = preg_replace('/\b(?:power|hdd)\s*led\b/i', '', $ioPanel);
    $combined = trim($name . ' ' . $cleanIo);

    if (preg_match('/\b(argb|a-rgb|add-rgb|addressable\s*rgb)\b/i', $combined)) {
        $tokens[] = 'argb';
    }
    $withoutArgb = preg_replace('/\b(argb|a-rgb|add-rgb|addressable\s*rgb)\b/i', '', $combined);
    if (preg_match('/\b(rgb|tri[\s-]*color\s*led)\b/i', $withoutArgb)) {
        $tokens[] = 'rgb';
    }
    if (preg_match('/\b(none[\s-]*led|non[\s-]*led|no[\s-]*led)\b/i', $name)) {
        $tokens[] = 'none led';
    }
    foreach (['blue', 'purple', 'red', 'white'] as $color) {
        if (preg_match('/\b' . $color . '\s*led\b/i', $name)) {
            $tokens[] = $color;
        }
    }

    if (!empty($tokens)) {
        return implode(',', array_values(array_unique($tokens)));
    }

    // Cases with no lighting/LED features match "None" and "None LED"
    return 'none,none led';
}

function resolveCabinetImage(string $dbImg, string $fallbackUrl = ''): string {
    $filename = basename(str_replace('\\', '/', $dbImg));
    $localPath = 'src/Images/Cabinet/' . $filename;
    if ($filename !== '' && file_exists(__DIR__ . '/' . $localPath)) {
        return $localPath;
    }
    if ($fallbackUrl !== '') {
        return $fallbackUrl;
    }
    return $localPath;
}

function formatMmOrUnspecified(int $val): string {
    return $val > 0 ? ($val . ' mm') : 'Not Specified';
}

// 1. Load cabinet_products.json (latest prices, MRP, remote image fallback, and extra items)
$jsonMap = [];
$jsonItems = [];
$jsonPath = __DIR__ . '/cabinet_products.json';

if (file_exists($jsonPath)) {
    $decoded = json_decode(file_get_contents($jsonPath), true);
    if (is_array($decoded)) {
        $jsonItems = $decoded;
        foreach ($decoded as $item) {
            if (!empty($item['name']) && !isNonCabinetAccessory((string)$item['name'])) {
                $jsonMap[normalizeName($item['name'])] = $item;
            }
        }
    }
}

// 2. Load full product catalog + specs from MySQL
$products = [];
$seenNames = [];

$conn = @new mysqli($host, $username, $password, $dbname);
if ($conn && !$conn->connect_error) {
    $conn->set_charset("utf8mb4");
    $tableCheck = $conn->query("SHOW TABLES LIKE 'cabinet_products'");

    if ($tableCheck && $tableCheck->num_rows > 0) {
        $sql = "SELECT * FROM cabinet_products ORDER BY id ASC";
        $result = $conn->query($sql);

        if ($result && $result->num_rows > 0) {
            while ($row = $result->fetch_assoc()) {
                $rawName = (string)($row['cabinet_name'] ?? '');
                $sizeRaw = (string)($row['cabinet_size'] ?? '');
                if ($rawName === '' || isNonCabinetAccessory($rawName, $sizeRaw)) {
                    continue;
                }

                $normKey = normalizeName($rawName);
                if (isset($seenNames[$normKey])) {
                    continue;
                }
                $seenNames[$normKey] = true;
                $jsonMatch = $jsonMap[$normKey] ?? null;

                $currentPrice = $jsonMatch['current_price'] ?? ($row['cabinet_current_price'] ?? '₹0');
                $numericPrice = isset($jsonMatch['numeric_current_price'])
                    ? (int)$jsonMatch['numeric_current_price']
                    : (int)($row['cabinet_numeric_current_price'] ?? 0);
                $mrpPrice = $jsonMatch['mrp_price'] ?? ($row['cabinet_mrp_price'] ?? $currentPrice);
                $numericMrp = isset($jsonMatch['numeric_mrp_price'])
                    ? (int)$jsonMatch['numeric_mrp_price']
                    : (int)($row['cabinet_numeric_mrp_price'] ?? $numericPrice);
                $fallbackImg = $jsonMatch['img_url'] ?? '';

                $brandRaw = trim((string)($row['cabinet_brand'] ?? ''));
                $brand = ($brandRaw !== '' && strcasecmp($brandRaw, 'Not Specified') !== 0)
                    ? (detectCabinetBrand($brandRaw) ?: strtolower($brandRaw))
                    : detectCabinetBrand($rawName);

                $ledSource = (string)($row['cabinet_led'] ?? $row['cabinet_lighting'] ?? '');
                $ioPanel = (string)($row['cabinet_io_panel'] ?? '');
                $led = detectCabinetLed($ledSource, $rawName, $ioPanel);

                $ledLabel = 'None';
                if ($led !== '' && $led !== 'none,none led') {
                    $ledLabel = strtoupper(str_replace(',', ', ', $led));
                }

                $maxFanSupport = (int)($row['cabinet_max_fan_support'] ?? 0);

                $specsList = [
                    'Brand: ' . ($row['cabinet_brand'] ?? ''),
                    'Case Size: ' . $sizeRaw,
                    'Color: ' . ($row['cabinet_color'] ?? ''),
                    'LED: ' . $ledLabel,
                    'Material: ' . ($row['cabinet_material'] ?? ''),
                    'Motherboard Support: ' . ($row['cabinet_motherboard_size'] ?? ''),
                    'Expansion Slots: ' . (int)($row['cabinet_expansion_slots'] ?? 0),
                    'Max CPU Cooler Height: ' . formatMmOrUnspecified((int)($row['cabinet_max_cpu_cooler_height'] ?? 0)),
                    'Max PSU Length: ' . formatMmOrUnspecified((int)($row['cabinet_psu_length'] ?? 0)),
                    'Max GPU Length: ' . formatMmOrUnspecified((int)($row['cabinet_max_gpu_length'] ?? 0)),
                    '3.5" HDD Bays: ' . (int)($row['cabinet_max_3_5_hdd'] ?? 0),
                    '2.5" SSD Bays: ' . (int)($row['cabinet_max_2_5_ssd'] ?? 0),
                    'Dust Filter: ' . ($row['cabinet_dust_filter'] ?? ''),
                    'Pre-Installed Fans: ' . (int)($row['cabinet_pre_installed_fans'] ?? 0),
                    'Max Fan Support: ' . ($maxFanSupport > 0 ? (string)$maxFanSupport : 'Not Specified'),
                    'Radiator Support: ' . ($row['cabinet_radiator_support'] ?? ''),
                    'I/O Panel: ' . $ioPanel,
                    'Warranty: ' . ($row['cabinet_warranty'] ?? ''),
                ];

                $products[] = [
                    'id' => count($products) + 1,
                    'name' => $rawName,
                    'img' => resolveCabinetImage((string)($row['cabinet_img'] ?? ''), $fallbackImg),
                    'fallback_img' => $fallbackImg,
                    'current_price' => $currentPrice,
                    'numeric_price' => $numericPrice,
                    'mrp_price' => $mrpPrice,
                    'numeric_mrp' => $numericMrp,
                    'brand' => $brand,
                    'led' => $led,
                    'specs' => implode('|', $specsList),
                ];
            }
        }
    }
    $conn->close();
}

// 3. Add any items present only in cabinet_products.json (or all of them if MySQL is empty/offline)
$nextId = count($products) + 1;
foreach ($jsonItems as $item) {
    $name = $item['name'] ?? '';
    if ($name === '' || isNonCabinetAccessory($name)) {
        continue;
    }
    $normKey = normalizeName($name);
    if (isset($seenNames[$normKey])) {
        continue;
    }
    $seenNames[$normKey] = true;

    $brand = detectCabinetBrand($name);
    $led = detectCabinetLed((string)($item['led'] ?? ''), $name);

    $currentPrice = $item['current_price'] ?? '₹0';
    $numericPrice = (int)($item['numeric_current_price'] ?? 0);
    $mrpPrice = $item['mrp_price'] ?? $currentPrice;
    $numericMrp = (int)($item['numeric_mrp_price'] ?? $numericPrice);
    $fallbackImg = $item['img_url'] ?? '';

    $ledLabel = ($led !== '' && $led !== 'none,none led')
        ? strtoupper(str_replace(',', ', ', $led))
        : 'None';

    $specsList = array_filter([
        $brand !== '' ? 'Brand: ' . ucwords($brand) : '',
        'LED: ' . $ledLabel,
        'Price: ' . $currentPrice,
        'MRP: ' . $mrpPrice,
    ]);

    $products[] = [
        'id' => $nextId++,
        'name' => $name,
        'img' => resolveCabinetImage($item['img'] ?? '', $fallbackImg),
        'fallback_img' => $fallbackImg,
        'current_price' => $currentPrice,
        'numeric_price' => $numericPrice,
        'mrp_price' => $mrpPrice,
        'numeric_mrp' => $numericMrp,
        'brand' => $brand,
        'led' => $led,
        'specs' => implode('|', $specsList),
    ];
}

// Filter Options
$brandOptions = ['Cooler Master', 'Corsair', 'Deepcool', 'Lian Li'];
$ledOptions = ['ARGB', 'Blue', 'None', 'None LED', 'Purple', 'RGB', 'Red', 'White'];
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link rel="icon" type="image/x-icon" href="src/Images/Title Icon/favicon.ico">
  <title>Way of Build — HAVA Builders (Cabinet)</title>
  <link rel="stylesheet" href="Cabinet.css?v=2">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
</head>

<body>
  <main class="builder-container">

    <!-- Stepper Bar -->
    <nav class="stepper-bar" aria-label="Build Steps">
      <a href="#" class="step-item stepper-link"><span>CPU</span><i class="fa-solid fa-chevron-right"></i></a>
      <a href="#" class="step-item stepper-link"><span>GPU</span><i class="fa-solid fa-chevron-right"></i></a>
      <a href="#" class="step-item stepper-link"><span>Motherboard</span><i class="fa-solid fa-chevron-right"></i></a>
      <a href="#" class="step-item stepper-link"><span>RAM</span><i class="fa-solid fa-chevron-right"></i></a>
      <a href="#" class="step-item stepper-link"><span>Storage</span><i class="fa-solid fa-chevron-right"></i></a>
      <a href="#" class="step-item stepper-link"><span>CPU Cooler</span><i class="fa-solid fa-chevron-right"></i></a>
      <a href="#" class="step-item stepper-link"><span>PSU</span><i class="fa-solid fa-chevron-right"></i></a>
      <a href="#" class="step-item active"><span>Cabinet</span><i class="fa-solid fa-chevron-right"></i></a>
      <a href="#" class="step-item stepper-link"><span>Cabinet Fans</span></a>
    </nav>

    <form id="filterForm">
      <!-- Search Bar -->
      <div class="search" role="search">
        <input type="search" id="searchInput" name="search" placeholder="Search PC Cabinets…" aria-label="Search Cabinets">
        <button type="submit" aria-label="Search">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.6-3.6"/></svg>
        </button>
      </div>

      <div class="page-layout">
        <!-- Filters Options -->
        <aside class="sidebar-filters">
          <div class="filter-box-header">
            <h3>Filter Cabinets</h3>
            <button type="button" id="clearFiltersBtn" class="clear-filters-btn">Clear All</button>
          </div>

          <!-- 1. Brand Filters -->
          <div class="filter-group-block">
            <div class="brand-header-row">
              <h4 class="brand-heading"><i class="fa-solid fa-tags icon-brand"></i> Brand</h4>
            </div>
            <div class="checkbox-list">
              <?php foreach ($brandOptions as $opt): ?>
                <label class="custom-checkbox">
                  <input type="checkbox" name="brand_filter[]" value="<?= htmlspecialchars($opt, ENT_QUOTES, 'UTF-8') ?>">
                  <span class="checkmark"></span>
                  <span class="label-text"><?= htmlspecialchars($opt, ENT_QUOTES, 'UTF-8') ?></span>
                </label>
              <?php endforeach; ?>
            </div>
          </div>

          <!-- 2. LED Filters -->
          <div class="filter-group-block">
            <div class="brand-header-row">
              <h4 class="brand-heading"><i class="fa-solid fa-lightbulb icon-memory"></i> LED</h4>
            </div>
            <div class="checkbox-list">
              <?php foreach ($ledOptions as $opt): ?>
                <label class="custom-checkbox">
                  <input type="checkbox" name="led_filter[]" value="<?= htmlspecialchars($opt, ENT_QUOTES, 'UTF-8') ?>">
                  <span class="checkmark"></span>
                  <span class="label-text"><?= htmlspecialchars($opt, ENT_QUOTES, 'UTF-8') ?></span>
                </label>
              <?php endforeach; ?>
            </div>
          </div>
        </aside>

        <!-- Product Grid Section -->
        <section class="catalog-sections">
          <div class="catalog-toolbar">
            <div class="sort-wrapper">
              <label for="sortSelector"><i class="fa-solid fa-arrow-down-wide-short"></i> Sort by:</label>
              <select id="sortSelector" name="sort" class="cyber-select">
                <option value="default" selected>Featured / Default</option>
                <option value="price-asc">Price (Low - High)</option>
                <option value="price-desc">Price (High - Low)</option>
              </select>
            </div>
          </div>

          <div class="grid-cards" id="masterProductGrid">
            <?php if (!empty($products)): ?>
              <?php foreach ($products as $cabinet): ?>
                <?php
                  $id = (int)$cabinet['id'];
                  $name = htmlspecialchars($cabinet['name'], ENT_QUOTES, 'UTF-8');
                  $img = htmlspecialchars($cabinet['img'], ENT_QUOTES, 'UTF-8');
                  $fallbackImg = htmlspecialchars($cabinet['fallback_img'], ENT_QUOTES, 'UTF-8');
                  $currentPrice = htmlspecialchars($cabinet['current_price'], ENT_QUOTES, 'UTF-8');
                  $numericPrice = (int)$cabinet['numeric_price'];
                  $mrpPrice = htmlspecialchars($cabinet['mrp_price'], ENT_QUOTES, 'UTF-8');
                  $numericMrp = (int)$cabinet['numeric_mrp'];
                  $brand = htmlspecialchars($cabinet['brand'], ENT_QUOTES, 'UTF-8');
                  $led = htmlspecialchars($cabinet['led'], ENT_QUOTES, 'UTF-8');
                  $specs = htmlspecialchars($cabinet['specs'], ENT_QUOTES, 'UTF-8');
                ?>
                <article
                  class="build-card"
                  data-id="<?= $id ?>"
                  data-title="<?= $name ?>"
                  data-brand="<?= $brand ?>"
                  data-led="<?= $led ?>"
                  data-price="<?= $currentPrice ?>"
                  data-numeric-price="<?= $numericPrice ?>"
                  data-img="<?= $img ?>"
                  data-fallback-img="<?= $fallbackImg ?>"
                  data-specs="<?= $specs ?>"
                >
                  <div class="card-thumb">
                    <img
                      src="<?= $img ?>"
                      alt="<?= $name ?>"
                      loading="lazy"
                      data-fallback="<?= $fallbackImg ?>"
                      onerror="this.onerror=null;if(this.dataset.fallback)this.src=this.dataset.fallback;"
                    >
                  </div>
                  <div class="card-info">
                    <h3><?= $name ?></h3>
                    <div class="card-price-action">
                      <div class="price-stack">
                        <span class="price"><?= $currentPrice ?></span>
                        <?php if ($numericMrp > $numericPrice): ?>
                          <span class="cabinet_mrp"><?= $mrpPrice ?></span>
                        <?php endif; ?>
                      </div>
                      <button type="button" class="select-btn">Select</button>
                    </div>
                  </div>
                </article>
              <?php endforeach; ?>
            <?php else: ?>
              <p class="no-results-msg" style="display: block;">No cabinets found. Make sure cabinet_products.json or the pc_builder database is available.</p>
            <?php endif; ?>

            <p id="noResultsMsg" class="no-results-msg" style="display: none;">
              No cabinets match your selected filters.
            </p>
          </div>
        </section>
      </div>
    </form>

    <!-- Bottom Footer Bar -->
    <footer class="builder-actions-footer">
      <button type="button" class="nav-btn back-btn" id="btnBack">
        <i class="fa-solid fa-arrow-left"></i> Back
      </button>
      <div class="right-actions">
      <button type="button" class="nav-btn next-btn" id="btnNext" disabled>
        Next <i class="fa-solid fa-arrow-right"></i>
      </button>
      </div>
    </footer>
  </main>

  <!-- Product Preview Modal -->
  <div class="modal-overlay" id="productModal" aria-hidden="true">
    <div class="modal-container" role="dialog" aria-modal="true">
      <button type="button" class="modal-close" id="modalCloseBtn" aria-label="Close">&times;</button>
      <div class="modal-content">
        <div class="modal-media"><img id="modalImg" src="" alt="Product Preview"></div>
        <div class="modal-body">
          <span class="modal-tag">Specifications</span>
          <h2 id="modalTitle">Component Name</h2>
          <div class="modal-price" id="modalPrice">₹ 0</div>
          <p class="modal-desc" id="modalDesc" style="display: none;"></p>
          <div class="modal-specs-table-container">
            <table class="modal-spec-table">
              <tbody id="modalSpecsTableBody"></tbody>
            </table>
          </div>
          <div class="modal-footer">
            <button type="button" class="modal-select-action" id="modalSelectBtn">Select for Build</button>
          </div>
        </div>
      </div>
    </div>
  </div>

  <!-- Exit Modal -->
  <div class="modal-overlay" id="exitModal" aria-hidden="true">
    <div class="modal-container" style="max-width: 400px; text-align: center; padding: 24px;">
      <button type="button" class="modal-close" id="exitModalCloseBtn" aria-label="Close">&times;</button>
      <div class="modal-body" style="padding: 10px 0 0 0; align-items: center;">
        <span class="modal-tag" style="color: var(--magenta);">Exit Warning</span>
        <h2 style="font-size: 1.25rem; margin-bottom: 15px;">Are You Sure You Want to Exit the Building Process?</h2>
        <div style="display: flex; gap: 12px; width: 100%; margin-top: 10px;">
          <button type="button" class="select-btn" id="exitYesBtn" style="flex: 1; padding: 10px; background: var(--magenta); color: #fff; border: none;">Yes</button>
          <button type="button" class="select-btn" id="exitNoBtn" style="flex: 1; padding: 10px; background: transparent; border: 1px solid var(--cyan); color: var(--cyan);">No</button>
        </div>
      </div>
    </div>
  </div>

  <script src="Cabinet.js?v=2"></script>
  <script src="build_tracker.js?v=2"></script>
</body>
</html>