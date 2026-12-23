<?php
mysqli_report(MYSQLI_REPORT_OFF);

$host = "localhost";
$username = "root";
$password = "1ji4sqxwvD.";
$dbname = "pc_builder";

function normalizeName(string $name): string {
    return strtolower(trim(preg_replace('/\s+/', ' ', $name)));
}

function normalizeMemSize(string $size): string {
    $cleaned = strtoupper(preg_replace('/\s+/', '', trim($size)));
    return ($cleaned === 'NOTSPECIFIED' || $cleaned === 'N/A') ? '' : $cleaned;
}

function detectGpuBrand(string $name): string {
    if (preg_match('/\b(asus|rog|tuf|proart)\b/i', $name)) {
        return 'asus';
    }
    if (stripos($name, 'asrock') !== false) {
        return 'asrock';
    }
    if (preg_match('/\b(gigabyte|aorus)\b/i', $name)) {
        return 'gigabyte';
    }
    if (stripos($name, 'msi') !== false) {
        return 'msi';
    }
    return '';
}

function detectGpuChipset(string $name): string {
    if (preg_match('/\b(radeon|rx\s*\d|r9700)\b/i', $name)) {
        return 'AMD RADEON';
    }
    if (preg_match('/\b(geforce|rtx|gtx|gt\s*\d|n210)\b/i', $name)) {
        return 'NVIDIA GEFORCE';
    }
    if (preg_match('/\bintel\s*arc\b|\barc\s*[ab]\d/i', $name)) {
        return 'INTEL ARC';
    }
    return '';
}

function detectGpuMemSize(string $name): string {
    if (preg_match('/\b(\d+)\s*GB\b/i', $name, $m)) {
        return $m[1] . 'GB';
    }
    return '';
}

function detectGpuMemType(string $name): string {
    if (preg_match('/\b(GDDR7|GDDR6X|GDDR6|GDDR5|DDR5|DDR4|DDR3)\b/i', $name, $m)) {
        return strtoupper($m[1]);
    }
    return '';
}

function resolveGpuImage(string $dbImg, string $fallbackUrl = ''): string {
    $filename = basename(str_replace('\\', '/', $dbImg));
    $localPath = 'src/Images/GPU/' . $filename;
    if ($filename !== '' && file_exists(__DIR__ . '/' . $localPath)) {
        return $localPath;
    }
    if ($fallbackUrl !== '') {
        return $fallbackUrl;
    }
    return $localPath;
}

