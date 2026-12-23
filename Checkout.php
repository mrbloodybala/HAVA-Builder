<?php
session_start();
mysqli_report(MYSQLI_REPORT_OFF);

$host = "localhost";
$username = "root";
$password = "1ji4sqxwvD.";
$dbname = "pc_builder";

// Resolve logged-in username from PHP session
$sessionUsername = '';
if (!empty($_SESSION['user']['username'])) {
    $sessionUsername = (string)$_SESSION['user']['username'];
} elseif (!empty($_SESSION['username'])) {
    $sessionUsername = (string)$_SESSION['username'];
}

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

/* --------------------------------------------------------------------------
   AJAX ENDPOINT: RECORD PAYMENT IN `orders` TABLE
   -------------------------------------------------------------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_GET['action'] ?? '') === 'confirm_payment') {
    header('Content-Type: application/json; charset=utf-8');
    $payload = json_decode(file_get_contents('php://input'), true);

    if (!is_array($payload)) {
        echo json_encode(['success' => false, 'message' => 'Invalid request payload.']);
        exit;
    }

    $paymentMethod = trim((string)($payload['payment_method'] ?? ''));
    $allowedMethods = ['Cash', 'Gpay', 'Credit Card'];
    if (!in_array($paymentMethod, $allowedMethods, true)) {
        echo json_encode(['success' => false, 'message' => 'Invalid payment method.']);
        exit;
    }

    $orderUser = $sessionUsername !== '' ? $sessionUsername : trim((string)($payload['username'] ?? 'guest'));
    $orderAddress = trim((string)($payload['address'] ?? ''));
    $packageId = (int)($payload['package_id'] ?? 0);
    $packageName = trim((string)($payload['package_name'] ?? 'Custom PC Build'));
    $totalPrice = max(0, (int)($payload['total_price'] ?? 0));
    $paymentStatus = ($paymentMethod === 'Cash') ? 'Cash on Delivery' : 'Paid';
    $billNo = 'HAVA-' . date('Ymd') . '-' . strtoupper(substr(md5(uniqid('', true)), 0, 5));

    $conn = @new mysqli($host, $username, $password, $dbname);
    if ($conn && !$conn->connect_error) {
        $conn->set_charset("utf8mb4");
        $conn->query("CREATE TABLE IF NOT EXISTS orders (
            id INT AUTO_INCREMENT PRIMARY KEY,
            bill_no VARCHAR(50) NOT NULL,
            username VARCHAR(100) NOT NULL,
            package_id INT NOT NULL DEFAULT 0,
            package_name VARCHAR(255) NOT NULL DEFAULT '',
            delivery_address TEXT,
            payment_method VARCHAR(30) NOT NULL,
            payment_status VARCHAR(40) NOT NULL,
            total_price INT NOT NULL DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $stmt = $conn->prepare(
            "INSERT INTO orders (bill_no, username, package_id, package_name, delivery_address, payment_method, payment_status, total_price)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
        );
        if ($stmt) {
            $stmt->bind_param(
                "ssissssi",
                $billNo,
                $orderUser,
                $packageId,
                $packageName,
                $orderAddress,
                $paymentMethod,
                $paymentStatus,
                $totalPrice
            );
            $stmt->execute();
            $stmt->close();
        }
        $conn->close();
    }

    echo json_encode([
        'success' => true,
        'bill_no' => $billNo,
        'payment_method' => $paymentMethod,
        'payment_status' => $paymentStatus,
        'download_pdf' => ($paymentMethod !== 'Cash'),
        'message' => ($paymentMethod === 'Cash')
            ? 'Order confirmed with Cash on Delivery!'
            : "Payment successful via {$paymentMethod}! Downloading Billing.pdf..."
    ]);
    exit;
}

/* --------------------------------------------------------------------------
   LOAD BILL DATA FROM MySQL (`selected_packages` + `users`)
   -------------------------------------------------------------------------- */
$packageId = isset($_GET['package_id']) ? (int)$_GET['package_id'] : 0;
$billUsername = $sessionUsername;
$billAddress = '';
$billAddressLabel = '';
$packageName = '';
$items = [];
$grandTotal = 0;

