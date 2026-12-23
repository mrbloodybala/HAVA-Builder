<?php
session_start();
mysqli_report(MYSQLI_REPORT_OFF);

$host = "localhost";
$username = "root";
$password = "";
$dbname = "pc_builder";

// Resolve logged-in username from PHP session
$sessionUsername = '';
if (!empty($_SESSION['user']['username'])) {
    $sessionUsername = (string)$_SESSION['user']['username'];
} elseif (!empty($_SESSION['username'])) {
    $sessionUsername = (string)$_SESSION['username'];
}

function resolveComponentImage(mysqli $conn, string $table, string $idCol, string $nameCol, string $imgCol, int $prodId, string $prodName, array $folders): string {
    $dbImg = '';
    $tblCheck = $conn->query("SHOW TABLES LIKE '" . $conn->real_escape_string($table) . "'");
    if ($tblCheck && $tblCheck->num_rows > 0) {
        if ($prodName !== '') {
            $stmt = $conn->prepare("SELECT `$imgCol` FROM `$table` WHERE `$nameCol` = ? LIMIT 1");
            if ($stmt) {
                $stmt->bind_param("s", $prodName);
                $stmt->execute();
                $res = $stmt->get_result();
                if ($row = $res->fetch_assoc()) {
                    $dbImg = (string)($row[$imgCol] ?? '');
                }
                $stmt->close();
            }
        }
        if ($dbImg === '' && $prodId > 0) {
            $stmt = $conn->prepare("SELECT `$imgCol` FROM `$table` WHERE `$idCol` = ? LIMIT 1");
            if ($stmt) {
                $stmt->bind_param("i", $prodId);
                $stmt->execute();
                $res = $stmt->get_result();
                if ($row = $res->fetch_assoc()) {
                    $dbImg = (string)($row[$imgCol] ?? '');
                }
                $stmt->close();
            }
        }
    }

    $filename = basename(str_replace('\\', '/', $dbImg));
    if ($filename !== '') {
        foreach ($folders as $folder) {
            if (file_exists(__DIR__ . '/' . $folder . $filename)) {
                return $folder . $filename;
            }
        }
    }

    // Fallback: match by product name in local folders
    if ($prodName !== '') {
        foreach ($folders as $folder) {
            foreach (['.webp', '.png', '.jpg', '.jpeg'] as $ext) {
                if (file_exists(__DIR__ . '/' . $folder . $prodName . $ext)) {
                    return $folder . $prodName . $ext;
                }
            }
        }
    }

    return ($filename !== '' && !empty($folders)) ? ($folders[0] . $filename) : '';
}

$action = $_GET['action'] ?? '';

