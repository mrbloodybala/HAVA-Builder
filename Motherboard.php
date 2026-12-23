<?php
mysqli_report(MYSQLI_REPORT_OFF);

$host = "localhost";
$username = "root";
$password = "1ji4sqxwvD.";
$dbname = "pc_builder";

function normalizeName(string $name): string {
    return strtolower(trim(preg_replace('/\s+/', ' ', $name)));
}

function detectMbBrand(string $name): string {
    if (stripos($name, 'asrock') !== false) {
        return 'asrock';
    }
    if (preg_match('/\b(asus|rog|tuf|proart|prime)\b/i', $name)) {
        return 'asus';
    }
    if (preg_match('/\b(gigabyte|aorus)\b/i', $name)) {
        return 'gigabyte';
    }
    if (stripos($name, 'msi') !== false) {
        return 'msi';
    }
    return '';
}

function detectMbPlatform(string $name): string {
    if (preg_match('/\b(amd|am4|am5|strx4|str5|swrx8|a320|a520|a620|b350|b450|b550|b650|b840|b850|x370|x399|x470|x570|x670|x870|trx40|trx50|wrx80|wrx90|f2a68|78lmt)\b/i', $name)) {
        return 'amd';
    }
    if (preg_match('/\b(intel|lga\d+|h61|h81|h110|b250|q270|q370|h310|b360|b365|h370|z370|z390|h410|b460|h470|z490|w480|h510|b560|h570|z590|h610|b660|h670|z690|w680|b760|h770|z790|w790|h810|b860|z890|x299|c242|c246|c252|c422|c621|z10pe|z11pa|p11c|p12r)\b/i', $name)) {
        return 'intel';
    }
    return '';
}

function detectMbMemType(string $text): string {
    if (preg_match('/\b(DDR5|DDR4|DDR3)\b/i', $text, $m)) {
        return strtolower($m[1]);
    }
    if (preg_match('/\bD5\b/i', $text)) {
        return 'ddr5';
    }
    if (preg_match('/\bD4\b/i', $text)) {
        return 'ddr4';
    }
    return '';
}

function normalizeFormFactor(string $raw, string $name = ''): string {
    $context = trim($raw . ' ' . $name);
    if (preg_match('/\b(e[\s-]*atx|eatx|extended[\s-]*atx)\b/i', $context)) {
        return 'e-atx';
    }
    if (preg_match('/\b(micro[\s-]*atx|mirco[\s-]*atx|m[\s-]*atx|matx|u[\s-]*atx|uatx)\b/i', $context)) {
        return 'micro-atx';
    }
    if (preg_match('/\b(mini[\s-]*itx|m[\s-]*itx|mitx|itx)\b/i', $context)) {
        return 'mini-itx';
    }
    if (preg_match('/\batx\b/i', $context)) {
        return 'atx';
    }
    return '';
}

function resolveMbImage(string $dbImg, string $fallbackUrl = ''): string {
    $filename = basename(str_replace('\\', '/', $dbImg));
    $localPath = 'src/Images/Motherboard/' . $filename;
    if ($filename !== '' && file_exists(__DIR__ . '/' . $localPath)) {
        return $localPath;
    }
    if ($fallbackUrl !== '') {
        return $fallbackUrl;
    }
    return $localPath;
}

