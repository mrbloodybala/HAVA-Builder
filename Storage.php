<?php
mysqli_report(MYSQLI_REPORT_OFF);

$host = "localhost";
$username = "root";
$password = "1ji4sqxwvD.";
$dbname = "pc_builder";

function normalizeName(string $name): string {
    return strtolower(trim(preg_replace('/\s+/', ' ', $name)));
}

function detectStorageType(string $text, string $defaultType = ''): string {
    if (preg_match('/\b(ssd|nvme|m\.2|solid\s*state)\b/i', $text)) {
        return 'internal ssd';
    }
    if (preg_match('/\b(hdd|hard\s*drive|hard\s*disk|7200\s*rpm|5400\s*rpm|barracuda|ironwolf|skyhawk|exos|firecuda|hat3300|hat3310|hat3320|hat5300|p300|n300|s300|l200|mg09|mg10|ultrastar)\b/i', $text)) {
        return 'internal hdd';
    }
    return $defaultType;
}

function detectStorageBrand(string $text): string {
    if (stripos($text, 'samsung') !== false) {
        return 'samsung';
    }
    if (preg_match('/\b(western\s*digital|wd)\b/i', $text)) {
        return 'western digital';
    }
    if (stripos($text, 'crucial') !== false) {
        return 'crucial';
    }
    if (preg_match('/\b(kingston|hyperx)\b/i', $text)) {
        return 'kingston';
    }
    if (stripos($text, 'seagate') !== false) {
        return 'seagate';
    }
    if (stripos($text, 'synology') !== false) {
        return 'synology';
    }
    if (stripos($text, 'toshiba') !== false) {
        return 'toshiba';
    }
    return '';
}

function extractSingleCapacity(string $text): string {
    // Strip thousands commas (e.g. "1,000 GB" -> "1000 GB", "2,048 GB" -> "2048 GB")
    $cleaned = preg_replace('/(\d),(\d{3})\b/', '$1$2', $text);
    if (preg_match('/(?<![\d.])(\d+(?:\.\d+)?)\s*(TB|GB)\b/i', $cleaned, $m)) {
        $num = strpos($m[1], '.') !== false ? rtrim(rtrim($m[1], '0'), '.') : $m[1];
        $unit = strtolower($m[2]);
        $val = $num . $unit;

        // Normalize non-listed GB equivalents to their TB filter values
        if ($val === '2000gb') {
            return '2tb';
        }
        if ($val === '4000gb') {
            return '4tb';
        }
        if ($val === '8000gb') {
            return '8tb';
        }
        return $val;
    }
    return '';
}

function detectStorageCapacities(string $capSource, string $name = ''): string {
    $tokens = [];
    $fromSpec = extractSingleCapacity($capSource);
    $fromName = extractSingleCapacity($name);

    if ($fromSpec !== '') {
        $tokens[] = $fromSpec;
    }
    if ($fromName !== '') {
        $tokens[] = $fromName;
    }

    return implode(',', array_values(array_unique($tokens)));
}

function resolveStorageImage(string $dbImg, string $storageType, string $fallbackUrl = ''): string {
    $filename = basename(str_replace('\\', '/', $dbImg));
    if ($filename !== '') {
        $folders = $storageType === 'internal hdd'
            ? ['src/Images/HDD/', 'src/Images/Storage/', 'src/Images/SSD/']
            : ['src/Images/SSD/', 'src/Images/Storage/', 'src/Images/HDD/'];

        foreach ($folders as $folder) {
            if (file_exists(__DIR__ . '/' . $folder . $filename)) {
                return $folder . $filename;
            }
        }
    }
    if ($fallbackUrl !== '') {
        return $fallbackUrl;
    }
    $defaultFolder = $storageType === 'internal hdd' ? 'src/Images/HDD/' : 'src/Images/SSD/';
    return $filename !== '' ? ($defaultFolder . $filename) : '';
}

