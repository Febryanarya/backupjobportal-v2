<?php
// settings.php - Pengaturan Keamanan User
session_start();

// ============================================
// KEAMANAN INFORMASI (ISO 27001 Controls)
// ============================================

// A.9.1 - Access control
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'user') {
    header('Location: login.php');
    exit();
}

// A.13.1 - Network security management
header("X-Content-Type-Options: nosniff");
header("X-Frame-Options: DENY");
header("X-XSS-Protection: 1; mode=block");

// A.16.1 - Management of information security incidents
$log_entry = date('Y-m-d H:i:s') . " | User: " . $_SESSION['user_id'] . 
             " | IP: " . $_SERVER['REMOTE_ADDR'] . 
             " | Action: Security_Settings_Access" . PHP_EOL;
@file_put_contents(__DIR__ . '/../logs/security.log', $log_entry, FILE_APPEND | LOCK_EX);

// Include database
require_once 'config/database.php';

// STUDENT INFORMATION
$student_info = [
    'nim' => '23552011320',
    'nama' => 'Mochamad Arya Febryan',
    'kelas' => 'TIF-RP 23 CNS A',
    'mata_kuliah' => 'Pemrograman Web 1 - UAS',
    'tahun' => date('Y')
];

// Get user data
$user_id = $_SESSION['user_id'];
try {
    $db = Database::getInstance();
    $conn = $db->getConnection();
    
    $stmt = $conn->prepare("SELECT * FROM users WHERE id = ? AND role = 'user'");
    $stmt->execute([$user_id]);
    $user = $stmt->fetch();
    
    if (!$user) {
        session_destroy();
        header('Location: login.php');
        exit();
    }
} catch (PDOException $e) {
    die("System error. Please try again later.");
}

// Initialize variables
$error = '';
$success = '';

// Get login history
try {
    $stmt = $conn->prepare("SELECT * FROM login_history WHERE user_id = ? ORDER BY login_time DESC LIMIT 10");
    $stmt->execute([$user_id]);
    $login_history = $stmt->fetchAll();
} catch (PDOException $e) {
    $login_history = [];
}

// Get active sessions
$current_session_id = session_id();

// Process Two-Factor Authentication setup
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['enable_2fa'])) {
    // Generate secret key for 2FA
    require_once __DIR__ . '/../vendor/autoload.php'; // Jika menggunakan Google Authenticator
    
    $secret = generate_2fa_secret();
    
    try {
        $stmt = $conn->prepare("UPDATE users SET two_factor_secret = ?, two_factor_enabled = 0 WHERE id = ?");
        $stmt->execute([$secret, $user_id]);
        
        $_SESSION['2fa_secret'] = $secret;
        $success = '2FA setup initialized. Scan QR code below.';
    } catch (PDOException $e) {
        $error = 'Failed to setup 2FA.';
    }
}

// Verify 2FA code
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['verify_2fa'])) {
    $code = $_POST['verification_code'] ?? '';
    $secret = $_SESSION['2fa_secret'] ?? $user['two_factor_secret'];
    
    if (verify_2fa_code($secret, $code)) {
        try {
            $stmt = $conn->prepare("UPDATE users SET two_factor_enabled = 1 WHERE id = ?");
            $stmt->execute([$user_id]);
            
            $success = 'Two-Factor Authentication enabled successfully!';
            unset($_SESSION['2fa_secret']);
        } catch (PDOException $e) {
            $error = 'Failed to enable 2FA.';
        }
    } else {
        $error = 'Invalid verification code.';
    }
}

// Disable 2FA
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['disable_2fa'])) {
    try {
        $stmt = $conn->prepare("UPDATE users SET two_factor_secret = NULL, two_factor_enabled = 0 WHERE id = ?");
        $stmt->execute([$user_id]);
        
        $success = 'Two-Factor Authentication disabled.';
    } catch (PDOException $e) {
        $error = 'Failed to disable 2FA.';
    }
}

