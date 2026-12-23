<?php
mysqli_report(MYSQLI_REPORT_OFF);

$host = "localhost";
$username = "root";
$password = "1ji4sqxwvD.";
$dbname = "pc_builder";

function normalizeName(string $name): string {
    return strtolower(trim(preg_replace('/\s+/', ' ', $name)));
}

function detectCoolerType(string $text, string $defaultType = ''): string {
    if (preg_match('/\b(liquid|aio|all[\s-]*in[\s-]*one|water\s*cool|radiator|masterliquid|liquid\s*freezer|hydro\s*series|nautilus|titan\s*rx|mystique|spartacus|maelstrom|castle|captain|lq\d|ls\d{3}|lt\d{3}|le\d{3}|ld\d{3}|lm\d{3}|lp\d{3}|h\d{2,3}i?|240mm|280mm|360mm|420mm)\b/i', $text)) {
        return 'liquid aio cooler';
    }
    if (preg_match('/\b(air\s*cool|tower\s*cool|heatsink|hyper\s*212|hyper\s*410|hyper\s*612|hyper\s*620|hyper\s*t20|masterair|alpine|ak400|ak500|ak620|ak700|ag200|ag300|ag400|ag500|ag620|an400|an600|as500|assassin|gammaxx|freezer\s*\d|a115|stationx)\b/i', $text)) {
        return 'air cooler';
    }
    return $defaultType;
}

function detectCoolerBrand(string $text): string {
    if (stripos($text, 'arctic') !== false) {
        return 'arctic';
    }
    if (preg_match('/\bcooler\s*master\b/i', $text)) {
        return 'cooler master';
    }
    if (stripos($text, 'corsair') !== false) {
        return 'corsair';
    }
    if (preg_match('/\bdeep\s*cool\b/i', $text)) {
        return 'deepcool';
    }
    return '';
}

function detectRadiatorSize(string $radSource, string $name, string $coolerType): string {
    if ($coolerType !== 'liquid aio cooler') {
        return '';
    }
    $valid = ['120', '240', '280', '360', '420'];

    if ($radSource !== '' && preg_match('/\b(120|240|280|360|420)\s*(?:mm)?\b/i', $radSource, $m)) {
        return $m[1] . 'mm';
    }
    if (preg_match('/\b(120|240|280|360|420)\s*mm\b/i', $name, $m)) {
        return $m[1] . 'mm';
    }
    if (preg_match('/(?:ml|pl|lx|le|ld|lm|lp|lq|ws|freezer\s*(?:ii|iii)?\s*)\s*(120|240|280|360|420)\b/i', $name, $m)) {
        return $m[1] . 'mm';
    }
    // Common Corsair / Deepcool AIO model-number mappings
    if (preg_match('/\b(h45|h55|h60|le300|l120|l120t)\b/i', $name)) {
        return '120mm';
    }
    if (preg_match('/\b(h100|h100i|ls520|ls520s|lt520|le500|le520|ld240|lp240|l240|l240t)\b/i', $name)) {
        return '240mm';
    }
    if (preg_match('/\b(h115|h115i)\b/i', $name)) {
        return '280mm';
    }
    if (preg_match('/\b(h150|h150i|ls720|ls720s|lt720|le720|ld360|lp360|lm360|lq360|l360)\b/i', $name)) {
        return '360mm';
    }
    if (preg_match('/\b(h170|h170i)\b/i', $name)) {
        return '420mm';
    }
    foreach ($valid as $sz) {
        if (preg_match('/\b' . $sz . '\b/', $name)) {
            return $sz . 'mm';
        }
    }
    return '';
}

function detectFanSizes(string $fanSource, string $name, string $radSize, string $coolerType): string {
    $tokens = [];

    if ($fanSource !== '' && preg_match_all('/(?<!\d)(90|92|96|100|120|136|140)(?:\s*mm)?(?=\b|\/|,|\s|$)/i', $fanSource, $matches)) {
        foreach ($matches[1] as $val) {
            $tokens[] = $val . 'mm';
        }
    }

    if (empty($tokens)) {
        if ($coolerType === 'air cooler' && preg_match_all('/(?<!\d)(90|92|96|100|120|136|140)\s*mm\b/i', $name, $matches)) {
            foreach ($matches[1] as $val) {
                $tokens[] = $val . 'mm';
            }
        } elseif ($coolerType === 'liquid aio cooler') {
            if (in_array($radSize, ['280mm', '420mm'], true)) {
                $tokens[] = '140mm';
            } elseif (in_array($radSize, ['120mm', '240mm', '360mm'], true)) {
                $tokens[] = '120mm';
            } elseif (preg_match('/\b(120|140)\s*mm\b/i', $name, $m)) {
                $tokens[] = $m[1] . 'mm';
            }
        }
    }

    return implode(',', array_values(array_unique($tokens)));
}