/* --------------------------------------------------------------------------
   API 1: GET SAVED PACKAGES FOR INDEX.PHP SAVED POPUP (GRID VIEW)
   -------------------------------------------------------------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'GET' && $action === 'get_saved_packages') {
    header('Content-Type: application/json; charset=utf-8');

    $targetUser = $sessionUsername !== '' ? $sessionUsername : trim((string)($_GET['username'] ?? ''));
    if ($targetUser === '') {
        echo json_encode(['success' => true, 'packages' => []]);
        exit;
    }

    $conn = @new mysqli($host, $username, $password, $dbname);
    if (!$conn || $conn->connect_error) {
        echo json_encode(['success' => false, 'packages' => [], 'message' => 'Database connection failed.']);
        exit;
    }
    $conn->set_charset("utf8mb4");

    $tblCheck = $conn->query("SHOW TABLES LIKE 'selected_packages'");
    if (!$tblCheck || $tblCheck->num_rows === 0) {
        $conn->close();
        echo json_encode(['success' => true, 'packages' => []]);
        exit;
    }

    $packages = [];
    $stmt = $conn->prepare(
        "SELECT id, package_name, package_img, selected_cpu_product_name, selected_gpu_product_name, total_price
         FROM selected_packages
         WHERE username = ?
         ORDER BY id DESC"
    );
    if ($stmt) {
        $stmt->bind_param("s", $targetUser);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $packages[] = [
                'id' => (int)$row['id'],
                'package_name' => (string)$row['package_name'],
                'package_img' => (string)$row['package_img'],
                'cpu_name' => (string)$row['selected_cpu_product_name'],
                'gpu_name' => (string)$row['selected_gpu_product_name'],
                'total_price' => (int)$row['total_price'],
            ];
        }
        $stmt->close();
    }

    $conn->close();
    echo json_encode(['success' => true, 'packages' => $packages]);
    exit;
}

/* --------------------------------------------------------------------------
   API 2: DELETE SINGLE SAVED PACKAGE
   -------------------------------------------------------------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'delete_package') {
    header('Content-Type: application/json; charset=utf-8');
    $payload = json_decode(file_get_contents('php://input'), true);
    $pkgId = (int)($payload['package_id'] ?? 0);
    $targetUser = $sessionUsername !== '' ? $sessionUsername : trim((string)($payload['username'] ?? ''));

    if ($pkgId <= 0 || $targetUser === '') {
        echo json_encode(['success' => false, 'message' => 'Invalid package ID or user.']);
        exit;
    }

    $conn = @new mysqli($host, $username, $password, $dbname);
    if (!$conn || $conn->connect_error) {
        echo json_encode(['success' => false, 'message' => 'Database connection failed.']);
        exit;
    }
    $conn->set_charset("utf8mb4");

    $stmt = $conn->prepare("DELETE FROM selected_packages WHERE id = ? AND username = ?");
    if ($stmt) {
        $stmt->bind_param("is", $pkgId, $targetUser);
        $ok = $stmt->execute();
        $stmt->close();
        $conn->close();
        echo json_encode(['success' => (bool)$ok]);
        exit;
    }

    $conn->close();
    echo json_encode(['success' => false]);
    exit;
}

/* --------------------------------------------------------------------------
   API 3: CLEAR ALL SAVED PACKAGES FOR USER
   -------------------------------------------------------------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'clear_saved_packages') {
    header('Content-Type: application/json; charset=utf-8');
    $payload = json_decode(file_get_contents('php://input'), true);
    $targetUser = $sessionUsername !== '' ? $sessionUsername : trim((string)($payload['username'] ?? ''));

    if ($targetUser === '') {
        echo json_encode(['success' => false]);
        exit;
    }

    $conn = @new mysqli($host, $username, $password, $dbname);
    if (!$conn || $conn->connect_error) {
        echo json_encode(['success' => false]);
        exit;
    }
    $conn->set_charset("utf8mb4");

    $stmt = $conn->prepare("DELETE FROM selected_packages WHERE username = ?");
    if ($stmt) {
        $stmt->bind_param("s", $targetUser);
        $ok = $stmt->execute();
        $stmt->close();
        $conn->close();
        echo json_encode(['success' => (bool)$ok]);
        exit;
    }

    $conn->close();
    echo json_encode(['success' => false]);
    exit;
}

/* --------------------------------------------------------------------------
   API 4: SAVE / UPDATE PACKAGE IN selected_packages
   -------------------------------------------------------------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'save_package') {
    header('Content-Type: application/json; charset=utf-8');

    $rawBody = file_get_contents('php://input');
    $payload = json_decode($rawBody, true);

    if (!is_array($payload)) {
        echo json_encode(['success' => false, 'message' => 'Invalid request payload.']);
        exit;
    }

    $user = $sessionUsername !== '' ? $sessionUsername : trim((string)($payload['username'] ?? 'guest'));
    if ($user === '') {
        $user = 'guest';
    }

    $packageName = trim((string)($payload['package_name'] ?? ''));
    if ($packageName === '') {
        echo json_encode(['success' => false, 'message' => 'Please enter a Package Name before saving.']);
        exit;
    }

    $packageImg = trim((string)($payload['package_img'] ?? ''));

    $cpuId    = (int)($payload['cpu']['id'] ?? 0);
    $cpuName  = trim((string)($payload['cpu']['name'] ?? ''));
    $cpuPrice = max(0, (int)($payload['cpu']['numeric_price'] ?? 0));

    $gpuId    = (int)($payload['gpu']['id'] ?? 0);
    $gpuName  = trim((string)($payload['gpu']['name'] ?? ''));
    $gpuPrice = max(0, (int)($payload['gpu']['numeric_price'] ?? 0));

    $moboId    = (int)($payload['motherboard']['id'] ?? 0);
    $moboName  = trim((string)($payload['motherboard']['name'] ?? ''));
    $moboPrice = max(0, (int)($payload['motherboard']['numeric_price'] ?? 0));

    $ramId    = (int)($payload['ram']['id'] ?? 0);
    $ramName  = trim((string)($payload['ram']['name'] ?? ''));
    $ramPrice = max(0, (int)($payload['ram']['numeric_price'] ?? 0));

    $ssdId    = (int)($payload['ssd']['id'] ?? 0);
    $ssdName  = trim((string)($payload['ssd']['name'] ?? ''));
    $ssdPrice = max(0, (int)($payload['ssd']['numeric_price'] ?? 0));
    $ssdQty   = $ssdId > 0 ? max(1, (int)($payload['ssd']['qty'] ?? 1)) : 0;
    $ssdTotal = $ssdPrice * $ssdQty;

    $hddId    = (int)($payload['hdd']['id'] ?? 0);
    $hddName  = trim((string)($payload['hdd']['name'] ?? ''));
    $hddPrice = max(0, (int)($payload['hdd']['numeric_price'] ?? 0));
    $hddQty   = $hddId > 0 ? max(1, (int)($payload['hdd']['qty'] ?? 1)) : 0;
    $hddTotal = $hddPrice * $hddQty;

    $coolerId    = (int)($payload['cpucooler']['id'] ?? 0);
    $coolerName  = trim((string)($payload['cpucooler']['name'] ?? ''));
    $coolerPrice = max(0, (int)($payload['cpucooler']['numeric_price'] ?? 0));

    $psuId    = (int)($payload['psu']['id'] ?? 0);
    $psuName  = trim((string)($payload['psu']['name'] ?? ''));
    $psuPrice = max(0, (int)($payload['psu']['numeric_price'] ?? 0));

    $cabId    = (int)($payload['cabinet']['id'] ?? 0);
    $cabName  = trim((string)($payload['cabinet']['name'] ?? ''));
    $cabPrice = max(0, (int)($payload['cabinet']['numeric_price'] ?? 0));

    $fansId    = (int)($payload['cabinetfans']['id'] ?? 0);
    $fansName  = trim((string)($payload['cabinetfans']['name'] ?? ''));
    $fansPrice = max(0, (int)($payload['cabinetfans']['numeric_price'] ?? 0));
    $fansQty   = $fansId > 0 ? max(1, (int)($payload['cabinetfans']['qty'] ?? 1)) : 0;
    $fansTotal = $fansPrice * $fansQty;

    if ($packageImg === '') {
        $packageImg = trim((string)($payload['cabinet']['img'] ?? 'src/Images/Packages/gaming-pc.png'));
    }

    $totalPrice = $cpuPrice + $gpuPrice + $moboPrice + $ramPrice
                + $ssdTotal + $hddTotal
                + $coolerPrice + $psuPrice + $cabPrice + $fansTotal;

    $conn = @new mysqli($host, $username, $password, $dbname);
    if (!$conn || $conn->connect_error) {
        echo json_encode(['success' => false, 'message' => 'Database connection failed. Check MySQL server.']);
        exit;
    }
    $conn->set_charset("utf8mb4");

    $createSql = "CREATE TABLE IF NOT EXISTS selected_packages (
      id INT AUTO_INCREMENT PRIMARY KEY,
      username VARCHAR(100) NOT NULL,
      package_name VARCHAR(255) NOT NULL,
      package_img VARCHAR(255) NOT NULL DEFAULT '',
      selected_cpu_product_id INT NOT NULL DEFAULT 0,
      selected_cpu_product_name VARCHAR(255) NOT NULL DEFAULT '',
      selected_cpu_product_numericprice INT NOT NULL DEFAULT 0,
      selected_gpu_product_id INT NOT NULL DEFAULT 0,
      selected_gpu_product_name VARCHAR(255) NOT NULL DEFAULT '',
      selected_gpu_product_numericprice INT NOT NULL DEFAULT 0,
      selected_motherboard_product_id INT NOT NULL DEFAULT 0,
      selected_motherboard_product_name VARCHAR(255) NOT NULL DEFAULT '',
      selected_motherboard_product_numericprice INT NOT NULL DEFAULT 0,
      selected_ram_product_id INT NOT NULL DEFAULT 0,
      selected_ram_product_name VARCHAR(255) NOT NULL DEFAULT '',
      selected_ram_product_numericprice INT NOT NULL DEFAULT 0,
      selected_ssd_product_id INT NOT NULL DEFAULT 0,
      selected_ssd_product_name VARCHAR(255) NOT NULL DEFAULT '',
      selected_ssd_product_numericprice INT NOT NULL DEFAULT 0,
      selected_ssd_product_qty INT NOT NULL DEFAULT 0,
      selected_ssd_product_total_price INT NOT NULL DEFAULT 0,
      selected_hdd_product_id INT NOT NULL DEFAULT 0,
      selected_hdd_product_name VARCHAR(255) NOT NULL DEFAULT '',
      selected_hdd_product_numericprice INT NOT NULL DEFAULT 0,
      selected_hdd_product_qty INT NOT NULL DEFAULT 0,
      selected_hdd_product_total_price INT NOT NULL DEFAULT 0,
      selected_cpucooler_product_id INT NOT NULL DEFAULT 0,
      selected_cpucooler_product_name VARCHAR(255) NOT NULL DEFAULT '',
      selected_cpucooler_product_numericprice INT NOT NULL DEFAULT 0,
      selected_psu_product_id INT NOT NULL DEFAULT 0,
      selected_psu_product_name VARCHAR(255) NOT NULL DEFAULT '',
      selected_psu_product_numericprice INT NOT NULL DEFAULT 0,
      selected_cabinet_product_id INT NOT NULL DEFAULT 0,
      selected_cabinet_product_name VARCHAR(255) NOT NULL DEFAULT '',
      selected_cabinet_product_numericprice INT NOT NULL DEFAULT 0,
      selected_cabinetfans_product_id INT NOT NULL DEFAULT 0,
      selected_cabinetfans_product_name VARCHAR(255) NOT NULL DEFAULT '',
      selected_cabinetfans_product_numericprice INT NOT NULL DEFAULT 0,
      selected_cabinetfans_product_qty INT NOT NULL DEFAULT 0,
      selected_cabinetfans_product_total_price INT NOT NULL DEFAULT 0,
      total_price INT NOT NULL DEFAULT 0
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

    if (!$conn->query($createSql)) {
        echo json_encode(['success' => false, 'message' => 'Failed to initialize selected_packages table.']);
        $conn->close();
        exit;
    }

    $existingId = (int)($payload['existing_package_id'] ?? 0);

    if ($existingId > 0) {
        $sql = "UPDATE selected_packages SET
            username = ?, package_name = ?, package_img = ?,
            selected_cpu_product_id = ?, selected_cpu_product_name = ?, selected_cpu_product_numericprice = ?,
            selected_gpu_product_id = ?, selected_gpu_product_name = ?, selected_gpu_product_numericprice = ?,
            selected_motherboard_product_id = ?, selected_motherboard_product_name = ?, selected_motherboard_product_numericprice = ?,
            selected_ram_product_id = ?, selected_ram_product_name = ?, selected_ram_product_numericprice = ?,
            selected_ssd_product_id = ?, selected_ssd_product_name = ?, selected_ssd_product_numericprice = ?, selected_ssd_product_qty = ?, selected_ssd_product_total_price = ?,
            selected_hdd_product_id = ?, selected_hdd_product_name = ?, selected_hdd_product_numericprice = ?, selected_hdd_product_qty = ?, selected_hdd_product_total_price = ?,
            selected_cpucooler_product_id = ?, selected_cpucooler_product_name = ?, selected_cpucooler_product_numericprice = ?,
            selected_psu_product_id = ?, selected_psu_product_name = ?, selected_psu_product_numericprice = ?,
            selected_cabinet_product_id = ?, selected_cabinet_product_name = ?, selected_cabinet_product_numericprice = ?,
            selected_cabinetfans_product_id = ?, selected_cabinetfans_product_name = ?, selected_cabinetfans_product_numericprice = ?, selected_cabinetfans_product_qty = ?, selected_cabinetfans_product_total_price = ?,
            total_price = ?
          WHERE id = ?";

        $stmt = $conn->prepare($sql);
        $types = 'sss' . 'isi' . 'isi' . 'isi' . 'isi' . 'isiii' . 'isiii' . 'isi' . 'isi' . 'isi' . 'isiii' . 'i' . 'i';
        $stmt->bind_param(
            $types,
            $user, $packageName, $packageImg,
            $cpuId, $cpuName, $cpuPrice,
            $gpuId, $gpuName, $gpuPrice,
            $moboId, $moboName, $moboPrice,
            $ramId, $ramName, $ramPrice,
            $ssdId, $ssdName, $ssdPrice, $ssdQty, $ssdTotal,
            $hddId, $hddName, $hddPrice, $hddQty, $hddTotal,
            $coolerId, $coolerName, $coolerPrice,
            $psuId, $psuName, $psuPrice,
            $cabId, $cabName, $cabPrice,
            $fansId, $fansName, $fansPrice, $fansQty, $fansTotal,
            $totalPrice,
            $existingId
        );

        if ($stmt->execute()) {
            echo json_encode([
                'success' => true,
                'package_id' => $existingId,
                'total_price' => $totalPrice,
                'message' => 'Package updated in Saved Builds!'
            ]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Update failed: ' . $stmt->error]);
        }
        $stmt->close();
        $conn->close();
        exit;
    }

    $placeholders = implode(', ', array_fill(0, 40, '?'));
    $sql = "INSERT INTO selected_packages (
        username, package_name, package_img,
        selected_cpu_product_id, selected_cpu_product_name, selected_cpu_product_numericprice,
        selected_gpu_product_id, selected_gpu_product_name, selected_gpu_product_numericprice,
        selected_motherboard_product_id, selected_motherboard_product_name, selected_motherboard_product_numericprice,
        selected_ram_product_id, selected_ram_product_name, selected_ram_product_numericprice,
        selected_ssd_product_id, selected_ssd_product_name, selected_ssd_product_numericprice, selected_ssd_product_qty, selected_ssd_product_total_price,
        selected_hdd_product_id, selected_hdd_product_name, selected_hdd_product_numericprice, selected_hdd_product_qty, selected_hdd_product_total_price,
        selected_cpucooler_product_id, selected_cpucooler_product_name, selected_cpucooler_product_numericprice,
        selected_psu_product_id, selected_psu_product_name, selected_psu_product_numericprice,
        selected_cabinet_product_id, selected_cabinet_product_name, selected_cabinet_product_numericprice,
        selected_cabinetfans_product_id, selected_cabinetfans_product_name, selected_cabinetfans_product_numericprice, selected_cabinetfans_product_qty, selected_cabinetfans_product_total_price,
        total_price
    ) VALUES ($placeholders)";

    $stmt = $conn->prepare($sql);
    $types = 'sss' . 'isi' . 'isi' . 'isi' . 'isi' . 'isiii' . 'isiii' . 'isi' . 'isi' . 'isi' . 'isiii' . 'i';
    $stmt->bind_param(
        $types,
        $user, $packageName, $packageImg,
        $cpuId, $cpuName, $cpuPrice,
        $gpuId, $gpuName, $gpuPrice,
        $moboId, $moboName, $moboPrice,
        $ramId, $ramName, $ramPrice,
        $ssdId, $ssdName, $ssdPrice, $ssdQty, $ssdTotal,
        $hddId, $hddName, $hddPrice, $hddQty, $hddTotal,
        $coolerId, $coolerName, $coolerPrice,
        $psuId, $psuName, $psuPrice,
        $cabId, $cabName, $cabPrice,
        $fansId, $fansName, $fansPrice, $fansQty, $fansTotal,
        $totalPrice
    );

    if ($stmt->execute()) {
        $newId = $stmt->insert_id;
        echo json_encode([
            'success' => true,
            'package_id' => $newId,
            'total_price' => $totalPrice,
            'message' => 'Package saved to Saved Builds!'
        ]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Save failed: ' . $stmt->error]);
    }

    $stmt->close();
    $conn->close();
    exit;
}

/* --------------------------------------------------------------------------
   LOAD SAVED PACKAGE WHEN OPENED VIA ?package_id=<id> FROM SAVED POPUP
   -------------------------------------------------------------------------- */
