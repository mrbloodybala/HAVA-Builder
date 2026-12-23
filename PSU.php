<?php
mysqli_report(MYSQLI_REPORT_OFF);

$host = "localhost";
$username = "root";
$password = "1ji4sqxwvD.";
$dbname = "pc_builder";

function normalizeName(string $name): string {
    return strtolower(trim(preg_replace('/\s+/', ' ', $name)));
}

function isNonPsuItem(string $name, string $brand = ''): bool {
    if (strcasecmp(trim($brand), 'INTEL') === 0) {
        return true;
    }
    return (bool)preg_match('/\b(processor|ryzen\s*\d|core\s*i[3579])\b/i', $name);
}

function detectPsuBrand(string $text): string {
    if (preg_match('/\bcooler\s*master\b/i', $text)) {
        return 'cooler master';
    }
    if (stripos($text, 'corsair') !== false) {
        return 'corsair';
    }
    if (preg_match('/\bdeep\s*cool\b/i', $text)) {
        return 'deepcool';
    }
    if (preg_match('/\bmsi\b/i', $text)) {
        return 'msi';
    }
    return '';
}

function detectPsuWattage(string $wattSource, string $name = ''): string {
    $cleanSource = trim($wattSource);
    $isRangeOrVague = (bool)preg_match('/\b(above|under|below|over|to)\b|-/i', $cleanSource);

    // 1. Trust exact wattage from DB when it is not a range like "Above 750W" or "500 to 750W"
    if ($cleanSource !== '' && !$isRangeOrVague && preg_match('/(?<!\d)(\d{3,4})\s*(?:watts?|w)?\b/i', $cleanSource, $m)) {
        return strtolower($m[1] . 'watt');
    }

    // 2. Fallback to product name (explicit Watt/W first, then PSU model numbers like V850, DE480, DQ550ST)
    if ($name !== '') {
        if (preg_match('/(?<!\d)(\d{3,4})\s*(?:watts?|w)\b/i', $name, $m)) {
            return strtolower($m[1] . 'watt');
        }
        $validPattern = '350|400|450|480|500|530|550|580|600|650|700|750|800|850|1000|1050|1200|1250|1300|1500|1600|2000|3000';
        if (preg_match('/\b(?:ax|cx|cv|cs|hx|rm|sf|tx|vs|ws|mwe|v|g|m|a|ai|da|de|dn|dq|pf|pk|pl|pm|pn|pq|px|masterwatt|vengeance)\s*-?\s*(' . $validPattern . ')(?=[a-z\s-]|$)/i', $name, $m)) {
            return strtolower($m[1] . 'watt');
        }
        if (preg_match('/\b(' . $validPattern . ')\b/', $name, $m)) {
            return strtolower($m[1] . 'watt');
        }
    }

    return '';
}

function detectPsuModular(string $modSource, string $name = ''): string {
    $clean = strtolower(trim($modSource));
    if ($clean !== '' && $clean !== 'not specified' && $clean !== 'n/a') {
        if (preg_match('/\bsemi\b/i', $clean)) {
            return 'semi modular';
        }
        if (preg_match('/\b(non[\s-]*modular|fixed)\b/i', $clean) || $clean === 'no' || $clean === 'none') {
            return 'non modular';
        }
        if (preg_match('/\b(full|fully)\b/i', $clean) || $clean === 'yes') {
            return 'fully modular';
        }
    }

    if ($name !== '') {
        if (preg_match('/\bsemi[\s-]*modular\b/i', $name)) {
            return 'semi modular';
        }
        if (preg_match('/\bnon[\s-]*modular\b/i', $name)) {
            return 'non modular';
        }
        if (preg_match('/\bfull(?:y)?[\s-]*modular\b/i', $name)) {
            return 'fully modular';
        }
    }

    return '';
}