function resolveCoolerImage(string $dbImg, string $coolerType, string $fallbackUrl = ''): string {
    $filename = basename(str_replace('\\', '/', $dbImg));
    if ($filename !== '') {
        $folders = $coolerType === 'liquid aio cooler'
            ? [
                'src/Images/AIO Cooler/',
                'src/Images/LiquidCooler/',
                'src/Images/Liquid Cooler/',
                'src/Images/CPU Cooler/',
                'src/Images/Cooler/',
                'src/Images/Air Cooler/',
                'src/Images/AirCooler/',
            ]
            : [
                'src/Images/Air Cooler/',
                'src/Images/AirCooler/',
                'src/Images/CPU Cooler/',
                'src/Images/Cooler/',
                'src/Images/AIO Cooler/',
                'src/Images/LiquidCooler/',
                'src/Images/Liquid Cooler/',
            ];

        foreach ($folders as $folder) {
            if (file_exists(__DIR__ . '/' . $folder . $filename)) {
                return $folder . $filename;
            }
        }
    }
    if ($fallbackUrl !== '') {
        return $fallbackUrl;
    }
    $defaultFolder = $coolerType === 'liquid aio cooler' ? 'src/Images/AIO Cooler/' : 'src/Images/Air Cooler/';
    return $filename !== '' ? ($defaultFolder . $filename) : '';
}

// 1. Load JSON files (latest prices, MRP, remote image fallback, and extra items)
$jsonSources = [
    ['file' => 'aircooler_products.json', 'default_type' => 'air cooler'],
    ['file' => 'aiocooler_products.json', 'default_type' => 'liquid aio cooler'],
    ['file' => 'air_cooler_products.json', 'default_type' => 'air cooler'],
    ['file' => 'liquid_cooler_products.json', 'default_type' => 'liquid aio cooler'],
    ['file' => 'aio_cooler_products.json', 'default_type' => 'liquid aio cooler'],
    ['file' => 'cooler_products.json', 'default_type' => ''],
];

$jsonMap = [];
$jsonItems = [];

foreach ($jsonSources as $src) {
    $path = __DIR__ . '/' . $src['file'];
    if (file_exists($path)) {
        $decoded = json_decode(file_get_contents($path), true);
        if (is_array($decoded)) {
            foreach ($decoded as $item) {
                if (!empty($item['name'])) {
                    $item['_default_type'] = $src['default_type'];
                    $norm = normalizeName($item['name']);
                    if (!isset($jsonMap[$norm])) {
                        $jsonMap[$norm] = $item;
                        $jsonItems[] = $item;
                    }
                }
            }
        }
    }
}

// 2. Load products + specs from MySQL (aircooler_products and liquidcooler_products)
$products = [];
$seenNames = [];

