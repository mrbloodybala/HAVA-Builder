<?php
mysqli_report(MYSQLI_REPORT_OFF);

$host = "localhost";
$username = "root";
$password = "1ji4sqxwvD.";
$dbname = "pc_builder";

function normalizeName(string $name): string {
    return strtolower(trim(preg_replace('/\s+/', ' ', $name)));
}

function detectBrand(string $name): string {
    if (stripos($name, 'amd') !== false || stripos($name, 'ryzen') !== false || stripos($name, 'athlon') !== false) {
        return 'amd';
    }
    if (stripos($name, 'intel') !== false || stripos($name, 'core') !== false || stripos($name, 'pentium') !== false) {
        return 'intel';
    }
    return '';
}

function detectPtype(string $name): string {
    $patterns = [
        'Threadripper', 'Ryzen 9', 'Ryzen 7', 'Ryzen 5', 'Ryzen 3', 'Athlon',
        'Core Ultra 9', 'Core Ultra 7', 'Core Ultra 5',
        'Core i9', 'Core i7', 'Core i5', 'Core i3', 'Pentium'
    ];
    foreach ($patterns as $pattern) {
        if (stripos($name, $pattern) !== false) {
            return $pattern;
        }
    }
    if (preg_match('/\bA[4-9]\b|\bA1[0-2]\b/i', $name)) {
        return 'A-Series';
    }
    return '';
}

function resolveCpuImage(string $dbImg, string $fallbackUrl = ''): string {
    $filename = basename(str_replace('\\', '/', $dbImg));
    $localPath = 'src/Images/CPU/' . $filename;
    if ($filename !== '' && file_exists(__DIR__ . '/' . $localPath)) {
        return $localPath;
    }
    if ($fallbackUrl !== '') {
        return $fallbackUrl;
    }
    return $localPath;
}

// 1. Load cpu_products.json (used for latest prices, remote image fallback, and extra items)
$jsonMap = [];
$jsonItems = [];
$jsonPath = __DIR__ . '/cpu_products.json';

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
    $sql = "SELECT * FROM cpu_products ORDER BY id ASC";
    $result = $conn->query($sql);

    if ($result && $result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $normKey = normalizeName($row['cpu_name']);
            $seenNames[$normKey] = true;
            $jsonMatch = $jsonMap[$normKey] ?? null;

            $currentPrice = $jsonMatch['current_price'] ?? $row['cpu_current_price'];
            $numericPrice = isset($jsonMatch['numeric_current_price'])
                ? (int)$jsonMatch['numeric_current_price']
                : (int)$row['cpu_numeric_current_price'];
            $mrpPrice = $jsonMatch['mrp_price'] ?? $row['cpu_mrp_price'];
            $numericMrp = isset($jsonMatch['numeric_mrp_price'])
                ? (int)$jsonMatch['numeric_mrp_price']
                : (int)$row['cpu_numeric_mrp_price'];
            $fallbackImg = $jsonMatch['img_url'] ?? '';

            $specsList = [
                'Brand: ' . $row['cpu_brand'],
                'Processor: ' . $row['cpu_cpu'],
                'Series: ' . $row['cpu_series'],
                'Socket: ' . $row['cpu_socket'],
                'Cores: ' . $row['cpu_cores'],
                'Threads: ' . $row['cpu_threads'],
                'Base Speed: ' . $row['cpu_speed'],
                'Turbo Speed: ' . $row['cpu_speed_turbo'],
                'Memory Type: ' . $row['cpu_memory_type'],
                'Max Memory: ' . $row['cpu_max_memory_support'],
                'Integrated Graphics: ' . $row['cpu_integrated_graphics'],
                'Included Cooler: ' . $row['cpu_included_cpu_cooler'],
                'Unlocked: ' . $row['cpu_unlocked'],
                'TDP: ' . $row['cpu_tdp'],
                'Warranty: ' . $row['cpu_warranty'],
            ];

            $products[] = [
                'id' => (int)$row['id'],
                'name' => $row['cpu_name'],
                'img' => resolveCpuImage($row['cpu_img'], $fallbackImg),
                'fallback_img' => $fallbackImg,
                'current_price' => $currentPrice,
                'numeric_price' => $numericPrice,
                'mrp_price' => $mrpPrice,
                'numeric_mrp' => $numericMrp,
                'brand' => strtolower($row['cpu_brand']),
                'ptype' => $row['cpu_cpu'],
                'specs' => implode('|', $specsList),
            ];
        }
    }
    $conn->close();
}