$loadedSavedPackage = null;
$requestedPkgId = isset($_GET['package_id']) ? (int)$_GET['package_id'] : 0;

if ($requestedPkgId > 0) {
    $pkgConn = @new mysqli($host, $username, $password, $dbname);
    if ($pkgConn && !$pkgConn->connect_error) {
        $pkgConn->set_charset("utf8mb4");
        $tblCheck = $pkgConn->query("SHOW TABLES LIKE 'selected_packages'");
        if ($tblCheck && $tblCheck->num_rows > 0) {
            $stmt = $pkgConn->prepare("SELECT * FROM selected_packages WHERE id = ? LIMIT 1");
            if ($stmt) {
                $stmt->bind_param("i", $requestedPkgId);
                $stmt->execute();
                $res = $stmt->get_result();
                if ($row = $res->fetch_assoc()) {
                    $coolerImg = resolveComponentImage(
                        $pkgConn, 'aircooler_products', 'id', 'aircooler_name', 'aircooler_img',
                        (int)$row['selected_cpucooler_product_id'], (string)$row['selected_cpucooler_product_name'],
                        ['src/Images/Air Cooler/', 'src/Images/AIO Cooler/', 'src/Images/CPU Cooler/']
                    );
                    if ($coolerImg === '' || !file_exists(__DIR__ . '/' . $coolerImg)) {
                        $coolerImg = resolveComponentImage(
                            $pkgConn, 'liquidcooler_products', 'id', 'liquidcooler_name', 'liquidcooler_img',
                            (int)$row['selected_cpucooler_product_id'], (string)$row['selected_cpucooler_product_name'],
                            ['src/Images/AIO Cooler/', 'src/Images/Liquid Cooler/', 'src/Images/Air Cooler/']
                        );
                    }

                    $buildItem = function (int $id, string $name, int $price, string $img, int $qty = 1) {
                        if ($id <= 0 && $name === '') return null;
                        return [
                            'id' => $id > 0 ? $id : 1,
                            'name' => $name,
                            'numeric_price' => $price,
                            'img' => $img,
                            'fallback_img' => '',
                            'qty' => max(1, $qty),
                        ];
                    };

                    $loadedSavedPackage = [
                        'id' => (int)$row['id'],
                        'package_name' => (string)$row['package_name'],
                        'package_img' => (string)$row['package_img'],
                        'cpu' => $buildItem(
                            (int)$row['selected_cpu_product_id'],
                            (string)$row['selected_cpu_product_name'],
                            (int)$row['selected_cpu_product_numericprice'],
                            resolveComponentImage($pkgConn, 'cpu_products', 'id', 'cpu_name', 'cpu_img', (int)$row['selected_cpu_product_id'], (string)$row['selected_cpu_product_name'], ['src/Images/CPU/'])
                        ),
                        'gpu' => $buildItem(
                            (int)$row['selected_gpu_product_id'],
                            (string)$row['selected_gpu_product_name'],
                            (int)$row['selected_gpu_product_numericprice'],
                            resolveComponentImage($pkgConn, 'gpu_products', 'id', 'gpu_name', 'gpu_img', (int)$row['selected_gpu_product_id'], (string)$row['selected_gpu_product_name'], ['src/Images/GPU/'])
                        ),
                        'motherboard' => $buildItem(
                            (int)$row['selected_motherboard_product_id'],
                            (string)$row['selected_motherboard_product_name'],
                            (int)$row['selected_motherboard_product_numericprice'],
                            resolveComponentImage($pkgConn, 'motherboard_products', 'id', 'motherboard_name', 'motherboard_img', (int)$row['selected_motherboard_product_id'], (string)$row['selected_motherboard_product_name'], ['src/Images/Motherboard/', 'src/Images/Motherboards/'])
                        ),
                        'ram' => $buildItem(
                            (int)$row['selected_ram_product_id'],
                            (string)$row['selected_ram_product_name'],
                            (int)$row['selected_ram_product_numericprice'],
                            resolveComponentImage($pkgConn, 'ram_products', 'id', 'ram_name', 'ram_img', (int)$row['selected_ram_product_id'], (string)$row['selected_ram_product_name'], ['src/Images/RAM/'])
                        ),
                        'ssd' => $buildItem(
                            (int)$row['selected_ssd_product_id'],
                            (string)$row['selected_ssd_product_name'],
                            (int)$row['selected_ssd_product_numericprice'],
                            resolveComponentImage($pkgConn, 'ssd_products', 'id', 'ssd_name', 'ssd_img', (int)$row['selected_ssd_product_id'], (string)$row['selected_ssd_product_name'], ['src/Images/SSD/', 'src/Images/Storage/']),
                            (int)$row['selected_ssd_product_qty']
                        ),
                        'hdd' => $buildItem(
                            (int)$row['selected_hdd_product_id'],
                            (string)$row['selected_hdd_product_name'],
                            (int)$row['selected_hdd_product_numericprice'],
                            resolveComponentImage($pkgConn, 'hdd_products', 'id', 'hdd_name', 'hdd_img', (int)$row['selected_hdd_product_id'], (string)$row['selected_hdd_product_name'], ['src/Images/HDD/', 'src/Images/Storage/']),
                            (int)$row['selected_hdd_product_qty']
                        ),
                        'cpucooler' => $buildItem(
                            (int)$row['selected_cpucooler_product_id'],
                            (string)$row['selected_cpucooler_product_name'],
                            (int)$row['selected_cpucooler_product_numericprice'],
                            $coolerImg
                        ),
                        'psu' => $buildItem(
                            (int)$row['selected_psu_product_id'],
                            (string)$row['selected_psu_product_name'],
                            (int)$row['selected_psu_product_numericprice'],
                            resolveComponentImage($pkgConn, 'psu_products', 'id', 'psu_name', 'psu_img', (int)$row['selected_psu_product_id'], (string)$row['selected_psu_product_name'], ['src/Images/PSU/'])
                        ),
                        'cabinet' => $buildItem(
                            (int)$row['selected_cabinet_product_id'],
                            (string)$row['selected_cabinet_product_name'],
                            (int)$row['selected_cabinet_product_numericprice'],
                            resolveComponentImage($pkgConn, 'cabinet_products', 'id', 'cabinet_name', 'cabinet_img', (int)$row['selected_cabinet_product_id'], (string)$row['selected_cabinet_product_name'], ['src/Images/Cabinet/', 'src/Images/Cabinets/'])
                        ),
                        'cabinetfans' => $buildItem(
                            (int)$row['selected_cabinetfans_product_id'],
                            (string)$row['selected_cabinetfans_product_name'],
                            (int)$row['selected_cabinetfans_product_numericprice'],
                            resolveComponentImage($pkgConn, 'cabinet_fans', 'id', 'fan_name', 'fan_img', (int)$row['selected_cabinetfans_product_id'], (string)$row['selected_cabinetfans_product_name'], ['src/Images/Cabinet Fans/', 'src/Images/CabinetFans/']),
                            (int)$row['selected_cabinetfans_product_qty']
                        ),
                    ];
                }
                $stmt->close();
            }
        }
        $pkgConn->close();
    }
}