$conn = @new mysqli($host, $username, $password, $dbname);
if ($conn && !$conn->connect_error) {
    $conn->set_charset("utf8mb4");

    // 2a. Air Coolers from aircooler_products
    $airCheck = $conn->query("SHOW TABLES LIKE 'aircooler_products'");
    if ($airCheck && $airCheck->num_rows > 0) {
        $airResult = $conn->query("SELECT * FROM `aircooler_products` ORDER BY id ASC");
        if ($airResult && $airResult->num_rows > 0) {
            while ($row = $airResult->fetch_assoc()) {
                $rawName = (string)($row['aircooler_name'] ?? '');
                if ($rawName === '') {
                    continue;
                }

                $normKey = normalizeName($rawName);
                if (isset($seenNames[$normKey])) {
                    continue;
                }
                $seenNames[$normKey] = true;
                $jsonMatch = $jsonMap[$normKey] ?? null;

                $currentPrice = $jsonMatch['current_price'] ?? ($row['aircooler_current_price'] ?? '₹0');
                $numericPrice = isset($jsonMatch['numeric_current_price'])
                    ? (int)$jsonMatch['numeric_current_price']
                    : (int)($row['aircooler_numeric_current_price'] ?? 0);
                $mrpPrice = $jsonMatch['mrp_price'] ?? ($row['aircooler_mrp_price'] ?? $currentPrice);
                $numericMrp = isset($jsonMatch['numeric_mrp_price'])
                    ? (int)$jsonMatch['numeric_mrp_price']
                    : (int)($row['aircooler_numeric_mrp_price'] ?? $numericPrice);
                $fallbackImg = $jsonMatch['img_url'] ?? '';

                $brandRaw = trim((string)($row['aircooler_brand'] ?? ''));
                $brand = ($brandRaw !== '' && strcasecmp($brandRaw, 'Not Specified') !== 0)
                    ? (detectCoolerBrand($brandRaw) ?: strtolower($brandRaw))
                    : detectCoolerBrand($rawName);

                $fanSource = (string)($row['aircooler_fan_size'] ?? '');
                $fanSize = detectFanSizes($fanSource, $rawName, '', 'air cooler');

                $specsList = [
                    'Type: Air Cooler',
                    'Brand: ' . ($row['aircooler_brand'] ?? ''),
                    'Cooling Type: ' . ($row['aircooler_cooling_type'] ?? ''),
                    'Socket Support: ' . ($row['aircooler_socket_support'] ?? ''),
                    'Supported CPU: ' . ($row['aircooler_supported_cooler_cpu_wise'] ?? ''),
                    'Cooler Height: ' . ($row['aircooler_cooler_height'] ?? ''),
                    'Fan Size: ' . ($row['aircooler_fan_size'] ?? ''),
                    'PWM Controller: ' . ($row['aircooler_pwm_controller'] ?? ''),
                    'Warranty: ' . ($row['aircooler_warranty'] ?? ''),
                    'MRP: ' . $mrpPrice,
                ];

                $products[] = [
                    'id' => count($products) + 1,
                    'name' => $rawName,
                    'img' => resolveCoolerImage((string)($row['aircooler_img'] ?? ''), 'air cooler', $fallbackImg),
                    'fallback_img' => $fallbackImg,
                    'current_price' => $currentPrice,
                    'numeric_price' => $numericPrice,
                    'mrp_price' => $mrpPrice,
                    'numeric_mrp' => $numericMrp,
                    'type' => 'air cooler',
                    'brand' => $brand,
                    'radsize' => '',
                    'fansize' => $fanSize,
                    'specs' => implode('|', $specsList),
                ];
            }
        }
    }

    // 2b. Liquid AIO Coolers from liquidcooler_products
    $liqCheck = $conn->query("SHOW TABLES LIKE 'liquidcooler_products'");
    if ($liqCheck && $liqCheck->num_rows > 0) {
        $liqResult = $conn->query("SELECT * FROM `liquidcooler_products` ORDER BY id ASC");
        if ($liqResult && $liqResult->num_rows > 0) {
            while ($row = $liqResult->fetch_assoc()) {
                $rawName = (string)($row['liquidcooler_name'] ?? '');
                if ($rawName === '') {
                    continue;
                }

                $normKey = normalizeName($rawName);
                if (isset($seenNames[$normKey])) {
                    continue;
                }
                $seenNames[$normKey] = true;
                $jsonMatch = $jsonMap[$normKey] ?? null;

                $currentPrice = $jsonMatch['current_price'] ?? ($row['liquidcooler_current_price'] ?? '₹0');
                $numericPrice = isset($jsonMatch['numeric_current_price'])
                    ? (int)$jsonMatch['numeric_current_price']
                    : (int)($row['liquidcooler_numeric_current_price'] ?? 0);
                $mrpPrice = $jsonMatch['mrp_price'] ?? ($row['liquidcooler_mrp_price'] ?? $currentPrice);
                $numericMrp = isset($jsonMatch['numeric_mrp_price'])
                    ? (int)$jsonMatch['numeric_mrp_price']
                    : (int)($row['liquidcooler_numeric_mrp_price'] ?? $numericPrice);
                $fallbackImg = $jsonMatch['img_url'] ?? '';

                $brandRaw = trim((string)($row['liquidcooler_brand'] ?? ''));
                $brand = ($brandRaw !== '' && strcasecmp($brandRaw, 'Not Specified') !== 0)
                    ? (detectCoolerBrand($brandRaw) ?: strtolower($brandRaw))
                    : detectCoolerBrand($rawName);

                $radSource = (string)($row['liquidcooler_radiator_size'] ?? '');
                $fanSource = (string)($row['liquidcooler_fan_size'] ?? '');

                $radSize = detectRadiatorSize($radSource, $rawName, 'liquid aio cooler');
                $fanSize = detectFanSizes($fanSource, $rawName, $radSize, 'liquid aio cooler');

                $specsList = [
                    'Type: Liquid AIO Cooler',
                    'Brand: ' . ($row['liquidcooler_brand'] ?? ''),
                    'Cooling Type: ' . ($row['liquidcooler_cooling_type'] ?? ''),
                    'Socket Support: ' . ($row['liquidcooler_socket_support'] ?? ''),
                    'Supported CPU: ' . ($row['liquidcooler_supported_cooler_cpu_wise'] ?? ''),
                    'Radiator Size: ' . ($row['liquidcooler_radiator_size'] ?? ''),
                    'Fan Size: ' . ($row['liquidcooler_fan_size'] ?? ''),
                    'PWM Controller: ' . ($row['liquidcooler_pwm_controller'] ?? ''),
                    'Lighting: ' . ($row['liquidcooler_lighting'] ?? ''),
                    'Warranty: ' . ($row['liquidcooler_warranty'] ?? ''),
                    'MRP: ' . $mrpPrice,
                ];

                $products[] = [
                    'id' => count($products) + 1,
                    'name' => $rawName,
                    'img' => resolveCoolerImage((string)($row['liquidcooler_img'] ?? ''), 'liquid aio cooler', $fallbackImg),
                    'fallback_img' => $fallbackImg,
                    'current_price' => $currentPrice,
                    'numeric_price' => $numericPrice,
                    'mrp_price' => $mrpPrice,
                    'numeric_mrp' => $numericMrp,
                    'type' => 'liquid aio cooler',
                    'brand' => $brand,
                    'radsize' => $radSize,
                    'fansize' => $fanSize,
                    'specs' => implode('|', $specsList),
                ];
            }
        }
    }

    $conn->close();
}