// 1. Load motherboard_products.json (latest prices, MRP, remote image fallback, and extra items)
$jsonMap = [];
$jsonItems = [];
$jsonPath = __DIR__ . '/motherboard_products.json';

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
    $sql = "SELECT * FROM motherboard_products ORDER BY id ASC";
    $result = $conn->query($sql);

    if ($result && $result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $normKey = normalizeName($row['motherboard_name']);
            $seenNames[$normKey] = true;
            $jsonMatch = $jsonMap[$normKey] ?? null;

            $currentPrice = $jsonMatch['current_price'] ?? $row['motherboard_current_price'];
            $numericPrice = isset($jsonMatch['numeric_current_price'])
                ? (int)$jsonMatch['numeric_current_price']
                : (int)$row['motherboard_numeric_current_price'];
            $mrpPrice = $jsonMatch['mrp_price'] ?? $row['motherboard_mrp_price'];
            $numericMrp = isset($jsonMatch['numeric_mrp_price'])
                ? (int)$jsonMatch['numeric_mrp_price']
                : (int)$row['motherboard_numeric_mrp_price'];
            $fallbackImg = $jsonMatch['img_url'] ?? '';

            $brand = strtolower(trim((string)$row['motherboard_brand']));
            if ($brand === '' || $brand === 'not specified') {
                $brand = detectMbBrand($row['motherboard_name']);
            }

            $platform = strtolower(trim((string)$row['motherboard_platform']));
            if ($platform === '' || $platform === 'not specified') {
                $platform = detectMbPlatform($row['motherboard_name']);
            }

            $memType = detectMbMemType((string)$row['motherboard_supported_memory_type']);
            if ($memType === '') {
                $memType = detectMbMemType($row['motherboard_name']);
            }

            $formFactor = normalizeFormFactor((string)$row['motherboard_form_factor'], $row['motherboard_name']);

            $specsList = [
                'Brand: ' . $row['motherboard_brand'],
                'Platform: ' . $row['motherboard_platform'],
                'Socket: ' . $row['motherboard_socket'],
                'CPU Support: ' . $row['motherboard_cpu_type'],
                'Chipset: ' . $row['motherboard_chipset'],
                'Memory Type: ' . $row['motherboard_supported_memory_type'],
                'Memory Speed: ' . $row['motherboard_memory_speed'],
                'Max Memory: ' . $row['motherboard_max_memory_support'],
                'Memory Channels: ' . $row['motherboard_channel_supported'],
                'Memory Features: ' . $row['motherboard_memory_feature'],
                'Graphics Ports: ' . $row['motherboard_graphics_port'],
                'Expansion Slots: ' . $row['motherboard_expansion_slot'],
                'Storage: ' . $row['motherboard_storage'],
                'Networking / Wi-Fi: ' . $row['motherboard_wireless_networking'],
                'Back Panel I/O: ' . $row['motherboard_back_panel_io_ports'],
                'Internal I/O: ' . $row['motherboard_internal_io_connectors'],
                'Form Factor: ' . $row['motherboard_form_factor'],
                'Warranty: ' . $row['motherboard_warranty'],
            ];

            $products[] = [
                'id' => (int)$row['id'],
                'name' => $row['motherboard_name'],
                'img' => resolveMbImage($row['motherboard_img'], $fallbackImg),
                'fallback_img' => $fallbackImg,
                'current_price' => $currentPrice,
                'numeric_price' => $numericPrice,
                'mrp_price' => $mrpPrice,
                'numeric_mrp' => $numericMrp,
                'brand' => $brand,
                'platform' => $platform,
                'memtype' => $memType,
                'formfactor' => $formFactor,
                'specs' => implode('|', $specsList),
            ];
        }
    }
    $conn->close();
}

// 3. Add any items present only in motherboard_products.json (or all of them if MySQL is empty/offline)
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

    $brand = detectMbBrand($name);
    $platform = detectMbPlatform($name);
    $memType = detectMbMemType($name);
    $formFactor = normalizeFormFactor('', $name);
    $currentPrice = $item['current_price'] ?? '₹0';
    $numericPrice = (int)($item['numeric_current_price'] ?? 0);
    $mrpPrice = $item['mrp_price'] ?? $currentPrice;
    $numericMrp = (int)($item['numeric_mrp_price'] ?? $numericPrice);
    $fallbackImg = $item['img_url'] ?? '';

    $specsList = array_filter([
        $brand !== '' ? 'Brand: ' . strtoupper($brand) : '',
        $platform !== '' ? 'Platform: ' . strtoupper($platform) : '',
        $memType !== '' ? 'Memory Type: ' . strtoupper($memType) : '',
        $formFactor !== '' ? 'Form Factor: ' . strtoupper($formFactor) : '',
        'Price: ' . $currentPrice,
        'MRP: ' . $mrpPrice,
    ]);

    $products[] = [
        'id' => isset($item['id']) && empty($products) ? (int)$item['id'] : $nextId++,
        'name' => $name,
        'img' => resolveMbImage($item['img'] ?? '', $fallbackImg),
        'fallback_img' => $fallbackImg,
        'current_price' => $currentPrice,
        'numeric_price' => $numericPrice,
        'mrp_price' => $mrpPrice,
        'numeric_mrp' => $numericMrp,
        'brand' => $brand,
        'platform' => $platform,
        'memtype' => $memType,
        'formfactor' => $formFactor,
        'specs' => implode('|', $specsList),
    ];
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link rel="icon" type="image/x-icon" href="src/Images/Title Icon/favicon.ico">
  <title>Way of Build — HAVA Builders (Motherboard)</title>
  <link rel="stylesheet" href="Motherboard.css?v=3">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
