<?php
session_start();
header('Content-Type: application/json');

require_once 'Database Connection.php';

// Automatically ensure address_label and address columns exist in users table
try {
    $pdo->exec("ALTER TABLE users 
        ADD COLUMN IF NOT EXISTS address_label VARCHAR(30) DEFAULT 'Home' AFTER avatar,
        ADD COLUMN IF NOT EXISTS address TEXT DEFAULT NULL AFTER address_label");
} catch (PDOException $e) {
    // Fallback for MySQL versions that do not support ADD COLUMN IF NOT EXISTS
    try {
        $colCheck = $pdo->query("SHOW COLUMNS FROM users LIKE 'address'");
        if ($colCheck->rowCount() === 0) {
            $pdo->exec("ALTER TABLE users 
                ADD COLUMN address_label VARCHAR(30) DEFAULT 'Home' AFTER avatar,
                ADD COLUMN address TEXT DEFAULT NULL AFTER address_label");
        }
    } catch (PDOException $ignore) {}
}

$action                       = $_POST['action'] ?? ($_GET['action'] ?? '');
$fixed_otp                    = "123456";
$default_avatar               = 'src/Images/Default Profile/DARK PFP.png';

// 1. SIGNUP
if ($action === 'signup') {
    $name                     = trim($_POST['name'] ?? '');
    $username                 = trim($_POST['username'] ?? '');
    $email                    = trim($_POST['email'] ?? '');
    $otp                      = trim($_POST['otp'] ?? '');
    $password                 = $_POST['password'] ?? '';
    $rePassword               = $_POST['rePassword'] ?? '';

    if (empty($name) || empty($username) || empty($email) || empty($password)) {
        echo json_encode(['success' => false, 'message' => 'Please fill all required fields.']);
        exit;
    }

    if ($otp !== $fixed_otp) {
        echo json_encode(['success' => false, 'message' => 'Invalid OTP code! Use ' . $fixed_otp]);
        exit;
    }

    if ($password !== $rePassword) {
        echo json_encode(['success' => false, 'message' => 'Passwords do not match.']);
        exit;
    }

    // Check if email or username already exists
    $checkStmt                = $pdo->prepare("SELECT id FROM users WHERE email = :email OR username = :username LIMIT 1");
    $checkStmt->execute(['email' => $email, 'username' => $username]);
    if ($checkStmt->fetch()) {
        echo json_encode(['success' => false, 'message' => 'Email or Username already registered.']);
        exit;
    }

    // Avatar upload handling
    $avatarPath               = $default_avatar;
    if (isset($_FILES['avatar']) && $_FILES['avatar']['error'] === UPLOAD_ERR_OK) {
        $uploadDir            = 'uploads/';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0777, true);
        }
        $ext                  = strtolower(pathinfo($_FILES['avatar']['name'], PATHINFO_EXTENSION));
        $allowed              = ['jpg', 'jpeg', 'png', 'webp'];
        if (in_array($ext, $allowed)) {
            $fileName         = uniqid('user_', true) . '.' . $ext;
            $destPath         = $uploadDir . $fileName;
            if (move_uploaded_file($_FILES['avatar']['tmp_name'], $destPath)) {
                $avatarPath   = $destPath;
            }
        }
    }

    // Hash password & store in database
    $hashedPassword           = password_hash($password, PASSWORD_BCRYPT);
    $stmt                     = $pdo->prepare("INSERT INTO users (name, username, email, password, avatar, address_label, address) VALUES (:name, :username, :email, :password, :avatar, :address_label, :address)");
    
    try {
        $stmt->execute([
            'name'          => $name,
            'username'      => $username,
            'email'         => $email,
            'password'      => $hashedPassword,
            'avatar'        => $avatarPath,
            'address_label' => 'Home',
            'address'       => ''
        ]);

        $newUserId            = $pdo->lastInsertId();
        $userData = [
            'id'            => $newUserId,
            'name'          => $name,
            'username'      => $username,
            'email'         => $email,
            'avatar'        => $avatarPath,
            'address_label' => 'Home',
            'address'       => ''
        ];

        $_SESSION['user']     = $userData;
        echo json_encode(['success' => true, 'message' => 'Account created successfully!', 'user' => $userData]);
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
    }
    exit;
}

