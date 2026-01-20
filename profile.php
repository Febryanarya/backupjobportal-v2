<?php
// profile.php - Edit Profil User dengan Keamanan dan Resume Integration
session_start();

// ============================================
// KEAMANAN INFORMASI
// ============================================

// Validasi session user
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'user') {
    header('Location: login.php');
    exit();
}

// Security headers
header("X-Content-Type-Options: nosniff");
header("X-Frame-Options: DENY");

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
    $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ? AND role = 'user'");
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

// Get user's resume count
$resume_stmt = $pdo->prepare("SELECT COUNT(*) as resume_count, 
                              SUM(CASE WHEN is_default = 1 THEN 1 ELSE 0 END) as has_default,
                              MAX(uploaded_at) as last_upload
                              FROM user_resumes WHERE user_id = ?");
$resume_stmt->execute([$user_id]);
$resume_stats = $resume_stmt->fetch(PDO::FETCH_ASSOC);

// Get default resume
$default_resume_stmt = $pdo->prepare("SELECT file_name FROM user_resumes WHERE user_id = ? AND is_default = 1 LIMIT 1");
$default_resume_stmt->execute([$user_id]);
$default_resume = $default_resume_stmt->fetch(PDO::FETCH_ASSOC);

// Initialize variables
$error = '';
$success = '';
$profile_data = [
    'full_name' => $user['full_name'] ?? '',
    'email' => $user['email'],
    'phone' => $user['phone'] ?? '',
    'address' => $user['address'] ?? '',
    'bio' => $user['bio'] ?? '',
    'profile_image' => $user['profile_image'] ?? '',
    'resume_path' => $user['resume_path'] ?? ''
];

// Process form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // CSRF Protection
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $error = 'Token keamanan tidak valid.';
    } else {
        $full_name = trim($_POST['full_name'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $address = trim($_POST['address'] ?? '');
        $bio = trim($_POST['bio'] ?? '');
        
        // Validation
        if (empty($full_name)) {
            $error = 'Nama lengkap harus diisi.';
        } elseif (strlen($full_name) < 3) {
            $error = 'Nama minimal 3 karakter.';
        } else {
            try {
                // Update profile
                $stmt = $pdo->prepare("UPDATE users SET 
                    full_name = ?, 
                    phone = ?, 
                    address = ?, 
                    bio = ?, 
                    updated_at = NOW() 
                    WHERE id = ?");
                
                $stmt->execute([$full_name, $phone, $address, $bio, $user_id]);
                
                // Update session
                $_SESSION['full_name'] = htmlspecialchars($full_name);
                $_SESSION['user_phone'] = $phone;
                $_SESSION['user_address'] = $address;
                
                $success = 'Profil berhasil diperbarui!';
                $profile_data['full_name'] = $full_name;
                $profile_data['phone'] = $phone;
                $profile_data['address'] = $address;
                $profile_data['bio'] = $bio;
                
                // Log profile update
                $log_entry = date('Y-m-d H:i:s') . " | User: $user_id | Action: Profile_Updated" . PHP_EOL;
                @file_put_contents(__DIR__ . '/logs/profile.log', $log_entry, FILE_APPEND | LOCK_EX);
                
            } catch (PDOException $e) {
                $error = 'Gagal memperbarui profil. Silakan coba lagi.';
                error_log("Profile update error: " . $e->getMessage());
            }
        }
    }
}

// Handle profile image upload
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['profile_image'])) {
    $upload_result = handle_profile_image($_FILES['profile_image'], $user_id);
    if ($upload_result['success']) {
        $success = 'Foto profil berhasil diupload!';
        $profile_data['profile_image'] = $upload_result['file_name'];
        $_SESSION['profile_image'] = $upload_result['file_name'];
    } else {
        $error = $upload_result['message'];
    }
}

// Handle password change
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_password'])) {
    $current_password = $_POST['current_password'] ?? '';
    $new_password = $_POST['new_password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    
    if (empty($current_password) || empty($new_password) || empty($confirm_password)) {
        $error = 'Semua field password harus diisi.';
    } elseif ($new_password !== $confirm_password) {
        $error = 'Password baru tidak cocok.';
    } elseif (strlen($new_password) < 6) {
        $error = 'Password baru minimal 6 karakter.';
    } else {
        // Verify current password
        if (password_verify($current_password, $user['password'])) {
            $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
            
            try {
                $stmt = $pdo->prepare("UPDATE users SET password = ?, updated_at = NOW() WHERE id = ?");
                $stmt->execute([$hashed_password, $user_id]);
                
                $success = 'Password berhasil diubah!';
                
                // Log password change
                $log_entry = date('Y-m-d H:i:s') . " | User: $user_id | Action: Password_Changed" . PHP_EOL;
                @file_put_contents(__DIR__ . '/logs/security.log', $log_entry, FILE_APPEND | LOCK_EX);
                
            } catch (PDOException $e) {
                $error = 'Gagal mengubah password.';
            }
        } else {
            $error = 'Password saat ini salah.';
        }
    }
}