function extractConnectorCount(string $value): string {
    $trimmed = trim($value);
    if ($trimmed === '' || strcasecmp($trimmed, 'Not Specified') === 0 || strcasecmp($trimmed, 'N/A') === 0) {
        return '';
    }
    if (preg_match('/^\s*(\d+)\b/', $trimmed, $m)) {
        return ((int)$m[1] > 0) ? (string)(int)$m[1] : '';
    }
    if (preg_match('/\b(\d+)\s*[x×]/i', $trimmed, $m)) {
        return ((int)$m[1] > 0) ? (string)(int)$m[1] : '';
    }
    if (preg_match('/\b(\d+)\b/', $trimmed, $m)) {
        return ((int)$m[1] > 0) ? (string)(int)$m[1] : '';
    }
    return '';
}

function resolvePsuImage(string $dbImg, string $fallbackUrl = ''): string {
    $filename = basename(str_replace('\\', '/', $dbImg));
    $localPath = 'src/Images/PSU/' . $filename;
    if ($filename !== '' && file_exists(__DIR__ . '/' . $localPath)) {
        return $localPath;
    }
    if ($fallbackUrl !== '') {
        return $fallbackUrl;
    }
    return $localPath;
}

// 1. Load psu_products.json (latest prices, MRP, remote image fallback, and extra items)
$jsonMap = [];
$jsonItems = [];
$jsonPath = __DIR__ . '/psu_products.json';