$conn = @new mysqli($host, $username, $password, $dbname);
if ($conn && !$conn->connect_error) {
    $conn->set_charset("utf8mb4");

    // 1. Load selected package components
    $tblPkg = $conn->query("SHOW TABLES LIKE 'selected_packages'");
    if ($tblPkg && $tblPkg->num_rows > 0) {
        $pkgRow = null;
        if ($packageId > 0) {
            $stmt = $conn->prepare("SELECT * FROM selected_packages WHERE id = ? LIMIT 1");
            if ($stmt) {
                $stmt->bind_param("i", $packageId);
                $stmt->execute();
                $res = $stmt->get_result();
                $pkgRow = $res->fetch_assoc() ?: null;
                $stmt->close();
            }
        } elseif ($billUsername !== '') {
            $stmt = $conn->prepare("SELECT * FROM selected_packages WHERE username = ? ORDER BY id DESC LIMIT 1");
            if ($stmt) {
                $stmt->bind_param("s", $billUsername);
                $stmt->execute();
                $res = $stmt->get_result();
                $pkgRow = $res->fetch_assoc() ?: null;
                $stmt->close();
            }
        }

        if ($pkgRow) {
            $packageId = (int)$pkgRow['id'];
            $packageName = (string)($pkgRow['package_name'] ?? '');
            if ($billUsername === '' && !empty($pkgRow['username'])) {
                $billUsername = (string)$pkgRow['username'];
            }

            $map = [
                ['label' => 'CPU',          'name' => $pkgRow['selected_cpu_product_name'] ?? '',          'qty' => 1, 'unit' => (int)($pkgRow['selected_cpu_product_numericprice'] ?? 0),          'total' => (int)($pkgRow['selected_cpu_product_numericprice'] ?? 0)],
                ['label' => 'GPU',          'name' => $pkgRow['selected_gpu_product_name'] ?? '',          'qty' => 1, 'unit' => (int)($pkgRow['selected_gpu_product_numericprice'] ?? 0),          'total' => (int)($pkgRow['selected_gpu_product_numericprice'] ?? 0)],
                ['label' => 'Motherboard',  'name' => $pkgRow['selected_motherboard_product_name'] ?? '',  'qty' => 1, 'unit' => (int)($pkgRow['selected_motherboard_product_numericprice'] ?? 0),  'total' => (int)($pkgRow['selected_motherboard_product_numericprice'] ?? 0)],
                ['label' => 'RAM',          'name' => $pkgRow['selected_ram_product_name'] ?? '',          'qty' => 1, 'unit' => (int)($pkgRow['selected_ram_product_numericprice'] ?? 0),          'total' => (int)($pkgRow['selected_ram_product_numericprice'] ?? 0)],
                ['label' => 'SSD',          'name' => $pkgRow['selected_ssd_product_name'] ?? '',          'qty' => max(1, (int)($pkgRow['selected_ssd_product_qty'] ?? 1)),                       'unit' => (int)($pkgRow['selected_ssd_product_numericprice'] ?? 0),          'total' => (int)($pkgRow['selected_ssd_product_total_price'] ?? 0)],
                ['label' => 'HDD',          'name' => $pkgRow['selected_hdd_product_name'] ?? '',          'qty' => max(1, (int)($pkgRow['selected_hdd_product_qty'] ?? 1)),                       'unit' => (int)($pkgRow['selected_hdd_product_numericprice'] ?? 0),          'total' => (int)($pkgRow['selected_hdd_product_total_price'] ?? 0)],
                ['label' => 'CPU Cooler',   'name' => $pkgRow['selected_cpucooler_product_name'] ?? '',    'qty' => 1, 'unit' => (int)($pkgRow['selected_cpucooler_product_numericprice'] ?? 0),    'total' => (int)($pkgRow['selected_cpucooler_product_numericprice'] ?? 0)],
                ['label' => 'PSU',          'name' => $pkgRow['selected_psu_product_name'] ?? '',          'qty' => 1, 'unit' => (int)($pkgRow['selected_psu_product_numericprice'] ?? 0),          'total' => (int)($pkgRow['selected_psu_product_numericprice'] ?? 0)],
                ['label' => 'Cabinet',      'name' => $pkgRow['selected_cabinet_product_name'] ?? '',      'qty' => 1, 'unit' => (int)($pkgRow['selected_cabinet_product_numericprice'] ?? 0),      'total' => (int)($pkgRow['selected_cabinet_product_numericprice'] ?? 0)],
                ['label' => 'Cabinet Fans', 'name' => $pkgRow['selected_cabinetfans_product_name'] ?? '',  'qty' => max(1, (int)($pkgRow['selected_cabinetfans_product_qty'] ?? 1)),               'unit' => (int)($pkgRow['selected_cabinetfans_product_numericprice'] ?? 0),  'total' => (int)($pkgRow['selected_cabinetfans_product_total_price'] ?? 0)],
            ];

            foreach ($map as $entry) {
                $cleanName = trim((string)$entry['name']);
                if ($cleanName === '') continue;
                $lineTotal = $entry['total'] > 0 ? $entry['total'] : ($entry['unit'] * $entry['qty']);
                $items[] = [
                    'category' => $entry['label'],
                    'name' => $cleanName,
                    'qty' => $entry['qty'],
                    'price' => $lineTotal,
                ];
                $grandTotal += $lineTotal;
            }

            if ((int)$pkgRow['total_price'] > 0) {
                $grandTotal = (int)$pkgRow['total_price'];
            }
        }
    }

    // 2. Load User Address from `users` table
    if ($billUsername !== '' && $billUsername !== 'guest') {
        $stmtUser = $conn->prepare("SELECT username, address_label, address FROM users WHERE username = ? LIMIT 1");
        if ($stmtUser) {
            $stmtUser->bind_param("s", $billUsername);
            $stmtUser->execute();
            $resUser = $stmtUser->get_result();
            if ($uRow = $resUser->fetch_assoc()) {
                $billUsername = (string)$uRow['username'];
                $billAddressLabel = trim((string)($uRow['address_label'] ?? ''));
                $billAddress = trim((string)($uRow['address'] ?? ''));
            }
            $stmtUser->close();
        }
    }

    $conn->close();
}