// 1. Load gpu_products.json (latest prices, MRP, remote image fallback, and extra items)
$jsonMap = [];
$jsonItems = [];
$jsonPath = __DIR__ . '/gpu_products.json';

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
    $sql = "SELECT * FROM gpu_products ORDER BY id ASC";
    $result = $conn->query($sql);

    if ($result && $result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $normKey = normalizeName($row['gpu_name']);
            $seenNames[$normKey] = true;
            $jsonMatch = $jsonMap[$normKey] ?? null;

            $currentPrice = $jsonMatch['current_price'] ?? $row['gpu_current_price'];
            $numericPrice = isset($jsonMatch['numeric_current_price'])
                ? (int)$jsonMatch['numeric_current_price']
                : (int)$row['gpu_numeric_current_price'];
            $mrpPrice = $jsonMatch['mrp_price'] ?? $row['gpu_mrp_price'];
            $numericMrp = isset($jsonMatch['numeric_mrp_price'])
                ? (int)$jsonMatch['numeric_mrp_price']
                : (int)$row['gpu_numeric_mrp_price'];
            $fallbackImg = $jsonMatch['img_url'] ?? '';

            $pcieFormatted = ($row['gpu_pcie_express'] !== '' && $row['gpu_pcie_express'] !== null)
                ? number_format((float)$row['gpu_pcie_express'], 1)
                : '';

            $memSizeNorm = normalizeMemSize((string)$row['gpu_memory_size']);
            $memTypeRaw = strtoupper(trim((string)$row['gpu_memory_type']));
            $memTypeNorm = ($memTypeRaw === 'NOT SPECIFIED' || $memTypeRaw === 'N/A') ? '' : $memTypeRaw;

            $specsList = [
                'Brand: ' . $row['gpu_brand'],
                'Chipset: ' . $row['gpu_chipset'],
                'GPU: ' . $row['gpu_gpu'],
                'Engine Clock: ' . $row['gpu_engine_clock'],
                'PCIe Express: ' . $pcieFormatted,
                'Memory Clock: ' . $row['gpu_memory_clock'],
                'Memory Size: ' . $row['gpu_memory_size'],
                'Memory Interface: ' . $row['gpu_memory_interface'],
                'Memory Type: ' . $row['gpu_memory_type'],
                'OpenGL: ' . $row['gpu_opengl'],
                'Ports: ' . $row['gpu_ports'],
                'DirectX: ' . $row['gpu_directx'],
                'Resolution: ' . $row['gpu_resolution'],
                'Cooler: ' . $row['gpu_cooler'],
                'Max Display Support: ' . $row['gpu_max_display_support'],
                'Recommended PSU: ' . $row['gpu_recommended_psu'],
                'Power Connectors: ' . $row['gpu_power_connectors'],
                'Warranty: ' . $row['gpu_warranty'],
            ];

            $products[] = [
                'id' => (int)$row['id'],
                'name' => $row['gpu_name'],
                'img' => resolveGpuImage($row['gpu_img'], $fallbackImg),
                'fallback_img' => $fallbackImg,
                'current_price' => $currentPrice,
                'numeric_price' => $numericPrice,
                'mrp_price' => $mrpPrice,
                'numeric_mrp' => $numericMrp,
                'brand' => strtolower(trim((string)$row['gpu_brand'])),
                'chipset' => strtolower(trim((string)$row['gpu_chipset'])),
                'pcie' => $pcieFormatted,
                'memsize' => $memSizeNorm,
                'memtype' => $memTypeNorm,
                'specs' => implode('|', $specsList),
            ];
        }
    }
    $conn->close();
}