if (file_exists($jsonPath)) {
    $decoded = json_decode(file_get_contents($jsonPath), true);
    if (is_array($decoded)) {
        $jsonItems = $decoded;
        foreach ($decoded as $item) {
            if (!empty($item['name']) && !isNonPsuItem((string)$item['name'])) {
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
    $tableCheck = $conn->query("SHOW TABLES LIKE 'psu_products'");

    if ($tableCheck && $tableCheck->num_rows > 0) {
        $sql = "SELECT * FROM psu_products ORDER BY id ASC";
        $result = $conn->query($sql);

        if ($result && $result->num_rows > 0) {
            while ($row = $result->fetch_assoc()) {
                $rawName = (string)($row['psu_name'] ?? '');
                $brandRaw = trim((string)($row['psu_brand'] ?? ''));
                if ($rawName === '' || isNonPsuItem($rawName, $brandRaw)) {
                    continue;
                }

                $normKey = normalizeName($rawName);
                if (isset($seenNames[$normKey])) {
                    continue;
                }
                $seenNames[$normKey] = true;
                $jsonMatch = $jsonMap[$normKey] ?? null;

                $currentPrice = $jsonMatch['current_price'] ?? ($row['psu_current_price'] ?? '₹0');
                $numericPrice = isset($jsonMatch['numeric_current_price'])
                    ? (int)$jsonMatch['numeric_current_price']
                    : (int)($row['psu_numeric_current_price'] ?? 0);
                $mrpPrice = $jsonMatch['mrp_price'] ?? ($row['psu_mrp_price'] ?? $currentPrice);
                $numericMrp = isset($jsonMatch['numeric_mrp_price'])
                    ? (int)$jsonMatch['numeric_mrp_price']
                    : (int)($row['psu_numeric_mrp_price'] ?? $numericPrice);
                $fallbackImg = $jsonMatch['img_url'] ?? '';

                $brand = ($brandRaw !== '' && strcasecmp($brandRaw, 'Not Specified') !== 0)
                    ? (detectPsuBrand($brandRaw) ?: strtolower($brandRaw))
                    : detectPsuBrand($rawName);

                $wattSource = (string)($row['psu_wattage'] ?? '');
                $wattage = detectPsuWattage($wattSource, $rawName);

                $modSource = (string)($row['psu_modular'] ?? '');
                $modular = detectPsuModular($modSource, $rawName);

                $pcieCount = extractConnectorCount((string)($row['psu_pcie_connectors'] ?? ''));
                $sataCount = extractConnectorCount((string)($row['psu_sata_connector'] ?? ''));
                $peripheralCount = extractConnectorCount((string)($row['psu_peripheral_connector'] ?? ''));

                $specsList = [
                    'Brand: ' . ($row['psu_brand'] ?? ''),
                    'Wattage: ' . ($row['psu_wattage'] ?? ''),
                    'Certification: ' . ($row['psu_certification'] ?? ''),
                    'Modular: ' . ($row['psu_modular'] ?? ''),
                    'PCIe Connector (6+2): ' . ($pcieCount !== '' ? $pcieCount : 'Not Specified'),
                    'SATA Connector: ' . ($sataCount !== '' ? $sataCount : 'Not Specified'),
                    'Peripheral (4-pin): ' . ($peripheralCount !== '' ? $peripheralCount : 'Not Specified'),
                    'Warranty: ' . ($row['psu_warranty'] ?? ''),
                ];

                $products[] = [
                    'id' => count($products) + 1,
                    'name' => $rawName,
                    'img' => resolvePsuImage((string)($row['psu_img'] ?? ''), $fallbackImg),
                    'fallback_img' => $fallbackImg,
                    'current_price' => $currentPrice,
                    'numeric_price' => $numericPrice,
                    'mrp_price' => $mrpPrice,
                    'numeric_mrp' => $numericMrp,
                    'brand' => $brand,
                    'wattage' => $wattage,
                    'modular' => $modular,
                    'pcie' => $pcieCount,
                    'sata' => $sataCount,
                    'peripheral' => $peripheralCount,
                    'specs' => implode('|', $specsList),
                ];
            }
        }
    }
    $conn->close();
}

// 3. Add any items present only in psu_products.json (or all of them if MySQL is empty/offline)
$nextId = count($products) + 1;
foreach ($jsonItems as $item) {
    $name = $item['name'] ?? '';
    if ($name === '' || isNonPsuItem($name)) {
        continue;
    }
    $normKey = normalizeName($name);
    if (isset($seenNames[$normKey])) {
        continue;
    }
    $seenNames[$normKey] = true;

    $brand = detectPsuBrand($name);
    $wattage = detectPsuWattage((string)($item['wattage'] ?? ''), $name);
    $modular = detectPsuModular((string)($item['modular'] ?? ''), $name);
    $pcieCount = extractConnectorCount((string)($item['pcie_connector'] ?? ''));
    $sataCount = extractConnectorCount((string)($item['sata_connector'] ?? ''));
    $peripheralCount = extractConnectorCount((string)($item['peripheral_connector'] ?? ''));

    $currentPrice = $item['current_price'] ?? '₹0';
    $numericPrice = (int)($item['numeric_current_price'] ?? 0);
    $mrpPrice = $item['mrp_price'] ?? $currentPrice;
    $numericMrp = (int)($item['numeric_mrp_price'] ?? $numericPrice);
    $fallbackImg = $item['img_url'] ?? '';

    $specsList = array_filter([
        $brand !== '' ? 'Brand: ' . ucwords($brand) : '',
        $wattage !== '' ? 'Wattage: ' . str_replace('watt', ' Watt', $wattage) : '',
        $modular !== '' ? 'Modular: ' . ucwords($modular) : '',
        $pcieCount !== '' ? 'PCIe Connector (6+2): ' . $pcieCount : '',
        $sataCount !== '' ? 'SATA Connector: ' . $sataCount : '',
        $peripheralCount !== '' ? 'Peripheral (4-pin): ' . $peripheralCount : '',
        'Price: ' . $currentPrice,
        'MRP: ' . $mrpPrice,
    ]);

    $products[] = [
        'id' => $nextId++,
        'name' => $name,
        'img' => resolvePsuImage($item['img'] ?? '', $fallbackImg),
        'fallback_img' => $fallbackImg,
        'current_price' => $currentPrice,
        'numeric_price' => $numericPrice,
        'mrp_price' => $mrpPrice,
        'numeric_mrp' => $numericMrp,
        'brand' => $brand,
        'wattage' => $wattage,
        'modular' => $modular,
        'pcie' => $pcieCount,
        'sata' => $sataCount,
        'peripheral' => $peripheralCount,
        'specs' => implode('|', $specsList),
    ];
}

// Filter Options
$brandOptions = ['Cooler Master', 'Corsair', 'Deepcool', 'MSI'];
$wattageOptions = [
    '350Watt', '400Watt', '450Watt', '480Watt', '500Watt', '530Watt', '550Watt', '580Watt',
    '600Watt', '650Watt', '700Watt', '750Watt', '800Watt', '850Watt', '1000Watt', '1050Watt',
    '1200Watt', '1250Watt', '1300Watt', '1500Watt', '1600Watt', '2000Watt',
];
$modularOptions = ['Fully Modular', 'Non Modular', 'Semi Modular'];
$pcieOptions = ['1', '2', '3', '4', '5', '6', '7', '8', '9', '10', '12', '18'];
$sataOptions = ['2', '3', '4', '5', '6', '7', '8', '9', '10', '12', '16', '20'];
$peripheralOptions = ['1', '2', '3', '4', '5', '6', '7', '8', '9', '10', '11', '12'];
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link rel="icon" type="image/x-icon" href="src/Images/Title Icon/favicon.ico">
  <title>Way of Build — HAVA Builders (PSU)</title>
  <link rel="stylesheet" href="PSU.css?v=2">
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
      <a href="#" class="step-item active"><span>PSU</span><i class="fa-solid fa-chevron-right"></i></a>
      <a href="#" class="step-item stepper-link"><span>Cabinet</span><i class="fa-solid fa-chevron-right"></i></a>
      <a href="#" class="step-item stepper-link"><span>Cabinet Fans</span></a>
    </nav>

    <form id="filterForm">
      <!-- Search Bar -->
      <div class="search" role="search">
        <input type="search" id="searchInput" name="search" placeholder="Search Power Supplies (PSU)…" aria-label="Search PSUs">
        <button type="submit" aria-label="Search">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.6-3.6"/></svg>
        </button>
      </div>

      <div class="page-layout">
        <!-- Filters Options -->
        <aside class="sidebar-filters">
          <div class="filter-box-header">
            <h3>Filter PSUs</h3>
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

          <!-- 2. Wattage Filters -->
          <div class="filter-group-block">
            <div class="brand-header-row">
              <h4 class="brand-heading"><i class="fa-solid fa-bolt icon-bolt"></i> Wattage</h4>
            </div>
            <div class="checkbox-list">
              <?php foreach ($wattageOptions as $opt): ?>
                <label class="custom-checkbox">
                  <input type="checkbox" name="wattage_filter[]" value="<?= htmlspecialchars($opt, ENT_QUOTES, 'UTF-8') ?>">
                  <span class="checkmark"></span>
                  <span class="label-text"><?= htmlspecialchars($opt, ENT_QUOTES, 'UTF-8') ?></span>
                </label>
              <?php endforeach; ?>
            </div>
          </div>

          <!-- 3. Modular Filters -->
          <div class="filter-group-block">
            <div class="brand-header-row">
              <h4 class="brand-heading"><i class="fa-solid fa-sliders icon-chipset"></i> Modular</h4>
            </div>
            <div class="checkbox-list">
              <?php foreach ($modularOptions as $opt): ?>
                <label class="custom-checkbox">
                  <input type="checkbox" name="modular_filter[]" value="<?= htmlspecialchars($opt, ENT_QUOTES, 'UTF-8') ?>">
                  <span class="checkmark"></span>
                  <span class="label-text"><?= htmlspecialchars($opt, ENT_QUOTES, 'UTF-8') ?></span>
                </label>
              <?php endforeach; ?>
            </div>
          </div>

          <!-- 4. PCIe Connector (6+2) Filters -->
          <div class="filter-group-block">
            <div class="brand-header-row">
              <h4 class="brand-heading"><i class="fa-solid fa-plug icon-memory"></i> PCIe Connector (6+2)</h4>
            </div>
            <div class="checkbox-list">
              <?php foreach ($pcieOptions as $opt): ?>
                <label class="custom-checkbox">
                  <input type="checkbox" name="pcie_filter[]" value="<?= htmlspecialchars($opt, ENT_QUOTES, 'UTF-8') ?>">
                  <span class="checkmark"></span>
                  <span class="label-text"><?= htmlspecialchars($opt, ENT_QUOTES, 'UTF-8') ?></span>
                </label>
              <?php endforeach; ?>
            </div>
          </div>

          <!-- 5. SATA Connector Filters -->
          <div class="filter-group-block">
            <div class="brand-header-row">
              <h4 class="brand-heading"><i class="fa-solid fa-hard-drive icon-brand"></i> SATA Connector</h4>
            </div>
            <div class="checkbox-list">
              <?php foreach ($sataOptions as $opt): ?>
                <label class="custom-checkbox">
                  <input type="checkbox" name="sata_filter[]" value="<?= htmlspecialchars($opt, ENT_QUOTES, 'UTF-8') ?>">
                  <span class="checkmark"></span>
                  <span class="label-text"><?= htmlspecialchars($opt, ENT_QUOTES, 'UTF-8') ?></span>
                </label>
              <?php endforeach; ?>
            </div>
          </div>

          <!-- 6. Peripheral (4-pin) Filters -->
          <div class="filter-group-block">
            <div class="brand-header-row">
              <h4 class="brand-heading"><i class="fa-solid fa-ethernet icon-chipset"></i> Peripheral (4-pin)</h4>
            </div>
            <div class="checkbox-list">
              <?php foreach ($peripheralOptions as $opt): ?>
                <label class="custom-checkbox">
                  <input type="checkbox" name="peripheral_filter[]" value="<?= htmlspecialchars($opt, ENT_QUOTES, 'UTF-8') ?>">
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
              <?php foreach ($products as $psu): ?>
                <?php
                  $id = (int)$psu['id'];
                  $name = htmlspecialchars($psu['name'], ENT_QUOTES, 'UTF-8');
                  $img = htmlspecialchars($psu['img'], ENT_QUOTES, 'UTF-8');
                  $fallbackImg = htmlspecialchars($psu['fallback_img'], ENT_QUOTES, 'UTF-8');
                  $currentPrice = htmlspecialchars($psu['current_price'], ENT_QUOTES, 'UTF-8');
                  $numericPrice = (int)$psu['numeric_price'];
                  $mrpPrice = htmlspecialchars($psu['mrp_price'], ENT_QUOTES, 'UTF-8');
                  $numericMrp = (int)$psu['numeric_mrp'];
                  $brand = htmlspecialchars($psu['brand'], ENT_QUOTES, 'UTF-8');
                  $wattage = htmlspecialchars($psu['wattage'], ENT_QUOTES, 'UTF-8');
                  $modular = htmlspecialchars($psu['modular'], ENT_QUOTES, 'UTF-8');
                  $pcie = htmlspecialchars($psu['pcie'], ENT_QUOTES, 'UTF-8');
                  $sata = htmlspecialchars($psu['sata'], ENT_QUOTES, 'UTF-8');
                  $peripheral = htmlspecialchars($psu['peripheral'], ENT_QUOTES, 'UTF-8');
                  $specs = htmlspecialchars($psu['specs'], ENT_QUOTES, 'UTF-8');
                ?>
                <article
                  class="build-card"
                  data-id="<?= $id ?>"
                  data-title="<?= $name ?>"
                  data-brand="<?= $brand ?>"
                  data-wattage="<?= $wattage ?>"
                  data-modular="<?= $modular ?>"
                  data-pcie="<?= $pcie ?>"
                  data-sata="<?= $sata ?>"
                  data-peripheral="<?= $peripheral ?>"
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
                          <span class="psu_mrp"><?= $mrpPrice ?></span>
                        <?php endif; ?>
                      </div>
                      <button type="button" class="select-btn">Select</button>
                    </div>
                  </div>
                </article>
              <?php endforeach; ?>
            <?php else: ?>
              <p class="no-results-msg" style="display: block;">No PSUs found. Make sure psu_products.json or the pc_builder database is available.</p>
            <?php endif; ?>

            <p id="noResultsMsg" class="no-results-msg" style="display: none;">
              No power supplies match your selected filters.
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
      <!-- Replace your existing #btnNext button with this -->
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

  <script src="PSU.js?v=2"></script>
  <script src="build_tracker.js?v=2"></script>
</body>
</html>