// Fallback: resolve Cabinet Fan from URL (?comp_id=...&qty=...)
$urlFallbackFan = null;
$urlCompId = isset($_GET['comp_id']) ? (int)$_GET['comp_id'] : 0;
$urlQty = isset($_GET['qty']) ? max(1, (int)$_GET['qty']) : 1;

if ($urlCompId > 0) {
    $fanConn = @new mysqli($host, $username, $password, $dbname);
    if ($fanConn && !$fanConn->connect_error) {
        $fanConn->set_charset("utf8mb4");
        $stmt = $fanConn->prepare("SELECT id, fan_name, fan_img, fan_price, fan_numeric_price FROM cabinet_fans WHERE id = ? LIMIT 1");
        if ($stmt) {
            $stmt->bind_param("i", $urlCompId);
            $stmt->execute();
            $res = $stmt->get_result();
            if ($row = $res->fetch_assoc()) {
                $imgFile = basename(str_replace('\\', '/', (string)$row['fan_img']));
                $urlFallbackFan = [
                    'id' => (int)$row['id'],
                    'name' => (string)$row['fan_name'],
                    'price' => (string)$row['fan_price'],
                    'numeric_price' => (int)$row['fan_numeric_price'],
                    'img' => $imgFile !== '' ? ('src/Images/Cabinet Fans/' . $imgFile) : '',
                    'fallback_img' => '',
                    'qty' => $urlQty,
                ];
            }
            $stmt->close();
        }
        $fanConn->close();
    }
}