// 2. LOGIN
if ($action === 'login') {
    $email                    = trim($_POST['email'] ?? '');
    $password                 = $_POST['password'] ?? '';

    if (empty($email) || empty($password)) {
        echo json_encode(['success' => false, 'message' => 'Please fill in both email and password.']);
        exit;
    }

    $stmt                     = $pdo->prepare("SELECT * FROM users WHERE email = :email LIMIT 1");
    $stmt->execute(['email' => $email]);
    $user                     = $stmt->fetch();

    if ($user && password_verify($password, $user['password'])) {
        $userData = [
            'id'            => $user['id'],
            'name'          => $user['name'],
            'username'      => $user['username'],
            'email'         => $user['email'],
            'avatar'        => $user['avatar'],
            'address_label' => $user['address_label'] ?? 'Home',
            'address'       => $user['address'] ?? ''
        ];
        $_SESSION['user']     = $userData;
        echo json_encode(['success' => true, 'message' => 'Login successful!', 'user' => $userData]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Invalid email or password.']);
    }
    exit;
}

// 3. FORGOT / RESET PASSWORD
if ($action === 'reset_password') {
    $email                    = trim($_POST['email'] ?? '');
    $otp                      = trim($_POST['otp'] ?? '');
    $newPassword              = $_POST['newPassword'] ?? '';

    if ($otp !== $fixed_otp) {
        echo json_encode(['success' => false, 'message' => 'Invalid OTP code!']);
        exit;
    }

    if (empty($newPassword)) {
        echo json_encode(['success' => false, 'message' => 'Please enter a new password.']);
        exit;
    }

    $stmt                     = $pdo->prepare("SELECT id FROM users WHERE email = :email LIMIT 1");
    $stmt->execute(['email' => $email]);
    if (!$stmt->fetch()) {
        echo json_encode(['success' => false, 'message' => 'No account found with this email.']);
        exit;
    }

    $hashed                   = password_hash($newPassword, PASSWORD_BCRYPT);
    $updateStmt               = $pdo->prepare("UPDATE users SET password = :password WHERE email = :email");
    $updateStmt->execute(['password' => $hashed, 'email' => $email]);

    echo json_encode(['success' => true, 'message' => 'Password reset successfully! Please login.']);
    exit;
}

// 4. SESSION VERIFICATION
if ($action === 'check_session') {
    if (isset($_SESSION['user']['id'])) {
        $stmt = $pdo->prepare("SELECT id, name, username, email, avatar, address_label, address FROM users WHERE id = :id LIMIT 1");
        $stmt->execute(['id' => $_SESSION['user']['id']]);
        $freshUser = $stmt->fetch();

        if ($freshUser) {
            $_SESSION['user'] = [
                'id'            => $freshUser['id'],
                'name'          => $freshUser['name'],
                'username'      => $freshUser['username'],
                'email'         => $freshUser['email'],
                'avatar'        => $freshUser['avatar'],
                'address_label' => $freshUser['address_label'] ?? 'Home',
                'address'       => $freshUser['address'] ?? ''
            ];
            echo json_encode(['logged_in' => true, 'user' => $_SESSION['user']]);
            exit;
        }
    }
    echo json_encode(['logged_in' => false]);
    exit;
}

// 5. LOGOUT
if ($action === 'logout') {
    unset($_SESSION['user']);
    session_destroy();
    echo json_encode(['success' => true]);
    exit;
}

// 6. UPDATE PROFILE (IMAGE, NAME, EMAIL WITH OTP)
if ($action === 'update_profile') {
    if (!isset($_SESSION['user']['id'])) {
        echo json_encode(['success' => false, 'message' => 'Session expired. Please log in again.']);
        exit;
    }

    $userId                   = $_SESSION['user']['id'];
    $name                     = trim($_POST['name'] ?? '');
    $newEmail                 = trim($_POST['email'] ?? '');
    $otp                      = trim($_POST['otp'] ?? '');
    $removeAvatar             = $_POST['remove_avatar'] ?? '0';

    if (empty($name) || empty($newEmail)) {
        echo json_encode(['success' => false, 'message' => 'Name and Email are required.']);
        exit;
    }

    // Fetch current user details from database
    $stmt                     = $pdo->prepare("SELECT * FROM users WHERE id = :id LIMIT 1");
    $stmt->execute(['id' => $userId]);
    $currentUser              = $stmt->fetch();

    if (!$currentUser) {
        echo json_encode(['success' => false, 'message' => 'User account not found.']);
        exit;
    }

    // Check if email was modified; if so, require OTP and check uniqueness
    if (strcasecmp($newEmail, $currentUser['email']) !== 0) {
        if ($otp !== $fixed_otp) {
            echo json_encode(['success' => false, 'message' => 'Invalid OTP code! Use ' . $fixed_otp . ' to update email.']);
            exit;
        }

        $checkEmailStmt       = $pdo->prepare("SELECT id FROM users WHERE email = :email AND id != :id LIMIT 1");
        $checkEmailStmt->execute(['email' => $newEmail, 'id' => $userId]);
        if ($checkEmailStmt->fetch()) {
            echo json_encode(['success' => false, 'message' => 'This email is already registered to another user.']);
            exit;
        }
    }

    // Avatar update / removal handling
    $avatarPath               = $currentUser['avatar'] ?: $default_avatar;

    if ($removeAvatar === '1') {
        $avatarPath           = $default_avatar;
    }

    if (isset($_FILES['avatar']) && $_FILES['avatar']['error'] === UPLOAD_ERR_OK) {
        $uploadDir            = 'uploads/';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0777, true);
        }
        $ext                  = strtolower(pathinfo($_FILES['avatar']['name'], PATHINFO_EXTENSION));
        $allowed              = ['jpg', 'jpeg', 'png', 'webp'];
        if (!in_array($ext, $allowed)) {
            echo json_encode(['success' => false, 'message' => 'Only JPG, JPEG, PNG, and WEBP images are allowed.']);
            exit;
        }
        $fileName             = uniqid('user_', true) . '.' . $ext;
        $destPath             = $uploadDir . $fileName;
        if (move_uploaded_file($_FILES['avatar']['tmp_name'], $destPath)) {
            $avatarPath       = $destPath;
        }
    }

    // Update user record in database
    try {
        $updateStmt           = $pdo->prepare("UPDATE users SET name = :name, email = :email, avatar = :avatar WHERE id = :id");
        $updateStmt->execute([
            'name'   => $name,
            'email'  => $newEmail,
            'avatar' => $avatarPath,
            'id'     => $userId
        ]);

        $updatedUserData = [
            'id'            => $userId,
            'name'          => $name,
            'username'      => $currentUser['username'],
            'email'         => $newEmail,
            'avatar'        => $avatarPath,
            'address_label' => $currentUser['address_label'] ?? 'Home',
            'address'       => $currentUser['address'] ?? ''
        ];

        $_SESSION['user']     = $updatedUserData;
        echo json_encode([
            'success' => true,
            'message' => 'Profile updated successfully!',
            'user'    => $updatedUserData
        ]);
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
    }
    exit;
}