// 3. Add any items present only in cpu_products.json (or all of them if MySQL is empty/offline)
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

    $brand = detectBrand($name);
    $ptype = detectPtype($name);
    $currentPrice = $item['current_price'] ?? '₹0';
    $numericPrice = (int)($item['numeric_current_price'] ?? 0);
    $mrpPrice = $item['mrp_price'] ?? $currentPrice;
    $numericMrp = (int)($item['numeric_mrp_price'] ?? $numericPrice);
    $fallbackImg = $item['img_url'] ?? '';

    $specsList = array_filter([
        $brand !== '' ? 'Brand: ' . strtoupper($brand) : '',
        $ptype !== '' ? 'Processor: ' . $ptype : '',
        'Price: ' . $currentPrice,
        'MRP: ' . $mrpPrice,
    ]);

    $products[] = [
        'id' => isset($item['id']) && empty($products) ? (int)$item['id'] : $nextId++,
        'name' => $name,
        'img' => resolveCpuImage($item['img'] ?? '', $fallbackImg),
        'fallback_img' => $fallbackImg,
        'current_price' => $currentPrice,
        'numeric_price' => $numericPrice,
        'mrp_price' => $mrpPrice,
        'numeric_mrp' => $numericMrp,
        'brand' => $brand,
        'ptype' => $ptype,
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
  <title>Way of Build — HAVA Builders</title>
  <link rel="stylesheet" href="CPU.css">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
</head>

<body>

  <main class="builder-container">
    <!-- Stepper Bar -->
    <nav class="stepper-bar" aria-label="Build Steps">
      <a href="#" class="step-item active"><span>CPU</span><i class="fa-solid fa-chevron-right"></i></a>
      <a href="#" class="step-item stepper-link"><span>GPU</span><i class="fa-solid fa-chevron-right"></i></a>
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
        <input type="search" id="searchInput" name="search" placeholder="Search CPUs…" aria-label="Search builds">
        <button type="submit" aria-label="Search">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.6-3.6"/></svg>
        </button>
      </div>

      <!-- Filter Options -->
      <div class="page-layout">
        <aside class="sidebar-filters">
          <div class="filter-box-header">
            <h3>Filter Processors</h3>
            <button type="button" id="clearFiltersBtn" class="clear-filters-btn">Clear All</button>
          </div>
          <!-- AMD Filters -->
          <div class="filter-group-block">
            <div class="brand-header-row">
              <h4 class="brand-heading amd-title"><i class="fa-solid fa-microchip"></i> AMD</h4>
              <label class="custom-checkbox brand-toggle">
                <input type="checkbox" name="brand_filter[]" value="amd" id="brandAmdCheckbox">
                <span class="checkmark"></span>
                <span class="label-text">All AMD</span>
              </label>
            </div>
            <div class="checkbox-list">
              <label class="custom-checkbox">
                <input type="checkbox" name="ptype_filter[]" data-brand="amd" value="Athlon">
                <span class="checkmark"></span>
                <span class="label-text">Athlon</span>
              </label>
              <label class="custom-checkbox">
                <input type="checkbox" name="ptype_filter[]" data-brand="amd" value="A-Series">
                <span class="checkmark"></span>
                <span class="label-text">A Series</span>
              </label>
              <label class="custom-checkbox">
                <input type="checkbox" name="ptype_filter[]" data-brand="amd" value="Ryzen 3">
                <span class="checkmark"></span>
                <span class="label-text">Ryzen 3</span>
              </label>
              <label class="custom-checkbox">
                <input type="checkbox" name="ptype_filter[]" data-brand="amd" value="Ryzen 5">
                <span class="checkmark"></span>
                <span class="label-text">Ryzen 5</span>
              </label>
              <label class="custom-checkbox">
                <input type="checkbox" name="ptype_filter[]" data-brand="amd" value="Ryzen 7">
                <span class="checkmark"></span>
                <span class="label-text">Ryzen 7</span>
              </label>
              <label class="custom-checkbox">
                <input type="checkbox" name="ptype_filter[]" data-brand="amd" value="Ryzen 9">
                <span class="checkmark"></span>
                <span class="label-text">Ryzen 9</span>
              </label>
              <label class="custom-checkbox">
                <input type="checkbox" name="ptype_filter[]" data-brand="amd" value="Threadripper">
                <span class="checkmark"></span>
                <span class="label-text">Threadripper</span>
              </label>
            </div>
          </div>
          <!-- Intel Filters -->
          <div class="filter-group-block">
            <div class="brand-header-row">
              <h4 class="brand-heading intel-title"><i class="fa-solid fa-microchip"></i> Intel</h4>
              <label class="custom-checkbox brand-toggle">
                <input type="checkbox" name="brand_filter[]" value="intel" id="brandIntelCheckbox">
                <span class="checkmark"></span>
                <span class="label-text">All Intel</span>
              </label>
            </div>
            <div class="checkbox-list">
              <label class="custom-checkbox">
                <input type="checkbox" name="ptype_filter[]" data-brand="intel" value="Pentium">
                <span class="checkmark"></span>
                <span class="label-text">Pentium</span>
              </label>
              <label class="custom-checkbox">
                <input type="checkbox" name="ptype_filter[]" data-brand="intel" value="Core i3">
                <span class="checkmark"></span>
                <span class="label-text">Core i3</span>
              </label>
              <label class="custom-checkbox">
                <input type="checkbox" name="ptype_filter[]" data-brand="intel" value="Core i5">
                <span class="checkmark"></span>
                <span class="label-text">Core i5</span>
              </label>
              <label class="custom-checkbox">
                <input type="checkbox" name="ptype_filter[]" data-brand="intel" value="Core i7">
                <span class="checkmark"></span>
                <span class="label-text">Core i7</span>
              </label>
              <label class="custom-checkbox">
                <input type="checkbox" name="ptype_filter[]" data-brand="intel" value="Core i9">
                <span class="checkmark"></span>
                <span class="label-text">Core i9</span>
              </label>
              <label class="custom-checkbox">
                <input type="checkbox" name="ptype_filter[]" data-brand="intel" value="Core Ultra 5">
                <span class="checkmark"></span>
                <span class="label-text">Core Ultra 5</span>
              </label>
              <label class="custom-checkbox">
                <input type="checkbox" name="ptype_filter[]" data-brand="intel" value="Core Ultra 7">
                <span class="checkmark"></span>
                <span class="label-text">Core Ultra 7</span>
              </label>
              <label class="custom-checkbox">
                <input type="checkbox" name="ptype_filter[]" data-brand="intel" value="Core Ultra 9">
                <span class="checkmark"></span>
                <span class="label-text">Core Ultra 9</span>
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
              <?php foreach ($products as $cpu): ?>
                <?php
                  $id = (int)$cpu['id'];
                  $name = htmlspecialchars($cpu['name'], ENT_QUOTES, 'UTF-8');
                  $img = htmlspecialchars($cpu['img'], ENT_QUOTES, 'UTF-8');
                  $fallbackImg = htmlspecialchars($cpu['fallback_img'], ENT_QUOTES, 'UTF-8');
                  $currentPrice = htmlspecialchars($cpu['current_price'], ENT_QUOTES, 'UTF-8');
                  $numericPrice = (int)$cpu['numeric_price'];
                  $mrpPrice = htmlspecialchars($cpu['mrp_price'], ENT_QUOTES, 'UTF-8');
                  $numericMrp = (int)$cpu['numeric_mrp'];
                  $brand = htmlspecialchars($cpu['brand'], ENT_QUOTES, 'UTF-8');
                  $ptype = htmlspecialchars($cpu['ptype'], ENT_QUOTES, 'UTF-8');
                  $specs = htmlspecialchars($cpu['specs'], ENT_QUOTES, 'UTF-8');
                ?>
                <article
                  class="build-card"
                  data-id="<?= $id ?>"
                  data-title="<?= $name ?>"
                  data-brand="<?= $brand ?>"
                  data-ptype="<?= $ptype ?>"
                  data-price="<?= $currentPrice ?>"
                  data-numeric-price="<?= $numericPrice ?>"
                  data-img="<?= $img ?>"
                  data-specs="<?= $specs ?>"
                >
                  <div class="card-thumb">
                    <img
                      src="<?= $img ?>"
                      alt="<?= $name ?>"
                      loading="lazy"
                      <?php if ($fallbackImg !== ''): ?>
                        onerror="this.onerror=null;this.src='<?= $fallbackImg ?>';"
                      <?php endif; ?>
                    >
                  </div>
                  <div class="card-info">
                    <h3><?= $name ?></h3>
                    <div class="card-price-action">
                      <div class="price-stack">
                        <span class="cpu_price"><?= $currentPrice ?></span>
                        <?php if ($numericMrp > $numericPrice): ?>
                          <span class="cpu_mrp"><?= $mrpPrice ?></span>
                        <?php endif; ?>
                      </div>
                      <button type="button" class="select-btn">Select</button>
                    </div>
                  </div>
                </article>
              <?php endforeach; ?>
            <?php else: ?>
              <p class="no-results-msg" style="display: block;">No CPUs found. Make sure cpu_products.json or the pc_builder database is available.</p>
            <?php endif; ?>

            <p id="noResultsMsg" class="no-results-msg" style="display: none;">
              No processors match your selected filters.
            </p>
          </div>
        </section>
      </div>
    </form>

    <!-- Bottom Footer Bar -->
    <footer class="builder-actions-footer">
      <button type="button" class="nav-btn back-btn" id="btnBack">
        <i class="fa-solid fa-arrow-left"></i> Exit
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

  <script src="CPU.js"></script>
  <script src="build_tracker.js?v=2"></script>
</body>
</html>