// 1. Load JSON files (latest prices, MRP, remote image fallback, and extra items)
$jsonSources = [
    ['file' => 'storage_products.json', 'default_type' => ''],
    ['file' => 'ssd_products.json', 'default_type' => 'internal ssd'],
    ['file' => 'hdd_products.json', 'default_type' => 'internal hdd'],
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

// 2. Load products + specs from MySQL (ssd_products and hdd_products)
$products = [];
$seenNames = [];

$conn = @new mysqli($host, $username, $password, $dbname);
if ($conn && !$conn->connect_error) {
    $conn->set_charset("utf8mb4");

    // 2a. Internal SSDs from ssd_products
    $ssdCheck = $conn->query("SHOW TABLES LIKE 'ssd_products'");
    if ($ssdCheck && $ssdCheck->num_rows > 0) {
        $ssdResult = $conn->query("SELECT * FROM `ssd_products` ORDER BY id ASC");
        if ($ssdResult && $ssdResult->num_rows > 0) {
            while ($row = $ssdResult->fetch_assoc()) {
                $rawName = (string)($row['ssd_name'] ?? '');
                if ($rawName === '') {
                    continue;
                }

                $normKey = normalizeName($rawName);
                if (isset($seenNames[$normKey])) {
                    continue;
                }
                $seenNames[$normKey] = true;
                $jsonMatch = $jsonMap[$normKey] ?? null;

                $currentPrice = $jsonMatch['current_price'] ?? ($row['ssd_current_price'] ?? '₹0');
                $numericPrice = isset($jsonMatch['numeric_current_price'])
                    ? (int)$jsonMatch['numeric_current_price']
                    : (int)($row['ssd_numeric_current_price'] ?? 0);
                $mrpPrice = $jsonMatch['mrp_price'] ?? ($row['ssd_mrp_price'] ?? $currentPrice);
                $numericMrp = isset($jsonMatch['numeric_mrp_price'])
                    ? (int)$jsonMatch['numeric_mrp_price']
                    : (int)($row['ssd_numeric_mrp_price'] ?? $numericPrice);
                $fallbackImg = $jsonMatch['img_url'] ?? '';

                $brandRaw = trim((string)($row['ssd_brand'] ?? ''));
                $brand = ($brandRaw !== '' && strcasecmp($brandRaw, 'Not Specified') !== 0)
                    ? (detectStorageBrand($brandRaw) ?: strtolower($brandRaw))
                    : detectStorageBrand($rawName);

                $capSource = (string)($row['ssd_capacity'] ?? '');
                $capacity = detectStorageCapacities($capSource, $rawName);

                $tbwVal = (int)($row['ssd_tbw'] ?? 0);
                $tbwDisplay = $tbwVal > 0 ? ($tbwVal . ' TBW') : 'Not Specified';

                $specsList = [
                    'Type: Internal SSD',
                    'Brand: ' . ($row['ssd_brand'] ?? ''),
                    'Category: ' . ($row['ssd_category'] ?? ''),
                    'Capacity: ' . ($row['ssd_capacity'] ?? ''),
                    'Form Factor: ' . ($row['ssd_form_factor'] ?? ''),
                    'NVMe: ' . ($row['ssd_nvme'] ?? ''),
                    'Interface: ' . ($row['ssd_interface'] ?? ''),
                    'Read Speed: ' . ($row['ssd_read_speed'] ?? ''),
                    'Write Speed: ' . ($row['ssd_write_speed'] ?? ''),
                    'TBW: ' . $tbwDisplay,
                    'Warranty: ' . ($row['ssd_warranty'] ?? ''),
                    'MRP: ' . $mrpPrice,
                ];

                $products[] = [
                    'id' => count($products) + 1,
                    'name' => $rawName,
                    'img' => resolveStorageImage((string)($row['ssd_img'] ?? ''), 'internal ssd', $fallbackImg),
                    'fallback_img' => $fallbackImg,
                    'current_price' => $currentPrice,
                    'numeric_price' => $numericPrice,
                    'mrp_price' => $mrpPrice,
                    'numeric_mrp' => $numericMrp,
                    'type' => 'internal ssd',
                    'brand' => $brand,
                    'capacity' => $capacity,
                    'specs' => implode('|', $specsList),
                ];
            }
        }
    }

    // 2b. Internal HDDs from hdd_products
    $hddCheck = $conn->query("SHOW TABLES LIKE 'hdd_products'");
    if ($hddCheck && $hddCheck->num_rows > 0) {
        $hddResult = $conn->query("SELECT * FROM `hdd_products` ORDER BY id ASC");
        if ($hddResult && $hddResult->num_rows > 0) {
            while ($row = $hddResult->fetch_assoc()) {
                $rawName = (string)($row['hdd_name'] ?? '');
                if ($rawName === '') {
                    continue;
                }

                $normKey = normalizeName($rawName);
                if (isset($seenNames[$normKey])) {
                    continue;
                }
                $seenNames[$normKey] = true;
                $jsonMatch = $jsonMap[$normKey] ?? null;

                $currentPrice = $jsonMatch['current_price'] ?? ($row['hdd_current_price'] ?? '₹0');
                $numericPrice = isset($jsonMatch['numeric_current_price'])
                    ? (int)$jsonMatch['numeric_current_price']
                    : (int)($row['hdd_numeric_current_price'] ?? 0);
                $mrpPrice = $jsonMatch['mrp_price'] ?? ($row['hdd_mrp_price'] ?? $currentPrice);
                $numericMrp = isset($jsonMatch['numeric_mrp_price'])
                    ? (int)$jsonMatch['numeric_mrp_price']
                    : (int)($row['hdd_numeric_mrp_price'] ?? $numericPrice);
                $fallbackImg = $jsonMatch['img_url'] ?? '';

                $brandRaw = trim((string)($row['hdd_brand'] ?? ''));
                $brand = ($brandRaw !== '' && strcasecmp($brandRaw, 'Not Specified') !== 0)
                    ? (detectStorageBrand($brandRaw) ?: strtolower($brandRaw))
                    : detectStorageBrand($rawName);

                $capSource = (string)($row['hdd_capacity'] ?? '');
                $capacity = detectStorageCapacities($capSource, $rawName);

                $rpmVal = (int)($row['hdd_rpm'] ?? 0);
                $rpmDisplay = $rpmVal > 0 ? ($rpmVal . ' RPM') : 'Not Specified';

                $specsList = [
                    'Type: Internal HDD',
                    'Brand: ' . ($row['hdd_brand'] ?? ''),
                    'Category: ' . ($row['hdd_category'] ?? ''),
                    'Capacity: ' . ($row['hdd_capacity'] ?? ''),
                    'Form Factor: ' . ($row['hdd_form_factor'] ?? ''),
                    'Interface: ' . ($row['hdd_interface'] ?? ''),
                    'RPM: ' . $rpmDisplay,
                    'Transfer Rate: ' . ($row['hdd_transfer_rate'] ?? ''),
                    'Cache Size: ' . ($row['hdd_cache_size'] ?? ''),
                    'Connector: ' . ($row['hdd_connector'] ?? ''),
                    'Hardware Encryption: ' . ($row['hdd_hardware_encryption'] ?? ''),
                    'Backup Software: ' . ($row['hdd_backup_software'] ?? ''),
                    'Use Case: ' . ($row['hdd_use_case'] ?? ''),
                    'Compatibility: ' . ($row['hdd_compatibility'] ?? ''),
                    'Warranty: ' . ($row['hdd_warranty'] ?? ''),
                    'MRP: ' . $mrpPrice,
                ];

                $products[] = [
                    'id' => count($products) + 1,
                    'name' => $rawName,
                    'img' => resolveStorageImage((string)($row['hdd_img'] ?? ''), 'internal hdd', $fallbackImg),
                    'fallback_img' => $fallbackImg,
                    'current_price' => $currentPrice,
                    'numeric_price' => $numericPrice,
                    'mrp_price' => $mrpPrice,
                    'numeric_mrp' => $numericMrp,
                    'type' => 'internal hdd',
                    'brand' => $brand,
                    'capacity' => $capacity,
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

    $storageType = !empty($item['type'])
        ? detectStorageType((string)$item['type'], $item['_default_type'] ?: 'internal ssd')
        : ($item['_default_type'] ?: detectStorageType($name, 'internal ssd'));

    $brand = detectStorageBrand($name);
    $capacity = detectStorageCapacities('', $name);

    $currentPrice = $item['current_price'] ?? '₹0';
    $numericPrice = (int)($item['numeric_current_price'] ?? 0);
    $mrpPrice = $item['mrp_price'] ?? $currentPrice;
    $numericMrp = (int)($item['numeric_mrp_price'] ?? $numericPrice);
    $fallbackImg = $item['img_url'] ?? '';

    $specsList = array_filter([
        'Type: ' . ($storageType === 'internal hdd' ? 'Internal HDD' : 'Internal SSD'),
        $brand !== '' ? 'Brand: ' . ucwords($brand) : '',
        $capacity !== '' ? 'Capacity: ' . strtoupper(explode(',', $capacity)[0]) : '',
        'Price: ' . $currentPrice,
        'MRP: ' . $mrpPrice,
    ]);

    $products[] = [
        'id' => $nextId++,
        'name' => $name,
        'img' => resolveStorageImage($item['img'] ?? '', $storageType, $fallbackImg),
        'fallback_img' => $fallbackImg,
        'current_price' => $currentPrice,
        'numeric_price' => $numericPrice,
        'mrp_price' => $mrpPrice,
        'numeric_mrp' => $numericMrp,
        'type' => $storageType,
        'brand' => $brand,
        'capacity' => $capacity,
        'specs' => implode('|', $specsList),
    ];
}

// Filter Options
$ssdBrandOptions = ['Samsung', 'Western Digital', 'Crucial', 'Kingston'];
$ssdCapacityOptions = [
    '1.6TB', '1.92TB', '1TB', '2TB', '4TB', '8TB',
    '120GB', '240GB', '250GB', '256GB', '480GB', '500GB', '512GB',
    '960GB', '1000GB', '1024GB', '2048GB', '4096GB',
];

$hddBrandOptions = ['Seagate', 'Synology', 'Toshiba', 'Western Digital'];
$hddCapacityOptions = [
    '1TB', '2TB', '4TB', '6TB', '8TB', '10TB', '12TB', '14TB', '20TB', '22TB', '24TB', '500GB',
];
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link rel="icon" type="image/x-icon" href="src/Images/Title Icon/favicon.ico">
  <title>Way of Build — HAVA Builders (Storage)</title>
  <link rel="stylesheet" href="Storage.css?v=4">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
</head>

<body>
  <main class="builder-container">

    <!-- Stepper Bar -->
    <nav class="stepper-bar" aria-label="Build Steps">
      <a href="CPU.php" class="step-item stepper-link"><span>CPU</span><i class="fa-solid fa-chevron-right"></i></a>
      <a href="GPU.php" class="step-item stepper-link"><span>GPU</span><i class="fa-solid fa-chevron-right"></i></a>
      <a href="Motherboard.php" class="step-item stepper-link"><span>Motherboard</span><i class="fa-solid fa-chevron-right"></i></a>
      <a href="RAM.php" class="step-item stepper-link"><span>RAM</span><i class="fa-solid fa-chevron-right"></i></a>
      <a href="Storage.php" class="step-item active"><span>Storage</span><i class="fa-solid fa-chevron-right"></i></a>
      <a href="CPU Cooler.php" class="step-item stepper-link"><span>CPU Cooler</span><i class="fa-solid fa-chevron-right"></i></a>
      <a href="PSU.php" class="step-item stepper-link"><span>PSU</span><i class="fa-solid fa-chevron-right"></i></a>
      <a href="Cabinet.php" class="step-item stepper-link"><span>Cabinet</span><i class="fa-solid fa-chevron-right"></i></a>
      <a href="Cabinet Fans.php" class="step-item stepper-link"><span>Cabinet Fans</span></a>
    </nav>

    <form id="filterForm">
      <!-- Search Bar -->
      <div class="search" role="search">
        <input type="search" id="searchInput" name="search" placeholder="Search SSDs & HDDs…" aria-label="Search Storage">
        <button type="submit" aria-label="Search">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.6-3.6"/></svg>
        </button>
      </div>

      <div class="page-layout">
        <!-- Filters Options -->
        <aside class="sidebar-filters">
          <div class="filter-box-header">
            <h3>Filter Storage</h3>
            <button type="button" id="clearFiltersBtn" class="clear-filters-btn">Clear All</button>
          </div>

          <!-- 1. Storage Type (Always Visible First) -->
          <div class="filter-group-block">
            <div class="brand-header-row">
              <h4 class="brand-heading"><i class="fa-solid fa-hard-drive icon-brand"></i> Type</h4>
            </div>
            <div class="checkbox-list">
              <label class="custom-checkbox">
                <input type="checkbox" name="type_filter[]" id="typeInternalSsd" value="Internal SSD">
                <span class="checkmark"></span>
                <span class="label-text">Internal SSD</span>
              </label>
              <label class="custom-checkbox">
                <input type="checkbox" name="type_filter[]" id="typeInternalHdd" value="Internal HDD">
                <span class="checkmark"></span>
                <span class="label-text">Internal HDD</span>
              </label>
            </div>
          </div>

          <p id="storageFilterHint" class="filter-hint">
            Select <strong>Internal SSD</strong> or <strong>Internal HDD</strong> to view Brand &amp; Capacity filters.
          </p>

          <!-- 2. Internal SSD Filters (Shown when Internal SSD is checked) -->
          <div id="ssdFiltersSection" class="conditional-filter-section" aria-hidden="true">
            <div class="sub-filter-badge ssd-badge">
              <i class="fa-solid fa-bolt"></i> Internal SSD Filters
            </div>

            <div class="filter-group-block">
              <div class="brand-header-row">
                <h4 class="brand-heading"><i class="fa-solid fa-tags icon-chipset"></i> Brand</h4>
              </div>
              <div class="checkbox-list">
                <?php foreach ($ssdBrandOptions as $opt): ?>
                  <label class="custom-checkbox">
                    <input type="checkbox" name="ssd_brand_filter[]" value="<?= htmlspecialchars($opt, ENT_QUOTES, 'UTF-8') ?>">
                    <span class="checkmark"></span>
                    <span class="label-text"><?= htmlspecialchars($opt, ENT_QUOTES, 'UTF-8') ?></span>
                  </label>
                <?php endforeach; ?>
              </div>
            </div>

            <div class="filter-group-block">
              <div class="brand-header-row">
                <h4 class="brand-heading"><i class="fa-solid fa-sd-card icon-memory"></i> Capacity</h4>
              </div>
              <div class="checkbox-list">
                <?php foreach ($ssdCapacityOptions as $opt): ?>
                  <label class="custom-checkbox">
                    <input type="checkbox" name="ssd_capacity_filter[]" value="<?= htmlspecialchars($opt, ENT_QUOTES, 'UTF-8') ?>">
                    <span class="checkmark"></span>
                    <span class="label-text"><?= htmlspecialchars($opt, ENT_QUOTES, 'UTF-8') ?></span>
                  </label>
                <?php endforeach; ?>
              </div>
            </div>
          </div>

          <!-- 3. Internal HDD Filters (Shown when Internal HDD is checked) -->
          <div id="hddFiltersSection" class="conditional-filter-section" aria-hidden="true">
            <div class="sub-filter-badge hdd-badge">
              <i class="fa-solid fa-compact-disc"></i> Internal HDD Filters
            </div>

            <div class="filter-group-block">
              <div class="brand-header-row">
                <h4 class="brand-heading"><i class="fa-solid fa-tags icon-bolt"></i> Brand</h4>
              </div>
              <div class="checkbox-list">
                <?php foreach ($hddBrandOptions as $opt): ?>
                  <label class="custom-checkbox">
                    <input type="checkbox" name="hdd_brand_filter[]" value="<?= htmlspecialchars($opt, ENT_QUOTES, 'UTF-8') ?>">
                    <span class="checkmark"></span>
                    <span class="label-text"><?= htmlspecialchars($opt, ENT_QUOTES, 'UTF-8') ?></span>
                  </label>
                <?php endforeach; ?>
              </div>
            </div>

            <div class="filter-group-block">
              <div class="brand-header-row">
                <h4 class="brand-heading"><i class="fa-solid fa-database icon-memory"></i> Capacity</h4>
              </div>
              <div class="checkbox-list">
                <?php foreach ($hddCapacityOptions as $opt): ?>
                  <label class="custom-checkbox">
                    <input type="checkbox" name="hdd_capacity_filter[]" value="<?= htmlspecialchars($opt, ENT_QUOTES, 'UTF-8') ?>">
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
            <div class="selection-status-bar" aria-live="polite">
              <span class="selection-pill" id="ssdStatusPill">
                <i class="fa-solid fa-bolt"></i>
                <span class="pill-text" id="ssdStatusText">SSD: 0/1</span>
                <button type="button" class="pill-clear-btn" id="clearSsdBtn" aria-label="Remove selected SSD" style="display: none;">&times;</button>
              </span>
              <span class="selection-pill" id="hddStatusPill">
                <i class="fa-solid fa-compact-disc"></i>
                <span class="pill-text" id="hddStatusText">HDD: 0/1</span>
                <button type="button" class="pill-clear-btn" id="clearHddBtn" aria-label="Remove selected HDD" style="display: none;">&times;</button>
              </span>
              <span class="selection-total-badge" id="totalSelectedBadge">Selected: 0 / 2</span>
            </div>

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
              <?php foreach ($products as $drive): ?>
                <?php
                  $id = (int)$drive['id'];
                  $name = htmlspecialchars($drive['name'], ENT_QUOTES, 'UTF-8');
                  $img = htmlspecialchars($drive['img'], ENT_QUOTES, 'UTF-8');
                  $fallbackImg = htmlspecialchars($drive['fallback_img'], ENT_QUOTES, 'UTF-8');
                  $currentPrice = htmlspecialchars($drive['current_price'], ENT_QUOTES, 'UTF-8');
                  $numericPrice = (int)$drive['numeric_price'];
                  $mrpPrice = htmlspecialchars($drive['mrp_price'], ENT_QUOTES, 'UTF-8');
                  $numericMrp = (int)$drive['numeric_mrp'];
                  $type = htmlspecialchars($drive['type'], ENT_QUOTES, 'UTF-8');
                  $brand = htmlspecialchars($drive['brand'], ENT_QUOTES, 'UTF-8');
                  $capacity = htmlspecialchars($drive['capacity'], ENT_QUOTES, 'UTF-8');
                  $specs = htmlspecialchars($drive['specs'], ENT_QUOTES, 'UTF-8');
                ?>
                <article
                  class="build-card"
                  data-id="<?= $id ?>"
                  data-qty="1"
                  data-title="<?= $name ?>"
                  data-type="<?= $type ?>"
                  data-brand="<?= $brand ?>"
                  data-capacity="<?= $capacity ?>"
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
                          <span class="storage_mrp"><?= $mrpPrice ?></span>
                        <?php endif; ?>
                      </div>
                      <div class="card-controls">
                        <div class="qty-control" aria-label="Quantity">
                          <button type="button" class="qty-btn qty-minus" aria-label="Decrease quantity" disabled>−</button>
                          <span class="qty-value">1</span>
                          <button type="button" class="qty-btn qty-plus" aria-label="Increase quantity">+</button>
                        </div>
                        <button type="button" class="select-btn">Select</button>
                      </div>
                    </div>
                  </div>
                </article>
              <?php endforeach; ?>
            <?php else: ?>
              <p class="no-results-msg" style="display: block;">No storage drives found. Make sure ssd_products.json / hdd_products.json or the pc_builder database is available.</p>
            <?php endif; ?>

            <p id="noResultsMsg" class="no-results-msg" style="display: none;">
              No storage drives match your selected filters.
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

  <script src="Storage.js?v=4"></script>
  <script src="build_tracker.js?v=2"></script>
</body>
</html>