// 10 Prototype Component Slots
$slots = [
    ['key' => 'cpu',         'label' => 'CPU',          'icon' => 'fa-microchip',   'has_qty' => false, 'max_qty' => 1],
    ['key' => 'gpu',         'label' => 'GPU',          'icon' => 'fa-display',     'has_qty' => false, 'max_qty' => 1],
    ['key' => 'motherboard', 'label' => 'Motherboard',  'icon' => 'fa-memory',      'has_qty' => false, 'max_qty' => 1],
    ['key' => 'ram',         'label' => 'RAM',          'icon' => 'fa-sliders',     'has_qty' => false, 'max_qty' => 1],
    ['key' => 'ssd',         'label' => 'SSD',          'icon' => 'fa-bolt',        'has_qty' => true,  'max_qty' => 4],
    ['key' => 'hdd',         'label' => 'HDD',          'icon' => 'fa-hard-drive',  'has_qty' => true,  'max_qty' => 4],
    ['key' => 'cpucooler',   'label' => 'CPU Cooler',   'icon' => 'fa-fan',         'has_qty' => false, 'max_qty' => 1],
    ['key' => 'psu',         'label' => 'PSU',          'icon' => 'fa-plug',        'has_qty' => false, 'max_qty' => 1],
    ['key' => 'cabinet',     'label' => 'Cabinet',      'icon' => 'fa-computer',    'has_qty' => false, 'max_qty' => 1],
    ['key' => 'cabinetfans', 'label' => 'Cabinet Fans', 'icon' => 'fa-wind',        'has_qty' => true,  'max_qty' => 10],
];
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link rel="icon" type="image/x-icon" href="src/Images/Title Icon/favicon.ico">
  <title>Selected Products — HAVA Builders</title>
  <link rel="stylesheet" href="Selected Products.css?v=3">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