// 3. Add any items present only in JSON (or all items if MySQL tables are empty/offline)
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

    $coolerType = !empty($item['type'])
        ? detectCoolerType((string)$item['type'], $item['_default_type'] ?: 'air cooler')
        : ($item['_default_type'] ?: detectCoolerType($name, 'air cooler'));

    $brand = detectCoolerBrand($name);
    $radSize = detectRadiatorSize((string)($item['radiator_size'] ?? ''), $name, $coolerType);
    $fanSize = detectFanSizes((string)($item['fan_size'] ?? ''), $name, $radSize, $coolerType);

    $currentPrice = $item['current_price'] ?? '₹0';
    $numericPrice = (int)($item['numeric_current_price'] ?? 0);
    $mrpPrice = $item['mrp_price'] ?? $currentPrice;
    $numericMrp = (int)($item['numeric_mrp_price'] ?? $numericPrice);
    $fallbackImg = $item['img_url'] ?? '';

    $specsList = array_filter([
        'Type: ' . ($coolerType === 'liquid aio cooler' ? 'Liquid AIO Cooler' : 'Air Cooler'),
        $brand !== '' ? 'Brand: ' . ucwords($brand) : '',
        $radSize !== '' ? 'Radiator Size: ' . $radSize : '',
        $fanSize !== '' ? 'Fan Size: ' . $fanSize : '',
        'Price: ' . $currentPrice,
        'MRP: ' . $mrpPrice,
    ]);

    $products[] = [
        'id' => $nextId++,
        'name' => $name,
        'img' => resolveCoolerImage($item['img'] ?? '', $coolerType, $fallbackImg),
        'fallback_img' => $fallbackImg,
        'current_price' => $currentPrice,
        'numeric_price' => $numericPrice,
        'mrp_price' => $mrpPrice,
        'numeric_mrp' => $numericMrp,
        'type' => $coolerType,
        'brand' => $brand,
        'radsize' => $radSize,
        'fansize' => $fanSize,
        'specs' => implode('|', $specsList),
    ];
}

// Filter Options
$airBrandOptions = ['Arctic', 'Cooler Master', 'Corsair', 'Deepcool'];
$airFanSizeOptions = ['90mm', '92mm', '96mm', '120mm', '136mm', '140mm'];

