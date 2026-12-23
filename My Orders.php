<?php
session_start();
mysqli_report(MYSQLI_REPORT_OFF);

$host = "localhost";
$username = "root";
$password = "1ji4sqxwvD.";
$dbname = "pc_builder";

function formatINR(int $amount): string {
    $amount = max(0, $amount);
    $num = (string)$amount;
    if (strlen($num) <= 3) {
        return '₹' . $num;
    }
    $last3 = substr($num, -3);
    $rest = substr($num, 0, -3);
    $restFormatted = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest);
    return '₹' . $restFormatted . ',' . $last3;
}

function resolveSessionUsername(?mysqli $conn): string {
    if (!empty($_SESSION['user']['username'])) {
        return trim((string)$_SESSION['user']['username']);
    }
    if (!empty($_SESSION['username'])) {
        return trim((string)$_SESSION['username']);
    }
    if ($conn && !$conn->connect_error && !empty($_SESSION['user_id'])) {
        $uid = (int)$_SESSION['user_id'];
        $stmt = $conn->prepare("SELECT username FROM users WHERE id = ? LIMIT 1");
        if ($stmt) {
            $stmt->bind_param("i", $uid);
            $stmt->execute();
            $res = $stmt->get_result();
            if ($row = $res->fetch_assoc()) {
                $stmt->close();
                return trim((string)$row['username']);
            }
            $stmt->close();
        }
    }
    return '';
}