</head>

<body>
  <main class="builder-container">

    <!-- Stepper Bar -->
    <nav class="stepper-bar" aria-label="Build Steps">
      <a href="#" class="step-item stepper-link"><span>CPU</span><i class="fa-solid fa-chevron-right"></i></a>
      <a href="#" class="step-item stepper-link"><span>GPU</span><i class="fa-solid fa-chevron-right"></i></a>
      <a href="#" class="step-item active"><span>Motherboard</span><i class="fa-solid fa-chevron-right"></i></a>
      <a href="#" class="step-item stepper-link"><span>RAM</span><i class="fa-solid fa-chevron-right"></i></a>
      <a href="#" class="step-item stepper-link"><span>Storage</span><i class="fa-solid fa-chevron-right"></i></a>
      <a href="#" class="step-item stepper-link"><span>CPU Cooler</span><i class="fa-solid fa-chevron-right"></i></a>
      <a href="#" class="step-item stepper-link"><span>PSU</span><i class="fa-solid fa-chevron-right"></i></a>
      <a href="#" class="step-item stepper-link"><span>Cabinet</span><i class="fa-solid fa-chevron-right"></i></a>
      <a href="#" class="step-item stepper-link"><span>Cabinet Fans</span></a>
    </nav>

    <form id="filterForm">
      <!-- Search Bar -->
      <div class="search" role="search">
        <input type="search" id="searchInput" name="search" placeholder="Search Motherboards…" aria-label="Search Motherboards">
        <button type="submit" aria-label="Search">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.6-3.6"/></svg>
        </button>
      </div>

      <div class="page-layout">
        <!-- Filters Options -->
        <aside class="sidebar-filters">
          <div class="filter-box-header">
            <h3>Filter Motherboards</h3>
            <button type="button" id="clearFiltersBtn" class="clear-filters-btn">Clear All</button>
          </div>

          <!-- 1. Brand Filters -->
          <div class="filter-group-block">
            <div class="brand-header-row">
              <h4 class="brand-heading"><i class="fa-solid fa-tags icon-brand"></i> Brand</h4>
            </div>
            <div class="checkbox-list">
              <label class="custom-checkbox">
                <input type="checkbox" name="brand_filter[]" value="ASRock">
                <span class="checkmark"></span>
                <span class="label-text">ASRock</span>
              </label>
              <label class="custom-checkbox">
                <input type="checkbox" name="brand_filter[]" value="ASUS">
                <span class="checkmark"></span>
                <span class="label-text">ASUS</span>
              </label>
              <label class="custom-checkbox">
                <input type="checkbox" name="brand_filter[]" value="GIGABYTE">
                <span class="checkmark"></span>
                <span class="label-text">GIGABYTE</span>
              </label>
              <label class="custom-checkbox">
                <input type="checkbox" name="brand_filter[]" value="MSI">
                <span class="checkmark"></span>
                <span class="label-text">MSI</span>
              </label>
            </div>
          </div>

          <!-- 2. Platform Filters -->
          <div class="filter-group-block">
            <div class="brand-header-row">
              <h4 class="brand-heading"><i class="fa-solid fa-microchip icon-chipset"></i> Platform</h4>
            </div>
            <div class="checkbox-list">
              <label class="custom-checkbox">
                <input type="checkbox" name="platform_filter[]" value="INTEL">
                <span class="checkmark"></span>
                <span class="label-text">INTEL</span>
              </label>
              <label class="custom-checkbox">
                <input type="checkbox" name="platform_filter[]" value="AMD">
                <span class="checkmark"></span>
                <span class="label-text">AMD</span>
              </label>
            </div>
          </div>

          <!-- 3. Supported Memory Type Filters -->
          <div class="filter-group-block">
            <div class="brand-header-row">
              <h4 class="brand-heading"><i class="fa-solid fa-memory icon-memory"></i> Supported Memory Type</h4>
            </div>
            <div class="checkbox-list">
              <label class="custom-checkbox">
                <input type="checkbox" name="memtype_filter[]" value="DDR3">
                <span class="checkmark"></span>
                <span class="label-text">DDR3</span>
              </label>
              <label class="custom-checkbox">
                <input type="checkbox" name="memtype_filter[]" value="DDR4">
                <span class="checkmark"></span>
                <span class="label-text">DDR4</span>
              </label>
              <label class="custom-checkbox">
                <input type="checkbox" name="memtype_filter[]" value="DDR5">
                <span class="checkmark"></span>
                <span class="label-text">DDR5</span>
              </label>
            </div>
          </div>

          <!-- 4. Form Factor Filters -->
          <div class="filter-group-block">
            <div class="brand-header-row">
              <h4 class="brand-heading"><i class="fa-solid fa-border-all icon-bolt"></i> Form Factor</h4>
            </div>
            <div class="checkbox-list">
              <label class="custom-checkbox">
                <input type="checkbox" name="formfactor_filter[]" value="ATX">
                <span class="checkmark"></span>
                <span class="label-text">ATX</span>
              </label>
              <label class="custom-checkbox">
                <input type="checkbox" name="formfactor_filter[]" value="E-ATX">
                <span class="checkmark"></span>
                <span class="label-text">E-ATX</span>
              </label>
              <label class="custom-checkbox">
                <input type="checkbox" name="formfactor_filter[]" value="Micro-ATX">
                <span class="checkmark"></span>
                <span class="label-text">Micro-ATX</span>
              </label>
              <label class="custom-checkbox">
                <input type="checkbox" name="formfactor_filter[]" value="Mini-ITX">
                <span class="checkmark"></span>
                <span class="label-text">Mini-ITX</span>
              </label>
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
              <?php foreach ($products as $mb): ?>
                <?php
                  $id = (int)$mb['id'];
                  $name = htmlspecialchars($mb['name'], ENT_QUOTES, 'UTF-8');
                  $img = htmlspecialchars($mb['img'], ENT_QUOTES, 'UTF-8');
                  $fallbackImg = htmlspecialchars($mb['fallback_img'], ENT_QUOTES, 'UTF-8');
                  $currentPrice = htmlspecialchars($mb['current_price'], ENT_QUOTES, 'UTF-8');
                  $numericPrice = (int)$mb['numeric_price'];
                  $mrpPrice = htmlspecialchars($mb['mrp_price'], ENT_QUOTES, 'UTF-8');
                  $numericMrp = (int)$mb['numeric_mrp'];
                  $brand = htmlspecialchars($mb['brand'], ENT_QUOTES, 'UTF-8');
                  $platform = htmlspecialchars($mb['platform'], ENT_QUOTES, 'UTF-8');
                  $memtype = htmlspecialchars($mb['memtype'], ENT_QUOTES, 'UTF-8');
                  $formfactor = htmlspecialchars($mb['formfactor'], ENT_QUOTES, 'UTF-8');
                  $specs = htmlspecialchars($mb['specs'], ENT_QUOTES, 'UTF-8');
                ?>
                <article
                  class="build-card"
                  data-id="<?= $id ?>"
                  data-title="<?= $name ?>"
                  data-brand="<?= $brand ?>"
                  data-platform="<?= $platform ?>"
                  data-memtype="<?= $memtype ?>"
                  data-formfactor="<?= $formfactor ?>"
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
                          <span class="mb_mrp"><?= $mrpPrice ?></span>
                        <?php endif; ?>
                      </div>
                      <button type="button" class="select-btn">Select</button>
                    </div>
                  </div>
                </article>
              <?php endforeach; ?>
            <?php else: ?>
              <p class="no-results-msg" style="display: block;">No motherboards found. Make sure motherboard_products.json or the pc_builder database is available.</p>
            <?php endif; ?>

            <p id="noResultsMsg" class="no-results-msg" style="display: none;">
              No motherboards match your selected filters.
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

  <script src="Motherboard.js?v=3"></script>
  <script src="build_tracker.js?v=2"></script>
</body>
</html>