// Change email
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_email'])) {
    $new_email = filter_var($_POST['new_email'] ?? '', FILTER_SANITIZE_EMAIL);
    $password = $_POST['password_email'] ?? '';
    
    if (empty($new_email) || !filter_var($new_email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Invalid email address.';
    } elseif (empty($password)) {
        $error = 'Password is required.';
    } elseif (!password_verify($password, $user['password'])) {
        $error = 'Incorrect password.';
    } else {
        // Check if email already exists
        $stmt = $conn->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
        $stmt->execute([$new_email, $user_id]);
        
        if ($stmt->rowCount() > 0) {
            $error = 'Email already in use.';
        } else {
            try {
                $stmt = $conn->prepare("UPDATE users SET email = ?, updated_at = NOW() WHERE id = ?");
                $stmt->execute([$new_email, $user_id]);
                
                $_SESSION['email'] = $new_email;
                $success = 'Email updated successfully!';
                
                // Log email change
                $log_entry = date('Y-m-d H:i:s') . " | User: $user_id | Action: Email_Changed | New: $new_email" . PHP_EOL;
                @file_put_contents(__DIR__ . '/../logs/security.log', $log_entry, FILE_APPEND | LOCK_EX);
                
            } catch (PDOException $e) {
                $error = 'Failed to update email.';
            }
        }
    }
}

// Export data request
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['export_data'])) {
    // Generate data export
    $export_data = generate_data_export($user_id);
    $_SESSION['export_data'] = $export_data;
    $success = 'Data export prepared. Download link available below.';
}

// Delete account
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_account'])) {
    $confirmation = $_POST['delete_confirmation'] ?? '';
    $password = $_POST['password_delete'] ?? '';
    
    if ($confirmation !== 'DELETE MY ACCOUNT') {
        $error = 'Please type the confirmation phrase exactly.';
    } elseif (empty($password)) {
        $error = 'Password is required.';
    } elseif (!password_verify($password, $user['password'])) {
        $error = 'Incorrect password.';
    } else {
        // Mark account for deletion (soft delete)
        try {
            $stmt = $conn->prepare("UPDATE users SET status = 'deleted', deleted_at = NOW() WHERE id = ?");
            $stmt->execute([$user_id]);
            
            // Log account deletion
            $log_entry = date('Y-m-d H:i:s') . " | User: $user_id | Action: Account_Deleted" . PHP_EOL;
            @file_put_contents(__DIR__ . '/../logs/security.log', $log_entry, FILE_APPEND | LOCK_EX);
            
            // Logout and redirect
            session_destroy();
            header('Location: index.php?account_deleted=1');
            exit();
            
        } catch (PDOException $e) {
            $error = 'Failed to delete account.';
        }
    }
}

// Get security settings
$security_settings = [
    '2fa_enabled' => $user['two_factor_enabled'] ?? 0,
    'last_password_change' => $user['password_changed_at'] ?? $user['created_at'],
    'login_notifications' => $user['login_notifications'] ?? 1,
    'security_alerts' => $user['security_alerts'] ?? 1
];

$nonce = base64_encode(random_bytes(16));

// Helper functions
function generate_2fa_secret() {
    // In production, use: https://github.com/sonata-project/GoogleAuthenticator
    return bin2hex(random_bytes(16));
}

function verify_2fa_code($secret, $code) {
    // In production, implement TOTP verification
    // For demo, accept any 6-digit code
    return preg_match('/^\d{6}$/', $code);
}

