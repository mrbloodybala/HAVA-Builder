<?php
mysqli_report(MYSQLI_REPORT_OFF);

$host = "localhost";
$username = "root";
$password = "1ji4sqxwvD.";
$dbname = "pc_builder";

function normalizeName(string $name): string {
    return strtolower(trim(preg_replace('/\s+/', ' ', $name)));
}

function detectRamBrand(string $name): string {
    if (stripos($name, 'corsair') !== false) {
        return 'corsair';
    }
    if (stripos($name, 'crucial') !== false) {
        return 'crucial';
    }
    if (preg_match('/\bg\.?\s*skill\b/i', $name)) {
        return 'g.skill';
    }
    if (preg_match('/\b(kingston|hyperx)\b/i', $name)) {
        return 'kingston';
    }
    return '';
}

function detectRamMemType(string $text): string {
    if (preg_match('/\bDDR3L\b/i', $text)) {
        return 'ddr3l';
    }
    if (preg_match('/\b(DDR5|DDR4|DDR3)\b/i', $text, $m)) {
        return strtolower($m[1]);
    }
    return '';
}

function detectRamKitType(string $text, string $fallbackCapacity = ''): string {
    // Matches "16GBx2", "16 GB x 2", "32GB*1", "8GBX1"
    if (preg_match('/\b(\d+)\s*GB\s*[x×*]\s*(\d+)\b/i', $text, $m)) {
        return strtolower($m[1] . 'gbx' . $m[2]);
    }
    // Matches "2x16GB", "2 x 16 GB", "1x8GB", "2x64GB Kit"
    if (preg_match('/\b(\d+)\s*[x×*]\s*(\d+)\s*GB\b/i', $text, $m)) {
        return strtolower($m[2] . 'gbx' . $m[1]);
    }
    // Default single-stick kit if capacity matches a single module size (e.g. "Single")
    if ($fallbackCapacity !== '' && preg_match('/^(\d+)gb$/i', $fallbackCapacity, $m)) {
        $singleSizes = ['2', '4', '8', '16', '24', '32', '48', '64'];
        if (in_array($m[1], $singleSizes, true)) {
            return strtolower($m[1] . 'gbx1');
        }
    }
    return '';
}

function detectRamCapacity(string $text, string $kitType = ''): string {
    // If kit type is known (e.g. 16gbx2), calculate total capacity (32gb)
    if ($kitType !== '' && preg_match('/^(\d+)gbx(\d+)$/i', $kitType, $m)) {
        $total = (int)$m[1] * (int)$m[2];
        return $total . 'gb';
    }
    if (preg_match('/\b(\d+)\s*GB\b/i', $text, $m)) {
        return strtolower($m[1] . 'gb');
    }
    return '';
}

function resolveRamImage(string $dbImg, string $fallbackUrl = ''): string {
    $filename = basename(str_replace('\\', '/', $dbImg));
    $localPath = 'src/Images/RAM/' . $filename;
    if ($filename !== '' && file_exists(__DIR__ . '/' . $localPath)) {
        return $localPath;
    }
    if ($fallbackUrl !== '') {
        return $fallbackUrl;
    }
    return $localPath;
}

// 1. Load ram_products.json (latest prices, MRP, remote image fallback, and extra items)
$jsonMap = [];
$jsonItems = [];
$jsonPath = __DIR__ . '/ram_products.json';