function fetchUserOrders(mysqli $conn, string $targetUser): array {
    $tblOrders = $conn->query("SHOW TABLES LIKE 'orders'");
    if (!$tblOrders || $tblOrders->num_rows === 0) {
        return [];
    }

    // Check whether optional snapshot columns exist on `orders`
    $hasPkgImg = false;
    $hasSpecs = false;
    $colRes = $conn->query("SHOW COLUMNS FROM orders");
    if ($colRes) {
        while ($c = $colRes->fetch_assoc()) {
            if ($c['Field'] === 'package_img') $hasPkgImg = true;
            if ($c['Field'] === 'specs_summary') $hasSpecs = true;
        }
    }

    $tblPkg = $conn->query("SHOW TABLES LIKE 'selected_packages'");
    $hasSelectedPackages = ($tblPkg && $tblPkg->num_rows > 0);

    $selectImg = $hasPkgImg ? "o.package_img AS order_pkg_img," : "'' AS order_pkg_img,";
    $selectSpecs = $hasSpecs ? "o.specs_summary AS order_specs_summary," : "'' AS order_specs_summary,";

    if ($hasSelectedPackages) {
        $sql = "SELECT
            o.id, o.bill_no, o.username, o.package_id, o.package_name,
            $selectImg
            $selectSpecs
            o.delivery_address, o.payment_method, o.payment_status, o.total_price, o.created_at,
            sp.package_img AS sp_pkg_img,
            sp.selected_cpu_product_name,
            sp.selected_gpu_product_name,
            sp.selected_motherboard_product_name,
            sp.selected_ram_product_name,
            sp.selected_ssd_product_name,
            sp.selected_ssd_product_qty,
            sp.selected_hdd_product_name,
            sp.selected_hdd_product_qty,
            sp.selected_cpucooler_product_name,
            sp.selected_psu_product_name,
            sp.selected_cabinet_product_name,
            sp.selected_cabinetfans_product_name,
            sp.selected_cabinetfans_product_qty,
            u.name AS customer_name,
            u.address_label AS user_address_label,
            u.address AS user_address
          FROM orders o
          LEFT JOIN selected_packages sp ON o.package_id = sp.id
          LEFT JOIN users u ON o.username = u.username
          WHERE o.username = ?
          ORDER BY o.id DESC";
    } else {
        $sql = "SELECT
            o.id, o.bill_no, o.username, o.package_id, o.package_name,
            $selectImg
            $selectSpecs
            o.delivery_address, o.payment_method, o.payment_status, o.total_price, o.created_at,
            u.name AS customer_name,
            u.address_label AS user_address_label,
            u.address AS user_address
          FROM orders o
          LEFT JOIN users u ON o.username = u.username
          WHERE o.username = ?
          ORDER BY o.id DESC";
    }

    $orders = [];
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return [];
    }

    $stmt->bind_param("s", $targetUser);
    $stmt->execute();
    $res = $stmt->get_result();

    while ($row = $res->fetch_assoc()) {
        $placedTs = !empty($row['created_at']) ? strtotime((string)$row['created_at']) : time();
        $estTs = strtotime('+5 days', $placedTs);

        // Build clean specs summary
        $specsText = trim((string)($row['order_specs_summary'] ?? ''));
        if ($specsText === '') {
            $parts = [];
            if (!empty($row['selected_cpu_product_name'])) $parts[] = $row['selected_cpu_product_name'];
            if (!empty($row['selected_gpu_product_name'])) $parts[] = $row['selected_gpu_product_name'];
            if (!empty($row['selected_ram_product_name'])) $parts[] = $row['selected_ram_product_name'];
            if (!empty($row['selected_ssd_product_name'])) {
                $q = max(1, (int)($row['selected_ssd_product_qty'] ?? 1));
                $parts[] = $row['selected_ssd_product_name'] . ($q > 1 ? " (×{$q})" : '');
            }
            if (!empty($row['selected_hdd_product_name'])) {
                $q = max(1, (int)($row['selected_hdd_product_qty'] ?? 1));
                $parts[] = $row['selected_hdd_product_name'] . ($q > 1 ? " (×{$q})" : '');
            }
            if (!empty($row['selected_psu_product_name'])) $parts[] = $row['selected_psu_product_name'];
            $specsText = !empty($parts)
                ? implode(' · ', $parts)
                : 'Custom PC Package built with HAVA Builders';
        }

        // Resolve thumbnail
        $img = trim((string)($row['order_pkg_img'] ?? ''));
        if ($img === '') {
            $img = trim((string)($row['sp_pkg_img'] ?? ''));
        }
        if ($img === '') {
            $img = 'src/Images/Packages/gaming-pc.png';
        }

        // Resolve delivery address
        $addr = trim((string)($row['delivery_address'] ?? ''));
        if ($addr === '' || stripos($addr, 'Not updated') === 0) {
            $uAddr = trim((string)($row['user_address'] ?? ''));
            $uLabel = trim((string)($row['user_address_label'] ?? ''));
            if ($uAddr !== '') {
                $addr = ($uLabel !== '' ? "[{$uLabel}] " : '') . $uAddr;
            } else {
                $addr = 'Address not added yet (Update via Home -> Account -> Edit Address)';
            }
        }

        $customerName = trim((string)($row['customer_name'] ?? ''));
        if ($customerName === '') {
            $customerName = (string)$row['username'];
        }

        $orders[] = [
            'id' => (int)$row['id'],
            'bill_no' => (string)$row['bill_no'],
            'package_id' => (int)$row['package_id'],
            'package_name' => trim((string)$row['package_name']) !== '' ? (string)$row['package_name'] : 'Custom PC Build',
            'package_img' => $img,
            'specs_summary' => $specsText,
            'customer_name' => $customerName,
            'username' => (string)$row['username'],
            'delivery_address' => $addr,
            'payment_method' => (string)$row['payment_method'],
            'payment_status' => (string)$row['payment_status'],
            'total_price' => (int)$row['total_price'],
            'total_price_formatted' => formatINR((int)$row['total_price']),
            'placed_date' => date('F d, Y', $placedTs),
            'placed_time' => date('M d, h:i A', $placedTs),
            'estimated_date' => date('F d, Y', $estTs),
            'estimated_short' => date('M d', $estTs),
            'waybill_no' => 'HV' . str_pad((string)$row['id'], 6, '0', STR_PAD_LEFT) . 'IN',
        ];
    }

    $stmt->close();
    return $orders;
}

$conn = @new mysqli($host, $username, $password, $dbname);
$sessionUsername = resolveSessionUsername($conn);