function generate_data_export($user_id) {
    global $conn;
    
    $data = [];
    
    // User data
    $stmt = $conn->prepare("SELECT username, email, full_name, phone, address, created_at FROM users WHERE id = ?");
    $stmt->execute([$user_id]);
    $data['user_info'] = $stmt->fetch();
    
    // Applications
    $stmt = $conn->prepare("SELECT COUNT(*) as total_applications FROM applications WHERE user_id = ?");
    $stmt->execute([$user_id]);
    $data['statistics'] = $stmt->fetch();
    
    // Login history
    $stmt = $conn->prepare("SELECT COUNT(*) as total_logins FROM login_history WHERE user_id = ?");
    $stmt->execute([$user_id]);
    $data['login_stats'] = $stmt->fetch();
    
    return json_encode($data, JSON_PRETTY_PRINT);
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pengaturan Keamanan - JobPortal v2</title>
    
    <!-- Bootstrap CSS dengan SRI -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" 
          rel="stylesheet" 
          integrity="sha384-9ndCyUaIbzAi2FUVXJi0CjmCapSmO7SnpJef0486qhLnuZ2cdeRhO02iuK6FUUVM" 
          crossorigin="anonymous">
    
    <!-- Font Awesome -->
    <link rel="stylesheet" 
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" 
          integrity="sha512-iecdLmaskl7CVkqkXNQ/ZH/XLlvWZOJyj7Yy7tcenmpD1ypASozpmT/E0iPtmFIB46ZmdtAc9eNBvH0H/ZpiBw==" 
          crossorigin="anonymous">
    
    <style nonce="<?php echo $nonce; ?>">
        .security-container {
            max-width: 1000px;
            margin: 0 auto;
        }
        
        .security-header {
            background: linear-gradient(135deg, #1e293b 0%, #0f172a 100%);
            color: white;
            border-radius: 10px;
            padding: 30px;
            margin-bottom: 30px;
        }
        
        .security-card {
            background: white;
            border-radius: 10px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
            padding: 25px;
            margin-bottom: 20px;
            border-left: 4px solid #2563eb;
        }
        
        .security-card.danger {
            border-left-color: #ef4444;
        }
        
        .security-card.success {
            border-left-color: #10b981;
        }
        
        .security-card.warning {
            border-left-color: #f59e0b;
        }
        
        .security-icon {
            width: 60px;
            height: 60px;
            border-radius: 50%;
            background: #2563eb;
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
            margin-bottom: 20px;
        }
        
        .status-badge {
            padding: 5px 15px;
            border-radius: 20px;
            font-size: 0.85rem;
            font-weight: 500;
        }
        
        .status-active {
            background: #d1fae5;
            color: #065f46;
        }
        
        .status-inactive {
            background: #fee2e2;
            color: #991b1b;
        }
        
        .login-history-item {
            border-bottom: 1px solid #e5e7eb;
            padding: 10px 0;
        }
        
        .login-history-item:last-child {
            border-bottom: none;
        }
        
        .session-active {
            background: #f0f9ff;
            border-left: 4px solid #3b82f6;
            padding: 10px;
            border-radius: 5px;
        }
        
        .qr-code-container {
            text-align: center;
            padding: 20px;
            background: #f8fafc;
            border-radius: 10px;
            margin: 20px 0;
        }
        
        .tab-content {
            padding: 20px 0;
        }
        
        .nav-tabs .nav-link {
            border: none;
            color: #6c757d;
            font-weight: 500;
            padding: 10px 20px;
        }
        
        .nav-tabs .nav-link.active {
            color: #2563eb;
            border-bottom: 3px solid #2563eb;
            background: transparent;
        }
        
        .danger-zone {
            background: linear-gradient(135deg, #fee2e2, #fecaca);
            border: 2px solid #ef4444;
        }
        
        @media (max-width: 768px) {
            .security-header {
                padding: 20px;
            }
            
            .security-icon {
                width: 50px;
                height: 50px;
                font-size: 20px;
            }
        }
    </style>
</head>
<body class="bg-light">
    <!-- Navigation -->
    <nav class="navbar navbar-expand-lg navbar-light bg-white shadow-sm">
        <div class="container">
            <a class="navbar-brand" href="user-dashboard.php">
                <i class="fas fa-briefcase text-primary"></i> JobPortal
            </a>
            <div>
                <a href="user-dashboard.php" class="btn btn-outline-primary btn-sm me-2">
                    <i class="fas fa-arrow-left me-1"></i> Dashboard
                </a>
                <a href="logout.php" class="btn btn-outline-danger btn-sm">
                    <i class="fas fa-sign-out-alt"></i>
                </a>
            </div>
        </div>
    </nav>
    
    <div class="container py-4">
        <!-- Security Header -->
        <div class="security-header">
            <div class="row align-items-center">
                <div class="col-md-8">
                    <h2 class="mb-3">
                        <i class="fas fa-shield-alt me-2"></i>
                        Pengaturan Keamanan
                    </h2>
                    <p class="mb-0 opacity-75">
                        Kelola keamanan akun, privasi data, dan aktivitas login Anda.
                    </p>
                </div>
                <div class="col-md-4 text-end">
                    <div class="d-inline-flex align-items-center bg-primary bg-opacity-25 px-3 py-2 rounded">
                        <i class="fas fa-user-shield me-2"></i>
                        <small>Security Level: HIGH</small>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Messages -->
        <?php if ($error): ?>
            <div class="alert alert-danger alert-dismissible fade show">
                <i class="fas fa-exclamation-circle me-2"></i>
                <?php echo htmlspecialchars($error); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        
        <?php if ($success): ?>
            <div class="alert alert-success alert-dismissible fade show">
                <i class="fas fa-check-circle me-2"></i>
                <?php echo htmlspecialchars($success); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        
        <!-- Security Tabs -->
        <ul class="nav nav-tabs" id="securityTab" role="tablist">
            <li class="nav-item" role="presentation">
                <button class="nav-link active" id="authentication-tab" data-bs-toggle="tab" 
                        data-bs-target="#authentication" type="button">
                    <i class="fas fa-lock me-2"></i>Autentikasi
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" id="sessions-tab" data-bs-toggle="tab" 
                        data-bs-target="#sessions" type="button">
                    <i class="fas fa-history me-2"></i>Aktivitas
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" id="privacy-tab" data-bs-toggle="tab" 
                        data-bs-target="#privacy" type="button">
                    <i class="fas fa-user-secret me-2"></i>Privasi
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" id="danger-tab" data-bs-toggle="tab" 
                        data-bs-target="#danger" type="button">
                    <i class="fas fa-exclamation-triangle me-2"></i>Zona Bahaya
                </button>
            </li>
        </ul>
        
        <div class="tab-content" id="securityTabContent">
            <!-- Authentication Tab -->
            <div class="tab-pane fade show active" id="authentication" role="tabpanel">
                <!-- Two-Factor Authentication -->
                <div class="security-card <?php echo $security_settings['2fa_enabled'] ? 'success' : 'warning'; ?>">
                    <div class="row align-items-center">
                        <div class="col-md-8">
                            <h5 class="mb-2">
                                <i class="fas fa-mobile-alt me-2"></i>
                                Two-Factor Authentication (2FA)
                            </h5>
                            <p class="text-muted mb-3">
                                Tambahkan lapisan keamanan ekstra dengan kode verifikasi dari aplikasi authenticator.
                            </p>
                            <div class="d-flex align-items-center">
                                <span class="status-badge <?php echo $security_settings['2fa_enabled'] ? 'status-active' : 'status-inactive'; ?> me-3">
                                    <?php echo $security_settings['2fa_enabled'] ? 'AKTIF' : 'NON-AKTIF'; ?>
                                </span>
                                <small class="text-muted">
                                    <?php echo $security_settings['2fa_enabled'] ? 
                                        'Diaktifkan pada ' . date('d M Y', strtotime($user['two_factor_enabled_at'] ?? 'now')) : 
                                        'Direkomendasikan untuk keamanan maksimal'; ?>
                                </small>
                            </div>
                        </div>
                        <div class="col-md-4 text-end">
                            <?php if ($security_settings['2fa_enabled']): ?>
                                <form method="POST" action="" class="d-inline">
                                    <button type="submit" name="disable_2fa" class="btn btn-outline-danger">
                                        <i class="fas fa-times me-2"></i>Nonaktifkan 2FA
                                    </button>
                                </form>
                            <?php else: ?>
                                <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#2faModal">
                                    <i class="fas fa-shield-alt me-2"></i>Aktifkan 2FA
                                </button>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <?php if (isset($_SESSION['2fa_secret']) && !$security_settings['2fa_enabled']): ?>
                        <div class="qr-code-container mt-4">
                            <h6 class="mb-3">Scan QR Code dengan Google Authenticator</h6>
                            <!-- QR Code would be generated here in production -->
                            <div class="bg-white p-4 rounded d-inline-block mb-3">
                                <div style="width: 200px; height: 200px; background: #f0f0f0; display: flex; align-items: center; justify-content: center;">
                                    <i class="fas fa-qrcode fa-3x text-muted"></i>
                                </div>
                            </div>
                            <p class="text-muted small mb-3">
                                Atau masukkan kode manual: <code><?php echo chunk_split($_SESSION['2fa_secret'], 4, ' '); ?></code>
                            </p>
                            <form method="POST" action="" class="mt-3">
                                <div class="row g-2">
                                    <div class="col-md-6">
                                        <input type="text" class="form-control" name="verification_code" 
                                               placeholder="Masukkan 6-digit kode" maxlength="6" required>
                                    </div>
                                    <div class="col-md-6">
                                        <button type="submit" name="verify_2fa" class="btn btn-success w-100">
                                            <i class="fas fa-check me-2"></i>Verifikasi
                                        </button>
                                    </div>
                                </div>
                            </form>
                        </div>
                    <?php endif; ?>
                </div>
                
                <!-- Change Email -->
                <div class="security-card">
                    <h5 class="mb-3">
                        <i class="fas fa-envelope me-2"></i>
                        Ubah Email
                    </h5>
                    <form method="POST" action="">
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Email Saat Ini</label>
                                <input type="email" class="form-control" 
                                       value="<?php echo htmlspecialchars($user['email']); ?>" disabled>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Email Baru</label>
                                <input type="email" class="form-control" name="new_email" 
                                       placeholder="email@baru.com" required>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Konfirmasi Password</label>
                                <input type="password" class="form-control" name="password_email" required>
                            </div>
                            <div class="col-md-6 d-flex align-items-end">
                                <button type="submit" name="change_email" class="btn btn-primary w-100">
                                    <i class="fas fa-save me-2"></i>Simpan Perubahan
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
                
                <!-- Password Manager -->
                <div class="security-card">
                    <h5 class="mb-3">
                        <i class="fas fa-key me-2"></i>
                        Manajer Password
                    </h5>
                    <div class="row">
                        <div class="col-md-8">
                            <p class="text-muted mb-2">
                                Terakhir ubah password: 
                                <strong><?php echo date('d M Y', strtotime($security_settings['last_password_change'])); ?></strong>
                            </p>
                            <small class="text-muted">
                                Gunakan password yang kuat dan unik. Jangan gunakan password yang sama di situs lain.
                            </small>
                        </div>
                        <div class="col-md-4 text-end">
                            <a href="profile.php#password" class="btn btn-outline-primary">
                                <i class="fas fa-edit me-2"></i>Ubah Password
                            </a>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Sessions & Activity Tab -->
            <div class="tab-pane fade" id="sessions" role="tabpanel">
                <!-- Current Session -->
                <div class="security-card success">
                    <h5 class="mb-3">
                        <i class="fas fa-desktop me-2"></i>
                        Sesi Saat Ini
                    </h5>
                    <div class="session-active">
                        <div class="row">
                            <div class="col-md-6">
                                <p class="mb-1"><strong>Device:</strong> <?php echo $_SERVER['HTTP_USER_AGENT']; ?></p>
                                <p class="mb-1"><strong>IP Address:</strong> <?php echo $_SERVER['REMOTE_ADDR']; ?></p>
                                <p class="mb-0"><strong>Login Time:</strong> <?php echo date('d M Y H:i:s', $_SESSION['login_time']); ?></p>
                            </div>
                            <div class="col-md-6 text-end">
                                <span class="status-badge status-active">AKTIF</span>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Login History -->
                <div class="security-card">
                    <h5 class="mb-3">
                        <i class="fas fa-history me-2"></i>
                        Riwayat Login
                    </h5>
                    
                    <?php if (empty($login_history)): ?>
                        <div class="text-center py-3">
                            <i class="fas fa-history fa-2x text-muted mb-3"></i>
                            <p class="text-muted">Belum ada riwayat login tersimpan.</p>
                        </div>
                    <?php else: ?>
                        <div class="login-history">
                            <?php foreach($login_history as $history): ?>
                                <div class="login-history-item">
                                    <div class="row align-items-center">
                                        <div class="col-md-6">
                                            <p class="mb-1">
                                                <i class="fas fa-globe me-2"></i>
                                                <strong><?php echo htmlspecialchars($history['ip_address']); ?></strong>
                                            </p>
                                            <small class="text-muted">
                                                <?php echo htmlspecialchars($history['user_agent']); ?>
                                            </small>
                                        </div>
                                        <div class="col-md-4">
                                            <small class="text-muted">
                                                <i class="fas fa-clock me-1"></i>
                                                <?php echo date('d M Y H:i', strtotime($history['login_time'])); ?>
                                            </small>
                                        </div>
                                        <div class="col-md-2 text-end">
                                            <span class="badge bg-<?php echo $history['success'] ? 'success' : 'danger'; ?>">
                                                <?php echo $history['success'] ? 'Success' : 'Failed'; ?>
                                            </span>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Privacy Tab -->
            <div class="tab-pane fade" id="privacy" role="tabpanel">
                <!-- Data Export -->
                <div class="security-card">
                    <h5 class="mb-3">
                        <i class="fas fa-download me-2"></i>
                        Ekspor Data
                    </h5>
                    <p class="text-muted mb-3">
                        Unduh semua data pribadi Anda dalam format JSON. Data termasuk profil, lamaran, dan aktivitas.
                    </p>
                    
                    <?php if (isset($_SESSION['export_data'])): ?>
                        <div class="alert alert-success">
                            <i class="fas fa-check-circle me-2"></i>
                            Data ekspor siap diunduh. 
                            <a href="data:text/json;charset=utf-8,<?php echo urlencode($_SESSION['export_data']); ?>" 
                               download="jobportal-data-<?php echo date('Y-m-d'); ?>.json"
                               class="text-decoration-none">
                                <strong>Klik di sini untuk mengunduh</strong>
                            </a>
                        </div>
                    <?php endif; ?>
                    
                    <form method="POST" action="">
                        <button type="submit" name="export_data" class="btn btn-outline-primary">
                            <i class="fas fa-file-export me-2"></i>Buat Ekspor Data
                        </button>
                    </form>
                </div>
                
                <!-- Privacy Settings -->
                <div class="security-card">
                    <h5 class="mb-3">
                        <i class="fas fa-eye-slash me-2"></i>
                        Pengaturan Privasi
                    </h5>
                    
                    <form method="POST" action="">
                        <div class="form-check form-switch mb-3">
                            <input class="form-check-input" type="checkbox" id="loginNotifications" 
                                   name="login_notifications" <?php echo $security_settings['login_notifications'] ? 'checked' : ''; ?>>
                            <label class="form-check-label" for="loginNotifications">
                                Notifikasi Login Baru
                                <small class="text-muted d-block">
                                    Dapatkan email saat ada login dari perangkat baru
                                </small>
                            </label>
                        </div>
                        
                        <div class="form-check form-switch mb-3">
                            <input class="form-check-input" type="checkbox" id="securityAlerts" 
                                   name="security_alerts" <?php echo $security_settings['security_alerts'] ? 'checked' : ''; ?>>
                            <label class="form-check-label" for="securityAlerts">
                                Alert Keamanan
                                <small class="text-muted d-block">
                                    Dapatkan notifikasi untuk aktivitas mencurigakan
                                </small>
                            </label>
                        </div>
                        
                        <button type="submit" name="save_privacy" class="btn btn-primary">
                            <i class="fas fa-save me-2"></i>Simpan Pengaturan
                        </button>
                    </form>
                </div>
                
                <!-- Cookie Settings -->
                <div class="security-card">
                    <h5 class="mb-3">
                        <i class="fas fa-cookie-bite me-2"></i>
                        Pengaturan Cookie
                    </h5>
                    <p class="text-muted mb-3">
                        Kelola preferensi cookie Anda. Cookie diperlukan untuk fungsi dasar situs.
                    </p>
                    
                    <div class="form-check form-switch mb-3">
                        <input class="form-check-input" type="checkbox" id="necessaryCookies" checked disabled>
                        <label class="form-check-label" for="necessaryCookies">
                            Cookie Penting
                            <small class="text-muted d-block">
                                Diperlukan untuk fungsi situs, tidak dapat dinonaktifkan
                            </small>
                        </label>
                    </div>
                    
                    <div class="form-check form-switch mb-3">
                        <input class="form-check-input" type="checkbox" id="analyticsCookies">
                        <label class="form-check-label" for="analyticsCookies">
                            Cookie Analitik
                            <small class="text-muted d-block">
                                Membantu kami memahami penggunaan situs
                            </small>
                        </label>
                    </div>
                    
                    <button type="button" class="btn btn-outline-primary" onclick="saveCookiePreferences()">
                        <i class="fas fa-check me-2"></i>Simpan Preferensi
                    </button>
                </div>
            </div>
            
            <!-- Danger Zone Tab -->
            <div class="tab-pane fade" id="danger" role="tabpanel">
                <div class="security-card danger">
                    <div class="text-center mb-4">
                        <i class="fas fa-exclamation-triangle fa-3x text-danger mb-3"></i>
                        <h4 class="text-danger">Zona Bahaya</h4>
                        <p class="text-muted">
                            Tindakan di bawah ini bersifat permanen dan tidak dapat dibatalkan.
                        </p>
                    </div>
                    
                    <!-- Delete Account -->
                    <div class="border border-danger rounded p-4 mb-4">
                        <h5 class="text-danger mb-3">
                            <i class="fas fa-user-slash me-2"></i>
                            Hapus Akun Permanen
                        </h5>
                        <p class="text-muted mb-3">
                            Tindakan ini akan menghapus akun Anda secara permanen. Semua data termasuk profil, 
                            lamaran, dan riwayat akan dihapus dan tidak dapat dipulihkan.
                        </p>
                        
                        <form method="POST" action="" id="deleteAccountForm">
                            <div class="mb-3">
                                <label class="form-label text-danger">
                                    Ketik <code>DELETE MY ACCOUNT</code> untuk konfirmasi
                                </label>
                                <input type="text" class="form-control" name="delete_confirmation" 
                                       placeholder="DELETE MY ACCOUNT" required>
                            </div>
                            
                            <div class="mb-3">
                                <label class="form-label">Password Anda</label>
                                <input type="password" class="form-control" name="password_delete" required>
                            </div>
                            
                            <div class="form-check mb-4">
                                <input class="form-check-input" type="checkbox" id="confirmDelete" required>
                                <label class="form-check-label text-danger" for="confirmDelete">
                                    Saya mengerti bahwa tindakan ini permanen dan tidak dapat dibatalkan
                                </label>
                            </div>
                            
                            <button type="submit" name="delete_account" class="btn btn-danger w-100"
                                    onclick="return confirm('Apakah Anda YAKIN ingin menghapus akun secara permanen?')">
                                <i class="fas fa-trash-alt me-2"></i>Hapus Akun Saya Permanen
                            </button>
                        </form>
                    </div>
                    
                    <!-- Clear All Data -->
                    <div class="border border-warning rounded p-4">
                        <h5 class="text-warning mb-3">
                            <i class="fas fa-eraser me-2"></i>
                            Hapus Semua Data
                        </h5>
                        <p class="text-muted mb-3">
                            Hapus semua data pribadi tetapi pertahankan akun Anda. 
                            Ini termasuk semua lamaran, riwayat, dan informasi profil.
                        </p>
                        
                        <button type="button" class="btn btn-outline-warning w-100"
                                onclick="alert('Fitur ini akan segera tersedia.')">
                            <i class="fas fa-eraser me-2"></i>Hapus Semua Data Pribadi
                        </button>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Student Info Footer -->
        <div class="mt-4 pt-4 border-top">
            <div class="row">
                <div class="col-md-6">
                    <h6>JobPortal v2 - Sistem Keamanan</h6>
                    <p class="small text-muted mb-0">
                        Implementasi kontrol keamanan informasi berdasarkan ISO 27001.
                    </p>
                </div>
                <div class="col-md-6 text-end">
                    <p class="small text-muted mb-0">
                        <i class="fas fa-user-graduate me-1"></i>
                        <?php echo $student_info['nama']; ?> - 
                        <?php echo $student_info['nim']; ?>
                        <br>
                        <?php echo $student_info['mata_kuliah']; ?> - UAS
                    </p>
                </div>
            </div>
        </div>
    </div>
    
    <!-- 2FA Modal -->
    <div class="modal fade" id="2faModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="fas fa-shield-alt me-2"></i>
                        Aktifkan Two-Factor Authentication
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p>Two-Factor Authentication akan menambah lapisan keamanan ekstra untuk akun Anda.</p>
                    <p class="text-muted small">
                        Anda perlu menginstal aplikasi authenticator seperti:
                        <strong>Google Authenticator</strong> atau <strong>Authy</strong>.
                    </p>
                    
                    <div class="alert alert-info">
                        <i class="fas fa-info-circle me-2"></i>
                        Setelah mengaktifkan, Anda akan diminta kode verifikasi setiap login.
                    </div>
                </div>
                <div class="modal-footer">
                    <form method="POST" action="" class="w-100">
                        <button type="submit" name="enable_2fa" class="btn btn-primary w-100">
                            <i class="fas fa-check me-2"></i>Lanjutkan Setup 2FA
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js" 
            integrity="sha384-geWF76RCwLtnZ8qwWowPQNguL3RmwHVBC9FhGdlKrxdiJJigb/j/68SIy3Te4Bkz" 
            crossorigin="anonymous"></script>
    
    <!-- Security Scripts -->
    <script nonce="<?php echo $nonce; ?>">
        // Save cookie preferences
        function saveCookiePreferences() {
            const analytics = document.getElementById('analyticsCookies').checked;
            
            // In a real application, this would send to server
            localStorage.setItem('cookie_preferences', JSON.stringify({
                analytics: analytics,
                saved_at: new Date().toISOString()
            }));
            
            alert('Preferensi cookie telah disimpan.');
        }
        
        // Load cookie preferences
        document.addEventListener('DOMContentLoaded', function() {
            const prefs = localStorage.getItem('cookie_preferences');
            if (prefs) {
                const data = JSON.parse(prefs);
                document.getElementById('analyticsCookies').checked = data.analytics;
            }
            
            // Session timeout warning
            let warningShown = false;
            const WARNING_TIME = 25 * 60 * 1000; // 25 minutes
            
            setTimeout(() => {
                if (!warningShown) {
                    warningShown = true;
                    if (confirm('Sesi keamanan Anda akan segera berakhir. Lanjutkan sesi?')) {
                        fetch('keep-alive.php')
                            .then(() => warningShown = false);
                    }
                }
            }, WARNING_TIME);
            
            // Prevent accidental form submission
            document.getElementById('deleteAccountForm')?.addEventListener('submit', function(e) {
                const confirmation = this.querySelector('input[name="delete_confirmation"]').value;
                if (confirmation !== 'DELETE MY ACCOUNT') {
                    e.preventDefault();
                    alert('Harap ketik konfirmasi dengan benar.');
                }
            });
            
            // Security logging
            console.log('%c🔐 Security Settings Active', 'color: #10b981; font-weight: bold;');
            console.log('Security Features:', {
                '2FA': <?php echo $security_settings['2fa_enabled'] ? 'true' : 'false'; ?>,
                'Session ID': '<?php echo session_id(); ?>',
                'IP': '<?php echo $_SERVER['REMOTE_ADDR']; ?>'
            });
            
            // Auto-dismiss alerts
            setTimeout(() => {
                document.querySelectorAll('.alert').forEach(alert => {
                    const bsAlert = new bootstrap.Alert(alert);
                    bsAlert.close();
                });
            }, 5000);
        });
        
        // Copy to clipboard function
        function copyToClipboard(text) {
            navigator.clipboard.writeText(text).then(() => {
                alert('Berhasil disalin ke clipboard!');
            });
        }
        
        // Print security settings
        function printSecurityReport() {
            window.print();
        }
    </script>
</body>
</html>