if (file_exists($jsonPath)) {
    $decoded = json_decode(file_get_contents($jsonPath), true);
    if (is_array($decoded)) {
        $jsonItems = $decoded;
        foreach ($decoded as $item) {
            if (!empty($item['name'])) {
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
    $sql = "SELECT * FROM ram_products ORDER BY id ASC";
    $result = $conn->query($sql);

    if ($result && $result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $rawName = (string)($row['ram_name'] ?? '');
            if ($rawName === '') {
                continue;
            }

            $normKey = normalizeName($rawName);
            $seenNames[$normKey] = true;
            $jsonMatch = $jsonMap[$normKey] ?? null;

            $currentPrice = $jsonMatch['current_price'] ?? ($row['ram_current_price'] ?? '₹0');
            $numericPrice = isset($jsonMatch['numeric_current_price'])
                ? (int)$jsonMatch['numeric_current_price']
                : (int)($row['ram_numeric_current_price'] ?? 0);
            $mrpPrice = $jsonMatch['mrp_price'] ?? ($row['ram_mrp_price'] ?? $currentPrice);
            $numericMrp = isset($jsonMatch['numeric_mrp_price'])
                ? (int)$jsonMatch['numeric_mrp_price']
                : (int)($row['ram_numeric_mrp_price'] ?? $numericPrice);
            $fallbackImg = $jsonMatch['img_url'] ?? '';

            $brandRaw = trim((string)($row['ram_brand'] ?? ''));
            $brand = ($brandRaw !== '' && strcasecmp($brandRaw, 'Not Specified') !== 0)
                ? strtolower($brandRaw)
                : detectRamBrand($rawName);
            if ($brand === 'gskill' || $brand === 'g skill') {
                $brand = 'g.skill';
            }

            $memTypeSource = (string)($row['ram_memory_type'] ?? '');
            $memType = detectRamMemType($memTypeSource);
            if ($memType === '' || ($memType === 'ddr3' && preg_match('/\bDDR3L\b/i', $rawName))) {
                $detectedFromName = detectRamMemType($rawName);
                if ($detectedFromName !== '') {
                    $memType = $detectedFromName;
                }
            }

            $kitSource = (string)($row['ram_kit_type'] ?? '');
            $capSource = (string)($row['ram_capacity'] ?? '');

            $kitType = detectRamKitType($kitSource !== '' ? $kitSource : $rawName);
            $capacity = detectRamCapacity($capSource !== '' ? $capSource : $rawName, $kitType);
            if ($kitType === '' && $capacity !== '') {
                $kitType = detectRamKitType($rawName, $capacity);
            }

            $latencyVal = (int)($row['ram_tested_latency'] ?? 0);
            $latencyDisplay = $latencyVal > 0 ? ('CL' . $latencyVal) : 'Not Specified';

            $specsList = [
                'Brand: ' . ($row['ram_brand'] ?? ''),
                'Memory Type: ' . ($row['ram_memory_type'] ?? ''),
                'Capacity: ' . ($row['ram_capacity'] ?? ''),
                'Kit Type: ' . ($row['ram_kit_type'] ?? ''),
                'Speed: ' . ($row['ram_speed'] ?? ''),
                'Tested Latency: ' . $latencyDisplay,
                'Tested Voltage: ' . ($row['ram_tested_voltage'] ?? ''),
                'DIMM Type: ' . ($row['ram_dimm_type'] ?? ''),
                'Profile Type: ' . ($row['ram_profile_type'] ?? ''),
                'Lighting: ' . ($row['ram_lighting'] ?? ''),
                'Warranty: ' . ($row['ram_warranty'] ?? ''),
            ];

            $products[] = [
                'id' => (int)$row['id'],
                'name' => $rawName,
                'img' => resolveRamImage((string)($row['ram_img'] ?? ''), $fallbackImg),
                'fallback_img' => $fallbackImg,
                'current_price' => $currentPrice,
                'numeric_price' => $numericPrice,
                'mrp_price' => $mrpPrice,
                'numeric_mrp' => $numericMrp,
                'brand' => $brand,
                'memtype' => $memType,
                'capacity' => $capacity,
                'kittype' => $kitType,
                'specs' => implode('|', $specsList),
            ];
        }
    }
    $conn->close();
}

// 3. Add any items present only in ram_products.json (or all of them if MySQL is empty/offline)
$nextId = count($products) + 1;
foreach ($jsonItems as $item) {
    $name = $item['name'] ?? '';
    if ($name === '') {
        continue;
    }
    $normKey = normalizeName($name);
    if (isset($seenNames[$normKey])) {
        continue;
    }
    $seenNames[$normKey] = true;

    $brand = detectRamBrand($name);
    $memType = detectRamMemType($name);
    $kitType = detectRamKitType($name);
    $capacity = detectRamCapacity($name, $kitType);
    if ($kitType === '' && $capacity !== '') {
        $kitType = detectRamKitType($name, $capacity);
    }

    $currentPrice = $item['current_price'] ?? '₹0';
    $numericPrice = (int)($item['numeric_current_price'] ?? 0);
    $mrpPrice = $item['mrp_price'] ?? $currentPrice;
    $numericMrp = (int)($item['numeric_mrp_price'] ?? $numericPrice);
    $fallbackImg = $item['img_url'] ?? '';

    $specsList = array_filter([
        $brand !== '' ? 'Brand: ' . strtoupper($brand) : '',
        $memType !== '' ? 'Memory Type: ' . strtoupper($memType) : '',
        $capacity !== '' ? 'Capacity: ' . strtoupper($capacity) : '',
        $kitType !== '' ? 'Kit Type: ' . str_replace('gbx', 'GBx', $kitType) : '',
        'Price: ' . $currentPrice,
        'MRP: ' . $mrpPrice,
    ]);

    $products[] = [
        'id' => isset($item['id']) && empty($products) ? (int)$item['id'] : $nextId++,
        'name' => $name,
        'img' => resolveRamImage($item['img'] ?? '', $fallbackImg),
        'fallback_img' => $fallbackImg,
        'current_price' => $currentPrice,
        'numeric_price' => $numericPrice,
        'mrp_price' => $mrpPrice,
        'numeric_mrp' => $numericMrp,
        'brand' => $brand,
        'memtype' => $memType,
        'capacity' => $capacity,
        'kittype' => $kitType,
        'specs' => implode('|', $specsList),
    ];
}

$brandOptions = ['Corsair', 'Crucial', 'G.Skill', 'Kingston'];
$memTypeOptions = ['DDR3', 'DDR3L', 'DDR4', 'DDR5'];
$capacityOptions = ['2GB', '4GB', '8GB', '16GB', '24GB', '32GB', '48GB', '64GB', '96GB', '128GB', '256GB'];
$kitTypeOptions = [
    '2GBx1', '4GBx1', '4GBx2',
    '8GBx1', '8GBx2', '8GBx4',
    '16GBx1', '16GBx2', '16GBx4',
    '24GBx1', '24GBx2',
    '32GBx1', '32GBx2', '32GBx4', '32GBx8',
    '48GBx1', '48GBx2',
    '64GBx1', '64GBx2',
];
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link rel="icon" type="image/x-icon" href="src/Images/Title Icon/favicon.ico">
  <title>Way of Build — HAVA Builders (RAM)</title>
  <link rel="stylesheet" href="RAM.css?v=2">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
</head>

<body>
  <main class="builder-container">

    <!-- Stepper Bar -->
    <nav class="stepper-bar" aria-label="Build Steps">
      <a href="#" class="step-item stepper-link"><span>CPU</span><i class="fa-solid fa-chevron-right"></i></a>
      <a href="#" class="step-item stepper-link"><span>GPU</span><i class="fa-solid fa-chevron-right"></i></a>
      <a href="#" class="step-item stepper-link"><span>Motherboard</span><i class="fa-solid fa-chevron-right"></i></a>
      <a href="#" class="step-item active"><span>RAM</span><i class="fa-solid fa-chevron-right"></i></a>
      <a href="#" class="step-item stepper-link"><span>Storage</span><i class="fa-solid fa-chevron-right"></i></a>
      <a href="#" class="step-item stepper-link"><span>CPU Cooler</span><i class="fa-solid fa-chevron-right"></i></a>
      <a href="#" class="step-item stepper-link"><span>PSU</span><i class="fa-solid fa-chevron-right"></i></a>
      <a href="#" class="step-item stepper-link"><span>Cabinet</span><i class="fa-solid fa-chevron-right"></i></a>
      <a href="#" class="step-item stepper-link"><span>Cabinet Fans</span></a>
    </nav>

    <form id="filterForm">
      <!-- Search Bar -->
      <div class="search" role="search">
        <input type="search" id="searchInput" name="search" placeholder="Search RAM…" aria-label="Search RAM">
        <button type="submit" aria-label="Search">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.6-3.6"/></svg>
        </button>
      </div>

      <div class="page-layout">
        <!-- Filters Options -->
        <aside class="sidebar-filters">
          <div class="filter-box-header">
            <h3>Filter RAM</h3>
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

          <!-- 2. Memory Type Filters -->
          <div class="filter-group-block">
            <div class="brand-header-row">
              <h4 class="brand-heading"><i class="fa-solid fa-memory icon-chipset"></i> Memory Type</h4>
            </div>
            <div class="checkbox-list">
              <?php foreach ($memTypeOptions as $opt): ?>
                <label class="custom-checkbox">
                  <input type="checkbox" name="memtype_filter[]" value="<?= htmlspecialchars($opt, ENT_QUOTES, 'UTF-8') ?>">
                  <span class="checkmark"></span>
                  <span class="label-text"><?= htmlspecialchars($opt, ENT_QUOTES, 'UTF-8') ?></span>
                </label>
              <?php endforeach; ?>
            </div>
          </div>

          <!-- 3. Capacity Filters -->
          <div class="filter-group-block">
            <div class="brand-header-row">
              <h4 class="brand-heading"><i class="fa-solid fa-sd-card icon-memory"></i> Capacity</h4>
            </div>
            <div class="checkbox-list">
              <?php foreach ($capacityOptions as $opt): ?>
                <label class="custom-checkbox">
                  <input type="checkbox" name="capacity_filter[]" value="<?= htmlspecialchars($opt, ENT_QUOTES, 'UTF-8') ?>">
                  <span class="checkmark"></span>
                  <span class="label-text"><?= htmlspecialchars($opt, ENT_QUOTES, 'UTF-8') ?></span>
                </label>
              <?php endforeach; ?>
            </div>
          </div>

          <!-- 4. Kit Type Filters -->
          <div class="filter-group-block">
            <div class="brand-header-row">
              <h4 class="brand-heading"><i class="fa-solid fa-layer-group icon-bolt"></i> Kit Type</h4>
            </div>
            <div class="checkbox-list">
              <?php foreach ($kitTypeOptions as $opt): ?>
                <label class="custom-checkbox">
                  <input type="checkbox" name="kittype_filter[]" value="<?= htmlspecialchars($opt, ENT_QUOTES, 'UTF-8') ?>">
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
              <?php foreach ($products as $ram): ?>
                <?php
                  $id = (int)$ram['id'];
                  $name = htmlspecialchars($ram['name'], ENT_QUOTES, 'UTF-8');
                  $img = htmlspecialchars($ram['img'], ENT_QUOTES, 'UTF-8');
                  $fallbackImg = htmlspecialchars($ram['fallback_img'], ENT_QUOTES, 'UTF-8');
                  $currentPrice = htmlspecialchars($ram['current_price'], ENT_QUOTES, 'UTF-8');
                  $numericPrice = (int)$ram['numeric_price'];
                  $mrpPrice = htmlspecialchars($ram['mrp_price'], ENT_QUOTES, 'UTF-8');
                  $numericMrp = (int)$ram['numeric_mrp'];
                  $brand = htmlspecialchars($ram['brand'], ENT_QUOTES, 'UTF-8');
                  $memtype = htmlspecialchars($ram['memtype'], ENT_QUOTES, 'UTF-8');
                  $capacity = htmlspecialchars($ram['capacity'], ENT_QUOTES, 'UTF-8');
                  $kittype = htmlspecialchars($ram['kittype'], ENT_QUOTES, 'UTF-8');
                  $specs = htmlspecialchars($ram['specs'], ENT_QUOTES, 'UTF-8');
                ?>
                <article
                  class="build-card"
                  data-id="<?= $id ?>"
                  data-title="<?= $name ?>"
                  data-brand="<?= $brand ?>"
                  data-memtype="<?= $memtype ?>"
                  data-capacity="<?= $capacity ?>"
                  data-kittype="<?= $kittype ?>"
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
                          <span class="ram_mrp"><?= $mrpPrice ?></span>
                        <?php endif; ?>
                      </div>
                      <button type="button" class="select-btn">Select</button>
                    </div>
                  </div>
                </article>
              <?php endforeach; ?>
            <?php else: ?>
              <p class="no-results-msg" style="display: block;">No RAM modules found. Make sure ram_products.json or the pc_builder database is available.</p>
            <?php endif; ?>

            <p id="noResultsMsg" class="no-results-msg" style="display: none;">
              No RAM modules match your selected filters.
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

  <script src="RAM.js?v=2"></script>
  <script src="build_tracker.js?v=2"></script>
</body>
</html>