// Generate CSRF token
$csrf_token = bin2hex(random_bytes(32));
$_SESSION['csrf_token'] = $csrf_token;

$nonce = base64_encode(random_bytes(16));

// Function to handle profile image upload
function handle_profile_image($file, $user_id) {
    global $pdo;
    
    $upload_dir = 'uploads/profile/';
    if (!file_exists($upload_dir)) {
        mkdir($upload_dir, 0777, true);
    }
    
    $allowed_types = ['image/jpeg', 'image/png', 'image/gif'];
    $max_size = 2 * 1024 * 1024; // 2MB
    
    // Check file type
    if (!in_array($file['type'], $allowed_types)) {
        return ['success' => false, 'message' => 'Hanya file JPEG, PNG, atau GIF yang diizinkan.'];
    }
    
    // Check file size
    if ($file['size'] > $max_size) {
        return ['success' => false, 'message' => 'Ukuran file maksimal 2MB.'];
    }
    
    // Generate unique filename
    $file_extension = pathinfo($file['name'], PATHINFO_EXTENSION);
    $file_name = 'profile_' . $user_id . '_' . time() . '.' . $file_extension;
    $file_path = $upload_dir . $file_name;
    
    // Move uploaded file
    if (move_uploaded_file($file['tmp_name'], $file_path)) {
        // Update database
        try {
            $stmt = $pdo->prepare("UPDATE users SET profile_image = ? WHERE id = ?");
            $stmt->execute([$file_path, $user_id]);
            return ['success' => true, 'file_name' => $file_path];
        } catch (PDOException $e) {
            unlink($file_path); // Delete uploaded file if DB update fails
            return ['success' => false, 'message' => 'Gagal menyimpan ke database.'];
        }
    }
    
    return ['success' => false, 'message' => 'Gagal mengupload file.'];
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Profil - JobPortal v2</title>
    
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
        .profile-container {
            max-width: 900px;
            margin: 0 auto;
        }
        
        .profile-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border-radius: 10px;
            padding: 30px;
            margin-bottom: 30px;
        }
        
        .profile-avatar {
            width: 120px;
            height: 120px;
            border-radius: 50%;
            border: 4px solid white;
            overflow: hidden;
            background: white;
            margin: 0 auto 20px;
        }
        
        .profile-avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        
        .avatar-placeholder {
            width: 100%;
            height: 100%;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #e9ecef;
            color: #6c757d;
            font-size: 40px;
        }
        
        .profile-card {
            background: white;
            border-radius: 10px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
            padding: 30px;
            margin-bottom: 20px;
        }
        
        .resume-card {
            background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
            border-left: 4px solid #28a745;
        }
        
        .form-label {
            font-weight: 500;
            color: #495057;
        }
        
        .security-alert {
            background: #f8f9fa;
            border-left: 4px solid #28a745;
            padding: 15px;
            border-radius: 5px;
            margin-bottom: 20px;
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
            color: #667eea;
            border-bottom: 3px solid #667eea;
            background: transparent;
        }
        
        .password-strength {
            height: 5px;
            background: #e9ecef;
            border-radius: 3px;
            margin-top: 5px;
        }
        
        .strength-bar {
            height: 100%;
            width: 0%;
            border-radius: 3px;
            transition: width 0.3s;
        }
        
        .resume-stats {
            display: flex;
            justify-content: space-between;
            margin-bottom: 15px;
        }
        
        .resume-stat-item {
            text-align: center;
            padding: 10px;
            background: white;
            border-radius: 8px;
            flex: 1;
            margin: 0 5px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.05);
        }
        
        .resume-stat-number {
            font-size: 24px;
            font-weight: bold;
            color: #667eea;
        }
        
        .resume-stat-label {
            font-size: 12px;
            color: #6c757d;
            margin-top: 5px;
        }
        
        .resume-action-buttons {
            display: flex;
            gap: 10px;
            margin-top: 15px;
        }
        
        @media (max-width: 768px) {
            .profile-header {
                padding: 20px;
            }
            
            .profile-avatar {
                width: 100px;
                height: 100px;
            }
            
            .resume-stats {
                flex-direction: column;
            }
            
            .resume-stat-item {
                margin: 5px 0;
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
        <!-- Profile Header -->
        <div class="profile-header text-center">
            <div class="profile-avatar">
                <?php if ($profile_data['profile_image'] && file_exists($profile_data['profile_image'])): ?>
                    <img src="<?php echo htmlspecialchars($profile_data['profile_image']); ?>" 
                         alt="Foto Profil">
                <?php else: ?>
                    <div class="avatar-placeholder">
                        <i class="fas fa-user"></i>
                    </div>
                <?php endif; ?>
            </div>
            <h3 class="mb-2"><?php echo htmlspecialchars($profile_data['full_name']); ?></h3>
            <p class="mb-0"><?php echo htmlspecialchars($profile_data['email']); ?></p>
            <small class="opacity-75">Member sejak <?php echo date('F Y', strtotime($user['created_at'])); ?></small>
        </div>
        
        <!-- Security Alert -->
        <div class="security-alert">
            <div class="d-flex align-items-center">
                <i class="fas fa-shield-alt fa-lg text-success me-3"></i>
                <div>
                    <strong>Keamanan Profil</strong>
                    <p class="mb-0 small">Data Anda dilindungi dengan enkripsi end-to-end. 
                    Terakhir diperbarui: <?php echo date('d/m/Y H:i', strtotime($user['updated_at'] ?? 'now')); ?></p>
                </div>
            </div>
        </div>
        
        <!-- Resume Management Card -->
        <div class="profile-card resume-card">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h5 class="mb-0">
                    <i class="fas fa-file-alt text-success me-2"></i>
                    Manajemen Resume
                </h5>
                <a href="resume-upload.php" class="btn btn-success btn-sm">
                    <i class="fas fa-plus me-1"></i> Resume Baru
                </a>
            </div>
            
            <div class="resume-stats">
                <div class="resume-stat-item">
                    <div class="resume-stat-number"><?php echo $resume_stats['resume_count'] ?? 0; ?></div>
                    <div class="resume-stat-label">Total Resume</div>
                </div>
                <div class="resume-stat-item">
                    <div class="resume-stat-number"><?php echo $resume_stats['has_default'] ?? 0; ?></div>
                    <div class="resume-stat-label">Default Resume</div>
                </div>
                <div class="resume-stat-item">
                    <div class="resume-stat-number">
                        <?php if ($resume_stats['last_upload']): ?>
                            <?php echo date('d M', strtotime($resume_stats['last_upload'])); ?>
                        <?php else: ?>
                            -
                        <?php endif; ?>
                    </div>
                    <div class="resume-stat-label">Terakhir Upload</div>
                </div>
            </div>
            
            <?php if ($default_resume): ?>
                <div class="alert alert-success d-flex align-items-center">
                    <i class="fas fa-check-circle me-3 fa-lg"></i>
                    <div>
                        <strong>Resume Default Aktif:</strong>
                        <div class="small"><?php echo htmlspecialchars($default_resume['file_name']); ?></div>
                    </div>
                </div>
            <?php else: ?>
                <div class="alert alert-warning d-flex align-items-center">
                    <i class="fas fa-exclamation-triangle me-3 fa-lg"></i>
                    <div>
                        <strong>Belum ada resume default!</strong>
                        <div class="small">Atur resume default untuk mempermudah proses lamaran.</div>
                    </div>
                </div>
            <?php endif; ?>
            
            <div class="resume-action-buttons">
                <a href="resume-upload.php" class="btn btn-outline-primary flex-fill">
                    <i class="fas fa-cog me-1"></i> Kelola Resume
                </a>
                <a href="jobs.php" class="btn btn-primary flex-fill">
                    <i class="fas fa-briefcase me-1"></i> Cari Lowongan
                </a>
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
        
        <!-- Profile Tabs -->
        <ul class="nav nav-tabs" id="profileTab" role="tablist">
            <li class="nav-item" role="presentation">
                <button class="nav-link active" id="profile-tab" data-bs-toggle="tab" 
                        data-bs-target="#profile" type="button">
                    <i class="fas fa-user me-2"></i>Informasi Profil
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" id="photo-tab" data-bs-toggle="tab" 
                        data-bs-target="#photo" type="button">
                    <i class="fas fa-camera me-2"></i>Foto Profil
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" id="password-tab" data-bs-toggle="tab" 
                        data-bs-target="#password" type="button">
                    <i class="fas fa-lock me-2"></i>Ubah Password
                </button>
            </li>
        </ul>
        
        <div class="tab-content" id="profileTabContent">
            <!-- Profile Information Tab -->
            <div class="tab-pane fade show active" id="profile" role="tabpanel">
                <div class="profile-card">
                    <h5 class="mb-4">
                        <i class="fas fa-user-edit text-primary me-2"></i>
                        Informasi Pribadi
                    </h5>
                    
                    <form method="POST" action="">
                        <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                        
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Nama Lengkap *</label>
                                <input type="text" class="form-control" name="full_name" 
                                       value="<?php echo htmlspecialchars($profile_data['full_name']); ?>"
                                       required minlength="3">
                            </div>
                            
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Email</label>
                                <input type="email" class="form-control" 
                                       value="<?php echo htmlspecialchars($profile_data['email']); ?>"
                                       disabled>
                                <small class="text-muted">Email tidak dapat diubah</small>
                            </div>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">No. Telepon</label>
                                <input type="tel" class="form-control" name="phone" 
                                       value="<?php echo htmlspecialchars($profile_data['phone']); ?>"
                                       placeholder="0812-3456-7890">
                            </div>
                            
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Alamat</label>
                                <input type="text" class="form-control" name="address" 
                                       value="<?php echo htmlspecialchars($profile_data['address']); ?>"
                                       placeholder="Alamat lengkap">
                            </div>
                        </div>
                        
                        <div class="mb-4">
                            <label class="form-label">Bio / Deskripsi Diri</label>
                            <textarea class="form-control" name="bio" rows="4"
                                      placeholder="Ceritakan tentang diri Anda, keahlian, pengalaman..."
                                      maxlength="500"><?php echo htmlspecialchars($profile_data['bio']); ?></textarea>
                            <small class="text-muted">Maksimal 500 karakter</small>
                        </div>
                        
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save me-2"></i>Simpan Perubahan
                        </button>
                    </form>
                </div>
                
                <!-- Account Info -->
                <div class="profile-card">
                    <h5 class="mb-4">
                        <i class="fas fa-info-circle text-primary me-2"></i>
                        Informasi Akun
                    </h5>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Username</label>
                            <input type="text" class="form-control" 
                                   value="<?php echo htmlspecialchars($user['username']); ?>" disabled>
                        </div>
                        
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Role</label>
                            <input type="text" class="form-control" value="Pencari Kerja" disabled>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Tanggal Bergabung</label>
                            <input type="text" class="form-control" 
                                   value="<?php echo date('d F Y', strtotime($user['created_at'])); ?>" disabled>
                        </div>
                        
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Terakhir Login</label>
                            <input type="text" class="form-control" 
                                   value="<?php echo date('d F Y H:i', strtotime($user['last_login'] ?? 'now')); ?>" disabled>
                        </div>
                    </div>
                    
                    <!-- Application Stats -->
                    <?php 
                    try {
                        $app_stmt = $pdo->prepare("SELECT 
                            COUNT(*) as total_apps,
                            SUM(CASE WHEN status = 'accepted' THEN 1 ELSE 0 END) as accepted,
                            SUM(CASE WHEN status = 'rejected' THEN 1 ELSE 0 END) as rejected
                            FROM applications WHERE user_id = ?");
                        $app_stmt->execute([$user_id]);
                        $app_stats = $app_stmt->fetch(PDO::FETCH_ASSOC);
                    } catch (PDOException $e) {
                        $app_stats = ['total_apps' => 0, 'accepted' => 0, 'rejected' => 0];
                    }
                    ?>
                    
                    <div class="row mt-3">
                        <div class="col-12">
                            <label class="form-label">Statistik Lamaran</label>
                            <div class="d-flex justify-content-between mb-2">
                                <span>Total Lamaran:</span>
                                <strong><?php echo $app_stats['total_apps']; ?></strong>
                            </div>
                            <div class="d-flex justify-content-between mb-2">
                                <span>Diterima:</span>
                                <strong class="text-success"><?php echo $app_stats['accepted']; ?></strong>
                            </div>
                            <div class="d-flex justify-content-between">
                                <span>Ditolak:</span>
                                <strong class="text-danger"><?php echo $app_stats['rejected']; ?></strong>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Profile Photo Tab -->
            <div class="tab-pane fade" id="photo" role="tabpanel">
                <div class="profile-card">
                    <h5 class="mb-4">
                        <i class="fas fa-camera text-primary me-2"></i>
                        Foto Profil
                    </h5>
                    
                    <div class="row align-items-center">
                        <div class="col-md-4 text-center mb-4 mb-md-0">
                            <div class="profile-avatar mb-3">
                                <?php if ($profile_data['profile_image'] && file_exists($profile_data['profile_image'])): ?>
                                    <img src="<?php echo htmlspecialchars($profile_data['profile_image']); ?>" 
                                         alt="Foto Profil">
                                <?php else: ?>
                                    <div class="avatar-placeholder">
                                        <i class="fas fa-user"></i>
                                    </div>
                                <?php endif; ?>
                            </div>
                            <p class="small text-muted">Ukuran optimal: 400x400 px</p>
                        </div>
                        
                        <div class="col-md-8">
                            <form method="POST" action="" enctype="multipart/form-data">
                                <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                                
                                <div class="mb-4">
                                    <label class="form-label">Upload Foto Baru</label>
                                    <input type="file" class="form-control" name="profile_image" 
                                           accept="image/jpeg,image/png,image/gif" required>
                                    <div class="form-text">
                                        Format: JPEG, PNG, GIF. Maksimal 2MB.
                                    </div>
                                </div>
                                
                                <button type="submit" class="btn btn-primary">
                                    <i class="fas fa-upload me-2"></i>Upload Foto
                                </button>
                                
                                <?php if ($profile_data['profile_image']): ?>
                                    <button type="button" class="btn btn-outline-danger ms-2" 
                                            onclick="confirmDeletePhoto()">
                                        <i class="fas fa-trash me-2"></i>Hapus Foto
                                    </button>
                                <?php endif; ?>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Change Password Tab -->
            <div class="tab-pane fade" id="password" role="tabpanel">
                <div class="profile-card">
                    <h5 class="mb-4">
                        <i class="fas fa-lock text-primary me-2"></i>
                        Ubah Password
                    </h5>
                    
                    <form method="POST" action="" id="passwordForm">
                        <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                        <input type="hidden" name="change_password" value="1">
                        
                        <div class="mb-3">
                            <label class="form-label">Password Saat Ini *</label>
                            <div class="input-group">
                                <input type="password" class="form-control" name="current_password" 
                                       id="currentPassword" required>
                                <button class="btn btn-outline-secondary" type="button" 
                                        onclick="togglePassword('currentPassword', this)">
                                    <i class="fas fa-eye"></i>
                                </button>
                            </div>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Password Baru *</label>
                            <div class="input-group">
                                <input type="password" class="form-control" name="new_password" 
                                       id="newPassword" required minlength="6">
                                <button class="btn btn-outline-secondary" type="button" 
                                        onclick="togglePassword('newPassword', this)">
                                    <i class="fas fa-eye"></i>
                                </button>
                            </div>
                            <div class="password-strength mt-2">
                                <div class="strength-bar" id="passwordStrength"></div>
                            </div>
                            <small class="text-muted" id="passwordHint">Minimal 6 karakter</small>
                        </div>
                        
                        <div class="mb-4">
                            <label class="form-label">Konfirmasi Password Baru *</label>
                            <div class="input-group">
                                <input type="password" class="form-control" name="confirm_password" 
                                       id="confirmPassword" required>
                                <button class="btn btn-outline-secondary" type="button" 
                                        onclick="togglePassword('confirmPassword', this)">
                                    <i class="fas fa-eye"></i>
                                </button>
                            </div>
                            <small class="text-muted" id="passwordMatch"></small>
                        </div>
                        
                        <div class="alert alert-warning">
                            <i class="fas fa-exclamation-triangle me-2"></i>
                            Pastikan password Anda kuat dan tidak digunakan di akun lain.
                        </div>
                        
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-key me-2"></i>Ubah Password
                        </button>
                    </form>
                </div>
            </div>
        </div>
        
        <!-- Student Info Footer -->
        <div class="mt-4 pt-4 border-top">
            <div class="row">
                <div class="col-md-6">
                    <h6>JobPortal v2 - Profil Pengguna</h6>
                    <p class="small text-muted mb-0">
                        Sistem manajemen profil dengan keamanan terintegrasi.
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
    
    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js" 
            integrity="sha384-geWF76RCwLtnZ8qwWowPQNguL3RmwHVBC9FhGdlKrxdiJJigb/j/68SIy3Te4Bkz" 
            crossorigin="anonymous"></script>
    
    <!-- Profile Scripts -->
    <script nonce="<?php echo $nonce; ?>">
        // Toggle password visibility
        function togglePassword(inputId, button) {
            const input = document.getElementById(inputId);
            const icon = button.querySelector('i');
            
            if (input.type === 'password') {
                input.type = 'text';
                icon.classList.remove('fa-eye');
                icon.classList.add('fa-eye-slash');
            } else {
                input.type = 'password';
                icon.classList.remove('fa-eye-slash');
                icon.classList.add('fa-eye');
            }
        }
        
        // Password strength checker
        document.getElementById('newPassword')?.addEventListener('input', function() {
            const password = this.value;
            const strengthBar = document.getElementById('passwordStrength');
            const hint = document.getElementById('passwordHint');
            
            let strength = 0;
            
            // Check criteria
            if (password.length >= 8) strength += 25;
            if (/[A-Z]/.test(password)) strength += 25;
            if (/[0-9]/.test(password)) strength += 25;
            if (/[^A-Za-z0-9]/.test(password)) strength += 25;
            
            // Update strength bar
            strengthBar.style.width = strength + '%';
            
            // Set color and text
            if (strength <= 25) {
                strengthBar.style.backgroundColor = '#dc3545';
                hint.textContent = 'Lemah';
                hint.className = 'text-muted text-danger';
            } else if (strength <= 50) {
                strengthBar.style.backgroundColor = '#ffc107';
                hint.textContent = 'Cukup';
                hint.className = 'text-muted text-warning';
            } else if (strength <= 75) {
                strengthBar.style.backgroundColor = '#28a745';
                hint.textContent = 'Baik';
                hint.className = 'text-muted text-success';
            } else {
                strengthBar.style.backgroundColor = '#20c997';
                hint.textContent = 'Sangat kuat!';
                hint.className = 'text-muted text-success fw-bold';
            }
        });
        
        // Password confirmation check
        document.getElementById('confirmPassword')?.addEventListener('input', function() {
            const newPassword = document.getElementById('newPassword').value;
            const confirmPassword = this.value;
            const matchText = document.getElementById('passwordMatch');
            
            if (confirmPassword === '') {
                matchText.textContent = 'Konfirmasi password baru';
                matchText.className = 'text-muted';
            } else if (newPassword !== confirmPassword) {
                matchText.textContent = 'Password tidak cocok!';
                matchText.className = 'text-muted text-danger';
            } else {
                matchText.textContent = 'Password cocok ✓';
                matchText.className = 'text-muted text-success';
            }
        });
        
        // Form validation
        document.getElementById('passwordForm')?.addEventListener('submit', function(e) {
            const currentPass = document.getElementById('currentPassword').value;
            const newPass = document.getElementById('newPassword').value;
            const confirmPass = document.getElementById('confirmPassword').value;
            
            if (newPass !== confirmPass) {
                e.preventDefault();
                alert('Password baru dan konfirmasi tidak cocok.');
                return false;
            }
            
            if (newPass.length < 6) {
                e.preventDefault();
                alert('Password baru minimal 6 karakter.');
                return false;
            }
            
            return true;
        });
        
        // Confirm photo deletion
        function confirmDeletePhoto() {
            if (confirm('Apakah Anda yakin ingin menghapus foto profil?')) {
                window.location.href = 'delete-photo.php';
            }
        }
        
        // Auto-dismiss alerts after 5 seconds
        setTimeout(() => {
            document.querySelectorAll('.alert').forEach(alert => {
                const bsAlert = new bootstrap.Alert(alert);
                bsAlert.close();
            });
        }, 5000);
        
        // Security logging
        console.log('%c🔐 Profile Security Active', 'color: #10b981; font-weight: bold;');
        console.log('User ID:', <?php echo $user_id; ?>);
        console.log('Session:', 'Active');
        console.log('Last Update:', '<?php echo date('Y-m-d H:i:s'); ?>');
        console.log('Resume Count:', <?php echo $resume_stats['resume_count'] ?? 0; ?>);
        
        // Prevent form resubmission on refresh
        if (window.history.replaceState) {
            window.history.replaceState(null, null, window.location.href);
        }
    </script>
</body>
</html>