$liquidBrandOptions = ['Arctic', 'Cooler Master', 'Corsair', 'Deepcool'];
$liquidRadiatorSizeOptions = ['120mm', '240mm', '280mm', '360mm', '420mm'];
$liquidFanSizeOptions = ['120mm', '140mm'];
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link rel="icon" type="image/x-icon" href="src/Images/Title Icon/favicon.ico">
  <title>Way of Build — HAVA Builders (CPU Cooler)</title>
  <link rel="stylesheet" href="CPU Cooler.css?v=3">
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
      <a href="#" class="step-item active"><span>CPU Cooler</span><i class="fa-solid fa-chevron-right"></i></a>
      <a href="#" class="step-item stepper-link"><span>PSU</span><i class="fa-solid fa-chevron-right"></i></a>
      <a href="#" class="step-item stepper-link"><span>Cabinet</span><i class="fa-solid fa-chevron-right"></i></a>
      <a href="#" class="step-item stepper-link"><span>Cabinet Fans</span></a>
    </nav>

    <form id="filterForm">
      <!-- Search Bar -->
      <div class="search" role="search">
        <input type="search" id="searchInput" name="search" placeholder="Search Air & Liquid AIO Coolers…" aria-label="Search CPU Coolers">
        <button type="submit" aria-label="Search">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.6-3.6"/></svg>
        </button>
      </div>

      <div class="page-layout">
        <!-- Filters Options -->
        <aside class="sidebar-filters">
          <div class="filter-box-header">
            <h3>Filter CPU Coolers</h3>
            <button type="button" id="clearFiltersBtn" class="clear-filters-btn">Clear All</button>
          </div>

          <!-- 1. Cooler Type (Always Visible First) -->
          <div class="filter-group-block">
            <div class="brand-header-row">
              <h4 class="brand-heading"><i class="fa-solid fa-fan icon-brand"></i> Type</h4>
            </div>
            <div class="checkbox-list">
              <label class="custom-checkbox">
                <input type="checkbox" name="type_filter[]" id="typeAirCooler" value="Air Cooler">
                <span class="checkmark"></span>
                <span class="label-text">Air Cooler</span>
              </label>
              <label class="custom-checkbox">
                <input type="checkbox" name="type_filter[]" id="typeLiquidAioCooler" value="Liquid AIO Cooler">
                <span class="checkmark"></span>
                <span class="label-text">Liquid AIO Cooler</span>
              </label>
            </div>
          </div>

          <p id="coolerFilterHint" class="filter-hint">
            Select <strong>Air Cooler</strong> or <strong>Liquid AIO Cooler</strong> to view Brand, Radiator &amp; Fan Size filters.
          </p>

          <!-- 2. Air Cooler Filters (Shown when Air Cooler is checked) -->
          <div id="airFiltersSection" class="conditional-filter-section" aria-hidden="true">
            <div class="sub-filter-badge air-badge">
              <i class="fa-solid fa-wind"></i> Air Cooler Filters
            </div>

            <div class="filter-group-block">
              <div class="brand-header-row">
                <h4 class="brand-heading"><i class="fa-solid fa-tags icon-chipset"></i> Brand</h4>
              </div>
              <div class="checkbox-list">
                <?php foreach ($airBrandOptions as $opt): ?>
                  <label class="custom-checkbox">
                    <input type="checkbox" name="air_brand_filter[]" value="<?= htmlspecialchars($opt, ENT_QUOTES, 'UTF-8') ?>">
                    <span class="checkmark"></span>
                    <span class="label-text"><?= htmlspecialchars($opt, ENT_QUOTES, 'UTF-8') ?></span>
                  </label>
                <?php endforeach; ?>
              </div>
            </div>

            <div class="filter-group-block">
              <div class="brand-header-row">
                <h4 class="brand-heading"><i class="fa-solid fa-fan icon-memory"></i> Fan Size</h4>
              </div>
              <div class="checkbox-list">
                <?php foreach ($airFanSizeOptions as $opt): ?>
                  <label class="custom-checkbox">
                    <input type="checkbox" name="air_fansize_filter[]" value="<?= htmlspecialchars($opt, ENT_QUOTES, 'UTF-8') ?>">
                    <span class="checkmark"></span>
                    <span class="label-text"><?= htmlspecialchars($opt, ENT_QUOTES, 'UTF-8') ?></span>
                  </label>
                <?php endforeach; ?>
              </div>
            </div>
          </div>

          <!-- 3. Liquid AIO Cooler Filters (Shown when Liquid AIO Cooler is checked) -->
          <div id="liquidFiltersSection" class="conditional-filter-section" aria-hidden="true">
            <div class="sub-filter-badge liquid-badge">
              <i class="fa-solid fa-droplet"></i> Liquid AIO Cooler Filters
            </div>

            <div class="filter-group-block">
              <div class="brand-header-row">
                <h4 class="brand-heading"><i class="fa-solid fa-tags icon-bolt"></i> Brand</h4>
              </div>
              <div class="checkbox-list">
                <?php foreach ($liquidBrandOptions as $opt): ?>
                  <label class="custom-checkbox">
                    <input type="checkbox" name="liquid_brand_filter[]" value="<?= htmlspecialchars($opt, ENT_QUOTES, 'UTF-8') ?>">
                    <span class="checkmark"></span>
                    <span class="label-text"><?= htmlspecialchars($opt, ENT_QUOTES, 'UTF-8') ?></span>
                  </label>
                <?php endforeach; ?>
              </div>
            </div>

            <div class="filter-group-block">
              <div class="brand-header-row">
                <h4 class="brand-heading"><i class="fa-solid fa-ruler-horizontal icon-chipset"></i> Radiator Size</h4>
              </div>
              <div class="checkbox-list">
                <?php foreach ($liquidRadiatorSizeOptions as $opt): ?>
                  <label class="custom-checkbox">
                    <input type="checkbox" name="liquid_radsize_filter[]" value="<?= htmlspecialchars($opt, ENT_QUOTES, 'UTF-8') ?>">
                    <span class="checkmark"></span>
                    <span class="label-text"><?= htmlspecialchars($opt, ENT_QUOTES, 'UTF-8') ?></span>
                  </label>
                <?php endforeach; ?>
              </div>
            </div>

            <div class="filter-group-block">
              <div class="brand-header-row">
                <h4 class="brand-heading"><i class="fa-solid fa-fan icon-memory"></i> Fan Size</h4>
              </div>
              <div class="checkbox-list">
                <?php foreach ($liquidFanSizeOptions as $opt): ?>
                  <label class="custom-checkbox">
                    <input type="checkbox" name="liquid_fansize_filter[]" value="<?= htmlspecialchars($opt, ENT_QUOTES, 'UTF-8') ?>">
                    <span class="checkmark"></span>
                    <span class="label-text"><?= htmlspecialchars($opt, ENT_QUOTES, 'UTF-8') ?></span>
                  </label>
                <?php endforeach; ?>
              </div>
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
              <?php foreach ($products as $cooler): ?>
                <?php
                  $id = (int)$cooler['id'];
                  $name = htmlspecialchars($cooler['name'], ENT_QUOTES, 'UTF-8');
                  $img = htmlspecialchars($cooler['img'], ENT_QUOTES, 'UTF-8');
                  $fallbackImg = htmlspecialchars($cooler['fallback_img'], ENT_QUOTES, 'UTF-8');
                  $currentPrice = htmlspecialchars($cooler['current_price'], ENT_QUOTES, 'UTF-8');
                  $numericPrice = (int)$cooler['numeric_price'];
                  $mrpPrice = htmlspecialchars($cooler['mrp_price'], ENT_QUOTES, 'UTF-8');
                  $numericMrp = (int)$cooler['numeric_mrp'];
                  $type = htmlspecialchars($cooler['type'], ENT_QUOTES, 'UTF-8');
                  $brand = htmlspecialchars($cooler['brand'], ENT_QUOTES, 'UTF-8');
                  $radsize = htmlspecialchars($cooler['radsize'], ENT_QUOTES, 'UTF-8');
                  $fansize = htmlspecialchars($cooler['fansize'], ENT_QUOTES, 'UTF-8');
                  $specs = htmlspecialchars($cooler['specs'], ENT_QUOTES, 'UTF-8');
                ?>
                <article
                  class="build-card"
                  data-id="<?= $id ?>"
                  data-title="<?= $name ?>"
                  data-type="<?= $type ?>"
                  data-brand="<?= $brand ?>"
                  data-radsize="<?= $radsize ?>"
                  data-fansize="<?= $fansize ?>"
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
                          <span class="cooler_mrp"><?= $mrpPrice ?></span>
                        <?php endif; ?>
                      </div>
                      <button type="button" class="select-btn">Select</button>
                    </div>
                  </div>
                </article>
              <?php endforeach; ?>
            <?php else: ?>
              <p class="no-results-msg" style="display: block;">No CPU coolers found. Make sure aircooler_products.json / aiocooler_products.json or the pc_builder database is available.</p>
            <?php endif; ?>

            <p id="noResultsMsg" class="no-results-msg" style="display: none;">
              No CPU coolers match your selected filters.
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

  <script src="CPU Cooler.js?v=3"></script>
  <script src="build_tracker.js?v=2"></script>
</body>
</html>