// 3. Add any items present only in gpu_products.json (or all of them if MySQL is empty/offline)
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

    $brand = detectGpuBrand($name);
    $chipset = detectGpuChipset($name);
    $memSize = detectGpuMemSize($name);
    $memType = detectGpuMemType($name);
    $currentPrice = $item['current_price'] ?? '₹0';
    $numericPrice = (int)($item['numeric_current_price'] ?? 0);
    $mrpPrice = $item['mrp_price'] ?? $currentPrice;
    $numericMrp = (int)($item['numeric_mrp_price'] ?? $numericPrice);
    $fallbackImg = $item['img_url'] ?? '';

    $specsList = array_filter([
        $brand !== '' ? 'Brand: ' . strtoupper($brand) : '',
        $chipset !== '' ? 'Chipset: ' . $chipset : '',
        $memSize !== '' ? 'Memory Size: ' . $memSize : '',
        $memType !== '' ? 'Memory Type: ' . $memType : '',
        'Price: ' . $currentPrice,
        'MRP: ' . $mrpPrice,
    ]);

    $products[] = [
        'id' => isset($item['id']) && empty($products) ? (int)$item['id'] : $nextId++,
        'name' => $name,
        'img' => resolveGpuImage($item['img'] ?? '', $fallbackImg),
        'fallback_img' => $fallbackImg,
        'current_price' => $currentPrice,
        'numeric_price' => $numericPrice,
        'mrp_price' => $mrpPrice,
        'numeric_mrp' => $numericMrp,
        'brand' => $brand,
        'chipset' => strtolower($chipset),
        'pcie' => '',
        'memsize' => $memSize,
        'memtype' => $memType,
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
  <title>Way of Build — HAVA Builders (GPU)</title>
  <link rel="stylesheet" href="GPU.css?v=2">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
</head>

<body>
  <main class="builder-container">

    <!-- Stepper Bar -->
    <nav class="stepper-bar" aria-label="Build Steps">
      <a href="#" class="step-item stepper-link"><span>CPU</span><i class="fa-solid fa-chevron-right"></i></a>
      <a href="#" class="step-item active"><span>GPU</span><i class="fa-solid fa-chevron-right"></i></a>
      <a href="#" class="step-item stepper-link"><span>Motherboard</span><i class="fa-solid fa-chevron-right"></i></a>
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
        <input type="search" id="searchInput" name="search" placeholder="Search Graphics Cards…" aria-label="Search GPUs">
        <button type="submit" aria-label="Search">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.6-3.6"/></svg>
        </button>
      </div>

      <div class="page-layout">
        <!-- Filters Options -->
        <aside class="sidebar-filters">
          <div class="filter-box-header">
            <h3>Filter GPUs</h3>
            <button type="button" id="clearFiltersBtn" class="clear-filters-btn">Clear All</button>
          </div>

          <!-- 1. Brand Filters -->
          <div class="filter-group-block">
            <div class="brand-header-row">
              <h4 class="brand-heading"><i class="fa-solid fa-tags icon-brand"></i> Brand</h4>
            </div>
            <div class="checkbox-list">
              <label class="custom-checkbox">
                <input type="checkbox" name="brand_filter[]" value="ASUS">
                <span class="checkmark"></span>
                <span class="label-text">ASUS</span>
              </label>
              <label class="custom-checkbox">
                <input type="checkbox" name="brand_filter[]" value="ASRock">
                <span class="checkmark"></span>
                <span class="label-text">ASRock</span>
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

          <!-- 2. Chipset Filters -->
          <div class="filter-group-block">
            <div class="brand-header-row">
              <h4 class="brand-heading"><i class="fa-solid fa-microchip icon-chipset"></i> Chipset</h4>
            </div>
            <div class="checkbox-list">
              <label class="custom-checkbox">
                <input type="checkbox" name="chipset_filter[]" value="AMD Radeon">
                <span class="checkmark"></span>
                <span class="label-text">AMD Radeon</span>
              </label>
              <label class="custom-checkbox">
                <input type="checkbox" name="chipset_filter[]" value="NVIDIA GEFORCE">
                <span class="checkmark"></span>
                <span class="label-text">NVIDIA GEFORCE</span>
              </label>
            </div>
          </div>

          <!-- 3. PCIe Express Filters -->
          <div class="filter-group-block">
            <div class="brand-header-row">
              <h4 class="brand-heading"><i class="fa-solid fa-bolt icon-bolt"></i> PCIe Express</h4>
            </div>
            <div class="checkbox-list">
              <label class="custom-checkbox">
                <input type="checkbox" name="pcie_filter[]" value="2.0">
                <span class="checkmark"></span>
                <span class="label-text">2.0</span>
              </label>
              <label class="custom-checkbox">
                <input type="checkbox" name="pcie_filter[]" value="3.0">
                <span class="checkmark"></span>
                <span class="label-text">3.0</span>
              </label>
              <label class="custom-checkbox">
                <input type="checkbox" name="pcie_filter[]" value="4.0">
                <span class="checkmark"></span>
                <span class="label-text">4.0</span>
              </label>
              <label class="custom-checkbox">
                <input type="checkbox" name="pcie_filter[]" value="5.0">
                <span class="checkmark"></span>
                <span class="label-text">5.0</span>
              </label>
            </div>
          </div>

          <!-- 4. Memory Size Filters -->
          <div class="filter-group-block">
            <div class="brand-header-row">
              <h4 class="brand-heading"><i class="fa-solid fa-sd-card icon-memory"></i> Memory Size</h4>
            </div>
            <div class="checkbox-list">
              <?php
                $sizes = ['2GB', '4GB', '6GB', '8GB', '12GB', '16GB', '20GB', '24GB', '32GB'];
                foreach ($sizes as $size) {
                  echo '<label class="custom-checkbox">';
                  echo '<input type="checkbox" name="memsize_filter[]" value="' . $size . '">';
                  echo '<span class="checkmark"></span>';
                  echo '<span class="label-text">' . $size . '</span>';
                  echo '</label>';
                }
              ?>
            </div>
          </div>

          <!-- 5. Memory Type Filters -->
          <div class="filter-group-block">
            <div class="brand-header-row">
              <h4 class="brand-heading"><i class="fa-solid fa-memory icon-brand"></i> Memory Type</h4>
            </div>
            <div class="checkbox-list">
              <label class="custom-checkbox">
                <input type="checkbox" name="memtype_filter[]" value="GDDR5">
                <span class="checkmark"></span>
                <span class="label-text">GDDR5</span>
              </label>
              <label class="custom-checkbox">
                <input type="checkbox" name="memtype_filter[]" value="GDDR6">
                <span class="checkmark"></span>
                <span class="label-text">GDDR6</span>
              </label>
              <label class="custom-checkbox">
                <input type="checkbox" name="memtype_filter[]" value="GDDR6X">
                <span class="checkmark"></span>
                <span class="label-text">GDDR6X</span>
              </label>
              <label class="custom-checkbox">
                <input type="checkbox" name="memtype_filter[]" value="GDDR7">
                <span class="checkmark"></span>
                <span class="label-text">GDDR7</span>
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
              <?php foreach ($products as $gpu): ?>
                <?php
                  $id = (int)$gpu['id'];
                  $name = htmlspecialchars($gpu['name'], ENT_QUOTES, 'UTF-8');
                  $img = htmlspecialchars($gpu['img'], ENT_QUOTES, 'UTF-8');
                  $fallbackImg = htmlspecialchars($gpu['fallback_img'], ENT_QUOTES, 'UTF-8');
                  $currentPrice = htmlspecialchars($gpu['current_price'], ENT_QUOTES, 'UTF-8');
                  $numericPrice = (int)$gpu['numeric_price'];
                  $mrpPrice = htmlspecialchars($gpu['mrp_price'], ENT_QUOTES, 'UTF-8');
                  $numericMrp = (int)$gpu['numeric_mrp'];
                  $brand = htmlspecialchars($gpu['brand'], ENT_QUOTES, 'UTF-8');
                  $chipset = htmlspecialchars($gpu['chipset'], ENT_QUOTES, 'UTF-8');
                  $pcie = htmlspecialchars($gpu['pcie'], ENT_QUOTES, 'UTF-8');
                  $memsize = htmlspecialchars($gpu['memsize'], ENT_QUOTES, 'UTF-8');
                  $memtype = htmlspecialchars($gpu['memtype'], ENT_QUOTES, 'UTF-8');
                  $specs = htmlspecialchars($gpu['specs'], ENT_QUOTES, 'UTF-8');
                ?>
                <article
                  class="build-card"
                  data-id="<?= $id ?>"
                  data-title="<?= $name ?>"
                  data-brand="<?= $brand ?>"
                  data-chipset="<?= $chipset ?>"
                  data-pcie="<?= $pcie ?>"
                  data-memsize="<?= $memsize ?>"
                  data-memtype="<?= $memtype ?>"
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
                          <span class="gpu_mrp"><?= $mrpPrice ?></span>
                        <?php endif; ?>
                      </div>
                      <button type="button" class="select-btn">Select</button>
                    </div>
                  </div>
                </article>
              <?php endforeach; ?>
            <?php else: ?>
              <p class="no-results-msg" style="display: block;">No GPUs found. Make sure gpu_products.json or the pc_builder database is available.</p>
            <?php endif; ?>

            <p id="noResultsMsg" class="no-results-msg" style="display: none;">
              No graphics cards match your selected filters.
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
        <button type="button" class="nav-btn skip-btn" id="btnSkip">
          Skip <i class="fa-solid fa-forward"></i>
        </button>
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

  <script src="GPU.js?v=2"></script>
  <script src="build_tracker.js?v=2"></script>
</body>
</html>