// 7. UPDATE ADDRESS (LABEL & DELIVERY ADDRESS)
if ($action === 'update_address') {
    if (!isset($_SESSION['user']['id'])) {
        echo json_encode(['success' => false, 'message' => 'Session expired. Please log in again.']);
        exit;
    }

    $userId                   = $_SESSION['user']['id'];
    $addressLabel             = trim($_POST['address_label'] ?? 'Home');
    $address                  = trim($_POST['address'] ?? '');

    $allowedLabels            = ['Home', 'Work', 'Other'];
    if (!in_array($addressLabel, $allowedLabels, true)) {
        $addressLabel         = 'Home';
    }

    if (empty($address)) {
        echo json_encode(['success' => false, 'message' => 'Please enter your delivery address.']);
        exit;
    }

    try {
        $updateStmt           = $pdo->prepare("UPDATE users SET address_label = :address_label, address = :address WHERE id = :id");
        $updateStmt->execute([
            'address_label' => $addressLabel,
            'address'       => $address,
            'id'            => $userId
        ]);

        $_SESSION['user']['address_label'] = $addressLabel;
        $_SESSION['user']['address']       = $address;

        echo json_encode([
            'success' => true,
            'message' => 'Address saved successfully!',
            'user'    => $_SESSION['user']
        ]);
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
    }
    exit;
}

echo json_encode(['success' => false, 'message' => 'Invalid request']);
exit;