// JSON Endpoint for client-side fallback lookup
if ($_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['action'] ?? '') === 'get_orders') {
    header('Content-Type: application/json; charset=utf-8');
    $targetUser = $sessionUsername !== '' ? $sessionUsername : trim((string)($_GET['username'] ?? ''));
    $list = ($conn && !$conn->connect_error && $targetUser !== '')
        ? fetchUserOrders($conn, $targetUser)
        : [];
    if ($conn && !$conn->connect_error) {
        $conn->close();
    }
    echo json_encode(['success' => true, 'username' => $targetUser, 'orders' => $list]);
    exit;
}

$orders = [];
if ($conn && !$conn->connect_error && $sessionUsername !== '') {
    $conn->set_charset("utf8mb4");
    $orders = fetchUserOrders($conn, $sessionUsername);
}
if ($conn && !$conn->connect_error) {
    $conn->close();
}

$latestOrder = $orders[0] ?? null;
$previousOrders = count($orders) > 1 ? array_slice($orders, 1) : [];
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link rel="icon" type="image/x-icon" href="src/Images/Title Icon/favicon.ico">
  <title>My Orders &amp; Rig Tracking — HAVA Builders</title>
  <link rel="stylesheet" href="My Orders.css?v=2">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
</head>

<body data-has-orders="<?= !empty($orders) ? '1' : '0' ?>">

  <!-- ================= Header ================= -->
  <header class="site-header">
    <div class="wrap header-inner">
      <a class="brand" href="Index.php">
        <img src="src/Images/Logo/emblem-polished.png" alt="HAVA Builders Logo" class="brand-logo" width="44" height="44">
        <span>HAVA Builders<small>CUSTOM PCs</small></span>
      </a>

      <div class="header-nav-actions">
        <a href="Index.php" class="back-home-btn">
          <i class="fa-solid fa-arrow-left"></i> Back to Home
        </a>
      </div>
    </div>
  </header>

  <!-- ================= Orders & Tracking Body ================= -->
  <main class="wrap orders-main-layout" id="ordersMainContainer">

    <div class="orders-title-block">
      <span class="eyebrow">Shipment Telemetry</span>
      <h1>Order Tracking <span class="gradient">&amp; History</span></h1>
      <p>Monitor your custom PC build phases, stress-test milestones, and real-time transit logistics.</p>
    </div>

    <div id="ordersDynamicRoot">
      <?php if ($latestOrder): ?>
        <?php
          $isPaidOnline = (strcasecmp($latestOrder['payment_method'], 'Cash') !== 0);
          $invoiceHref = 'Checkout.php?package_id=' . (int)$latestOrder['package_id'] . '&bill_no=' . urlencode($latestOrder['bill_no']);
          $buildHref = 'Selected Products.php?package_id=' . (int)$latestOrder['package_id'];
        ?>
        <!-- Active Latest Order Section -->
        <section class="active-order-panel">

          <!-- Order Quick Stats Bar -->
          <div class="order-meta-head">
            <div>
              <span class="meta-label">BILL / ORDER ID</span>
              <h3 class="order-code">#<?= htmlspecialchars($latestOrder['bill_no'], ENT_QUOTES, 'UTF-8') ?></h3>
            </div>
            <div>
              <span class="meta-label">PLACED ON</span>
              <p class="meta-val"><?= htmlspecialchars($latestOrder['placed_date'], ENT_QUOTES, 'UTF-8') ?></p>
            </div>
            <div>
              <span class="meta-label">ESTIMATED DELIVERY</span>
              <p class="meta-val highlight-val"><?= htmlspecialchars($latestOrder['estimated_date'], ENT_QUOTES, 'UTF-8') ?></p>
            </div>
            <div>
              <span class="status-badge pulse-badge">
                <span class="live-dot"></span>
                <?= htmlspecialchars($latestOrder['payment_status'] . ' · ' . $latestOrder['payment_method'], ENT_QUOTES, 'UTF-8') ?>
              </span>
            </div>
          </div>

          <!-- Animated Progress Tracker -->
          <div class="stepper-wrapper">
            <div class="stepper-line-track">
              <div class="stepper-line-fill" style="width: 35%;"></div>
            </div>

            <div class="step-point completed">
              <div class="step-circle"><i class="fa-solid fa-check"></i></div>
              <span class="step-label">Order Confirmed</span>
              <small class="step-time"><?= htmlspecialchars($latestOrder['placed_time'], ENT_QUOTES, 'UTF-8') ?></small>
            </div>

            <div class="step-point active">
              <div class="step-circle"><i class="fa-solid fa-screwdriver-wrench"></i></div>
              <span class="step-label">Assembly &amp; Stress Test</span>
              <small class="step-time">In Progress</small>
            </div>

            <div class="step-point">
              <div class="step-circle"><i class="fa-solid fa-truck-fast"></i></div>
              <span class="step-label">Dispatched (Air Priority)</span>
              <small class="step-time">Pending</small>
            </div>

            <div class="step-point">
              <div class="step-circle"><i class="fa-solid fa-house-chimney"></i></div>
              <span class="step-label">Delivered &amp; Set up</span>
              <small class="step-time">Expected by <?= htmlspecialchars($latestOrder['estimated_short'], ENT_QUOTES, 'UTF-8') ?></small>
            </div>
          </div>

          <!-- Rig Details & Destination Summary -->
          <div class="order-details-grid">

            <!-- PC Product Spec Card -->
            <div class="rig-card">
              <div class="rig-thumb">
                <img
                  src="<?= htmlspecialchars($latestOrder['package_img'], ENT_QUOTES, 'UTF-8') ?>"
                  alt="<?= htmlspecialchars($latestOrder['package_name'], ENT_QUOTES, 'UTF-8') ?>"
                  onerror="this.onerror=null;this.src='src/Images/Packages/gaming-pc.png';"
                >
              </div>
              <div class="rig-info">
                <h4><?= htmlspecialchars($latestOrder['package_name'], ENT_QUOTES, 'UTF-8') ?></h4>
                <p class="rig-specs"><?= htmlspecialchars($latestOrder['specs_summary'], ENT_QUOTES, 'UTF-8') ?></p>
                <div class="rig-price-row">
                  <div class="rig-price-tag"><?= htmlspecialchars($latestOrder['total_price_formatted'], ENT_QUOTES, 'UTF-8') ?></div>
                  <div class="rig-action-btns">
                    <?php if ($latestOrder['package_id'] > 0): ?>
                      <a href="<?= htmlspecialchars($buildHref, ENT_QUOTES, 'UTF-8') ?>" class="btn-invoice">
                        <i class="fa-solid fa-microchip"></i> View Build
                      </a>
                    <?php endif; ?>
                    <?php if ($isPaidOnline): ?>
                      <a href="<?= htmlspecialchars($invoiceHref, ENT_QUOTES, 'UTF-8') ?>" class="btn-invoice btn-invoice-accent">
                        <i class="fa-solid fa-file-arrow-down"></i> Bill / Invoice
                      </a>
                    <?php endif; ?>
                  </div>
                </div>
              </div>
            </div>

            <!-- Shipping & Delivery Breakdown -->
            <div class="shipping-summary-card">
              <h5><i class="fa-solid fa-location-dot"></i> Delivery Address</h5>
              <p class="addr-name"><?= htmlspecialchars($latestOrder['customer_name'], ENT_QUOTES, 'UTF-8') ?> (@<?= htmlspecialchars($latestOrder['username'], ENT_QUOTES, 'UTF-8') ?>)</p>
              <p class="addr-text"><?= htmlspecialchars($latestOrder['delivery_address'], ENT_QUOTES, 'UTF-8') ?></p>

              <div class="tracking-courier-box">
                <div>
                  <span class="meta-label">LOGISTICS PARTNER</span>
                  <p class="meta-val">BlueDart Air Priority Express</p>
                </div>
                <div>
                  <span class="meta-label">WAYBILL NO.</span>
                  <p class="meta-val tracking-code"><?= htmlspecialchars($latestOrder['waybill_no'], ENT_QUOTES, 'UTF-8') ?></p>
                </div>
              </div>
            </div>

          </div>

        </section>

        <!-- Previous Orders History Section -->
        <?php if (!empty($previousOrders)): ?>
          <section class="past-orders-section">
            <h3 class="section-heading"><i class="fa-solid fa-clock-rotate-left"></i> Order History</h3>

            <div class="past-orders-list">
              <?php foreach ($previousOrders as $ord): ?>
                <?php
                  $ordPaidOnline = (strcasecmp($ord['payment_method'], 'Cash') !== 0);
                  $ordInvoiceHref = 'Checkout.php?package_id=' . (int)$ord['package_id'] . '&bill_no=' . urlencode($ord['bill_no']);
                  $ordBuildHref = 'Selected Products.php?package_id=' . (int)$ord['package_id'];
                ?>
                <div class="past-order-row">
                  <div class="past-thumb">
                    <img
                      src="<?= htmlspecialchars($ord['package_img'], ENT_QUOTES, 'UTF-8') ?>"
                      alt="<?= htmlspecialchars($ord['package_name'], ENT_QUOTES, 'UTF-8') ?>"
                      onerror="this.onerror=null;this.src='src/Images/Packages/gaming-pc.png';"
                    >
                  </div>
                  <div class="past-meta">
                    <h5><?= htmlspecialchars($ord['package_name'], ENT_QUOTES, 'UTF-8') ?></h5>
                    <small>
                      Bill #<?= htmlspecialchars($ord['bill_no'], ENT_QUOTES, 'UTF-8') ?> ·
                      Ordered on <?= htmlspecialchars($ord['placed_date'], ENT_QUOTES, 'UTF-8') ?> ·
                      <?= htmlspecialchars($ord['payment_method'], ENT_QUOTES, 'UTF-8') ?>
                    </small>
                  </div>
                  <div class="past-price"><?= htmlspecialchars($ord['total_price_formatted'], ENT_QUOTES, 'UTF-8') ?></div>
                  <div class="past-badge <?= $ordPaidOnline ? 'status-delivered' : 'status-cod' ?>">
                    <?= htmlspecialchars($ord['payment_status'], ENT_QUOTES, 'UTF-8') ?>
                  </div>
                  <div class="past-row-actions">
                    <?php if ($ord['package_id'] > 0): ?>
                      <a href="<?= htmlspecialchars($ordBuildHref, ENT_QUOTES, 'UTF-8') ?>" class="btn-invoice">
                        <i class="fa-solid fa-eye"></i> View
                      </a>
                    <?php endif; ?>
                    <?php if ($ordPaidOnline): ?>
                      <a href="<?= htmlspecialchars($ordInvoiceHref, ENT_QUOTES, 'UTF-8') ?>" class="btn-invoice btn-invoice-accent">
                        <i class="fa-solid fa-file-arrow-down"></i> Invoice
                      </a>
                    <?php endif; ?>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
          </section>
        <?php endif; ?>

      <?php else: ?>
        <!-- Empty State -->
        <section class="empty-orders-card" id="emptyOrdersCard">
          <div class="empty-orders-icon"><i class="fa-solid fa-box-open"></i></div>
          <h3>No Orders Yet</h3>
          <p>Once you build a custom PC and complete checkout on the Billing page, your ordered package will appear here for live tracking.</p>
          <a href="CPU.php" class="btn-start-build">
            <i class="fa-solid fa-microchip"></i> Build Your PC Now
          </a>
        </section>
      <?php endif; ?>
    </div>

  </main>

  <!-- ================= Footer ================= -->
  <footer class="site-footer">
    <div class="wrap foot-bottom">
      <span>&copy; 2026 HAVA Builders. All rights reserved.</span>
      <span>Live Telemetry &amp; Tracking System</span>
    </div>
  </footer>

  <script src="My Orders.js?v=2"></script>
</body>
</html>