</head>

<body data-username="<?= htmlspecialchars($sessionUsername, ENT_QUOTES, 'UTF-8') ?>">

  <main class="summary-container">
    <div class="summary-frame">

      <header class="package-header">
        <div class="package-name-wrap">
          <input
            type="text"
            id="packageNameInput"
            class="package-name-input"
            placeholder="PACKAGE NAME"
            aria-label="Package Name"
            maxlength="80"
          >
          <span class="package-name-line"></span>
        </div>
        <div id="statusToast" class="status-toast" role="status" aria-live="polite"></div>
      </header>

      <section class="selected-grid" id="selectedProductsGrid" aria-label="Selected PC Components">
        <?php foreach ($slots as $slot): ?>
          <article
            class="comp-slot-card <?= $slot['has_qty'] ? 'has-qty' : '' ?>"
            data-slot="<?= htmlspecialchars($slot['key'], ENT_QUOTES, 'UTF-8') ?>"
            data-has-qty="<?= $slot['has_qty'] ? '1' : '0' ?>"
            data-max-qty="<?= (int)$slot['max_qty'] ?>"
          >
            <div class="slot-main">
              <div class="slot-header">
                <span class="slot-badge">
                  <i class="fa-solid <?= htmlspecialchars($slot['icon'], ENT_QUOTES, 'UTF-8') ?>"></i>
                  <?= htmlspecialchars($slot['label'], ENT_QUOTES, 'UTF-8') ?>
                </span>
              </div>

              <div class="slot-thumb">
                <img class="slot-img" src="" alt="<?= htmlspecialchars($slot['label'], ENT_QUOTES, 'UTF-8') ?>" style="display: none;">
                <div class="slot-empty-icon">
                  <i class="fa-solid <?= htmlspecialchars($slot['icon'], ENT_QUOTES, 'UTF-8') ?>"></i>
                  <span>Not Selected</span>
                </div>
              </div>

              <div class="slot-details">
                <h3 class="slot-title"><?= htmlspecialchars($slot['label'], ENT_QUOTES, 'UTF-8') ?></h3>
                <div class="slot-price-row">
                  <span class="slot-price">₹0</span>
                  <?php if ($slot['has_qty']): ?>
                    <span class="slot-unit-note"></span>
                  <?php endif; ?>
                </div>
              </div>
            </div>

            <?php if ($slot['has_qty']): ?>
              <div class="slot-qty-box">
                <span class="qty-label">Qty</span>
                <span class="qty-val">0</span>
              </div>
            <?php endif; ?>
          </article>
        <?php endforeach; ?>
      </section>

      <div class="total-price-bar">
        <span class="total-label">Total price :</span>
        <div class="total-box" id="grandTotalPrice">₹0</div>
      </div>

      <footer class="summary-footer">
        <div class="footer-left">
          <button type="button" class="pill-btn exit-btn" id="btnExit">
            <i class="fa-solid fa-right-from-bracket"></i> Exit
          </button>
          <button type="button" class="pill-btn back-btn" id="btnBack">
            <i class="fa-solid fa-arrow-left"></i> Back
          </button>
        </div>

        <div class="footer-right">
          <button
            type="button"
            class="save-bookmark-btn"
            id="btnSavePackage"
            aria-label="Save Package"
            title="Save Package"
          >
            <i class="fa-regular fa-bookmark" id="saveBookmarkIcon"></i>
          </button>
          <button type="button" class="pill-btn buy-btn" id="btnBuyNow">
            Buy now <i class="fa-solid fa-bag-shopping"></i>
          </button>
        </div>
      </footer>

    </div>
  </main>

  <div class="modal-overlay" id="exitModal" aria-hidden="true">
    <div class="modal-container" role="dialog" aria-modal="true">
      <button type="button" class="modal-close" id="exitModalCloseBtn" aria-label="Close">&times;</button>
      <div class="modal-body">
        <span class="modal-tag">Exit Warning</span>
        <h2>Are You Sure You Want to Exit the Building Process?</h2>
        <div class="modal-btn-row">
          <button type="button" class="modal-btn modal-yes" id="exitYesBtn">Yes</button>
          <button type="button" class="modal-btn modal-no" id="exitNoBtn">No</button>
        </div>
      </div>
    </div>
  </div>

  <script>
    window.LOADED_SAVED_PACKAGE = <?= json_encode($loadedSavedPackage, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    window.URL_FALLBACK_FAN = <?= json_encode($urlFallbackFan, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
  </script>
  <script src="Selected Products.js?v=4"></script>
</body>
</html>