$displayUsername = $billUsername !== '' ? $billUsername : 'Guest';
$displayAddress = $billAddress !== ''
    ? (($billAddressLabel !== '' ? '[' . $billAddressLabel . '] ' : '') . $billAddress)
    : 'Not updated (Add your address in Home -> Account -> Edit Address)';
$billDate = date('d-m-Y');
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link rel="icon" type="image/x-icon" href="src/Images/Title Icon/favicon.ico">
  <title>Payment Bill — HAVA Builders</title>
  <link rel="stylesheet" href="Checkout.css?v=1">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
  <!-- html2pdf.js for direct Billing.pdf download -->
  <script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js" defer></script>
</head>

<body>
  <!-- Top Bar (Not included inside A4 PDF) -->
  <div class="page-top-bar no-print">
    <a href="Selected Products.php<?= $packageId > 0 ? '?package_id=' . $packageId : '' ?>" class="top-nav-btn">
      <i class="fa-solid fa-arrow-left"></i> Back to Selected Products
    </a>
    <a href="Index.php" class="top-nav-btn">
      <i class="fa-solid fa-house"></i> Home
    </a>
  </div>

  <!-- Centered A4 Sheet Container -->
  <main class="a4-stage">
    <section class="a4-sheet" id="billingSheet" aria-label="Payment Bill A4 Sheet">

      <!-- Prototype Heading: PAYMENT BILL -->
      <header class="bill-header">
        <div class="bill-brand-row">
          <img src="src/Images/Logo/emblem-polished.png" alt="HAVA Builders" class="bill-logo" onerror="this.style.display='none';">
          <div class="bill-title-wrap">
            <h1>PAYMENT BILL</h1>
            <span class="bill-title-underline"></span>
          </div>
          <div class="bill-meta-right">
            <div>Date: <strong><?= htmlspecialchars($billDate, ENT_QUOTES, 'UTF-8') ?></strong></div>
            <div id="billNoLine" style="display: none;">Bill No: <strong id="billNoValue"></strong></div>
          </div>
        </div>
      </header>

      <!-- From (username) & TO: HAVA Builders -->
      <div class="bill-party-row">
        <div class="party-field">
          <span class="field-label">From:</span>
          <span class="field-value" id="billUsername"><?= htmlspecialchars($displayUsername, ENT_QUOTES, 'UTF-8') ?></span>
        </div>
        <div class="party-field party-right">
          <span class="field-label">TO:</span>
          <span class="field-value">HAVA Builders</span>
        </div>
      </div>

      <!-- Delivered address : (Address) -->
      <div class="bill-address-row">
        <span class="field-label">Delivered address :</span>
        <span class="field-value address-value" id="billAddress"><?= htmlspecialchars($displayAddress, ENT_QUOTES, 'UTF-8') ?></span>
      </div>

      <!-- Optional Package Name + Payment Status Line (Visible when set / paid) -->
      <div class="bill-subinfo-row">
        <div id="billPkgNameWrap" style="<?= $packageName !== '' ? '' : 'display:none;' ?>">
          <span class="sub-label">Package:</span>
          <strong id="billPackageName"><?= htmlspecialchars($packageName, ENT_QUOTES, 'UTF-8') ?></strong>
        </div>
        <div id="billPaymentBadge" class="bill-payment-badge" style="display: none;"></div>
      </div>

      <!-- Prototype Table: S. No | Product Name | Qty | Price -->
      <div class="bill-table-wrap">
        <table class="bill-table" id="billTable">
          <thead>
            <tr>
              <th class="col-sno">S. No</th>
              <th class="col-name">Product Name</th>
              <th class="col-qty">Qty</th>
              <th class="col-price">Price</th>
            </tr>
          </thead>
          <tbody id="billTableBody">
            <?php
              $minRows = 10;
              $rowCount = max($minRows, count($items));
              for ($i = 0; $i < $rowCount; $i++):
                $item = $items[$i] ?? null;
            ?>
              <tr>
                <td class="col-sno"><?= $item ? ($i + 1) : '&nbsp;' ?></td>
                <td class="col-name">
                  <?php if ($item): ?>
                    <span class="item-cat-tag"><?= htmlspecialchars($item['category'], ENT_QUOTES, 'UTF-8') ?></span>
                    <?= htmlspecialchars($item['name'], ENT_QUOTES, 'UTF-8') ?>
                  <?php else: ?>
                    &nbsp;
                  <?php endif; ?>
                </td>
                <td class="col-qty"><?= $item ? (int)$item['qty'] : '&nbsp;' ?></td>
                <td class="col-price"><?= $item ? htmlspecialchars(formatINR((int)$item['price']), ENT_QUOTES, 'UTF-8') : '&nbsp;' ?></td>
              </tr>
            <?php endfor; ?>
          </tbody>
        </table>
      </div>

      <!-- Total price : [ Value Box ] -->
      <div class="bill-total-row">
        <span class="total-text">Total price</span>
        <div class="total-amount-box" id="billTotalPrice"><?= htmlspecialchars(formatINR($grandTotal), ENT_QUOTES, 'UTF-8') ?></div>
      </div>

      <!-- Status Message (shown after choosing Cash / Gpay / Credit Card) -->
      <div id="paymentNotice" class="payment-notice no-print" role="status" aria-live="polite" style="display: none;"></div>

      <!-- Prototype Pay Button & 3 Payment Options (Hidden inside Downloaded PDF) -->
      <div class="pay-controls-area no-print" id="payControlsArea" data-html2canvas-ignore="true">
        <button type="button" class="pay-trigger-btn" id="btnPay" aria-expanded="false" aria-controls="paymentOptionsBox">
          Pay <i class="fa-solid fa-chevron-down" id="payChevron"></i>
        </button>

        <div class="payment-options-box" id="paymentOptionsBox" aria-hidden="true">
          <button type="button" class="payment-option-btn" data-method="Cash">
            <i class="fa-solid fa-money-bill-wave"></i>
            <span>Cash</span>
          </button>
          <button type="button" class="payment-option-btn" data-method="Gpay">
            <i class="fa-brands fa-google-pay"></i>
            <span>Gpay</span>
          </button>
          <button type="button" class="payment-option-btn" data-method="Credit Card">
            <i class="fa-regular fa-credit-card"></i>
            <span>Credit Card</span>
          </button>
        </div>
      </div>

      <!-- Clean Footer Signature inside A4 PDF -->
      <footer class="bill-sheet-footer">
        <span>Thank you for choosing HAVA Builders — Sholinganallur 158, Chennai, Tamil Nadu</span>
        <span>Computer Generated Invoice</span>
      </footer>

    </section>
  </main>

  <script>
    window.BILL_SERVER_DATA = <?= json_encode([
      'package_id' => $packageId,
      'package_name' => $packageName,
      'username' => $billUsername,
      'address' => $billAddress,
      'address_label' => $billAddressLabel,
      'items' => $items,
      'total_price' => $grandTotal,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
  </script>
  <script src="Checkout.js?v=1"></script>
</body>
</html>